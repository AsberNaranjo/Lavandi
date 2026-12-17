<?php

namespace Tests\Feature\Administracion;

use App\Cobro\Desarrollo\CobroSimulado;
use App\Comisiones\ComisionesDeLosPedidos;
use App\Comisiones\PorcentajesDeComision;
use App\Indicadores\Rango;
use App\Models\Lavanderia;
use App\Models\Pedido;
use App\Pedidos\CancelacionDelPedido;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\Indicadores\Soporte\IndicadoresDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * La comisión de cada pedido y las del periodo (NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3, Módulo D #5 y #6;
 * App\Comisiones\ComisionesDeLosPedidos):
 *
 * - la base es el lavado, el precio estimado que se cobró sin el envío (C-296), y el porcentaje, el que le aplicaba a su
 *   lavandería al confirmarse el pago, congelado en el pedido (lecturas provisionales de DD-020);
 * - un cambio de porcentaje no altera los pedidos ya confirmados;
 * - un pedido cancelado o rechazado no causa comisión, y uno sin pagar tampoco.
 *
 * Cada pedido pasa por el camino real: se crea al aceptar el resumen y lo confirma el aviso de la pasarela simulada. El
 * reloj se fija en cada paso. Todo es ficticio: los precios, los porcentajes y las fechas son de prueba; el 20 % es el
 * global de fábrica (C-258).
 *
 * Escenarios: administracion-E15, E16 y E19 · Spec: openspec/changes/administracion/specs/administracion/spec.md
 */
class ComisionDeCadaPedidoTest extends TestCase
{
    use AgendaDePrueba;
    use IndicadoresDePrueba;
    use LavanderiasDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;

    private const MIGRACION = 'database/migrations/2026_12_16_100000_congelar_la_comision_de_los_pedidos.php';

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedido();
    }

    #[TestDox('administracion-E15: al confirmarse el pago, el pedido guarda el porcentaje global vigente, y su comisión es ese porcentaje de su lavado: 20 % de $99.00 son $19.80')]
    public function test_administracion_e15_la_comision_es_el_porcentaje_del_lavado(): void
    {
        $pedido = $this->pedidoConfirmadoEl('2027-03-05 10:00:00');

        $this->assertSame(self::PRECIO_ESTIMADO_DE_PRUEBA, $pedido->monto_estimado);
        $this->assertSame('20.00', $pedido->comision_porcentaje);
        $this->assertSame(
            ['pedidos' => 1, 'lavado' => '99.00', 'comisiones' => '19.80', 'neto' => '79.20'],
            $this->comisiones()->delRango($this->marzo()),
        );
    }

    #[TestDox('administracion-E15: a la lavandería con porcentaje propio se le congela el suyo, no el global')]
    public function test_administracion_e15_la_lavanderia_con_propio_congela_el_suyo(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-03-01 09:00:00', self::ZONA_HORARIA));
        app(PorcentajesDeComision::class)->fijarPropio($this->lavanderia, '10');

        $pedido = $this->pedidoConfirmadoEl('2027-03-05 10:00:00');

        $this->assertSame('10.00', $pedido->comision_porcentaje);
        $this->assertSame('9.90', $this->comisiones()->delRango($this->marzo())['comisiones']);
    }

    #[TestDox('administracion-E15: la base es el lavado sin el envío: un envío en el pedido no entra en la comisión')]
    public function test_administracion_e15_el_envio_no_entra_en_la_base(): void
    {
        $pedido = $this->pedidoConfirmadoEl('2027-03-05 10:00:00');
        DB::table('pedidos')->where('id_pedidos', $pedido->getKey())->update(['envio' => '35.00']);

        $this->assertSame(
            ['pedidos' => 1, 'lavado' => '99.00', 'comisiones' => '19.80', 'neto' => '79.20'],
            $this->comisiones()->delRango($this->marzo()),
        );
    }

    #[TestDox('administracion-E16: si la administración cambia el porcentaje, el pedido ya confirmado conserva el suyo y el que se confirma después lleva el nuevo')]
    public function test_administracion_e16_un_cambio_no_altera_los_pedidos_anteriores(): void
    {
        $antes = $this->pedidoConfirmadoEl('2027-03-05 10:00:00');

        $this->travelTo(CarbonImmutable::parse('2027-03-06 09:00:00', self::ZONA_HORARIA));
        app(PorcentajesDeComision::class)->fijarGlobal('15');

        $despues = $this->pedidoConfirmadoEl('2027-03-07 10:00:00');

        $this->assertSame('20.00', $antes->fresh()->comision_porcentaje);
        $this->assertSame('15.00', $despues->comision_porcentaje);
        // 19.80 del primero y 14.85 del segundo.
        $this->assertSame('34.65', $this->comisiones()->delRango($this->marzo())['comisiones']);
    }

    #[TestDox('administracion-E19: las comisiones del periodo dan la de cada lavandería y la suma de las dos; un pedido cancelado, uno sin pagar y uno pagado en otro mes no cuentan')]
    public function test_administracion_e19_por_lavanderia_y_en_total(): void
    {
        $primera = $this->lavanderia;
        $segunda = $this->otraLavanderia('Lavandería de prueba B', '10');

        $this->pedidoConfirmadoEl('2027-03-05 10:00:00');
        $this->pedidoConfirmadoEl('2027-03-06 10:00:00');
        $this->pedidoSinPagarEl('2027-03-07 10:00:00');
        $this->cancelar($this->pedidoConfirmadoEl('2027-03-08 08:00:00'));
        $this->pedidoConfirmadoEl('2027-04-02 10:00:00');
        $this->lavanderia = $segunda;
        $this->pedidoConfirmadoEl('2027-03-09 10:00:00');

        $this->assertSame(
            [
                $primera->id_publico => ['lavanderia' => $primera->nombre, 'plaza' => $this->plaza->nombre, 'pedidos' => 2, 'lavado' => '198.00', 'comisiones' => '39.60', 'neto' => '158.40'],
                $segunda->id_publico => ['lavanderia' => 'Lavandería de prueba B', 'plaza' => $this->plaza->nombre, 'pedidos' => 1, 'lavado' => '99.00', 'comisiones' => '9.90', 'neto' => '89.10'],
            ],
            $this->comisiones()->porLavanderia($this->marzo()),
        );
        $this->assertSame(
            ['pedidos' => 3, 'lavado' => '297.00', 'comisiones' => '49.50', 'neto' => '247.50'],
            $this->comisiones()->delRango($this->marzo()),
        );
    }

    #[TestDox('administracion-E19: el día de la comisión es el de la confirmación del pago en la hora de la plaza, como el de los ingresos: el de las 23:30 del 31 de marzo cuenta en marzo')]
    public function test_administracion_e19_el_dia_es_el_de_la_plaza(): void
    {
        $this->pedidoConfirmadoEl('2027-03-31 23:30:00');

        $this->assertSame(1, $this->comisiones()->delRango($this->marzo())['pedidos']);
        $this->assertSame([], $this->comisiones()->porLavanderia(Rango::deLosFiltros(['desde' => '2027-04-01', 'hasta' => '2027-04-30'])));
    }

    #[TestDox('administracion-E19: sin pedidos que causen comisión, el periodo da 0 pedidos, $0.00 y ninguna lavandería')]
    public function test_administracion_e19_sin_pedidos_todo_es_cero(): void
    {
        $this->assertSame(
            ['pedidos' => 0, 'lavado' => '0.00', 'comisiones' => '0.00', 'neto' => '0.00'],
            $this->comisiones()->delRango($this->marzo()),
        );
        $this->assertSame([], $this->comisiones()->porLavanderia($this->marzo()));
    }

    #[TestDox('administracion-E16: la migración congela en los pedidos ya confirmados el porcentaje que les aplicaba en su confirmación, del historial; no toca uno que ya lo tiene ni uno sin pagar')]
    public function test_administracion_e16_la_migracion_congela_los_confirmados_de_antes(): void
    {
        $delGlobal = $this->pedidoConfirmadoEl('2027-03-05 10:00:00');
        $this->travelTo(CarbonImmutable::parse('2027-03-06 09:00:00', self::ZONA_HORARIA));
        app(PorcentajesDeComision::class)->fijarPropio($this->lavanderia, '12.5');
        $delPropio = $this->pedidoConfirmadoEl('2027-03-07 10:00:00');
        $yaCongelado = $this->pedidoConfirmadoEl('2027-03-08 10:00:00');
        $sinPagar = $this->pedidoSinPagarEl('2027-03-09 10:00:00');
        // Como antes de este cambio: los confirmados sin porcentaje, salvo uno que ya lo tiene.
        DB::table('pedidos')->whereIn('id_pedidos', [$delGlobal->getKey(), $delPropio->getKey()])->update(['comision_porcentaje' => null]);
        DB::table('pedidos')->where('id_pedidos', $yaCongelado->getKey())->update(['comision_porcentaje' => '30.00']);

        (require base_path(self::MIGRACION))->up();

        $this->assertSame('20.00', $delGlobal->fresh()->comision_porcentaje);
        $this->assertSame('12.50', $delPropio->fresh()->comision_porcentaje);
        $this->assertSame('30.00', $yaCongelado->fresh()->comision_porcentaje);
        $this->assertNull($sinPagar->fresh()->comision_porcentaje);
    }

    private function comisiones(): ComisionesDeLosPedidos
    {
        return app(ComisionesDeLosPedidos::class);
    }

    private function marzo(): Rango
    {
        return Rango::deLosFiltros(['desde' => '2027-03-01', 'hasta' => '2027-03-31', 'granularidad' => 'mes']);
    }

    /**
     * Otra lavandería de la plaza de prueba, con el mismo horario y el mismo precio por kilo, y su porcentaje propio
     * desde antes de los pedidos.
     */
    private function otraLavanderia(string $nombre, string $porcentaje): Lavanderia
    {
        $otra = $this->lavanderiaConHorario(
            $this->plaza,
            array_map(fn (int $dia): array => [$dia, '09:00', '13:00'], range(self::LUNES, self::DOMINGO)),
        );
        $otra->forceFill(['nombre' => $nombre])->save();
        $this->servicioDePrueba($otra, 'estandar', self::PRECIO_POR_KILO);

        $this->travelTo(CarbonImmutable::parse('2027-03-01 09:00:00', self::ZONA_HORARIA));
        app(PorcentajesDeComision::class)->fijarPropio($otra, $porcentaje);

        return $otra->fresh();
    }

    /**
     * Su dueño cancela el pedido antes del límite, por la operación real: se le devuelve todo lo que pagó.
     */
    private function cancelar(Pedido $pedido): void
    {
        app(CancelacionDelPedido::class)->cancelar($pedido->load('estado'), $pedido->usuario);

        $this->assertSame('cancelado', $pedido->fresh()->estado->codigo);
    }
}
