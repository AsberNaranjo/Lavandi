<?php

namespace Tests\Feature\PedidosLavanderia;

use App\Models\EstadoPedido;
use App\Models\Repartidor;
use App\Models\Usuario;
use App\Repartidores\AsignacionDeRepartidor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\Estados\Soporte\EstadosDePrueba;
use Tests\Feature\PedidosLavanderia\Soporte\PedidosDeLaLavanderiaDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\Feature\Repartidor\Soporte\RepartidorDePrueba;
use Tests\TestCase;

/**
 * Lo mínimo para atender el pedido: el nombre y el teléfono del cliente y las dos direcciones completas, con sus
 * referencias y su punto (NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo B #2; :18, Módulo C #2; :20, Separación
 * por tipo de usuario; App\Pedidos\DatosParaAtenderElPedido). Lo pidió el coordinador tras la prueba en el teléfono de
 * Arthur del 2026-12-15: la lavandería que aceptaba no sabía a dónde ir. Lectura provisional de DD-022.
 *
 * - La lavandería los ve desde que acepta el pedido y mientras lo atiende, nunca antes, ni si lo rechazó, ni ya
 *   entregado; otra lavandería, nunca (pedidos-lavanderia-E04).
 * - El repartidor ve el contacto del cliente solo si aceptó su oferta y el pedido sigue en curso; la dirección completa
 *   ya la veía con la misma regla (repartidor-E10 y E43).
 *
 * Escenarios: pedidos-lavanderia-E04 y repartidor-E43 · Specs: openspec/changes/pedidos-de-la-lavanderia/ y
 * openspec/changes/repartidor/ · Tarea 3.7 de repartidor
 */
class DatosDelClienteTest extends TestCase
{
    use AgendaDePrueba;
    use EstadosDePrueba;
    use LavanderiasDePrueba;
    use PedidosDeLaLavanderiaDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;
    use RepartidorDePrueba;

    private const NOMBRE = 'Clienta de prueba';

    private const TELEFONO = '6189990000';

    private Usuario $cliente;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedido();
        $this->cliente = $this->cuentaDeUsuario();
        $this->cliente->forceFill(['nombre' => self::NOMBRE, 'telefono' => self::TELEFONO])->save();
    }

    #[TestDox('pedidos-lavanderia-E04: por aceptar, la lavandería no ve nada del cliente ni sus direcciones; al aceptarlo ve su nombre, su teléfono y las dos direcciones completas, con calle, número, colonia, referencias y su punto, en la lista y en el pedido')]
    public function test_pedidos_lavanderia_e04_desde_que_acepta_ve_al_cliente_y_sus_direcciones(): void
    {
        $pedido = $this->pedidoConfirmadoDe($this->cliente);
        $socio = $this->cuentaDeLaLavanderia($pedido);

        $this->assertSinDatosDelCliente($this->pedidoComoLavanderia($socio, $pedido->id_publico)->assertOk(), 'pedido');
        $this->assertStringNotContainsString(self::TELEFONO, $this->listaDeLaLavanderia($socio)->getContent());

        $aceptado = $this->aceptarPedido($socio, $pedido->id_publico)->assertOk();
        $this->assertConDatosDelCliente($aceptado, 'pedido');
        $this->assertConDatosDelCliente($this->listaDeLaLavanderia($socio)->assertOk(), 'pedidos.0');

        // Mientras lo atiende, los sigue viendo.
        $this->marcarComoLaLavanderia($pedido, EstadoPedido::RECOLECTADO);
        $this->assertConDatosDelCliente($this->pedidoComoLavanderia($socio, $pedido->id_publico), 'pedido');
    }

    #[TestDox('pedidos-lavanderia-E04: si la lavandería rechaza el pedido, o ya se entregó, no ve nada del cliente; otra lavandería nunca lo ve')]
    public function test_pedidos_lavanderia_e04_rechazado_entregado_o_ajeno_no_lo_ve(): void
    {
        $rechazado = $this->pedidoConfirmadoDe($this->cliente);
        $this->rechazarComoLaLavanderia($rechazado);
        $entregado = $this->pedidoAceptadoDe($this->cliente);
        $this->llevarHastaEntregado($entregado);
        $socio = $this->cuentaDeLaLavanderia($rechazado);

        foreach ([$rechazado, $entregado] as $pedido) {
            $this->assertSinDatosDelCliente($this->pedidoComoLavanderia($socio, $pedido->id_publico)->assertOk(), 'pedido');
        }

        $aceptado = $this->pedidoAceptadoDe($this->cliente);
        $otra = $this->otraLavanderia()->administrador;
        $respuesta = $this->pedidoComoLavanderia($otra, $aceptado->id_publico)->assertNotFound();
        $this->assertStringNotContainsString(self::TELEFONO, $respuesta->getContent());
        $this->assertStringNotContainsString(self::TELEFONO, $this->listaDeLaLavanderia($otra)->getContent());
    }

    #[TestDox('repartidor-E43: el repartidor ve el nombre y el teléfono del cliente solo después de aceptar la oferta y mientras el pedido está en curso')]
    public function test_repartidor_e43_el_repartidor_ve_al_cliente_desde_que_acepta(): void
    {
        $pedido = $this->pedidoAceptadoDe($this->cliente);
        $repartidor = Repartidor::factory()->deLaLavanderia($this->lavanderia)->create();
        app(AsignacionDeRepartidor::class)->asignar($pedido, $repartidor, $this->cuentaDeLaLavanderia($pedido));

        $ofrecido = $this->pedidoComoRepartidor($repartidor, $pedido->id_publico)->assertOk();
        $this->assertNull($ofrecido->json('pedido.cliente'));
        $this->assertNull($ofrecido->json('pedido.recogida.calle'));
        $this->assertStringNotContainsString(self::TELEFONO, $ofrecido->getContent());

        $this->comoRepartidor($repartidor)->postJson("/api/repartidor/pedidos/{$pedido->id_publico}/aceptar")
            ->assertOk()
            ->assertJsonPath('pedido.cliente', ['nombre' => self::NOMBRE, 'telefono' => self::TELEFONO])
            ->assertJsonPath('pedido.recogida.calle', 'Calle de prueba');

        $this->llevarHastaEntregado($pedido);
        $this->assertNull($this->pedidoComoRepartidor($repartidor, $pedido->id_publico)->json('pedido.cliente'));
    }

    private function assertConDatosDelCliente(TestResponse $respuesta, string $donde): void
    {
        $respuesta->assertJsonPath("{$donde}.cliente", ['nombre' => self::NOMBRE, 'telefono' => self::TELEFONO]);

        foreach (['recogida', 'entrega'] as $direccion) {
            $datos = $respuesta->json("{$donde}.{$direccion}");
            $this->assertSame(
                ['alias', 'calle', 'numero_exterior', 'numero_interior', 'colonia', 'codigo_postal', 'municipio', 'referencias', 'latitud', 'longitud'],
                array_keys($datos),
            );
            $this->assertNotNull($datos['calle']);
            $this->assertNotNull($datos['numero_exterior']);
            $this->assertNotNull($datos['colonia']);
            $this->assertIsFloat($datos['latitud']);
            $this->assertIsFloat($datos['longitud']);
        }

        // La recogida y la entrega de prueba son la misma dirección.
        $respuesta->assertJsonPath("{$donde}.entrega_en_la_recogida", true);
    }

    private function assertSinDatosDelCliente(TestResponse $respuesta, string $donde): void
    {
        foreach (['cliente', 'recogida', 'entrega', 'entrega_en_la_recogida'] as $llave) {
            $this->assertArrayHasKey($llave, $respuesta->json($donde));
            $this->assertNull($respuesta->json("{$donde}.{$llave}"), $llave);
        }
        $this->assertStringNotContainsString(self::TELEFONO, $respuesta->getContent());
        $this->assertStringNotContainsString(self::NOMBRE, $respuesta->getContent());
    }
}
