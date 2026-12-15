<?php

namespace App\Identidad;

use App\Autorizacion\SinAcceso;
use RuntimeException;

/**
 * La entrada con Google no abre sesión. El mensaje es el que ve la persona en la app.
 */
final class EntradaConGoogleRechazada extends RuntimeException
{
    /**
     * El idToken no pasó la verificación (registro-E17), su correo no está verificado por Google, o su cuenta está
     * borrada. No se dice cuál, ni si el correo ya tiene una cuenta (C-228).
     */
    public static function noValida(): self
    {
        return new self('No se pudo entrar con tu cuenta de Google.');
    }

    /**
     * La cuenta no puede entrar: está bloqueada desde el panel (administracion-E03), o es de un socio suspendido o dado
     * de baja (DD-104). Se dice solo después de verificar el idToken: quien lo manda ya probó que el correo es suyo.
     */
    public static function sinAcceso(SinAcceso $motivo): self
    {
        return new self($motivo->mensaje());
    }

    /**
     * La cuenta es de administración, que entra con su correo y su contraseña, tenga o no Google ligado
     * (administracion-app-E08; ADR-0022, decisión 5). Se dice solo después de verificar el idToken.
     */
    public static function deAdministracion(): self
    {
        return new self('La administración entra con su correo y su contraseña.');
    }
}
