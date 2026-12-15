<?php

namespace Tests\Feature\Registro;

use App\Models\Rol;
use Carbon\CarbonImmutable;
use Database\Factories\UsuarioFactory;
use Database\Seeders\CuentasDeDesarrolloSeeder;
use Database\Seeders\LavanderiasDePruebaSeeder;
use Database\Seeders\RepartidorDeDesarrolloSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/**
 * Las cuentas de prueba de cada papel entran a su módulo: en local, con el sembrado completo, cada una inicia sesión en
 * la app con su correo y su contraseña de prueba, recibe su rol (con el que la app abre su módulo, registro-E33) y abre
 * la primera ruta de su módulo (NSV-2026-001-v8.pdf:21:ANEXO A, Sección A.4.3, "los cuatro módulos accesibles y
 * funcionales"; A7 y A8 de la auditoría del 2026-12-07).
 *
 * Son cuentas ficticias que solo existen en la máquina de desarrollo; sus correos y contraseñas no son secretos.
 *
 * Escenarios: registro-E33 y registro-E34 · Spec: openspec/changes/registro-e-inicio-de-sesion/specs/registro/spec.md
 */
class CuentasDePruebaPorPapelTest extends TestCase
{
    use RefreshDatabase;

    #[TestDox('registro-E34: en local, la cuenta de prueba de cada papel inicia sesión, recibe su rol y abre la primera ruta de su módulo; ninguna abre la de otro')]
    public function test_registro_e34_cada_cuenta_de_prueba_entra_a_su_modulo(): void
    {
        $this->app->detectEnvironment(fn (): string => 'local');
        // Un jueves a las 08:00 de Durango, como la prueba del repartidor de desarrollo: hay ventanas ese mismo día.
        $this->travelTo(CarbonImmutable::parse('2026-12-03 08:00', 'America/Mexico_City'));
        $this->seed();

        // Cada cuenta, con su contraseña de prueba, su rol y la ruta con que la app abre su módulo.
        $cuentas = [
            [RepartidorDeDesarrolloSeeder::CORREO_DEL_USUARIO, UsuarioFactory::CONTRASENA, Rol::USUARIO, '/api/pedidos'],
            ['lavanderia.norte@ejemplo.com', LavanderiasDePruebaSeeder::CONTRASENA_DE_PRUEBA, Rol::LAVANDERIA, '/api/lavanderia/pedidos'],
            [RepartidorDeDesarrolloSeeder::CORREO, UsuarioFactory::CONTRASENA, Rol::REPARTIDOR, '/api/repartidor/pedidos'],
            ['admin@ejemplo.com', UsuarioFactory::CONTRASENA, Rol::ADMINISTRACION, '/api/administracion/lavanderias'],
        ];
        $rutas = array_column($cuentas, 3);

        foreach ($cuentas as [$correo, $contrasena, $rol, $suya]) {
            $token = $this->entrar($correo, $contrasena, $rol);

            foreach ($rutas as $ruta) {
                $this->app['auth']->forgetGuards();
                $estado = $this->withToken($token)->getJson($ruta)->status();

                $this->assertSame($ruta === $suya ? 200 : 403, $estado, "{$correo} en {$ruta}");
            }
        }
    }

    #[TestDox('registro-E34: en local, la cuenta de prueba de socio sin lavandería entra como socio lavandería y no tiene lavandería: la app le abre el registro de la lavandería')]
    public function test_registro_e34_el_socio_de_prueba_sin_lavanderia_llega_al_registro(): void
    {
        $this->app->detectEnvironment(fn (): string => 'local');
        $this->seed(CuentasDeDesarrolloSeeder::class);

        $token = $this->entrar('lavanderia@ejemplo.com', UsuarioFactory::CONTRASENA, Rol::LAVANDERIA);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/socio/lavanderias')->assertOk()->assertExactJson(['lavanderias' => []]);
    }

    /** Inicia sesión en la app, comprueba el rol y devuelve el token. */
    private function entrar(string $correo, string $contrasena, string $rol): string
    {
        $this->app['auth']->forgetGuards();

        return $this->withoutToken()
            ->postJson('/api/sesion', ['correo' => $correo, 'password' => $contrasena])
            ->assertOk()
            ->assertJsonPath('usuario.rol', $rol)
            ->json('token');
    }
}
