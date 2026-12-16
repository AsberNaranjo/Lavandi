<?php

namespace App\Cobro;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * La administración pidió reintentar o resolver un reembolso que ya no está para eso: la pasarela lo hizo o lo está
 * haciendo, ya se resolvió a mano, o, para reintentar, no se quedó sin respuesta (pago-E26 y pago-E27). El reembolso no
 * cambió.
 *
 * Responde 409 con el mensaje: dos cuentas de la administración pueden atender el mismo reembolso a la vez, y la segunda
 * se entera aquí.
 */
final class ReembolsoYaAtendido extends RuntimeException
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
