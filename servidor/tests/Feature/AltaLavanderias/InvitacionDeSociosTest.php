<?php

namespace Tests\Feature\AltaLavanderias;

use App\Filament\Resources\Lavanderias\Pages\ListLavanderias;
use App\Identidad\InvitacionDeSocioLavanderia;
use App\Models\Lavanderia;
use App\Models\Rol;
use App\Models\Usuario;
use App\Notifications\EnlaceDeInvitacion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\AltaLavanderias\Soporte\AltaDePrueba;
use Tests\Feature\AltaLavanderias\Soporte\PanelDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * El alta del socio lavandería desde el panel: la administración lo invita con su correo, el socio fija su contraseña
 * con el enlace del correo, entra a la app con el rol de socio lavandería y registra su lavandería, que queda pendiente a
 * su nombre (NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3, Módulo D #1; :17:Módulo B #1; C-256; A7 de la auditoría del
 * 2026-12-07). Es la lectura provisional de DD-053, recomendación de Claude; la DD sigue abierta.
 *
 * El correo de prueba usa el dominio reservado para pruebas (RFC 2606): no llega a nadie.
 *
 * Escenarios: alta-lavanderias-E04, E32, E33, E34 y E35 · Tarea 6.1 · Spec:
 * openspec/changes/alta-de-lavanderias/specs/alta-lavanderias/spec.md
 */
class InvitacionDeSociosTest extends TestCase
{
    use AltaDePrueba;
    use PanelDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;

    private const CORREO = 'socio.nuevo@ejemplo.com';

    private const CONTRASENA = 'contrasena-del-socio';

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    #[TestDox('alta-lavanderias-E32: la administración invita al socio desde el panel: queda su cuenta de socio lavandería, sin contraseña, y le sale el correo con el enlace')]
    public function test_alta_lavanderias_e32_la_administracion_invita_al_socio_desde_el_panel(): void
    {
        $this->comoAdministracion();

        Livewire::test(ListLavanderias::class)
            ->assertActionVisible('invitarSocio')
            ->callAction('invitarSocio', data: ['correo' => 'Socio.Nuevo@Ejemplo.com', 'nombre' => '  Ana Pérez  '])
            ->assertHasNoActionErrors()
            ->assertNotified('Le mandamos la invitación a '.self::CORREO.'.');

        $cuenta = Usuario::conCorreo(self::CORREO)->sole();
        $this->assertSame([Rol::LAVANDERIA], $cuenta->roles->pluck('codigo')->all());
        $this->assertSame('Ana Pérez', $cuenta->nombre);
        $this->assertNull($cuenta->password);
        $this->assertSame(0, Lavanderia::count(), 'La lavandería la registra el socio desde la app.');

        $this->assertSame(1, $this->invitacionesA(self::CORREO));
        $this->assertTrue($this->app['auth.password']->broker()->tokenExists($cuenta, $this->tokenDeLaInvitacion()));
    }

    #[TestDox('alta-lavanderias-E32: el correo dice que lo dieron de alta, lleva el enlace a la página de la contraseña, el plazo y qué sigue, con el nombre del producto de la configuración')]
    public function test_alta_lavanderias_e32_el_correo_de_la_invitacion(): void
    {
        config(['app.name' => 'Producto de prueba', 'auth.passwords.users.expire' => 45]);

        $mensaje = (new EnlaceDeInvitacion('token-de-prueba', self::CORREO, 'Ana Pérez'))->toMail(new AnonymousNotifiable);
        $enlace = route('contrasena.formulario', ['token' => 'token-de-prueba', 'correo' => self::CORREO]);

        $this->assertSame('Tu cuenta de socio lavandería en Producto de prueba', $mensaje->subject);

        foreach ([(string) $mensaje->render(), view($mensaje->view['text'], $mensaje->data())->render()] as $cuerpo) {
            $this->assertStringContainsString('Hola Ana Pérez:', $cuerpo);
            $this->assertStringContainsString('La administración de Producto de prueba te dio de alta como socio lavandería.', $cuerpo);
            $this->assertStringContainsString('45 minutos', $cuerpo);
            $this->assertStringContainsString('registra tu lavandería', $cuerpo);
            $this->assertTrue(str_contains($cuerpo, $enlace) || str_contains($cuerpo, e($enlace)), 'El correo no lleva el enlace.');
        }
    }

    #[TestDox('alta-lavanderias-E33 y E04: con la contraseña que fija en la página del enlace, el socio entra a la app como socio lavandería, no tiene lavandería y la registra: queda pendiente, a su nombre, en la lista del panel')]
    public function test_alta_lavanderias_e33_el_socio_fija_su_contrasena_entra_y_registra_su_lavanderia(): void
    {
        $this->prepararAlta();
        $administracion = $this->comoAdministracion();
        Livewire::test(ListLavanderias::class)->callAction('invitarSocio', data: ['correo' => self::CORREO]);

        // La página del enlace, la misma de la recuperación.
        $token = $this->tokenDeLaInvitacion();
        $this->app['auth']->forgetGuards();
        $this->get(route('contrasena.formulario', ['token' => $token, 'correo' => self::CORREO]))
            ->assertOk()
            ->assertSee('Crea tu contraseña nueva');
        $this->post(route('contrasena.restablecer'), [
            'token' => $token,
            'correo' => self::CORREO,
            'password' => self::CONTRASENA,
            'password_confirmation' => self::CONTRASENA,
        ])->assertOk()->assertSee('Ya puedes iniciar sesión en la app');

        // Entra a la app con su correo y su contraseña: el rol lleva la app al Módulo B (registro-E33).
        $this->app['auth']->forgetGuards();
        $sesion = $this->postJson('/api/sesion', ['correo' => self::CORREO, 'password' => self::CONTRASENA])
            ->assertOk()
            ->assertJsonPath('usuario.rol', Rol::LAVANDERIA);
        $token = $sesion->json('token');

        // Sin lavandería, la app abre el registro de la lavandería (alta-lavanderias-E03 y E04).
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/socio/lavanderias')->assertOk()->assertExactJson(['lavanderias' => []]);

        $cuenta = Usuario::conCorreo(self::CORREO)->sole();
        $lavanderia = $this->registrada($cuenta);

        $this->assertSame(Lavanderia::PENDIENTE, $lavanderia->estado);
        $this->assertSame($cuenta->getKey(), $lavanderia->id_usuarios);
        $this->actingAs($administracion, 'web');
        Livewire::test(ListLavanderias::class)
            ->assertCanSeeTableRecords([$lavanderia])
            ->assertTableActionVisible('darDeAlta', $lavanderia);
    }

    #[TestDox('alta-lavanderias-E33: sin fijar su contraseña, la cuenta invitada no inicia sesión')]
    public function test_alta_lavanderias_e33_sin_contrasena_no_inicia_sesion(): void
    {
        $this->comoAdministracion();
        Livewire::test(ListLavanderias::class)->callAction('invitarSocio', data: ['correo' => self::CORREO]);

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/sesion', ['correo' => self::CORREO, 'password' => ''])->assertUnprocessable();
        $this->postJson('/api/sesion', ['correo' => self::CORREO, 'password' => 'cualquier-contrasena'])
            ->assertUnprocessable()
            ->assertJsonMissingPath('token');
    }

    #[TestDox('alta-lavanderias-E34: invitar otra vez el correo de un socio no crea otra cuenta: le vuelve a mandar el enlace y actualiza su nombre')]
    public function test_alta_lavanderias_e34_invitar_otra_vez_reenvia_el_enlace(): void
    {
        $this->comoAdministracion();
        Livewire::test(ListLavanderias::class)->callAction('invitarSocio', data: ['correo' => self::CORREO]);

        Livewire::test(ListLavanderias::class)
            ->callAction('invitarSocio', data: ['correo' => self::CORREO, 'nombre' => 'Ana Pérez'])
            ->assertHasNoActionErrors()
            ->assertNotified(self::CORREO.' ya tenía su cuenta de socio: le volvimos a mandar el enlace.');

        $this->assertSame(1, Usuario::conCorreo(self::CORREO)->count());
        $this->assertSame('Ana Pérez', Usuario::conCorreo(self::CORREO)->sole()->nombre);
        $this->assertSame(2, $this->invitacionesA(self::CORREO));
    }

    #[TestDox('alta-lavanderias-E34: el correo de una cuenta que no es de socio lavandería, también borrada, se rechaza junto al campo, y no cambia nada ni sale ningún correo')]
    public function test_alta_lavanderias_e34_el_correo_de_otra_cuenta_se_rechaza(): void
    {
        $usuario = Usuario::factory()->conRol(Rol::USUARIO)->create(['correo' => 'persona@ejemplo.com']);
        $repartidor = Usuario::factory()->conRol(Rol::REPARTIDOR)->create(['correo' => 'repartidor@ejemplo.com']);
        $borrado = Usuario::factory()->conRol(Rol::LAVANDERIA)->create(['correo' => 'borrado@ejemplo.com']);
        $borrado->delete();
        $this->comoAdministracion();

        foreach (['PERSONA@ejemplo.com', 'repartidor@ejemplo.com', 'borrado@ejemplo.com'] as $correo) {
            Livewire::test(ListLavanderias::class)
                ->callAction('invitarSocio', data: ['correo' => $correo])
                ->assertHasActionErrors(['correo']);
        }

        $this->assertSame([Rol::USUARIO], $usuario->roles()->pluck('codigo')->all());
        $this->assertSame([Rol::REPARTIDOR], $repartidor->roles()->pluck('codigo')->all());
        Notification::assertNothingSent();
    }

    #[TestDox('alta-lavanderias-E34: sin correo, con uno que no es correo o con textos de más de 255 caracteres, el panel marca el campo y no invita')]
    public function test_alta_lavanderias_e34_los_datos_que_no_valen(): void
    {
        $this->comoAdministracion();

        Livewire::test(ListLavanderias::class)
            ->callAction('invitarSocio', data: ['correo' => ''])
            ->assertHasActionErrors(['correo' => 'required']);
        Livewire::test(ListLavanderias::class)
            ->callAction('invitarSocio', data: ['correo' => 'no-es-correo'])
            ->assertHasActionErrors(['correo']);
        Livewire::test(ListLavanderias::class)
            ->callAction('invitarSocio', data: ['correo' => self::CORREO, 'nombre' => str_repeat('a', 256)])
            ->assertHasActionErrors(['nombre']);

        $this->assertSame(0, Usuario::conCorreo(self::CORREO)->count());
        Notification::assertNothingSent();
    }

    #[TestDox('alta-lavanderias-E34: la validación compartida con la API recorta los textos, toma el nombre vacío como ninguno e ignora cualquier otro campo, como un rol')]
    public function test_alta_lavanderias_e34_la_validacion_compartida(): void
    {
        $validados = app(InvitacionDeSocioLavanderia::class)->validar([
            'correo' => '  socio.nuevo@ejemplo.com ',
            'nombre' => '   ',
            'rol' => Rol::ADMINISTRACION,
        ]);

        $this->assertSame(['correo' => self::CORREO, 'nombre' => null], $validados);
    }

    #[TestDox('alta-lavanderias-E35: solo la administración invita: una cuenta de otro rol no abre el panel ni su acción')]
    public function test_alta_lavanderias_e35_solo_la_administracion_invita_desde_el_panel(): void
    {
        foreach ([Rol::USUARIO, Rol::LAVANDERIA, Rol::REPARTIDOR] as $rol) {
            $this->actingAs(Usuario::factory()->conRol($rol)->create(), 'web');

            $this->get('/admin/lavanderias')->assertForbidden();
        }

        Notification::assertNothingSent();
        $this->assertSame(0, Usuario::conCorreo(self::CORREO)->count());
    }

    /** Cuántas invitaciones salieron a ese correo, por correo y con el enlace de esa misma cuenta. */
    private function invitacionesA(string $correo): int
    {
        $cuantas = 0;

        Notification::assertSentOnDemand(
            EnlaceDeInvitacion::class,
            function (EnlaceDeInvitacion $aviso, array $canales, AnonymousNotifiable $destino) use ($correo, &$cuantas): bool {
                if ($canales === ['mail'] && $destino->routes['mail'] === $correo && $aviso->correo === $correo) {
                    $cuantas++;
                }

                return true;
            },
        );

        return $cuantas;
    }

    /** El token del último correo de invitación. */
    private function tokenDeLaInvitacion(): string
    {
        $token = null;

        Notification::assertSentOnDemand(
            EnlaceDeInvitacion::class,
            function (EnlaceDeInvitacion $aviso) use (&$token): bool {
                $token = $aviso->token;

                return true;
            },
        );

        $this->assertIsString($token);

        return $token;
    }
}
