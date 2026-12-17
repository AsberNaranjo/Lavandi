<?php

namespace App\Http\Resources;

use App\Models\Pedido;
use App\Pedidos\PagoPendiente;
use App\Pedidos\RepeticionDelPedido;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un pedido en el historial del usuario: su folio, su fecha, su lavandería y su estado (historial-E01;
 * openspec/changes/historial-y-calificacion/specs/historial/spec.md), y su calificación del servicio, si ya lo calificó
 * (historial-E06). Uno que espera su pago no tiene folio y lleva el pago que espera, para pagarlo desde la lista
 * (pago-E31). Y el repartidor que se puede calificar, con su calificación si ya la hizo: solo en un pedido que
 * entregó su repartidor (historial-E11, E14 y E16; C-200). Del repartidor no lleva ningún dato más que esa calificación.
 * Y si su dueño lo puede repetir (historial-E23).
 * La forma exacta está en App\Http\Controllers\Api\PedidosController.
 *
 * La fecha es la de la recolección en la hora de la plaza, la misma que "ventana.fecha" del resumen
 * (App\Http\Resources\PedidoResource; design.md, decisión 1). El estado se nombra como en el resumen. No lleva la llave
 * interna, ni la cuenta, ni la plaza.
 *
 * Espera cargados plaza, lavanderia, estado.paso, calificacionDelServicio y calificacionDelRepartidor, y leído con
 * Pedido::conLaEntregaDeSuRepartidor() (RELACIONES y conLoQueMuestra()).
 *
 * @mixin Pedido
 */
class PedidoDeLaListaResource extends JsonResource
{
    /** Lo que la lista muestra de cada pedido, para cargarlo junto. */
    public const RELACIONES = ['plaza', 'lavanderia', 'estado.paso', 'calificacionDelServicio', 'calificacionDelRepartidor'];

    /**
     * La consulta de pedidos con lo que muestra la lista.
     *
     * @param  Builder<Pedido>  $pedidos
     * @return Builder<Pedido>
     */
    public static function conLoQueMuestra(Builder $pedidos): Builder
    {
        return $pedidos->with(self::RELACIONES)->conLaEntregaDeSuRepartidor();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id_publico' => $this->id_publico,
            'folio' => $this->folio,
            'fecha' => $this->plaza->horaLocal($this->ventana_inicio)->toDateString(),
            'lavanderia' => [
                'id_publico' => $this->lavanderia->id_publico,
                'nombre' => $this->lavanderia->nombre,
            ],
            'estado' => PedidoResource::estadoParaElUsuario($this->estado),
            'calificacion' => $this->calificacionDelServicio === null
                ? null
                : new CalificacionResource($this->calificacionDelServicio),
            'por_pagar' => PagoPendiente::de($this->resource)?->paraLaApp(),
            // Si su dueño lo puede repetir: ya terminó (historial-E23; App\Pedidos\RepeticionDelPedido).
            'se_puede_repetir' => RepeticionDelPedido::sePuede($this->resource),
            // null si no hay repartidor que calificar: sin entregar, sin repartidor o entregado por otra cuenta.
            'repartidor' => $this->entregado_por_su_repartidor
                ? [
                    'calificacion' => $this->calificacionDelRepartidor === null
                        ? null
                        : new CalificacionResource($this->calificacionDelRepartidor),
                ]
                : null,
        ];
    }
}
