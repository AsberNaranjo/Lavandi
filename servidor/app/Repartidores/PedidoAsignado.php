<?php

namespace App\Repartidores;

use App\Models\PedidoAsignacion;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Se le asignó un pedido a un repartidor: hay una oferta nueva que espera su respuesta (repartidor-E38). Lo publica
 * App\Repartidores\AsignacionDeRepartidor, en la misma transacción que crea la oferta; una asignación repetida, que no
 * crea nada, no lo publica (repartidor-E39).
 *
 * Se entrega solo cuando la transacción ya se guardó: lo que cuelga de él, el aviso al teléfono del repartidor
 * (App\Avisos\AvisarAlRepartidor; repartidor-E14), nunca ve una asignación que después se deshizo, y su falla no
 * deshace la asignación.
 */
final class PedidoAsignado implements ShouldDispatchAfterCommit
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public readonly PedidoAsignacion $asignacion) {}
}
