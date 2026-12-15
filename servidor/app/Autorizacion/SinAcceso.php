<?php

namespace App\Autorizacion;

/**
 * Por qué una cuenta no puede entrar a la plataforma, con el mensaje que ve la persona al intentarlo. Lo decide
 * Autorizacion::motivoSinAcceso(); el inicio de sesión con correo y contraseña y la entrada con Google lo dicen igual, y
 * solo a quien ya probó que la cuenta es suya: con la contraseña correcta o con un idToken de Google verificado.
 *
 * - La cuenta bloqueada desde el panel (administracion-E03; NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3, Módulo D #3).
 * - El socio repartidor suspendido o dado de baja (Módulo D #2), y el socio lavandería cuya lavandería está suspendida o
 *   dada de baja (Módulo D #1). Que un socio suspendido no entre hasta que se le levante la suspensión es la lectura
 *   provisional de DD-104, recomendación de Claude; la DD sigue abierta (openspec/changes/alta-de-lavanderias/design.md,
 *   «La suspensión y la baja de un socio»).
 *
 * Los textos de los socios son provisionales: ninguna propuesta de los mocks dibuja este aviso.
 */
enum SinAcceso: string
{
    case Bloqueada = 'bloqueada';
    case RepartidorSuspendido = 'repartidor_suspendido';
    case RepartidorDeBaja = 'repartidor_de_baja';
    case LavanderiaSuspendida = 'lavanderia_suspendida';
    case LavanderiaDeBaja = 'lavanderia_de_baja';

    /**
     * Lo que ve la persona al intentar entrar.
     */
    public function mensaje(): string
    {
        return match ($this) {
            self::Bloqueada => 'Esta cuenta está bloqueada.',
            self::RepartidorSuspendido => 'Tu cuenta de repartidor está suspendida. Podrás entrar cuando la administración levante la suspensión.',
            self::RepartidorDeBaja => 'Tu cuenta de repartidor está dada de baja.',
            self::LavanderiaSuspendida => 'Tu lavandería está suspendida. Podrás entrar cuando la administración levante la suspensión.',
            self::LavanderiaDeBaja => 'Tu lavandería está dada de baja.',
        };
    }
}
