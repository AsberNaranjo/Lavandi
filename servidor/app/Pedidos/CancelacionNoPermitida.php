<?php

namespace App\Pedidos;

use App\Http\Resources\PedidoResource;
use App\Models\Pedido;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Su dueño pidió cancelar un pedido que ya no se puede cancelar: pasó el límite (estados-E29) o no está en un estado que
 * se cancele (estados-E30). El pedido, su cobro y su historial no cambiaron.
 *
 * Responde 409 con el mensaje para la persona y el pedido como está, para que la app lo ponga al día. Un pedido de otra
 * cuenta nunca llega aquí: responde 404 antes (ADR-0019, decisión 3).
 */
final class CancelacionNoPermitida extends RuntimeException
{
    public const FUERA_DE_PLAZO = 'Ya pasó la hora para cancelar este pedido: se podía hasta las :hora.';

    public const POR_SU_ESTADO = 'Este pedido ya no se puede cancelar.';

    public function __construct(public readonly Pedido $pedido, PlazoDeCancelacion $plazo)
    {
        parent::__construct($plazo->motivo === PlazoDeCancelacion::FUERA_DE_PLAZO
            ? str_replace(':hora', $plazo->limite->setTimezone($pedido->plaza->zona_horaria)->format('H:i'), self::FUERA_DE_PLAZO)
            : self::POR_SU_ESTADO);
    }

    public function report(): void
    {
        //
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'pedido' => PedidoResource::delPedido($this->pedido),
        ], 409);
    }
}
