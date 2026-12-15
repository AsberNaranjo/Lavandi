<?php

namespace Tests\Feature\Direcciones;

use App\Models\Direccion;
use App\Models\Lavanderia;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * Las direcciones que la persona ya usó o guardó y no son favoritas, "Usadas antes": salen del servidor, así que no se
 * pierden al cerrar y abrir la app (C-297, `acta-2026-12-13-cuentas-de-google-y-stripe.md`, en la rama
 * `reporte-cliente/lavandi`; NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3, Módulo A #8).
 *
 * GET /api/direcciones/usadas-antes, con sesión y por el componente de autorización. Con la lavandería del pedido, cada
 * una dice si sirve para ella con la regla de la recogida y la entrega (direcciones-E11 y E12).
 *
 * La plaza de prepararPedido() tiene su zona en el cuadrado de un grado con esquina suroeste en (-120, 10); la plaza de
 * prueba B, la suya en (-118, 10). Todo es ficticio, en el océano Pacífico.
 *
 * Escenarios: direcciones-E30 y direcciones-E31 · Spec: openspec/changes/direcciones/specs/direcciones/spec.md ·
 * Tarea 8.1
 */
class UsadasAntesTest extends TestCase
{
    use AgendaDePrueba;
    use LavanderiasDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;

    private const USADAS_ANTES = '/api/direcciones/usadas-antes';

    private Usuario $cuenta;

    protected function setUp(): void
    {
        parent::setUp();

        // Ninguna prueba sale a la red: elegir una dirección guardada no consulta ningún servicio de mapas.
        Http::preventStrayRequests();

        $this->prepararPedido();
        $this->cuenta = $this->cuentaDeUsuario();
    }

    #[TestDox('direcciones-E30: las que no son favoritas salen en "Usadas antes", con su punto guardado; las favoritas no, y la lista de favoritas no cambia')]
    public function test_direcciones_e30_las_que_no_son_favoritas_salen_en_usadas_antes_y_las_favoritas_no(): void
    {
        $this->direccionDe($this->cuenta, ['alias' => 'Casa', 'es_favorita' => true]);
        $deUnaVez = $this->direccionDe($this->cuenta, ['calle' => 'Calle de una vez', 'referencias' => null]);

        $this->usadasAntes()->assertOk()->assertExactJson([
            'direcciones' => [[
                'id_publico' => $deUnaVez->id_publico,
                'alias' => null,
                'es_favorita' => false,
                'calle' => 'Calle de una vez',
                'numero_exterior' => '123',
                'numero_interior' => '4',
                'colonia' => 'Colonia de prueba',
                'codigo_postal' => '00000',
                'municipio' => 'Municipio de prueba',
                'estado' => 'Estado de prueba',
                'referencias' => null,
                'latitud' => 10.5,
                'longitud' => -119.5,
            ]],
        ]);

        // direcciones-E08 no cambia: la que no es favorita no entra a la lista de favoritas.
        $this->comoLaCuenta()->getJson('/api/direcciones/favoritas')
            ->assertOk()
            ->assertJsonCount(1, 'direcciones')
            ->assertJsonPath('direcciones.0.alias', 'Casa');
    }

    #[TestDox('direcciones-E30: salen las más recientes primero; la que usó un pedido cuenta desde ese pedido')]
    public function test_direcciones_e30_salen_las_mas_recientes_primero_y_la_usada_en_un_pedido_cuenta_desde_el_pedido(): void
    {
        $vieja = $this->guardadaEl('2026-12-01 10:00', ['calle' => 'Calle vieja']);
        $media = $this->guardadaEl('2026-12-02 10:00', ['calle' => 'Calle media']);
        $nueva = $this->guardadaEl('2026-12-02 12:00', ['calle' => 'Calle nueva']);

        $this->assertSame(
            [$nueva->id_publico, $media->id_publico, $vieja->id_publico],
            $this->idsDe($this->usadasAntes()->assertOk()),
        );

        // La vieja se usa hoy en un pedido: pasa primero.
        $this->elJuevesALas('09:30:00');
        $this->aceptarResumen($this->cuenta, $this->resumen($vieja))->assertCreated();

        $this->assertSame(
            [$vieja->id_publico, $nueva->id_publico, $media->id_publico],
            $this->idsDe($this->usadasAntes()->assertOk()),
        );
    }

    #[TestDox('direcciones-E30: salen hasta el límite configurado, las más recientes')]
    public function test_direcciones_e30_salen_hasta_el_limite_configurado(): void
    {
        config(['direcciones.usadas_antes.limite' => 2]);
        $this->guardadaEl('2026-12-01 10:00', ['calle' => 'Calle 1']);
        $segunda = $this->guardadaEl('2026-12-01 11:00', ['calle' => 'Calle 2']);
        $tercera = $this->guardadaEl('2026-12-01 12:00', ['calle' => 'Calle 3']);

        $this->assertSame([$tercera->id_publico, $segunda->id_publico], $this->idsDe($this->usadasAntes()->assertOk()));
    }

    #[TestDox('direcciones-E30: un límite configurado que no es un entero de 1 en adelante no deja la lista vacía')]
    public function test_direcciones_e30_un_limite_que_no_sirve_usa_el_de_omision(): void
    {
        config(['direcciones.usadas_antes.limite' => 'cero']);
        $guardada = $this->direccionDe($this->cuenta);

        $this->assertSame([$guardada->id_publico], $this->idsDe($this->usadasAntes()->assertOk()));
    }

    #[TestDox('direcciones-E30 y direcciones-E14: sin las borradas ni las de otra cuenta')]
    public function test_direcciones_e30_sin_las_borradas_ni_las_de_otra_cuenta(): void
    {
        $queda = $this->direccionDe($this->cuenta, ['calle' => 'Calle que queda']);
        $this->direccionDe($this->cuenta, ['calle' => 'Calle borrada'])->delete();
        $this->direccionDe($this->cuentaDeUsuario(), ['calle' => 'Calle de otra cuenta']);

        $respuesta = $this->usadasAntes()->assertOk();

        $this->assertSame([$queda->id_publico], $this->idsDe($respuesta));
        $respuesta->assertDontSee('Calle borrada')->assertDontSee('Calle de otra cuenta');
    }

    #[TestDox('direcciones-E30: la misma dirección guardada dos veces sale una vez, la más reciente')]
    public function test_direcciones_e30_la_misma_direccion_guardada_dos_veces_sale_una_vez(): void
    {
        $this->guardadaEl('2026-12-01 10:00');
        $otra = $this->guardadaEl('2026-12-01 11:00', ['calle' => 'Otra calle']);
        $deNuevo = $this->guardadaEl('2026-12-01 12:00');
        // Las mismas señas en otro punto, a más de 11 m, son otra dirección: como dos pines en la misma colonia.
        $otroPunto = $this->guardadaEl('2026-12-01 13:00', ['ubicacion' => ['latitud' => 10.6, 'longitud' => -119.5]]);

        $this->assertSame(
            [$otroPunto->id_publico, $deNuevo->id_publico, $otra->id_publico],
            $this->idsDe($this->usadasAntes()->assertOk()),
        );
    }

    #[TestDox('direcciones-E31: con la lavandería, la de su plaza sirve, y la de otra plaza y la de fuera de toda zona salen con su motivo')]
    public function test_direcciones_e31_con_la_lavanderia_cada_una_dice_si_sirve(): void
    {
        $plazaB = $this->plazaDePrueba('Plaza de prueba B');
        $this->zonaDePrueba($plazaB, 'Zona de prueba B', $this->cuadrado(oeste: -118.0, sur: 10.0));
        $fuera = $this->guardadaEl('2026-12-01 10:00', [
            'calle' => 'Calle fuera de toda zona',
            'id_plazas' => null,
            'ubicacion' => ['latitud' => 0.5, 'longitud' => -100.5],
        ]);
        $deOtraPlaza = $this->guardadaEl('2026-12-01 11:00', [
            'calle' => 'Calle de la plaza B',
            'id_plazas' => $plazaB->getKey(),
            'ubicacion' => ['latitud' => 10.5, 'longitud' => -117.5],
        ]);
        $sirve = $this->guardadaEl('2026-12-01 12:00', ['calle' => 'Calle de la plaza del pedido']);

        $respuesta = $this->usadasAntes($this->lavanderia)->assertOk();

        $this->assertSame(
            [
                $sirve->id_publico => null,
                $deOtraPlaza->id_publico => 'fuera_de_la_plaza_de_la_lavanderia',
                $fuera->id_publico => 'fuera_de_la_zona_de_servicio',
            ],
            collect($respuesta->json('direcciones'))->pluck('motivo_de_rechazo', 'id_publico')->all(),
        );

        // Sin la lavandería, no hay contra qué comparar: no traen el motivo.
        foreach ($this->usadasAntes()->assertOk()->json('direcciones') as $direccion) {
            $this->assertArrayNotHasKey('motivo_de_rechazo', $direccion);
        }
    }

    #[TestDox('direcciones-E31: la marca es la misma regla con que el servidor valida la recogida y la entrega')]
    public function test_direcciones_e31_la_marca_es_la_misma_regla_que_la_validacion(): void
    {
        $plazaB = $this->plazaDePrueba('Plaza de prueba B');
        $this->zonaDePrueba($plazaB, 'Zona de prueba B', $this->cuadrado(oeste: -118.0, sur: 10.0));
        $deOtraPlaza = $this->direccionDe($this->cuenta, [
            'id_plazas' => $plazaB->getKey(),
            'ubicacion' => ['latitud' => 10.5, 'longitud' => -117.5],
        ]);

        $this->usadasAntes($this->lavanderia)
            ->assertOk()
            ->assertJsonPath('direcciones.0.motivo_de_rechazo', 'fuera_de_la_plaza_de_la_lavanderia');
        $this->comoLaCuenta()->postJson('/api/direcciones/recogida-y-entrega', [
            'lavanderia' => $this->lavanderia->id_publico,
            'recogida' => $deOtraPlaza->id_publico,
        ])->assertUnprocessable()->assertJsonPath('motivos.recogida', 'fuera_de_la_plaza_de_la_lavanderia');
    }

    #[TestDox('direcciones-E31: una lavandería que el usuario no ve responde 404, como en la recogida y la entrega')]
    public function test_direcciones_e31_una_lavanderia_que_el_usuario_no_ve_responde_404(): void
    {
        $this->direccionDe($this->cuenta);
        $suspendida = Lavanderia::factory()->en($this->plaza)->suspendida()->create();

        foreach ([$suspendida->id_publico, '01jd8x6m3v2c9q4w5e7r8t0y1z', 'no-es-un-ulid'] as $lavanderia) {
            $this->comoLaCuenta()->getJson(self::USADAS_ANTES.'?lavanderia='.$lavanderia)
                ->assertNotFound()
                ->assertExactJson(['message' => 'No existe la lavandería.']);
        }
    }

    #[TestDox('direcciones-E30: sin sesión responde 401')]
    public function test_direcciones_e30_sin_sesion_responde_401(): void
    {
        $this->getJson(self::USADAS_ANTES)->assertUnauthorized();
    }

    /**
     * Una dirección de la cuenta que no es favorita, guardada en ese momento de la plaza. Deja el reloj ahí.
     *
     * @param  array<string, mixed>  $datos
     */
    private function guardadaEl(string $momento, array $datos = []): Direccion
    {
        $this->travelTo(CarbonImmutable::parse($momento, self::ZONA_HORARIA));

        return $this->direccionDe($this->cuenta, $datos);
    }

    private function usadasAntes(?Lavanderia $lavanderia = null): TestResponse
    {
        $parametros = $lavanderia === null ? '' : '?lavanderia='.$lavanderia->id_publico;

        return $this->comoLaCuenta()->getJson(self::USADAS_ANTES.$parametros);
    }

    /**
     * Las peticiones que siguen van con la sesión de la cuenta. Olvida la cuenta de la petición anterior
     * (forgetGuards), como dos peticiones reales al servidor.
     */
    private function comoLaCuenta(): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->cuenta->createToken('app')->plainTextToken);
    }

    /**
     * @return list<string>
     */
    private function idsDe(TestResponse $respuesta): array
    {
        return array_column($respuesta->json('direcciones'), 'id_publico');
    }
}
