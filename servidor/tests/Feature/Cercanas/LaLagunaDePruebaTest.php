<?php

namespace Tests\Feature\Cercanas;

use App\Agenda\ParametrosDeAgenda;
use App\Models\Direccion;
use App\Models\Lavanderia;
use App\Models\Pedido;
use App\Models\Plaza;
use App\Models\Rol;
use App\Models\Usuario;
use App\Plazas\ResolucionDePunto;
use App\Repartidores\TarifaPorEntrega;
use Carbon\CarbonImmutable;
use Database\Seeders\LavanderiasDePruebaSeeder;
use Database\Seeders\PlazasDePruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Direcciones\Soporte\CatalogoDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\TestCase;

/**
 * La siembra de prueba de La Laguna (C-293): la plaza de prueba La Laguna, con una zona que envuelve las manchas
 * urbanas de Torreón y Matamoros, en Coahuila, y de Gómez Palacio y Lerdo, en Durango, y cuatro lavanderías de prueba
 * activas, dos en Torreón, una en Gómez Palacio y una en Matamoros. Desde La Laguna la consulta de cercanas ve solo
 * esas cuatro, y desde Durango solo las de Durango: cada punto ve las de la plaza de su zona (cercanas-E08). Las de La
 * Laguna tienen ventanas y aceptan un pedido, como las de Durango. En producción no se siembra nada de esto
 * (cercanas-E22, en DatosDePruebaTest).
 *
 * Los puntos de cada ciudad son los de su lugar en OpenStreetMap (consultado el 2026-12-14). Son puntos de prueba, no
 * domicilios.
 *
 * Escenarios: cercanas-E08, cercanas-E23 y cercanas-E25 · Spec:
 * openspec/changes/lavanderias-cercanas/specs/cercanas/spec.md
 */
class LaLagunaDePruebaTest extends TestCase
{
    use AgendaDePrueba;
    use LavanderiasDePrueba;
    use RefreshDatabase;

    private const DIRECCION = '/api/lavanderias/cercanas';

    private const PLAZA = 'Plaza de prueba La Laguna';

    /** El lugar de cada ciudad en OpenStreetMap. */
    private const TORREON = ['latitud' => 25.5427, 'longitud' => -103.4105];

    private const GOMEZ_PALACIO = ['latitud' => 25.5732, 'longitud' => -103.4948];

    private const LERDO = ['latitud' => 25.5366, 'longitud' => -103.5252];

    private const MATAMOROS = ['latitud' => 25.5293, 'longitud' => -103.2320];

    /** El centro de la ciudad de Durango, el punto de la guía para correr la app en local. */
    private const DURANGO = ['latitud' => 24.0277, 'longitud' => -104.6532];

    private const DE_LA_LAGUNA = [
        'Lavandería de prueba Gómez Palacio',
        'Lavandería de prueba Matamoros',
        'Lavandería de prueba Torreón Centro',
        'Lavandería de prueba Torreón Oriente',
    ];

    private const DE_DURANGO = [
        'Lavandería de prueba Durango Centro',
        'Lavandería de prueba Durango Norte',
        'Lavandería de prueba Durango Sur',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([PlazasDePruebaSeeder::class, LavanderiasDePruebaSeeder::class]);
    }

    #[TestDox('cercanas-E25: el sembrado deja la plaza de prueba La Laguna activa, con su zona, en la hora de Monterrey y con la agenda de prueba, y su zona cubre Torreón, Gómez Palacio, Lerdo y Matamoros')]
    public function test_cercanas_e25_el_sembrado_deja_la_plaza_de_prueba_la_laguna(): void
    {
        $plaza = Plaza::query()->where('nombre', self::PLAZA)->with(['zonas', 'parametros'])->sole();

        $this->assertTrue($plaza->activa);
        $this->assertSame('America/Monterrey', $plaza->zona_horaria);
        $this->assertSame(['Zona de prueba La Laguna'], $plaza->zonas->where('activa', true)->pluck('nombre')->all());
        $this->assertEqualsCanonicalizing(
            [ParametrosDeAgenda::ANTICIPACION_MINIMA, ParametrosDeAgenda::DIAS_HACIA_ADELANTE, ParametrosDeAgenda::CALENDARIO_DE_ASUETOS, TarifaPorEntrega::CLAVE],
            $plaza->parametros->pluck('clave')->all(),
        );

        $resolucion = app(ResolucionDePunto::class);
        foreach ([self::TORREON, self::GOMEZ_PALACIO, self::LERDO, self::MATAMOROS] as $punto) {
            $this->assertTrue(
                $resolucion->resolver($punto['latitud'], $punto['longitud'])?->plaza->is($plaza),
                json_encode($punto, JSON_THROW_ON_ERROR),
            );
        }
        // Durango sigue en su plaza de prueba.
        $this->assertSame(
            'Plaza de prueba Durango',
            $resolucion->resolver(self::DURANGO['latitud'], self::DURANGO['longitud'])?->plaza->nombre,
        );
    }

    #[TestDox('cercanas-E25: cada lavandería de prueba de La Laguna está activa en su plaza, con servicios por kilo, el horario de prueba y calificaciones o ninguna')]
    public function test_cercanas_e25_cada_lavanderia_de_la_laguna_esta_lista_para_la_app(): void
    {
        $lavanderias = Lavanderia::query()
            ->whereIn('nombre', self::DE_LA_LAGUNA)
            ->with(['plaza', 'servicios', 'horarios'])
            ->withCount(['calificaciones', 'fotos'])
            ->get();

        $this->assertCount(4, $lavanderias);
        foreach ($lavanderias as $lavanderia) {
            $this->assertSame(Lavanderia::ACTIVA, $lavanderia->estado, $lavanderia->nombre);
            $this->assertSame(self::PLAZA, $lavanderia->plaza->nombre, $lavanderia->nombre);
            $this->assertNotEmpty($lavanderia->servicios->where('activo', true), $lavanderia->nombre);
            $this->assertSame([1, 2, 3, 4, 5, 6], $lavanderia->horarios->pluck('dia_semana')->unique()->sort()->values()->all());
            $this->assertSame(3, $lavanderia->fotos_count, $lavanderia->nombre);
        }

        // Una sin calificaciones, para ver la tarjeta sin promedio desde La Laguna.
        $this->assertSame(
            ['Lavandería de prueba Matamoros'],
            $lavanderias->where('calificaciones_count', 0)->pluck('nombre')->all(),
        );
    }

    #[TestDox('cercanas-E08: desde Torreón, Gómez Palacio, Lerdo o Matamoros la consulta ve solo las cuatro de La Laguna, de la más cercana a la más lejana, y ninguna de Durango')]
    public function test_cercanas_e08_desde_la_laguna_se_ven_solo_las_de_la_laguna(): void
    {
        $masCercana = [
            'Torreón' => [self::TORREON, 'Lavandería de prueba Torreón Oriente'],
            'Gómez Palacio' => [self::GOMEZ_PALACIO, 'Lavandería de prueba Gómez Palacio'],
            'Lerdo' => [self::LERDO, 'Lavandería de prueba Gómez Palacio'],
            'Matamoros' => [self::MATAMOROS, 'Lavandería de prueba Matamoros'],
        ];

        foreach ($masCercana as $ciudad => [$punto, $primera]) {
            $respuesta = $this->pedirComoUsuario(self::DIRECCION, $punto)->assertOk();
            $lavanderias = $respuesta->json('lavanderias');

            $this->assertEqualsCanonicalizing(self::DE_LA_LAGUNA, array_column($lavanderias, 'nombre'), $ciudad);
            $this->assertSame($primera, $lavanderias[0]['nombre'], $ciudad);
            $distancias = array_column($lavanderias, 'distancia_metros');
            $ordenadas = $distancias;
            sort($ordenadas);
            $this->assertSame($ordenadas, $distancias, $ciudad);
            // Todas en la zona metropolitana: ninguna a más de 30 km, ni la de Durango a 212.9 km de C-293.
            $this->assertLessThan(30000, max($distancias), $ciudad);
            $respuesta->assertJsonPath('en_zona_de_servicio', true);
        }
    }

    #[TestDox('cercanas-E08: desde Durango la consulta ve solo las tres de Durango, ninguna de La Laguna')]
    public function test_cercanas_e08_desde_durango_se_ven_solo_las_de_durango(): void
    {
        $respuesta = $this->pedirComoUsuario(self::DIRECCION, self::DURANGO)->assertOk();

        $this->assertEqualsCanonicalizing(self::DE_DURANGO, array_column($respuesta->json('lavanderias'), 'nombre'));
        $respuesta->assertJsonPath('en_zona_de_servicio', true);
    }

    #[TestDox('cercanas-E23: con la siembra, un punto fuera de las zonas de prueba, como Monterrey o Cuencamé, entre Durango y La Laguna, no ve ninguna y queda fuera de zona')]
    public function test_cercanas_e23_fuera_de_las_zonas_de_prueba_no_se_ve_ninguna(): void
    {
        foreach ([['latitud' => 25.6866, 'longitud' => -100.3161], ['latitud' => 24.8710, 'longitud' => -103.6979]] as $punto) {
            $respuesta = $this->pedirComoUsuario(self::DIRECCION, $punto)->assertOk();

            $this->assertSame(['lavanderias' => [], 'en_zona_de_servicio' => false], $respuesta->json());
        }
    }

    #[TestDox('cercanas-E25: una lavandería de prueba de La Laguna ofrece sus ventanas en la hora de la plaza y acepta un pedido desde una dirección de Torreón')]
    public function test_cercanas_e25_una_lavanderia_de_la_laguna_ofrece_ventanas_y_acepta_un_pedido(): void
    {
        // El jueves de prueba a las 09:30 en la hora de la plaza: con la agenda de prueba, 2 horas de anticipación.
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:30:00', 'America/Monterrey'));
        $lavanderia = Lavanderia::query()->where('nombre', 'Lavandería de prueba Torreón Oriente')->with('plaza')->sole();

        $ventanas = $this->pedirVentanas($lavanderia, '2026-12-03')->assertOk();
        // Las de antes de las 11:30 ya no se ofrecen.
        $this->assertSame(
            ['12:00–13:00', '13:00–14:00', '16:00–17:00', '17:00–18:00', '18:00–19:00'],
            $this->horasDe($ventanas),
        );

        $cuenta = Usuario::factory()->conRol(Rol::USUARIO)->create();
        $casa = Direccion::create([
            'id_usuarios' => $cuenta->getKey(),
            'id_plazas' => $lavanderia->id_plazas,
            'calle' => 'Calle de prueba',
            'numero_exterior' => '1',
            'colonia' => 'Colonia de prueba',
            'codigo_postal' => '27000',
            'id_municipios' => CatalogoDePrueba::municipio(CatalogoDePrueba::TORREON, 'Torreón', 'Coahuila de Zaragoza')->getKey(),
            'ubicacion' => ['latitud' => 25.5440, 'longitud' => -103.4300],
        ]);
        $ventana = $ventanas->json('ventanas.0');

        $this->app['auth']->forgetGuards();
        $this->withToken($cuenta->createToken('app')->plainTextToken)->postJson('/api/pedidos', [
            'lavanderia' => $lavanderia->id_publico,
            'servicio' => 'estandar',
            // Lo que lleva: kilos de otras prendas, que pide el pedido desde C-296 y C-298.
            'kilos' => 5,
            'ventana' => ['inicio' => $ventana['inicio'], 'fin' => $ventana['fin']],
            'recogida' => $casa->id_publico,
        ])->assertCreated();

        $pedido = Pedido::sole();
        $this->assertSame($lavanderia->getKey(), $pedido->id_lavanderias);
        $this->assertSame($lavanderia->id_plazas, $pedido->id_plazas);
    }
}
