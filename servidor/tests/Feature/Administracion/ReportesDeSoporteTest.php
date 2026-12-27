<?php

namespace Tests\Feature\Administracion;

use App\Filament\Resources\ReportesSoporte\Pages\ListReportesSoporte;
use App\Filament\Resources\ReportesSoporte\Pages\ViewReporteSoporte;
use App\Filament\Resources\ReportesSoporte\ReporteSoporteResource;
use App\Models\ReporteSoporte;
use App\Models\Rol;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\AltaLavanderias\Soporte\PanelDePrueba;
use Tests\Feature\PerfilUsuario\Soporte\PerfilDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * Los reportes del formulario de Soporte, en el panel (NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo A #16,
 * "formulario de reporte"; hallazgo M13 de la auditoría del 2026-12-07): la lista con el filtro por estado, la ficha y
 * "Marcar como atendido".
 *
 * Es la lectura provisional de DD-108, que sigue abierta: el reporte le llega a la administración. Los reportes nacen
 * como en la app, por POST /api/soporte/reportes con la sesión de la persona; el reloj está fijo.
 *
 * Escenarios: administracion-E40 y administracion-E41 · Spec: openspec/changes/administracion/specs/administracion/
 * spec.md · Tarea 8.1
 */
class ReportesDeSoporteTest extends TestCase
{
    use PanelDePrueba;
    use PerfilDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;

    private const ZONA = 'America/Mexico_City';

    private ReporteSoporte $conPedido;

    private ReporteSoporte $sinPlaza;

    private ReporteSoporte $atendido;

    private Usuario $ana;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.zona_horaria_sin_plaza' => self::ZONA]);
        $plaza = $this->plazaDePrueba();
        $this->ana = $this->cuentaDeUsuario(['correo' => 'ana@ejemplo.com', 'nombre' => 'Ana Pruebas', 'telefono' => '6181234567']);
        $beto = $this->cuentaDeUsuario(['correo' => 'beto@ejemplo.com']);
        $pedido = $this->pedidoDe($this->ana, $plaza);

        $this->conPedido = $this->reportar('2026-12-01 10:00:00', $this->ana, "La camisa azul llegó con una mancha.\nY sin un botón.", $pedido->id_publico);
        $this->sinPlaza = $this->reportar('2026-12-02 11:30:00', $beto, 'No me llega el correo.');
        $this->atendido = $this->reportar('2026-12-03 09:15:00', $beto, 'Ya lo resolví, gracias.');
        $this->atendido->forceFill(['estado' => ReporteSoporte::ATENDIDO, 'atendido_en' => now()])->save();
    }

    #[TestDox('administracion-E40: la lista trae los reportes del más reciente al más antiguo, con la cuenta, el pedido, la plaza y el estado, y se filtra por estado')]
    public function test_administracion_e40_la_lista_y_su_filtro_por_estado(): void
    {
        $this->comoAdministracion();

        Livewire::test(ListReportesSoporte::class)
            ->assertCanSeeTableRecords([$this->atendido, $this->sinPlaza, $this->conPedido], inOrder: true)
            ->assertSeeInOrder(['03/12/2026 09:15', '02/12/2026 11:30', '01/12/2026 10:00'])
            ->assertSee('ana@ejemplo.com')
            ->assertSee('Sin plaza')
            ->assertSee('Sin atender')
            ->assertSee('Atendido')
            ->filterTable('estado', ReporteSoporte::RECIBIDO)
            ->assertCanSeeTableRecords([$this->sinPlaza, $this->conPedido])
            ->assertCanNotSeeTableRecords([$this->atendido])
            ->filterTable('estado', ReporteSoporte::ATENDIDO)
            ->assertCanSeeTableRecords([$this->atendido])
            ->assertCanNotSeeTableRecords([$this->sinPlaza, $this->conPedido]);
    }

    #[TestDox('administracion-E41: la ficha trae lo que escribió completo, escapado, y a quién buscar; "Marcar como atendido" guarda la hora y ya no se ofrece')]
    public function test_administracion_e41_la_ficha_y_marcar_como_atendido(): void
    {
        $this->comoAdministracion();
        $this->travelTo(CarbonImmutable::parse('2026-12-04 16:45:00', self::ZONA));

        Livewire::test(ViewReporteSoporte::class, ['record' => $this->conPedido->id_publico])
            ->assertSee('La camisa azul llegó con una mancha.')
            ->assertSeeHtml('La camisa azul llegó con una mancha.<br>')
            ->assertSee('ana@ejemplo.com')
            ->assertSee('6181234567')
            ->assertSee('Sin atender')
            ->assertActionVisible('atender')
            ->callAction('atender')
            ->assertHasNoActionErrors()
            ->assertActionHidden('atender');

        $reporte = $this->conPedido->fresh();
        $this->assertSame(ReporteSoporte::ATENDIDO, $reporte->estado);
        $this->assertSame('2026-12-04 22:45:00', $reporte->atendido_en->utc()->toDateTimeString());
        // Lo que escribió la persona no cambia.
        $this->assertSame("La camisa azul llegó con una mancha.\nY sin un botón.", $reporte->mensaje);
    }

    #[TestDox('administracion-E41: en la lista, "Marcar como atendido" solo aparece en los que no están atendidos')]
    public function test_administracion_e41_la_lista_solo_ofrece_atender_los_sin_atender(): void
    {
        $this->comoAdministracion();

        Livewire::test(ListReportesSoporte::class)
            ->assertTableActionVisible('atender', $this->sinPlaza)
            ->assertTableActionHidden('atender', $this->atendido)
            ->callTableAction('atender', $this->sinPlaza);

        $this->assertSame(ReporteSoporte::ATENDIDO, $this->sinPlaza->fresh()->estado);
    }

    #[TestDox('administracion-E40: el panel no da de alta, no edita ni borra reportes, y ninguna otra cuenta los ve')]
    public function test_administracion_e40_solo_consulta_y_solo_la_administracion(): void
    {
        $this->comoAdministracion();
        $this->assertTrue(ReporteSoporteResource::canAccess());
        $this->assertFalse(ReporteSoporteResource::canCreate());
        $this->assertFalse(ReporteSoporteResource::canEdit($this->conPedido));
        $this->assertFalse(ReporteSoporteResource::canDelete($this->conPedido));
        $this->assertSame(['index', 'view'], array_keys(ReporteSoporteResource::getPages()));

        foreach ([Rol::USUARIO, Rol::LAVANDERIA, Rol::REPARTIDOR] as $rol) {
            $this->actingAs(Usuario::factory()->conRol($rol)->create(), 'web');

            $this->assertFalse(ReporteSoporteResource::canAccess(), $rol);
            $this->assertSame(0, ReporteSoporteResource::getEloquentQuery()->count(), $rol);
        }
    }

    /**
     * Un reporte que la cuenta manda desde la app a esa hora de la zona de referencia, como lo hace su formulario.
     */
    private function reportar(string $fechaYHora, Usuario $cuenta, string $descripcion, ?string $pedido = null): ReporteSoporte
    {
        $this->travelTo(CarbonImmutable::parse($fechaYHora, self::ZONA));

        $this->comoCuenta($cuenta)
            ->postJson('/api/soporte/reportes', ['descripcion' => $descripcion, 'pedido' => $pedido])
            ->assertCreated();

        return ReporteSoporte::query()->latest('id_reportes_soporte')->firstOrFail();
    }
}
