<?php

namespace Tests\Feature\Avisos;

use App\Models\EstadoPedido;
use App\Models\EventoPasarela;
use App\Models\Evidencia;
use App\Models\Pago;
use Illuminate\Contracts\Filesystem\Filesystem as Disco;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Avisos\Soporte\FcmSimulado;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\Estados\Soporte\EstadosDePrueba;
use Tests\Feature\Pago\Soporte\CobrosDePrueba;
use Tests\Feature\PedidosLavanderia\Soporte\PedidosDeLaLavanderiaDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\DiscoLocalDeFotos;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * Un oyente que falla después del commit no tumba la petición (auditoria-ub-mode-2026-12-09.md, hallazgos I3 e I7;
 * avisos-E02 y confirmacion-E11): los avisos al teléfono y los correos cuelgan de eventos que se publican ya guardado el
 * cambio, y si uno de sus oyentes lanza, el cambio queda, la respuesta es la del cambio y la falla queda en la bitácora.
 *
 * - I3: la lavandería marca Recolectado con sus fotos y el oyente del aviso falla: las fotos no se borran, porque el
 *   cambio que las liga sí quedó, y la respuesta es 200, no un 500 que la app reintentaría para recibir un 409.
 * - I7: la pasarela avisa el pago y el oyente del correo falla: el aviso queda procesado y sin error, así que el
 *   reintento de la pasarela no deja al usuario sin su confirmación, y la respuesta es 200.
 * - El rechazo: si el correo del rechazo falla, el reembolso igual se le pide a la pasarela (pago-E25).
 *
 * La falla se provoca como en producción: la cola de trabajos no está disponible (una conexión que no existe), y los
 * oyentes ponen en cola el aviso y el correo. Todo es ficticio.
 */
class OyentesDespuesDelCommitTest extends TestCase
{
    use AgendaDePrueba;
    use CobrosDePrueba;
    use DiscoLocalDeFotos;
    use EstadosDePrueba;
    use FcmSimulado;
    use LavanderiasDePrueba;
    use PedidosDeLaLavanderiaDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;

    private Disco $disco;

    protected function setUp(): void
    {
        parent::setUp();

        $this->disco = $this->usarDiscoLocalDeFotos();
        $this->prepararPedido();
    }

    #[TestDox('I3: si el oyente del aviso falla después de guardar Recolectado, el cambio queda con sus fotos en el disco, la respuesta es 200 y la falla queda en la bitácora')]
    public function test_i3_el_oyente_que_falla_no_borra_las_fotos(): void
    {
        $cuenta = $this->cuentaDeUsuario();
        $pedido = $this->pedidoAceptadoDe($cuenta);
        $this->telefonoDe($cuenta);
        $this->sinCola();

        $this->marcarPedido($this->cuentaDeLaLavanderia($pedido), $pedido->id_publico, EstadoPedido::RECOLECTADO)
            ->assertOk()
            ->assertJsonPath('pedido.estado.codigo', EstadoPedido::RECOLECTADO);

        $this->assertSame(EstadoPedido::RECOLECTADO, $pedido->fresh()->estado->codigo);
        $evidencia = Evidencia::query()->sole();
        $this->assertTrue($this->disco->exists($evidencia->ruta), 'La foto del cambio que quedó no se borra.');
        Exceptions::assertReported(InvalidArgumentException::class);
    }

    #[TestDox('I7: si el oyente del correo falla después de confirmar el pedido por el pago, el aviso de la pasarela queda procesado y sin error, el pedido confirmado y la respuesta es 200')]
    public function test_i7_el_oyente_que_falla_no_deja_el_aviso_con_error(): void
    {
        $cobro = $this->conCheckout($this->cobroPendiente($this->pedidoPorPagar()));
        $this->sinCola();

        $this->avisar($cobro, 'aprobado')->assertOk();

        $this->assertSame(Pago::PAGADO, $cobro->fresh()->estado);
        $this->assertNotNull($cobro->pedido->fresh()->folio);
        $evento = EventoPasarela::query()->sole();
        $this->assertNotNull($evento->procesado_en);
        $this->assertNull($evento->error);
        Exceptions::assertReported(InvalidArgumentException::class);
    }

    #[TestDox('pago-E25: si el oyente del correo del rechazo falla, el pedido queda rechazado y el reembolso igual se le pide a la pasarela')]
    public function test_pago_e25_el_correo_que_falla_no_detiene_el_reembolso(): void
    {
        $cobro = $this->cobroPagadoCon(Pago::TARJETA);
        $this->sinCola();

        $this->rechazarPedido($this->cuentaDeLaLavanderia($cobro->pedido), $cobro->pedido->id_publico, 'Hoy no tenemos lugar.')
            ->assertOk();

        $this->assertSame(EstadoPedido::RECHAZADO, $cobro->pedido->fresh()->estado->codigo);
        $this->assertCount(1, $this->peticionesDeReembolso());
        Exceptions::assertReported(InvalidArgumentException::class);
    }

    /**
     * La cola de trabajos no está disponible: poner en cola un aviso o un correo lanza. La bitácora se finge para leer
     * lo que se reportó.
     */
    private function sinCola(): void
    {
        config(['queue.default' => 'cola-que-no-existe']);
        Exceptions::fake();
    }
}
