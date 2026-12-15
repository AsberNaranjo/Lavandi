<?php

namespace App\Repartidores;

use App\Models\Pedido;
use App\Models\PedidoAsignacion;

/**
 * Quién lleva el pedido, como lo ven quienes asignan: la administración en el monitoreo y la lavandería en sus pedidos
 * (repartidor-E42). Sale de la oferta más reciente del pedido que no se retiró (Pedido::ultimaAsignacion()):
 *
 *     null                                         nunca se asignó
 *     {
 *       "id_publico": "01jd8x6m3v2c9q4w5e7r8t0r01", el repartidor (su ULID)
 *       "nombre": "Repartidor de prueba",          el de su cuenta
 *       "asignacion": "ofrecido",                  "ofrecido" mientras no responde, "aceptado" o "rechazado"
 *       "motivo": null                             el motivo del rechazo; null si no lo rechazó
 *     }
 *
 * Tras un rechazo, el pedido queda otra vez para asignar (repartidor-E18): la respuesta dice quién lo rechazó y por qué.
 * No lleva el teléfono ni el correo del repartidor.
 */
final class RepartidorDelPedido
{
    /** Lo que se lee del pedido, para cargarlo junto con una lista. */
    public const RELACIONES = ['ultimaAsignacion.repartidor.cuenta'];

    /**
     * @return array{id_publico: string, nombre: string|null, asignacion: string, motivo: string|null}|null
     */
    public static function de(Pedido $pedido): ?array
    {
        $oferta = $pedido->ultimaAsignacion;

        if (! $oferta instanceof PedidoAsignacion) {
            return null;
        }

        return [
            'id_publico' => (string) $oferta->repartidor->id_publico,
            'nombre' => $oferta->repartidor->cuenta?->nombre,
            'asignacion' => $oferta->estado,
            'motivo' => $oferta->estado === PedidoAsignacion::RECHAZADO ? $oferta->motivo : null,
        ];
    }
}
