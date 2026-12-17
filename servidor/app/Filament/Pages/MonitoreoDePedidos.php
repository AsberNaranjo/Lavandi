<?php

namespace App\Filament\Pages;

use App\Autorizacion\Autorizacion;
use App\Filament\MapaDelPanel;
use App\Models\EstadoPedido;
use App\Models\Pedido;
use App\Models\PedidoAsignacion;
use App\Models\Repartidor;
use App\Models\Usuario;
use App\Pedidos\MarcadoresDelMonitoreo;
use App\Pedidos\NombresDelEstado;
use App\Repartidores\AsignacionDeRepartidor;
use App\Repartidores\AsignacionNoPermitida;
use App\Repartidores\RepartidorDelPedido;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * El monitoreo de pedidos del panel: todos los pedidos activos de todas las plazas, con su folio, su estado y su plaza
 * (NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3, Módulo D #4; openspec/changes/administracion/, tareas 2.1 y 2.2;
 * administracion-E06 y E07). Es de solo lectura, y se refresca sola cada 30 segundos mientras está abierta (ADR-0007).
 *
 * Los pedidos salen del componente de autorización (Autorizacion::pedidosActivosDelPanel()); cuáles están activos lo dice
 * el modelo del pedido (Pedido::activosDelMonitoreo()). El que nadie puede seguir atendiendo, porque su lavandería o su
 * repartidor está suspendido o dado de baja, lleva la marca "Para reasignar", y un filtro deja solo esos
 * (Pedido::paraReasignar(); lectura provisional de DD-104, recomendación de Claude; la DD sigue abierta).
 *
 * Arriba de la tabla, el mapa de los mismos pedidos (tarea 2.4; administracion-E09 y E10): un marcador en la recolección
 * de cada pedido y otro en la entrega cuando es en otra dirección (App\Pedidos\MarcadoresDelMonitoreo). Es Google Maps
 * JavaScript, con la llave, el aviso, el contenedor y el cargador de todos los mapas del panel (App\Filament\MapaDelPanel;
 * ADR-0009, decisión 3). El mapa se crea una sola vez al abrir la página: el refresco de la tabla vuelve a dibujar la
 * página, y con ella los datos del mapa, pero no su contenedor (wire:ignore), así que no se carga otro mapa
 * (presupuesto-de-mapas.md).
 *
 * Cada pedido dice quién lo reparte, y la administración lo asigna o lo reasigna a mano con "Asignar repartidor"
 * (NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3, Módulo C #2, sin asignación automática; C-260; repartidor-E38 a E40):
 * elige entre los repartidores activos de la plaza del pedido (Autorizacion::repartidoresQueAsigna()), y la operación
 * es App\Repartidores\AsignacionDeRepartidor, la misma de la API. Solo en un pedido que se puede asignar
 * (Pedido::seAsigna()).
 */
class MonitoreoDePedidos extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static ?string $navigationLabel = 'Monitoreo de pedidos';

    protected static ?string $title = 'Monitoreo de pedidos';

    protected static ?string $slug = 'monitoreo';

    /**
     * Cada cuánto se vuelve a consultar la vista mientras está abierta: la consulta periódica de 30 segundos de ADR-0007,
     * la misma de las pantallas del pedido en la app. Un cambio de estado se ve en 30 segundos o menos.
     */
    public const REFRESCO = '30s';

    /** La marca del pedido que nadie puede seguir atendiendo (Pedido::paraReasignar()). */
    public const PARA_REASIGNAR = 'Para reasignar';

    public static function canAccess(): bool
    {
        return app(Autorizacion::class)->puedeEntrarAlPanel(self::cuenta());
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => app(Autorizacion::class)->pedidosActivosDelPanel(self::cuenta())
                ->conLaMarcaParaReasignar()
                ->with(['estado', 'plaza', ...RepartidorDelPedido::RELACIONES]))
            ->columns([
                TextColumn::make('folio')->label('Folio')->searchable(),
                TextColumn::make('estado')
                    ->label('Estado')
                    ->badge()
                    ->state(fn (Pedido $record): string => $record->estado->codigo)
                    ->formatStateUsing(fn (Pedido $record): string => NombresDelEstado::nombre($record->estado))
                    ->color(fn (string $state): string => match ($state) {
                        EstadoPedido::CONFIRMADO => 'warning',
                        EstadoPedido::RECHAZADO => 'danger',
                        default => 'info',
                    }),
                TextColumn::make('plaza.nombre')->label('Plaza')->sortable(),
                // Quién lo reparte y cómo va su oferta (repartidor-E42).
                TextColumn::make('repartidor_del_pedido')
                    ->label('Repartidor')
                    ->state(fn (Pedido $record): string => self::repartidorEnTexto($record)),
                TextColumn::make('para_reasignar')
                    ->label('Reasignar')
                    ->badge()
                    ->state(fn (Pedido $record): ?string => $record->para_reasignar ? self::PARA_REASIGNAR : null)
                    ->color('danger'),
            ])
            ->filters([
                Filter::make('paraReasignar')
                    ->label('Solo los que están para reasignar')
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->paraReasignar()),
            ])
            ->recordActions([self::asignarRepartidor()])
            // De la recolección más próxima a la más lejana, como la lista de la lavandería; Filament desempata por la
            // llave. El parámetro se llama $query porque Filament lo inyecta por su nombre.
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy('pedidos.ventana_inicio'))
            ->emptyStateHeading('No hay pedidos activos.')
            // Se refresca sola mientras está abierta, sin recargar la página (ADR-0007; administracion-E07).
            ->poll(self::REFRESCO);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            // Se calcula en cada dibujo de la página, también en el refresco, con los pedidos que el componente le da a
            // la cuenta: los mismos de la tabla.
            View::make('filament.pages.monitoreo-de-pedidos.mapa')
                ->viewData(fn (): array => [
                    'llave' => MapaDelPanel::llave(),
                    'datos' => [
                        'marcadores' => app(MarcadoresDelMonitoreo::class)
                            ->deLosPedidos(app(Autorizacion::class)->pedidosActivosDelPanel(self::cuenta())),
                    ],
                ]),
            EmbeddedTable::make(),
        ]);
    }

    /**
     * "Asignar repartidor", o "Reasignar" si ya tiene uno que no lo rechazó: elige entre los repartidores activos de la
     * plaza del pedido, con su vehículo y su lavandería, y asigna con la operación de la API.
     */
    public static function asignarRepartidor(): Action
    {
        return Action::make('asignarRepartidor')
            ->label(fn (Pedido $record): string => self::tieneOfertaAbierta($record) ? 'Reasignar' : 'Asignar repartidor')
            ->icon(Heroicon::OutlinedTruck)
            ->modalHeading(fn (Pedido $record): string => "Asignar el pedido {$record->folio}")
            ->modalDescription('El repartidor recibe el pedido para aceptarlo o rechazarlo. Si otro lo tenía, deja de verlo.')
            ->modalSubmitActionLabel('Asignar')
            ->schema([
                Select::make('repartidor')
                    ->label('Repartidor')
                    ->options(fn (Pedido $record): array => self::repartidoresPara($record))
                    ->required(),
            ])
            ->visible(fn (Pedido $record): bool => $record->seAsigna())
            ->action(function (Pedido $record, array $data, Action $action): void {
                $repartidor = app(Autorizacion::class)->repartidoresQueAsigna(self::cuenta(), $record)->find($data['repartidor']);

                if (! $repartidor instanceof Repartidor) {
                    Notification::make()->danger()->title('Ese repartidor ya no se puede asignar. Elige otro.')->send();

                    return;
                }

                try {
                    app(AsignacionDeRepartidor::class)->asignar($record, $repartidor, self::cuenta());
                } catch (AsignacionNoPermitida $error) {
                    Notification::make()->danger()->title($error->getMessage())->send();

                    return;
                }

                $action->success();
            })
            ->successNotificationTitle('Se asignó el pedido.');
    }

    /**
     * "Sin repartidor", "Nombre · por aceptar", "Nombre · aceptado" o "Nombre · lo rechazó: motivo".
     */
    private static function repartidorEnTexto(Pedido $pedido): string
    {
        $repartidor = RepartidorDelPedido::de($pedido);

        if ($repartidor === null) {
            return 'Sin repartidor';
        }

        $nombre = $repartidor['nombre'] ?? 'Repartidor sin nombre';

        return match ($repartidor['asignacion']) {
            PedidoAsignacion::ACEPTADO => "{$nombre} · aceptado",
            PedidoAsignacion::RECHAZADO => "{$nombre} · lo rechazó: {$repartidor['motivo']}",
            default => "{$nombre} · por aceptar",
        };
    }

    private static function tieneOfertaAbierta(Pedido $pedido): bool
    {
        return in_array(RepartidorDelPedido::de($pedido)['asignacion'] ?? null, [PedidoAsignacion::OFRECIDO, PedidoAsignacion::ACEPTADO], true);
    }

    /**
     * Los repartidores a los que la administración puede asignar el pedido, por su llave: "Nombre · Motocicleta ·
     * Lavandería".
     *
     * @return array<int, string>
     */
    private static function repartidoresPara(Pedido $pedido): array
    {
        return app(Autorizacion::class)->repartidoresQueAsigna(self::cuenta(), $pedido)
            ->with(['cuenta', 'lavanderia'])
            ->get()
            ->mapWithKeys(fn (Repartidor $repartidor): array => [
                $repartidor->getKey() => implode(' · ', array_filter([
                    $repartidor->cuenta?->nombre ?? 'Repartidor sin nombre',
                    $repartidor->tipo_vehiculo,
                    $repartidor->lavanderia?->nombre,
                ])),
            ])
            ->sort()
            ->all();
    }

    private static function cuenta(): Usuario
    {
        /** @var Usuario */
        return Filament::auth()->user();
    }
}
