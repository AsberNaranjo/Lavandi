<?php

namespace App\Repartidores;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Quien asigna quiso darle a un repartidor un pedido que ya no se asigna (entregado, rechazado por la lavandería o
 * cancelado), o a un repartidor que ya no opera en la plaza del pedido porque lo suspendieron o lo dieron de baja
 * mientras elegía (App\Repartidores\AsignacionDeRepartidor; repartidor-E38). Nada cambió.
 *
 * Responde 409 con el mensaje para la persona, que vuelve a consultar el pedido para verlo como está. Un pedido o un
 * repartidor que la cuenta no ve nunca llega aquí: responde 404 o 422 antes (ADR-0019, decisión 3).
 */
final class AsignacionNoPermitida extends RuntimeException
{
    public function report(): void
    {
        //
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 409);
    }
}
