<?php

namespace Tests\Feature\Repartidor;

use App\Models\ParametroPlaza;
use App\Models\Plaza;
use App\Models\Repartidor;
use App\Models\Rol;
use App\Models\Usuario;
use App\Repartidores\AsignacionDeRepartidor;
use App\Repartidores\RespuestaDelRepartidor;
use App\Repartidores\TarifaPorEntrega;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\Estados\Soporte\EstadosDePrueba;
use Tests\Feature\Historial\Soporte\HistorialDePrueba;
use Tests\Feature\PedidosLavanderia\Soporte\PedidosDeLaLavanderiaDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\Feature\Repartidor\Soporte\RepartidorDePrueba;
use Tests\TestCase;

/**
 * El monto de cada entrega del repartidor y su ingreso total acumulado (NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3,
 * Módulo C #4 y #5): la tarifa por entrega de su plaza, fijada en el pedido cuando él lo acepta, y la suma de las de sus
 * entregas completadas. Implementación provisional de C-318, el mecanismo B de vault/negocio/propuesta-pago-al-
 * repartidor.md; DD-019 sigue abierta y la tarifa de estas pruebas es de prueba. La app informa: el contrato excluye
 * liquidar o dispersar pagos (exclusiones del Módulo C).
 *
 * El jueves de prueba es el 3 de diciembre de 2026; la plaza de prueba está en UTC-6.
 *
 * Escenarios: repartidor-E26, E29 y E46 a E49 · Spec: openspec/changes/repartidor/specs/repartidor/spec.md · Tarea 3.9
 */
class MontosTest extends TestCase
{
    use AgendaDePrueba;
    use EstadosDePrueba;
    use HistorialDePrueba;
    use LavanderiasDePrueba;
    use PedidosDeLaLavanderiaDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;
    use RepartidorDePrueba;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedido();
    }

    #[TestDox('repartidor-E26: con una tarifa por entrega de $35.00 en su plaza, la entrega que aceptó lleva "35.00" en su historial')]
    public function test_repartidor_e26_la_entrega_lleva_la_tarifa_de_su_plaza(): void
    {
        $this->tarifaPorEntrega($this->plaza, '35.00');
        $repartidor = $this->repartidorActivo();

        $entregado = $this->entregaDe($repartidor, $this->pedidoConfirmadoEl($this->cuentaDeUsuario(), '2026-12-03'), '2026-12-03 13:00');

        $this->assertSame('35.00', $entregado->fresh()->monto_repartidor);
        $this->historialDelRepartidor($repartidor)
            ->assertOk()
            ->assertJsonPath('pedidos.0.id_publico', $entregado->id_publico)
            ->assertJsonPath('pedidos.0.monto_de_la_entrega', '35.00')
            ->assertJsonPath('de_una_lavanderia', false);
    }

    #[TestDox('repartidor-E26 y E47: la cifra es la que regía al aceptar: si la plaza cambia su tarifa antes de la entrega, esa entrega sigue en $35.00, y la que se acepta después lleva $40.00')]
    public function test_repartidor_e26_la_cifra_es_la_que_regia_al_aceptar(): void
    {
        $this->tarifaPorEntrega($this->plaza, '35.00', hasta: '2026-12-02 18:00:00+00');
        $this->tarifaPorEntrega($this->plaza, '40.00', desde: '2026-12-02 18:00:00+00');
        $repartidor = $this->repartidorActivo();
        $cuenta = $this->cuentaDeUsuario();

        // Lo acepta el martes, con $35.00, y lo entrega el jueves, cuando ya rige $40.00.
        $antes = $this->pedidoConfirmadoEl($cuenta, '2026-12-01');
        $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00', $this->plaza->zona_horaria));
        $this->aceptarComoLaLavanderia($antes);
        $this->repartidorQueLoAcepta($antes, $repartidor);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 12:00', $this->plaza->zona_horaria));
        $this->llevarHastaEntregado($antes);

        $despues = $this->entregaDe($repartidor, $this->pedidoConfirmadoEl($cuenta, '2026-12-03'), '2026-12-03 13:00');

        $this->assertSame('35.00', $antes->fresh()->monto_repartidor);
        $this->assertSame('40.00', $despues->fresh()->monto_repartidor);
        $montos = collect($this->historialDelRepartidor($repartidor)->assertOk()->json('pedidos'))
            ->pluck('monto_de_la_entrega', 'id_publico');
        $this->assertSame([$despues->id_publico => '40.00', $antes->id_publico => '35.00'], $montos->all());
    }

    #[TestDox('repartidor-E29: con dos entregas de $35.00 y una de antes de que la plaza tuviera tarifa, el ingreso total acumulado es "70.00" y hay 1 entrega sin monto')]
    public function test_repartidor_e29_el_ingreso_total_acumulado(): void
    {
        $this->tarifaPorEntrega($this->plaza, '35.00', desde: '2026-12-02 00:00:00+00');
        $repartidor = $this->repartidorActivo();
        $cuenta = $this->cuentaDeUsuario();

        $this->entregaDe($repartidor, $this->pedidoConfirmadoEl($cuenta, '2026-11-30'), '2026-11-30 12:00');
        $this->entregaDe($repartidor, $this->pedidoConfirmadoEl($cuenta, '2026-12-02'), '2026-12-02 12:00');
        $this->entregaDe($repartidor, $this->pedidoConfirmadoEl($cuenta, '2026-12-03'), '2026-12-03 12:00');

        $this->elRelojEn('2026-12-03 20:00');

        $this->estadisticasDelRepartidor($repartidor)
            ->assertOk()
            ->assertExactJson([
                'entregas_del_dia' => 1,
                'entregas_de_la_semana' => 3,
                'calificacion_promedio' => null,
                'numero_de_calificaciones' => 0,
                'ingreso_acumulado' => '70.00',
                'entregas_sin_monto' => 1,
                'de_una_lavanderia' => false,
            ]);
    }

    #[TestDox('repartidor-E29: el acumulado no se reinicia: suma las entregas de semanas y meses anteriores, y solo las suyas')]
    public function test_repartidor_e29_el_acumulado_no_se_reinicia_y_es_solo_suyo(): void
    {
        $this->tarifaPorEntrega($this->plaza, '35.50');
        $repartidor = $this->repartidorActivo();
        $otro = $this->repartidorActivo();
        $cuenta = $this->cuentaDeUsuario();

        $this->entregaDe($repartidor, $this->pedidoConfirmadoEl($cuenta, '2026-10-15'), '2026-10-15 12:00');
        $this->entregaDe($repartidor, $this->pedidoConfirmadoEl($cuenta, '2026-12-03'), '2026-12-03 12:00');
        $this->entregaDe($otro, $this->pedidoConfirmadoEl($cuenta, '2026-12-03'), '2026-12-03 12:30');

        $this->elRelojEn('2026-12-03 20:00');

        $this->estadisticasDelRepartidor($repartidor)->assertOk()
            ->assertJsonPath('ingreso_acumulado', '71.00')
            ->assertJsonPath('entregas_sin_monto', 0);
        $this->estadisticasDelRepartidor($otro)->assertOk()->assertJsonPath('ingreso_acumulado', '35.50');
    }

    #[TestDox('repartidor-E46: en una plaza sin tarifa vigente, la entrega queda sin monto: null en el historial, "0.00" de ingreso y 1 entrega sin monto')]
    public function test_repartidor_e46_una_plaza_sin_tarifa_no_inventa_una_cifra(): void
    {
        // Una tarifa que ya venció no rige.
        $this->tarifaPorEntrega($this->plaza, '35.00', hasta: '2026-11-01 00:00:00+00');
        $repartidor = $this->repartidorActivo();

        $entregado = $this->entregaDe($repartidor, $this->pedidoConfirmadoEl($this->cuentaDeUsuario(), '2026-12-03'), '2026-12-03 13:00');

        $this->assertNull($entregado->fresh()->monto_repartidor);
        $this->historialDelRepartidor($repartidor)->assertOk()->assertJsonPath('pedidos.0.monto_de_la_entrega', null);
        $this->elRelojEn('2026-12-03 20:00');
        $this->estadisticasDelRepartidor($repartidor)->assertOk()
            ->assertJsonPath('ingreso_acumulado', '0.00')
            ->assertJsonPath('entregas_sin_monto', 1);
    }

    #[TestDox('repartidor-E46: sin ninguna entrega, el ingreso acumulado es "0.00" y no hay entregas sin monto')]
    public function test_repartidor_e46_sin_entregas(): void
    {
        $repartidor = $this->repartidorActivo();

        $this->estadisticasDelRepartidor($repartidor)->assertOk()
            ->assertJsonPath('ingreso_acumulado', '0.00')
            ->assertJsonPath('entregas_sin_monto', 0);
    }

    #[TestDox('repartidor-E46: una fila de tarifa que entró sin el modelo y no vale se ignora: la entrega queda sin monto')]
    public function test_repartidor_e46_una_tarifa_que_no_vale_no_cuenta(): void
    {
        DB::table('parametros_plaza')->insert([
            'id_plazas' => $this->plaza->getKey(),
            'clave' => TarifaPorEntrega::CLAVE,
            'valor' => json_encode(['pesos' => 'treinta']),
            'vigente_desde' => '2026-01-01 00:00:00+00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $repartidor = $this->repartidorActivo();

        $entregado = $this->entregaDe($repartidor, $this->pedidoConfirmadoEl($this->cuentaDeUsuario(), '2026-12-03'), '2026-12-03 13:00');

        $this->assertNull($entregado->fresh()->monto_repartidor);
    }

    #[TestDox('repartidor-E47: si el pedido se le pasa a otro repartidor, deja de tener monto hasta que el nuevo lo acepta, y entonces lleva la tarifa de ese momento')]
    public function test_repartidor_e47_reasignar_vacia_el_monto_hasta_la_nueva_aceptacion(): void
    {
        $this->tarifaPorEntrega($this->plaza, '35.00', hasta: '2026-12-03 18:30:00+00');
        $this->tarifaPorEntrega($this->plaza, '40.00', desde: '2026-12-03 18:30:00+00');
        $primero = $this->repartidorActivo();
        $segundo = $this->repartidorActivo();
        $administracion = Usuario::factory()->conRol(Rol::ADMINISTRACION)->create();

        $pedido = $this->pedidoConfirmadoEl($this->cuentaDeUsuario(), '2026-12-03');
        $this->travelTo(CarbonImmutable::parse('2026-12-03 12:00', $this->plaza->zona_horaria));
        $this->aceptarComoLaLavanderia($pedido);
        $this->repartidorQueLoAcepta($pedido, $primero);
        $this->assertSame('35.00', $pedido->fresh()->monto_repartidor);

        $this->travelTo(CarbonImmutable::parse('2026-12-03 12:45', $this->plaza->zona_horaria));
        app(AsignacionDeRepartidor::class)->asignar($pedido, $segundo, $administracion);
        $this->assertNull($pedido->fresh()->monto_repartidor);

        app(RespuestaDelRepartidor::class)->aceptar($pedido, $segundo);
        $this->assertSame('40.00', $pedido->fresh()->monto_repartidor);
    }

    #[TestDox('repartidor-E47: rechazar la oferta no fija ningún monto')]
    public function test_repartidor_e47_rechazar_no_fija_monto(): void
    {
        $this->tarifaPorEntrega($this->plaza, '35.00');
        $repartidor = $this->repartidorActivo();
        $pedido = $this->pedidoConfirmadoEl($this->cuentaDeUsuario(), '2026-12-03');
        $this->aceptarComoLaLavanderia($pedido);
        $this->ofrecerA($pedido, $repartidor);

        app(RespuestaDelRepartidor::class)->rechazar($pedido, $repartidor, 'No llego a tiempo.');

        $this->assertNull($pedido->fresh()->monto_repartidor);
    }

    #[TestDox('repartidor-E48: el historial y las estadísticas dicen si el repartidor es de una lavandería, para que la app diga que su pago lo acuerda con ella')]
    public function test_repartidor_e48_dice_si_es_de_una_lavanderia(): void
    {
        $propio = Repartidor::factory()->deLaLavanderia($this->lavanderia)->create();
        $independiente = $this->repartidorActivo();

        $this->historialDelRepartidor($propio)->assertOk()->assertExactJson(['pedidos' => [], 'de_una_lavanderia' => true]);
        $this->historialDelRepartidor($independiente)->assertOk()->assertExactJson(['pedidos' => [], 'de_una_lavanderia' => false]);
        $this->estadisticasDelRepartidor($propio)->assertOk()->assertJsonPath('de_una_lavanderia', true);
        $this->estadisticasDelRepartidor($independiente)->assertOk()->assertJsonPath('de_una_lavanderia', false);
    }

    #[TestDox('repartidor-E49: la tarifa se valida al guardarse: un número, un negativo o sin dos decimales no se guardan, con su mensaje; "35.00" sí')]
    public function test_repartidor_e49_la_tarifa_se_valida_al_guardarse(): void
    {
        foreach ([['pesos' => 35], ['pesos' => '-5.00'], ['pesos' => '35'], ['pesos' => '35.5'], ['monto' => '35.00'], []] as $valor) {
            try {
                $this->tarifaPorEntrega($this->plaza, null, valor: $valor);
                $this->fail('Se guardó una tarifa que no vale: '.json_encode($valor));
            } catch (ValidationException $error) {
                $this->assertContains(
                    'La tarifa por entrega va en pesos con dos decimales, como {"pesos": "35.00"}.',
                    $error->validator->errors()->all(),
                );
            }
        }

        $this->assertSame(0, ParametroPlaza::query()->where('clave', TarifaPorEntrega::CLAVE)->count());
        $this->assertSame(['pesos' => '35.00'], $this->tarifaPorEntrega($this->plaza, '35.00')->fresh()->valor);
    }

    #[TestDox('repartidor-E49: la base no acepta un monto del repartidor negativo')]
    public function test_repartidor_e49_la_base_no_acepta_un_monto_negativo(): void
    {
        $pedido = $this->pedidoConfirmadoEl($this->cuentaDeUsuario(), '2026-12-03');

        $this->expectException(QueryException::class);

        DB::table('pedidos')->where('id_pedidos', $pedido->getKey())->update(['monto_repartidor' => -1]);
    }

    /**
     * La tarifa por entrega de la plaza, con su vigencia. Con $valor, se guarda ese valor tal cual.
     *
     * @param  array<string, mixed>|null  $valor
     */
    private function tarifaPorEntrega(
        Plaza $plaza,
        ?string $pesos,
        string $desde = '2026-01-01 00:00:00+00',
        ?string $hasta = null,
        ?array $valor = null,
    ): ParametroPlaza {
        return $plaza->parametros()->create([
            'clave' => TarifaPorEntrega::CLAVE,
            'valor' => $valor ?? ['pesos' => $pesos],
            'vigente_desde' => $desde,
            'vigente_hasta' => $hasta,
        ]);
    }

    /**
     * El reloj en ese instante, escrito en la hora de la plaza de prueba de prepararPedido().
     */
    private function elRelojEn(string $instante): void
    {
        $this->travelTo(CarbonImmutable::parse($instante, $this->plaza->zona_horaria));
    }
}
