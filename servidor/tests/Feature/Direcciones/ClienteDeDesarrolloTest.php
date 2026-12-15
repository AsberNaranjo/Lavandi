<?php

namespace Tests\Feature\Direcciones;

use App\Models\Direccion;
use App\Models\Lavanderia;
use App\Models\Rol;
use App\Models\Usuario;
use Database\Factories\UsuarioFactory;
use Database\Seeders\ClienteDeDesarrolloSeeder;
use Database\Seeders\LavanderiasDePruebaSeeder;
use Database\Seeders\PlazasDePruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Direcciones\Soporte\CatalogoDePrueba;
use Tests\TestCase;

/**
 * La cuenta de cliente de desarrollo y sus direcciones favoritas, para probar a mano la app del usuario en un teléfono
 * sin volver a capturar la cuenta ni las direcciones (lo pidió Arthur el 2026-12-15): persona.tarjeta@ejemplo.com, con la
 * contraseña de las cuentas de prueba, y una favorita en Torreón y otra en Durango, cada una en la plaza de prueba de su
 * ciudad. Sembrar otra vez no duplica ni borra nada de lo que la cuenta ya tenga. Solo en local.
 *
 * Escenarios a los que sirve: direcciones-E06 y E07, direcciones-E09 · Spec:
 * openspec/changes/direcciones/specs/direcciones/spec.md
 */
class ClienteDeDesarrolloTest extends TestCase
{
    use RefreshDatabase;

    private const TORREON = 'Casa de prueba Torreón';

    private const DURANGO = 'Casa de prueba Durango';

    #[TestDox('datos de prueba: en local, el sembrado deja la cuenta de cliente, que inicia sesión y ve sus dos favoritas, una en Torreón y otra en Durango, cada una en la plaza de prueba de su ciudad')]
    public function test_en_local_deja_la_cuenta_de_cliente_con_sus_dos_favoritas(): void
    {
        $this->enLocal();
        CatalogoDePrueba::territorio();

        $this->seed();

        $cuenta = Usuario::conCorreo(ClienteDeDesarrolloSeeder::CORREO)->sole();
        $this->assertSame([Rol::USUARIO], $cuenta->roles->pluck('codigo')->all());

        $token = $this->postJson('/api/sesion', [
            'correo' => ClienteDeDesarrolloSeeder::CORREO,
            'password' => UsuarioFactory::CONTRASENA,
        ])->assertOk()->assertJsonPath('usuario.rol', 'usuario')->json('token');

        $this->app['auth']->forgetGuards();
        $favoritas = collect($this->withToken($token)->getJson('/api/direcciones/favoritas')->assertOk()->json('direcciones'))
            ->keyBy('alias');

        $this->assertEqualsCanonicalizing([self::TORREON, self::DURANGO], $favoritas->keys()->all());
        $this->assertSame('Torreón', $favoritas[self::TORREON]['municipio']);
        $this->assertSame('Coahuila de Zaragoza', $favoritas[self::TORREON]['estado']);
        $this->assertSame('Durango', $favoritas[self::DURANGO]['municipio']);
        foreach ($favoritas as $favorita) {
            $this->assertTrue($favorita['es_favorita']);
            $this->assertNotEmpty($favorita['calle']);
            $this->assertNotEmpty($favorita['numero_exterior']);
            $this->assertNotEmpty($favorita['colonia']);
            $this->assertMatchesRegularExpression('/^\d{5}$/', $favorita['codigo_postal']);
        }

        // Cada una sirve de recogida para una lavandería de prueba de su ciudad (direcciones-E09).
        $porLavanderia = [
            self::TORREON => 'Lavandería de prueba Torreón Centro',
            self::DURANGO => 'Lavandería de prueba Durango Centro',
        ];
        foreach ($porLavanderia as $alias => $lavanderia) {
            $this->withToken($token)->postJson('/api/direcciones/recogida-y-entrega', [
                'lavanderia' => Lavanderia::query()->where('nombre', $lavanderia)->sole()->id_publico,
                'recogida' => $favoritas[$alias]['id_publico'],
            ])->assertOk()->assertJsonPath('recogida.alias', $alias);
        }

        $plazas = Direccion::query()->with('plaza')->where('id_usuarios', $cuenta->getKey())->get()
            ->mapWithKeys(fn (Direccion $direccion): array => [$direccion->alias => $direccion->plaza?->nombre]);
        $this->assertEquals(
            [self::TORREON => 'Plaza de prueba La Laguna', self::DURANGO => 'Plaza de prueba Durango'],
            $plazas->all(),
        );
    }

    #[TestDox('datos de prueba: sembrar dos veces no duplica la cuenta ni sus favoritas, y no borra ni cambia lo que la cuenta ya tenía')]
    public function test_sembrar_dos_veces_no_duplica_ni_borra(): void
    {
        $this->enLocal();
        $this->seed(PlazasDePruebaSeeder::class);

        // La cuenta ya existía, con su nombre, su teléfono y una dirección suya que no es favorita.
        $cuenta = Usuario::factory()->conRol(Rol::USUARIO)->create([
            'correo' => ClienteDeDesarrolloSeeder::CORREO,
            'nombre' => 'Nombre que puso la persona',
            'telefono' => '8710000001',
        ]);
        $suya = Direccion::query()->create([
            'id_usuarios' => $cuenta->getKey(),
            'colonia' => 'Colonia que escribió la persona',
            'ubicacion' => ['latitud' => 25.5427, 'longitud' => -103.4105],
        ]);

        $this->seed(ClienteDeDesarrolloSeeder::class);
        $primera = Direccion::query()->orderBy('id_direcciones')->pluck('id_publico')->all();

        $this->seed(ClienteDeDesarrolloSeeder::class);

        $this->assertSame(1, Usuario::withTrashed()->where('correo', ClienteDeDesarrolloSeeder::CORREO)->count());
        $this->assertSame($primera, Direccion::query()->orderBy('id_direcciones')->pluck('id_publico')->all());
        $this->assertCount(3, $primera);
        $this->assertSame(2, Direccion::query()->where('es_favorita', true)->count());
        $this->assertTrue(Direccion::query()->whereKey($suya->getKey())->exists());

        $cuenta->refresh();
        $this->assertSame('Nombre que puso la persona', $cuenta->nombre);
        $this->assertSame('8710000001', $cuenta->telefono);
        $this->assertSame([Rol::USUARIO], $cuenta->roles->pluck('codigo')->all());
    }

    #[TestDox('datos de prueba: sin el catálogo cargado, las favoritas quedan sin municipio; sin las plazas de prueba, no se siembran hasta que estén')]
    public function test_sin_catalogo_quedan_sin_municipio_y_sin_plazas_esperan(): void
    {
        $this->enLocal();

        $this->seed(ClienteDeDesarrolloSeeder::class);

        $this->assertTrue(Usuario::conCorreo(ClienteDeDesarrolloSeeder::CORREO)->exists());
        $this->assertSame(0, Direccion::query()->count());

        $this->seed(PlazasDePruebaSeeder::class);
        $this->seed(ClienteDeDesarrolloSeeder::class);

        $this->assertSame(2, Direccion::query()->where('es_favorita', true)->whereNotNull('id_plazas')->count());
        $this->assertSame(0, Direccion::query()->whereNotNull('id_municipios')->count());
    }

    #[TestDox('datos de prueba: fuera de local, ni en el entorno de prueba ni en producción, no se siembra la cuenta de cliente ni sus direcciones')]
    public function test_fuera_de_local_no_se_siembra(): void
    {
        $this->seed(PlazasDePruebaSeeder::class);
        $this->seed(LavanderiasDePruebaSeeder::class);

        foreach (['testing', 'staging', 'production'] as $entorno) {
            $this->app->detectEnvironment(fn (): string => $entorno);

            // Aunque alguien fuerce el sembrado: el general y el de la cuenta.
            $this->artisan('db:seed', ['--force' => true])->assertSuccessful();
            $this->artisan('db:seed', ['--class' => ClienteDeDesarrolloSeeder::class, '--force' => true])->assertSuccessful();

            $this->assertFalse(Usuario::withTrashed()->where('correo', ClienteDeDesarrolloSeeder::CORREO)->exists(), $entorno);
            $this->assertSame(0, Direccion::withTrashed()->count(), $entorno);
        }
    }

    private function enLocal(): void
    {
        $this->app->detectEnvironment(fn (): string => 'local');
        $this->assertTrue($this->app->environment('local'));
    }
}
