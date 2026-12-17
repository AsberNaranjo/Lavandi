<?php

namespace Tests\Feature\Pago;

use App\Cobro\CobroQueNoSePaga;
use App\Models\EventoPasarela;
use App\Models\Pago;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\Pago\Soporte\CobrosDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * Lo que la auditoría del 2026-12-09 encontró en el cobro con Conekta y que ninguna pasarela debe repetir
 * (auditoria-ub-mode-2026-12-09.md, hallazgos I1 y L3; ADR-0024), probado con la pasarela simulada, sin proveedor:
 *
 * - I1: a un cobro cuya orden la pasarela ya cobró, aunque su aviso no haya llegado y su checkout haya vencido, no se le
 *   crea otra orden; y el aviso de una orden que ya no es la del cobro lo encuentra por el cobro que la pasarela guarda
 *   en su metadata, sin perder el dinero.
 * - L3: el aviso trae el monto que cobró la pasarela; si no cuadra con el del cobro, el aviso queda con su nota.
 *
 * Además, el aviso de aprobado dice con qué método se pagó, tarjeta o efectivo, porque el checkout ofrece los dos y la
 * persona elige en él (pago-E11).
 *
 * Escenarios: pago-E11, pago-E21, pago-E22 y pago-E23 · Spec: openspec/changes/pago/specs/pago/spec.md · Tarea 3.4
 */
class PagoSinDobleCobroTest extends TestCase
{
    use AgendaDePrueba;
    use CobrosDePrueba;
    use LavanderiasDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;

    private Pago $cobro;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedido();
        $this->cobro = $this->conCheckout($this->cobroPendiente($this->pedidoPorPagar()));
    }

    #[TestDox('pago-E21 (I1): si la pasarela ya cobró la orden del cobro, aunque su aviso no haya llegado y su checkout haya vencido, pedir el checkout otra vez responde 409 y no crea otra orden')]
    public function test_pago_e21_una_orden_ya_cobrada_no_abre_otra(): void
    {
        $orden = $this->cobro->id_pasarela_orden;
        $this->pasarelaSimulada()->acreditar($orden, self::MONTO_DE_PRUEBA);
        $this->pasarelaSimulada()->vencer($orden);

        $this->pedirCheckout()
            ->assertConflict()
            ->assertExactJson(['message' => CobroQueNoSePaga::pagoPorConfirmar()->getMessage()]);

        $this->assertSame($orden, $this->cobro->fresh()->id_pasarela_orden);
        $this->assertSame(Pago::PENDIENTE, $this->cobro->fresh()->estado);
        $this->assertSame(1, $this->ordenesCreadas());
    }

    #[TestDox('pago-E22 (I1): el aviso de aprobado de una orden que ya no es la del cobro lo encuentra por la metadata de la pasarela, lo deja pagado con la orden que se pagó y anota el cambio')]
    public function test_pago_e22_el_aviso_de_una_orden_anterior_encuentra_su_cobro(): void
    {
        $primera = $this->cobro->id_pasarela_orden;
        $this->pasarelaSimulada()->vencer($primera);
        $this->pedirCheckout()->assertOk();
        $segunda = $this->cobro->fresh()->id_pasarela_orden;
        $this->assertNotSame($primera, $segunda);

        $this->avisarDe($primera, 'aprobado')->assertOk();

        $pagado = $this->cobro->fresh();
        $this->assertSame(Pago::PAGADO, $pagado->estado);
        $this->assertSame($primera, $pagado->id_pasarela_orden);
        $this->assertNotNull($pagado->pedido->folio);
        $this->assertSame(
            "El pago llegó por la orden {$primera}, que ya no era la del cobro ({$segunda}): el cobro queda con la orden pagada.",
            EventoPasarela::query()->sole()->error,
        );
    }

    #[TestDox('pago-E22 (I1): si el cobro ya estaba pagado y llega el aprobado de otra de sus órdenes, el cobro no cambia y el aviso queda con la nota del posible doble cobro, para conciliarlo')]
    public function test_pago_e22_un_segundo_pago_de_otra_orden_se_anota(): void
    {
        $primera = $this->cobro->id_pasarela_orden;
        $this->pasarelaSimulada()->vencer($primera);
        $this->pedirCheckout()->assertOk();
        $segunda = $this->cobro->fresh()->id_pasarela_orden;
        $this->avisarDe($segunda, 'aprobado')->assertOk();
        $pagadoEn = $this->cobro->fresh()->pagado_en;

        $this->avisarDe($primera, 'aprobado')->assertOk();

        $this->assertSame($segunda, $this->cobro->fresh()->id_pasarela_orden);
        $this->assertTrue($pagadoEn->eq($this->cobro->fresh()->pagado_en));
        $this->assertSame(
            "El cobro ya estaba pagado con la orden {$segunda}: este pago de la orden {$primera} es otro por el mismo cobro; revisar un posible doble cobro.",
            EventoPasarela::query()->latest('id_eventos_pasarela')->first()->error,
        );
    }

    #[TestDox('pago-E23 (L3): el aviso de aprobado trae el monto que cobró la pasarela; si no cuadra con el del cobro, el cobro queda pagado y el aviso queda con la nota de los dos montos')]
    public function test_pago_e23_el_monto_que_no_cuadra_se_anota(): void
    {
        $this->avisarDe($this->cobro->id_pasarela_orden, 'aprobado', ['monto' => '150.00'])->assertOk();

        $this->assertSame(Pago::PAGADO, $this->cobro->fresh()->estado);
        $this->assertSame(
            'El monto del aviso (150.00) no cuadra con el del cobro ('.self::MONTO_DE_PRUEBA.').',
            EventoPasarela::query()->sole()->error,
        );
    }

    #[TestDox('pago-E23 (L3): con el mismo monto que el cobro, el aviso no lleva nota')]
    public function test_pago_e23_el_monto_que_cuadra_no_se_anota(): void
    {
        $this->avisarDe($this->cobro->id_pasarela_orden, 'aprobado', ['monto' => self::MONTO_DE_PRUEBA])->assertOk();

        $this->assertSame(Pago::PAGADO, $this->cobro->fresh()->estado);
        $this->assertNull(EventoPasarela::query()->sole()->error);
    }

    #[TestDox('pago-E11: el aviso de aprobado dice con qué método se pagó y el cobro lo guarda; sin método en el aviso, el cobro conserva el suyo')]
    public function test_pago_e11_el_cobro_guarda_el_metodo_con_que_se_pago(): void
    {
        $this->avisarDe($this->cobro->id_pasarela_orden, 'aprobado', ['metodo' => Pago::EFECTIVO])->assertOk();
        $this->assertSame(Pago::EFECTIVO, $this->cobro->fresh()->metodo);

        $otro = $this->conCheckout($this->cobroPendiente($this->pedidoPorPagar()));
        $this->avisarDe($otro->id_pasarela_orden, 'aprobado')->assertOk();
        $this->assertSame(Pago::TARJETA, $otro->fresh()->metodo);
    }

    /**
     * La pasarela simulada manda al webhook su aviso de esa orden, con lo que se pase encima.
     *
     * @param  array<string, mixed>  $datos
     */
    private function avisarDe(string $orden, string $tipo, array $datos = []): TestResponse
    {
        $aviso = $this->pasarelaSimulada()->avisoSimulado($orden, $tipo, datos: $datos);

        return $this->avisoCrudo($aviso['cuerpo'], $aviso['cabeceras']);
    }

    private function pedirCheckout(): TestResponse
    {
        $cuenta = $this->cobro->pedido->usuario;
        $this->app['auth']->forgetGuards();

        return $this->withToken($cuenta->createToken('app')->plainTextToken)
            ->postJson('/api/pagos/checkout', ['pedido' => $this->cobro->pedido->id_publico]);
    }

    private function ordenesCreadas(): int
    {
        return count(array_filter(
            $this->pasarelaSimulada()->peticiones(),
            fn (array $peticion): bool => $peticion['operacion'] === 'crear_orden',
        ));
    }
}
