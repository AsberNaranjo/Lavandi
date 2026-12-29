<?php

namespace App\Identidad;

use RuntimeException;

/**
 * La cuenta no se puede dar de baja desde la app ahora (perfil-usuario-E21 y E23). Responde 409 con el motivo y no
 * borra nada: la sesión sigue abierta.
 */
final class BajaNoPermitida extends RuntimeException
{
    /** Tiene un pedido pagado que no se ha entregado ni cancelado (perfil-usuario-E21; lectura provisional de DD-156). */
    public static function pedidoEnCurso(): self
    {
        return new self('Tienes un pedido en curso. Podrás borrar tu cuenta cuando se entregue o se cancele.');
    }

    /**
     * Tiene un pago en proceso de un pedido que todavía se puede pagar: si se acreditara después de la baja, la lavandería
     * recibiría un pedido sin dirección completa ni a quién avisar (perfil-usuario-E21; lectura provisional de DD-156).
     */
    public static function pagoPorAcreditar(): self
    {
        return new self('Tienes un pago en proceso. Podrás borrar tu cuenta cuando se acredite o cuando pase la hora de recolección de ese pedido.');
    }

    /** También es de una lavandería, de un repartidor o de la administración (perfil-usuario-E23). */
    public static function cuentaDeSocio(): self
    {
        return new self('Esta cuenta también es de socio o de administración. Su baja la hace la administración.');
    }
}
