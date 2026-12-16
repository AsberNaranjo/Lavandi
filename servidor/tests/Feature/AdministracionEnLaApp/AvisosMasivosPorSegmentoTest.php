<?php

namespace Tests\Feature\AdministracionEnLaApp;

use App\Avisos\MandarAvisoMasivo;
use App\Models\AvisoMasivo;
use App\Models\Dispositivo;
use App\Models\Lavanderia;
use App\Models\Plaza;
use App\Models\Repartidor;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\AdministracionEnLaApp\Soporte\ContratosDeLaApp;
use Tests\Feature\AdministracionEnLaApp\Soporte\SesionesDeLaApp;
use Tests\Feature\Avisos\Soporte\FcmSimulado;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * El aviso masivo a un segmento desde la app de la administración, con la regla del panel (NSV-2026-001-v8.pdf:19:
 * ANEXO A, Sección A.3, Módulo D #7; administracion-E24, E50 y E51; ADR-0022, decisión 9).
 *
 * - POST /api/administracion/avisos-masivos acepta "papel" y "plaza" (por su nombre), y "clave_de_envio": con la misma
 *   clave, el segundo envío responde 200 con el aviso que ya salió y no lo manda otra vez.
 * - GET /api/administracion/avisos-masivos/alcance dice a cuántas cuentas y teléfonos le llegaría.
 *
 * Lectura provisional de DD-113, recomendación de Claude; la DD sigue abierta: el segmento es papel × plaza. FCM está
 * simulado; las sesiones son reales (Soporte\SesionesDeLaApp).
 *
 * Escenarios: administracion-app-E44, administracion-app-E95 y administracion-app-E96 · Spec:
 * openspec/changes/administracion-en-la-app/specs/administracion-en-la-app/spec.md
 */
class AvisosMasivosPorSegmentoTest extends TestCase
{
    use ContratosDeLaApp;
    use FcmSimulado;
    use PlazasDePrueba;
    use RefreshDatabase;
    use SesionesDeLaApp;

    private const RUTA = '/api/administracion/avisos-masivos';

    private const ALCANCE = '/api/administracion/avisos-masivos/alcance';

    private const AVISO = ['titulo' => 'Promoción de prueba', 'mensaje' => 'Texto de prueba del aviso a un grupo.'];

    private Plaza $durango;

    private Plaza $laguna;

    protected function setUp(): void
    {
        parent::setUp();

        $this->durango = $this->plazaDePrueba('Durango de prueba');
        $this->laguna = $this->plazaDePrueba('La Laguna de prueba');
    }

    #[TestDox('administracion-app-E44: el aviso a los socios lavandería de una plaza sale solo a ellos, se guarda con su segmento y la respuesta dice a quién iba')]
    public function test_administracion_app_e44_el_aviso_a_un_segmento_sale_solo_a_ese_segmento(): void
    {
        $this->simularFcm();
        $deDurango = $this->telefonoDe(Lavanderia::factory()->en($this->durango)->create()->administrador);
        $this->telefonoDe(Lavanderia::factory()->en($this->laguna)->create()->administrador);
        $this->telefonoDe(Repartidor::factory()->en($this->durango)->create()->cuenta);
        $this->telefonoDe(Usuario::factory()->conRol(Rol::USUARIO)->create());
        $administracion = $this->cuentaDeAdministracion();

        $this->mandar($administracion, [...self::AVISO, 'papel' => Rol::LAVANDERIA, 'plaza' => $this->durango->nombre])
            ->assertCreated()
            ->assertJsonPath('aviso.segmento', ['papel' => Rol::LAVANDERIA, 'plaza' => $this->durango->nombre])
            ->assertJsonPath('aviso.cuentas', null)
            ->assertJsonPath('aviso.destinatarios', null);

        $this->assertSame([$deDurango->token_fcm], array_column($this->mensajesAFcm(), 'token'));
        $aviso = AvisoMasivo::sole();
        $this->assertSame([['papel' => Rol::LAVANDERIA], $this->durango->getKey(), 1, 1], [$aviso->segmento, $aviso->id_plazas, $aviso->cuentas, $aviso->destinatarios]);

        $this->llamarConToken($this->tokenDeLaApp($administracion), 'GET', self::RUTA)
            ->assertOk()
            ->assertJsonPath('avisos.0.segmento', ['papel' => Rol::LAVANDERIA, 'plaza' => $this->durango->nombre])
            ->assertJsonPath('avisos.0.cuentas', 1)
            ->assertJsonPath('avisos.0.destinatarios', 1);
    }

    #[TestDox('administracion-app-E44: un papel que no es de los tres o una plaza que no está activa responden 422 en su campo y no sale nada; vacíos son "todos"')]
    public function test_administracion_app_e44_un_papel_o_una_plaza_invalidos_responden_422(): void
    {
        Queue::fake();
        $administracion = $this->cuentaDeAdministracion();
        $inactiva = $this->plazaDePrueba('Plaza inactiva de prueba', activa: false);

        $this->mandar($administracion, [...self::AVISO, 'papel' => 'administracion'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['papel']);
        $this->mandar($administracion, [...self::AVISO, 'plaza' => $inactiva->nombre])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['plaza' => 'Esa plaza no está entre las activas.']);
        $this->mandar($administracion, [...self::AVISO, 'plaza' => ['Durango']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['plaza']);
        $this->assertSame(0, AvisoMasivo::count());
        Queue::assertNothingPushed();

        $this->mandar($administracion, [...self::AVISO, 'papel' => '', 'plaza' => ''])
            ->assertCreated()
            ->assertJsonPath('aviso.segmento', ['papel' => null, 'plaza' => null]);
    }

    #[TestDox('administracion-app-E95: el alcance dice a cuántas cuentas y teléfonos le llegaría el aviso a cada segmento, con la regla del envío')]
    public function test_administracion_app_e45_el_alcance_cuenta_cuentas_y_telefonos(): void
    {
        $repartidor = Repartidor::factory()->en($this->laguna)->create()->cuenta;
        $this->telefonoDe($repartidor);
        $this->telefonoDe($repartidor, Dispositivo::IOS);
        $this->telefonoDe(Repartidor::factory()->en($this->durango)->create()->cuenta);
        $this->telefonoDe(Usuario::factory()->conRol(Rol::USUARIO)->create());
        $this->telefonoDe(Usuario::factory()->conRol(Rol::USUARIO)->create(['estado' => Usuario::BLOQUEADO]));
        $token = $this->tokenDeLaApp($this->cuentaDeAdministracion());

        $alcance = fn (array $filtros): TestResponse => $this->llamarConToken($token, 'GET', self::ALCANCE.'?'.http_build_query($filtros));

        $alcance([])->assertOk()->assertExactJson(['cuentas' => 3, 'telefonos' => 4]);
        $alcance(['papel' => Rol::REPARTIDOR])->assertOk()->assertExactJson(['cuentas' => 2, 'telefonos' => 3]);
        $alcance(['papel' => Rol::REPARTIDOR, 'plaza' => $this->laguna->nombre])->assertOk()->assertExactJson(['cuentas' => 1, 'telefonos' => 2]);
        $alcance(['papel' => Rol::LAVANDERIA])->assertOk()->assertExactJson(['cuentas' => 0, 'telefonos' => 0]);
        $alcance(['plaza' => 'Plaza que no existe'])->assertUnprocessable()->assertJsonValidationErrors(['plaza']);
        $alcance(['papel' => 'todos'])->assertUnprocessable()->assertJsonValidationErrors(['papel']);
    }

    #[TestDox('administracion-app-E06 y administracion-app-E07: el alcance solo lo ve la administración con su token')]
    public function test_administracion_app_e06_y_e07_el_alcance_solo_lo_ve_la_administracion(): void
    {
        $this->assertSoloEntraLaAdministracion('GET', self::ALCANCE);
    }

    #[TestDox('administracion-app-E96: mandar el mismo aviso otra vez con la misma clave de envío responde 200 con el aviso que ya salió y no lo manda otra vez; con otro aviso, 422')]
    public function test_administracion_app_e46_la_misma_clave_de_envio_no_manda_dos_veces(): void
    {
        Queue::fake();
        $administracion = $this->cuentaDeAdministracion();
        $cuerpo = [...self::AVISO, 'papel' => Rol::USUARIO, 'clave_de_envio' => 'k3j9-prueba'];

        $this->mandar($administracion, $cuerpo)->assertCreated();
        $this->mandar($administracion, $cuerpo)
            ->assertOk()
            ->assertJsonPath('aviso.titulo', self::AVISO['titulo'])
            ->assertJsonPath('aviso.segmento.papel', Rol::USUARIO);

        $this->assertSame(1, AvisoMasivo::count());
        Queue::assertPushed(MandarAvisoMasivo::class, 1);

        $this->mandar($administracion, [...$cuerpo, 'mensaje' => 'Otro texto.'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['clave_de_envio' => 'Esta clave de envío ya se usó con otro aviso.']);
        $this->mandar($administracion, [...$cuerpo, 'clave_de_envio' => str_repeat('k', 101)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['clave_de_envio']);
        $this->assertSame(1, AvisoMasivo::count());
    }

    #[TestDox('administracion-app-E44, E95 y E96: los contratos con la app: el alcance, su 422, el aviso a un segmento y el que se repite con la misma clave')]
    public function test_administracion_app_e44_a_e46_los_contratos_con_la_app(): void
    {
        Queue::fake();
        $this->telefonoDe(Repartidor::factory()->en($this->durango)->create()->cuenta);
        $administracion = $this->cuentaDeAdministracion();
        $token = $this->tokenDeLaApp($administracion);
        $cuerpo = [...self::AVISO, 'papel' => Rol::REPARTIDOR, 'plaza' => $this->durango->nombre, 'clave_de_envio' => 'clave-del-contrato'];

        $this->assertCumpleSuContrato(
            'avisos-masivos.alcance',
            'GET /api/administracion/avisos-masivos/alcance',
            $this->llamarConToken($token, 'GET', self::ALCANCE.'?papel=repartidor&plaza='.rawurlencode($this->durango->nombre)),
        );
        $this->assertCumpleSuContrato(
            'avisos-masivos.alcance-invalido',
            'GET /api/administracion/avisos-masivos/alcance',
            $this->llamarConToken($token, 'GET', self::ALCANCE.'?plaza=Plaza+que+no+existe'),
            422,
        );
        $this->assertCumpleSuContrato('avisos-masivos.nuevo-a-un-grupo', 'POST /api/administracion/avisos-masivos', $this->mandar($administracion, $cuerpo), 201);
        $this->assertCumpleSuContrato('avisos-masivos.nuevo-repetido', 'POST /api/administracion/avisos-masivos', $this->mandar($administracion, $cuerpo), 200);
    }

    /**
     * La administración manda el aviso desde la app, con su token.
     *
     * @param  array<string, mixed>  $cuerpo
     */
    private function mandar(Usuario $administracion, array $cuerpo): TestResponse
    {
        return $this->llamarConToken($this->tokenDeLaApp($administracion), 'POST', self::RUTA, $cuerpo);
    }
}
