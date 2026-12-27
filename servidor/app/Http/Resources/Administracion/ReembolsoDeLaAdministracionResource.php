<?php

namespace App\Http\Resources\Administracion;

use App\Models\Reembolso;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un reembolso como lo ve la administración para atenderlo (pago-E27; tarea 6.4): su identificador público, en qué va y
 * por qué lo atiende (efectivo, sin_respuesta o fallido), el monto, con qué se pagó, por qué se reembolsa, cuándo se
 * registró y, si ya se resolvió, cuándo y con qué nota; con el folio de su pedido y su plaza. La forma exacta está en
 * App\Http\Controllers\Api\Administracion\ReembolsosController.
 *
 * Nunca la referencia de la pasarela ni la llave interna (ADR-0016, regla 5). Espera cargados su pago con su pedido y su
 * plaza.
 *
 * @mixin Reembolso
 */
class ReembolsoDeLaAdministracionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id_publico' => $this->id_publico,
            'estado' => $this->estado,
            'razon' => $this->razonPorAtender(),
            // Texto con dos decimales, en pesos: el dinero nunca viaja como flotante.
            'monto' => (string) $this->monto,
            'metodo' => $this->pago->metodo,
            'motivo' => $this->motivo,
            'creado_en' => $this->created_at->utc()->toIso8601ZuluString(),
            'resuelto_en' => $this->resuelto_en?->utc()->toIso8601ZuluString(),
            'nota' => $this->nota,
            'pedido' => [
                'id_publico' => $this->pago->pedido->id_publico,
                'folio' => $this->pago->pedido->folio,
            ],
            'plaza' => ['nombre' => $this->plaza->nombre],
        ];
    }
}
