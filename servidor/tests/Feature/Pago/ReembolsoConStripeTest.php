<?php

namespace Tests\Feature\Pago;

use App\Cobro\PasarelaNoDisponible;
use App\Cobro\Pasarelas;
use App\Cobro\PasarelaStripe;
use App\Cobro\ReembolsoDelCobro;
use App\Cobro\ReembolsoNoAdmitido;
use App\Models\Pago;
use App\Models\Reembolso;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\Pago\Soporte\CargasDeStripe;
use Tests\Feature\Pago\Soporte\CobrosDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * El reembolso con Stripe (ADR-0024; C-289: "por la misma plataforma, Stripe", al mismo medio de pago): el intento de
 * pago de la sesión del cobro, POST /v1/refunds con su llave de idempotencia, y cómo se traduce su estado. Un pago de
 * OXXO no se le pide: Stripe no lo reembolsa (pago-E24).
 *
 * Ninguna prueba llama a Stripe: el cliente HTTP es falso y rechaza cualquier petición que no esté simulada. Lo que
 * responde Stripe sale de su documentación (CargasDeStripe::reembolso(): grado E, SIN VERIFICAR, 2026-12-14); la prueba
 * contra su sandbox está en tests/Integracion/Pago/SandboxPasarelaTest.php.
 *
 * Escenarios: pago-E16, pago-E17 y pago-E24 · Spec: openspec/changes/pago/specs/pago/spec.md · Tarea 6.2
 */
class ReembolsoConStripeTest extends TestCase
{
    use AgendaDePrueba;
    use CobrosDePrueba;
    use LavanderiasDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;

    /** La llave de prueba que este archivo pone en la configuración. No tiene la forma de una de Stripe. */
    private const LLAVE = 'llave-de-prueba-de-stripe';

    private const SESION = 'https://api.stripe.com/v1/checkout/sessions/'.CargasDeStripe::SESION;

    private const REEMBOLSOS = 'https://api.stripe.com/v1/refunds';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->prepararPedido();
        config(['pasarela.pasarela' => PasarelaStripe::CODIGO, 'pasarela.stripe.llave' => self::LLAVE]);
    }

    #[TestDox('pago-E16: con Stripe, servidor/ lee el intento de pago de la sesión del cobro y le pide el reembolso por el monto en centavos, con su motivo, su metadata y la llave de idempotencia del reembolso, autenticado con la llave del entorno; el reembolso queda reembolsado con la referencia de Stripe')]
    public function test_pago_e16_stripe_reembolsa_el_intento_de_pago_de_la_sesion(): void
    {
        Http::fake([
            self::SESION => Http::response($this->sesionPagada()),
            self::REEMBOLSOS => Http::response(CargasDeStripe::reembolso('succeeded')),
        ]);
        $reembolso = $this->reembolsoPendiente(Pago::TARJETA);

        app(ReembolsoDelCobro::class)->enviar($reembolso);

        $hecho = $reembolso->fresh();
        $this->assertSame(Reembolso::REEMBOLSADO, $hecho->estado);
        $this->assertSame(CargasDeStripe::REEMBOLSO, $hecho->id_pasarela_reembolso);
        $this->assertSame(CarbonImmutable::now()->utc()->toIso8601ZuluString(), $hecho->reembolsado_en->toIso8601ZuluString());

        Http::assertSentCount(2);
        Http::assertSent(function (Request $peticion): bool {
            $this->assertSame(['Bearer '.self::LLAVE], $peticion->header('Authorization'));
            $this->assertSame([PasarelaStripe::VERSION_DE_LA_API], $peticion->header('Stripe-Version'));

            return true;
        });
        Http::assertSent(fn (Request $peticion): bool => $peticion->method() === 'GET' && $peticion->url() === self::SESION);
        Http::assertSent(function (Request $peticion) use ($reembolso): bool {
            if ($peticion->url() !== self::REEMBOLSOS) {
                return false;
            }

            $this->assertSame('POST', $peticion->method());
            $this->assertTrue($peticion->isForm());
            parse_str($peticion->body(), $cuerpo);
            $this->assertSame([
                'payment_intent' => CargasDeStripe::PAGO,
                'amount' => '18000',
                'reason' => 'requested_by_customer',
                'metadata' => ['pago' => $reembolso->pago->id_publico, 'reembolso' => (string) $reembolso->getKey()],
            ], $cuerpo);
            $this->assertSame(
                ['reembolso:'.$reembolso->pago->id_publico.':'.$reembolso->getKey()],
                $peticion->header('Idempotency-Key'),
            );

            return true;
        });
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function estadosDeStripe(): array
    {
        return [
            'pending' => ['pending', Reembolso::PENDIENTE],
            'requires_action' => ['requires_action', Reembolso::PENDIENTE],
            'failed' => ['failed', Reembolso::FALLIDO],
            'canceled' => ['canceled', Reembolso::FALLIDO],
        ];
    }

    #[DataProvider('estadosDeStripe')]
    #[TestDox('pago-E16: el estado del reembolso de Stripe se traduce: pending y requires_action quedan pendientes con su referencia, failed y canceled quedan fallidos, sin reembolsado_en')]
    public function test_pago_e16_el_estado_de_stripe_se_traduce(string $deStripe, string $esperado): void
    {
        Http::fake([
            self::SESION => Http::response($this->sesionPagada()),
            self::REEMBOLSOS => Http::response(CargasDeStripe::reembolso($deStripe)),
        ]);
        $reembolso = $this->reembolsoPendiente(Pago::TARJETA);

        app(ReembolsoDelCobro::class)->enviar($reembolso);

        $this->assertSame($esperado, $reembolso->fresh()->estado);
        $this->assertSame(CargasDeStripe::REEMBOLSO, $reembolso->fresh()->id_pasarela_reembolso);
        $this->assertNull($reembolso->fresh()->reembolsado_en);
    }

    #[TestDox('pago-E16: si Stripe rechaza la petición o la sesión no tiene intento de pago, el reembolso se queda pendiente, sin referencia')]
    public function test_pago_e16_si_stripe_falla_el_reembolso_queda_pendiente(): void
    {
        Http::fake([
            self::SESION => Http::response($this->sesionPagada()),
            self::REEMBOLSOS => Http::response(CargasDeStripe::error('invalid_request_error', 'charge_already_refunded', 'Charge has already been refunded.'), 400),
        ]);
        $reembolso = $this->reembolsoPendiente(Pago::TARJETA);

        app(ReembolsoDelCobro::class)->enviar($reembolso);

        $this->assertSame(Reembolso::PENDIENTE, $reembolso->fresh()->estado);
        $this->assertNull($reembolso->fresh()->id_pasarela_reembolso);

        // Sin intento de pago en la sesión, no se le pide el reembolso.
        $sinIntento = $this->reembolsoPendiente(Pago::TARJETA, $this->cobroPendiente($this->pedidoPorPagar(), datos: [
            'pasarela' => Pago::PASARELA_STRIPE,
            'id_pasarela_orden' => 'cs_test_sin_intento',
            'estado' => Pago::PAGADO,
            'pagado_en' => now(),
        ]));
        Http::fake(['https://api.stripe.com/v1/checkout/sessions/cs_test_sin_intento' => Http::response(CargasDeStripe::sesion('cs_test_sin_intento', estado: 'complete', estadoDelPago: 'paid'))]);

        $this->expectException(PasarelaNoDisponible::class);
        $this->stripe()->reembolsar($sinIntento);
    }

    #[TestDox('pago-E24: a un cobro pagado en efectivo en OXXO no se le pide nada a Stripe: el reembolso no se admite y se queda pendiente')]
    public function test_pago_e24_el_efectivo_no_se_le_pide_a_stripe(): void
    {
        Http::fake();
        $reembolso = $this->reembolsoPendiente(Pago::EFECTIVO);

        try {
            $this->stripe()->reembolsar($reembolso);
            $this->fail('Stripe no reembolsa OXXO.');
        } catch (ReembolsoNoAdmitido) {
            // Lo esperado.
        }

        app(ReembolsoDelCobro::class)->enviar($reembolso);

        $this->assertSame(Reembolso::PENDIENTE, $reembolso->fresh()->estado);
        $this->assertNull($reembolso->fresh()->id_pasarela_reembolso);
        Http::assertNothingSent();
    }

    #[TestDox('pago-E17: sin la llave de Stripe no se le pide el reembolso, y se queda pendiente')]
    public function test_pago_e17_sin_llave_no_se_pide_el_reembolso(): void
    {
        Http::fake();
        config(['pasarela.stripe.llave' => '']);
        $reembolso = $this->reembolsoPendiente(Pago::TARJETA);

        app(ReembolsoDelCobro::class)->enviar($reembolso);

        $this->assertSame(Reembolso::PENDIENTE, $reembolso->fresh()->estado);
        Http::assertNothingSent();
    }

    /**
     * La sesión del cobro, completa y pagada, con su intento de pago como id.
     *
     * @return array<string, mixed>
     */
    private function sesionPagada(): array
    {
        return CargasDeStripe::sesion(estado: 'complete', estadoDelPago: 'paid', pago: CargasDeStripe::PAGO);
    }

    /**
     * Un reembolso pendiente de 180 pesos, de un cobro de Stripe pagado con ese método.
     */
    private function reembolsoPendiente(string $metodo, ?Pago $cobro = null): Reembolso
    {
        $cobro ??= $this->cobroPendiente($this->pedidoPorPagar(), datos: [
            'pasarela' => Pago::PASARELA_STRIPE,
            'id_pasarela_orden' => CargasDeStripe::SESION,
            'metodo' => $metodo,
            'estado' => Pago::PAGADO,
            'pagado_en' => now(),
        ]);

        return Reembolso::create([
            'id_pagos' => $cobro->getKey(),
            'monto' => self::MONTO_DE_PRUEBA,
            'motivo' => 'Prueba.',
            'estado' => Reembolso::PENDIENTE,
        ])->fresh();
    }

    private function stripe(): PasarelaStripe
    {
        return app(Pasarelas::class)->porCodigo(PasarelaStripe::CODIGO);
    }
}
