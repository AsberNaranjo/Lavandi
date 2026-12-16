<?php

namespace Tests\Feature\AdministracionEnLaApp;

use App\Models\Pedido;
use App\Models\PedidoAsignacion;
use App\Models\Repartidor;
use App\Repartidores\AsignacionDeRepartidor;
use App\Repartidores\RepartidorElegido;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\AdministracionEnLaApp\Soporte\ContratosDeLaApp;
use Tests\Feature\AdministracionEnLaApp\Soporte\SesionesDeLaApp;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\Estados\Soporte\EstadosDePrueba;
use Tests\Feature\PedidosLavanderia\Soporte\PedidosDeLaLavanderiaDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * La asignación desde el monitoreo en la API de la administración: GET /api/administracion/monitoreo/{id_publico}/
 * repartidores y POST /api/administracion/monitoreo/{id_publico}/asignacion (NSV-2026-001-v8.pdf:18:ANEXO A, Sección
 * A.3, Módulo C #2; :19, Módulo D #4; C-260). Lo que hace la operación lo prueba tests/Feature/Repartidor/
 * AsignacionTest.php; aquí, que las dos rutas solo las abre la administración con su token (administracion-app-E06 y
 * E07) y sus contratos con la app (administracion-app-E11; movil/__tests__/administracion/contratos.test.ts).
 *
 * Escenarios: repartidor-E38 a E40 y E44, administracion-app-E06, E07 y E11 · Spec: openspec/changes/repartidor/specs/
 * repartidor/spec.md · Tarea 3.3
 */
class AsignacionDelMonitoreoTest extends TestCase
{
    use AgendaDePrueba;
    use ContratosDeLaApp;
    use EstadosDePrueba;
    use LavanderiasDePrueba;
    use PedidosDeLaLavanderiaDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;
    use SesionesDeLaApp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedido();
    }

    #[TestDox('administracion-app-E06 y E07: las rutas de la asignación del monitoreo responden 403 sin datos a las cuentas de usuario, lavandería y repartidor y a un token sin la habilidad, y 401 sin sesión o con el token vencido; nada cambia')]
    public function test_administracion_app_e06_y_e07_solo_la_administracion_asigna_desde_el_monitoreo(): void
    {
        $pedido = $this->pedidoConfirmadoDe($this->cuentaDeUsuario());
        $repartidor = Repartidor::factory()->en($this->plaza)->create();

        $this->assertSoloEntraLaAdministracion('GET', "/api/administracion/monitoreo/{$pedido->id_publico}/repartidores");
        $this->assertSoloEntraLaAdministracion(
            'POST',
            "/api/administracion/monitoreo/{$pedido->id_publico}/asignacion",
            ['repartidor' => $repartidor->id_publico],
        );
        $this->assertSame(0, PedidoAsignacion::query()->count());
    }

    #[TestDox('administracion-app-E11: los contratos de la asignación con la app: la lista de repartidores, la asignación, el repartidor que no se puede asignar (422), el pedido que ya no se asigna (409) y el que no existe (404)')]
    public function test_administracion_app_e11_los_contratos_de_la_asignacion(): void
    {
        $administracion = $this->cuentaDeAdministracion();
        $token = $this->tokenDeLaApp($administracion);
        $pedido = $this->pedidoConfirmadoDe($this->cuentaDeUsuario());
        $deLaLavanderia = Repartidor::factory()->deLaLavanderia($this->lavanderia)->create();
        $sinLavanderia = Repartidor::factory()->en($this->plaza)->create();

        // El pedido ya lo rechazó un repartidor, con su motivo: "repartidor" lleva objeto y texto en el contrato.
        app(AsignacionDeRepartidor::class)->asignar($pedido, $sinLavanderia, $administracion);
        $this->comoRepartidorConToken($sinLavanderia)
            ->postJson("/api/repartidor/pedidos/{$pedido->id_publico}/rechazar", ['motivo' => 'No llego a esa hora.'])
            ->assertOk();

        $this->assertCumpleSuContrato(
            'monitoreo.repartidores',
            'GET /api/administracion/monitoreo/{pedido}/repartidores',
            $this->llamarConToken($token, 'GET', "/api/administracion/monitoreo/{$pedido->id_publico}/repartidores"),
        );
        $this->assertCumpleSuContrato(
            'monitoreo.asignacion',
            'POST /api/administracion/monitoreo/{pedido}/asignacion',
            $this->asignar($token, $pedido, $deLaLavanderia->id_publico),
        );
        $this->assertCumpleSuContrato(
            'monitoreo.asignacion-invalida',
            'POST /api/administracion/monitoreo/{pedido}/asignacion',
            $this->asignar($token, $pedido, '01jd8x6m3v2c9q4w5e7r8t0zzz'),
            422,
        );

        $rechazado = $this->pedidoConfirmadoDe($this->cuentaDeUsuario());
        $this->rechazarComoLaLavanderia($rechazado);
        $yaNo = $this->asignar($token, $rechazado, $deLaLavanderia->id_publico);
        $this->assertCumpleSuContrato('monitoreo.asignacion-ya-no-se-puede', 'POST /api/administracion/monitoreo/{pedido}/asignacion', $yaNo, 409);
        $this->assertSame(['message' => AsignacionDeRepartidor::NO_SE_ASIGNA], $yaNo->json());

        $this->assertCumpleSuContrato(
            'monitoreo.repartidores-no-existe',
            'GET /api/administracion/monitoreo/{pedido}/repartidores',
            $this->llamarConToken($token, 'GET', '/api/administracion/monitoreo/01jd8x6m3v2c9q4w5e7r8t0zzz/repartidores'),
            404,
        );

        $this->assertSame(
            [RepartidorElegido::NO_SE_PUEDE],
            $this->asignar($token, $pedido, 'no-es-ulid')->json('errors.repartidor'),
        );
    }

    #[TestDox('repartidor-E44 y repartidor-E40: el pedido de la asignación dice si está para reasignar, como la lista del monitoreo: el que se le ofreció a un repartidor que luego se suspendió sale marcado, y al reasignarlo a uno que opera deja de estarlo')]
    public function test_repartidor_e44_la_asignacion_dice_si_el_pedido_esta_para_reasignar(): void
    {
        $administracion = $this->cuentaDeAdministracion();
        $token = $this->tokenDeLaApp($administracion);
        $pedido = $this->pedidoConfirmadoDe($this->cuentaDeUsuario());
        $suspendido = Repartidor::factory()->en($this->plaza)->create();
        $otro = Repartidor::factory()->en($this->plaza)->create();
        app(AsignacionDeRepartidor::class)->asignar($pedido, $suspendido, $administracion);
        $suspendido->forceFill(['estado' => Repartidor::SUSPENDIDO])->save();

        $this->llamarConToken($token, 'GET', '/api/administracion/monitoreo')
            ->assertOk()
            ->assertJsonPath('pedidos.0.id_publico', $pedido->id_publico)
            ->assertJsonPath('pedidos.0.para_reasignar', true);
        $this->llamarConToken($token, 'GET', "/api/administracion/monitoreo/{$pedido->id_publico}/repartidores")
            ->assertOk()
            ->assertJsonPath('pedido.para_reasignar', true)
            ->assertJsonPath('repartidores.0.id_publico', $otro->id_publico)
            ->assertJsonCount(1, 'repartidores');

        $this->asignar($token, $pedido, $otro->id_publico)
            ->assertOk()
            ->assertJsonPath('pedido.repartidor.id_publico', $otro->id_publico)
            ->assertJsonPath('pedido.para_reasignar', false);
    }

    private function asignar(string $token, Pedido $pedido, string $repartidor): TestResponse
    {
        return $this->llamarConToken($token, 'POST', "/api/administracion/monitoreo/{$pedido->id_publico}/asignacion", ['repartidor' => $repartidor]);
    }

    private function comoRepartidorConToken(Repartidor $repartidor): static
    {
        $this->app['auth']->forgetGuards();
        $this->withoutToken();

        return $this->withToken($repartidor->cuenta->createToken('app')->plainTextToken);
    }
}
