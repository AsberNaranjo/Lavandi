<?php

namespace Tests\Feature\Estados;

use App\Cobro\Pasarelas;
use App\Cobro\PasarelaSimulada;
use App\Models\EstadoPedido;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Repartidor;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\Estados\Soporte\EstadosDePrueba;
use Tests\Feature\Pago\Soporte\CobrosDePrueba;
use Tests\Feature\PedidosLavanderia\Soporte\PedidosDeLaLavanderiaDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\Feature\Repartidor\Soporte\RepartidorDePrueba;
use Tests\TestCase;

/**
 * El ciclo completo del pedido en el servidor, solo con las peticiones que hacen las apps y el aviso de la pasarela: el
 * usuario busca la lavandería, elige su ventana, acepta el resumen y paga; la lavandería acepta, asigna a su repartidor y
 * mueve el pedido; el repartidor recolecta y entrega; y el usuario ve los cinco estados (NSV-2026-001-v8.pdf:21:ANEXO A,
 * Sección A.4.3, el recorrido completo sin errores que lo impidan).
 *
 * Nada se prepara en la base después de la plaza, la lavandería y las cuentas. El cobro es el de la pasarela simulada,
 * como en toda la integración continua; el de Stripe se comprueba contra su sandbox en
 * tests/Integracion/Pago/SandboxPasarelaTest.php (pago, tarea 3.3).
 *
 * Quién asigna (DD-014), quién entrega (DD-022) y el modelo de cobro (DD-012) siguen abiertas: el recorrido usa su
 * lectura provisional. Si alguna se responde de otra forma, cambia aquí su paso.
 *
 * Escenario: estados-E21 · Spec: openspec/changes/estados-del-pedido/specs/estados/spec.md · Tarea 6.6
 */
class RecorridoCompletoTest extends TestCase
{
    use AgendaDePrueba;
    use CobrosDePrueba;
    use EstadosDePrueba;
    use LavanderiasDePrueba;
    use PedidosDeLaLavanderiaDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;
    use RepartidorDePrueba;

    private Usuario $cuenta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedido();
        $this->cuenta = $this->cuentaDeUsuario();
    }

    #[TestDox('estados-E21: de la búsqueda a la entrega por la API: el usuario elige la lavandería y una ventana libre, acepta el resumen y paga; la lavandería acepta, asigna a su repartidor y mueve el pedido; él recolecta y entrega con sus fotos; y el usuario ve cada estado, de Confirmado a Entregado, con su hora')]
    public function test_estados_e21_el_ciclo_completo_del_pedido(): void
    {
        $socio = $this->lavanderia->administrador;
        $repartidor = Repartidor::factory()->deLaLavanderia($this->lavanderia)->create();

        // El usuario encuentra la lavandería y ve libre la ventana que elige.
        $cercanas = $this->pedirComoUsuario('/api/lavanderias/cercanas', ['latitud' => 10.5, 'longitud' => -119.5], $this->cuenta)->assertOk();
        $this->assertContains($this->lavanderia->id_publico, array_column($cercanas->json('lavanderias'), 'id_publico'));
        $this->assertContains('11:00–12:00', $this->horasDe($this->pedirVentanas($this->lavanderia, self::JUEVES_DE_PRUEBA, $this->cuenta)->assertOk()));

        // Acepta el resumen: el pedido espera su pago y la lavandería todavía no lo ve.
        $id = $this->aceptarResumen($this->cuenta, $this->resumen($this->direccionDe($this->cuenta)))->assertCreated()->json('pedido.id_publico');
        $this->consultarPedido($this->cuenta, $id)->assertOk()->assertJsonPath('pedido.estado.codigo', EstadoPedido::POR_PAGAR);
        $this->assertSame([], $this->idsDeLaLista($this->listaDeLaLavanderia($socio)->assertOk()));

        // Paga en la pasarela y el aviso confirma el pedido.
        $this->pagarEnLaPasarela($id);
        $this->assertVe($id, ['confirmado' => '09:30']);

        // La lavandería lo acepta y lo asigna a su repartidor, que lo acepta: el usuario sigue en Confirmado.
        $this->assertSame([$id], $this->idsDeLaLista($this->listaDeLaLavanderia($socio)->assertOk()));
        $this->elJuevesALas('09:45:00');
        $this->aceptarPedido($socio, $id)->assertOk();
        $this->llamarComo($socio, "/api/lavanderia/pedidos/{$id}/asignacion", ['repartidor' => $repartidor->id_publico])->assertOk();
        $this->assertSame([$id], $this->idsDeLaListaDelRepartidor($this->listaDelRepartidor($repartidor)->assertOk()));
        $this->llamarComo($repartidor->cuenta, "/api/repartidor/pedidos/{$id}/aceptar")->assertOk();
        $this->assertVe($id, ['confirmado' => '09:30']);

        // El repartidor recolecta con una foto.
        $this->elJuevesALas('11:10:00');
        $this->recolectarComoRepartidor($repartidor, $this->pedidoDe($id))->assertOk();
        $this->assertVe($id, ['confirmado' => '09:30', 'recolectado' => '11:10']);

        // La lavandería lava y lo deja listo; "En proceso de entrega" no es de los cinco: el usuario sigue en Listo.
        $this->elJuevesALas('11:40:00');
        $this->marcarPedido($socio, $id, EstadoPedido::EN_PROCESO)->assertOk();
        $this->assertVe($id, ['confirmado' => '09:30', 'recolectado' => '11:10', 'en_proceso' => '11:40']);

        $this->elJuevesALas('16:05:00');
        $this->marcarPedido($socio, $id, EstadoPedido::LISTO)->assertOk();
        $hastaListo = ['confirmado' => '09:30', 'recolectado' => '11:10', 'en_proceso' => '11:40', 'listo' => '16:05'];
        $this->assertVe($id, $hastaListo);

        $this->elJuevesALas('16:20:00');
        $this->marcarPedido($socio, $id, EstadoPedido::EN_ENTREGA)->assertOk();
        $this->assertVe($id, $hastaListo);

        // El repartidor entrega con las tres fotos que admite (C-305).
        $this->elJuevesALas('17:00:00');
        $this->llamarComo($repartidor->cuenta, "/api/repartidor/pedidos/{$id}/estado", [
            'estado' => EstadoPedido::ENTREGADO,
            'fotos' => array_map(fn (int $lugar) => $this->fotoDePrueba("entrega-{$lugar}.jpg"), range(1, 3)),
        ])->assertOk();
        $this->assertVe($id, [...$hastaListo, 'entregado' => '17:00']);

        // Ya no está entre los pendientes de nadie.
        $this->assertSame([], $this->idsDeLaLista($this->listaDeLaLavanderia($socio)->assertOk()));
        $this->assertSame([], $this->idsDeLaListaDelRepartidor($this->listaDelRepartidor($repartidor)->assertOk()));
    }

    /**
     * El usuario pide pagar y la pasarela manda su aviso de aprobado al webhook.
     */
    private function pagarEnLaPasarela(string $id): void
    {
        $this->assertSame(PasarelaSimulada::CODIGO, app(Pasarelas::class)->configurada()->codigo());

        $pago = $this->llamarComo($this->cuenta, '/api/pagos/checkout', ['pedido' => $id])->assertOk();
        $this->assertNotEmpty($pago->json('checkout.url'));

        $this->avisar(Pago::query()->where('id_publico', $pago->json('pago.id_publico'))->sole(), 'aprobado')->assertOk();
    }

    /**
     * Que el usuario ve los cinco estados, con la hora de la plaza en los que ya ocurrieron y ninguna en los demás, y el
     * último que ocurrió como el actual.
     *
     * @param  array<string, string>  $ocurridos  La hora de cada estado, por su código, en orden.
     */
    private function assertVe(string $id, array $ocurridos): void
    {
        $pedido = $this->consultarPedido($this->cuenta, $id)->assertOk()->json('pedido');

        $horas = [];
        foreach ($pedido['seguimiento'] as $paso) {
            $horas[$paso['codigo']] = $paso['ocurrido_en'] === null ? null : substr($paso['ocurrido_en'], 11, 5);
        }

        $this->assertSame([
            ...['confirmado' => null, 'recolectado' => null, 'en_proceso' => null, 'listo' => null, 'entregado' => null],
            ...$ocurridos,
        ], $horas);

        // El estado actual es el último de los cinco que ocurrió, también mientras el pedido pasa por uno interno.
        $ultimo = array_key_last($ocurridos);
        $this->assertSame($ultimo, $pedido['estado']['visible_usuario'] ? $pedido['estado']['codigo'] : $ultimo);
    }

    private function pedidoDe(string $id): Pedido
    {
        return Pedido::query()->where('id_publico', $id)->sole();
    }

    /**
     * Una petición con la sesión de esa cuenta, que olvida la de la anterior, como dos peticiones reales al servidor.
     *
     * @param  array<string, mixed>  $datos
     */
    private function llamarComo(Usuario $cuenta, string $direccion, array $datos = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($cuenta->createToken('app')->plainTextToken)->postJson($direccion, $datos);
    }
}
