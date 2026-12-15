<?php

namespace App\Indicadores;

use App\Models\EstadoPedido;
use Illuminate\Support\Facades\DB;

/**
 * El indicador de pedidos por estado (NSV-2026-001-v8.pdf:22:ANEXO A, Sección A.5, categoría Operaciones;
 * indicadores-E04 y E05): cuántos pedidos del rango están activos, cuántos completados y cuántos cancelados, por su
 * estado actual.
 *
 * - Pedido del rango es el que llegó a Confirmado en el rango, en el día de su plaza, como en PedidosTotales
 *   (openspec/changes/indicadores/design.md, lectura 1).
 * - Activo es el confirmado que todavía no se entrega ni se cancela: los estados operativos de Confirmado a En entrega
 *   (ADR-0021 y su adenda). Completado es el entregado.
 * - Cancelado es el pedido que su dueño canceló (cancelado, C-259 y C-289) y el que la lavandería rechazó (rechazado),
 *   como dice indicadores-E05: "cancelados o rechazados". Que el rechazado cuente como cancelado es la lectura
 *   provisional de DD-103, pregunta 4, que sigue abierta; si EL CLIENTE dice otra cosa, cambia CANCELADOS.
 */
final class PedidosPorEstado
{
    /** Los estados del pedido confirmado que todavía no se entrega ni se cancela. */
    public const ACTIVOS = [
        EstadoPedido::CONFIRMADO,
        EstadoPedido::ACEPTADO,
        EstadoPedido::RECOLECTADO,
        EstadoPedido::EN_PROCESO,
        EstadoPedido::LISTO,
        EstadoPedido::EN_ENTREGA,
    ];

    /** El estado del pedido completado. */
    public const COMPLETADOS = [EstadoPedido::ENTREGADO];

    /** Los estados del pedido confirmado que ya no se va a entregar: el cancelado por su dueño y el rechazado. */
    public const CANCELADOS = [EstadoPedido::CANCELADO, EstadoPedido::RECHAZADO];

    /**
     * @return array{activos: int, completados: int, cancelados: int}
     */
    public function delRango(Rango $rango): array
    {
        $fila = DB::table('pedidos')
            ->join('plazas', 'plazas.id_plazas', '=', 'pedidos.id_plazas')
            ->join('estados_pedido', 'estados_pedido.id_estados_pedido', '=', 'pedidos.id_estados_pedido')
            ->whereNotNull('pedidos.confirmado_en')
            ->whereRaw(PedidosTotales::FECHA_DEL_PEDIDO.' between ? and ?', [
                $rango->desde->toDateString(),
                $rango->hasta->toDateString(),
            ])
            ->selectRaw($this->contarLos('activos', self::ACTIVOS), self::ACTIVOS)
            ->selectRaw($this->contarLos('completados', self::COMPLETADOS), self::COMPLETADOS)
            ->selectRaw($this->contarLos('cancelados', self::CANCELADOS), self::CANCELADOS)
            ->first();

        return [
            'activos' => (int) $fila->activos,
            'completados' => (int) $fila->completados,
            'cancelados' => (int) $fila->cancelados,
        ];
    }

    /**
     * @param  list<string>  $codigos
     */
    private function contarLos(string $nombre, array $codigos): string
    {
        $marcas = implode(', ', array_fill(0, count($codigos), '?'));

        return "count(*) filter (where estados_pedido.codigo in ({$marcas})) as {$nombre}";
    }
}
