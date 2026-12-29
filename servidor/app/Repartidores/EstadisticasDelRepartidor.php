<?php

namespace App\Repartidores;

use App\Autorizacion\Autorizacion;
use App\Models\Repartidor;
use App\Pedidos\EstadisticasDeLaLavanderia;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Las estadísticas básicas del repartidor: sus entregas completadas del día y de la semana (NSV-2026-001-v8.pdf:18:ANEXO
 * A, Sección A.3, Módulo C #5; openspec/changes/repartidor/design.md, lectura 5; repartidor-E28).
 *
 * - Cuenta las entregas de su historial (Autorizacion::entregasDelRepartidor()) por el instante de su paso a Entregado
 *   (Pedido::entregados()).
 * - "Del día" y "de la semana" se leen en la zona horaria de la plaza de cada pedido, que es la del repartidor: una
 *   entrega a las 19:30 del jueves en la plaza es del jueves, aunque en UTC ya sea el viernes. La semana va de lunes a
 *   domingo (date_trunc('week') de PostgreSQL empieza en lunes), como las de la lavandería
 *   (App\Pedidos\EstadisticasDeLaLavanderia).
 *
 * - La calificación promedio es la de las calificaciones que recibió él (C-200; M12 de la auditoría del 2026-12-07,
 *   C-263), con la cuenta de App\Pedidos\EstadisticasDeLaLavanderia::promedio(). La misma la ve la administración en
 *   su ficha (promedioDe()).
 *
 * - El ingreso total acumulado (repartidor-E29) es la suma de los montos de esas mismas entregas, los que se fijaron en
 *   cada pedido al aceptarlo (pedidos.monto_repartidor; App\Repartidores\TarifaPorEntrega), desde su alta y sin
 *   reiniciarse, en pesos con dos decimales: "0.00" si no suma nada. Las que quedaron sin monto, porque su plaza no
 *   tenía tarifa, no suman y se cuentan aparte (repartidor-E46). Implementación provisional de C-318; DD-019 sigue
 *   abierta. Es informativo: no es una liquidación, que el contrato excluye del Módulo C.
 */
final class EstadisticasDelRepartidor
{
    public function __construct(private readonly Autorizacion $autorizacion) {}

    /**
     * Los conteos del repartidor en ese instante; sin instante, ahora.
     *
     * @return array{entregas_del_dia: int, entregas_de_la_semana: int, calificacion_promedio: float|null, numero_de_calificaciones: int, ingreso_acumulado: string, entregas_sin_monto: int}
     */
    public function de(Repartidor $repartidor, ?CarbonImmutable $ahora = null): array
    {
        // El instante va como parámetro y no como now() de la base: el reloj es el de la aplicación.
        $instante = ($ahora ?? CarbonImmutable::now())->utc()->toIso8601String();

        $entregas = $this->autorizacion->entregasDelRepartidor($repartidor)
            ->entregados()
            ->join('plazas', 'plazas.id_plazas', '=', 'pedidos.id_plazas')
            ->addSelect('plazas.zona_horaria');

        $conteos = DB::query()
            ->fromSub($entregas, 'entregas')
            ->selectRaw(
                'count(*) filter (where (entregado_en at time zone zona_horaria)::date
                    = (cast(? as timestamptz) at time zone zona_horaria)::date) as entregas_del_dia',
                [$instante],
            )
            ->selectRaw(
                "count(*) filter (where date_trunc('week', entregado_en at time zone zona_horaria)
                    = date_trunc('week', cast(? as timestamptz) at time zone zona_horaria)) as entregas_de_la_semana",
                [$instante],
            )
            // Con escala 2 aunque no sume nada: "0.00", no "0".
            ->selectRaw('cast(coalesce(sum(monto_repartidor), 0) as numeric(14, 2)) as ingreso_acumulado')
            ->selectRaw('count(*) filter (where monto_repartidor is null) as entregas_sin_monto')
            ->sole();

        return [
            'entregas_del_dia' => (int) $conteos->entregas_del_dia,
            'entregas_de_la_semana' => (int) $conteos->entregas_de_la_semana,
            ...self::promedioDe($repartidor),
            'ingreso_acumulado' => (string) $conteos->ingreso_acumulado,
            'entregas_sin_monto' => (int) $conteos->entregas_sin_monto,
        ];
    }

    /**
     * El promedio de las calificaciones que recibió el repartidor, de 1 a 5 con dos decimales, y cuántas son; sin
     * ninguna, null y 0. La de la lavandería del mismo pedido no es suya.
     *
     * @return array{calificacion_promedio: float|null, numero_de_calificaciones: int}
     */
    public static function promedioDe(Repartidor $repartidor): array
    {
        return EstadisticasDeLaLavanderia::promedio($repartidor->calificaciones()->getQuery());
    }
}
