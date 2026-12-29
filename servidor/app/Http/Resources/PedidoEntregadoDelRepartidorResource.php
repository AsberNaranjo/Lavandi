<?php

namespace App\Http\Resources;

use App\Models\Pedido;
use Illuminate\Http\Request;

/**
 * Una entrega en el historial del repartidor: lo de PedidoEntregadoResource, más el monto de la entrega
 * (NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3, Módulo C #4, "Entregas completadas con fecha, monto y calificación
 * recibida"; repartidor-E26).
 *
 * El monto es la tarifa por entrega de su plaza que regía cuando él aceptó el pedido, fijada en pedidos.monto_repartidor
 * (App\Repartidores\TarifaPorEntrega), en pesos con dos decimales; null si la plaza no tenía tarifa (repartidor-E46).
 * Implementación provisional de C-318; DD-019 sigue abierta. Es informativo: la app no liquida.
 *
 * @mixin Pedido
 */
class PedidoEntregadoDelRepartidorResource extends PedidoEntregadoResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'monto_de_la_entrega' => $this->monto_repartidor,
        ];
    }
}
