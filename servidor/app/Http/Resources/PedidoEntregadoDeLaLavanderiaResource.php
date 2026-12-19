<?php

namespace App\Http\Resources;

use App\Models\Pedido;
use Illuminate\Http\Request;

/**
 * Un pedido en el historial de la lavandería: lo de PedidoEntregadoResource, más su monto (NSV-2026-001-v8.pdf:17:ANEXO
 * A, Sección A.3, Módulo B #4, "Historial: pedidos completados con fecha, monto y calificación"; historial-lavanderia-E03).
 *
 * El monto es el del pedido con la regla de App\Comisiones\ComisionesDeLosPedidos: lo cobrado del lavado sin el envío,
 * el porcentaje de comisión congelado al confirmar el pago, la comisión y lo que le queda a la lavandería. Son lecturas
 * provisionales de DD-020 y DD-013 (las DD siguen abiertas). El historial del repartidor lleva otro, el suyo: la tarifa
 * por entrega (PedidoEntregadoDelRepartidorResource).
 *
 * Espera el pedido leído además con Pedido::conSuComision(), que trae lavado, comision y neto.
 *
 * @mixin Pedido
 */
class PedidoEntregadoDeLaLavanderiaResource extends PedidoEntregadoResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'monto' => [
                'lavado' => (string) $this->lavado,
                'porcentaje' => $this->comision_porcentaje,
                'comision' => (string) $this->comision,
                'neto' => (string) $this->neto,
            ],
        ];
    }
}
