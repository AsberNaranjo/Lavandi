<?php

namespace Tests\Feature\Agenda;

use App\Agenda\Agenda;
use App\Agenda\DiasDeAsueto;
use App\Agenda\ParametrosDeAgenda;
use App\Agenda\Plazo;
use App\Models\Lavanderia;
use App\Models\Plaza;
use App\Models\Rol;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * Los días de asueto de cada lavandería (C-310): un día de asueto la lavandería aparece cerrada por omisión, y puede
 * decidir con anticipación abrirlo. Los días se calculan con las fracciones I a VIII del artículo 74 de la Ley Federal
 * del Trabajo, la lectura provisional de DD-155 (NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3, Módulo A #7; :17:Módulo B
 * #6).
 *
 * Cada plaza dice en su configuración qué calendario usa: el de un país y los días que agregue, como la jornada electoral
 * (agenda-E18 a agenda-E20). Las plazas de estas pruebas usan el de México, salvo las de agenda-E19.
 *
 * El reloj se fija el martes 22 de diciembre de 2026, a mediodía en la plaza: el viernes 25 es Navidad.
 *
 * Escenarios: agenda-E07 y agenda-E13 a agenda-E20 · Spec:
 * openspec/changes/agenda-de-recoleccion/specs/agenda/spec.md
 */
class DiasDeAsuetoTest extends TestCase
{
    use AgendaDePrueba;
    use LavanderiasDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;

    private const NAVIDAD = '2026-12-25';

    private const NOCHEBUENA = '2026-12-24';

    private function elMartesAntesDeNavidad(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-22 12:00:00', self::ZONA_HORARIA));
    }

    /**
     * Una plaza con agenda y con el calendario de asuetos de México, más los días que se pasen.
     *
     * @param  list<array{fecha: string, nombre: string}>  $agregados
     */
    private function plazaDeMexico(array $agregados = [], string $nombre = 'Plaza de prueba 1'): Plaza
    {
        $plaza = $this->plazaConAgenda(nombre: $nombre, zonaHoraria: self::ZONA_HORARIA);
        $this->calendarioDeAsuetos($plaza, 'MX', $agregados);

        return $plaza;
    }

    /**
     * Una lavandería de una plaza con agenda, abierta todos los días de 9:00 a 13:00, con su cuenta de socio. Sin plaza,
     * una de México.
     */
    private function lavanderiaDeTodosLosDias(?Plaza $plaza = null): Lavanderia
    {
        return $this->lavanderiaConHorario(
            $plaza ?? $this->plazaDeMexico(),
            array_map(fn (int $dia): array => [$dia, '09:00', '13:00'], range(self::LUNES, self::DOMINGO)),
        );
    }

    private function socioDe(Lavanderia $lavanderia): Usuario
    {
        return Usuario::query()->findOrFail($lavanderia->id_usuarios);
    }

    private function asuetosDe(Usuario $cuenta, string $lavanderia): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($cuenta->createToken('app')->plainTextToken)
            ->getJson("/api/socio/lavanderias/{$lavanderia}/asuetos");
    }

    private function decidir(Usuario $cuenta, string $lavanderia, string $fecha, mixed $abre): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($cuenta->createToken('app')->plainTextToken)
            ->putJson("/api/socio/lavanderias/{$lavanderia}/asuetos/{$fecha}", ['abre' => $abre]);
    }

    #[TestDox('agenda-E13: los días de asueto de 2027 son los de las fracciones I a VIII del artículo 74, cada uno con su nombre')]
    public function test_agenda_e13_los_dias_de_asueto_de_2027(): void
    {
        $this->assertSame([
            '2027-01-01' => 'Año Nuevo',
            '2027-02-01' => 'Día de la Constitución',
            '2027-03-15' => 'Natalicio de Benito Juárez',
            '2027-05-01' => 'Día del Trabajo',
            '2027-09-16' => 'Día de la Independencia',
            '2027-11-15' => 'Día de la Revolución',
            '2027-12-25' => 'Navidad',
        ], (new DiasDeAsueto)->delAnio(2027));
    }

    #[TestDox('agenda-E13: el 1 de octubre entra cada seis años desde 2024, y no los demás años')]
    public function test_agenda_e13_el_1_de_octubre_cada_seis_anios(): void
    {
        $asuetos = new DiasDeAsueto;

        $this->assertSame('Transmisión del Poder Ejecutivo Federal', $asuetos->nombre('2030-10-01'));
        $this->assertSame('Transmisión del Poder Ejecutivo Federal', $asuetos->nombre('2036-10-01'));
        $this->assertNull($asuetos->nombre('2027-10-01'));
        $this->assertCount(8, $asuetos->delAnio(2030));
        $this->assertSame('Navidad', $asuetos->nombre(self::NAVIDAD));
        $this->assertNull($asuetos->nombre(self::NOCHEBUENA));
    }

    #[TestDox('agenda-E07: un día de asueto que la lavandería no abrió no ofrece ventanas y dice que es asueto, con su nombre')]
    public function test_agenda_e07_el_dia_de_asueto_no_ofrece_ventanas(): void
    {
        $this->elMartesAntesDeNavidad();
        $lavanderia = $this->lavanderiaDeTodosLosDias();

        $navidad = $this->pedirVentanas($lavanderia, self::NAVIDAD)->assertOk();
        $navidad->assertJsonPath('ventanas', []);
        $navidad->assertJsonPath('asueto', 'Navidad');
        $navidad->assertJsonPath('dia_sin_servicio', true);

        $nochebuena = $this->pedirVentanas($lavanderia, self::NOCHEBUENA)->assertOk();
        $this->assertSame(['09:00–10:00', '10:00–11:00', '11:00–12:00', '12:00–13:00'], $this->horasDe($nochebuena));
        $nochebuena->assertJsonPath('asueto', null);
        $nochebuena->assertJsonPath('dia_sin_servicio', false);
    }

    #[TestDox('agenda-E07: el servidor rechaza una ventana del día de asueto al crear el pedido, y dice por qué')]
    public function test_agenda_e07_el_servidor_rechaza_la_ventana_del_asueto(): void
    {
        $this->elMartesAntesDeNavidad();
        $lavanderia = $this->lavanderiaDeTodosLosDias();
        $inicio = CarbonImmutable::parse(self::NAVIDAD.' 10:00', self::ZONA_HORARIA);

        try {
            app(Agenda::class)->validar($lavanderia, $inicio->toIso8601String(), $inicio->addHour()->toIso8601String());
            $this->fail('La ventana del día de asueto no debió aceptarse.');
        } catch (ValidationException $error) {
            $this->assertSame(
                ['ventana' => ['Ese día es de asueto (Navidad) y la lavandería no abre. Elige otro día.']],
                $error->errors(),
            );
        }
    }

    #[TestDox('agenda-E07: la primera ventana de la búsqueda se salta el día de asueto')]
    public function test_agenda_e07_la_primera_ventana_se_salta_el_asueto(): void
    {
        $this->travelTo(CarbonImmutable::parse(self::NAVIDAD.' 07:00:00', self::ZONA_HORARIA));
        $plaza = $this->plazaDeMexico();
        $lavanderia = $this->lavanderiaDeTodosLosDias($plaza);

        $primera = app(Agenda::class)->primeraVentana($lavanderia, Plazo::deLaPlaza($plaza));

        $this->assertSame('2026-12-26 09:00', $primera?->inicio->setTimezone(self::ZONA_HORARIA)->format('Y-m-d H:i'));
    }

    #[TestDox('agenda-E14: la lavandería ve sus días de asueto de hoy en adelante, por un año, y que no abre')]
    public function test_agenda_e14_la_lavanderia_ve_sus_dias_de_asueto(): void
    {
        $this->elMartesAntesDeNavidad();
        $lavanderia = $this->lavanderiaDeTodosLosDias();

        $respuesta = $this->asuetosDe($this->socioDe($lavanderia), $lavanderia->id_publico)->assertOk();

        $respuesta->assertJsonPath('zona_horaria', self::ZONA_HORARIA);
        $this->assertSame([
            ['fecha' => '2026-12-25', 'nombre' => 'Navidad', 'abre' => false],
            ['fecha' => '2027-01-01', 'nombre' => 'Año Nuevo', 'abre' => false],
            ['fecha' => '2027-02-01', 'nombre' => 'Día de la Constitución', 'abre' => false],
            ['fecha' => '2027-03-15', 'nombre' => 'Natalicio de Benito Juárez', 'abre' => false],
            ['fecha' => '2027-05-01', 'nombre' => 'Día del Trabajo', 'abre' => false],
            ['fecha' => '2027-09-16', 'nombre' => 'Día de la Independencia', 'abre' => false],
            ['fecha' => '2027-11-15', 'nombre' => 'Día de la Revolución', 'abre' => false],
        ], $respuesta->json('asuetos'));
    }

    #[TestDox('agenda-E15: la lavandería abre un día de asueto y ese día ofrece sus ventanas de siempre; las demás siguen cerradas')]
    public function test_agenda_e15_la_lavanderia_abre_un_dia_de_asueto(): void
    {
        $this->elMartesAntesDeNavidad();
        $plaza = $this->plazaDeMexico();
        $lavanderia = $this->lavanderiaDeTodosLosDias($plaza);
        $otra = $this->lavanderiaDeTodosLosDias($plaza);
        $socio = $this->socioDe($lavanderia);

        $this->decidir($socio, $lavanderia->id_publico, self::NAVIDAD, true)
            ->assertOk()
            ->assertExactJson(['asueto' => ['fecha' => self::NAVIDAD, 'nombre' => 'Navidad', 'abre' => true]]);

        $abierta = $this->pedirVentanas($lavanderia, self::NAVIDAD)->assertOk();
        $this->assertSame(['09:00–10:00', '10:00–11:00', '11:00–12:00', '12:00–13:00'], $this->horasDe($abierta));
        $abierta->assertJsonPath('asueto', null);
        $this->assertDatabaseHas('lavanderia_asuetos_abiertos', [
            'id_lavanderias' => $lavanderia->getKey(),
            'id_plazas' => $plaza->getKey(),
            'fecha' => self::NAVIDAD,
        ]);

        $this->asuetosDe($socio, $lavanderia->id_publico)->assertOk()->assertJsonPath('asuetos.0.abre', true);

        // Abrir dos veces no duplica nada.
        $this->decidir($socio, $lavanderia->id_publico, self::NAVIDAD, true)->assertOk();
        $this->assertDatabaseCount('lavanderia_asuetos_abiertos', 1);

        $this->pedirVentanas($otra, self::NAVIDAD)->assertOk()->assertJsonPath('ventanas', [])->assertJsonPath('asueto', 'Navidad');
    }

    #[TestDox('agenda-E15: con el asueto abierto, la ventana de ese día se acepta y la búsqueda la encuentra')]
    public function test_agenda_e15_con_el_asueto_abierto_la_ventana_se_acepta(): void
    {
        $this->travelTo(CarbonImmutable::parse(self::NAVIDAD.' 07:00:00', self::ZONA_HORARIA));
        $plaza = $this->plazaDeMexico();
        $lavanderia = $this->lavanderiaDeTodosLosDias($plaza);
        $this->decidir($this->socioDe($lavanderia), $lavanderia->id_publico, self::NAVIDAD, true)->assertOk();
        $inicio = CarbonImmutable::parse(self::NAVIDAD.' 10:00', self::ZONA_HORARIA);

        $ventana = app(Agenda::class)->validar($lavanderia, $inicio->toIso8601String(), $inicio->addHour()->toIso8601String());
        $primera = app(Agenda::class)->primeraVentana($lavanderia->fresh(), Plazo::deLaPlaza($plaza));

        $this->assertTrue($ventana->inicio->eq($inicio));
        $this->assertSame('2026-12-25 09:00', $primera?->inicio->setTimezone(self::ZONA_HORARIA)->format('Y-m-d H:i'));
    }

    #[TestDox('agenda-E16: sin pedidos ese día, la lavandería vuelve a cerrar el asueto')]
    public function test_agenda_e16_la_lavanderia_vuelve_a_cerrar_el_asueto(): void
    {
        $this->elMartesAntesDeNavidad();
        $lavanderia = $this->lavanderiaDeTodosLosDias();
        $socio = $this->socioDe($lavanderia);
        $this->decidir($socio, $lavanderia->id_publico, self::NAVIDAD, true)->assertOk();

        $this->decidir($socio, $lavanderia->id_publico, self::NAVIDAD, false)
            ->assertOk()
            ->assertJsonPath('asueto.abre', false);

        $this->pedirVentanas($lavanderia, self::NAVIDAD)->assertOk()->assertJsonPath('ventanas', [])->assertJsonPath('asueto', 'Navidad');
        $this->assertDatabaseCount('lavanderia_asuetos_abiertos', 0);
    }

    #[TestDox('agenda-E16: con un pedido activo con recolección ese día, el servidor no cierra el asueto y dice cuántos son')]
    public function test_agenda_e16_con_pedidos_ese_dia_no_se_cierra(): void
    {
        $this->prepararPedido();
        $this->calendarioDeAsuetos($this->plaza);
        $this->elMartesAntesDeNavidad();
        $socio = $this->socioDe($this->lavanderia);
        $this->decidir($socio, $this->lavanderia->id_publico, self::NAVIDAD, true)->assertOk();

        $cuenta = $this->cuentaDeUsuario();
        $inicio = CarbonImmutable::parse(self::NAVIDAD.' 11:00', self::ZONA_HORARIA);
        $this->aceptarResumen($cuenta, $this->resumen($this->direccionDe($cuenta), datos: [
            'lavanderia' => $this->lavanderia->id_publico,
            'ventana' => ['inicio' => $inicio->toIso8601String(), 'fin' => $inicio->addHour()->toIso8601String()],
        ]))->assertCreated();

        $this->decidir($socio, $this->lavanderia->id_publico, self::NAVIDAD, false)
            ->assertStatus(409)
            ->assertJsonPath('pedidos', 1)
            ->assertJsonPath('message', 'No se puede cerrar: ya tienes 1 pedido con recolección ese día.');

        $this->assertDatabaseCount('lavanderia_asuetos_abiertos', 1);
    }

    #[TestDox('agenda-E17: no se abre un día que no es de asueto, ni uno que ya pasó, ni una fecha mal escrita')]
    public function test_agenda_e17_solo_dias_de_asueto_y_no_pasados(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-26 12:00:00', self::ZONA_HORARIA));
        $lavanderia = $this->lavanderiaDeTodosLosDias();
        $socio = $this->socioDe($lavanderia);

        $this->decidir($socio, $lavanderia->id_publico, '2026-12-28', true)
            ->assertUnprocessable()
            ->assertJsonPath('errors.fecha.0', 'Ese día no es de asueto.');
        $this->decidir($socio, $lavanderia->id_publico, self::NAVIDAD, true)
            ->assertUnprocessable()
            ->assertJsonPath('errors.fecha.0', 'Ese día ya pasó.');
        $this->decidir($socio, $lavanderia->id_publico, '2027-02-30', true)
            ->assertUnprocessable()
            ->assertJsonPath('errors.fecha.0', 'La fecha va como AAAA-MM-DD.');
        $this->decidir($socio, $lavanderia->id_publico, '2027-01-01', 'quizá')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('abre');

        $this->assertDatabaseCount('lavanderia_asuetos_abiertos', 0);
    }

    #[TestDox('agenda-E17: la lavandería de otra cuenta responde como si no existiera, y una cuenta sin el rol no entra')]
    public function test_agenda_e17_solo_sus_lavanderias(): void
    {
        $this->elMartesAntesDeNavidad();
        $plaza = $this->plazaDeMexico();
        $lavanderia = $this->lavanderiaDeTodosLosDias($plaza);
        $ajena = $this->lavanderiaDeTodosLosDias($plaza);
        $socio = $this->socioDe($lavanderia);

        $this->decidir($socio, $ajena->id_publico, self::NAVIDAD, true)
            ->assertNotFound()
            ->assertJsonPath('message', 'No existe la lavandería.');
        $this->asuetosDe($socio, $ajena->id_publico)->assertNotFound();
        $this->asuetosDe($socio, 'no-es-un-ulid')->assertNotFound();

        $usuario = Usuario::factory()->conRol(Rol::USUARIO)->create();
        $this->decidir($usuario, $lavanderia->id_publico, self::NAVIDAD, true)->assertForbidden();

        $this->assertDatabaseCount('lavanderia_asuetos_abiertos', 0);
    }

    #[TestDox('agenda-E18: la plaza agrega la jornada electoral y ese día es de asueto con su nombre; en otra plaza es normal')]
    public function test_agenda_e18_la_plaza_agrega_la_jornada_electoral(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-06-01 12:00:00', self::ZONA_HORARIA));
        $conEleccion = $this->lavanderiaDeTodosLosDias(
            $this->plazaDeMexico([['fecha' => '2027-06-06', 'nombre' => 'Jornada electoral']]),
        );
        $sinEleccion = $this->lavanderiaDeTodosLosDias($this->plazaDeMexico(nombre: 'Plaza de prueba 2'));

        $this->pedirVentanas($conEleccion, '2027-06-06')->assertOk()
            ->assertJsonPath('ventanas', [])
            ->assertJsonPath('asueto', 'Jornada electoral');
        $this->assertSame(
            ['fecha' => '2027-06-06', 'nombre' => 'Jornada electoral', 'abre' => false],
            $this->asuetosDe($this->socioDe($conEleccion), $conEleccion->id_publico)->assertOk()->json('asuetos.0'),
        );
        $this->pedirVentanas($sinEleccion, '2027-06-06')->assertOk()->assertJsonPath('asueto', null);
        $this->assertCount(4, $this->pedirVentanas($sinEleccion, '2027-06-06')->json('ventanas'));

        $this->decidir($this->socioDe($conEleccion), $conEleccion->id_publico, '2027-06-06', true)
            ->assertOk()
            ->assertJsonPath('asueto.nombre', 'Jornada electoral');
        $this->assertCount(4, $this->pedirVentanas($conEleccion, '2027-06-06')->json('ventanas'));
    }

    #[TestDox('agenda-E19: una plaza sin calendario de asuetos ofrece el 25 de diciembre como cualquier día')]
    public function test_agenda_e19_una_plaza_sin_calendario_no_tiene_asuetos(): void
    {
        $this->elMartesAntesDeNavidad();
        $lavanderia = $this->lavanderiaDeTodosLosDias($this->plazaConAgenda(zonaHoraria: self::ZONA_HORARIA));

        $navidad = $this->pedirVentanas($lavanderia, self::NAVIDAD)->assertOk();

        $navidad->assertJsonPath('asueto', null);
        $this->assertCount(4, $navidad->json('ventanas'));
        $this->asuetosDe($this->socioDe($lavanderia), $lavanderia->id_publico)->assertOk()->assertJsonPath('asuetos', []);
        $this->decidir($this->socioDe($lavanderia), $lavanderia->id_publico, self::NAVIDAD, true)
            ->assertUnprocessable()
            ->assertJsonPath('errors.fecha.0', 'Ese día no es de asueto.');
    }

    #[TestDox('agenda-E19: un calendario sin país solo tiene los días que la plaza agrega')]
    public function test_agenda_e19_sin_pais_solo_los_dias_agregados(): void
    {
        $this->elMartesAntesDeNavidad();
        $plaza = $this->plazaConAgenda(zonaHoraria: self::ZONA_HORARIA);
        $this->calendarioDeAsuetos($plaza, null, [['fecha' => '2026-12-24', 'nombre' => 'Día de prueba']]);
        $lavanderia = $this->lavanderiaDeTodosLosDias($plaza);

        $this->pedirVentanas($lavanderia, self::NOCHEBUENA)->assertOk()->assertJsonPath('asueto', 'Día de prueba');
        $this->pedirVentanas($lavanderia, self::NAVIDAD)->assertOk()->assertJsonPath('asueto', null);
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function calendariosQueNoSeGuardan(): array
    {
        return [
            'un país que no existe' => [['pais' => 'XX', 'agregados' => []], 'valor.pais'],
            'sin país' => [['agregados' => []], 'valor.pais'],
            'una fecha que no existe' => [['pais' => 'MX', 'agregados' => [['fecha' => '2027-02-30', 'nombre' => 'X']]], 'valor.agregados.0.fecha'],
            'un día sin nombre' => [['pais' => 'MX', 'agregados' => [['fecha' => '2027-06-06']]], 'valor.agregados.0.nombre'],
            'una propiedad de más' => [['pais' => 'MX', 'agregados' => [], 'otra' => 1], 'valor'],
        ];
    }

    #[TestDox('agenda-E20: el calendario de la plaza se valida al guardarlo')]
    #[DataProvider('calendariosQueNoSeGuardan')]
    public function test_agenda_e20_el_calendario_se_valida_al_guardarlo(mixed $valor, string $campo): void
    {
        $plaza = $this->plazaConAgenda(zonaHoraria: self::ZONA_HORARIA);

        try {
            $plaza->parametros()->create([
                'clave' => ParametrosDeAgenda::CALENDARIO_DE_ASUETOS,
                'valor' => $valor,
                'vigente_desde' => '2026-01-01 00:00:00+00',
            ]);
            $this->fail('El calendario no debió guardarse.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey($campo, $error->errors());
        }

        $this->assertSame(0, $plaza->parametros()->where('clave', ParametrosDeAgenda::CALENDARIO_DE_ASUETOS)->count());
    }
}
