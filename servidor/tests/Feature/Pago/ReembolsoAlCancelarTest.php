<?php

namespace Tests\Feature\Pago;

use App\Cobro\PasarelaSimulada;
use App\Cobro\ReembolsoDelCobro;
use App\Models\EstadoPedido;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Reembolso;
use App\Models\Usuario;
use App\Pedidos\CancelacionDelPedido;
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
 * El reembolso de un pedido cancelado a tiempo (C-259 y C-289): la fila de reembolsos, en la misma transacción que la
 * cancelación y sin pasar de lo pagado, y lo que se le pide a la pasarela del cobro, al mismo medio de pago
 * (App\Cobro\ReembolsoDelCobro). Con la pasarela simulada; lo de Stripe está en ReembolsoConStripeTest.
 *
 * El pedido se paga como en la operación: se crea al aceptar el resumen, la app abre su checkout y la pasarela simulada
 * manda su aviso de aprobado por el webhook, con tarjeta o en efectivo. El reloj está a las 09:30 del jueves de prueba y
 * la ventana es de 11:00 a 12:00: se cancela a tiempo.
 *
 * Escenarios: pago-E16 y pago-E24 · Spec: openspec/changes/pago/specs/pago/spec.md · Tarea 6.1
 */
class ReembolsoAlCancelarTest extends TestCase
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

    #[TestDox('pago-E16: al cancelar a tiempo, servidor/ registra el reembolso de todo lo pagado, con la plaza del cobro y su motivo, se lo pide a la pasarela del cobro con su llave y queda reembolsado, con su referencia y su hora; el cobro sigue pagado')]
    public function test_pago_e16_el_reembolso_de_lo_pagado_por_la_pasarela(): void
    {
        $cobro = $this->cobroPagado(Pago::TARJETA);

        $this->cancelar($cobro->pedido)
            ->assertOk()
            ->assertJsonPath('pedido.reembolso', [
                'estado' => Reembolso::REEMBOLSADO,
                'monto' => self::MONTO_DE_PRUEBA,
                'metodo' => Pago::TARJETA,
                'reembolsado_en' => '2026-12-03T15:30:00Z',
            ]);

        $reembolso = Reembolso::sole();
        $this->assertSame($cobro->getKey(), $reembolso->id_pagos);
        $this->assertSame($cobro->id_plazas, $reembolso->id_plazas);
        $this->assertSame(self::MONTO_DE_PRUEBA, (string) $reembolso->monto);
        $this->assertSame(CancelacionDelPedido::MOTIVO_DEL_REEMBOLSO, $reembolso->motivo);
        $this->assertSame(Reembolso::REEMBOLSADO, $reembolso->estado);
        $this->assertStringStartsWith('reembolso-simulado-', (string) $reembolso->id_pasarela_reembolso);
        $this->assertSame('2026-12-03T15:30:00Z', $reembolso->reembolsado_en->toIso8601ZuluString());

        // A la pasarela del cobro, con la llave del entorno, por lo pagado y para la orden que se pagó.
        $this->assertSame([[
            'operacion' => 'reembolsar',
            'autorizacion' => 'Bearer '.config('pasarela.simulada.llave'),
            'orden' => $cobro->id_pasarela_orden,
            'monto' => self::MONTO_DE_PRUEBA,
            'pago' => $cobro->id_publico,
            'reembolso' => (string) $reembolso->getKey(),
        ]], $this->peticionesDeReembolso());

        // Se pagó: lo que se devolvió está en reembolsos.
        $this->assertSame(Pago::PAGADO, $cobro->fresh()->estado);
    }

    #[TestDox('pago-E16: si la pasarela no responde, el pedido queda cancelado igual y el reembolso pendiente, sin referencia; al enviarlo otra vez con la pasarela de vuelta, queda reembolsado, sin otra fila')]
    public function test_pago_e16_si_la_pasarela_falla_el_reembolso_queda_pendiente(): void
    {
        $cobro = $this->cobroPagado(Pago::TARJETA);
        $this->pasarelaSimulada()->sinResponderReembolsos();

        $this->cancelar($cobro->pedido)
            ->assertOk()
            ->assertJsonPath('pedido.estado.codigo', EstadoPedido::CANCELADO)
            ->assertJsonPath('pedido.reembolso.estado', Reembolso::PENDIENTE)
            ->assertJsonPath('pedido.reembolso.reembolsado_en', null);

        $pendiente = Reembolso::sole();
        $this->assertSame(Reembolso::PENDIENTE, $pendiente->estado);
        $this->assertNull($pendiente->id_pasarela_reembolso);
        $this->assertNull($pendiente->reembolsado_en);

        // La pasarela vuelve: el mismo reembolso se envía otra vez.
        $this->app->forgetInstance(PasarelaSimulada::class);
        app(ReembolsoDelCobro::class)->enviar($pendiente->fresh());

        $this->assertSame(Reembolso::REEMBOLSADO, Reembolso::sole()->estado);
        $this->assertNotNull(Reembolso::sole()->id_pasarela_reembolso);
    }

    #[TestDox('pago-E16: un reembolso nunca pasa de lo pagado: cuenta lo pendiente y lo reembolsado, no lo fallido, y un cobro ya reembolsado entero o sin pagar no lleva otro')]
    public function test_pago_e16_el_reembolso_no_pasa_de_lo_pagado(): void
    {
        $cobro = $this->cobroPagado(Pago::TARJETA);
        $reembolsos = app(ReembolsoDelCobro::class);
        Reembolso::create(['id_pagos' => $cobro->getKey(), 'monto' => '40.00', 'estado' => Reembolso::PENDIENTE]);
        Reembolso::create(['id_pagos' => $cobro->getKey(), 'monto' => '180.00', 'estado' => Reembolso::FALLIDO]);

        $resto = DB::transaction(fn (): ?Reembolso => $reembolsos->registrarTodoLoPagado($cobro, 'Prueba.'));

        $this->assertSame('140.00', (string) $resto?->monto);
        $this->assertSame(Reembolso::PENDIENTE, $resto->estado);
        $this->assertNull(DB::transaction(fn (): ?Reembolso => $reembolsos->registrarTodoLoPagado($cobro, 'Prueba.')));

        // Un cobro que no está pagado no se reembolsa.
        $pendiente = $this->cobroPendiente($this->pedidoPorPagar());
        $this->assertNull(DB::transaction(fn (): ?Reembolso => $reembolsos->registrarTodoLoPagado($pendiente, 'Prueba.')));
        $this->assertSame(0, $pendiente->reembolsos()->count());
    }

    #[TestDox('pago-E24: un pedido pagado en efectivo en OXXO se cancela a tiempo y su reembolso queda pendiente, sin referencia y sin pedírselo a la pasarela, que no reembolsa el efectivo')]
    public function test_pago_e24_el_efectivo_no_se_reembolsa_solo(): void
    {
        $cobro = $this->cobroPagado(Pago::EFECTIVO);

        $this->cancelar($cobro->pedido)
            ->assertOk()
            ->assertJsonPath('pedido.estado.codigo', EstadoPedido::CANCELADO)
            ->assertJsonPath('pedido.reembolso', [
                'estado' => Reembolso::PENDIENTE,
                'monto' => self::MONTO_DE_PRUEBA,
                'metodo' => Pago::EFECTIVO,
                'reembolsado_en' => null,
            ]);

        $reembolso = Reembolso::sole();
        $this->assertSame(Reembolso::PENDIENTE, $reembolso->estado);
        $this->assertNull($reembolso->id_pasarela_reembolso);
        $this->assertSame([], $this->peticionesDeReembolso());

        // Enviarlo otra vez tampoco se lo pide a la pasarela: sigue pendiente.
        app(ReembolsoDelCobro::class)->enviar($reembolso);
        $this->assertSame(Reembolso::PENDIENTE, $reembolso->fresh()->estado);
        $this->assertSame([], $this->peticionesDeReembolso());
    }

    /**
     * El cobro de un pedido nuevo, pagado por la pasarela simulada con ese método, por el camino real: su checkout y el
     * aviso de aprobado, que trae el método, por el webhook. El pedido queda confirmado.
     */
    private function cobroPagado(string $metodo): Pago
    {
        $cobro = $this->conCheckout($this->cobroPendiente($this->pedidoPorPagar()));
        $aviso = $this->pasarelaSimulada()->avisoSimulado($cobro->id_pasarela_orden, 'aprobado', datos: ['metodo' => $metodo]);
        $this->avisoCrudo($aviso['cuerpo'], $aviso['cabeceras'])->assertOk();

        $pagado = $cobro->fresh();
        $this->assertSame(Pago::PAGADO, $pagado->estado);
        $this->assertSame($metodo, $pagado->metodo);
        $this->assertSame(EstadoPedido::CONFIRMADO, $pagado->pedido->estado->codigo);

        return $pagado;
    }

    /**
     * Su dueño cancela el pedido con su sesión.
     */
    private function cancelar(Pedido $pedido): TestResponse
    {
        /** @var Usuario $cuenta */
        $cuenta = $pedido->usuario;
        $this->app['auth']->forgetGuards();

        return $this->withToken($cuenta->createToken('app')->plainTextToken)->postJson("/api/pedidos/{$pedido->id_publico}/cancelar");
    }

    /**
     * Las peticiones de reembolso que recibió la pasarela simulada.
     *
     * @return list<array<string, string>>
     */
    private function peticionesDeReembolso(): array
    {
        return array_values(array_filter(
            $this->pasarelaSimulada()->peticiones(),
            fn (array $peticion): bool => $peticion['operacion'] === 'reembolsar',
        ));
    }
}
