<?php

namespace Tests\Feature\Direcciones;

use App\Direcciones\DireccionDelServicio;
use App\Direcciones\GeocodificadorInverso;
use App\Direcciones\Punto;
use App\Models\Colonia;
use App\Models\Direccion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Direcciones\Soporte\CatalogoDePrueba;
use Tests\Feature\Direcciones\Soporte\DireccionesDePrueba;
use Tests\Feature\Direcciones\Soporte\GeocodificadorInversoSimulado;
use Tests\TestCase;

/**
 * Las señas del pin: al marcar la dirección nueva en el mapa, el servidor dice qué calle, número, colonia, código postal
 * y municipio hay en el punto, empatados con el catálogo del territorio, para que la app llene lo que la persona no
 * escribió (C-291; ADR-0009, adenda del 2026-12-14 sobre la dirección del pin). Aquí el servicio es el simulado; el de
 * Google y el de Nominatim se prueban en GeocodificadorInversoTest.
 *
 * Escenarios: direcciones-E25, E26 y E27 · Spec: openspec/changes/direcciones/specs/direcciones/spec.md · Tarea 6.1
 */
class SugerenciaDelPuntoTest extends TestCase
{
    use DireccionesDePrueba;
    use RefreshDatabase;

    private const RUTA = '/api/direcciones/sugerencia-del-punto';

    protected function setUp(): void
    {
        parent::setUp();

        CatalogoDePrueba::territorio();
        Http::preventStrayRequests();
    }

    #[TestDox('direcciones-E25: el pin en Torreón trae la calle, el número, la colonia, el código postal y el municipio del catálogo, con su fuente')]
    public function test_direcciones_e25_el_pin_trae_las_senas_del_punto(): void
    {
        $simulado = $this->simularDireccionDelPin(new DireccionDelServicio(
            fuente: 'openstreetmap',
            calle: 'Avenida de prueba',
            numeroExterior: '123',
            colonia: 'Colonia de prueba Torreón',
            codigoPostal: '27000',
            municipios: ['Torreón'],
            estado: 'Coahuila',
        ));

        $this->pedir(25.5428, -103.4068)
            ->assertOk()
            ->assertExactJson(['sugerencia' => [
                'calle' => 'Avenida de prueba',
                'numero_exterior' => '123',
                'colonia' => 'Colonia de prueba Torreón',
                'codigo_postal' => '27000',
                'municipio' => [
                    'codigo' => CatalogoDePrueba::TORREON,
                    'nombre' => 'Torreón',
                    'estado' => ['codigo' => '05', 'nombre' => 'Coahuila de Zaragoza'],
                ],
                'latitud' => null,
                'longitud' => null,
                'fuente' => 'openstreetmap',
            ]]);

        $this->assertEquals([new Punto(25.5428, -103.4068)], $simulado->consultas);
    }

    #[TestDox('direcciones-E25: pedir las señas del pin no guarda ninguna dirección')]
    public function test_direcciones_e25_pedir_las_senas_del_pin_no_guarda_nada(): void
    {
        $this->simularDireccionDelPin(new DireccionDelServicio(fuente: 'openstreetmap', calle: 'Avenida de prueba'));

        $this->pedir(25.5428, -103.4068)->assertOk();

        $this->assertSame(0, Direccion::query()->withTrashed()->count());
    }

    #[TestDox('direcciones-E26: "Municipio de Durango" es Durango, y una colonia escrita con otro tipo, acentos y mayúsculas sale como en el catálogo, con su código postal')]
    public function test_direcciones_e26_el_municipio_y_la_colonia_se_empatan_con_el_catalogo(): void
    {
        $this->simularDireccionDelPin(new DireccionDelServicio(
            fuente: 'openstreetmap',
            calle: 'Avenida de prueba',
            colonia: 'Col. DE PRUEBA Céntro',
            municipios: ['Municipio de Durango', 'Victoria de Durango'],
            estado: 'Durango',
        ));

        $sugerencia = $this->pedir(24.0245, -104.6705)->assertOk()->json('sugerencia');

        $this->assertSame(CatalogoDePrueba::DURANGO, $sugerencia['municipio']['codigo']);
        $this->assertSame('Colonia de prueba Centro', $sugerencia['colonia']);
        // El servicio no trajo el código postal: sale del catálogo, porque esa colonia tiene uno solo.
        $this->assertSame('34000', $sugerencia['codigo_postal']);
    }

    #[TestDox('direcciones-E26: el código postal del servicio se queda, y elige entre dos colonias del mismo nombre la de ese código postal')]
    public function test_direcciones_e26_el_codigo_postal_del_servicio_se_queda(): void
    {
        $durango = CatalogoDePrueba::municipio(CatalogoDePrueba::DURANGO);
        Colonia::query()->create([
            'id_municipios' => $durango->getKey(),
            'codigo_postal' => '34100',
            'nombre' => 'Colonia de prueba centro',
            'tipo' => 'Colonia',
        ]);
        $this->simularDireccionDelPin(new DireccionDelServicio(
            fuente: 'openstreetmap',
            colonia: 'Colonia de prueba Centro',
            codigoPostal: '34100',
            municipios: ['Durango'],
            estado: 'Durango',
        ));

        $sugerencia = $this->pedir(24.0245, -104.6705)->json('sugerencia');

        $this->assertSame('Colonia de prueba centro', $sugerencia['colonia']);
        $this->assertSame('34100', $sugerencia['codigo_postal']);
    }

    #[TestDox('direcciones-E26: si la colonia está en dos códigos postales y el servicio no trajo ninguno, el código postal queda vacío')]
    public function test_direcciones_e26_una_colonia_en_dos_codigos_postales_no_llena_el_codigo_postal(): void
    {
        $durango = CatalogoDePrueba::municipio(CatalogoDePrueba::DURANGO);
        Colonia::query()->create([
            'id_municipios' => $durango->getKey(),
            'codigo_postal' => '34100',
            'nombre' => 'Colonia de prueba Centro',
            'tipo' => 'Colonia',
        ]);
        $this->simularDireccionDelPin(new DireccionDelServicio(
            fuente: 'openstreetmap',
            colonia: 'Colonia de prueba Centro',
            municipios: ['Durango'],
            estado: 'Durango',
        ));

        $sugerencia = $this->pedir(24.0245, -104.6705)->json('sugerencia');

        $this->assertSame('Colonia de prueba Centro', $sugerencia['colonia']);
        $this->assertNull($sugerencia['codigo_postal']);
    }

    #[TestDox('direcciones-E26: una colonia que no está en el catálogo se queda como la dio el servicio, y un código postal que no son cinco números no viaja')]
    public function test_direcciones_e26_una_colonia_fuera_del_catalogo_se_queda_como_vino(): void
    {
        $this->simularDireccionDelPin(new DireccionDelServicio(
            fuente: 'openstreetmap',
            colonia: 'Colonia que no está',
            codigoPostal: '2700',
            municipios: ['Torreón'],
            estado: 'Coahuila de Zaragoza',
        ));

        $sugerencia = $this->pedir(25.5428, -103.4068)->json('sugerencia');

        $this->assertSame('Colonia que no está', $sugerencia['colonia']);
        $this->assertNull($sugerencia['codigo_postal']);
        $this->assertSame(CatalogoDePrueba::TORREON, $sugerencia['municipio']['codigo']);
    }

    #[TestDox('direcciones-E26: Matamoros, Tamaulipas, y Saltillo, Coahuila, quedan fuera del territorio: sin municipio, con las demás señas')]
    public function test_direcciones_e26_fuera_del_territorio_no_hay_municipio(): void
    {
        $fuera = [
            'Matamoros, Tamaulipas' => new DireccionDelServicio(
                fuente: 'openstreetmap',
                calle: 'Calle de prueba',
                colonia: 'Ejido de prueba',
                codigoPostal: '87300',
                municipios: ['Matamoros'],
                estado: 'Tamaulipas',
            ),
            'Saltillo, Coahuila' => new DireccionDelServicio(
                fuente: 'openstreetmap',
                calle: 'Calle de prueba',
                municipios: ['Saltillo'],
                estado: 'Coahuila',
            ),
            'Matamoros sin estado' => new DireccionDelServicio(
                fuente: 'openstreetmap',
                calle: 'Calle de prueba',
                municipios: ['Matamoros'],
            ),
        ];

        foreach ($fuera as $caso => $direccion) {
            $this->simularDireccionDelPin($direccion);

            $sugerencia = $this->pedir(25.87, -97.5)->assertOk()->json('sugerencia');

            $this->assertNull($sugerencia['municipio'], $caso);
            $this->assertSame('Calle de prueba', $sugerencia['calle'], $caso);
        }

        // La colonia de Matamoros, Tamaulipas, no se completa con la del catálogo de Matamoros, Coahuila.
        $this->simularDireccionDelPin($fuera['Matamoros, Tamaulipas']);
        $this->assertSame('87300', $this->pedir(25.87, -97.5)->json('sugerencia.codigo_postal'));
    }

    #[TestDox('direcciones-E26: Matamoros, Coahuila, sí es del territorio')]
    public function test_direcciones_e26_matamoros_de_coahuila_es_del_territorio(): void
    {
        $this->simularDireccionDelPin(new DireccionDelServicio(
            fuente: 'openstreetmap',
            calle: 'Avenida de prueba',
            colonia: 'Ejido de prueba',
            municipios: ['Matamoros'],
            estado: 'Coahuila',
        ));

        $sugerencia = $this->pedir(25.5285, -103.2297)->json('sugerencia');

        $this->assertSame(CatalogoDePrueba::MATAMOROS, $sugerencia['municipio']['codigo']);
        $this->assertSame('Coahuila de Zaragoza', $sugerencia['municipio']['estado']['nombre']);
        $this->assertSame('27440', $sugerencia['codigo_postal']);
    }

    #[TestDox('direcciones-E27: si el servicio no responde, la sugerencia viene vacía, sin error, y queda una advertencia en el registro')]
    public function test_direcciones_e27_si_el_servicio_no_responde_la_sugerencia_viene_vacia(): void
    {
        Log::spy();
        $this->app->instance(GeocodificadorInverso::class, new GeocodificadorInversoSimulado(null, disponible: false));

        $this->pedir(25.5428, -103.4068)->assertOk()->assertExactJson(['sugerencia' => self::VACIA]);

        Log::shouldHaveReceived('warning')->once();
    }

    #[TestDox('direcciones-E27: si el servicio no encuentra nada en el punto, la sugerencia viene vacía')]
    public function test_direcciones_e27_si_el_servicio_no_encuentra_nada_la_sugerencia_viene_vacia(): void
    {
        $this->simularDireccionDelPin(null);

        $this->pedir(10.5, -119.5)->assertOk()->assertExactJson(['sugerencia' => self::VACIA]);
    }

    #[TestDox('direcciones-E25: sin punto, o con uno que no es válido, responde 422 y no consulta el servicio')]
    public function test_direcciones_e25_sin_punto_valido_responde_422_sin_consultar(): void
    {
        $simulado = $this->simularDireccionDelPin(new DireccionDelServicio(fuente: 'openstreetmap'));
        $cuenta = $this->cuentaDeUsuario();

        $this->comoCuenta($cuenta)->getJson(self::RUTA)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['latitud' => 'Falta la latitud del pin.', 'longitud' => 'Falta la longitud del pin.']);
        $this->comoCuenta($cuenta)->getJson(self::RUTA.'?latitud=91&longitud=texto')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['latitud' => 'La latitud va de -90 a 90.', 'longitud' => 'La longitud debe ser un número.']);

        $this->assertSame([], $simulado->consultas);
    }

    #[TestDox('direcciones-E25: sin sesión no hay sugerencia')]
    public function test_direcciones_e25_sin_sesion_no_hay_sugerencia(): void
    {
        $this->getJson(self::RUTA.'?latitud=25.5&longitud=-103.4')->assertUnauthorized();
    }

    #[TestDox('direcciones-E25: una cuenta pide hasta 20 sugerencias del pin por minuto; la 21 responde 429 sin consultar el servicio, y otra cuenta sigue pidiendo')]
    public function test_direcciones_e25_el_limite_es_por_cuenta(): void
    {
        $simulado = $this->simularDireccionDelPin(new DireccionDelServicio(fuente: 'openstreetmap'));
        $cuenta = $this->cuentaDeUsuario();

        for ($vez = 1; $vez <= 20; $vez++) {
            $this->comoCuenta($cuenta)->getJson(self::RUTA."?latitud=25.5&longitud=-103.{$vez}")->assertOk();
        }

        $this->comoCuenta($cuenta)->getJson(self::RUTA.'?latitud=25.5&longitud=-103.4')
            ->assertTooManyRequests()
            ->assertJson(['message' => 'Demasiadas consultas. Espera un minuto y vuelve a intentarlo.']);
        $this->assertCount(20, $simulado->consultas);

        $this->comoCuenta($this->cuentaDeUsuario())->getJson(self::RUTA.'?latitud=25.5&longitud=-103.4')->assertOk();
    }

    private const VACIA = [
        'calle' => null,
        'numero_exterior' => null,
        'colonia' => null,
        'codigo_postal' => null,
        'municipio' => null,
        'latitud' => null,
        'longitud' => null,
        'fuente' => null,
    ];

    private function simularDireccionDelPin(?DireccionDelServicio $respuesta): GeocodificadorInversoSimulado
    {
        $simulado = new GeocodificadorInversoSimulado($respuesta);
        $this->app->instance(GeocodificadorInverso::class, $simulado);

        return $simulado;
    }

    private function pedir(float $latitud, float $longitud): TestResponse
    {
        return $this->comoCuenta($this->cuentaDeUsuario())
            ->getJson(self::RUTA.'?'.http_build_query(['latitud' => $latitud, 'longitud' => $longitud]));
    }
}
