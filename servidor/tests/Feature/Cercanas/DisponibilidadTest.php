<?php

namespace Tests\Feature\Cercanas;

use App\Models\Lavanderia;
use App\Models\Plaza;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * El filtro de disponibilidad de la consulta de cercanas (NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3, Módulo A #4,
 * "Filtros por distancia, calificación y disponibilidad"; cercanas-E19).
 *
 * Lectura provisional de DD-083, recomendación de Claude; la DD sigue abierta: una lavandería está disponible si la
 * agenda le ofrece al menos una hora de recolección que la persona podría elegir ahora (App\Agenda\Agenda), en el plazo
 * de su plaza (la anticipación mínima y los días hacia adelante de parametros_plaza) y, si config/cercanas.php trae un
 * horizonte en horas, que empiece dentro de él. El cupo por hora (DD-099) no existe todavía: toda hora ofrecida está
 * libre.
 *
 * El reloj se fija el martes 1 de diciembre de 2026 a las 12:00 UTC, las 6:00 en la Ciudad de México. Cada plaza lleva
 * su agenda de prueba y una zona que contiene el punto de la consulta y a sus lavanderías (cercanas-E08, C-293).
 *
 * Escenarios: cercanas-E19, con cercanas-E18 · Spec: openspec/changes/lavanderias-cercanas/specs/cercanas/spec.md
 */
class DisponibilidadTest extends TestCase
{
    use AgendaDePrueba;
    use LavanderiasDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;

    private const DIRECCION = '/api/lavanderias/cercanas';

    private const PUNTO = ['latitud' => 10.5, 'longitud' => -119.5];

    private const MARTES = 2;

    private const VIERNES = 5;

    protected function setUp(): void
    {
        parent::setUp();

        // El martes 1 de diciembre de 2026, a las 6:00 en la Ciudad de México.
        $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00:00', 'UTC'));
    }

    #[TestDox('cercanas-E19: con el filtro de disponibilidad, el servidor devuelve solo las lavanderías a las que la agenda les ofrece una hora de recolección en el plazo de la plaza')]
    public function test_cercanas_e19_con_el_filtro_devuelve_solo_las_que_tienen_una_hora_libre_en_el_plazo(): void
    {
        // Hoy y tres días más: del martes 1 al viernes 4.
        $plaza = $this->plazaConAgendaYZona(diasHaciaAdelante: 3);
        $hoy = $this->lavanderiaConHorario($plaza, [[self::MARTES, '09:00', '13:00']]);
        $elViernes = $this->lavanderiaConHorario($plaza, [[self::VIERNES, '09:00', '11:00']]);
        $sinHorario = Lavanderia::factory()->en($plaza)->create();
        // Hoy ya cerró, y el martes siguiente cae fuera del plazo.
        $yaCerroHoy = $this->lavanderiaConHorario($plaza, [[self::MARTES, '01:00', '05:00']]);
        // El sábado 5 cae fuera del plazo.
        $fueraDelPlazo = $this->lavanderiaConHorario($plaza, [[self::SABADO, '09:00', '13:00']]);

        $respuesta = $this->buscar(['disponible' => 1])->assertOk();

        $this->assertEqualsCanonicalizing([$hoy->id_publico, $elViernes->id_publico], $this->idsDe($respuesta));
        $respuesta->assertJsonPath('en_zona_de_servicio', true);

        // Sin el filtro, o con el filtro apagado, salen las cinco.
        $todas = [$hoy, $elViernes, $sinHorario, $yaCerroHoy, $fueraDelPlazo];
        $this->assertCount(count($todas), $this->idsDe($this->buscar()));
        $this->assertCount(count($todas), $this->idsDe($this->buscar(['disponible' => 0])));
    }

    #[TestDox('cercanas-E19: una hora que la anticipación mínima de la plaza ya no deja agendar no hace disponible a la lavandería')]
    public function test_cercanas_e19_la_anticipacion_minima_cuenta_como_en_la_agenda(): void
    {
        // Solo hoy, con cuatro horas de anticipación: se agenda desde las 10:00.
        $plaza = $this->plazaConAgendaYZona(anticipacionMinutos: 240, diasHaciaAdelante: 0);
        $muyPronto = $this->lavanderiaConHorario($plaza, [[self::MARTES, '08:00', '10:00']]);
        $aTiempo = $this->lavanderiaConHorario($plaza, [[self::MARTES, '08:00', '12:00']]);

        $this->assertSame([$aTiempo->id_publico], $this->idsDe($this->buscar(['disponible' => 1])));
        $this->assertNotContains($muyPronto->id_publico, $this->idsDe($this->buscar(['disponible' => 1])));
    }

    #[TestDox('cercanas-E19: con un horizonte de 24 horas en la configuración, solo cuenta una hora que empieza dentro de él')]
    public function test_cercanas_e19_el_horizonte_en_horas_de_la_configuracion_acota_el_plazo(): void
    {
        $plaza = $this->plazaConAgendaYZona(diasHaciaAdelante: 7);
        $hoy = $this->lavanderiaConHorario($plaza, [[self::MARTES, '09:00', '13:00']]);
        $elViernes = $this->lavanderiaConHorario($plaza, [[self::VIERNES, '09:00', '11:00']]);

        config(['cercanas.disponibilidad_horas' => 24]);
        $this->assertSame([$hoy->id_publico], $this->idsDe($this->buscar(['disponible' => 1])));

        // Sin horizonte, rige el plazo de la agenda: hoy y siete días más.
        config(['cercanas.disponibilidad_horas' => null]);
        $this->assertEqualsCanonicalizing(
            [$hoy->id_publico, $elViernes->id_publico],
            $this->idsDe($this->buscar(['disponible' => 1])),
        );

        // Un valor que no es un entero de 1 en adelante no se aplica.
        config(['cercanas.disponibilidad_horas' => 'mucho']);
        $this->assertCount(2, $this->idsDe($this->buscar(['disponible' => 1])));
    }

    #[TestDox('cercanas-E19: en una plaza sin su agenda configurada ninguna lavandería está disponible, y la consulta responde sin error')]
    public function test_cercanas_e19_sin_agenda_configurada_ninguna_esta_disponible(): void
    {
        $plaza = $this->plazaDePrueba();
        $this->zonaDePrueba($plaza, 'Centro', $this->cuadrado(-120.0, 10.0));
        $this->lavanderiaConHorario($plaza, [[self::MARTES, '09:00', '13:00']]);

        $respuesta = $this->buscar(['disponible' => 1])->assertOk();

        $this->assertSame([], $respuesta->json('lavanderias'));
        $respuesta->assertJsonPath('en_zona_de_servicio', true);
        $this->assertCount(1, $this->idsDe($this->buscar()));
    }

    #[TestDox('cercanas-E18 y cercanas-E19: la disponibilidad se combina con la distancia y la calificación')]
    public function test_cercanas_e18_y_e19_la_disponibilidad_se_combina_con_los_otros_filtros(): void
    {
        $plaza = $this->plazaConAgendaYZona(diasHaciaAdelante: 3);
        $todo = $this->disponibleA($plaza, 1000);
        $lejos = $this->disponibleA($plaza, 6000);
        $malCalificada = $this->disponibleA($plaza, 2000);
        $sinHorario = $this->lavanderiaA($plaza, 1500);
        foreach ([$todo, $lejos, $sinHorario] as $lavanderia) {
            $this->calificar($lavanderia, [5, 4]);
        }
        $this->calificar($malCalificada, [2, 3]);

        $filtros = ['disponible' => 1, 'distancia_maxima_metros' => 3000, 'calificacion_minima' => 4];

        $this->assertSame([$todo->id_publico], $this->idsDe($this->buscar($filtros)));
        // Cada uno de los otros dos, con la disponibilidad.
        $this->assertEqualsCanonicalizing(
            [$todo->id_publico, $malCalificada->id_publico],
            $this->idsDe($this->buscar(['disponible' => 1, 'distancia_maxima_metros' => 3000])),
        );
        $this->assertEqualsCanonicalizing(
            [$todo->id_publico, $lejos->id_publico],
            $this->idsDe($this->buscar(['disponible' => 1, 'calificacion_minima' => 4])),
        );
    }

    #[TestDox('cercanas-E19: un valor del filtro que no es sí o no se rechaza: la consulta dice qué está mal')]
    public function test_cercanas_e19_un_valor_del_filtro_que_no_es_si_o_no_se_rechaza(): void
    {
        $this->lavanderiaConHorario($this->plazaConAgendaYZona(), [[self::MARTES, '09:00', '13:00']]);

        foreach (['quizas', 2, -1] as $valor) {
            $this->buscar(['disponible' => $valor])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['disponible' => 'El filtro de disponibilidad va como 1 (sí) o 0 (no).'])
                ->assertJsonMissingPath('lavanderias');
        }

        foreach (['1', 'true', '0', 'false'] as $valor) {
            $this->buscar(['disponible' => $valor])->assertOk();
        }
    }

    /**
     * Una plaza de prueba con su agenda y una zona activa, el cuadrado de un grado con su esquina suroeste en (-120, 10),
     * que contiene el punto de la consulta y los puntos a 1, 2, 3 y 6 km al oriente.
     */
    private function plazaConAgendaYZona(int $anticipacionMinutos = 0, int $diasHaciaAdelante = 7): Plaza
    {
        $plaza = $this->plazaConAgenda(anticipacionMinutos: $anticipacionMinutos, diasHaciaAdelante: $diasHaciaAdelante);
        $this->zonaDePrueba($plaza, 'Centro', $this->cuadrado(-120.0, 10.0));

        return $plaza;
    }

    /**
     * Una lavandería a esa distancia al oriente del punto, con horario hoy de 9:00 a 13:00.
     */
    private function disponibleA(Plaza $plaza, int $metros): Lavanderia
    {
        $lavanderia = $this->lavanderiaA($plaza, $metros);
        $lavanderia->horarios()->create(['dia_semana' => self::MARTES, 'hora_inicio' => '09:00', 'hora_fin' => '13:00']);

        return $lavanderia;
    }

    /**
     * Una lavandería activa a esa distancia del punto de la consulta, al oriente, calculada por PostGIS.
     */
    private function lavanderiaA(Plaza $plaza, int $metros): Lavanderia
    {
        $punto = DB::selectOne(
            'select ST_Y(p::geometry) as latitud, ST_X(p::geometry) as longitud
               from (select ST_Project(ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?::float8, radians(90)) as p) as proyectado',
            [self::PUNTO['longitud'], self::PUNTO['latitud'], $metros],
        );

        return Lavanderia::factory()->en($plaza, latitud: (float) $punto->latitud, longitud: (float) $punto->longitud)->create();
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    private function buscar(array $filtros = []): TestResponse
    {
        return $this->pedirComoUsuario(self::DIRECCION, [...self::PUNTO, ...$filtros]);
    }

    /**
     * @return list<string>
     */
    private function idsDe(TestResponse $respuesta): array
    {
        return array_column($respuesta->json('lavanderias') ?? [], 'id_publico');
    }
}
