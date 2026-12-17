<?php

namespace Tests\Feature\Administracion;

use App\Avisos\CreacionDeAvisoMasivo;
use App\Avisos\MandarAvisoMasivo;
use App\Avisos\MandarAvisoMasivoAlTelefono;
use App\Avisos\SegmentoDelAviso;
use App\Filament\Resources\AvisosMasivos\Pages\CreateAvisoMasivo;
use App\Filament\Resources\AvisosMasivos\Pages\ListAvisosMasivos;
use App\Models\AvisoMasivo;
use App\Models\Direccion;
use App\Models\Dispositivo;
use App\Models\Lavanderia;
use App\Models\Plaza;
use App\Models\Repartidor;
use App\Models\Rol;
use App\Models\Usuario;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\AltaLavanderias\Soporte\PanelDePrueba;
use Tests\Feature\Avisos\Soporte\FcmSimulado;
use Tests\Feature\Direcciones\Soporte\CatalogoDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * El aviso masivo a un segmento, en el panel (NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3, Módulo D #7, "Envío
 * segmentado o global"; administracion-E24, E50 y E51).
 *
 * Lectura provisional de DD-113, recomendación de Claude; la DD sigue abierta: el segmento es papel × plaza
 * (App\Avisos\SegmentoDelAviso). La plaza del usuario es la de alguna de sus direcciones guardadas; la del socio
 * lavandería, la de su lavandería; la del repartidor, la de su alta.
 *
 * - Antes de mandarlo, el panel dice a cuántas cuentas y teléfonos le llega (E50).
 * - El mismo aviso no sale dos veces: ni por dos envíos con la misma clave, ni porque el trabajo de la cola corra dos
 *   veces (E51). Los envíos salen en tandas por minuto (avisos.masivo_por_minuto).
 *
 * FCM está simulado (FcmSimulado): ninguna prueba sale a la red.
 *
 * Escenarios: administracion-E24, administracion-E50 y administracion-E51 · Spec:
 * openspec/changes/administracion/specs/administracion/spec.md
 */
class AvisosMasivosPorSegmentoTest extends TestCase
{
    use FcmSimulado;
    use PanelDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;

    private const TITULO = 'Promoción de prueba';

    private const MENSAJE = 'Texto de prueba del aviso a un grupo.';

    private Plaza $durango;

    private Plaza $laguna;

    /** @var array<string, Dispositivo> Un teléfono por cuenta, por su papel y su plaza. */
    private array $telefonos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->durango = $this->plazaDePrueba('Durango de prueba');
        $this->laguna = $this->plazaDePrueba('La Laguna de prueba');
        $this->telefonos = [
            'usuario-durango' => $this->telefonoDe($this->usuarioCon($this->durango)),
            'usuario-laguna' => $this->telefonoDe($this->usuarioCon($this->laguna)),
            'usuario-sin-direccion' => $this->telefonoDe(Usuario::factory()->conRol(Rol::USUARIO)->create()),
            'lavanderia-durango' => $this->telefonoDe(Lavanderia::factory()->en($this->durango)->create()->administrador),
            'lavanderia-laguna' => $this->telefonoDe(Lavanderia::factory()->en($this->laguna)->create()->administrador),
            'repartidor-durango' => $this->telefonoDe(Repartidor::factory()->en($this->durango)->create()->cuenta),
            'repartidor-laguna' => $this->telefonoDe(Repartidor::factory()->en($this->laguna)->create()->cuenta),
        ];
    }

    #[TestDox('administracion-E24: un aviso a los usuarios solo sale a los teléfonos de las cuentas de usuario, de todas las plazas')]
    public function test_administracion_e24_un_aviso_a_los_usuarios_solo_sale_a_los_usuarios(): void
    {
        $this->simularFcm();
        $this->comoAdministracion();

        $this->mandarDesdeElPanel(papel: Rol::USUARIO);

        $this->assertLlegoA(['usuario-durango', 'usuario-laguna', 'usuario-sin-direccion']);
        $aviso = AvisoMasivo::sole();
        $this->assertSame([['papel' => Rol::USUARIO], null, 3, 3], [$aviso->segmento, $aviso->id_plazas, $aviso->cuentas, $aviso->destinatarios]);
    }

    #[TestDox('administracion-E24: un aviso a una plaza sale a los usuarios con una dirección en ella, a sus lavanderías y a sus repartidores, y no a la administración')]
    public function test_administracion_e24_un_aviso_a_una_plaza_sale_a_los_tres_papeles_de_esa_plaza(): void
    {
        $this->simularFcm();
        $administracion = $this->comoAdministracion();
        $this->telefonoDe($administracion);

        $this->mandarDesdeElPanel(plaza: $this->durango->nombre);

        $this->assertLlegoA(['usuario-durango', 'lavanderia-durango', 'repartidor-durango']);
        $aviso = AvisoMasivo::sole();
        $this->assertSame([null, $this->durango->getKey()], [$aviso->segmento, $aviso->id_plazas]);
    }

    #[TestDox('administracion-E24: un aviso a un papel en una plaza sale solo a esas cuentas')]
    public function test_administracion_e24_un_aviso_a_un_papel_en_una_plaza(): void
    {
        $this->simularFcm();
        $this->comoAdministracion();

        $this->mandarDesdeElPanel(papel: Rol::REPARTIDOR, plaza: $this->laguna->nombre);

        $this->assertLlegoA(['repartidor-laguna']);
    }

    #[TestDox('administracion-E24: la dirección borrada de un usuario ya no lo pone en esa plaza, y la cuenta bloqueada no recibe el aviso aunque sea del segmento')]
    public function test_administracion_e24_la_direccion_borrada_y_la_cuenta_bloqueada_no_cuentan(): void
    {
        $this->simularFcm();
        $this->comoAdministracion();
        Direccion::query()->where('id_usuarios', $this->telefonos['usuario-durango']->id_usuarios)->delete();
        $this->telefonos['repartidor-durango']->usuario->forceFill(['estado' => Usuario::BLOQUEADO])->save();

        $this->mandarDesdeElPanel(plaza: $this->durango->nombre);

        $this->assertLlegoA(['lavanderia-durango']);
    }

    #[TestDox('administracion-E24: sin papel ni plaza, el aviso sigue siendo global: sale a todas las cuentas con teléfono')]
    public function test_administracion_e24_sin_papel_ni_plaza_el_aviso_es_global(): void
    {
        $this->simularFcm();
        $this->comoAdministracion();

        $this->mandarDesdeElPanel();

        $this->assertLlegoA(array_keys($this->telefonos));
        $this->assertSame([null, null], [AvisoMasivo::sole()->segmento, AvisoMasivo::sole()->id_plazas]);
    }

    #[TestDox('administracion-E24: una plaza que no está activa o un papel que no es de los tres no se aceptan: el error va bajo su campo y no sale nada')]
    public function test_administracion_e24_una_plaza_inactiva_o_un_papel_desconocido_se_rechazan(): void
    {
        Queue::fake();
        $administracion = $this->comoAdministracion();
        $inactiva = $this->plazaDePrueba('Plaza inactiva de prueba', activa: false);

        Livewire::test(CreateAvisoMasivo::class)
            ->fillForm(['titulo' => self::TITULO, 'mensaje' => self::MENSAJE, 'plaza' => $inactiva->nombre])
            ->call('create')
            ->assertHasFormErrors(['plaza']);

        $creacion = app(CreacionDeAvisoMasivo::class);

        try {
            $creacion->crear($administracion, self::TITULO, self::MENSAJE, 'administracion');
            $this->fail('Un papel que no es de los tres se rechaza.');
        } catch (ValidationException $rechazo) {
            $this->assertArrayHasKey('papel', $rechazo->errors());
        }

        $this->assertSame(0, AvisoMasivo::count());
        Queue::assertNothingPushed();
    }

    #[TestDox('administracion-E50: "A quién le llega" y la confirmación dicen a cuántas cuentas y teléfonos sale con el papel y la plaza elegidos; una cuenta con dos teléfonos cuenta una vez')]
    public function test_administracion_e26_la_vista_previa_cuenta_cuentas_y_telefonos_del_segmento(): void
    {
        Queue::fake();
        $this->telefonoDe($this->telefonos['usuario-durango']->usuario, Dispositivo::IOS);
        $this->comoAdministracion();

        $pagina = Livewire::test(CreateAvisoMasivo::class)
            ->fillForm(['titulo' => self::TITULO, 'mensaje' => self::MENSAJE, 'papel' => Rol::USUARIO, 'plaza' => $this->durango->nombre])
            ->assertSee('Le llega a 1 cuenta. Sale a 2 teléfonos registrados.');

        $pagina->fillForm(['papel' => null])
            ->assertSee('Le llega a 3 cuentas. Sale a 4 teléfonos registrados.');

        $pagina->mountAction(self::mandar())
            ->assertMountedActionModalSee('Le llega a 3 cuentas. Sale a 4 teléfonos registrados.');

        $this->assertSame(
            ['cuentas' => 7, 'telefonos' => 8],
            app(CreacionDeAvisoMasivo::class)->alcance(new SegmentoDelAviso),
        );
    }

    #[TestDox('administracion-E24: la lista de avisos dice a quién iba cada uno y a cuántas cuentas salió')]
    public function test_administracion_e24_la_lista_dice_a_quien_iba_cada_aviso(): void
    {
        $this->simularFcm();
        $this->comoAdministracion();

        $this->mandarDesdeElPanel(papel: Rol::LAVANDERIA, plaza: $this->laguna->nombre);
        $aviso = AvisoMasivo::sole();

        Livewire::test(ListAvisosMasivos::class)
            ->assertTableColumnStateSet('para', 'Socios lavandería · La Laguna de prueba', $aviso)
            ->assertTableColumnStateSet('cuentas', 1, $aviso)
            ->assertTableColumnStateSet('destinatarios', 1, $aviso);
    }

    #[TestDox('administracion-E51: mandar el mismo aviso dos veces con la misma clave guarda uno solo y lo pone en cola una vez; con otro aviso, la clave se rechaza')]
    public function test_administracion_e27_la_misma_clave_no_manda_el_aviso_dos_veces(): void
    {
        Queue::fake();
        $administracion = $this->comoAdministracion();
        $creacion = app(CreacionDeAvisoMasivo::class);

        $primero = $creacion->crear($administracion, self::TITULO, self::MENSAJE, Rol::USUARIO, $this->durango->nombre, 'clave-de-prueba');
        $segundo = $creacion->crear($administracion, self::TITULO, self::MENSAJE, Rol::USUARIO, $this->durango->nombre, 'clave-de-prueba');

        $this->assertTrue($primero->wasRecentlyCreated);
        $this->assertFalse($segundo->wasRecentlyCreated);
        $this->assertTrue($segundo->is($primero));
        $this->assertSame(1, AvisoMasivo::count());
        Queue::assertPushed(MandarAvisoMasivo::class, 1);

        try {
            $creacion->crear($administracion, 'Otro título', self::MENSAJE, Rol::USUARIO, $this->durango->nombre, 'clave-de-prueba');
            $this->fail('La misma clave con otro aviso se rechaza.');
        } catch (ValidationException $rechazo) {
            $this->assertSame(['clave_de_envio' => ['Esta clave de envío ya se usó con otro aviso.']], $rechazo->errors());
        }

        // La clave es de cada cuenta: otra cuenta de administración puede usar la misma.
        $creacion->crear($this->cuentaDeAdministracionNueva(), self::TITULO, self::MENSAJE, null, null, 'clave-de-prueba');
        $this->assertSame(2, AvisoMasivo::count());
    }

    #[TestDox('administracion-E51: el panel manda su clave de envío: confirmar "Mandar" dos veces en la misma página guarda un solo aviso')]
    public function test_administracion_e27_el_panel_no_manda_dos_veces_el_mismo_aviso(): void
    {
        Queue::fake();
        $this->comoAdministracion();

        $pagina = Livewire::test(CreateAvisoMasivo::class)
            ->fillForm(['titulo' => self::TITULO, 'mensaje' => self::MENSAJE]);
        $clave = $pagina->get('claveDeEnvio');
        $pagina->call('create')->assertHasNoFormErrors();

        $pagina->set('claveDeEnvio', $clave)
            ->fillForm(['titulo' => self::TITULO, 'mensaje' => self::MENSAJE])
            ->call('create');

        $this->assertNotSame('', $clave);
        $this->assertSame(1, AvisoMasivo::count());
        $this->assertSame($clave, AvisoMasivo::sole()->clave_de_envio);
        Queue::assertPushed(MandarAvisoMasivo::class, 1);
    }

    #[TestDox('administracion-E51: si el trabajo de la cola corre dos veces, los envíos se ponen en cola una sola vez')]
    public function test_administracion_e27_el_trabajo_repetido_no_vuelve_a_mandar(): void
    {
        Queue::fake();
        $administracion = $this->comoAdministracion();
        $aviso = app(CreacionDeAvisoMasivo::class)->crear($administracion, self::TITULO, self::MENSAJE, Rol::REPARTIDOR);

        app()->call([new MandarAvisoMasivo($aviso), 'handle']);
        app()->call([new MandarAvisoMasivo(AvisoMasivo::find($aviso->getKey())), 'handle']);

        Queue::assertPushed(MandarAvisoMasivoAlTelefono::class, 2);
        $this->assertSame([2, 2], [$aviso->refresh()->destinatarios, $aviso->cuentas]);
    }

    #[TestDox('administracion-E51: los envíos salen en tandas de avisos.masivo_por_minuto, cada tanda un minuto después de la anterior')]
    public function test_administracion_e27_los_envios_salen_en_tandas_por_minuto(): void
    {
        Queue::fake();
        config(['avisos.masivo_por_minuto' => 3]);
        $administracion = $this->comoAdministracion();
        $aviso = app(CreacionDeAvisoMasivo::class)->crear($administracion, self::TITULO, self::MENSAJE);

        app()->call([new MandarAvisoMasivo($aviso), 'handle']);

        $esperas = Queue::pushed(MandarAvisoMasivoAlTelefono::class)
            ->map(fn (MandarAvisoMasivoAlTelefono $envio): int => (int) ($envio->delay ?? 0))
            ->values()
            ->all();
        $this->assertSame([0, 0, 0, 60, 60, 60, 120], $esperas);
    }

    /**
     * Una cuenta de usuario con una dirección guardada en la plaza.
     */
    private function usuarioCon(Plaza $plaza): Usuario
    {
        $cuenta = Usuario::factory()->conRol(Rol::USUARIO)->create();

        Direccion::create([
            'id_usuarios' => $cuenta->getKey(),
            'id_plazas' => $plaza->getKey(),
            'calle' => 'Calle de prueba',
            'numero_exterior' => '1',
            'colonia' => 'Colonia de prueba',
            'codigo_postal' => '27000',
            'id_municipios' => CatalogoDePrueba::municipio(CatalogoDePrueba::TORREON, 'Torreón', 'Coahuila de Zaragoza')->getKey(),
            'ubicacion' => ['latitud' => 25.5440, 'longitud' => -103.4300],
        ]);

        return $cuenta;
    }

    private function cuentaDeAdministracionNueva(): Usuario
    {
        return Usuario::factory()->conRol(Rol::ADMINISTRACION)->create();
    }

    /**
     * La administración escribe el aviso en el panel, elige a quién le llega y lo manda, con su confirmación.
     */
    private function mandarDesdeElPanel(?string $papel = null, ?string $plaza = null): void
    {
        Livewire::test(CreateAvisoMasivo::class)
            ->fillForm(['titulo' => self::TITULO, 'mensaje' => self::MENSAJE, 'papel' => $papel, 'plaza' => $plaza])
            ->callAction(self::mandar())
            ->assertHasNoFormErrors();
    }

    /**
     * Que el aviso llegó a esos teléfonos y a ningún otro.
     *
     * @param  list<string>  $cuales
     */
    private function assertLlegoA(array $cuales): void
    {
        $this->assertEqualsCanonicalizing(
            array_map(fn (string $cual): string => $this->telefonos[$cual]->token_fcm, $cuales),
            array_column($this->mensajesAFcm(), 'token'),
        );
    }

    /** "Mandar aviso", entre las acciones del formulario de la página. */
    private static function mandar(): TestAction
    {
        return TestAction::make('create')->schemaComponent('form-actions', 'content');
    }
}
