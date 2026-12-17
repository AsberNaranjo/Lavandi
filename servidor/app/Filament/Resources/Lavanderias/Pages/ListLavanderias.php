<?php

namespace App\Filament\Resources\Lavanderias\Pages;

use App\Autorizacion\Autorizacion;
use App\Filament\Resources\Lavanderias\LavanderiaResource;
use App\Identidad\InvitacionDeSocioLavanderia;
use App\Models\Usuario;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

/**
 * La lista de lavanderías del panel, con la acción para dar de alta a un socio lavandería: "Invitar socio lavandería"
 * crea su cuenta y le manda el correo con el enlace para fijar su contraseña (alta-lavanderias-E32 a E35; C-256; A7 de
 * la auditoría del 2026-12-07; lectura provisional de DD-053). La lavandería no se captura aquí: la registra el socio
 * desde la app y aparece en esta lista como pendiente, para darle de alta (alta-lavanderias-E01, E04 y E11).
 *
 * La validación y la invitación son las de la API de la administración en la app (InvitacionDeSocioLavanderia; ADR-0022,
 * decisión 9). Cada error vuelve junto a su campo del formulario de la acción.
 */
class ListLavanderias extends ListRecords
{
    protected static string $resource = LavanderiaResource::class;

    /**
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return [self::invitarSocio()];
    }

    public static function invitarSocio(): Action
    {
        return Action::make('invitarSocio')
            ->label('Invitar socio lavandería')
            ->icon(Heroicon::OutlinedEnvelope)
            ->modalHeading('Invitar socio lavandería')
            ->modalDescription('Creamos su cuenta y le mandamos un correo con el enlace para crear su contraseña. Con ella entra a la app y registra su lavandería, que aparece aquí como pendiente hasta que le des de alta. Si el correo ya es de un socio, le volvemos a mandar el enlace.')
            ->modalSubmitActionLabel('Mandar invitación')
            ->schema([
                TextInput::make('correo')
                    ->label('Correo del socio')
                    ->email()
                    ->required()
                    ->maxLength(255),
                TextInput::make('nombre')
                    ->label('Nombre del socio')
                    ->helperText('Opcional. El de la persona; el de la lavandería lo registra el socio en la app.')
                    ->maxLength(255),
            ])
            ->authorize(fn (): bool => app(Autorizacion::class)->puedeInvitarSociosLavanderia(self::cuenta()))
            ->action(function (array $data, Action $action): void {
                $invitacion = app(InvitacionDeSocioLavanderia::class);

                try {
                    $invitado = $invitacion->invitar($invitacion->validar($data));
                } catch (ValidationException $error) {
                    // Los errores de la validación compartida, junto a su campo del formulario de la acción.
                    throw ValidationException::withMessages(collect($error->errors())
                        ->mapWithKeys(fn (array $mensajes, string $campo): array => ["mountedActions.0.data.{$campo}" => $mensajes])
                        ->all());
                }

                $action->successNotificationTitle($invitado->cuentaNueva
                    ? "Le mandamos la invitación a {$invitado->cuenta->correo}."
                    : "{$invitado->cuenta->correo} ya tenía su cuenta de socio: le volvimos a mandar el enlace.");
                $action->success();
            });
    }

    private static function cuenta(): Usuario
    {
        /** @var Usuario */
        return Filament::auth()->user();
    }
}
