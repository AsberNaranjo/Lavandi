<?php

namespace Tests\Feature\AdministracionEnLaApp;

use App\Cobro\ReembolsoDelCobro;
use App\Http\Controllers\Api\Administracion\ReembolsosController;
use App\Models\Pago;
use App\Models\Reembolso;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\AdministracionEnLaApp\Soporte\ContratosDeLaApp;
use Tests\Feature\AdministracionEnLaApp\Soporte\SesionesDeLaApp;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\Pago\Soporte\CobrosDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * Los reembolsos que la pasarela no hizo, en la API de la administración (pago-E27; tarea 6.4 de
 * openspec/changes/pago/tasks.md): la lista de los que esperan (el efectivo de OXXO, los que se quedaron sin respuesta y
 * los que la pasarela rechazó), resolverlos a mano con una nota y reintentar los que se quedaron sin respuesta. Cada
 * respuesta tiene su contrato con la app (ContratosDeLaApp).
 *
 * Escenarios: pago-E24, pago-E26 y pago-E27 · Spec: openspec/changes/pago/specs/pago/spec.md · Tarea 6.4
 */
class ReembolsosPendientesTest extends TestCase
{
    use AgendaDePrueba;
    use CobrosDePrueba;
    use ContratosDeLaApp;
    use LavanderiasDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;
    use SesionesDeLaApp;

    private const REEMBOLSOS = '/api/administracion/reembolsos';

    private const NOTA = 'Transferencia SPEI de prueba, folio 123.';

    private Usuario $administracion;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedido();
        $this->administracion = $this->cuentaDeAdministracion();
    }

    #[TestDox('pago-E24 y pago-E27: la administración ve los reembolsos que esperan, del más antiguo al más nuevo, con su razón (efectivo, sin respuesta o fallido), monto, método, motivo, folio y plaza; no ve los que la pasarela hizo o está haciendo, ni los ya resueltos')]
    public function test_pago_e27_la_lista_de_los_que_esperan(): void
    {
        $efectivo = $this->reembolso(Pago::EFECTIVO);
        $sinRespuesta = $this->reembolso(Pago::TARJETA);
        $fallido = $this->reembolso(Pago::TARJETA, ['estado' => Reembolso::FALLIDO, 'id_pasarela_reembolso' => 're_fallido']);
        $this->reembolso(Pago::TARJETA, ['estado' => Reembolso::REEMBOLSADO, 'id_pasarela_reembolso' => 're_hecho', 'reembolsado_en' => now()]);
        $this->reembolso(Pago::TARJETA, ['id_pasarela_reembolso' => 're_en_proceso']);
        app(ReembolsoDelCobro::class)->resolver($this->reembolso(Pago::EFECTIVO), $this->administracion, self::NOTA);

        $respuesta = $this->comoAdministracion('GET', self::REEMBOLSOS)->assertOk();

        $this->assertSame(
            [[$efectivo->id_publico, 'efectivo'], [$sinRespuesta->id_publico, 'sin_respuesta'], [$fallido->id_publico, 'fallido']],
            array_map(fn (array $fila): array => [$fila['id_publico'], $fila['razon']], $respuesta->json('reembolsos')),
        );
        $respuesta->assertJsonPath('reembolsos.0', [
            'id_publico' => $efectivo->id_publico,
            'estado' => Reembolso::PENDIENTE,
            'razon' => Reembolso::POR_EFECTIVO,
            'monto' => self::MONTO_DE_PRUEBA,
            'metodo' => Pago::EFECTIVO,
            'motivo' => 'Prueba.',
            'creado_en' => '2026-12-03T15:30:00Z',
            'resuelto_en' => null,
            'nota' => null,
            'pedido' => ['id_publico' => $efectivo->pago->pedido->id_publico, 'folio' => $efectivo->pago->pedido->folio],
            'plaza' => ['nombre' => $this->plaza->nombre],
        ]);
        $this->assertStringNotContainsString('re_fallido', (string) $respuesta->getContent());

        $this->assertCumpleSuContrato('reembolsos.lista', 'GET /api/administracion/reembolsos', $respuesta);
    }

    #[TestDox('pago-E27: sin reembolsos que atender, la lista llega vacía')]
    public function test_pago_e27_la_lista_vacia(): void
    {
        $this->assertCumpleSuContrato(
            'reembolsos.lista-vacia',
            'GET /api/administracion/reembolsos',
            $this->comoAdministracion('GET', self::REEMBOLSOS)->assertExactJson(['reembolsos' => []]),
        );
    }

    #[TestDox('pago-E27: la administración resuelve a mano el reembolso del efectivo con una nota: queda reembolsado, con su hora, su cuenta y la nota, sale de la lista y el usuario ve su devolución hecha')]
    public function test_pago_e27_resolver_con_nota(): void
    {
        $reembolso = $this->reembolso(Pago::EFECTIVO);

        $respuesta = $this->comoAdministracion('POST', $this->resolucion($reembolso), ['nota' => '  '.self::NOTA.'  '])
            ->assertOk()
            ->assertJsonPath('reembolso.estado', Reembolso::REEMBOLSADO)
            ->assertJsonPath('reembolso.razon', null)
            ->assertJsonPath('reembolso.resuelto_en', '2026-12-03T15:30:00Z')
            ->assertJsonPath('reembolso.nota', self::NOTA);
        $this->assertCumpleSuContrato('reembolsos.resolucion', 'POST /api/administracion/reembolsos/{reembolso}/resolucion', $respuesta);

        $resuelto = $reembolso->fresh();
        $this->assertSame($this->administracion->getKey(), $resuelto->id_usuarios);
        $this->assertSame('2026-12-03T15:30:00Z', $resuelto->reembolsado_en->toIso8601ZuluString());
        $this->comoAdministracion('GET', self::REEMBOLSOS)->assertExactJson(['reembolsos' => []]);

        $this->app['auth']->forgetGuards();
        $this->withToken($resuelto->pago->pedido->usuario->createToken('app')->plainTextToken)
            ->getJson("/api/pedidos/{$resuelto->pago->pedido->id_publico}")
            ->assertJsonPath('pedido.reembolso.estado', Reembolso::REEMBOLSADO)
            ->assertJsonPath('pedido.reembolso.metodo', Pago::EFECTIVO);
    }

    #[TestDox('pago-E27: sin nota, o con una de más de 1000 caracteres, no se resuelve: 422 con el error en la nota, y el reembolso no cambia')]
    public function test_pago_e27_sin_nota_no_se_resuelve(): void
    {
        $reembolso = $this->reembolso(Pago::EFECTIVO);

        $respuesta = $this->comoAdministracion('POST', $this->resolucion($reembolso), ['nota' => '   '])
            ->assertUnprocessable()
            ->assertJsonPath('errors.nota.0', ReembolsosController::SIN_NOTA);
        $this->assertCumpleSuContrato('reembolsos.resolucion-invalida', 'POST /api/administracion/reembolsos/{reembolso}/resolucion', $respuesta, 422);

        $this->comoAdministracion('POST', $this->resolucion($reembolso), ['nota' => str_repeat('a', ReembolsosController::NOTA_MAXIMA + 1)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('nota');

        $this->assertSame(Reembolso::PENDIENTE, $reembolso->fresh()->estado);
        $this->assertNull($reembolso->fresh()->resuelto_en);
    }

    #[TestDox('pago-E27: un reembolso que ya no espera (resuelto, o que la pasarela hizo) no se resuelve otra vez: 409, y no cambia')]
    public function test_pago_e27_lo_ya_atendido_no_se_resuelve(): void
    {
        $resuelto = $this->reembolso(Pago::EFECTIVO);
        $this->comoAdministracion('POST', $this->resolucion($resuelto), ['nota' => self::NOTA])->assertOk();
        $hecho = $this->reembolso(Pago::TARJETA, ['estado' => Reembolso::REEMBOLSADO, 'id_pasarela_reembolso' => 're_hecho', 'reembolsado_en' => now()]);

        $respuesta = $this->comoAdministracion('POST', $this->resolucion($resuelto), ['nota' => 'Otra nota.'])
            ->assertConflict()
            ->assertExactJson(['message' => 'Este reembolso ya no está por atender.']);
        $this->assertCumpleSuContrato('reembolsos.ya-atendido', 'POST /api/administracion/reembolsos/{reembolso}/resolucion', $respuesta, 409);
        $this->comoAdministracion('POST', $this->resolucion($hecho), ['nota' => self::NOTA])->assertConflict();

        $this->assertSame(self::NOTA, $resuelto->fresh()->nota);
        $this->assertNull($hecho->fresh()->resuelto_en);
    }

    #[TestDox('pago-E26 y pago-E27: el que se quedó sin respuesta se reintenta en la pasarela con su llave y queda reembolsado; el del efectivo y el fallido no se reintentan: 409')]
    public function test_pago_e26_reintentar_el_que_se_quedo_sin_respuesta(): void
    {
        $sinRespuesta = $this->reembolso(Pago::TARJETA);
        $efectivo = $this->reembolso(Pago::EFECTIVO);
        $fallido = $this->reembolso(Pago::TARJETA, ['estado' => Reembolso::FALLIDO, 'id_pasarela_reembolso' => 're_fallido']);

        $respuesta = $this->comoAdministracion('POST', $this->reintento($sinRespuesta))
            ->assertOk()
            ->assertJsonPath('reembolso.estado', Reembolso::REEMBOLSADO)
            ->assertJsonPath('reembolso.razon', null);
        $this->assertCumpleSuContrato('reembolsos.reintento', 'POST /api/administracion/reembolsos/{reembolso}/reintento', $respuesta);
        $this->assertCount(1, $this->peticionesDeReembolso());

        foreach ([$efectivo, $fallido] as $noSeReintenta) {
            $no = $this->comoAdministracion('POST', $this->reintento($noSeReintenta))
                ->assertConflict()
                ->assertExactJson(['message' => 'Este reembolso no se puede reintentar en la pasarela.']);
        }
        $this->assertCumpleSuContrato('reembolsos.reintento-no-se-puede', 'POST /api/administracion/reembolsos/{reembolso}/reintento', $no, 409);
        $this->assertCount(1, $this->peticionesDeReembolso());
        $this->assertSame(Reembolso::PENDIENTE, $efectivo->fresh()->estado);
    }

    #[TestDox('pago-E27: un reembolso que no existe o un valor que no es ULID responden 404 sin datos, en las dos operaciones')]
    public function test_pago_e27_el_que_no_existe(): void
    {
        foreach (['01jd8x6m3v2c9q4w5e7r8t0y1u', 'no-es-un-ulid'] as $id) {
            $respuesta = $this->comoAdministracion('POST', self::REEMBOLSOS."/{$id}/resolucion", ['nota' => self::NOTA])
                ->assertNotFound()
                ->assertExactJson(['message' => 'No existe el reembolso.']);
            $this->comoAdministracion('POST', self::REEMBOLSOS."/{$id}/reintento")->assertNotFound();
        }

        $this->assertCumpleSuContrato('reembolsos.no-existe', 'POST /api/administracion/reembolsos/{reembolso}/resolucion', $respuesta, 404);
    }

    #[TestDox('pago-E27: solo la administración ve, resuelve y reintenta: los demás roles reciben 403, sin sesión 401, y nada cambia')]
    public function test_pago_e27_solo_la_administracion(): void
    {
        $reembolso = $this->reembolso(Pago::EFECTIVO);

        $this->assertSoloEntraLaAdministracion('GET', self::REEMBOLSOS);
        $this->assertSoloEntraLaAdministracion('POST', $this->resolucion($reembolso), ['nota' => self::NOTA]);
        $this->assertSoloEntraLaAdministracion('POST', $this->reintento($reembolso));
    }

    /**
     * Un reembolso pendiente, sin referencia, de todo lo pagado de un cobro pagado con ese método, con las columnas que se
     * pasan encima.
     *
     * @param  array<string, mixed>  $datos
     */
    private function reembolso(string $metodo, array $datos = []): Reembolso
    {
        $cobro = $this->cobroPagadoCon($metodo);
        $reembolso = DB::transaction(fn (): ?Reembolso => app(ReembolsoDelCobro::class)->registrarTodoLoPagado($cobro, 'Prueba.'));
        $reembolso->forceFill($datos)->save();

        return $reembolso->fresh();
    }

    private function resolucion(Reembolso $reembolso): string
    {
        return self::REEMBOLSOS."/{$reembolso->id_publico}/resolucion";
    }

    private function reintento(Reembolso $reembolso): string
    {
        return self::REEMBOLSOS."/{$reembolso->id_publico}/reintento";
    }

    /**
     * @param  array<string, mixed>  $cuerpo
     */
    private function comoAdministracion(string $metodo, string $url, array $cuerpo = []): TestResponse
    {
        return $this->llamarConToken($this->tokenDeLaApp($this->administracion), $metodo, $url, $cuerpo);
    }
}
