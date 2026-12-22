<?php

namespace App\Repartidores;

use App\Autorizacion\Autorizacion;
use App\Models\EstadoPedido;
use App\Models\Pedido;
use App\Models\PedidoAsignacion;
use App\Models\Repartidor;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Los pedidos que el repartidor ya no lleva sin haberlos entregado (repartidor-E56): los que él rechazó, con el motivo
 * que escribió, y los suyos que su dueño canceló. De cada uno, solo su folio, su ventana y su lavandería: nada del
 * cliente ni de sus direcciones, porque ya no es suyo (repartidor-E16 y E43). Lo entregado va a su historial.
 */
final class PedidosCerradosDelRepartidor
{
    public const RECHAZADO = 'rechazado';

    public const CANCELADO = 'cancelado';

    public function __construct(private readonly Autorizacion $autorizacion) {}

    /**
     * @return list<array<string, mixed>> del que se cerró al último al primero
     */
    public function de(Repartidor $repartidor): array
    {
        $rechazados = $this->autorizacion->ofertasQueRechazo($repartidor)
            ->with(['pedido.plaza', 'pedido.lavanderia'])
            ->orderByDesc('respondido_en')
            ->limit(Pedido::CERRADOS_QUE_SE_MUESTRAN)
            ->get()
            ->map(fn (PedidoAsignacion $oferta): array => $this->fila(
                $oferta->pedido, self::RECHAZADO, $oferta->motivo, $oferta->respondido_en,
            ));

        $cancelados = $this->autorizacion->pedidosDelRepartidor($repartidor)
            ->whereHas('estado', fn (Builder $estado) => $estado->where('codigo', EstadoPedido::CANCELADO))
            ->with(['plaza', 'lavanderia'])
            ->orderByDesc('cancelado_en')
            ->limit(Pedido::CERRADOS_QUE_SE_MUESTRAN)
            ->get()
            ->map(fn (Pedido $pedido): array => $this->fila($pedido, self::CANCELADO, null, $pedido->cancelado_en));

        return $rechazados->toBase()->concat($cancelados->toBase())->sortByDesc('cerrado_en')->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function fila(Pedido $pedido, string $situacion, ?string $motivo, CarbonImmutable $cuando): array
    {
        $inicio = $pedido->plaza->horaLocal($pedido->ventana_inicio);
        $fin = $pedido->plaza->horaLocal($pedido->ventana_fin);

        return [
            'id_publico' => $pedido->id_publico,
            'folio' => $pedido->folio,
            'situacion' => $situacion,
            'motivo' => $motivo,
            'cerrado_en' => $cuando->utc()->toIso8601ZuluString(),
            'ventana' => [
                'inicio' => $inicio->toIso8601String(),
                'fin' => $fin->toIso8601String(),
                'fecha' => $inicio->toDateString(),
                'hora_inicio' => $inicio->format('H:i'),
                'hora_fin' => $fin->format('H:i'),
            ],
            'lavanderia' => ['nombre' => $pedido->lavanderia->nombre],
        ];
    }
}
