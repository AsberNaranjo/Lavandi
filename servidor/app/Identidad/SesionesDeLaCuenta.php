<?php

namespace App\Identidad;

use App\Autorizacion\Autorizacion;
use App\Models\Usuario;

/**
 * La única pieza que cierra las sesiones abiertas de una cuenta en todos sus teléfonos: revoca sus tokens de Sanctum, y
 * la siguiente petición de la app con cualquiera de ellos responde 401, así que la app la manda a la entrada
 * (registro-E11). Los tokens los crea App\Identidad\TokensDeLaApp; aquí solo se cierran (U1 de la auditoría del
 * 2026-12-09: antes, cada lugar que quitaba el acceso los borraba por su cuenta, y la lavandería no lo hacía).
 *
 * - cerrarTodas(): cuando la cuenta se bloquea, se borra, cambia de contraseña o liga Google, y todo lo anterior deja de
 *   servir.
 * - cerrarSiYaNoEntra(): después de cambiar el estado de un socio, lavandería o repartidor. Si con su estado nuevo la
 *   cuenta ya no puede iniciar sesión (Autorizacion::motivoSinAcceso()), se cierran; si todavía puede, como el socio con
 *   otra lavandería activa, no se toca nada. Es la regla de DD-104 para los dos socios (lectura provisional,
 *   recomendación de Claude; la DD sigue abierta).
 *
 * Las dos se pueden repetir: cerrar las sesiones de una cuenta que ya no tiene ninguna no hace nada.
 */
final class SesionesDeLaCuenta
{
    public function __construct(private readonly Autorizacion $autorizacion) {}

    public function cerrarTodas(Usuario $usuario): void
    {
        $usuario->tokens()->delete();
    }

    public function cerrarSiYaNoEntra(Usuario $usuario): void
    {
        if (! $this->autorizacion->puedeIniciarSesion($usuario)) {
            $this->cerrarTodas($usuario);
        }
    }
}
