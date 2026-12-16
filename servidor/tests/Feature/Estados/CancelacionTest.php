<?php

namespace Tests\Feature\Estados;

use App\Cobro\PasarelaSimulada;
use App\Models\EstadoPedido;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Reembolso;
use App\Models\Rol;
use App\Models\Usuario;
use App\Pedidos\CancelacionNoPermitida;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\Estados\Soporte\EstadosDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * La cancelación del pedido por su dueño: hasta 30 minutos antes del inicio de su ventana de recolección, con el
 * reembolso de lo que pagó; después, ya no (C-259 y C-289, que cierran DD-016; App\Pedidos\CancelacionDelPedido). Lo que
 * ve el usuario de un pedido cancelado, fuera de los cinco (adenda del 2026-12-14 de ADR-0021).
 *
 * El reloj está a las 09:30 del jueves de prueba, en la hora de la plaza (UTC-6), y la ventana del pedido es de 11:00 a
 * 12:00: el límite es a las 10:30 de la plaza, las 16:30 en UTC. El cobro lo paga la pasarela simulada, con tarjeta, por
 * el precio estimado del pedido (C-296; PRECIO_ESTIMADO_DE_PRUEBA). Lo del reembolso en sí está en
 * tests/Feature/Pago/ReembolsoAlCancelarTest.php.
 *
 * La ruta es POST /api/pedidos/{id_publico}/cancelar; la consulta, GET /api/pedidos/{id_publico}.
 *
 * Escenarios: estados-E20, estados-E28, estados-E29 y estados-E30 · Spec:
 * openspec/changes/estados-del-pedido/specs/estados/spec.md · Tareas 6.5 y 7.1
 */
class CancelacionTest extends TestCase
{
    use AgendaDePrueba;
    use EstadosDePrueba;
    use LavanderiasDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;

    private Usuario $cuenta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedido();
        $this->cuenta = $this->cuentaDeUsuario();
    }

    #[TestDox('estados-E28: antes del límite, la consulta del pedido confirmado dice que se puede cancelar y hasta qué hora, en la hora de la plaza')]
    public function test_estados_e28_la_consulta_dice_que_se_puede_cancelar_y_hasta_cuando(): void
    {
        $pedido = $this->pedidoConfirmadoDe($this->cuenta);

        $this->consultarPedido($this->cuenta, $pedido->id_publico)
            ->assertOk()
            ->assertJsonPath('pedido.cancelado_en', null)
            ->assertJsonPath('pedido.reembolso', null)
            // 30 minutos antes de las 11:00 de la plaza: las 10:30, aunque en UTC sean las 16:30.
            ->assertJsonPath('pedido.cancelacion', [
                'se_puede' => true,
                'motivo' => null,
                'limite' => '2026-12-03T10:30:00-06:00',
                'hora_limite' => '10:30',
            ]);
    }

    #[TestDox('estados-E28: el usuario cancela su pedido confirmado justo en el límite, 30 minutos antes del inicio de su ventana: queda cancelado, con cancelado_en y su evento con la cuenta del usuario, y su cobro reembolsado completo')]
    public function test_estados_e28_cancelar_en_el_limite(): void
    {
        $pedido = $this->pedidoConfirmadoDe($this->cuenta);
        $eventos = $pedido->eventos()->count();
        $this->elJuevesALas('10:30:00');

        $this->cancelarComoElUsuario($this->cuenta, $pedido->id_publico)
            ->assertOk()
            ->assertJsonPath('pedido.id_publico', $pedido->id_publico)
            ->assertJsonPath('pedido.estado', ['codigo' => 'cancelado', 'nombre' => 'Cancelado', 'visible_usuario' => false])
            ->assertJsonPath('pedido.cancelado_en', '2026-12-03T16:30:00Z')
            ->assertJsonPath('pedido.cancelacion.se_puede', false)
            ->assertJsonPath('pedido.cancelacion.motivo', 'estado')
            ->assertJsonPath('pedido.reembolso', [
                'estado' => Reembolso::REEMBOLSADO,
                'monto' => self::PRECIO_ESTIMADO_DE_PRUEBA,
                'metodo' => Pago::TARJETA,
                'reembolsado_en' => '2026-12-03T16:30:00Z',
            ]);

        $cancelado = $pedido->fresh();
        $this->assertSame(EstadoPedido::CANCELADO, $cancelado->estado->codigo);
        $this->assertSame('2026-12-03T16:30:00Z', $cancelado->cancelado_en->toIso8601ZuluString());
        // El folio y la confirmación se quedan: el pedido se pagó y se confirmó antes de cancelarse.
        $this->assertSame($pedido->folio, $cancelado->folio);

        $this->assertSame($eventos + 1, $cancelado->eventos()->count());
        $evento = $cancelado->eventos()->orderByDesc('id_pedido_eventos')->firstOrFail();
        $this->assertSame(EstadoPedido::CANCELADO, $evento->estado->codigo);
        $this->assertSame($this->cuenta->getKey(), $evento->id_usuarios);
        $this->assertSame('2026-12-03T16:30:00Z', $evento->ocurrido_en->toIso8601ZuluString());

        $reembolso = $cancelado->cobro->reembolsos()->sole();
        $this->assertSame(Reembolso::REEMBOLSADO, $reembolso->estado);
        $this->assertSame(self::PRECIO_ESTIMADO_DE_PRUEBA, (string) $reembolso->monto);
    }

    #[TestDox('estados-E28: también se cancela el pedido que la lavandería ya aceptó y que todavía no se recolecta, que el usuario ve como Confirmado')]
    public function test_estados_e28_se_cancela_aunque_la_lavanderia_lo_haya_aceptado(): void
    {
        $pedido = $this->pedidoAceptadoDe($this->cuenta);

        $this->cancelarComoElUsuario($this->cuenta, $pedido->id_publico)
            ->assertOk()
            ->assertJsonPath('pedido.estado.codigo', EstadoPedido::CANCELADO);

        $this->assertSame(EstadoPedido::CANCELADO, $pedido->fresh()->estado->codigo);
    }

    #[TestDox('estados-E29: un segundo después del límite el servidor responde que ya pasó la hora para cancelarlo, con la hora de la plaza, y el pedido, su cobro y su historial no cambian')]
    public function test_estados_e29_despues_del_limite_ya_no_se_cancela(): void
    {
        $pedido = $this->pedidoConfirmadoDe($this->cuenta);
        $eventos = $pedido->eventos()->count();
        $this->elJuevesALas('10:30:01');

        $this->cancelarComoElUsuario($this->cuenta, $pedido->id_publico)
            ->assertStatus(409)
            ->assertJsonPath('message', 'Ya pasó la hora para cancelar este pedido: se podía hasta las 10:30.')
            ->assertJsonPath('pedido.estado.codigo', EstadoPedido::CONFIRMADO)
            ->assertJsonPath('pedido.cancelacion', [
                'se_puede' => false,
                'motivo' => 'fuera_de_plazo',
                'limite' => '2026-12-03T10:30:00-06:00',
                'hora_limite' => '10:30',
            ]);

        $this->assertSinCambios($pedido, $eventos);
    }

    #[TestDox('estados-E29: con la ventana ya empezada tampoco se cancela, y la consulta del pedido dice que pasó el límite')]
    public function test_estados_e29_con_la_ventana_empezada_tampoco(): void
    {
        $pedido = $this->pedidoConfirmadoDe($this->cuenta);
        $eventos = $pedido->eventos()->count();
        $this->elJuevesALas('11:05:00');

        $this->cancelarComoElUsuario($this->cuenta, $pedido->id_publico)->assertStatus(409);

        $this->consultarPedido($this->cuenta, $pedido->id_publico)
            ->assertOk()
            ->assertJsonPath('pedido.cancelacion.se_puede', false)
            ->assertJsonPath('pedido.cancelacion.motivo', 'fuera_de_plazo');
        $this->assertSinCambios($pedido, $eventos);
    }

    #[TestDox('estados-E29: lo que la app manda en el cuerpo, como una hora o un estado, no cambia la regla: el servidor usa su hora')]
    public function test_estados_e29_el_servidor_no_se_fia_de_la_app(): void
    {
        $pedido = $this->pedidoConfirmadoDe($this->cuenta);
        $this->elJuevesALas('10:45:00');
        $this->app['auth']->forgetGuards();

        $this->withToken($this->cuenta->createToken('app')->plainTextToken)
            ->postJson("/api/pedidos/{$pedido->id_publico}/cancelar", [
                'ahora' => '2026-12-03T09:00:00-06:00',
                'se_puede' => true,
                'estado' => EstadoPedido::CANCELADO,
            ])
            ->assertStatus(409);

        $this->assertSame(EstadoPedido::CONFIRMADO, $pedido->fresh()->estado->codigo);
    }

    #[TestDox('estados-E30: un pedido recolectado, uno rechazado, uno ya cancelado y uno que espera su pago no se cancelan: a su dueño se le dice que ya no se puede, y no se reembolsa nada')]
    public function test_estados_e30_en_otro_estado_no_se_cancela(): void
    {
        $recolectado = $this->pedidoAceptadoDe($this->cuenta);
        $this->marcarComoLaLavanderia($recolectado, EstadoPedido::RECOLECTADO);

        $rechazado = $this->pedidoConfirmadoDe($this->cuenta);
        $this->rechazarComoLaLavanderia($rechazado);

        $cancelado = $this->pedidoConfirmadoDe($this->cuenta);
        $this->cancelarComoElUsuario($this->cuenta, $cancelado->id_publico)->assertOk();

        $porPagar = Pedido::query()->where('id_publico', $this->aceptarResumen(
            $this->cuenta,
            $this->resumen($this->direccionDe($this->cuenta)),
        )->json('pedido.id_publico'))->sole();

        foreach ([$recolectado, $rechazado, $cancelado, $porPagar] as $pedido) {
            $estado = $pedido->fresh()->estado->codigo;
            $eventos = $pedido->eventos()->count();

            $this->cancelarComoElUsuario($this->cuenta, $pedido->id_publico)
                ->assertStatus(409)
                ->assertJsonPath('message', CancelacionNoPermitida::POR_SU_ESTADO)
                ->assertJsonPath('pedido.cancelacion.motivo', 'estado');

            $this->assertSame($estado, $pedido->fresh()->estado->codigo, $estado);
            $this->assertSame($eventos, $pedido->eventos()->count(), $estado);
        }

        // Los intentos no reembolsan nada: el cancelado tiene el suyo y el rechazado, el de su rechazo (pago-E25), uno
        // cada uno.
        $this->assertEqualsCanonicalizing(
            [$cancelado->cobro->getKey(), $rechazado->cobro->getKey()],
            Reembolso::query()->pluck('id_pagos')->all(),
        );
    }

    #[TestDox('estados-E30: el pedido de otra cuenta, uno que no existe y un folio responden que no existe, sin datos, y nada cambia; una cuenta de lavandería no tiene acceso')]
    public function test_estados_e30_solo_su_duenio_lo_cancela(): void
    {
        $pedido = $this->pedidoConfirmadoDe($this->cuenta);
        $eventos = $pedido->eventos()->count();
        $otra = $this->cuentaDeUsuario();

        foreach ([$pedido->id_publico, strtoupper($pedido->id_publico), '01JD8X6M3V2C9Q4W5E7R8T0Y1Z', $pedido->folio] as $identificador) {
            $this->cancelarComoElUsuario($otra, $identificador)
                ->assertNotFound()
                ->assertExactJson(['message' => 'No existe el pedido.']);
        }

        $this->cancelarComoElUsuario($this->cuentaDeLaLavanderia($pedido), $pedido->id_publico)->assertForbidden();
        $this->cancelarComoElUsuario(Usuario::factory()->conRol(Rol::ADMINISTRACION)->create(), $pedido->id_publico)
            ->assertForbidden();

        $this->assertSinCambios($pedido, $eventos);

        // Su dueño sí, también con el identificador en mayúsculas.
        $this->cancelarComoElUsuario($this->cuenta, strtoupper($pedido->id_publico))->assertOk();
    }

    #[TestDox('estados-E30: dos peticiones de cancelar del mismo pedido lo cancelan una vez, con un solo evento y un solo reembolso')]
    public function test_estados_e30_cancelar_dos_veces_no_reembolsa_dos_veces(): void
    {
        $pedido = $this->pedidoConfirmadoDe($this->cuenta);
        $eventos = $pedido->eventos()->count();

        $this->cancelarComoElUsuario($this->cuenta, $pedido->id_publico)->assertOk();
        $this->cancelarComoElUsuario($this->cuenta, $pedido->id_publico)->assertStatus(409);

        $this->assertSame($eventos + 1, $pedido->eventos()->count());
        $this->assertSame(1, Reembolso::count());
        $this->assertCount(1, array_filter(
            app(PasarelaSimulada::class)->peticiones(),
            fn (array $peticion): bool => $peticion['operacion'] === 'reembolsar',
        ));
    }

    #[TestDox('estados-E20: el usuario consulta su pedido cancelado y la api lo entrega fuera de los cinco, como Cancelado, con cancelado_en y su devolución, sin estado actual en el seguimiento')]
    public function test_estados_e20_lo_que_ve_el_usuario_de_su_pedido_cancelado(): void
    {
        $pedido = $this->pedidoConfirmadoDe($this->cuenta);
        $this->cancelarComoElUsuario($this->cuenta, $pedido->id_publico)->assertOk();

        $respuesta = $this->consultarPedido($this->cuenta, $pedido->id_publico)
            ->assertOk()
            ->assertJsonPath('pedido.estado', ['codigo' => 'cancelado', 'nombre' => 'Cancelado', 'visible_usuario' => false])
            ->assertJsonPath('pedido.cancelado_en', '2026-12-03T15:30:00Z')
            ->assertJsonPath('pedido.reembolso.estado', Reembolso::REEMBOLSADO)
            ->assertJsonPath('pedido.reembolso.monto', self::PRECIO_ESTIMADO_DE_PRUEBA);

        // Los cinco del seguimiento siguen, en su orden; ninguno es el cancelado.
        $this->assertSame(
            ['confirmado', 'recolectado', 'en_proceso', 'listo', 'entregado'],
            array_column($respuesta->json('pedido.seguimiento'), 'codigo'),
        );

        // Y en el historial de la cuenta sale con su estado.
        $this->assertSame(
            ['codigo' => 'cancelado', 'nombre' => 'Cancelado', 'visible_usuario' => false],
            collect($this->withToken($this->cuenta->createToken('app')->plainTextToken)->getJson('/api/pedidos')->json('pedidos'))
                ->firstWhere('id_publico', $pedido->id_publico)['estado'],
        );
    }

    #[TestDox('estados-E20: el pedido cancelado cuenta como cancelado: sale de los pedidos activos de la lavandería, del repartidor y del monitoreo')]
    public function test_estados_e20_el_cancelado_sale_de_los_pedidos_activos(): void
    {
        $pedido = $this->pedidoAceptadoDe($this->cuenta);
        $activo = $this->pedidoConfirmadoDe($this->cuenta);

        $this->cancelarComoElUsuario($this->cuenta, $pedido->id_publico)->assertOk();

        foreach (['activosDeLaLavanderia', 'activosDelRepartidor', 'activosDelMonitoreo'] as $lista) {
            $ids = Pedido::query()->{$lista}()->pluck('id_publico')->all();

            $this->assertNotContains($pedido->id_publico, $ids, $lista);
            $this->assertContains($activo->id_publico, $ids, $lista);
        }

        $this->assertNotContains(EstadoPedido::CANCELADO, Pedido::ESTADOS_ACTIVOS_DEL_MONITOREO);
    }

    /**
     * El pedido sigue confirmado, con el mismo historial, su cobro pagado y sin ningún reembolso, y la pasarela no
     * recibió ninguna petición de reembolso.
     */
    private function assertSinCambios(Pedido $pedido, int $eventos): void
    {
        $igual = $pedido->fresh();

        $this->assertSame(EstadoPedido::CONFIRMADO, $igual->estado->codigo);
        $this->assertNull($igual->cancelado_en);
        $this->assertSame($eventos, $igual->eventos()->count());
        $this->assertSame(Pago::PAGADO, $igual->cobro->estado);
        $this->assertSame(0, Reembolso::count());
        $this->assertSame([], array_values(array_filter(
            app(PasarelaSimulada::class)->peticiones(),
            fn (array $peticion): bool => $peticion['operacion'] === 'reembolsar',
        )));
    }
}
