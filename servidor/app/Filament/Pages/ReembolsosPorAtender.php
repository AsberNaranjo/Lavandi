<?php

namespace App\Filament\Pages;

use App\Autorizacion\Autorizacion;
use App\Cobro\ReembolsoDelCobro;
use App\Cobro\ReembolsoYaAtendido;
use App\Http\Controllers\Api\Administracion\ReembolsosController;
use App\Models\Pago;
use App\Models\Reembolso;
use App\Models\Usuario;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Los reembolsos que la pasarela no hizo, en el panel (pago-E27; tarea 6.4 de openspec/changes/pago/tasks.md): el
 * efectivo de OXXO, que la pasarela no reembolsa (pago-E24; DD-148), los que se quedaron sin respuesta de la pasarela y
 * los que la pasarela rechazó. Es dinero que se le debe a una persona por un pedido cancelado o rechazado, parte de los
 * reportes financieros del Módulo D #6 (NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3).
 *
 * Los mismos que GET /api/administracion/reembolsos (App\Http\Controllers\Api\Administracion\ReembolsosController), de la
 * misma consulta y con las mismas operaciones de App\Cobro\ReembolsoDelCobro:
 * - "Marcar como resuelto", con una nota de cómo se devolvió el dinero: queda reembolsado, con la hora y la cuenta;
 * - "Reintentar en la pasarela", solo en los que se quedaron sin respuesta, con la misma llave de idempotencia.
 *
 * Quién entra y quién atiende lo decide el componente de autorización (Autorizacion::puedeAtenderLosReembolsos() y
 * reembolsosDelPanel()).
 */
class ReembolsosPorAtender extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptRefund;

    protected static ?string $navigationLabel = 'Reembolsos por atender';

    protected static ?string $title = 'Reembolsos por atender';

    protected static ?string $slug = 'reembolsos-por-atender';

    /** Cómo se llama cada razón en la tabla, en palabras de quien atiende. */
    public const RAZONES = [
        Reembolso::POR_EFECTIVO => 'Pagó en OXXO: devolver por otro medio',
        Reembolso::POR_SIN_RESPUESTA => 'La pasarela no respondió',
        Reembolso::POR_FALLIDO => 'La pasarela lo rechazó',
    ];

    public static function canAccess(): bool
    {
        $cuenta = Filament::auth()->user();

        return $cuenta instanceof Usuario && app(Autorizacion::class)->puedeAtenderLosReembolsos($cuenta);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => app(Autorizacion::class)->reembolsosDelPanel(self::cuenta())->porAtender()->with(['pago.pedido', 'plaza']))
            ->columns([
                TextColumn::make('pago.pedido.folio')->label('Pedido'),
                TextColumn::make('razon')
                    ->label('Qué falta')
                    ->badge()
                    ->state(fn (Reembolso $record): ?string => $record->razonPorAtender())
                    ->formatStateUsing(fn (?string $state): string => self::RAZONES[$state] ?? '')
                    ->color(fn (?string $state): string => $state === Reembolso::POR_EFECTIVO ? 'warning' : 'danger'),
                TextColumn::make('monto')->label('Monto')->money('MXN'),
                TextColumn::make('pago.metodo')
                    ->label('Pagó con')
                    ->formatStateUsing(fn (string $state): string => $state === Pago::EFECTIVO ? 'Efectivo (OXXO)' : 'Tarjeta'),
                TextColumn::make('motivo')->label('Por qué se devuelve')->wrap(),
                TextColumn::make('plaza.nombre')->label('Plaza'),
                TextColumn::make('created_at')->label('Desde')->dateTime('d/m/Y H:i'),
            ])
            // Del que más espera al más nuevo. El parámetro se llama $query porque Filament lo inyecta por su nombre.
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy('reembolsos.created_at')->orderBy('reembolsos.id_reembolsos'))
            ->recordActions([self::resolver(), self::reintentar()])
            ->emptyStateHeading('No hay reembolsos por atender.');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    /**
     * "Marcar como resuelto": el dinero se devolvió por otro medio, y la nota dice cómo (pago-E27).
     */
    private static function resolver(): Action
    {
        return Action::make('resolver')
            ->label('Marcar como resuelto')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->modalHeading('Marcar el reembolso como resuelto')
            ->modalDescription('Úsalo cuando el dinero ya se devolvió por otro medio, como una transferencia. Queda como devuelto, con tu cuenta y la hora, y no se puede deshacer.')
            ->modalSubmitActionLabel('Marcar como resuelto')
            ->schema([
                Textarea::make('nota')
                    ->label('Cómo se devolvió')
                    ->required()
                    ->maxLength(ReembolsosController::NOTA_MAXIMA)
                    ->validationMessages(['required' => ReembolsosController::SIN_NOTA])
                    ->rows(3),
            ])
            ->authorize(fn (): bool => self::canAccess())
            ->action(function (Reembolso $record, array $data, Action $action): void {
                if (self::atender(fn (): Reembolso => app(ReembolsoDelCobro::class)->resolver($record, self::cuenta(), trim((string) $data['nota']))) !== null) {
                    $action->success();
                }
            })
            ->successNotificationTitle('El reembolso quedó resuelto.');
    }

    /**
     * "Reintentar en la pasarela": solo el que se quedó sin respuesta, con la misma llave de idempotencia (pago-E26).
     */
    private static function reintentar(): Action
    {
        return Action::make('reintentar')
            ->label('Reintentar en la pasarela')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('gray')
            ->requiresConfirmation()
            ->modalDescription('Se le vuelve a pedir el reembolso a la pasarela. Si ya lo había hecho, no lo hace dos veces.')
            ->visible(fn (Reembolso $record): bool => $record->razonPorAtender() === Reembolso::POR_SIN_RESPUESTA)
            ->authorize(fn (): bool => self::canAccess())
            ->action(function (Reembolso $record): void {
                $quedo = self::atender(fn (): Reembolso => app(ReembolsoDelCobro::class)->reintentar($record));

                if ($quedo instanceof Reembolso) {
                    Notification::make()
                        ->title($quedo->razonPorAtender() === null ? 'La pasarela hizo el reembolso.' : 'La pasarela sigue sin responder.')
                        ->color($quedo->razonPorAtender() === null ? 'success' : 'warning')
                        ->send();
                }
            });
    }

    /**
     * La operación, o el aviso de que alguien más ya lo atendió (ReembolsoYaAtendido), sin romper la página.
     *
     * @template T
     *
     * @param  callable(): T  $operacion
     * @return T|null
     */
    private static function atender(callable $operacion): mixed
    {
        try {
            return $operacion();
        } catch (ReembolsoYaAtendido $razon) {
            Notification::make()->title($razon->getMessage())->warning()->send();

            return null;
        }
    }

    private static function cuenta(): Usuario
    {
        /** @var Usuario */
        return Filament::auth()->user();
    }
}
