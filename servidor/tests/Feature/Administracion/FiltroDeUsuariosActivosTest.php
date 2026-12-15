<?php

namespace Tests\Feature\Administracion;

use App\Filament\Resources\Usuarios\Pages\ListUsuarios;
use App\Models\Rol;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\AdministracionEnLaApp\Soporte\ContratosDeLaApp;
use Tests\Feature\AdministracionEnLaApp\Soporte\SesionesDeLaApp;
use Tests\Feature\AltaLavanderias\Soporte\PanelDePrueba;
use Tests\TestCase;

/**
 * El filtro de usuarios activos de un periodo, en la gestión de usuarios del panel y de la app
 * (NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3, Módulo D #3, "Consulta de usuarios activos"; NSV-2026-001-v8.pdf:46:
 * ANEXO D, Sección D.5).
 *
 * Usa la regla del indicador de usuarios activos (App\Indicadores\UsuariosActivos): una cuenta usó la aplicación en el
 * periodo si tiene un día de actividad con el papel de usuario entre los dos días. Qué cuenta como usar la aplicación es
 * la lectura provisional de DD-111 (indicadores-E07, tests/Feature/Indicadores/RegistroDeActividadTest.php): aquí los
 * días de actividad se siembran en la base, con el reloj fijo, para no depender de la hora a la que corre la prueba.
 *
 * Escenarios: administracion-E02 y administracion-app-E26 · Specs: openspec/changes/administracion/specs/administracion/
 * spec.md y openspec/changes/administracion-en-la-app/specs/administracion-en-la-app/spec.md · Tareas 1.2 de
 * administracion y 7.4 de administracion-en-la-app
 */
class FiltroDeUsuariosActivosTest extends TestCase
{
    use ContratosDeLaApp;
    use PanelDePrueba;
    use RefreshDatabase;
    use SesionesDeLaApp;

    private const ZONA = 'America/Mexico_City';

    private const USUARIOS = '/api/administracion/usuarios';

    /** Usó la aplicación ayer. */
    private Usuario $ana;

    /** No la usa desde hace dos meses. */
    private Usuario $beto;

    /** Nunca la usó. */
    private Usuario $carla;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.zona_horaria_sin_plaza' => self::ZONA]);
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', self::ZONA));

        $this->ana = Usuario::factory()->conRol(Rol::USUARIO)->create(['correo' => 'ana@ejemplo.com']);
        $this->beto = Usuario::factory()->conRol(Rol::USUARIO)->create(['correo' => 'beto@ejemplo.com']);
        $this->carla = Usuario::factory()->conRol(Rol::USUARIO)->create(['correo' => 'carla@ejemplo.com']);

        $this->actividad($this->ana, '2026-12-14');
        $this->actividad($this->beto, '2026-10-10');
    }

    #[TestDox('administracion-E02: en el panel, el filtro de los activos del último mes trae a quien usó la aplicación ayer y no a quien no la usa desde hace dos meses')]
    public function test_administracion_e02_el_filtro_del_panel_trae_solo_a_los_activos_del_periodo(): void
    {
        $this->comoAdministracion();

        Livewire::test(ListUsuarios::class)
            ->assertCanSeeTableRecords([$this->ana, $this->beto, $this->carla])
            ->filterTable('activos', ['desde' => '2026-11-15', 'hasta' => '2026-12-15'])
            ->assertCanSeeTableRecords([$this->ana])
            ->assertCanNotSeeTableRecords([$this->beto, $this->carla])
            ->assertSee('Activos del 15/11/2026 al 15/12/2026')
            ->filterTable('activos', ['desde' => '2026-10-01', 'hasta' => '2026-10-31'])
            ->assertCanSeeTableRecords([$this->beto])
            ->assertCanNotSeeTableRecords([$this->ana, $this->carla]);
    }

    #[TestDox('administracion-E02: la actividad de otro papel no hace activa a una cuenta de usuario')]
    public function test_administracion_e02_la_actividad_de_otro_papel_no_cuenta(): void
    {
        // En la v1 una cuenta tiene un solo papel (DD-053); la tabla admite más, y el filtro cuenta solo el de usuario.
        $this->actividad($this->carla, '2026-12-14', Rol::REPARTIDOR);
        $this->comoAdministracion();

        Livewire::test(ListUsuarios::class)
            ->filterTable('activos', ['desde' => '2026-11-15', 'hasta' => '2026-12-15'])
            ->assertCanSeeTableRecords([$this->ana])
            ->assertCanNotSeeTableRecords([$this->beto, $this->carla]);
    }

    #[TestDox('administracion-app-E26: en la app, la lista con el periodo trae solo a los activos y dice el periodo que aplicó')]
    public function test_administracion_app_e26_la_api_filtra_los_activos_del_periodo(): void
    {
        $token = $this->tokenDeLaApp($this->cuentaDeAdministracion());

        $respuesta = $this->llamarConToken($token, 'GET', self::USUARIOS, [
            'activos_desde' => '2026-11-15',
            'activos_hasta' => '2026-12-15',
        ])->assertOk();

        $this->assertSame([$this->ana->id_publico], array_column($respuesta->json('usuarios'), 'id_publico'));
        $this->assertSame(['desde' => '2026-11-15', 'hasta' => '2026-12-15'], $respuesta->json('activos'));
        $this->assertSame(1, $respuesta->json('pagina.total'));
        $this->assertCumpleSuContrato('usuarios.lista-activos', 'GET /api/administracion/usuarios', $respuesta);

        $sinFiltro = $this->llamarConToken($token, 'GET', self::USUARIOS)->assertOk();
        $this->assertCount(3, $sinFiltro->json('usuarios'));
        $this->assertNull($sinFiltro->json('activos'));
    }

    #[TestDox('administracion-app-E26: con un solo día, el otro es el de omisión; un día que no se entiende no cuenta y un periodo al revés se voltea')]
    public function test_administracion_app_e26_los_dias_del_periodo_con_la_regla_del_rango(): void
    {
        $token = $this->tokenDeLaApp($this->cuentaDeAdministracion());
        $periodo = fn (array $consulta): ?array => $this->llamarConToken($token, 'GET', self::USUARIOS, $consulta)
            ->assertOk()
            ->json('activos');

        $this->assertSame(['desde' => '2026-10-01', 'hasta' => '2026-12-15'], $periodo(['activos_desde' => '2026-10-01']));
        $this->assertSame(['desde' => '2026-12-01', 'hasta' => '2026-12-14'], $periodo(['activos_hasta' => '2026-12-14']));
        $this->assertSame(['desde' => '2026-12-01', 'hasta' => '2026-12-15'], $periodo(['activos_desde' => 'mañana']));
        $this->assertSame(['desde' => '2026-10-01', 'hasta' => '2026-10-31'], $periodo([
            'activos_desde' => '2026-10-31',
            'activos_hasta' => '2026-10-01',
        ]));
        $this->assertNull($periodo(['activos_desde' => '', 'activos_hasta' => ' ']));
    }

    #[TestDox('administracion-app-E26: el filtro se combina con la búsqueda')]
    public function test_administracion_app_e26_se_combina_con_la_busqueda(): void
    {
        $token = $this->tokenDeLaApp($this->cuentaDeAdministracion());

        $conAna = $this->llamarConToken($token, 'GET', self::USUARIOS, ['buscar' => 'ana', 'activos_desde' => '2026-12-01']);
        $conBeto = $this->llamarConToken($token, 'GET', self::USUARIOS, ['buscar' => 'beto', 'activos_desde' => '2026-12-01']);

        $this->assertSame([$this->ana->id_publico], array_column($conAna->json('usuarios'), 'id_publico'));
        $this->assertSame([], $conBeto->json('usuarios'));
    }

    private function actividad(Usuario $cuenta, string $dia, string $papel = Rol::USUARIO): void
    {
        DB::table('actividad_usuarios')->insert([
            'id_usuarios' => $cuenta->getKey(),
            'id_roles' => Rol::query()->where('codigo', $papel)->sole()->getKey(),
            'fecha' => $dia,
        ]);
    }
}
