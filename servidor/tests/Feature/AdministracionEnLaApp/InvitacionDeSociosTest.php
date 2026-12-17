<?php

namespace Tests\Feature\AdministracionEnLaApp;

use App\Identidad\InvitacionDeSocioLavanderia;
use App\Models\Rol;
use App\Models\Usuario;
use App\Notifications\EnlaceDeInvitacion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\AdministracionEnLaApp\Soporte\ContratosDeLaApp;
use Tests\Feature\AdministracionEnLaApp\Soporte\SesionesDeLaApp;
use Tests\TestCase;

/**
 * El alta del socio lavandería desde la administración en la app: la misma invitación del panel, con la misma validación
 * (InvitacionDeSocioLavanderia; ADR-0022, decisión 9). Crea la cuenta de socio lavandería y le manda el enlace para fijar
 * su contraseña; el recorrido del socio después del enlace lo prueba tests/Feature/AltaLavanderias/
 * InvitacionDeSociosTest.php. Es la lectura provisional de DD-053, recomendación de Claude; la DD sigue abierta.
 *
 * Escenarios: administracion-app-E82, alta-lavanderias-E32, E34 y E35 · Spec:
 * openspec/changes/administracion-en-la-app/specs/administracion-en-la-app/spec.md
 */
class InvitacionDeSociosTest extends TestCase
{
    use ContratosDeLaApp;
    use RefreshDatabase;
    use SesionesDeLaApp;

    private const URL = '/api/administracion/lavanderias/invitaciones';

    private const PETICION = 'POST /api/administracion/lavanderias/invitaciones';

    private const CORREO = 'socio.nuevo@ejemplo.com';

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->token = $this->tokenDeLaApp($this->cuentaDeAdministracion());
    }

    #[TestDox('administracion-app-E82: la administración invita al socio desde la app: 201 con la invitación, la cuenta de socio lavandería sin contraseña y el correo con el enlace')]
    public function test_administracion_app_e82_la_administracion_invita_al_socio(): void
    {
        $respuesta = $this->invitar(['correo' => 'Socio.Nuevo@Ejemplo.com', 'nombre' => ' Ana Pérez ']);

        $this->assertCumpleSuContrato('lavanderias.invitacion', self::PETICION, $respuesta, 201);
        $respuesta->assertExactJson(['invitacion' => ['correo' => self::CORREO, 'nombre' => 'Ana Pérez', 'cuenta_nueva' => true]]);

        $cuenta = Usuario::conCorreo(self::CORREO)->sole();
        $this->assertSame([Rol::LAVANDERIA], $cuenta->roles->pluck('codigo')->all());
        $this->assertNull($cuenta->password);
        Notification::assertSentOnDemandTimes(EnlaceDeInvitacion::class, 1);
        Notification::assertSentOnDemand(
            EnlaceDeInvitacion::class,
            fn (EnlaceDeInvitacion $aviso, array $canales, AnonymousNotifiable $destino): bool => $destino->routes['mail'] === self::CORREO
                && $this->app['auth.password']->broker()->tokenExists($cuenta, $aviso->token),
        );
    }

    #[TestDox('administracion-app-E82 y alta-lavanderias-E34: con el correo de un socio que ya existe, 200: no crea otra cuenta y le vuelve a mandar el enlace')]
    public function test_administracion_app_e82_reenviar_la_invitacion(): void
    {
        $this->invitar(['correo' => self::CORREO])->assertCreated();

        $respuesta = $this->invitar(['correo' => self::CORREO]);

        $this->assertCumpleSuContrato('lavanderias.invitacion-reenviada', self::PETICION, $respuesta);
        $respuesta->assertExactJson(['invitacion' => ['correo' => self::CORREO, 'nombre' => null, 'cuenta_nueva' => false]]);
        $this->assertSame(1, Usuario::conCorreo(self::CORREO)->count());
        Notification::assertSentOnDemandTimes(EnlaceDeInvitacion::class, 2);
    }

    #[TestDox('administracion-app-E82 y alta-lavanderias-E34: sin correo, con uno que no vale o con el de una cuenta de otro rol, 422 con el error del campo; nada cambia ni sale correo')]
    public function test_administracion_app_e82_los_datos_que_no_valen(): void
    {
        Usuario::factory()->conRol(Rol::USUARIO)->create(['correo' => 'persona@ejemplo.com']);
        $antes = $this->fotoDeLaBase();

        $this->assertCumpleSuContrato('lavanderias.invitacion-invalida', self::PETICION, $this->invitar(['correo' => '']), 422);
        $this->invitar(['correo' => ''])->assertJsonPath('errors.correo.0', 'Escribe el correo del socio.');
        $this->invitar(['correo' => 'no-es-correo'])->assertJsonPath('errors.correo.0', 'El correo no es válido.');
        $this->invitar(['correo' => 'Persona@Ejemplo.com'])->assertJsonPath('errors.correo.0', 'Ese correo ya tiene una cuenta.');
        $this->invitar(['correo' => self::CORREO, 'nombre' => str_repeat('a', 256)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre']);

        $this->assertSame($antes, $this->fotoDeLaBase());
        Notification::assertNothingSent();
    }

    #[TestDox('administracion-app-E82 y alta-lavanderias-E35: solo la administración invita: las cuentas de usuario, lavandería y repartidor reciben 403, sin token 401, y nada cambia')]
    public function test_administracion_app_e82_solo_la_administracion_invita(): void
    {
        $this->assertSoloEntraLaAdministracion('POST', self::URL, ['correo' => self::CORREO]);

        $this->assertSame(0, Usuario::conCorreo(self::CORREO)->count());
        Notification::assertNothingSent();
    }

    #[TestDox('administracion-app-E82: la API y el panel validan igual: los errores de la API son los de InvitacionDeSocioLavanderia::validar()')]
    public function test_administracion_app_e82_la_api_y_el_panel_validan_igual(): void
    {
        $datos = ['correo' => 'no-es-correo', 'nombre' => str_repeat('a', 256)];

        try {
            app(InvitacionDeSocioLavanderia::class)->validar($datos);
            $this->fail('La validación dejó pasar datos que no valen.');
        } catch (ValidationException $error) {
            $this->assertSame($error->errors(), $this->invitar($datos)->assertUnprocessable()->json('errors'));
        }
    }

    /**
     * @param  array<string, mixed>  $cuerpo
     */
    private function invitar(array $cuerpo): TestResponse
    {
        return $this->llamarConToken($this->token, 'POST', self::URL, $cuerpo);
    }
}
