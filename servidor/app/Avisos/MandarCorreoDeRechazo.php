<?php

namespace App\Avisos;

use App\Models\EstadoPedido;
use App\Pedidos\EstadoDelPedidoCambiado;
use Illuminate\Support\Facades\Mail;

/**
 * Cuelga de los cambios de estado del pedido y, si la lavandería lo rechazó, pone en cola el correo del rechazo a la
 * dirección de la cuenta dueña (avisos-E23). El evento se entrega ya guardado el rechazo, con su reembolso registrado,
 * así que el correo nunca sale de un rechazo que se deshizo, y su falla no lo deshace.
 */
final class MandarCorreoDeRechazo
{
    public function handle(EstadoDelPedidoCambiado $evento): void
    {
        if ($evento->evento->loadMissing('estado')->estado->codigo !== EstadoPedido::RECHAZADO) {
            return;
        }

        $pedido = $evento->pedido->loadMissing('usuario');

        Mail::to($pedido->usuario->correo)->queue(new CorreoDeRechazo($pedido, $evento->evento));
    }
}
