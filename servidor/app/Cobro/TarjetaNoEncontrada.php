<?php

namespace App\Cobro;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * La tarjeta que se pidió quitar no es de las que la cuenta tiene guardadas en la pasarela: no existe, ya se quitó o es
 * de otra cuenta. Las tres responden igual, 404 y sin ningún dato (ADR-0019, decisión 3).
 */
final class TarjetaNoEncontrada extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('No existe la tarjeta.');
    }

    public function report(): void
    {
        //
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => 'No existe la tarjeta.'], 404);
    }
}
