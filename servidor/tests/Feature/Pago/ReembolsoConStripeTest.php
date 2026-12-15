<?php

namespace Tests\Feature\Pago;

use App\Cobro\PasarelaNoDisponible;
use App\Cobro\Pasarelas;
use App\Cobro\PasarelaStripe;
use App\Cobro\ReembolsoDelCobro;
use App\Cobro\ReembolsoNoAdmitido;
use App\Models\EventoPasarela;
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

    /** La llave de prueba con que se firman los avisos. Tampoco tiene la forma de una de Stripe. */
    private const LLAVE_DE_AVISOS = 'llave-de-avisos-de-prueba-de-stripe';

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

    #[TestDox('pago-E26: si Stripe no responde a tiempo, el reembolso queda pendiente; el reintento manda la misma llave de idempotencia y el mismo cuerpo, así que Stripe devuelve el mismo reembolso en lugar de hacer otro')]
    public function test_pago_e26_el_reintento_manda_la_misma_llave_y_el_mismo_cuerpo(): void
    {
        Http::fake([
            self::SESION => Http::response($this->sesionPagada()),
            self::REEMBOLSOS => Http::sequence()
                ->pushFailedConnection()
                ->push(CargasDeStripe::reembolso('succeeded')),
        ]);
        $reembolso = $this->reembolsoPendiente(Pago::TARJETA);

        app(ReembolsoDelCobro::class)->enviar($reembolso);
        $this->assertSame(Reembolso::PENDIENTE, $reembolso->fresh()->estado);
        $this->assertNull($reembolso->fresh()->id_pasarela_reembolso);

        app(ReembolsoDelCobro::class)->reintentar($reembolso->fresh());
        $this->assertSame(Reembolso::REEMBOLSADO, $reembolso->fresh()->estado);
        $this->assertSame(CargasDeStripe::REEMBOLSO, $reembolso->fresh()->id_pasarela_reembolso);

        $peticiones = Http::recorded(fn (Request $peticion): bool => $peticion->url() === self::REEMBOLSOS)
            ->map(fn (array $par): array => [$par[0]->header('Idempotency-Key'), $par[0]->body()])
            ->values();
        $this->assertCount(2, $peticiones);
        $this->assertSame(['reembolso:'.$reembolso->pago->id_publico.':'.$reembolso->getKey()], $peticiones[0][0]);
        $this->assertSame($peticiones[0], $peticiones[1]);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function avisosDeReembolso(): array
    {
        return [
            'refund.created con succeeded' => ['refund.created', 'succeeded', Reembolso::REEMBOLSADO],
            'refund.updated con succeeded' => ['refund.updated', 'succeeded', Reembolso::REEMBOLSADO],
            'refund.updated con pending' => ['refund.updated', 'pending', Reembolso::PENDIENTE],
            'refund.updated con canceled' => ['refund.updated', 'canceled', Reembolso::FALLIDO],
            'refund.failed' => ['refund.failed', 'failed', Reembolso::FALLIDO],
        ];
    }

    #[DataProvider('avisosDeReembolso')]
    #[TestDox('pago-E28: refund.created, refund.updated y refund.failed de Stripe se traducen a reembolso, con la referencia, el estado como en la respuesta, el monto en pesos y el cobro y el reembolso de su metadata')]
    public function test_pago_e28_los_avisos_de_reembolso_de_stripe_se_traducen(string $tipo, string $deStripe, string $esperado): void
    {
        $aviso = $this->stripe()->traducir(CargasDeStripe::evento($tipo, CargasDeStripe::reembolso($deStripe, 18000, ['pago' => 'pago-de-prueba', 'reembolso' => '42'])));

        $this->assertSame(EventoPasarela::REEMBOLSO, $aviso->tipo);
        $this->assertNull($aviso->idOrden);
        $this->assertSame(CargasDeStripe::REEMBOLSO, $aviso->reembolso?->id);
        $this->assertSame($esperado, $aviso->reembolso->estado);
        $this->assertSame('180.00', $aviso->monto);
        $this->assertSame('pago-de-prueba', $aviso->idPago);
        $this->assertSame('42', $aviso->idReembolso);
        $this->assertContains($tipo, PasarelaStripe::AVISOS_ESPERADOS);
    }

    #[TestDox('pago-E26 y pago-E28: con Stripe, si la respuesta del reembolso se perdió, el aviso firmado refund.updated encuentra el reembolso por su metadata y lo deja reembolsado con su referencia')]
    public function test_pago_e28_el_aviso_firmado_de_stripe_pone_al_dia_el_reembolso(): void
    {
        config(['pasarela.stripe.llave_avisos' => self::LLAVE_DE_AVISOS]);
        $reembolso = $this->reembolsoPendiente(Pago::TARJETA);
        $cuerpo = CargasDeStripe::evento('refund.updated', CargasDeStripe::reembolso('succeeded', 18000, [
            'pago' => $reembolso->pago->id_publico,
            'reembolso' => (string) $reembolso->getKey(),
        ]), 'evt_reembolso_de_prueba');

        $this->avisoCrudo($cuerpo, ['Stripe-Signature' => CargasDeStripe::firma($cuerpo, self::LLAVE_DE_AVISOS, CarbonImmutable::now()->getTimestamp())])
            ->assertOk();

        $this->assertSame(Reembolso::REEMBOLSADO, $reembolso->fresh()->estado);
        $this->assertSame(CargasDeStripe::REEMBOLSO, $reembolso->fresh()->id_pasarela_reembolso);
        $this->assertSame(EventoPasarela::REEMBOLSO, EventoPasarela::query()->where('id_pasarela_evento', 'evt_reembolso_de_prueba')->value('tipo'));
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
