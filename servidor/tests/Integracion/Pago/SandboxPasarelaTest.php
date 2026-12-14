<?php

namespace Tests\Integracion\Pago;

use App\Cobro\Pasarelas;
use App\Cobro\PasarelaStripe;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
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
 *
 * Escenario: pago-E01 · Spec: openspec/changes/pago/specs/pago/spec.md · Tarea 3.3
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

        parent::tearDown();
    }

    #[TestDox('pago-E01 en el sandbox: Stripe crea la sesión de Checkout por el monto del cobro, en pesos, con tarjeta y OXXO y el cobro en su metadata; el reintento en el mismo bloque devuelve la misma sesión; mientras sigue abierta se puede volver a abrir y, vencida, ya no')]
    public function test_pago_e01_la_sesion_contra_el_sandbox_de_stripe(): void
    {
        $cobro = $this->cobroPendiente($this->pedidoPorPagar());
        // prepararPedido deja el reloj en el jueves de prueba; Stripe pide que la sesión venza en el futuro de verdad.
        $this->travelBack();
        $this->freezeTime();

        $orden = $this->stripe()->crearOrden($cobro);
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
        $this->assertSame($cobro->pedido->usuario->correo, $sesion['customer_email']);

        // El reintento del mismo cobro en el mismo bloque lleva la misma llave de idempotencia: la misma sesión.
        $this->assertSame($orden->id, $this->stripe()->crearOrden($cobro)->id);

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
