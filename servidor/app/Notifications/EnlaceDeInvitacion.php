<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * El correo de la invitación del socio lavandería, con el enlace para fijar su contraseña (alta-lavanderias-E32 y E33;
 * lectura provisional de DD-053).
 *
 * El enlace es el de la recuperación (EnlaceDeRecuperacion): abre la misma página web del servidor, con el mismo
 * formulario, y vence en el mismo plazo del broker. El correo dice qué sigue: entrar a la app y registrar su lavandería,
 * que queda pendiente hasta que la administración le dé de alta (alta-lavanderias-E01 y E11). El nombre del producto sale
 * de la configuración (APP_NAME), nunca del código. Las vistas son propias, en español.
 */
class EnlaceDeInvitacion extends Notification
{
    public function __construct(
        #[\SensitiveParameter] public readonly string $token,
        public readonly string $correo,
        public readonly ?string $nombre = null,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $producto = (string) config('app.name');

        return (new MailMessage)
            ->subject("Tu cuenta de socio lavandería en {$producto}")
            ->view(['html' => 'correo.invitacion', 'text' => 'correo.invitacion-texto'], [
                'producto' => $producto,
                'nombre' => $this->nombre,
                'enlace' => route('contrasena.formulario', ['token' => $this->token, 'correo' => $this->correo]),
                'minutos' => (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire'),
            ]);
    }
}
