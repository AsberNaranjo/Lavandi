<?php

namespace Tests\Feature\Avisos;

use App\Avisos\CorreoDeRechazo;
use App\Models\EstadoPedido;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Avisos\Soporte\FcmSimulado;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\Estados\Soporte\EstadosDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * Cuando la lavandería rechaza un pedido pagado, su dueño recibe un aviso en el teléfono y un correo: que la lavandería
 * no pudo tomarlo, por qué, y que se le devuelve su pago (lectura provisional de DD-103; pago-E25). El rechazo no es uno
 * de los cuatro momentos del contrato (Módulo A #17) ni el quinto del A.4.3 (DD-011): es un aviso de excepción, en su
 * propia lista de config/avisos.php. Los textos son propuesta de EL PRESTADOR hasta que Nadir los apruebe (DD-106).
 *
 * Sin las credenciales de FCM ni el transporte de correo, los dos quedan en la bitácora (avisos-E02; ADR-0014): aquí FCM
 * está simulado y el correo se captura.
 *
 * Escenarios: avisos-E22 y avisos-E23 · Spec: openspec/changes/avisos/specs/avisos/spec.md · Tarea 6.1
 */
class AvisoDelRechazoTest extends TestCase
{
    use AgendaDePrueba;
    use EstadosDePrueba;
    use FcmSimulado;
    use LavanderiasDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;

    private const MOTIVO = 'Hoy no tenemos lugar para más ropa.';

    private Usuario $cuenta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedido();
        $this->simularFcm();
        $this->cuenta = $this->cuentaDeUsuario();
    }

    #[TestDox('avisos-E22: al rechazar la lavandería el pedido, su dueño recibe un aviso visible en Android y iPhone con el folio, de la lista de excepciones; no es un momento del contrato')]
    public function test_avisos_e22_el_rechazo_avisa_al_telefono(): void
    {
        $telefono = $this->telefonoDe($this->cuenta);
        $pedido = $this->pedidoConfirmadoDe($this->cuenta);

        $this->rechazarComoLaLavanderia($pedido, self::MOTIVO);

        $avisos = array_values(array_filter(
            $this->mensajesAlToken($telefono->token_fcm),
            fn (array $mensaje): bool => $mensaje['data']['estado'] === EstadoPedido::RECHAZADO,
        ));
        $this->assertCount(1, $avisos);
        $this->assertSame(['tipo' => 'cambio_de_estado', 'pedido' => $pedido->id_publico, 'estado' => EstadoPedido::RECHAZADO], $avisos[0]['data']);

        $titulo = config('avisos.excepciones.rechazado.titulo');
        $texto = str_replace(':folio', (string) $pedido->fresh()->folio, config('avisos.excepciones.rechazado.texto'));
        $this->assertStringContainsString((string) $pedido->fresh()->folio, $texto);
        $this->assertSame(['title' => $titulo, 'body' => $texto], $avisos[0]['android']['notification']);
        $this->assertSame(['title' => $titulo, 'body' => $texto], $avisos[0]['apns']['payload']['aps']['alert']);

        $this->assertArrayNotHasKey(EstadoPedido::RECHAZADO, config('avisos.momentos'));
    }

    #[TestDox('avisos-E23: al rechazar la lavandería el pedido, se pone en cola un correo a su dueño; aceptarlo no manda ninguno')]
    public function test_avisos_e23_el_rechazo_pone_en_cola_un_correo(): void
    {
        $aceptado = $this->pedidoConfirmadoDe($this->cuenta);
        $rechazado = $this->pedidoConfirmadoDe($this->cuenta);
        Mail::fake();

        $this->aceptarComoLaLavanderia($aceptado);
        Mail::assertNotQueued(CorreoDeRechazo::class);

        $this->rechazarComoLaLavanderia($rechazado, self::MOTIVO);

        Mail::assertQueued(CorreoDeRechazo::class, 1);
        Mail::assertQueued(
            CorreoDeRechazo::class,
            fn (CorreoDeRechazo $correo): bool => $correo->hasTo($this->cuenta->correo) && $correo->pedido->is($rechazado),
        );
    }

    #[TestDox('avisos-E23: el correo lleva el folio, la lavandería, el motivo y la devolución por la tarjeta; el nombre del producto sale de la configuración')]
    public function test_avisos_e23_el_correo_lleva_el_motivo_y_la_devolucion_a_la_tarjeta(): void
    {
        config(['app.name' => 'Producto de prueba']);
        $pedido = $this->pedidoConfirmadoDe($this->cuenta);
        $this->rechazarComoLaLavanderia($pedido, self::MOTIVO);
        $correo = $this->correoDe($pedido);

        // Se devuelve todo lo pagado: el precio estimado del pedido, que es su cobro (pago-E14; C-296).
        foreach ([$pedido->fresh()->folio, $this->lavanderia->nombre, self::MOTIVO, '$'.self::PRECIO_ESTIMADO_DE_PRUEBA, 'a la tarjeta con que pagaste', 'Producto de prueba'] as $dato) {
            $correo->assertSeeInHtml($dato, false);
            $correo->assertSeeInText($dato, false);
        }

        $correo->assertHasSubject("Producto de prueba: la lavandería no pudo tomar tu pedido {$pedido->fresh()->folio}");
    }

    #[TestDox('avisos-E23: si se pagó en efectivo en OXXO, el correo dice que la devolución la hace soporte; el motivo va escapado en el HTML')]
    public function test_avisos_e23_el_correo_del_efectivo_y_el_motivo_escapado(): void
    {
        $pedido = $this->pedidoConfirmadoDe($this->cuenta);
        Pago::query()->where('id_pedidos', $pedido->getKey())->update(['metodo' => Pago::EFECTIVO]);
        $this->rechazarComoLaLavanderia($pedido, 'Sin lugar <b>hoy</b>.');
        $correo = $this->correoDe($pedido);

        $correo->assertSeeInHtml('la hace soporte', false);
        $correo->assertSeeInText('la hace soporte', false);
        $correo->assertDontSeeInHtml('a la tarjeta con que pagaste', false);
        $correo->assertSeeInHtml('Sin lugar &lt;b&gt;hoy&lt;/b&gt;.', false);
        $correo->assertDontSeeInHtml('<b>hoy</b>', false);
    }

    /**
     * El correo del rechazo del pedido, armado como lo arma la cola.
     */
    private function correoDe(Pedido $pedido): CorreoDeRechazo
    {
        $pedido = $pedido->fresh();

        return new CorreoDeRechazo($pedido, $this->ultimoEventoDe($pedido));
    }
}
