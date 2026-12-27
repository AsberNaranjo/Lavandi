<?php

namespace App\Comisiones;

use App\Finanzas\Ingresos;
use App\Indicadores\Rango;
use App\Models\EstadoPedido;
use App\Models\Pago;
use Illuminate\Database\Query\Builder;

/**
 * La comisión de cada pedido y las comisiones del periodo, por socio lavandería y en total (NSV-2026-001-v8.pdf:19:ANEXO
 * A, Sección A.3, Módulo D #5 y #6, "Porcentaje de comisión por socio o global" e "Ingresos por periodo, comisiones y
 * conciliación"; NSV-2026-001-v8.pdf:22:ANEXO A, Sección A.5, categoría Financiero; administracion-E15, E16 y E19;
 * indicadores-E18; historial-lavanderia-E03 y E07).
 *
 * Es la única regla de la comisión: el reporte financiero, el indicador F-I10, sus descargas, el historial y las
 * estadísticas de la lavandería leen de aquí, para que nunca difieran.
 *
 * - La base es el lavado del pedido: lo que se le cobra sin el envío (C-296: el envío no entra en el precio estimado ni
 *   en el cobro mientras DD-022 no tenga respuesta). Es pedidos.monto_final si un ajuste al pesar lo llega a fijar
 *   (DD-012, que hoy nada escribe) y, si no, pedidos.monto_estimado, el precio estimado que se cobró. El envío vive
 *   aparte, en pedidos.envio, y no entra. Lectura provisional de DD-020 ("sobre qué base"), recomendación de Claude; la
 *   DD sigue abierta.
 * - El porcentaje es el que le aplicaba a la lavandería del pedido cuando la pasarela confirmó el pago
 *   (App\Comisiones\PorcentajesDeComision::queAplica(): el propio de la lavandería, si no el global de 20 % de C-258), y
 *   queda congelado en pedidos.comision_porcentaje (App\Pedidos\ConfirmacionDePedido). Un cambio de porcentaje rige para
 *   los pedidos que se confirman después: no altera los anteriores (administracion-E16). Lectura provisional de DD-020
 *   ("desde cuándo aplica un cambio"), recomendación de Claude; la DD sigue abierta. Sin porcentaje congelado, como un
 *   pedido confirmado cuando no regía ninguno, la comisión es 0 (administracion-E11).
 * - La comisión es el lavado por el porcentaje, redondeada a centavos en la base (round de PostgreSQL: la mitad se aleja
 *   del cero). El dinero viaja como texto con dos decimales: nunca pasa por un flotante.
 * - Un pedido cancelado o rechazado no causa comisión: en los dos se le devuelve al usuario todo lo que pagó (C-259,
 *   C-289; lectura provisional de DD-103). Lectura provisional, recomendación de Claude, ligada a DD-020.
 * - Quién absorbe la comisión que retiene la pasarela es DD-013 (administracion-E22): no se descuenta aquí.
 *
 * Las comisiones del periodo son las de los cobros que la pasarela confirmó en ese periodo, por el día de la confirmación
 * en la hora de la plaza, como los ingresos (App\Finanzas\Ingresos): la misma fecha y los mismos pagos, para que las dos
 * cifras del reporte se lean juntas. Cuenta todas las plazas: la administración las ve todas.
 */
final class ComisionesDeLosPedidos
{
    /** El lavado de un pedido, la base de su comisión: lo que se le cobra sin el envío. */
    public const LAVADO = 'coalesce(pedidos.monto_final, pedidos.monto_estimado, 0)';

    /** La comisión de un pedido: su lavado por su porcentaje congelado, a centavos. */
    public const COMISION = 'round(coalesce(pedidos.monto_final, pedidos.monto_estimado, 0) * coalesce(pedidos.comision_porcentaje, 0) / 100, 2)';

    /** Lo que le queda a la lavandería de un pedido: su lavado menos la comisión. */
    public const NETO = '('.self::LAVADO.' - '.self::COMISION.')';

    /** La clave del renglón del total en tabla(). */
    public const TOTAL = 'total';

    /** Los estados en que el pedido no causa comisión: se le devolvió al usuario lo que pagó. */
    public const SIN_COMISION = [EstadoPedido::CANCELADO, EstadoPedido::RECHAZADO];

    /**
     * Las tres sumas del periodo, en el orden en que se leen: el lavado cobrado, la comisión y lo que les queda a las
     * lavanderías, con dos decimales y "0.00" sin pedidos.
     */
    private const SUMAS = [
        'lavado' => 'coalesce(sum('.self::LAVADO.'), 0)::numeric(12,2)',
        'comisiones' => 'coalesce(sum('.self::COMISION.'), 0)::numeric(12,2)',
        'neto' => 'coalesce(sum('.self::NETO.'), 0)::numeric(12,2)',
    ];

    /**
     * Todo el rango: cuántos pedidos causan comisión, cuánto suma su lavado, su comisión y lo que les queda a las
     * lavanderías.
     *
     * @return array{pedidos: int, lavado: string, comisiones: string, neto: string}
     */
    public function delRango(Rango $rango): array
    {
        $fila = $this->conSumas($this->cobrosDelRango($rango))->first();

        return self::cifras($fila);
    }

    /**
     * Una fila por lavandería con pedidos que causan comisión en el rango, por su id_publico: su nombre, su plaza,
     * cuántos pedidos, su lavado, la comisión y lo que le queda. De la que más comisión dejó a la que menos; con la misma,
     * por nombre. Una lavandería dada de baja sigue apareciendo con lo suyo: es historial.
     *
     * @return array<string, array{lavanderia: string, plaza: string, pedidos: int, lavado: string, comisiones: string, neto: string}>
     */
    public function porLavanderia(Rango $rango): array
    {
        $filas = $this->conSumas($this->cobrosDelRango($rango))
            ->join('lavanderias', 'lavanderias.id_lavanderias', '=', 'pedidos.id_lavanderias')
            ->addSelect('lavanderias.id_publico', 'lavanderias.nombre as lavanderia', 'plazas.nombre as plaza')
            ->groupBy('lavanderias.id_lavanderias', 'lavanderias.id_publico', 'lavanderias.nombre', 'plazas.nombre')
            ->orderByDesc('comisiones')
            ->orderBy('lavanderias.nombre')
            ->orderBy('lavanderias.id_lavanderias')
            ->get();

        $porLavanderia = [];

        foreach ($filas as $fila) {
            $porLavanderia[(string) $fila->id_publico] = [
                'lavanderia' => (string) $fila->lavanderia,
                'plaza' => (string) $fila->plaza,
                ...self::cifras($fila),
            ];
        }

        return $porLavanderia;
    }

    /**
     * La tabla de las comisiones del rango, como la muestran el panel y su descarga: una fila por lavandería, de
     * porLavanderia(), y al final el total, de delRango(), con la clave TOTAL. Sin pedidos que causen comisión, vacía.
     *
     * @return array<string, array{lavanderia: string, plaza: string|null, pedidos: int, lavado: string, comisiones: string, neto: string}>
     */
    public function tabla(Rango $rango): array
    {
        $lavanderias = $this->porLavanderia($rango);

        return $lavanderias === [] ? [] : [
            ...$lavanderias,
            self::TOTAL => ['lavanderia' => 'Total', 'plaza' => null, ...$this->delRango($rango)],
        ];
    }

    /**
     * Los cobros que la pasarela confirmó en el rango, con su pedido, cuyo pedido causa comisión.
     */
    private function cobrosDelRango(Rango $rango): Builder
    {
        return Ingresos::pagosConfirmados()
            ->join('pedidos', 'pedidos.id_pedidos', '=', 'pagos.id_pedidos')
            ->join('estados_pedido', 'estados_pedido.id_estados_pedido', '=', 'pedidos.id_estados_pedido')
            ->where('pagos.tipo', Pago::COBRO)
            ->whereNotIn('estados_pedido.codigo', self::SIN_COMISION)
            ->whereRaw(Ingresos::FECHA_DEL_INGRESO.' between ? and ?', [$rango->desde->toDateString(), $rango->hasta->toDateString()]);
    }

    private function conSumas(Builder $cobros): Builder
    {
        $cobros->selectRaw('count(*) as pedidos');

        foreach (self::SUMAS as $columna => $suma) {
            $cobros->selectRaw("{$suma} as {$columna}");
        }

        return $cobros;
    }

    /**
     * @return array{pedidos: int, lavado: string, comisiones: string, neto: string}
     */
    private static function cifras(?object $fila): array
    {
        return [
            'pedidos' => (int) ($fila->pedidos ?? 0),
            'lavado' => (string) ($fila->lavado ?? '0.00'),
            'comisiones' => (string) ($fila->comisiones ?? '0.00'),
            'neto' => (string) ($fila->neto ?? '0.00'),
        ];
    }
}
