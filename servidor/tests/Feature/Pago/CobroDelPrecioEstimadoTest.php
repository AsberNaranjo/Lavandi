<?php

namespace Tests\Feature\Pago;

use App\Models\EstadoPedido;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Reembolso;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\Pago\Soporte\CobrosDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * El cobro del pedido por su precio estimado (pago-E14; C-296): cuando la persona pide pagar, después de aceptar el
 * resumen y antes de la recolección (C-188, C-197), el primer checkout le crea al pedido su cobro pendiente por el
 * precio estimado, kilos por precio por kilo, sin el envío. Después se paga como cualquier cobro: el aviso de la
 * pasarela lo da por pagado y confirma el pedido, y si su dueño lo cancela a tiempo se le devuelve ese monto.
 *
 * Todo pasa por el camino real, con la pasarela simulada: el resumen por POST /api/pedidos, el checkout por
 * POST /api/pagos/checkout, el aviso por el webhook y la cancelación por POST /api/pedidos/{id}/cancelar. En el
 * resumen de prueba van 5.5 kilos a 18.00 el kilo: 99.00.
 *
 * Escenarios: pago-E14 y pago-E16 · Spec: openspec/changes/pago/specs/pago/spec.md · Tarea 7.1
 */
class CobroDelPrecioEstimadoTest extends TestCase
{
    use AgendaDePrueba;
    use CobrosDePrueba;
    use LavanderiasDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedido();
    }

    #[TestDox('pago-E14: al pedir pagar un pedido recién creado, servidor/ le crea su cobro pendiente por el precio estimado, en la pasarela que cobra en el entorno, con la plaza del pedido, y abre su checkout por ese monto aunque la app mande otro')]
    public function test_pago_e14_el_primer_checkout_crea_el_cobro_por_el_precio_estimado(): void
    {
        $pedido = $this->pedidoPorPagar();
        $this->assertNull($pedido->cobro()->first());

        $respuesta = $this->pedirCheckout($pedido, ['monto' => '1.00', 'monto_estimado' => '1.00'])->assertOk();

        $cobro = Pago::sole();
        $this->assertSame($pedido->getKey(), $cobro->id_pedidos);
        $this->assertSame($pedido->id_plazas, $cobro->id_plazas);
        $this->assertSame(Pago::COBRO, $cobro->tipo);
        $this->assertSame(Pago::PENDIENTE, $cobro->estado);
        $this->assertSame(Pago::PASARELA_SIMULADA, $cobro->pasarela);
        $this->assertSame(self::PRECIO_ESTIMADO_DE_PRUEBA, $cobro->monto);
        $this->assertNull($cobro->pagado_en);

        // La orden de la pasarela es por el precio estimado, no por lo que mandó la app.
        // Antes de la orden, la pasarela crea el cliente de la cuenta, que paga por primera vez (perfil-usuario-E07).
        $peticiones = $this->pasarelaSimulada()->peticiones();
        $this->assertSame(['crear_cliente', 'crear_orden'], array_column($peticiones, 'operacion'));
        $peticiones = array_slice($peticiones, 1);
        $this->assertSame(self::PRECIO_ESTIMADO_DE_PRUEBA, $peticiones[0]['monto']);
        $this->assertSame($peticiones[0]['orden'], $cobro->id_pasarela_orden);

        $respuesta
            ->assertJsonPath('pago.id_publico', $cobro->id_publico)
            ->assertJsonPath('pago.monto', self::PRECIO_ESTIMADO_DE_PRUEBA)
            ->assertJsonPath('pago.estado', Pago::PENDIENTE);

        // Pedir pagar no confirma nada (pago-E07).
        $this->assertNull($pedido->fresh()->confirmado_en);
    }

    #[TestDox('pago-E14: pedir pagar otra vez no crea otro cobro ni otra orden: devuelve el mismo checkout')]
    public function test_pago_e14_pedir_pagar_otra_vez_no_crea_otro_cobro(): void
    {
        $pedido = $this->pedidoPorPagar();

        $primera = $this->pedirCheckout($pedido)->assertOk()->json('checkout.url');
        $segunda = $this->pedirCheckout($pedido)->assertOk()->json('checkout.url');

        $this->assertSame($primera, $segunda);
        $this->assertSame(1, Pago::count());
        $this->assertSame(1, $this->ordenesCreadas());
    }

    #[TestDox('pago-E14: un pedido sin precio estimado, como uno creado antes de pedir los kilos, no se cobra: responde 409 con su motivo y no crea cobro ni orden')]
    public function test_pago_e14_un_pedido_sin_precio_estimado_no_se_cobra(): void
    {
        $pedido = $this->pedidoSinPrecioEstimado();

        $this->pedirCheckout($pedido)
            ->assertConflict()
            ->assertExactJson(['message' => 'Este pedido no tiene precio estimado. Hazlo de nuevo para pagarlo.']);

        $this->assertSame(0, Pago::count());
        $this->assertSame(0, $this->ordenesCreadas());
    }

    #[TestDox('pago-E14: si la pasarela no puede crear la orden, el checkout responde 503 y no deja un cobro a medias: el siguiente intento lo crea')]
    public function test_pago_e14_sin_pasarela_no_deja_cobro(): void
    {
        $pedido = $this->pedidoPorPagar();
        $llave = config('pasarela.simulada.llave');
        config(['pasarela.simulada.llave' => null]);

        $this->pedirCheckout($pedido)
            ->assertServiceUnavailable()
            ->assertExactJson(['message' => 'El pago no está disponible por ahora.']);
        $this->assertSame(0, Pago::count());

        config(['pasarela.simulada.llave' => $llave]);
        $this->pedirCheckout($pedido)->assertOk();
        $this->assertSame(self::PRECIO_ESTIMADO_DE_PRUEBA, Pago::sole()->monto);
    }

    #[TestDox('pago-E14 y pago-E18: el aviso de aprobado de ese checkout deja el cobro pagado por el precio estimado y confirma el pedido, con su folio')]
    public function test_pago_e14_el_cobro_del_precio_estimado_se_paga_y_confirma_el_pedido(): void
    {
        $pedido = $this->pedidoPorPagar();
        $this->pedirCheckout($pedido)->assertOk();

        $this->avisar(Pago::sole(), 'aprobado')->assertOk();

        $cobro = Pago::sole();
        $this->assertSame(Pago::PAGADO, $cobro->estado);
        $this->assertSame(self::PRECIO_ESTIMADO_DE_PRUEBA, $cobro->monto);
        $confirmado = $pedido->fresh();
        $this->assertSame(EstadoPedido::CONFIRMADO, $confirmado->estado->codigo);
        $this->assertNotNull($confirmado->folio);
        $this->assertNotNull($confirmado->confirmado_en);
    }

    #[TestDox('pago-E14 y pago-E16: si su dueño cancela a tiempo el pedido pagado, se le devuelve el precio estimado que pagó, por la pasarela')]
    public function test_pago_e16_la_cancelacion_devuelve_el_precio_estimado(): void
    {
        $pedido = $this->pedidoPorPagar();
        $this->pedirCheckout($pedido)->assertOk();
        $this->avisar(Pago::sole(), 'aprobado')->assertOk();

        /** @var Usuario $cuenta */
        $cuenta = $pedido->usuario;
        $this->app['auth']->forgetGuards();
        $this->withToken($cuenta->createToken('app')->plainTextToken)
            ->postJson("/api/pedidos/{$pedido->id_publico}/cancelar")
            ->assertOk()
            ->assertJsonPath('pedido.estado.codigo', EstadoPedido::CANCELADO)
            ->assertJsonPath('pedido.reembolso.monto', self::PRECIO_ESTIMADO_DE_PRUEBA)
            ->assertJsonPath('pedido.reembolso.estado', Reembolso::REEMBOLSADO);

        $this->assertSame(self::PRECIO_ESTIMADO_DE_PRUEBA, (string) Reembolso::sole()->monto);
    }

    /**
     * Un pedido por pagar sin kilos ni precio estimado, como los que se crearon antes de pedirlos (C-296).
     */
    private function pedidoSinPrecioEstimado(): Pedido
    {
        $pedido = $this->pedidoPorPagar();
        DB::table('pedido_servicios')->where('id_pedidos', $pedido->getKey())->update(['cantidad_estimada' => null]);
        DB::table('pedidos')->where('id_pedidos', $pedido->getKey())->update(['monto_estimado' => null]);

        return $pedido->fresh();
    }

    /**
     * El dueño del pedido pide pagarlo, con lo que se pase encima en el cuerpo.
     *
     * @param  array<string, mixed>  $encima
     */
    private function pedirCheckout(Pedido $pedido, array $encima = []): TestResponse
    {
        /** @var Usuario $cuenta */
        $cuenta = $pedido->usuario;
        $this->app['auth']->forgetGuards();

        return $this->withToken($cuenta->createToken('app')->plainTextToken)
            ->postJson('/api/pagos/checkout', ['pedido' => $pedido->id_publico, ...$encima]);
    }

    private function ordenesCreadas(): int
    {
        return count(array_filter(
            $this->pasarelaSimulada()->peticiones(),
            fn (array $peticion): bool => $peticion['operacion'] === 'crear_orden',
        ));
    }
}
