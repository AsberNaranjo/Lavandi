<?php

namespace Tests\Feature\Cercanas;

use App\Models\Lavanderia;
use App\Models\Plaza;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * El límite de cercanía en su forma provisional (C-293): el punto de la consulta se resuelve a la plaza activa cuya
 * zona activa lo contiene, y solo salen las lavanderías activas de esa plaza, con los filtros de siempre. Fuera de toda
 * zona, la lista va vacía, sin error, y la respuesta dice que el punto está fuera de la zona de servicio. Encima de la
 * zona puede ir un radio en metros, de la configuración, vacío mientras DD-083 no responda.
 *
 * Las plazas y las zonas son ficticias, en el océano Pacífico: cuadrados de un grado, de unos 109 km de lado a 10.5 de
 * latitud. Los puntos a tantos metros de otro los calcula PostGIS con ST_Project.
 *
 * Escenarios: cercanas-E08, cercanas-E18, cercanas-E23 y cercanas-E24 · Spec:
 * openspec/changes/lavanderias-cercanas/specs/cercanas/spec.md
 */
class SoloEnLaZonaTest extends TestCase
{
    use LavanderiasDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;

    private const DIRECCION = '/api/lavanderias/cercanas';

    /** Un punto dentro de la zona Centro de la plaza de prueba 1. */
    private const PUNTO = ['latitud' => 10.5, 'longitud' => -119.5];

    #[TestDox('cercanas-E08: un punto en la zona de una plaza ve solo las lavanderías de esa plaza, aunque la de otra plaza esté más cerca')]
    public function test_cercanas_e08_un_punto_ve_solo_las_lavanderias_de_la_plaza_de_su_zona(): void
    {
        // La plaza 1 con dos zonas contiguas, Centro y Oriente; la plaza 2, junto a la zona Oriente.
        $plazaUno = $this->plazaDePrueba('Plaza de prueba 1');
        $this->zonaDePrueba($plazaUno, 'Centro', $this->cuadrado(-120.0, 10.0));
        $this->zonaDePrueba($plazaUno, 'Oriente', $this->cuadrado(-119.0, 10.0));
        $plazaDos = $this->plazaDePrueba('Plaza de prueba 2');
        $this->zonaDePrueba($plazaDos, 'Centro', $this->cuadrado(-118.0, 10.0));

        // El punto, en la zona Oriente de la plaza 1, a unos 1.1 km de la plaza 2.
        $punto = ['latitud' => 10.5, 'longitud' => -118.01];
        $enLaZonaCentro = Lavanderia::factory()->en($plazaUno, latitud: 10.5, longitud: -119.5)->create();
        $enLaZonaOriente = Lavanderia::factory()->en($plazaUno, latitud: 10.5, longitud: -118.5)->create();
        $deLaOtraPlaza = Lavanderia::factory()->en($plazaDos, latitud: 10.5, longitud: -117.99)->create();

        $respuesta = $this->pedirComoUsuario(self::DIRECCION, $punto)->assertOk();

        // Las dos de la plaza 1, también la de su otra zona, de la más cercana a la más lejana; la de la plaza 2 no,
        // aunque esté a unos 2 km.
        $this->assertSame(
            [$enLaZonaOriente->id_publico, $enLaZonaCentro->id_publico],
            array_column($respuesta->json('lavanderias'), 'id_publico'),
        );
        $respuesta->assertJsonPath('en_zona_de_servicio', true);

        // Desde la plaza 2, al revés.
        $desdeLaOtra = $this->pedirComoUsuario(self::DIRECCION, ['latitud' => 10.5, 'longitud' => -117.98])->assertOk();
        $this->assertSame([$deLaOtraPlaza->id_publico], array_column($desdeLaOtra->json('lavanderias'), 'id_publico'));
    }

    #[TestDox('cercanas-E23: un punto fuera de toda zona de servicio responde la lista vacía, sin error, y dice que está fuera de zona, aunque haya una lavandería activa a 1 km')]
    public function test_cercanas_e23_un_punto_fuera_de_toda_zona_responde_vacio_y_fuera_de_zona(): void
    {
        $plaza = $this->plazaConZona();
        // Un punto a unos 500 m al sur del borde de la zona, y una lavandería activa a 1 km de él, ya dentro.
        $fuera = ['latitud' => 9.9955, 'longitud' => -119.5];
        $lavanderia = Lavanderia::factory()->en($plaza, latitud: 10.0045, longitud: -119.5)->create();

        $respuesta = $this->pedirComoUsuario(self::DIRECCION, $fuera);

        $respuesta->assertOk();
        $this->assertSame(['lavanderias' => [], 'en_zona_de_servicio' => false], $respuesta->json());
        $this->assertStringNotContainsString($lavanderia->id_publico, $respuesta->getContent());
    }

    #[TestDox('cercanas-E23: una zona que no está activa no da servicio, aunque su plaza esté activa')]
    public function test_cercanas_e23_una_zona_no_activa_no_da_servicio(): void
    {
        $plaza = $this->plazaDePrueba();
        $this->zonaDePrueba($plaza, 'Centro', $this->cuadrado(-120.0, 10.0), activa: false);
        Lavanderia::factory()->en($plaza)->create();

        $respuesta = $this->pedirComoUsuario(self::DIRECCION, self::PUNTO)->assertOk();

        $this->assertSame(['lavanderias' => [], 'en_zona_de_servicio' => false], $respuesta->json());
    }

    #[TestDox('cercanas-E07 y cercanas-E23: un punto en la zona de una plaza que no está activa queda fuera de servicio, y sus lavanderías no aparecen')]
    public function test_cercanas_e07_y_e23_una_plaza_no_activa_no_da_servicio(): void
    {
        $plaza = $this->plazaDePrueba(activa: false);
        $this->zonaDePrueba($plaza, 'Centro', $this->cuadrado(-120.0, 10.0));
        Lavanderia::factory()->en($plaza)->create();

        $respuesta = $this->pedirComoUsuario(self::DIRECCION, self::PUNTO)->assertOk();

        $this->assertSame(['lavanderias' => [], 'en_zona_de_servicio' => false], $respuesta->json());

        // Al activarla, el mismo punto ya tiene servicio.
        $plaza->update(['activa' => true]);
        $this->pedirComoUsuario(self::DIRECCION, self::PUNTO)
            ->assertOk()
            ->assertJsonPath('en_zona_de_servicio', true)
            ->assertJsonCount(1, 'lavanderias');
    }

    #[TestDox('cercanas-E24: en la zona, sin lavanderías activas, la lista va vacía y la respuesta dice que el punto sí está en zona')]
    public function test_cercanas_e24_en_la_zona_sin_lavanderias_la_lista_va_vacia_en_zona(): void
    {
        $plaza = $this->plazaConZona();
        Lavanderia::factory()->en($plaza)->suspendida()->create();
        Lavanderia::factory()->en($plaza)->pendiente()->create();

        $respuesta = $this->pedirComoUsuario(self::DIRECCION, self::PUNTO);

        $respuesta->assertOk();
        $this->assertSame(['lavanderias' => [], 'en_zona_de_servicio' => true], $respuesta->json());
    }

    #[TestDox('cercanas-E08 y cercanas-E18: los filtros de distancia y calificación se combinan con la zona: una de otra plaza que los cumple no sale')]
    public function test_cercanas_e08_y_e18_los_filtros_se_combinan_con_la_zona(): void
    {
        $plazaUno = $this->plazaDePrueba('Plaza de prueba 1');
        $this->zonaDePrueba($plazaUno, 'Centro', $this->cuadrado(-120.0, 10.0));
        $plazaDos = $this->plazaDePrueba('Plaza de prueba 2');
        $this->zonaDePrueba($plazaDos, 'Centro', $this->cuadrado(-119.0, 10.0));

        // El punto, en la plaza 1, a unos 1.1 km de la plaza 2.
        $punto = ['latitud' => 10.5, 'longitud' => -119.01];
        $lasDos = $this->lavanderiaA($plazaUno, $punto, 1000, 270);
        $soloDistancia = $this->lavanderiaA($plazaUno, $punto, 2000, 270);
        $soloCalificacion = $this->lavanderiaA($plazaUno, $punto, 6000, 270);
        $deLaOtraPlaza = $this->lavanderiaA($plazaDos, $punto, 1500, 90);
        $this->calificar($lasDos, [5, 4]);
        $this->calificar($soloDistancia, [3, 3]);
        $this->calificar($soloCalificacion, [5, 5]);
        $this->calificar($deLaOtraPlaza, [5, 5]);

        $respuesta = $this->pedirComoUsuario(self::DIRECCION, [
            ...$punto,
            'distancia_maxima_metros' => 3000,
            'calificacion_minima' => 4,
        ])->assertOk();

        $this->assertSame([$lasDos->id_publico], array_column($respuesta->json('lavanderias'), 'id_publico'));
        $respuesta->assertJsonPath('en_zona_de_servicio', true);

        // Sin filtros, las tres de la plaza 1, y la de la plaza 2 tampoco.
        $this->assertSame(
            [$lasDos->id_publico, $soloDistancia->id_publico, $soloCalificacion->id_publico],
            array_column($this->pedirComoUsuario(self::DIRECCION, $punto)->json('lavanderias'), 'id_publico'),
        );
    }

    #[TestDox('cercanas-E23: fuera de zona, la respuesta es la misma con filtros: lista vacía y fuera de zona')]
    public function test_cercanas_e23_fuera_de_zona_con_filtros_tambien(): void
    {
        $plaza = $this->plazaConZona();
        $this->calificar(Lavanderia::factory()->en($plaza, latitud: 10.0045, longitud: -119.5)->create(), [5]);

        $respuesta = $this->pedirComoUsuario(self::DIRECCION, [
            'latitud' => 9.9955,
            'longitud' => -119.5,
            'distancia_maxima_metros' => 5000,
            'calificacion_minima' => 4,
        ]);

        $respuesta->assertOk();
        $this->assertSame(['lavanderias' => [], 'en_zona_de_servicio' => false], $respuesta->json());
    }

    #[TestDox('cercanas-E08: con un radio en la configuración, no sale la lavandería de la plaza más lejos que el radio; con la distancia máxima de la app, rige la menor de las dos')]
    public function test_cercanas_e08_el_radio_de_la_configuracion_limita_dentro_de_la_zona(): void
    {
        $plaza = $this->plazaConZona();
        $aUno = $this->lavanderiaA($plaza, self::PUNTO, 1000);
        $aTres = $this->lavanderiaA($plaza, self::PUNTO, 3000);
        $this->lavanderiaA($plaza, self::PUNTO, 6000);

        // Un radio de prueba: el valor de verdad lo fija DD-083.
        config(['cercanas.radio_maximo_metros' => 3000]);

        $this->assertSame(
            [$aUno->id_publico, $aTres->id_publico],
            array_column($this->pedirComoUsuario(self::DIRECCION, self::PUNTO)->json('lavanderias'), 'id_publico'),
        );
        // La app pide menos que el radio: rige la de la app.
        $this->assertSame(
            [$aUno->id_publico],
            array_column($this->pedirComoUsuario(self::DIRECCION, [...self::PUNTO, 'distancia_maxima_metros' => 2000])->json('lavanderias'), 'id_publico'),
        );
        // La app pide más que el radio: rige el radio.
        $this->assertSame(
            [$aUno->id_publico, $aTres->id_publico],
            array_column($this->pedirComoUsuario(self::DIRECCION, [...self::PUNTO, 'distancia_maxima_metros' => 10000])->json('lavanderias'), 'id_publico'),
        );
        // Como texto, como llega del .env, también.
        config(['cercanas.radio_maximo_metros' => '1000']);
        $this->assertSame(
            [$aUno->id_publico],
            array_column($this->pedirComoUsuario(self::DIRECCION, self::PUNTO)->json('lavanderias'), 'id_publico'),
        );
    }

    #[TestDox('cercanas-E08: sin radio en la configuración salen todas las de la plaza, y un radio que no es un entero de 1 en adelante no se aplica y queda anotado')]
    public function test_cercanas_e08_sin_radio_o_con_un_radio_no_valido_salen_todas_las_de_la_plaza(): void
    {
        $plaza = $this->plazaConZona();
        foreach ([1000, 3000, 60000] as $metros) {
            $this->lavanderiaA($plaza, self::PUNTO, $metros);
        }
        Log::spy();

        foreach ([null, ''] as $vacio) {
            config(['cercanas.radio_maximo_metros' => $vacio]);
            $this->assertCount(3, $this->pedirComoUsuario(self::DIRECCION, self::PUNTO)->json('lavanderias'));
        }
        Log::shouldNotHaveReceived('warning');

        foreach (['cinco', '0', -1, '2.5'] as $noValido) {
            config(['cercanas.radio_maximo_metros' => $noValido]);
            $this->assertCount(3, $this->pedirComoUsuario(self::DIRECCION, self::PUNTO)->json('lavanderias'), (string) $noValido);
        }
        Log::shouldHaveReceived('warning')->times(4);
    }

    /**
     * Una plaza de prueba con una zona activa, el cuadrado de un grado con su esquina suroeste en (-120, 10), que
     * contiene el punto de la consulta.
     */
    private function plazaConZona(): Plaza
    {
        $plaza = $this->plazaDePrueba();
        $this->zonaDePrueba($plaza, 'Centro', $this->cuadrado(-120.0, 10.0));

        return $plaza;
    }

    /**
     * Una lavandería activa de la plaza a esos metros del punto, con ese rumbo en grados (90, al oriente; 270, al
     * poniente), calculada por PostGIS.
     *
     * @param  array{latitud: float, longitud: float}  $desde
     */
    private function lavanderiaA(Plaza $plaza, array $desde, int $metros, int $rumbo = 90): Lavanderia
    {
        $punto = DB::selectOne(
            'select ST_Y(p::geometry) as latitud, ST_X(p::geometry) as longitud
               from (select ST_Project(ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?::float8, radians(?)) as p) as proyectado',
            [$desde['longitud'], $desde['latitud'], $metros, $rumbo],
        );

        return Lavanderia::factory()->en($plaza, latitud: (float) $punto->latitud, longitud: (float) $punto->longitud)->create();
    }
}
