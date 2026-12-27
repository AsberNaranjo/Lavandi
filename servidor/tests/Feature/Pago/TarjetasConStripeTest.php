<?php

namespace Tests\Feature\Pago;

use App\Cobro\PasarelaNoDisponible;
use App\Cobro\PasarelaStripe;
use App\Cobro\TarjetaGuardada;
use App\Models\ClientePasarela;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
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
 * Los métodos de pago con Stripe (C-198; DD-055, lectura provisional de Claude, que sigue abierta; adenda del 2026-12-15
 * de ADR-0024, la de los métodos de pago): el cliente de Stripe de cada cuenta, creado al primer pago o al guardar una
 * tarjeta con una llave de idempotencia de la cuenta; el checkout del cobro con ese cliente y la casilla para guardar la
 * tarjeta; el checkout en modo setup para agregar una; y la lista y el quitar de las tarjetas, leídas de Stripe.
 *
 * Ninguna prueba llama a Stripe: el cliente HTTP es falso y rechaza cualquier petición que no esté simulada. Lo que
 * responde Stripe sale de su documentación pública (Tests\Feature\Pago\Soporte\CargasDeStripe: grado E, SIN
 * VERIFICAR); lo mismo contra su sandbox está en Tests\Integracion\Pago\SandboxPasarelaTest.
 *
 * Escenarios: pago-E06, perfil-usuario-E07, E18, E19 y E20 · Spec: openspec/changes/perfil-y-soporte/specs/
 * perfil-usuario/spec.md y openspec/changes/pago/specs/pago/spec.md
 */
class TarjetasConStripeTest extends TestCase
{
    use AgendaDePrueba;
    use CobrosDePrueba;
    use LavanderiasDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;

    /** La llave de prueba que este archivo pone en la configuración. No tiene la forma de una de Stripe. */
    private const LLAVE = 'llave-de-prueba-de-stripe';

    private const API = 'https://api.stripe.com';

    private const CLIENTES = self::API.'/v1/customers';

    private const SESIONES = self::API.'/v1/checkout/sessions';

    private const TARJETAS_DEL_CLIENTE = self::CLIENTES.'/'.CargasDeStripe::CLIENTE.'/payment_methods*';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->prepararPedido();
        config(['pasarela.pasarela' => PasarelaStripe::CODIGO, 'pasarela.stripe.llave' => self::LLAVE]);
    }

    #[TestDox('pago-E06 y perfil-usuario-E07: la primera vez que la cuenta paga, servidor/ crea su cliente en Stripe con su correo, su id_publico en la metadata y una llave de idempotencia de la cuenta, lo guarda, y la sesión del cobro es de ese cliente y ofrece guardar la tarjeta')]
    public function test_pago_e06_el_primer_pago_crea_el_cliente_y_la_sesion_es_suya(): void
    {
        Http::fake([
            self::CLIENTES => Http::response(CargasDeStripe::cliente()),
            self::SESIONES => Http::response(CargasDeStripe::sesion()),
        ]);
        $pedido = $this->pedidoPorPagar();
        $this->cobroPendiente($pedido);
        /** @var Usuario $cuenta */
        $cuenta = $pedido->usuario;

        $this->pedirCheckout($pedido)->assertOk()->assertJsonPath('checkout.url', CargasDeStripe::URL_DEL_CHECKOUT);

        $guardado = ClientePasarela::query()->where('id_usuarios', $cuenta->getKey())->sole();
        $this->assertSame(Pago::PASARELA_STRIPE, $guardado->pasarela);
        $this->assertSame(CargasDeStripe::CLIENTE, $guardado->id_pasarela_cliente);

        [$cliente, $sesion] = Http::recorded()->map(fn (array $par): Request => $par[0])->all();

        $this->assertSame('POST', $cliente->method());
        $this->assertSame(self::CLIENTES, $cliente->url());
        $this->assertSame(['Bearer '.self::LLAVE], $cliente->header('Authorization'));
        $this->assertSame([PasarelaStripe::VERSION_DE_LA_API], $cliente->header('Stripe-Version'));
        $this->assertSame(['cliente:'.$cuenta->id_publico], $cliente->header('Idempotency-Key'));
        parse_str($cliente->body(), $cuerpo);
        $this->assertSame(['email' => $cuenta->correo, 'metadata' => ['cuenta' => $cuenta->id_publico]], $cuerpo);

        $this->assertSame(self::SESIONES, $sesion->url());
        parse_str($sesion->body(), $cuerpo);
        $this->assertSame(CargasDeStripe::CLIENTE, $cuerpo['customer']);
        $this->assertSame(['payment_method_save' => 'enabled'], $cuerpo['saved_payment_method_options']);
        $this->assertArrayNotHasKey('customer_email', $cuerpo);
        // OXXO sigue en la sesión: se ofrece, pero no se guarda.
        $this->assertSame(['card', 'oxxo'], $cuerpo['allowed_payment_method_types']);
    }

    #[TestDox('perfil-usuario-E07: si Stripe no crea el cliente, el pago no está disponible, no se guarda nada y no se pide la sesión')]
    public function test_perfil_usuario_e07_si_stripe_no_crea_el_cliente_no_hay_checkout(): void
    {
        Http::fake([self::CLIENTES => Http::sequence([
            Http::response(CargasDeStripe::error('api_error', null, 'Error interno.'), 500),
            Http::response(['object' => 'customer']),
        ])]);

        foreach (['falla de Stripe', 'sin el id'] as $caso) {
            $pedido = $this->pedidoPorPagar();
            $this->cobroPendiente($pedido);

            $this->pedirCheckout($pedido)->assertStatus(503)->assertExactJson(['message' => 'El pago no está disponible por ahora.']);
            $this->assertSame(0, ClientePasarela::count(), $caso);
        }

        Http::assertNotSent(fn (Request $peticion): bool => $peticion->url() === self::SESIONES);
    }

    #[TestDox('perfil-usuario-E07: la lista sale de GET /v1/customers/{id}/payment_methods con type=card, con la marca, los últimos cuatro y el vencimiento de cada tarjeta; nada más llega a la app')]
    public function test_perfil_usuario_e07_la_lista_sale_de_stripe(): void
    {
        Http::fake([self::TARJETAS_DEL_CLIENTE => Http::response(CargasDeStripe::tarjetas([
            CargasDeStripe::tarjeta(),
            CargasDeStripe::tarjeta('pm_otra', 'mastercard', '4444', 3, 2029),
            // Sin su card completa: no se muestra a medias.
            ['id' => 'pm_sin_tarjeta', 'object' => 'payment_method', 'type' => 'card', 'card' => ['brand' => 'visa']],
        ]))]);
        $cuenta = $this->cuentaConCliente();

        $this->comoLa($cuenta)->getJson('/api/perfil/tarjetas')
            ->assertOk()
            ->assertExactJson(['tarjetas' => [
                ['id' => CargasDeStripe::TARJETA, 'marca' => 'visa', 'ultimos_4' => '4242', 'vence_mes' => 12, 'vence_anio' => 2034],
                ['id' => 'pm_otra', 'marca' => 'mastercard', 'ultimos_4' => '4444', 'vence_mes' => 3, 'vence_anio' => 2029],
            ]])
            ->assertDontSee('Xt5EWLLDS7FJjR1c');

        Http::assertSentCount(1);
        Http::assertSent(function (Request $peticion): bool {
            parse_str((string) parse_url($peticion->url(), PHP_URL_QUERY), $consulta);

            return $peticion->method() === 'GET'
                && str_starts_with($peticion->url(), self::CLIENTES.'/'.CargasDeStripe::CLIENTE.'/payment_methods?')
                && $consulta === ['type' => 'card', 'limit' => '100']
                && $peticion->hasHeader('Authorization', 'Bearer '.self::LLAVE);
        });
    }

    #[TestDox('perfil-usuario-E07: un cliente que Stripe ya no tiene no tiene tarjetas; si Stripe falla, la lista responde 503')]
    public function test_perfil_usuario_e07_cliente_que_no_existe_y_stripe_que_falla(): void
    {
        Http::fake([self::TARJETAS_DEL_CLIENTE => Http::sequence([
            Http::response(CargasDeStripe::error('invalid_request_error', 'resource_missing', 'No such customer'), 404),
            Http::response(CargasDeStripe::error('api_error', null, 'Error interno.'), 500),
        ])]);
        $cuenta = $this->cuentaConCliente();

        $this->comoLa($cuenta)->getJson('/api/perfil/tarjetas')->assertOk()->assertExactJson(['tarjetas' => []]);
        $this->comoLa($cuenta)->getJson('/api/perfil/tarjetas')
            ->assertStatus(503)
            ->assertExactJson(['message' => 'El pago no está disponible por ahora.']);
    }

    #[TestDox('perfil-usuario-E18: quitar una tarjeta propia la desliga de su cliente con POST /v1/payment_methods/{id}/detach')]
    public function test_perfil_usuario_e18_quitar_es_detach_en_stripe(): void
    {
        Http::fake([
            self::TARJETAS_DEL_CLIENTE => Http::response(CargasDeStripe::tarjetas([CargasDeStripe::tarjeta()])),
            self::API.'/v1/payment_methods/'.CargasDeStripe::TARJETA.'/detach' => Http::response(CargasDeStripe::tarjeta(cliente: null)),
        ]);
        $cuenta = $this->cuentaConCliente();

        $this->comoLa($cuenta)->deleteJson('/api/perfil/tarjetas/'.CargasDeStripe::TARJETA)->assertNoContent();

        $this->assertSame(
            ['GET', 'POST'],
            Http::recorded()->map(fn (array $par): string => $par[0]->method())->all(),
        );
        Http::assertSent(fn (Request $peticion): bool => $peticion->method() === 'POST'
            && $peticion->url() === self::API.'/v1/payment_methods/'.CargasDeStripe::TARJETA.'/detach'
            && $peticion->hasHeader('Authorization', 'Bearer '.self::LLAVE));
    }

    #[TestDox('perfil-usuario-E20: una tarjeta que no está en la lista del cliente de la cuenta, como la de otra cuenta, responde 404 y no se le pide a Stripe que la quite')]
    public function test_perfil_usuario_e20_no_se_quita_una_tarjeta_ajena(): void
    {
        Http::fake([self::TARJETAS_DEL_CLIENTE => Http::response(CargasDeStripe::tarjetas([CargasDeStripe::tarjeta()]))]);
        $cuenta = $this->cuentaConCliente();

        $this->comoLa($cuenta)->deleteJson('/api/perfil/tarjetas/pm_de_otra_cuenta')
            ->assertNotFound()
            ->assertExactJson(['message' => 'No existe la tarjeta.']);

        Http::assertNotSent(fn (Request $peticion): bool => str_contains($peticion->url(), '/detach'));
    }

    #[TestDox('perfil-usuario-E19: "Agregar tarjeta" crea el cliente si no tenía y una sesión de Checkout en modo setup, solo con tarjeta, en pesos, que la deja para mostrarse en el siguiente checkout y regresa por la página del servidor con tarjeta=nueva')]
    public function test_perfil_usuario_e19_agregar_es_una_sesion_en_modo_setup(): void
    {
        Http::fake([
            self::CLIENTES => Http::response(CargasDeStripe::cliente()),
            self::SESIONES => Http::response(CargasDeStripe::sesionDeGuardado()),
        ]);
        $cuenta = $this->cuentaDeUsuario();
        $this->freezeTime();

        $this->comoLa($cuenta)->postJson('/api/perfil/tarjetas')
            ->assertOk()
            ->assertExactJson(['checkout' => ['url' => CargasDeStripe::URL_DEL_GUARDADO, 'regreso' => config('pasarela.regreso')]]);

        $this->assertSame(CargasDeStripe::CLIENTE, ClientePasarela::query()->where('id_usuarios', $cuenta->getKey())->sole()->id_pasarela_cliente);

        $sesion = Http::recorded()->map(fn (array $par): Request => $par[0])->last();
        $this->assertSame(self::SESIONES, $sesion->url());
        $this->assertTrue($sesion->isForm());
        parse_str($sesion->body(), $cuerpo);
        $this->assertSame([
            'mode' => 'setup',
            'currency' => 'mxn',
            'customer' => CargasDeStripe::CLIENTE,
            'allowed_payment_method_types' => ['card'],
            'payment_method_data' => ['allow_redisplay' => 'always'],
            'locale' => 'es-419',
            'expires_at' => (string) CarbonImmutable::now()->addMinutes(60)->getTimestamp(),
            'success_url' => url('/pasarela/regreso').'?resultado=exito&tarjeta=nueva',
            'cancel_url' => url('/pasarela/regreso').'?resultado=error&tarjeta=nueva',
        ], $cuerpo);
    }

    #[TestDox('perfil-usuario-E19: si Stripe no devuelve la sesión para guardar la tarjeta, el pago no está disponible')]
    public function test_perfil_usuario_e19_si_stripe_no_devuelve_la_sesion(): void
    {
        Http::fake([self::SESIONES => Http::response(['object' => 'checkout.session'])]);

        $this->comoLa($this->cuentaConCliente())->postJson('/api/perfil/tarjetas')
            ->assertStatus(503)
            ->assertExactJson(['message' => 'El pago no está disponible por ahora.']);
    }

    #[TestDox('perfil-usuario-E07: la pasarela de Stripe traduce la tarjeta de su API a la tarjeta guardada, y se niega sin llave')]
    public function test_perfil_usuario_e07_la_tarjeta_de_stripe_y_sin_llave(): void
    {
        Http::fake([self::TARJETAS_DEL_CLIENTE => Http::response(CargasDeStripe::tarjetas([CargasDeStripe::tarjeta(marca: 'amex', ultimos4: '0005', mes: 1, anio: 2030)]))]);

        $this->assertEquals(
            [new TarjetaGuardada(CargasDeStripe::TARJETA, 'amex', '0005', 1, 2030)],
            app(PasarelaStripe::class)->tarjetasGuardadas(CargasDeStripe::CLIENTE),
        );

        config(['pasarela.stripe.llave' => null]);
        $this->expectException(PasarelaNoDisponible::class);
        app(PasarelaStripe::class)->tarjetasGuardadas(CargasDeStripe::CLIENTE);
    }

    /**
     * Una cuenta de usuario con su cliente de Stripe ya guardado, el de la documentación.
     */
    private function cuentaConCliente(): Usuario
    {
        $cuenta = $this->cuentaDeUsuario();
        ClientePasarela::create([
            'id_usuarios' => $cuenta->getKey(),
            'pasarela' => Pago::PASARELA_STRIPE,
            'id_pasarela_cliente' => CargasDeStripe::CLIENTE,
        ]);

        return $cuenta;
    }

    private function comoLa(Usuario $cuenta): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($cuenta->createToken('app')->plainTextToken);
    }

    private function pedirCheckout(Pedido $pedido): TestResponse
    {
        /** @var Usuario $cuenta */
        $cuenta = $pedido->usuario;

        return $this->comoLa($cuenta)->postJson('/api/pagos/checkout', ['pedido' => $pedido->id_publico]);
    }
}
