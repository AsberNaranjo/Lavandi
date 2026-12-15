<?php

namespace Tests\Feature\Pago;

use App\Cobro\CobroQueNoSePaga;
use App\Cobro\EstadoDeLaOrden;
use App\Cobro\Pasarelas;
use App\Cobro\PasarelaStripe;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\Pago\Soporte\CargasDeStripe;
use Tests\Feature\Pago\Soporte\CobrosDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * Volver a pagar un pedido que espera su pago (C-296, lo que se vio en el teléfono de Arthur el 2026-12-15): el pedido
 * por pagar trae en su detalle el pago que espera, su precio estimado y si todavía se puede pagar; el checkout no cobra
 * un pedido cuya ventana de recolección ya empezó (pago-E27). Y al volver del checkout, la consulta del cobro dice si el
 * pago va en camino, si una ficha de efectivo espera el pago en la tienda o si la persona no lo completó (pago-E29).
 *
 * Con la pasarela simulada, salvo lo de Stripe, que lee su sesión con cargas de su documentación (grado E, SIN
 * VERIFICAR, como tests/Feature/Pago/Soporte/CargasDeStripe.php). En el resumen de prueba van 5.5 kilos a 18.00: 99.00.
 *
 * Escenarios: pago-E27 y pago-E29 · Spec: openspec/changes/pago/specs/pago/spec.md · Tarea 7.3
 */
class VolverAPagarTest extends TestCase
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

    #[TestDox('pago-E27: el detalle de un pedido por pagar trae el pago que espera, su precio estimado, y que se puede pagar; ya pagado, ya no trae ninguno')]
    public function test_pago_e27_el_detalle_dice_el_pago_que_espera(): void
    {
        $pedido = $this->pedidoPorPagar();

        $this->consultar($pedido)
            ->assertOk()
            ->assertJsonPath('pedido.por_pagar', ['monto' => self::PRECIO_ESTIMADO_DE_PRUEBA, 'se_puede' => true, 'motivo' => null]);

        $this->pedirCheckout($pedido)->assertOk();
        $this->avisar(Pago::sole(), 'aprobado')->assertOk();

        $this->consultar($pedido)->assertOk()->assertJsonPath('pedido.por_pagar', null);
    }

    #[TestDox('pago-E27: cuando la ventana de recolección de un pedido por pagar ya empezó, ya no se paga: el detalle lo dice y el checkout responde 409 sin crear cobro ni orden')]
    public function test_pago_e27_con_su_hora_pasada_ya_no_se_paga(): void
    {
        $pedido = $this->pedidoPorPagar();
        $this->travelTo($pedido->ventana_inicio);

        $this->consultar($pedido)
            ->assertOk()
            ->assertJsonPath('pedido.por_pagar', [
                'monto' => self::PRECIO_ESTIMADO_DE_PRUEBA,
                'se_puede' => false,
                'motivo' => 'hora_de_recoleccion_pasada',
            ]);

        $this->pedirCheckout($pedido)
            ->assertConflict()
            ->assertExactJson(['message' => CobroQueNoSePaga::horaPasada()->getMessage()]);

        $this->assertSame(0, Pago::count());
        $this->assertSame([], $this->pasarelaSimulada()->peticiones());
    }

    #[TestDox('pago-E27: un cobro que ya existía tampoco abre otro checkout cuando la ventana de su pedido ya empezó')]
    public function test_pago_e27_un_cobro_existente_con_la_hora_pasada_no_abre_checkout(): void
    {
        $pedido = $this->pedidoPorPagar();
        $this->pedirCheckout($pedido)->assertOk();
        $this->travelTo($pedido->ventana_inicio->addMinutes(5));

        $this->pedirCheckout($pedido)
            ->assertConflict()
            ->assertExactJson(['message' => CobroQueNoSePaga::horaPasada()->getMessage()]);

        $this->assertSame(Pago::PENDIENTE, Pago::sole()->estado);
    }

    #[TestDox('pago-E29: al volver del checkout sin pagar, la consulta del cobro dice que la persona no completó el pago; con la ficha de efectivo generada, que espera el pago en la tienda; y con el pago acreditado en la pasarela, que va en camino')]
    public function test_pago_e29_la_consulta_del_cobro_dice_lo_que_paso_en_el_checkout(): void
    {
        $pedido = $this->pedidoPorPagar();
        $this->pedirCheckout($pedido)->assertOk();
        $cobro = Pago::sole();

        $this->consultarCobro($pedido, $cobro)
            ->assertOk()
            ->assertJsonPath('pago.estado', Pago::PENDIENTE)
            ->assertJsonPath('espera', EstadoDeLaOrden::SIN_COMPLETAR);

        $this->pasarelaSimulada()->generarFicha($cobro->id_pasarela_orden);
        $this->consultarCobro($pedido, $cobro)->assertJsonPath('espera', EstadoDeLaOrden::PAGO_EN_TIENDA);

        $this->pasarelaSimulada()->acreditar($cobro->id_pasarela_orden, self::PRECIO_ESTIMADO_DE_PRUEBA);
        $this->consultarCobro($pedido, $cobro)->assertJsonPath('espera', EstadoDeLaOrden::PAGO_EN_CAMINO);

        // Consultar no da nada por pagado: solo el aviso de la pasarela (pago-E07).
        $this->assertSame(Pago::PENDIENTE, $cobro->fresh()->estado);
        $this->assertNull($pedido->fresh()->confirmado_en);
    }

    #[TestDox('pago-E29: con el cobro pagado, fallido o sin orden, la consulta no le pregunta nada a la pasarela y la espera va vacía')]
    public function test_pago_e29_sin_cobro_pendiente_con_orden_no_hay_espera(): void
    {
        $sinOrden = $this->pedidoPorPagar();
        $cobroSinOrden = $this->cobroPendiente($sinOrden);
        $this->consultarCobro($sinOrden, $cobroSinOrden)->assertOk()->assertJsonPath('espera', null);

        $pagado = $this->pedidoPorPagar();
        $this->pedirCheckout($pagado)->assertOk();
        $cobroPagado = Pago::query()->where('id_pedidos', $pagado->getKey())->sole();
        $this->avisar($cobroPagado, 'aprobado')->assertOk();
        $this->consultarCobro($pagado, $cobroPagado)->assertOk()->assertJsonPath('espera', null);

        $consultas = array_filter(
            $this->pasarelaSimulada()->peticiones(),
            fn (array $peticion): bool => $peticion['operacion'] === 'consultar_estado',
        );
        $this->assertSame([], $consultas);
    }

    #[TestDox('pago-E29: si la pasarela no responde, la consulta del cobro responde igual, con la espera vacía')]
    public function test_pago_e29_si_la_pasarela_no_responde_la_espera_va_vacia(): void
    {
        $pedido = $this->pedidoPorPagar();
        $this->pedirCheckout($pedido)->assertOk();
        config(['pasarela.simulada.llave' => null]);

        $this->consultarCobro($pedido, Pago::sole())
            ->assertOk()
            ->assertJsonPath('pago.estado', Pago::PENDIENTE)
            ->assertJsonPath('espera', null);
    }

    #[TestDox('pago-E29: con Stripe, la sesión abierta, vencida o que ya no existe es un pago sin completar; la completa con su vale de OXXO vigente espera el pago en la tienda; la pagada o con su pago en proceso va en camino')]
    public function test_pago_e29_lo_que_dice_la_sesion_de_stripe(): void
    {
        Http::preventStrayRequests();
        config(['pasarela.pasarela' => PasarelaStripe::CODIGO, 'pasarela.stripe.llave' => 'llave-de-prueba-de-stripe']);
        $ahora = CarbonImmutable::now()->getTimestamp();
        $casos = [
            'abierta' => [CargasDeStripe::sesion(venceEn: $ahora + 600), EstadoDeLaOrden::SIN_COMPLETAR],
            'vencida' => [CargasDeStripe::sesion(estado: 'expired'), EstadoDeLaOrden::SIN_COMPLETAR],
            'vale de OXXO vigente' => [
                CargasDeStripe::sesion(estado: 'complete', pago: CargasDeStripe::intentoDePago('requires_action', vale: CargasDeStripe::URL_DEL_VALE)),
                EstadoDeLaOrden::PAGO_EN_TIENDA,
            ],
            'vale de OXXO vencido' => [
                CargasDeStripe::sesion(estado: 'complete', pago: CargasDeStripe::intentoDePago('requires_action', vale: CargasDeStripe::URL_DEL_VALE, valeVenceEn: $ahora)),
                EstadoDeLaOrden::SIN_COMPLETAR,
            ],
            'pagada' => [CargasDeStripe::sesion(estado: 'complete', estadoDelPago: 'paid'), EstadoDeLaOrden::PAGO_EN_CAMINO],
            'pago en proceso' => [CargasDeStripe::sesion(estado: 'complete', pago: CargasDeStripe::intentoDePago('processing')), EstadoDeLaOrden::PAGO_EN_CAMINO],
        ];
        Http::fake(['https://api.stripe.com/v1/checkout/sessions/*' => Http::sequence([
            ...array_map(fn (array $caso) => Http::response($caso[0]), array_values($casos)),
            Http::response(CargasDeStripe::error('invalid_request_error', 'resource_missing', 'No such checkout.session'), 404),
        ])]);
        $stripe = app(Pasarelas::class)->porCodigo(PasarelaStripe::CODIGO);

        foreach ($casos as $caso => [, $esperado]) {
            $this->assertSame($esperado, $stripe->estadoDeLaOrden(CargasDeStripe::SESION), $caso);
        }
        $this->assertSame(EstadoDeLaOrden::SIN_COMPLETAR, $stripe->estadoDeLaOrden(CargasDeStripe::SESION), 'no existe');
    }

    private function consultar(Pedido $pedido): TestResponse
    {
        return $this->conLaSesionDe($pedido)->getJson("/api/pedidos/{$pedido->id_publico}");
    }

    private function pedirCheckout(Pedido $pedido): TestResponse
    {
        return $this->conLaSesionDe($pedido)->postJson('/api/pagos/checkout', ['pedido' => $pedido->id_publico]);
    }

    private function consultarCobro(Pedido $pedido, Pago $cobro): TestResponse
    {
        return $this->conLaSesionDe($pedido)->getJson("/api/pagos/{$cobro->id_publico}");
    }

    private function conLaSesionDe(Pedido $pedido): static
    {
        /** @var Usuario $cuenta */
        $cuenta = $pedido->usuario;
        $this->app['auth']->forgetGuards();

        return $this->withToken($cuenta->createToken('app')->plainTextToken);
    }
}
