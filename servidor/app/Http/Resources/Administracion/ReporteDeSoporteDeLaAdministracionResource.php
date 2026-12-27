<?php

namespace App\Http\Resources\Administracion;

use App\Models\ReporteSoporte;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un reporte de Soporte como lo ve la administración en la app (hallazgo M13; lectura provisional de DD-108): lo que
 * escribió la persona, su estado, cuándo llegó y cuándo se atendió, quién lo mandó con su correo y su teléfono, su pedido
 * y su plaza. Va igual en la lista y en la ficha. La forma exacta está en
 * App\Http\Controllers\Api\Administracion\ReportesDeSoporteController.
 *
 * Nunca las llaves internas (ADR-0016, regla 5): el reporte, la cuenta y el pedido van por su id_publico.
 *
 * @mixin ReporteSoporte
 */
class ReporteDeSoporteDeLaAdministracionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $usuario = $this->usuario;
        $pedido = $this->pedido;

        return [
            'id_publico' => $this->id_publico,
            'descripcion' => $this->mensaje,
            'estado' => $this->estado,
            'recibido_en' => $this->created_at->toIso8601ZuluString(),
            'atendido_en' => $this->atendido_en?->toIso8601ZuluString(),
            'usuario' => [
                'id_publico' => $usuario->id_publico,
                'correo' => $usuario->correo,
                'nombre' => $usuario->nombre,
                'telefono' => $usuario->telefono,
            ],
            'pedido' => $pedido === null ? null : ['id_publico' => $pedido->id_publico, 'folio' => $pedido->folio],
            'plaza' => $this->plaza?->nombre,
        ];
    }
}
