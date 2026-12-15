<?php

namespace App\Pedidos;

use App\Models\Pedido;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * El pago que espera un pedido por pagar: su monto, el precio estimado (C-296), y si todavía se puede pagar. Lo leen
 * "Mis pedidos" y el detalle del pedido, para ofrecer "Pagar" (pago-E27), y el checkout, que no cobra lo que aquí no se
 * puede pagar (App\Cobro\CheckoutDelCobro). Una sola regla para los tres.
 *
 * Un pedido espera su pago mientras sigue en el estado previo al pago, sin confirmado_en (C-188; ADR-0021). Se puede
 * pagar si tiene su precio estimado y su ventana de recolección todavía no empieza: una ventana que ya empezó no se
 * ofrece al crear el pedido (agenda-E09), y tampoco se paga después. Qué más le pasa a un pedido que no se paga lo fijan
 * DD-012 y DD-123; esta regla no lo cancela ni lo cambia.
 */
final class PagoPendiente
{
    /** No tiene precio estimado, como un pedido creado antes de pedir los kilos (C-296). */
    public const SIN_PRECIO_ESTIMADO = 'sin_precio_estimado';

    /** Su ventana de recolección ya empezó. */
    public const HORA_PASADA = 'hora_de_recoleccion_pasada';

    private function __construct(
        public readonly ?string $monto,
        public readonly ?string $motivo,
    ) {}

    /**
     * El pago que espera el pedido, o null si no espera ninguno: ya se pagó, se canceló o está en otro estado. Espera
     * cargado su estado.
     */
    public static function de(Pedido $pedido, ?CarbonImmutable $ahora = null): ?self
    {
        if ($pedido->confirmado_en !== null || $pedido->estado?->codigo !== config('pedidos.estado_previo_al_pago')) {
            return null;
        }

        $monto = $pedido->monto_estimado === null ? null : (string) $pedido->monto_estimado;
        $ahora ??= CarbonImmutable::now();

        $motivo = match (true) {
            $monto === null || ! BigDecimal::of($monto)->isPositive() => self::SIN_PRECIO_ESTIMADO,
            ! $pedido->ventana_inicio->greaterThan($ahora) => self::HORA_PASADA,
            default => null,
        };

        return new self($monto, $motivo);
    }

    public function sePuede(): bool
    {
        return $this->motivo === null;
    }

    /**
     * Lo que recibe la app: el monto en texto con dos decimales, si se puede pagar y, si no, por qué.
     *
     * @return array{monto: string|null, se_puede: bool, motivo: string|null}
     */
    public function paraLaApp(): array
    {
        return ['monto' => $this->monto, 'se_puede' => $this->sePuede(), 'motivo' => $this->motivo];
    }
}
