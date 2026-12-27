<?php

namespace Tests\Feature\Repartidor;

use App\Avisos\MandarAvisoDeAsignacion;
use App\Avisos\MensajeDeAsignacion;
use App\Models\Dispositivo;
use App\Models\PedidoAsignacion;
use App\Models\Repartidor;
use App\Models\Rol;
use App\Models\Usuario;
use App\Repartidores\AsignacionDeRepartidor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Avisos\Soporte\FcmSimulado;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\Estados\Soporte\EstadosDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\Feature\Repartidor\Soporte\RepartidorDePrueba;
use Tests\TestCase;

/**
 * El aviso al teléfono del repartidor cuando se le asigna un pedido (repartidor-E14; avisos-E20; ADR-0008), con el mismo
 * servicio de avisos del usuario: Firebase Cloud Messaging directo, simulado en las pruebas (FcmSimulado). Es la lectura
 * provisional de DD-054, la recomendación de Claude; la DD sigue abierta. El repartidor registra su teléfono por la misma
 * ruta que el usuario, POST /api/dispositivos.
 *
 * Escenarios: repartidor-E14 y avisos-E20 · Spec: openspec/changes/repartidor/specs/repartidor/spec.md · Tarea 3.6
 */
class AvisoDeAsignacionTest extends TestCase
{
    use AgendaDePrueba;
    use EstadosDePrueba;
    use FcmSimulado;
    use LavanderiasDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;
    use RepartidorDePrueba;

    private Usuario $administracion;

    private Repartidor $repartidor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedido();
        $this->administracion = Usuario::factory()->conRol(Rol::ADMINISTRACION)->create();
        $this->repartidor = $this->repartidorActivo();
    }

    #[TestDox('repartidor-E14: el repartidor registra su teléfono con su sesión, por la ruta de los avisos')]
    public function test_repartidor_e14_el_repartidor_registra_su_telefono(): void
    {
        $this->comoRepartidor($this->repartidor)
            ->postJson('/api/dispositivos', ['token_fcm' => 'token-del-repartidor', 'plataforma' => Dispositivo::ANDROID])
            ->assertNoContent();

        $this->assertSame($this->repartidor->id_usuarios, Dispositivo::query()->where('token_fcm', 'token-del-repartidor')->sole()->id_usuarios);
    }

    #[TestDox('repartidor-E14 y avisos-E20: al asignarle un pedido, el teléfono del repartidor recibe un aviso con el folio, y el del usuario no; asignarlo otra vez no manda otro')]
    public function test_repartidor_e14_el_repartidor_recibe_el_aviso_del_pedido_asignado(): void
    {
        $this->simularFcm();
        $usuario = $this->cuentaDeUsuario();
        $pedido = $this->pedidoConfirmadoDe($usuario);
        $suyo = $this->telefonoDe($this->repartidor->cuenta);
        $delUsuario = $this->telefonoDe($usuario);

        app(AsignacionDeRepartidor::class)->asignar($pedido, $this->repartidor, $this->administracion);
        app(AsignacionDeRepartidor::class)->asignar($pedido, $this->repartidor, $this->administracion);

        $mensajes = $this->mensajesAlToken($suyo->token_fcm);
        $this->assertCount(1, $mensajes);
        $this->assertSame(['tipo' => MensajeDeAsignacion::PEDIDO_ASIGNADO, 'pedido' => $pedido->id_publico], $mensajes[0]['data']);
        $this->assertSame('Pedido asignado', $mensajes[0]['android']['notification']['title']);
        $this->assertStringContainsString($pedido->folio, $mensajes[0]['android']['notification']['body']);
        $this->assertSame($mensajes[0]['android']['notification']['body'], $mensajes[0]['apns']['payload']['aps']['alert']['body']);
        $this->assertSame([], $this->mensajesAlToken($delUsuario->token_fcm));
    }

    #[TestDox('repartidor-E14 y avisos-E02: sin la cuenta de servicio de Firebase, la asignación se guarda, nada sale a la red y el fallo queda en la bitácora')]
    public function test_repartidor_e14_sin_credenciales_la_asignacion_se_guarda_y_el_fallo_queda_en_la_bitacora(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        config(['avisos.fcm.credenciales' => null]);
        $this->telefonoDe($this->repartidor->cuenta);
        $pedido = $this->pedidoConfirmadoDe($this->cuentaDeUsuario());
        Log::spy();

        $oferta = app(AsignacionDeRepartidor::class)->asignar($pedido, $this->repartidor, $this->administracion);

        $this->assertSame(PedidoAsignacion::OFRECIDO, $oferta->fresh()->estado);
        Http::assertNothingSent();
        Log::shouldHaveReceived('warning')
            ->withArgs(fn (string $mensaje, array $contexto): bool => $mensaje === 'El aviso del pedido asignado no salió por Firebase Cloud Messaging.'
                && $contexto['pedido'] === $pedido->id_publico
                && ! array_key_exists('token', $contexto))
            ->once();
    }

    #[TestDox('repartidor-E14: si la oferta ya se retiró o el repartidor ya no opera cuando el envío corre en la cola, no se manda nada')]
    public function test_repartidor_e14_una_oferta_retirada_no_se_avisa(): void
    {
        $this->simularFcm();
        $telefono = $this->telefonoDe($this->repartidor->cuenta);
        $pedido = $this->pedidoConfirmadoDe($this->cuentaDeUsuario());
        // Sin teléfonos de otros: la asignación no manda nada todavía.
        $telefono->delete();
        $oferta = app(AsignacionDeRepartidor::class)->asignar($pedido, $this->repartidor, $this->administracion);
        $telefono = $this->telefonoDe($this->repartidor->cuenta);

        // La retira la asignación a otro repartidor antes de que corra el envío.
        app(AsignacionDeRepartidor::class)->asignar($pedido, $this->repartidorActivo(), $this->administracion);
        app()->call([new MandarAvisoDeAsignacion($oferta->fresh(), $telefono->getKey()), 'handle']);

        // Una oferta abierta de un repartidor que suspendieron, tampoco.
        $otro = $this->repartidorActivo();
        $deOtro = app(AsignacionDeRepartidor::class)->asignar($this->pedidoConfirmadoDe($this->cuentaDeUsuario()), $otro, $this->administracion);
        $suTelefono = $this->telefonoDe($otro->cuenta);
        $otro->forceFill(['estado' => Repartidor::SUSPENDIDO])->save();
        app()->call([new MandarAvisoDeAsignacion($deOtro->fresh(), $suTelefono->getKey()), 'handle']);

        $this->assertSame([], $this->mensajesAlToken($telefono->token_fcm));
        $this->assertSame([], $this->mensajesAlToken($suTelefono->token_fcm));
    }
}
