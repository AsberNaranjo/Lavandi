<?php

namespace App\Cobro;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * El cobro del pedido no abre checkout: el pedido no tiene precio estimado con que crearlo, ya está pagado, la pasarela
 * ya lo cobró y falta su aviso, o ya no se puede pagar (pago-E01 y pago-E14). Responde 409 con el motivo y no toca el
 * cobro.
 */
final class CobroQueNoSePaga extends RuntimeException
{
    /**
     * El pedido no tiene cobro y no se le puede crear: no tiene precio estimado, como uno creado antes de pedir los kilos
     * (C-296), o ya no está en el estado previo al pago (pago-E14). La persona lo vuelve a hacer.
     */
    public static function sinPrecioEstimado(): self
    {
        return new self('Este pedido no tiene precio estimado. Hazlo de nuevo para pagarlo.');
    }

    /**
     * El pedido sigue por pagar, pero su ventana de recolección ya empezó: no se paga una recolección cuya hora pasó
     * (pago-E31; App\Pedidos\PagoPendiente).
     */
    public static function horaPasada(): self
    {
        return new self('La hora de recolección de este pedido ya pasó. Haz un pedido nuevo.');
    }

    public static function yaPagado(): self
    {
        return new self('Este pedido ya está pagado.');
    }

    /**
     * La pasarela ya cobró la orden del cobro, pero su aviso todavía no llega: otra orden cobraría dos veces el mismo
     * pedido (auditoria-ub-mode-2026-12-09.md, hallazgo I1; ADR-0024). El cobro queda pagado cuando llegue el aviso.
     */
    public static function pagoPorConfirmar(): self
    {
        return new self('Ya recibimos tu pago; en un momento se confirma tu pedido.');
    }

    /**
     * Vencido o cancelado: lo que pase con el pedido lo fijan DD-056, DD-012 y DD-016.
     */
    public static function yaNoSePaga(): self
    {
        return new self('Este cobro ya no se puede pagar.');
    }

    public function report(): void
    {
        //
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 409);
    }
}
