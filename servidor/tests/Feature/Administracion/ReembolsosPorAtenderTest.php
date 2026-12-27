<?php

namespace Tests\Feature\Administracion;

use App\Autorizacion\Autorizacion;
use App\Cobro\ReembolsoDelCobro;
use App\Filament\Pages\ReembolsosPorAtender;
use App\Models\Pago;
use App\Models\Reembolso;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\AltaLavanderias\Soporte\PanelDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\Pago\Soporte\CobrosDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * La página "Reembolsos por atender" del panel (pago-E27; tarea 6.4 de openspec/changes/pago/tasks.md): los reembolsos
 * que la pasarela no hizo, "Marcar como resuelto" con una nota y "Reintentar en la pasarela" en los que se quedaron sin
 * respuesta. Las mismas operaciones que la API de la app (ReembolsosPendientesTest).
 *
 * Escenarios: pago-E24, pago-E26 y pago-E27 · Spec: openspec/changes/pago/specs/pago/spec.md · Tarea 6.4
 */
class ReembolsosPorAtenderTest extends TestCase
{
    use AgendaDePrueba;
    use CobrosDePrueba;
    use LavanderiasDePrueba;
    use PanelDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;

    private const NOTA = 'Transferencia SPEI de prueba, folio 123.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedido();
    }

    #[TestDox('pago-E27: la página lista los reembolsos que esperan, con su folio y lo que falta, y no los que la pasarela hizo')]
    public function test_pago_e27_la_pagina_lista_los_que_esperan(): void
    {
        $efectivo = $this->reembolso(Pago::EFECTIVO);
        $fallido = $this->reembolso(Pago::TARJETA, ['estado' => Reembolso::FALLIDO, 'id_pasarela_reembolso' => 're_fallido']);
        $hecho = $this->reembolso(Pago::TARJETA, ['estado' => Reembolso::REEMBOLSADO, 'id_pasarela_reembolso' => 're_hecho', 'reembolsado_en' => now()]);
        $this->comoAdministracion();

        Livewire::test(ReembolsosPorAtender::class)
            ->assertCanSeeTableRecords([$efectivo, $fallido], inOrder: true)
            ->assertCanNotSeeTableRecords([$hecho])
            ->assertSee($efectivo->pago->pedido->folio)
            ->assertSee(ReembolsosPorAtender::RAZONES[Reembolso::POR_EFECTIVO])
            ->assertSee(ReembolsosPorAtender::RAZONES[Reembolso::POR_FALLIDO]);
    }

    #[TestDox('pago-E27: "Marcar como resuelto" pide la nota; con ella, el reembolso queda reembolsado con la cuenta y la nota, y sale de la lista')]
    public function test_pago_e27_marcar_como_resuelto_con_nota(): void
    {
        $reembolso = $this->reembolso(Pago::EFECTIVO);
        $administracion = $this->comoAdministracion();

        Livewire::test(ReembolsosPorAtender::class)
            ->callTableAction('resolver', $reembolso, data: ['nota' => ''])
            ->assertHasTableActionErrors(['nota' => 'required']);
        $this->assertNull($reembolso->fresh()->resuelto_en);

        Livewire::test(ReembolsosPorAtender::class)
            ->callTableAction('resolver', $reembolso, data: ['nota' => self::NOTA])
            ->assertHasNoTableActionErrors()
            ->assertCanNotSeeTableRecords([$reembolso]);

        $resuelto = $reembolso->fresh();
        $this->assertSame(Reembolso::REEMBOLSADO, $resuelto->estado);
        $this->assertSame(self::NOTA, $resuelto->nota);
        $this->assertSame($administracion->getKey(), $resuelto->id_usuarios);
    }

    #[TestDox('pago-E26: "Reintentar en la pasarela" solo aparece en el que se quedó sin respuesta, y lo deja reembolsado')]
    public function test_pago_e26_reintentar_en_la_pasarela(): void
    {
        $sinRespuesta = $this->reembolso(Pago::TARJETA);
        $efectivo = $this->reembolso(Pago::EFECTIVO);
        $this->comoAdministracion();

        Livewire::test(ReembolsosPorAtender::class)
            ->assertTableActionVisible('reintentar', $sinRespuesta)
            ->assertTableActionHidden('reintentar', $efectivo)
            ->callTableAction('reintentar', $sinRespuesta)
            ->assertCanNotSeeTableRecords([$sinRespuesta]);

        $this->assertSame(Reembolso::REEMBOLSADO, $sinRespuesta->fresh()->estado);
        $this->assertCount(1, $this->peticionesDeReembolso());
    }

    #[TestDox('pago-E27: una cuenta de usuario, de socio lavandería o de socio repartidor no abre la página ni ve ningún reembolso')]
    public function test_pago_e27_otra_cuenta_no_entra(): void
    {
        $reembolso = $this->reembolso(Pago::EFECTIVO);

        foreach ([Rol::USUARIO, Rol::LAVANDERIA, Rol::REPARTIDOR] as $rol) {
            $cuenta = Usuario::factory()->conRol($rol)->create();
            $this->actingAs($cuenta, 'web');

            $this->assertFalse(app(Autorizacion::class)->puedeAtenderLosReembolsos($cuenta), $rol);
            $this->assertSame(0, app(Autorizacion::class)->reembolsosDelPanel($cuenta)->count(), $rol);
            $respuesta = $this->get('/admin/reembolsos-por-atender')->assertForbidden();
            $this->assertStringNotContainsString($reembolso->pago->pedido->folio, $respuesta->getContent());
            Livewire::test(ReembolsosPorAtender::class)->assertForbidden();
        }

        $this->assertNull($reembolso->fresh()->resuelto_en);
    }

    /**
     * Un reembolso pendiente, sin referencia, de todo lo pagado de un cobro pagado con ese método, con las columnas que se
     * pasan encima.
     *
     * @param  array<string, mixed>  $datos
     */
    private function reembolso(string $metodo, array $datos = []): Reembolso
    {
        $cobro = $this->cobroPagadoCon($metodo);
        $reembolso = DB::transaction(fn (): ?Reembolso => app(ReembolsoDelCobro::class)->registrarTodoLoPagado($cobro, 'Prueba.'));
        $reembolso->forceFill($datos)->save();

        return $reembolso->fresh();
    }
}
