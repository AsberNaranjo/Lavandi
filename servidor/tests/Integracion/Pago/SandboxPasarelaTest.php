<?php

namespace Tests\Integracion\Pago;

use App\Cobro\Pasarelas;
use App\Cobro\PasarelaStripe;
use App\Cobro\ReembolsoDelCobro;
use App\Models\Pago;
use App\Models\Reembolso;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\Pago\Soporte\CobrosDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * La pasarela de Stripe contra su sandbox de verdad (ADR-0024): la misma sesión de Checkout de pago-E01, pero creada y
 * consultada en Stripe, no en un cliente HTTP falso como en Tests\Feature\Pago\PasarelaStripeTest.
 *
 * - Usa la llave de PASARELA_STRIPE_LLAVE del .env del servidor. Sin ella se salta, y se salta también si la llave no es
 *   de prueba (sk_test_ o rk_test_): esta prueba nunca crea nada en producción.
 * - No corre en la integración continua: tests/Integracion no está en ninguna testsuite de phpunit.xml y el CI no tiene la
 *   llave. Se corre a mano: php artisan test tests/Integracion/Pago/SandboxPasarelaTest.php
 * - Cada sesión que crea la vence al terminar, para no dejar sesiones abiertas en el sandbox.
 * - El reembolso (pago-E16) reembolsa un pago de prueba que crea y confirma por la API con la tarjeta de prueba
 *   pm_card_visa: una sesión de Checkout solo se paga en su página, no por la API.
 *
 * Escenarios: pago-E01 y pago-E16 · Spec: openspec/changes/pago/specs/pago/spec.md · Tareas 3.3 y 6.3
 */
class SandboxPasarelaTest extends TestCase
{
    use AgendaDePrueba;
    use CobrosDePrueba;
    use LavanderiasDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;

    /** Los prefijos de las llaves del sandbox de Stripe, la secreta y la restringida (grado E, docs.stripe.com/keys). */
    private const PREFIJOS_DE_PRUEBA = ['sk_test_', 'rk_test_'];

    /** Las sesiones que creó la prueba, para vencerlas al terminar. */
    private array $sesiones = [];

    /** Los clientes que creó la prueba, para borrarlos al terminar. */
    private array $clientes = [];

    protected function setUp(): void
    {
        parent::setUp();

        $llave = (string) config('pasarela.stripe.llave');

        if ($llave === '') {
            $this->markTestSkipped('Sin PASARELA_STRIPE_LLAVE en el .env no hay sandbox de Stripe contra el que probar.');
        }

        if (! str_starts_with($llave, self::PREFIJOS_DE_PRUEBA[0]) && ! str_starts_with($llave, self::PREFIJOS_DE_PRUEBA[1])) {
            $this->markTestSkipped('La llave de PASARELA_STRIPE_LLAVE no es de prueba: esta prueba solo corre contra el sandbox.');
        }

        $this->prepararPedido();
        config(['pasarela.pasarela' => PasarelaStripe::CODIGO]);
    }

    protected function tearDown(): void
    {
        foreach ($this->sesiones as $id) {
            // Una sesión que ya venció o se completó responde con error; no importa.
            $this->sandbox()->post('/v1/checkout/sessions/'.rawurlencode($id).'/expire');
        }

        foreach ($this->clientes as $id) {
            $this->sandbox()->delete('/v1/customers/'.rawurlencode($id));
        }

        parent::tearDown();
    }

    #[TestDox('pago-E01 en el sandbox: Stripe crea la sesión de Checkout por el monto del cobro, en pesos, con tarjeta y OXXO y el cobro en su metadata; el reintento en el mismo bloque devuelve la misma sesión; mientras sigue abierta se puede volver a abrir y, vencida, ya no')]
    public function test_pago_e01_la_sesion_contra_el_sandbox_de_stripe(): void
    {
        $cobro = $this->cobroPendiente($this->pedidoPorPagar());
        // prepararPedido deja el reloj en el jueves de prueba; Stripe pide que la sesión venza en el futuro de verdad.
        $this->travelBack();
        $this->freezeTime();

        $cliente = $this->stripe()->crearCliente($cobro->pedido->usuario);
        $this->clientes[] = $cliente;
        $orden = $this->stripe()->crearOrden($cobro, $cliente);
        $this->sesiones[] = $orden->id;

        $this->assertStringStartsWith('cs_test_', $orden->id);
        $this->assertStringStartsWith('https://checkout.stripe.com/', $orden->urlDelCheckout);

        $sesion = $this->sandbox()->get('/v1/checkout/sessions/'.rawurlencode($orden->id))->throw()->json();
        $this->assertSame('checkout.session', $sesion['object']);
        $this->assertFalse($sesion['livemode']);
        $this->assertSame('open', $sesion['status']);
        $this->assertSame('unpaid', $sesion['payment_status']);
        $this->assertSame(18000, $sesion['amount_total']);
        $this->assertSame('mxn', $sesion['currency']);
        // OXXO activado en la cuenta: allowed_payment_method_types solo deja pasar los métodos activos.
        $this->assertSame(['card', 'oxxo'], $sesion['payment_method_types']);
        $this->assertSame(['pago' => $cobro->id_publico], $sesion['metadata']);
        // La sesión es del cliente de Stripe de la cuenta (adenda del 2026-12-15 de ADR-0024, la de los métodos de pago).
        $this->assertSame($cliente, $sesion['customer']);

        // El reintento del mismo cobro en el mismo bloque lleva la misma llave de idempotencia: la misma sesión.
        $this->assertSame($orden->id, $this->stripe()->crearOrden($cobro, $cliente)->id);

        $this->assertSame($orden->urlDelCheckout, $this->stripe()->checkoutVigente($orden->id));

        $this->sandbox()->post('/v1/checkout/sessions/'.rawurlencode($orden->id).'/expire')->throw();
        $this->assertNull($this->stripe()->checkoutVigente($orden->id));
        $this->assertNull($this->stripe()->checkoutVigente('cs_test_que_no_existe'));
    }

    #[TestDox('administracion-E20 en el sandbox: la conciliación lee de Stripe los pagos del periodo, cada uno con su sesión, su monto y su comisión en pesos, con el IVA de la comisión incluido, y su fecha dentro del periodo')]
    public function test_la_conciliacion_contra_el_sandbox_de_stripe(): void
    {
        $this->travelBack();
        $hasta = CarbonImmutable::now();
        $desde = $hasta->subDays(30);

        $movimientos = $this->stripe()->pagosDelPeriodo($desde, $hasta);

        foreach ($movimientos as $movimiento) {
            $this->assertStringStartsWith('cs_test_', $movimiento->idOrden);
            $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $movimiento->monto);
            $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', (string) $movimiento->comision);
            $this->assertTrue($movimiento->pagadoEn->betweenIncluded($desde, $hasta));
        }

        if ($movimientos === []) {
            $this->markTestIncomplete('El sandbox no tiene pagos en los últimos 30 días: paga uno de prueba y vuelve a correrla.');
        }
    }

    #[TestDox('pago-E16 en el sandbox: el reembolso del cobro pagado con tarjeta lo hace Stripe al mismo medio, por el monto del reembolso en centavos, con su motivo y su metadata; queda reembolsado con la referencia de Stripe, y pedirlo otra vez con la misma llave de idempotencia devuelve el mismo reembolso')]
    public function test_pago_e16_el_reembolso_contra_el_sandbox_de_stripe(): void
    {
        // El reloj se queda en el jueves de prueba de prepararPedido(): el pedido nace con su ventana, y el reembolso no
        // depende de la hora.
        // Un pago de prueba confirmado por la API con la tarjeta de prueba de Stripe, en pesos. Con la versión de la API
        // de la pasarela, payment_method_types ya no se admite ("Payment methods are now managed from your Dashboard
        // settings", respuesta del sandbox del 2026-12-14): los métodos salen del Dashboard, sin redirecciones.
        $intento = $this->sandbox()->post('/v1/payment_intents', [
            'amount' => 18000,
            'currency' => 'mxn',
            'payment_method' => 'pm_card_visa',
            'automatic_payment_methods' => ['enabled' => 'true', 'allow_redirects' => 'never'],
            'confirm' => 'true',
            'metadata' => ['prueba' => 'pago-E16'],
        ])->throw()->json();
        $this->assertSame('succeeded', $intento['status']);

        // El cobro pagado de ese intento, con una sesión que solo existe aquí: el servidor lee el intento de la sesión del
        // cobro, y la sesión completa lo trae como su id (captura tests/Feature/Pago/Soporte/CapturasDeStripe/
        // sesion-pagada-con-tarjeta.json). Solo esa consulta se simula; el reembolso va a Stripe de verdad.
        $sesion = 'cs_test_sandbox_reembolso_'.Str::lower((string) Str::ulid());
        Http::fake(fn (Request $peticion) => str_ends_with($peticion->url(), '/v1/checkout/sessions/'.$sesion)
            ? Http::response(['id' => $sesion, 'object' => 'checkout.session', 'status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => $intento['id']])
            : null);
        $cobro = $this->cobroPendiente($this->pedidoPorPagar(), datos: [
            'pasarela' => Pago::PASARELA_STRIPE,
            'id_pasarela_orden' => $sesion,
            'estado' => Pago::PAGADO,
            'pagado_en' => now(),
        ]);
        $reembolso = Reembolso::create([
            'id_pagos' => $cobro->getKey(),
            'monto' => self::MONTO_DE_PRUEBA,
            'motivo' => 'Prueba contra el sandbox.',
            'estado' => Reembolso::PENDIENTE,
        ])->fresh();

        app(ReembolsoDelCobro::class)->enviar($reembolso);

        $hecho = $reembolso->fresh();
        $this->assertSame(Reembolso::REEMBOLSADO, $hecho->estado);
        $this->assertStringStartsWith('re_', (string) $hecho->id_pasarela_reembolso);
        $this->assertNotNull($hecho->reembolsado_en);

        $enStripe = $this->sandbox()->get('/v1/refunds/'.rawurlencode($hecho->id_pasarela_reembolso))->throw()->json();
        $this->assertSame('succeeded', $enStripe['status']);
        $this->assertSame(18000, $enStripe['amount']);
        $this->assertSame('mxn', $enStripe['currency']);
        $this->assertSame($intento['id'], $enStripe['payment_intent']);
        $this->assertSame('requested_by_customer', $enStripe['reason']);
        $this->assertSame(['pago' => $cobro->id_publico, 'reembolso' => (string) $reembolso->getKey()], $enStripe['metadata']);

        // Pedirlo otra vez, con la misma llave de idempotencia, no reembolsa dos veces: Stripe devuelve el mismo.
        $this->assertSame($hecho->id_pasarela_reembolso, $this->stripe()->reembolsar($reembolso->fresh())->id);
        $this->assertSame(18000, $this->sandbox()->get('/v1/payment_intents/'.rawurlencode($intento['id']), ['expand' => ['latest_charge']])
            ->throw()->json('latest_charge.amount_refunded'));
    }

    #[TestDox('perfil-usuario-E07, E18 y E19, y pago-E06, en el sandbox: Stripe crea el cliente de la cuenta, el mismo si se pide otra vez; lista su tarjeta guardada con su marca, sus últimos cuatro y su vencimiento; acepta la sesión del cobro con el cliente y la casilla para guardar, y la sesión en modo setup para agregar una; y quitarla la desliga')]
    public function test_tarjetas_guardadas_contra_el_sandbox_de_stripe(): void
    {
        $cobro = $this->cobroPendiente($this->pedidoPorPagar());
        $cuenta = $cobro->pedido->usuario;
        // prepararPedido deja el reloj en el jueves de prueba; Stripe pide que la sesión venza en el futuro de verdad.
        $this->travelBack();
        $this->freezeTime();
        // La llave de idempotencia del cliente es por cuenta: una cuenta nueva en cada corrida, para no recibir el cliente
        // de una corrida anterior que ya se borró.
        $cliente = $this->stripe()->crearCliente($cuenta);
        $this->clientes[] = $cliente;

        $this->assertStringStartsWith('cus_', $cliente);
        $this->assertSame($cliente, $this->stripe()->crearCliente($cuenta));
        $enStripe = $this->sandbox()->get('/v1/customers/'.rawurlencode($cliente))->throw()->json();
        $this->assertSame($cuenta->correo, $enStripe['email']);
        $this->assertSame(['cuenta' => $cuenta->id_publico], $enStripe['metadata']);
        $this->assertSame([], $this->stripe()->tarjetasGuardadas($cliente));

        // Una tarjeta guardada como la deja el checkout con la casilla: la de prueba de Stripe, ligada al cliente, con
        // allow_redisplay=always. Una sesión de Checkout solo se completa en su página, no por la API.
        $metodo = $this->sandbox()->post('/v1/payment_methods/pm_card_visa/attach', ['customer' => $cliente])->throw()->json();
        $this->sandbox()->post('/v1/payment_methods/'.rawurlencode($metodo['id']), ['allow_redisplay' => 'always'])->throw();

        $tarjetas = $this->stripe()->tarjetasGuardadas($cliente);
        $this->assertCount(1, $tarjetas);
        $this->assertSame($metodo['id'], $tarjetas[0]->id);
        $this->assertSame('visa', $tarjetas[0]->marca);
        $this->assertSame('4242', $tarjetas[0]->ultimos4);
        $this->assertGreaterThanOrEqual(1, $tarjetas[0]->mesDeVencimiento);
        $this->assertGreaterThanOrEqual((int) now()->format('Y'), $tarjetas[0]->anioDeVencimiento);

        // La sesión del cobro, con el cliente y la casilla para guardar (pago-E06).
        $orden = $this->stripe()->crearOrden($cobro, $cliente);
        $this->sesiones[] = $orden->id;
        $sesion = $this->sandbox()->get('/v1/checkout/sessions/'.rawurlencode($orden->id))->throw()->json();
        $this->assertSame($cliente, $sesion['customer']);
        $this->assertSame('enabled', $sesion['saved_payment_method_options']['payment_method_save']);
        $this->assertSame(['card', 'oxxo'], $sesion['payment_method_types']);

        // La sesión para agregar una tarjeta, en modo setup (perfil-usuario-E19).
        $url = $this->stripe()->checkoutParaGuardarTarjeta($cliente);
        $this->assertStringStartsWith('https://checkout.stripe.com/', $url);
        $guardado = $this->sandbox()->get('/v1/checkout/sessions', ['customer' => $cliente, 'limit' => 1])->throw()->json('data.0');
        $this->sesiones[] = $guardado['id'];
        $this->assertSame('setup', $guardado['mode']);
        $this->assertSame('open', $guardado['status']);
        $this->assertSame(['card'], $guardado['payment_method_types']);

        // Quitarla la desliga del cliente (perfil-usuario-E18).
        $this->stripe()->quitarTarjeta($metodo['id']);
        $this->assertSame([], $this->stripe()->tarjetasGuardadas($cliente));
    }

    private function stripe(): PasarelaStripe
    {
        return app(Pasarelas::class)->porCodigo(PasarelaStripe::CODIGO);
    }

    /**
     * El cliente de la API del sandbox, con la misma llave y la misma versión que usa la pasarela.
     */
    private function sandbox(): PendingRequest
    {
        return Http::baseUrl(PasarelaStripe::URL_DE_LA_API)
            ->withToken((string) config('pasarela.stripe.llave'))
            ->withHeaders(['Stripe-Version' => PasarelaStripe::VERSION_DE_LA_API])
            ->acceptJson()
            ->asForm();
    }
}
