<?php

namespace Tests\Feature\Pago;

use App\Models\ClientePasarela;
use App\Models\Pago;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\Pago\Soporte\CobrosDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * La tarjeta guardada al pagar, con la pasarela simulada (C-198; DD-055, lectura provisional de Claude, que sigue
 * abierta; adenda del 2026-12-15 de ADR-0024, la de los métodos de pago): la orden del cobro es del cliente de la
 * pasarela de la cuenta, que se crea la primera vez que paga; su checkout le muestra las tarjetas que ya guardó y le
 * ofrece guardar la que use. Con Stripe, lo mismo está en Tests\Feature\Pago\TarjetasConStripeTest.
 *
 * Escenarios: pago-E06 y perfil-usuario-E07 · Spec: openspec/changes/pago/specs/pago/spec.md y
 * openspec/changes/perfil-y-soporte/specs/perfil-usuario/spec.md
 */
class TarjetaGuardadaAlPagarTest extends TestCase
{
    use AgendaDePrueba;
    use CobrosDePrueba;
    use LavanderiasDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedido();
    }

    #[TestDox('pago-E06: la primera vez que la cuenta paga se crea su cliente en la pasarela, y la orden del cobro es de ese cliente; otro checkout del mismo cobro no crea otro cliente')]
    public function test_pago_e06_la_orden_del_cobro_es_del_cliente_de_la_cuenta(): void
    {
        $pedido = $this->pedidoPorPagar();
        $cobro = $this->conCheckout($this->cobroPendiente($pedido));

        $cliente = ClientePasarela::query()->where('id_usuarios', $pedido->id_usuarios)->sole();
        $this->assertSame(Pago::PASARELA_SIMULADA, $cliente->pasarela);

        $ordenes = $this->peticionesDe('crear_orden');
        $this->assertCount(1, $ordenes);
        $this->assertSame($cliente->id_pasarela_cliente, $ordenes[0]['cliente']);
        $this->assertSame($cobro->id_pasarela_orden, $ordenes[0]['orden']);
        $this->assertSame([$pedido->usuario->id_publico], array_column($this->peticionesDe('crear_cliente'), 'cuenta'));

        // Vencido su checkout, el siguiente intento abre otra orden con el mismo cliente.
        $this->pasarelaSimulada()->vencer($cobro->id_pasarela_orden);
        $this->conCheckout($cobro->fresh());

        $this->assertSame(
            [$cliente->id_pasarela_cliente, $cliente->id_pasarela_cliente],
            array_column($this->peticionesDe('crear_orden'), 'cliente'),
        );
        $this->assertCount(1, $this->peticionesDe('crear_cliente'));
        $this->assertSame(1, ClientePasarela::count());
    }

    #[TestDox('pago-E06: el checkout de la pasarela simulada muestra las tarjetas que el cliente ya guardó y, al aprobar con la casilla, guarda la tarjeta para la próxima vez')]
    public function test_pago_e06_el_checkout_muestra_las_guardadas_y_ofrece_guardar_la_nueva(): void
    {
        $pedido = $this->pedidoPorPagar();
        $cobro = $this->conCheckout($this->cobroPendiente($pedido));
        $cliente = ClientePasarela::query()->where('id_usuarios', $pedido->id_usuarios)->sole()->id_pasarela_cliente;
        $pagina = route('desarrollo.pasarela.checkout', $cobro->id_pasarela_orden);

        $this->get($pagina)
            ->assertOk()
            ->assertDontSee('Tarjetas guardadas')
            ->assertSee('name="guardar_tarjeta"', false);

        $this->pasarelaSimulada()->guardarTarjeta($cliente, 'mastercard', '4444');
        $this->get($pagina)->assertOk()->assertSee('Tarjetas guardadas')->assertSee('mastercard terminación 4444');

        $this->post(route('desarrollo.pasarela.resultado', $cobro->id_pasarela_orden), ['resultado' => 'aprobado', 'guardar_tarjeta' => '1'])
            ->assertRedirect();

        $this->assertSame(Pago::PAGADO, $cobro->fresh()->estado);
        $this->assertSame(['4444', '4242'], array_map(fn ($tarjeta) => $tarjeta->ultimos4, $this->pasarelaSimulada()->tarjetasGuardadas($cliente)));
    }

    #[TestDox('pago-E06: sin la casilla, o con el pago rechazado, la tarjeta no se guarda')]
    public function test_pago_e06_sin_la_casilla_o_rechazado_no_se_guarda(): void
    {
        $pedido = $this->pedidoPorPagar();
        $cobro = $this->conCheckout($this->cobroPendiente($pedido));
        $cliente = ClientePasarela::query()->where('id_usuarios', $pedido->id_usuarios)->sole()->id_pasarela_cliente;

        $this->post(route('desarrollo.pasarela.resultado', $cobro->id_pasarela_orden), ['resultado' => 'rechazado', 'guardar_tarjeta' => '1'])
            ->assertRedirect();
        $this->post(route('desarrollo.pasarela.resultado', $cobro->id_pasarela_orden), ['resultado' => 'aprobado'])
            ->assertRedirect();

        $this->assertSame(Pago::PAGADO, $cobro->fresh()->estado);
        $this->assertSame([], $this->pasarelaSimulada()->tarjetasGuardadas($cliente));
    }

    /**
     * Las peticiones que recibió la pasarela simulada de esa operación.
     *
     * @return list<array<string, string>>
     */
    private function peticionesDe(string $operacion): array
    {
        return array_values(array_filter(
            $this->pasarelaSimulada()->peticiones(),
            fn (array $peticion): bool => $peticion['operacion'] === $operacion,
        ));
    }
}
