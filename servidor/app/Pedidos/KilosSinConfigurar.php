<?php

namespace App\Pedidos;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Los kilos del pedido no están bien configurados (config/pedidos.php, kilos; App\Pedidos\KilosEstimados): sin ellos
 * no se valida lo que la persona calcula que lleva ni se estima el precio (C-296). Es un dato que falta en el entorno,
 * no un error de quien pide: responde 503, como el estado previo al pago, y no crea nada.
 */
final class KilosSinConfigurar extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Los kilos del pedido no están bien configurados (config/pedidos.php, kilos).');
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => 'Todavía no se pueden crear pedidos.'], 503);
    }
}
