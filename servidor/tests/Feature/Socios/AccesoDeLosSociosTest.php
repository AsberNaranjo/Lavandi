<?php

namespace Tests\Feature\Socios;

use App\Autorizacion\Autorizacion;
use App\Filament\Pages\MonitoreoDePedidos;
use App\Filament\Resources\Lavanderias\Pages\ListLavanderias;
use App\Filament\Resources\Repartidores\Pages\ListRepartidores;
use App\Lavanderias\EstadoDeLaLavanderia;
use App\Lavanderias\TransicionNoPermitida;
use App\Models\AvisoMasivo;
use App\Models\Dispositivo;
use App\Models\EstadoPedido;
use App\Models\Lavanderia;
use App\Models\Pedido;
use App\Models\PedidoAsignacion;
use App\Models\Repartidor;
use App\Models\Rol;
use App\Models\Usuario;
use App\Repartidores\EstadoDelRepartidor;
use Database\Factories\RepartidorFactory;
use Database\Factories\UsuarioFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\AdministracionEnLaApp\Soporte\SesionesDeLaApp;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\AltaLavanderias\Soporte\EfectosParaElUsuario;
use Tests\Feature\AltaLavanderias\Soporte\PanelDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\Estados\Soporte\EstadosDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\Feature\Registro\Soporte\ImitaAGoogle;
use Tests\TestCase;

/**
 * La suspensión y la baja de un socio, lavandería o repartidor, le quitan el acceso; al levantar la suspensión lo
 * recupera (NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3, Módulo D #1 y #2, "Alta, baja, suspensión"). Es una sola regla
 * para los dos socios (U1 y D6 de la auditoría del 2026-12-09; M5 de la del 2026-12-07), y es la lectura provisional de
 * DD-104, recomendación de Claude; la DD sigue abierta:
 *
 * - se cierran sus sesiones y no vuelve a entrar mientras siga así, con un mensaje que dice por qué, con su correo y con
 *   Google; al levantar la suspensión vuelve a entrar;
 * - no recibe pedidos nuevos: la lavandería no aparece ni se le puede pedir, y el repartidor no ve ninguno;
 * - sus pedidos en curso no se pierden ni cambian de estado: el monitoreo de la administración, en el panel y en la app,
 *   los marca para reasignar, y dejan de estarlo al levantar la suspensión;
 * - repetir la suspensión no cambia nada: responde 409, como cualquier transición que el estado ya no permite
 *   (administracion-app-E12), y la marca no se duplica.
 *
 * Escenarios: alta-lavanderias-E16, E36 y E37; repartidor-E06 y E44; administracion-E27; administracion-app-E18 · Spec:
 * openspec/changes/alta-de-lavanderias/, repartidor/, administracion/ y administracion-en-la-app/
 */
class AccesoDeLosSociosTest extends TestCase
{
    use AgendaDePrueba;
    use EfectosParaElUsuario;
    use EstadosDePrueba;
    use ImitaAGoogle;
    use LavanderiasDePrueba;
    use PanelDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;
    use SesionesDeLaApp;

    private const LAVANDERIA_SUSPENDIDA = 'Tu lavandería está suspendida. Podrás entrar cuando la administración levante la suspensión.';

    private const LAVANDERIA_DE_BAJA = 'Tu lavandería está dada de baja.';

    private const REPARTIDOR_SUSPENDIDO = 'Tu cuenta de repartidor está suspendida. Podrás entrar cuando la administración levante la suspensión.';

    private const REPARTIDOR_DE_BAJA = 'Tu cuenta de repartidor está dada de baja.';

    private Usuario $administracion;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedido();
        $this->imitarAGoogle();
        $this->administracion = $this->cuentaDeAdministracion();
    }

    #[TestDox('alta-lavanderias-E36 y E16: al suspenderla desde la app de la administración, el socio pierde su sesión y no vuelve a entrar, con el motivo; su pedido en curso se queda en su estado, marcado para reasignar; al levantarla, entra y lo vuelve a ver')]
    public function test_alta_lavanderias_e36_y_e16_la_suspension_quita_el_acceso_y_deja_el_pedido_para_reasignar(): void
    {
        $socio = $this->lavanderia->administrador;
        $pedido = $this->pedidoAceptadoDe($this->cuentaDeUsuario());
        $sesion = $this->entrar($socio)->assertOk()->json('token');
        $this->pedidosDeLaLavanderia($sesion)->assertOk()->assertJsonCount(1, 'pedidos');

        $this->comoLaAdministracionEnLaApp('POST', "/api/administracion/lavanderias/{$this->lavanderia->id_publico}/suspension")->assertOk();

        // Su sesión ya no sirve, en ningún teléfono, y no vuelve a entrar: con su correo ni con Google.
        $this->assertSame(0, $socio->tokens()->count());
        $this->pedidosDeLaLavanderia($sesion)->assertUnauthorized();
        $this->entrar($socio)->assertUnprocessable()->assertJsonPath('errors.correo', [self::LAVANDERIA_SUSPENDIDA])->assertJsonMissingPath('token');
        $this->entrarConGoogle($socio)->assertUnprocessable()->assertJsonPath('errors.id_token', [self::LAVANDERIA_SUSPENDIDA]);
        // No aparece ni recibe pedidos nuevos.
        $usuario = $this->cuentaDeUsuario();
        $this->assertFalse($this->apareceEnLaBusqueda($this->lavanderia, $usuario));
        $this->pedirA($this->lavanderia, $usuario)->assertNotFound();
        // Su pedido en curso no se pierde: sigue aceptado, marcado para reasignar.
        $this->assertSame(EstadoPedido::ACEPTADO, $pedido->fresh()->estado->codigo);
        $this->assertSame([$pedido->id_publico => true], $this->marcasDelMonitoreo());

        $this->comoLaAdministracionEnLaApp('DELETE', "/api/administracion/lavanderias/{$this->lavanderia->id_publico}/suspension")->assertOk();

        $sesion = $this->entrar($socio)->assertOk()->json('token');
        $this->pedidosDeLaLavanderia($sesion)->assertOk()->assertJsonPath('pedidos.0.id_publico', $pedido->id_publico);
        $this->assertSame([$pedido->id_publico => false], $this->marcasDelMonitoreo());
    }

    #[TestDox('alta-lavanderias-E36: al darla de baja en el panel, el socio no vuelve a entrar, con el motivo de la baja, y su pedido en curso queda para reasignar')]
    public function test_alta_lavanderias_e36_la_baja_quita_el_acceso(): void
    {
        $socio = $this->lavanderia->administrador;
        $pedido = $this->pedidoConfirmadoDe($this->cuentaDeUsuario());
        $sesion = $this->entrar($socio)->json('token');
        $this->actingAs($this->administracion, 'web');

        Livewire::test(ListLavanderias::class)->callTableAction('darDeBaja', $this->lavanderia)->assertHasNoTableActionErrors();

        $this->pedidosDeLaLavanderia($sesion)->assertUnauthorized();
        $this->entrar($socio)->assertUnprocessable()->assertJsonPath('errors.correo', [self::LAVANDERIA_DE_BAJA]);
        $this->assertSame(EstadoPedido::CONFIRMADO, $pedido->fresh()->estado->codigo);
        $this->assertSame([$pedido->id_publico], Pedido::query()->paraReasignar()->pluck('id_publico')->all());
    }

    #[TestDox('alta-lavanderias-E37: el socio con otra lavandería activa sigue entrando al suspenderle una; los pedidos de la suspendida ya no le salen, y los de la activa sí')]
    public function test_alta_lavanderias_e37_el_socio_con_otra_lavanderia_activa_sigue_entrando(): void
    {
        $socio = $this->lavanderia->administrador;
        $otra = $this->lavanderiaConHorario($this->plaza, array_map(fn (int $dia): array => [$dia, '09:00', '13:00'], range(1, 7)));
        $otra->update(['id_usuarios' => $socio->getKey()]);
        $this->servicioDePrueba($otra, 'estandar', self::PRECIO_POR_KILO);
        $deLaSuspendida = $this->pedidoConfirmadoDe($this->cuentaDeUsuario());
        $this->lavanderia = $otra;
        $deLaActiva = $this->pedidoConfirmadoDe($this->cuentaDeUsuario());
        $sesion = $this->entrar($socio)->json('token');

        app(EstadoDeLaLavanderia::class)->suspender($deLaSuspendida->lavanderia);

        $this->assertSame(1, $socio->tokens()->count());
        $this->assertTrue(app(Autorizacion::class)->puedeIniciarSesion($socio->fresh()));
        $this->pedidosDeLaLavanderia($sesion)->assertOk()
            ->assertJsonCount(1, 'pedidos')
            ->assertJsonPath('pedidos.0.id_publico', $deLaActiva->id_publico);
        $this->app['auth']->forgetGuards();
        $this->withToken($sesion)->getJson("/api/lavanderia/pedidos/{$deLaSuspendida->id_publico}")->assertNotFound();
        $this->assertSame([$deLaSuspendida->id_publico], Pedido::query()->paraReasignar()->pluck('id_publico')->all());
    }

    #[TestDox('repartidor-E06 y E44: al suspenderlo en el panel, el repartidor pierde su sesión y no vuelve a entrar, con el motivo; el pedido que tenía y el que se le ofreció quedan para reasignar; al quitarle la suspensión vuelve a entrar y ve sus pedidos')]
    public function test_repartidor_e06_y_e44_la_suspension_quita_el_acceso_y_deja_sus_pedidos_para_reasignar(): void
    {
        $cuenta = RepartidorFactory::cuentaDeRepartidor(['correo' => 'repartidor@ejemplo.com']);
        $repartidor = Repartidor::factory()->en($this->plaza)->deLaCuenta($cuenta)->create();
        $suyo = $this->pedidoAceptadoDe($this->cuentaDeUsuario());
        $this->repartidorQueLoAcepta($suyo, $repartidor);
        $ofrecido = $this->pedidoAceptadoDe($this->cuentaDeUsuario());
        PedidoAsignacion::factory()->para($ofrecido, $repartidor)->create();
        $deNadie = $this->pedidoAceptadoDe($this->cuentaDeUsuario());
        $sesion = $this->entrar($cuenta)->assertOk()->json('token');
        $this->pedidosDelRepartidor($sesion)->assertOk()->assertJsonCount(2, 'pedidos');
        $this->actingAs($this->administracion, 'web');

        Livewire::test(ListRepartidores::class)->callTableAction('suspender', $repartidor)->assertHasNoTableActionErrors();

        $this->assertSame(0, $cuenta->tokens()->count());
        $this->pedidosDelRepartidor($sesion)->assertUnauthorized();
        $this->entrar($cuenta)->assertUnprocessable()->assertJsonPath('errors.correo', [self::REPARTIDOR_SUSPENDIDO])->assertJsonMissingPath('token');
        $this->entrarConGoogle($cuenta)->assertUnprocessable()->assertJsonPath('errors.id_token', [self::REPARTIDOR_SUSPENDIDO]);
        // Aunque le quedara un token, ninguna ruta lo deja pasar.
        $this->pedidosDelRepartidor($cuenta->createToken('app')->plainTextToken)->assertForbidden();
        // Sus pedidos no cambian: el suyo sigue siendo suyo y la oferta sigue abierta, los dos para reasignar.
        $this->assertSame($repartidor->getKey(), $suyo->fresh()->id_repartidores);
        $this->assertSame(
            [$suyo->id_publico => true, $ofrecido->id_publico => true, $deNadie->id_publico => false],
            $this->marcasDelMonitoreo(),
        );

        $this->actingAs($this->administracion, 'web');
        Livewire::test(ListRepartidores::class)->callTableAction('levantarSuspension', $repartidor)->assertHasNoTableActionErrors();

        $sesion = $this->entrar($cuenta)->assertOk()->json('token');
        $this->pedidosDelRepartidor($sesion)->assertOk()->assertJsonCount(2, 'pedidos');
        $this->assertSame([], Pedido::query()->paraReasignar()->pluck('id_publico')->all());
    }

    #[TestDox('repartidor-E07 y E44: al darlo de baja desde la app de la administración, no vuelve a entrar, con el motivo de la baja, y el pedido que tenía queda para reasignar')]
    public function test_repartidor_e07_y_e44_la_baja_quita_el_acceso_y_deja_su_pedido_para_reasignar(): void
    {
        $cuenta = RepartidorFactory::cuentaDeRepartidor(['correo' => 'repartidor@ejemplo.com']);
        $repartidor = Repartidor::factory()->en($this->plaza)->deLaCuenta($cuenta)->create();
        $suyo = $this->pedidoAceptadoDe($this->cuentaDeUsuario());
        $this->repartidorQueLoAcepta($suyo, $repartidor);

        $this->comoLaAdministracionEnLaApp('POST', "/api/administracion/repartidores/{$repartidor->id_publico}/baja")->assertOk();

        $this->entrar($cuenta)->assertUnprocessable()->assertJsonPath('errors.correo', [self::REPARTIDOR_DE_BAJA]);
        $this->assertSame([$suyo->id_publico => true], $this->marcasDelMonitoreo());
    }

    #[TestDox('administracion-app-E18 y E12: suspender dos veces no cambia nada: la segunda responde 409, el socio sigue sin entrar y su pedido está una sola vez para reasignar')]
    public function test_administracion_app_e18_suspender_dos_veces_no_cambia_nada(): void
    {
        $socio = $this->lavanderia->administrador;
        $pedido = $this->pedidoConfirmadoDe($this->cuentaDeUsuario());
        $ruta = "/api/administracion/lavanderias/{$this->lavanderia->id_publico}/suspension";

        $this->comoLaAdministracionEnLaApp('POST', $ruta)->assertOk();
        $this->comoLaAdministracionEnLaApp('POST', $ruta)
            ->assertConflict()
            ->assertExactJson(['message' => 'Una lavandería en estado suspendida no se puede suspender.']);

        $this->assertSame(Lavanderia::SUSPENDIDA, $this->lavanderia->fresh()->estado);
        $this->assertFalse(app(Autorizacion::class)->puedeIniciarSesion($socio->fresh()));
        $this->assertSame([$pedido->id_publico => true], $this->marcasDelMonitoreo());
        $this->assertThrows(fn () => app(EstadoDeLaLavanderia::class)->suspender($this->lavanderia), TransicionNoPermitida::class);
    }

    #[TestDox('administracion-E27: el monitoreo del panel marca "Para reasignar" el pedido de una lavandería suspendida, y su filtro deja solo esos')]
    public function test_administracion_e27_el_monitoreo_del_panel_marca_los_pedidos_para_reasignar(): void
    {
        $suspendido = $this->pedidoConfirmadoDe($this->cuentaDeUsuario());
        $otraLavanderia = $this->lavanderiaConHorario($this->plaza, array_map(fn (int $dia): array => [$dia, '09:00', '13:00'], range(1, 7)));
        $this->servicioDePrueba($otraLavanderia, 'estandar', self::PRECIO_POR_KILO);
        $suspendida = $this->lavanderia;
        $this->lavanderia = $otraLavanderia;
        $atendido = $this->pedidoConfirmadoDe($this->cuentaDeUsuario());
        app(EstadoDeLaLavanderia::class)->suspender($suspendida);
        $this->actingAs($this->administracion, 'web');

        Livewire::test(MonitoreoDePedidos::class)
            ->assertCanSeeTableRecords([$suspendido, $atendido])
            ->assertTableColumnStateSet('para_reasignar', MonitoreoDePedidos::PARA_REASIGNAR, $suspendido)
            ->assertTableColumnStateNotSet('para_reasignar', MonitoreoDePedidos::PARA_REASIGNAR, $atendido)
            ->filterTable('paraReasignar')
            ->assertCanSeeTableRecords([$suspendido])
            ->assertCanNotSeeTableRecords([$atendido]);
    }

    #[TestDox('administracion-E23: el aviso masivo no le llega al socio suspendido o de baja, lavandería o repartidor; al levantar la suspensión, sí')]
    public function test_administracion_e23_el_aviso_masivo_no_le_llega_al_socio_suspendido(): void
    {
        $socio = $this->lavanderia->administrador;
        $repartidor = Repartidor::factory()->en($this->plaza)->create();
        $deBaja = Repartidor::factory()->en($this->plaza)->create();
        $usuario = $this->cuentaDeUsuario();
        foreach ([$socio, $repartidor->cuenta, $deBaja->cuenta, $usuario] as $cuenta) {
            $this->telefonoDe($cuenta);
        }
        $aviso = AvisoMasivo::create(['titulo' => 'Aviso', 'mensaje' => 'Mensaje', 'id_usuarios' => $this->administracion->getKey(), 'enviado_en' => now()]);
        $autorizacion = app(Autorizacion::class);

        app(EstadoDeLaLavanderia::class)->suspender($this->lavanderia);
        app(EstadoDelRepartidor::class)->suspender($repartidor);
        app(EstadoDelRepartidor::class)->darDeBaja($deBaja);

        $this->assertSame([$usuario->getKey()], $autorizacion->telefonosQueRecibenElAvisoMasivo($aviso)->pluck('id_usuarios')->all());

        app(EstadoDeLaLavanderia::class)->levantarSuspension($this->lavanderia);
        app(EstadoDelRepartidor::class)->levantarSuspension($repartidor);

        $this->assertEqualsCanonicalizing(
            [$usuario->getKey(), $socio->getKey(), $repartidor->id_usuarios],
            $autorizacion->telefonosQueRecibenElAvisoMasivo($aviso)->pluck('id_usuarios')->all(),
        );
        // La misma regla que la entrada: cada teléfono que recibe el aviso es de una cuenta que puede entrar.
        foreach (Dispositivo::with('usuario')->get() as $telefono) {
            $this->assertSame(
                $autorizacion->puedeIniciarSesion($telefono->usuario),
                $autorizacion->telefonosQueRecibenElAvisoMasivo($aviso)->whereKey($telefono->getKey())->exists(),
            );
        }
    }

    #[TestDox('administracion-E23 y E24: el aviso a un grupo, por papel y plaza, tampoco le llega al socio suspendido de ese grupo: la regla del acceso y la del segmento van juntas')]
    public function test_administracion_e23_y_e24_el_aviso_a_un_grupo_no_le_llega_al_socio_suspendido(): void
    {
        $socio = $this->lavanderia->administrador;
        $otroSocio = Lavanderia::factory()->en($this->plaza)->create()->administrador;
        $repartidor = Repartidor::factory()->en($this->plaza)->create();
        $otroRepartidor = Repartidor::factory()->en($this->plaza)->create();
        foreach ([$socio, $otroSocio, $repartidor->cuenta, $otroRepartidor->cuenta] as $cuenta) {
            $this->telefonoDe($cuenta);
        }
        $aviso = fn (string $papel): AvisoMasivo => AvisoMasivo::create([
            'titulo' => 'Aviso',
            'mensaje' => 'Mensaje',
            'id_usuarios' => $this->administracion->getKey(),
            'segmento' => ['papel' => $papel],
            'id_plazas' => $this->plaza->getKey(),
            'enviado_en' => now(),
        ]);
        $aLosSocios = $aviso(Rol::LAVANDERIA);
        $aLosRepartidores = $aviso(Rol::REPARTIDOR);
        $autorizacion = app(Autorizacion::class);

        app(EstadoDeLaLavanderia::class)->suspender($this->lavanderia);
        app(EstadoDelRepartidor::class)->suspender($repartidor);

        $this->assertSame([$otroSocio->getKey()], $autorizacion->telefonosQueRecibenElAvisoMasivo($aLosSocios)->pluck('id_usuarios')->all());
        $this->assertSame([$otroRepartidor->id_usuarios], $autorizacion->telefonosQueRecibenElAvisoMasivo($aLosRepartidores)->pluck('id_usuarios')->all());
    }

    #[TestDox('alta-lavanderias-E36: la cuenta de socio recién invitada, sin lavandería, entra a registrar la suya; con una pendiente también')]
    public function test_alta_lavanderias_e36_el_socio_sin_lavanderia_o_con_una_pendiente_entra(): void
    {
        $invitado = Usuario::factory()->conRol(Rol::LAVANDERIA)->create();
        $this->entrar($invitado)->assertOk();

        Lavanderia::factory()->en($this->plaza)->pendiente()->create(['id_usuarios' => $invitado->getKey()]);
        $this->entrar($invitado)->assertOk();
        $this->assertSame(2, PersonalAccessToken::query()->where('tokenable_id', $invitado->getKey())->count());
    }

    /**
     * Inicia sesión con correo y contraseña, como la app.
     */
    private function entrar(Usuario $cuenta): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withoutToken()->postJson('/api/sesion', ['correo' => $cuenta->correo, 'password' => UsuarioFactory::CONTRASENA]);
    }

    /**
     * Entra con Google con el correo de la cuenta, que no tiene Google ligado.
     */
    private function entrarConGoogle(Usuario $cuenta): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withoutToken()->postJson('/api/sesion/google', [
            'id_token' => $this->idTokenDeGoogle(['sub' => (string) random_int(10 ** 9, 10 ** 10), 'email' => $cuenta->correo]),
        ]);
    }

    private function pedidosDeLaLavanderia(string $token): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->getJson('/api/lavanderia/pedidos');
    }

    private function pedidosDelRepartidor(string $token): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->getJson('/api/repartidor/pedidos');
    }

    private function comoLaAdministracionEnLaApp(string $metodo, string $url): TestResponse
    {
        return $this->llamarConToken($this->tokenDeLaApp($this->administracion), $metodo, $url);
    }

    /**
     * La marca de cada pedido del monitoreo de la app, por su id_publico.
     *
     * @return array<string, bool>
     */
    private function marcasDelMonitoreo(): array
    {
        $pedidos = $this->comoLaAdministracionEnLaApp('GET', '/api/administracion/monitoreo')->assertOk()->json('pedidos');

        return array_column($pedidos, 'para_reasignar', 'id_publico');
    }

    private function telefonoDe(Usuario $cuenta): Dispositivo
    {
        return Dispositivo::create([
            'id_usuarios' => $cuenta->getKey(),
            'token_fcm' => 'token-fcm-'.Str::ulid(),
            'plataforma' => Dispositivo::ANDROID,
            'ultimo_uso_en' => now(),
        ]);
    }
}
