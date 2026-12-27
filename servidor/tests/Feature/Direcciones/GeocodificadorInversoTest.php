<?php

namespace Tests\Feature\Direcciones;

use App\Direcciones\DireccionDelServicio;
use App\Direcciones\GeocodificacionNoDisponible;
use App\Direcciones\GeocodificadorInverso;
use App\Direcciones\GeocodificadorInversoDeGoogle;
use App\Direcciones\GeocodificadorInversoDeNominatim;
use App\Direcciones\Punto;
use Carbon\CarbonInterval;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/**
 * Los servicios de la dirección del pin (C-291; ADR-0009, adenda del 2026-12-14 sobre la dirección del pin), detrás de
 * App\Direcciones\GeocodificadorInverso: Google con la llave de Geocoding, y Nominatim de OpenStreetMap sin ella. Aquí
 * los dos se imitan con Http::fake y ninguna prueba sale a la red ni gasta consultas.
 *
 * Las respuestas de Nominatim son las reales del 2026-12-14 en Torreón, Durango y Matamoros, guardadas en
 * tests/Fixtures/openstreetmap/ (vault/evidencias/direcciones/consultas-a-nominatim-y-photon.md). Las de Google son de su
 * documentación (grado E): no hay llave para consultarlo (DD-072).
 *
 * La política de uso de Nominatim (grado E, https://operations.osmfoundation.org/policies/nominatim/, consultada el
 * 2026-12-14, SIN VERIFICAR) se prueba aquí: una petición por segundo, caché, User-Agent de la aplicación y apagarlo sin
 * otra versión de la app.
 *
 * Escenarios: direcciones-E25, E27 y E29 · Spec: openspec/changes/direcciones/specs/direcciones/spec.md · Tarea 6.1
 */
class GeocodificadorInversoTest extends TestCase
{
    private const NOMINATIM = 'https://nominatim.prueba.test';

    private const GOOGLE = 'https://geocodificacion.prueba.test/maps/api/geocode/json';

    private const LLAVE_DE_PRUEBA = 'llave-de-prueba-de-geocodificacion';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.name' => 'Nombre de prueba',
            'app.url' => 'https://app.prueba.test',
            'services.geocodificacion.llave' => null,
            'services.geocodificacion.direccion' => self::GOOGLE,
            'services.openstreetmap.activo' => true,
            'services.openstreetmap.nominatim' => self::NOMINATIM,
        ]);

        Http::preventStrayRequests();
        // El turno de un segundo espera sin dormir de verdad, y el reloj avanza lo que se esperó.
        Sleep::fake(syncWithCarbon: true);
    }

    protected function tearDown(): void
    {
        Sleep::fake(false);
        Carbon::setTestNow();

        parent::tearDown();
    }

    #[TestDox('direcciones-E25: sin la llave de Google, la dirección del pin sale de Nominatim; con la llave, de Google')]
    public function test_direcciones_e25_sin_llave_nominatim_y_con_llave_google(): void
    {
        Http::fake([
            self::NOMINATIM.'/*' => Http::response($this->respuestaDeNominatim('durango')),
            self::GOOGLE.'*' => Http::response(['status' => 'ZERO_RESULTS', 'results' => []]),
        ]);

        $this->assertSame('openstreetmap', app(GeocodificadorInverso::class)->direccionDe(new Punto(24.0245, -104.6705))?->fuente);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $peticion): bool => str_starts_with($peticion->url(), self::NOMINATIM.'/reverse?'));

        config(['services.geocodificacion.llave' => self::LLAVE_DE_PRUEBA]);

        $this->assertNull(app(GeocodificadorInverso::class)->direccionDe(new Punto(24.0245, -104.6705)));
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $peticion): bool => str_starts_with($peticion->url(), self::GOOGLE.'?'));
    }

    #[TestDox('direcciones-E25: Nominatim en Durango da la calle, la colonia, el código postal, "Municipio de Durango" como municipio y el estado, con una sola consulta con sus parámetros y el User-Agent de la configuración')]
    public function test_direcciones_e25_nominatim_en_durango(): void
    {
        Http::fake([self::NOMINATIM.'/*' => Http::response($this->respuestaDeNominatim('durango'))]);

        $direccion = $this->nominatim()->direccionDe(new Punto(24.024512, -104.670503));

        $this->assertEquals(new DireccionDelServicio(
            fuente: 'openstreetmap',
            calle: 'Avenida 20 de Noviembre',
            colonia: 'Zona Centro',
            codigoPostal: '34138',
            municipios: ['Municipio de Durango', 'Victoria de Durango'],
            estado: 'Durango',
        ), $direccion);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $peticion): bool {
            parse_str((string) parse_url($peticion->url(), PHP_URL_QUERY), $parametros);

            return $peticion->method() === 'GET'
                && str_starts_with($peticion->url(), self::NOMINATIM.'/reverse?')
                // El punto va redondeado a cuatro decimales, el de la caché.
                && $parametros === [
                    'format' => 'jsonv2',
                    'lat' => '24.0245',
                    'lon' => '-104.6705',
                    'zoom' => '18',
                    'addressdetails' => '1',
                    'accept-language' => 'es',
                ]
                // Identifica a la aplicación con su nombre y su dirección de la configuración, no a la librería.
                && $peticion->header('User-Agent') === ['Nombre-de-prueba/1.0 (+https://app.prueba.test)'];
        });
    }

    #[TestDox('direcciones-E25: Nominatim en Torreón da la calle y el código postal sin colonia, y en Matamoros, Coahuila, la colonia de un "hamlet"')]
    public function test_direcciones_e25_nominatim_en_torreon_y_matamoros(): void
    {
        Http::fake([
            self::NOMINATIM.'/reverse?*lat=25.5428*' => Http::response($this->respuestaDeNominatim('torreon')),
            self::NOMINATIM.'/reverse?*lat=25.5285*' => Http::response($this->respuestaDeNominatim('matamoros')),
        ]);

        $this->assertEquals(new DireccionDelServicio(
            fuente: 'openstreetmap',
            calle: 'Avenida Allende',
            codigoPostal: '27289',
            municipios: ['Torreón', 'Torreón'],
            estado: 'Coahuila',
        ), $this->nominatim()->direccionDe(new Punto(25.5428, -103.4068)));

        $this->assertEquals(new DireccionDelServicio(
            fuente: 'openstreetmap',
            calle: 'Avenida Miguel Hidalgo',
            colonia: 'Ejidal',
            codigoPostal: '27448',
            municipios: ['Matamoros', 'Matamoros'],
            estado: 'Coahuila',
        ), $this->nominatim()->direccionDe(new Punto(25.5285, -103.2297)));
    }

    #[TestDox('direcciones-E27: Nominatim sin nada en el punto ("Unable to geocode") o fuera de México no da dirección')]
    public function test_direcciones_e27_nominatim_sin_nada_en_el_punto_no_da_direccion(): void
    {
        Http::fake([
            self::NOMINATIM.'/reverse?*lat=10.5000*' => Http::response(['error' => 'Unable to geocode']),
            self::NOMINATIM.'/reverse?*lat=32.7157*' => Http::response(['address' => [
                'road' => 'Broadway',
                'city' => 'San Diego',
                'state' => 'California',
                'country_code' => 'us',
            ]]),
        ]);

        $this->assertNull($this->nominatim()->direccionDe(new Punto(10.5, -119.5)));
        $this->assertNull($this->nominatim()->direccionDe(new Punto(32.7157, -117.1611)));
    }

    #[TestDox('direcciones-E27: si Nominatim falla o no hay red, el servicio no está disponible')]
    public function test_direcciones_e27_si_nominatim_falla_no_esta_disponible(): void
    {
        $respuestas = [
            'error 500' => Http::response('Error del servidor', 500),
            'bloqueado 403' => Http::response('Access blocked', 403),
            'sin red' => fn () => throw new ConnectionException('Sin conexión de prueba'),
        ];

        foreach ($respuestas as $caso => $respuesta) {
            Http::fake([self::NOMINATIM.'/*' => $respuesta]);
            Cache::flush();

            try {
                $this->nominatim()->direccionDe(new Punto(25.5428, -103.4068));
                $this->fail("Con {$caso} debió decir que el servicio no está disponible.");
            } catch (GeocodificacionNoDisponible) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[TestDox('direcciones-E29: el mismo punto, o uno a menos de unos 5 m, no vuelve a consultar Nominatim; tampoco un punto donde no encontró nada')]
    public function test_direcciones_e29_la_cache_por_punto_redondeado(): void
    {
        Http::fake([
            self::NOMINATIM.'/reverse?*lat=25.5428*' => Http::response($this->respuestaDeNominatim('torreon')),
            self::NOMINATIM.'/reverse?*lat=10.5000*' => Http::response(['error' => 'Unable to geocode']),
        ]);

        $primera = $this->nominatim()->direccionDe(new Punto(25.54281, -103.40679));
        $segunda = $this->nominatim()->direccionDe(new Punto(25.54279, -103.40682));
        $this->nominatim()->direccionDe(new Punto(10.5, -119.5));
        $this->nominatim()->direccionDe(new Punto(10.50001, -119.50001));

        $this->assertEquals($primera, $segunda);
        Http::assertSentCount(2);
    }

    #[TestDox('direcciones-E29: dos puntos distintos seguidos consultan Nominatim con un segundo de distancia como mínimo')]
    public function test_direcciones_e29_un_turno_por_segundo(): void
    {
        // El reloj quieto: solo avanza lo que se espera el turno.
        Carbon::setTestNow(Carbon::now());
        $momentos = [];
        Http::fake(function () use (&$momentos) {
            $momentos[] = Carbon::now()->getPreciseTimestamp(3);

            return Http::response($this->respuestaDeNominatim('torreon'));
        });

        $this->nominatim()->direccionDe(new Punto(25.5428, -103.4068));
        $this->nominatim()->direccionDe(new Punto(25.5603, -103.4235));

        $this->assertCount(2, $momentos);
        $this->assertGreaterThanOrEqual(1000, $momentos[1] - $momentos[0]);
    }

    #[TestDox('direcciones-E29: si el turno no llega en dos segundos, no consulta Nominatim y el servicio no está disponible')]
    public function test_direcciones_e29_sin_turno_no_consulta(): void
    {
        Carbon::setTestNow(Carbon::now());
        $esperado = 0.0;
        Sleep::whenFakingSleep(function (CarbonInterval $espera) use (&$esperado): void {
            $esperado += $espera->totalMilliseconds;
        });
        Http::fake();
        // Otro proceso tiene el turno por diez segundos.
        Cache::lock('direcciones:openstreetmap:turno:nominatim', 10)->get();

        try {
            $this->nominatim()->direccionDe(new Punto(25.5428, -103.4068));
            $this->fail('Sin turno debió decir que el servicio no está disponible.');
        } catch (GeocodificacionNoDisponible) {
            Http::assertNothingSent();
            // Esperó su turno casi dos segundos, y se fue.
            $this->assertGreaterThanOrEqual(1500, $esperado);
            $this->assertLessThanOrEqual(2000, $esperado);
        }
    }

    #[TestDox('direcciones-E29: con OPENSTREETMAP_ACTIVO apagado, no consulta Nominatim y el servicio no está disponible')]
    public function test_direcciones_e29_apagado_no_consulta(): void
    {
        config(['services.openstreetmap.activo' => false]);
        Http::fake();

        $this->expectException(GeocodificacionNoDisponible::class);

        try {
            app(GeocodificadorInverso::class)->direccionDe(new Punto(25.5428, -103.4068));
        } finally {
            Http::assertNothingSent();
        }
    }

    #[TestDox('direcciones-E25: Google da la calle, el número, la colonia, el código postal, el municipio y el estado de su primer resultado, con una sola consulta')]
    public function test_direcciones_e25_google_da_las_senas_de_su_primer_resultado(): void
    {
        config(['services.geocodificacion.llave' => self::LLAVE_DE_PRUEBA]);
        Http::fake([self::GOOGLE.'*' => Http::response([
            'status' => 'OK',
            'results' => [
                ['address_components' => [
                    ['long_name' => '123', 'short_name' => '123', 'types' => ['street_number']],
                    ['long_name' => 'Avenida de prueba', 'short_name' => 'Av. de prueba', 'types' => ['route']],
                    ['long_name' => 'Colonia de prueba Torreón', 'short_name' => 'Col. de prueba', 'types' => ['sublocality_level_1', 'sublocality', 'political']],
                    ['long_name' => 'Torreón', 'short_name' => 'Torreón', 'types' => ['locality', 'political']],
                    ['long_name' => 'Torreón', 'short_name' => 'Torreón', 'types' => ['administrative_area_level_2', 'political']],
                    ['long_name' => 'Coahuila de Zaragoza', 'short_name' => 'Coah.', 'types' => ['administrative_area_level_1', 'political']],
                    ['long_name' => 'México', 'short_name' => 'MX', 'types' => ['country', 'political']],
                    ['long_name' => '27000', 'short_name' => '27000', 'types' => ['postal_code']],
                ]],
                ['address_components' => [['long_name' => 'Otra', 'short_name' => 'Otra', 'types' => ['route']]]],
            ],
        ])]);

        $direccion = (new GeocodificadorInversoDeGoogle)->direccionDe(new Punto(25.5428, -103.4068));

        $this->assertEquals(new DireccionDelServicio(
            fuente: 'google',
            calle: 'Avenida de prueba',
            numeroExterior: '123',
            colonia: 'Colonia de prueba Torreón',
            codigoPostal: '27000',
            municipios: ['Torreón', 'Torreón'],
            estado: 'Coahuila de Zaragoza',
        ), $direccion);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $peticion): bool {
            parse_str((string) parse_url($peticion->url(), PHP_URL_QUERY), $parametros);

            return $parametros === ['latlng' => '25.542800,-103.406800', 'language' => 'es', 'key' => self::LLAVE_DE_PRUEBA];
        });
    }

    #[TestDox('direcciones-E27: Google sin resultados, o con uno fuera de México, no da dirección')]
    public function test_direcciones_e27_google_sin_resultados_no_da_direccion(): void
    {
        config(['services.geocodificacion.llave' => self::LLAVE_DE_PRUEBA]);

        Http::fake([self::GOOGLE.'*' => Http::response(['status' => 'ZERO_RESULTS', 'results' => []])]);
        $this->assertNull((new GeocodificadorInversoDeGoogle)->direccionDe(new Punto(10.5, -119.5)));

        Http::fake([self::GOOGLE.'*' => Http::response(['status' => 'OK', 'results' => [['address_components' => [
            ['long_name' => 'Broadway', 'short_name' => 'Broadway', 'types' => ['route']],
            ['long_name' => 'Estados Unidos', 'short_name' => 'US', 'types' => ['country', 'political']],
        ]]]])]);
        $this->assertNull((new GeocodificadorInversoDeGoogle)->direccionDe(new Punto(32.7157, -117.1611)));
    }

    #[TestDox('direcciones-E27: si Google niega la consulta, pasa su límite o falla, el servicio no está disponible, y el mensaje no lleva la llave')]
    public function test_direcciones_e27_si_google_falla_no_esta_disponible(): void
    {
        config(['services.geocodificacion.llave' => self::LLAVE_DE_PRUEBA]);
        $respuestas = [
            'REQUEST_DENIED' => Http::response(['status' => 'REQUEST_DENIED', 'error_message' => 'Llave no válida']),
            'OVER_QUERY_LIMIT' => Http::response(['status' => 'OVER_QUERY_LIMIT', 'results' => []]),
            'error 500' => Http::response('Error del servidor', 500),
            'sin red' => fn () => throw new ConnectionException('Sin conexión de prueba'),
        ];

        foreach ($respuestas as $caso => $respuesta) {
            Http::fake([self::GOOGLE.'*' => $respuesta]);

            try {
                (new GeocodificadorInversoDeGoogle)->direccionDe(new Punto(25.5428, -103.4068));
                $this->fail("Con {$caso} debió decir que el servicio no está disponible.");
            } catch (GeocodificacionNoDisponible $error) {
                $this->assertStringNotContainsString(self::LLAVE_DE_PRUEBA, $error->getMessage(), $caso);
            }
        }
    }

    private function nominatim(): GeocodificadorInversoDeNominatim
    {
        return app(GeocodificadorInversoDeNominatim::class);
    }

    /**
     * La respuesta real de Nominatim guardada en tests/Fixtures/openstreetmap/.
     *
     * @return array<string, mixed>
     */
    private function respuestaDeNominatim(string $lugar): array
    {
        return json_decode(
            (string) file_get_contents(base_path("tests/Fixtures/openstreetmap/nominatim-inversa-{$lugar}.json")),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }
}
