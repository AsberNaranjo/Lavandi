<?php

namespace Tests\Feature\Pago;

use App\Cobro\PasarelaSimulada;
use App\Cobro\RecepcionDeAvisos;
use App\Cobro\ReembolsoDelCobro;
use App\Models\EstadoPedido;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Reembolso;
use App\Models\Usuario;
use App\Pedidos\CambioDeEstado;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\Pago\Soporte\CobrosDePrueba;
use Tests\Feature\PedidosLavanderia\Soporte\PedidosDeLaLavanderiaDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * El reembolso de un pedido pagado que la lavandería rechaza con su motivo (NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3,
 * Módulo B #2). La regla es la lectura provisional de DD-103, que la deja abierta: rechazar devuelve todo lo pagado, por
 * el mismo camino que la cancelación a tiempo (C-259 y C-289; App\Cobro\ReembolsoDelCobro), al mismo medio de pago. El
 * efectivo de OXXO, que la pasarela no reembolsa, queda pendiente para la administración (pago-E24; DD-148).
 *
 * Y los reembolsos idempotentes (auditoria-ub-mode-2026-12-09.md, hallazgo I11): rechazar otra vez, volver a enviar o
 * reintentar después de una falla a medias no reembolsa dos veces.
 *
 * El pedido se paga como en la operación, por el webhook de la pasarela simulada; la lavandería rechaza con su sesión,
 * por la API del Módulo B. Lo de Stripe está en ReembolsoConStripeTest.
 *
 * Escenarios: pago-E25, pago-E26, estados-E19 y pedidos-lavanderia-E14 · Spec: openspec/changes/pago/specs/pago/spec.md ·
 * Tarea 6.5
 */
class ReembolsoAlRechazarTest extends TestCase
{
    use AgendaDePrueba;
    use CobrosDePrueba;
    use LavanderiasDePrueba;
    use PedidosDeLaLavanderiaDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;

    private const MOTIVO = 'Hoy no tenemos lugar para más ropa.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedido();
    }

    #[TestDox('pago-E25 y estados-E19: la lavandería rechaza con su motivo un pedido pagado con tarjeta: queda rechazado, el reembolso de todo lo pagado se registra con su motivo y la pasarela lo hace; el usuario ve el rechazo, el motivo y la devolución')]
    public function test_pago_e25_rechazar_un_pedido_pagado_con_tarjeta_lo_reembolsa(): void
    {
        $cobro = $this->cobroPagadoCon(Pago::TARJETA);

        $this->rechazar($cobro->pedido)->assertOk()->assertJsonPath('pedido.estado.codigo', EstadoPedido::RECHAZADO);

        $reembolso = Reembolso::sole();
        $this->assertSame($cobro->getKey(), $reembolso->id_pagos);
        $this->assertSame(self::MONTO_DE_PRUEBA, (string) $reembolso->monto);
        $this->assertSame(CambioDeEstado::MOTIVO_DEL_REEMBOLSO, $reembolso->motivo);
        $this->assertSame(Reembolso::REEMBOLSADO, $reembolso->estado);
        $this->assertStringStartsWith('reembolso-simulado-', (string) $reembolso->id_pasarela_reembolso);
        $this->assertCount(1, $this->peticionesDeReembolso());
        $this->assertSame(Pago::PAGADO, $cobro->fresh()->estado);

        $this->comoSuDuenio($cobro->pedido)
            ->assertOk()
            ->assertJsonPath('pedido.estado', ['codigo' => EstadoPedido::RECHAZADO, 'nombre' => 'Rechazado', 'visible_usuario' => false])
            ->assertJsonPath('pedido.rechazo', ['motivo' => self::MOTIVO, 'rechazado_en' => '2026-12-03T15:30:00Z'])
            ->assertJsonPath('pedido.reembolso', [
                'estado' => Reembolso::REEMBOLSADO,
                'monto' => self::MONTO_DE_PRUEBA,
                'metodo' => Pago::TARJETA,
                'reembolsado_en' => '2026-12-03T15:30:00Z',
            ])
            ->assertJsonPath('pedido.cancelacion.se_puede', false);
    }

    #[TestDox('pago-E25 y pago-E24: rechazado un pedido pagado en efectivo en OXXO, el reembolso queda pendiente, sin referencia y sin pedírselo a la pasarela; el usuario lo ve pendiente, en efectivo')]
    public function test_pago_e25_el_efectivo_del_rechazo_queda_pendiente(): void
    {
        $cobro = $this->cobroPagadoCon(Pago::EFECTIVO);

        $this->rechazar($cobro->pedido)->assertOk();

        $reembolso = Reembolso::sole();
        $this->assertSame(Reembolso::PENDIENTE, $reembolso->estado);
        $this->assertNull($reembolso->id_pasarela_reembolso);
        $this->assertSame(Reembolso::POR_EFECTIVO, $reembolso->razonPorAtender());
        $this->assertSame([], $this->peticionesDeReembolso());

        $this->comoSuDuenio($cobro->pedido)
            ->assertJsonPath('pedido.reembolso.estado', Reembolso::PENDIENTE)
            ->assertJsonPath('pedido.reembolso.metodo', Pago::EFECTIVO);
    }

    #[TestDox('pago-E25: si la pasarela no responde, el pedido queda rechazado igual y el reembolso pendiente, sin referencia, para reintentarlo')]
    public function test_pago_e25_si_la_pasarela_no_responde_el_rechazo_sigue(): void
    {
        $cobro = $this->cobroPagadoCon(Pago::TARJETA);
        $this->pasarelaSimulada()->sinResponderReembolsos();

        $this->rechazar($cobro->pedido)->assertOk()->assertJsonPath('pedido.estado.codigo', EstadoPedido::RECHAZADO);

        $this->assertSame(Reembolso::PENDIENTE, Reembolso::sole()->estado);
        $this->assertSame(Reembolso::POR_SIN_RESPUESTA, Reembolso::sole()->razonPorAtender());
    }

    #[TestDox('pago-E26: rechazar otra vez el mismo pedido no cambia nada: un solo reembolso y una sola petición a la pasarela; volver a enviarlo tampoco pide otro')]
    public function test_pago_e26_rechazar_dos_veces_no_reembolsa_dos_veces(): void
    {
        $cobro = $this->cobroPagadoCon(Pago::TARJETA);

        $this->rechazar($cobro->pedido)->assertOk();
        $this->rechazar($cobro->pedido)->assertConflict();
        app(ReembolsoDelCobro::class)->enviar(Reembolso::sole());

        $this->assertSame(1, Reembolso::count());
        $this->assertCount(1, $this->peticionesDeReembolso());
        $this->assertCount(1, $this->pasarelaSimulada()->reembolsosHechos());
    }

    #[TestDox('pago-E26: si la pasarela hizo el reembolso y su respuesta se perdió, queda pendiente sin referencia; al reintentarlo, la pasarela devuelve el mismo reembolso por su llave y no hace otro')]
    public function test_pago_e26_el_reintento_tras_una_falla_a_medias_no_reembolsa_dos_veces(): void
    {
        $cobro = $this->cobroPagadoCon(Pago::TARJETA);
        $this->pasarelaSimulada()->perderLaRespuestaDeReembolsos();

        $this->rechazar($cobro->pedido)->assertOk();

        $pendiente = Reembolso::sole();
        $this->assertSame(Reembolso::PENDIENTE, $pendiente->estado);
        $this->assertNull($pendiente->id_pasarela_reembolso);
        $hechos = $this->pasarelaSimulada()->reembolsosHechos();
        $this->assertCount(1, $hechos);

        // La pasarela vuelve a responder, y el mismo reembolso se envía otra vez.
        $this->app->forgetInstance(PasarelaSimulada::class);
        app(ReembolsoDelCobro::class)->enviar($pendiente->fresh());

        $this->assertSame(Reembolso::REEMBOLSADO, $pendiente->fresh()->estado);
        $this->assertSame(array_values($hechos)[0], $pendiente->fresh()->id_pasarela_reembolso);
        $this->assertSame($hechos, $this->pasarelaSimulada()->reembolsosHechos());
    }

    #[TestDox('pago-E26: si el aviso de que el reembolso ya se hizo llega antes que la respuesta de la pasarela, que dice que lo procesa, el reembolso se queda reembolsado: la respuesta no lo regresa a pendiente')]
    public function test_pago_e26_el_aviso_que_llega_antes_que_la_respuesta_no_se_pisa(): void
    {
        $cobro = $this->cobroPagadoCon(Pago::TARJETA);
        $this->pasarelaSimulada()->responderReembolsosPendientes();
        $this->pasarelaSimulada()->antesDeResponderElReembolso(function (Reembolso $reembolso, string $referencia): void {
            $aviso = $this->pasarelaSimulada()->avisoDeReembolso($reembolso, $referencia, Reembolso::REEMBOLSADO);
            app(RecepcionDeAvisos::class)->recibir($aviso['cuerpo'], array_change_key_case($aviso['cabeceras']));
        });

        $this->rechazar($cobro->pedido)->assertOk();

        $reembolso = Reembolso::sole();
        $this->assertSame(Reembolso::REEMBOLSADO, $reembolso->estado);
        $this->assertSame(array_values($this->pasarelaSimulada()->reembolsosHechos())[0], $reembolso->id_pasarela_reembolso);
        $this->assertSame('2026-12-03T15:30:00Z', $reembolso->reembolsado_en->toIso8601ZuluString());
    }

    /**
     * La lavandería del pedido lo rechaza con el motivo de prueba, con su sesión.
     */
    private function rechazar(Pedido $pedido): TestResponse
    {
        return $this->rechazarPedido($pedido->lavanderia->administrador, $pedido->id_publico, self::MOTIVO);
    }

    /**
     * Su dueño consulta el pedido con su sesión.
     */
    private function comoSuDuenio(Pedido $pedido): TestResponse
    {
        /** @var Usuario $cuenta */
        $cuenta = $pedido->usuario;
        $this->app['auth']->forgetGuards();

        return $this->withToken($cuenta->createToken('app')->plainTextToken)->getJson("/api/pedidos/{$pedido->id_publico}");
    }
}
