<?php

namespace Tests\Feature\Repartidor;

use App\Filament\Pages\MonitoreoDePedidos;
use App\Filament\Resources\Repartidores\Pages\ListRepartidores;
use App\Models\PedidoAsignacion;
use App\Models\Repartidor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\AltaLavanderias\Soporte\PanelDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\Estados\Soporte\EstadosDePrueba;
use Tests\Feature\PedidosLavanderia\Soporte\PedidosDeLaLavanderiaDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\Feature\Repartidor\Soporte\RepartidorDePrueba;
use Tests\TestCase;

/**
 * La asignación en el panel de administración (Filament, ADR-0003): "Asignar repartidor" en el monitoreo de pedidos
 * (NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3, Módulo D #4; :18, Módulo C #2; C-260), con la misma operación de la API,
 * App\Repartidores\AsignacionDeRepartidor; y "Lavandería" en la lista de repartidores, que liga al repartidor con la
 * lavandería que le asigna sus pedidos (Módulo D #2; App\Repartidores\LavanderiaDelRepartidor).
 *
 * Escenarios: repartidor-E38, repartidor-E40, repartidor-E41 y repartidor-E42 · Spec:
 * openspec/changes/repartidor/specs/repartidor/spec.md · Tarea 3.4
 */
class AsignacionEnElPanelTest extends TestCase
{
    use AgendaDePrueba;
    use EstadosDePrueba;
    use LavanderiasDePrueba;
    use PanelDePrueba;
    use PedidosDeLaLavanderiaDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;
    use RepartidorDePrueba;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedido();
    }

    #[TestDox('repartidor-E38 y E42: en el monitoreo del panel, la administración ve quién reparte cada pedido y lo asigna con "Asignar repartidor"; después ve "por aceptar" y el botón dice "Reasignar"')]
    public function test_repartidor_e38_la_administracion_asigna_desde_el_monitoreo_del_panel(): void
    {
        $pedido = $this->pedidoConfirmadoDe($this->cuentaDeUsuario());
        $repartidor = $this->repartidorActivo();
        $repartidor->cuenta->forceFill(['nombre' => 'Repartidor del panel'])->save();
        $administracion = $this->comoAdministracion();

        Livewire::test(MonitoreoDePedidos::class)
            ->assertTableColumnStateSet('repartidor_del_pedido', 'Sin repartidor', $pedido)
            ->assertTableActionVisible('asignarRepartidor', $pedido)
            ->callTableAction('asignarRepartidor', $pedido, data: ['repartidor' => $repartidor->getKey()])
            ->assertHasNoTableActionErrors();

        $oferta = $pedido->asignaciones()->sole();
        $this->assertSame([PedidoAsignacion::OFRECIDO, $repartidor->getKey(), $administracion->getKey()], [$oferta->estado, $oferta->id_repartidores, $oferta->id_usuarios]);

        Livewire::test(MonitoreoDePedidos::class)
            ->assertTableColumnStateSet('repartidor_del_pedido', 'Repartidor del panel · por aceptar', $pedido)
            ->assertTableActionHasLabel('asignarRepartidor', 'Reasignar', $pedido);
    }

    #[TestDox('repartidor-E40: "Reasignar" en el panel le pasa el pedido a otro repartidor y retira la oferta del primero')]
    public function test_repartidor_e40_reasignar_desde_el_panel(): void
    {
        $pedido = $this->pedidoAceptadoDe($this->cuentaDeUsuario());
        $primero = $this->repartidorActivo();
        $segundo = $this->repartidorActivo();
        $this->comoAdministracion();

        Livewire::test(MonitoreoDePedidos::class)
            ->callTableAction('asignarRepartidor', $pedido, data: ['repartidor' => $primero->getKey()])
            ->callTableAction('asignarRepartidor', $pedido, data: ['repartidor' => $segundo->getKey()])
            ->assertHasNoTableActionErrors();

        $this->assertSame(
            [[$primero->getKey(), PedidoAsignacion::RETIRADO], [$segundo->getKey(), PedidoAsignacion::OFRECIDO]],
            $pedido->asignaciones()->orderBy('id_pedido_asignaciones')->get()
                ->map(fn (PedidoAsignacion $oferta): array => [$oferta->id_repartidores, $oferta->estado])->all(),
        );
    }

    #[TestDox('repartidor-E38: en un pedido que la lavandería rechazó no hay "Asignar repartidor", y sin elegir repartidor la acción no asigna nada')]
    public function test_repartidor_e38_lo_que_el_panel_no_asigna(): void
    {
        $rechazado = $this->pedidoConfirmadoDe($this->cuentaDeUsuario());
        $this->rechazarComoLaLavanderia($rechazado);
        $pedido = $this->pedidoConfirmadoDe($this->cuentaDeUsuario());
        $this->comoAdministracion();

        Livewire::test(MonitoreoDePedidos::class)
            ->assertTableActionHidden('asignarRepartidor', $rechazado)
            ->callTableAction('asignarRepartidor', $pedido, data: ['repartidor' => null])
            ->assertHasTableActionErrors(['repartidor' => 'required']);

        $this->assertSame(0, PedidoAsignacion::query()->count());
    }

    #[TestDox('repartidor-E41: la administración liga al repartidor con una lavandería de su plaza desde la lista de repartidores, y lo desliga; una de otra plaza no se puede elegir')]
    public function test_repartidor_e41_la_administracion_liga_al_repartidor_con_su_lavanderia(): void
    {
        $repartidor = $this->repartidorActivo();
        [, $deOtraPlaza] = $this->otraPlazaConLavanderia();
        $this->comoAdministracion();

        Livewire::test(ListRepartidores::class)
            ->assertTableActionVisible('lavanderia', $repartidor)
            ->callTableAction('lavanderia', $repartidor, data: ['lavanderia' => $this->lavanderia->getKey()])
            ->assertHasNoTableActionErrors()
            ->assertTableColumnStateSet('lavanderia.nombre', $this->lavanderia->nombre, $repartidor);
        $this->assertSame($this->lavanderia->getKey(), $repartidor->fresh()->id_lavanderias);

        Livewire::test(ListRepartidores::class)
            ->callTableAction('lavanderia', $repartidor, data: ['lavanderia' => $deOtraPlaza->getKey()])
            ->assertHasTableActionErrors(['lavanderia']);
        $this->assertSame($this->lavanderia->getKey(), $repartidor->fresh()->id_lavanderias);

        Livewire::test(ListRepartidores::class)
            ->callTableAction('lavanderia', $repartidor, data: ['lavanderia' => null])
            ->assertHasNoTableActionErrors();
        $this->assertNull($repartidor->fresh()->id_lavanderias);

        // Un pendiente sin plaza todavía no se liga.
        Livewire::test(ListRepartidores::class)->assertTableActionHidden('lavanderia', Repartidor::factory()->pendiente()->create());
    }
}
