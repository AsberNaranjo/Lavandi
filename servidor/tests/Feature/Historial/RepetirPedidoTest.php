<?php

namespace Tests\Feature\Historial;

use App\Cobro\Desarrollo\CobroSimulado;
use App\Models\Direccion;
use App\Models\Lavanderia;
use App\Models\Pedido;
use App\Models\Prenda;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\Confirmacion\Soporte\PrendasDePrueba;
use Tests\Feature\Estados\Soporte\EstadosDePrueba;
use Tests\Feature\Historial\Soporte\HistorialDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * Repetir un pedido desde el historial, GET /api/pedidos/{id_publico}/repeticion (NSV-2026-001-v8.pdf:17:ANEXO A,
 * Sección A.3, Módulo A #13, "opción de repetir pedido"): el servidor arma lo que la app copia al pedido nuevo, con lo
 * que sigue valiendo hoy, y no crea ni cobra nada. El pedido nuevo nace por el recorrido normal (POST /api/pedidos), con
 * su ventana nueva y los precios de hoy.
 *
 * Qué se copia y desde qué estados es la lectura provisional de DD-107 (BR-25), recomendación de Claude; la DD sigue
 * abierta (openspec/changes/historial-y-calificacion/design.md, "Repetir un pedido").
 *
 * El pedido de prueba: el lavado estándar a $18.00 el kilo, cuatro "Prenda de prueba A · Normal" (0.325 kg cada una),
 * una "Pieza de prueba C · Grande" ($95.00) y 2 kg de otras prendas: 3.30 kg × $18.00 + $95.00 = $154.40. Todo es
 * ficticio (PedidosDePrueba y PrendasDePrueba).
 *
 * Escenarios: historial-E05 e historial-E19 a historial-E23 · Spec:
 * openspec/changes/historial-y-calificacion/specs/historial/spec.md · Tarea 3.1
 */
class RepetirPedidoTest extends TestCase
{
    use AgendaDePrueba;
    use EstadosDePrueba;
    use HistorialDePrueba;
    use LavanderiasDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use PrendasDePrueba;
    use RefreshDatabase;

    private Usuario $cuenta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedido();
        $this->cargarPrendasDePrueba();
        $this->cuenta = $this->cuentaDeUsuario();
    }

    #[TestDox('historial-E05: el usuario repite un pedido entregado: la misma lavandería, el mismo servicio, las mismas prendas y cantidades, los kilos de otras prendas y las mismas direcciones, sin crear ni cobrar nada')]
    public function test_historial_e05_repite_un_pedido_entregado_con_todo_valido(): void
    {
        $recogida = $this->direccionDe($this->cuenta, ['alias' => 'Casa']);
        $pedido = $this->entregado($recogida);
        $pedidos = Pedido::query()->count();

        $respuesta = $this->repetir($this->cuenta, $pedido->id_publico)->assertOk();

        $respuesta->assertJsonPath('repeticion.lavanderia', [
            'id_publico' => $this->lavanderia->id_publico,
            'nombre' => $this->lavanderia->nombre,
            'recibe_pedidos' => true,
        ]);
        $respuesta->assertJsonPath('repeticion.servicio', [
            'codigo' => 'estandar',
            'nombre' => 'Lavado estándar',
            'se_ofrece' => true,
        ]);
        $respuesta->assertJsonPath('repeticion.kilos', '2.00');
        // Las prendas como las da hoy el catálogo, con su id_publico para mandarlas en POST /api/pedidos.
        $respuesta->assertJsonPath('repeticion.prendas', [
            ['prenda' => $this->delCatalogo('Prenda de prueba A', 'Normal'), 'piezas' => 4],
            ['prenda' => $this->delCatalogo('Pieza de prueba C', 'Grande'), 'piezas' => 1],
        ]);
        $respuesta->assertJsonPath('repeticion.prendas_que_ya_no_estan', []);
        // La dirección guardada, no la copia del pedido: la misma que da GET /api/direcciones/{id_publico}.
        $guardada = $this->direccionComoLaDaLaApi($recogida);
        $respuesta->assertJsonPath('repeticion.recogida', $guardada);
        $respuesta->assertJsonPath('repeticion.entrega', $guardada);
        $respuesta->assertJsonPath('repeticion.entrega_en_la_recogida', true);
        $respuesta->assertJsonPath('repeticion.direcciones_que_ya_no_sirven', ['recogida' => null, 'entrega' => null]);

        // Repetir no crea un pedido ni toca el original: el pedido nuevo nace en el resumen, con su pago.
        $this->assertSame($pedidos, Pedido::query()->count());
        $this->assertSame('entregado', $pedido->fresh()->estado->codigo);
    }

    #[TestDox('historial-E05: con la entrega en otra dirección, cada una vuelve como estaba')]
    public function test_historial_e05_la_entrega_en_otra_direccion_vuelve_aparte(): void
    {
        $recogida = $this->direccionDe($this->cuenta, ['alias' => 'Casa']);
        $entrega = $this->direccionDe($this->cuenta, ['alias' => 'Oficina', 'calle' => 'Otra calle de prueba']);
        $pedido = $this->entregado($recogida, $entrega);

        $this->repetir($this->cuenta, $pedido->id_publico)
            ->assertOk()
            ->assertJsonPath('repeticion.recogida', $this->direccionComoLaDaLaApi($recogida))
            ->assertJsonPath('repeticion.entrega', $this->direccionComoLaDaLaApi($entrega))
            ->assertJsonPath('repeticion.entrega_en_la_recogida', false);
    }

    #[TestDox('historial-E19: una prenda que ya no está activa en el catálogo no se copia: vuelve aparte, con su nombre y sus piezas, para avisarlo; las demás sí se copian')]
    public function test_historial_e19_una_prenda_inactiva_se_avisa_y_se_omite(): void
    {
        $pedido = $this->entregado();
        $this->prenda('Pieza de prueba C', 'Grande')->update(['activo' => false]);

        $this->repetir($this->cuenta, $pedido->id_publico)
            ->assertOk()
            ->assertJsonPath('repeticion.prendas', [
                ['prenda' => $this->delCatalogo('Prenda de prueba A', 'Normal'), 'piezas' => 4],
            ])
            ->assertJsonPath('repeticion.prendas_que_ya_no_estan', [
                ['nombre' => 'Pieza de prueba C', 'variante' => 'Grande', 'piezas' => 1],
            ])
            ->assertJsonPath('repeticion.kilos', '2.00');
    }

    #[TestDox('historial-E19: si la lavandería ya no ofrece el servicio del pedido, vuelve con se_ofrece en false, para que la persona elija otro')]
    public function test_historial_e19_un_servicio_que_ya_no_se_ofrece_se_dice(): void
    {
        $pedido = $this->entregado();
        $this->servicio->update(['activo' => false]);

        $this->repetir($this->cuenta, $pedido->id_publico)
            ->assertOk()
            ->assertJsonPath('repeticion.servicio', ['codigo' => 'estandar', 'nombre' => 'Lavado estándar', 'se_ofrece' => false])
            ->assertJsonPath('repeticion.lavanderia.recibe_pedidos', true);
    }

    #[TestDox('historial-E20: una dirección que ya no está en la zona de servicio de la lavandería no se copia: vuelve vacía, con su motivo, y la persona la elige de nuevo')]
    public function test_historial_e20_una_direccion_fuera_de_zona_se_pide(): void
    {
        $recogida = $this->direccionDe($this->cuenta);
        $entrega = $this->direccionDe($this->cuenta, ['alias' => 'Oficina']);
        $pedido = $this->entregado($recogida, $entrega);
        // La entrega se movió fuera de la zona de la plaza; la recogida sigue dentro.
        $entrega->update(['ubicacion' => ['latitud' => 30.5, 'longitud' => -90.5]]);

        $this->repetir($this->cuenta, $pedido->id_publico)
            ->assertOk()
            ->assertJsonPath('repeticion.recogida', $this->direccionComoLaDaLaApi($recogida))
            ->assertJsonPath('repeticion.entrega', null)
            // Para que la app pida la entrega aparte, y no la dé por entregada en la recogida.
            ->assertJsonPath('repeticion.entrega_en_la_recogida', false)
            ->assertJsonPath('repeticion.direcciones_que_ya_no_sirven', [
                'recogida' => null,
                'entrega' => 'fuera_de_la_zona_de_servicio',
            ]);
    }

    #[TestDox('historial-E20: con la zona de la lavandería desactivada, la recogida y la entrega vuelven vacías, cada una con su motivo; una dirección borrada, con el suyo')]
    public function test_historial_e20_sin_zona_o_borrada_se_pide(): void
    {
        $pedido = $this->entregado();
        $this->zona->update(['activa' => false]);

        $this->repetir($this->cuenta, $pedido->id_publico)
            ->assertOk()
            ->assertJsonPath('repeticion.recogida', null)
            ->assertJsonPath('repeticion.entrega', null)
            ->assertJsonPath('repeticion.direcciones_que_ya_no_sirven', [
                'recogida' => 'fuera_de_la_zona_de_servicio',
                'entrega' => 'fuera_de_la_zona_de_servicio',
            ]);

        $this->zona->update(['activa' => true]);
        $borrada = $this->direccionDe($this->cuenta);
        $otro = $this->entregado($borrada);
        $borrada->delete();

        $this->repetir($this->cuenta, $otro->id_publico)
            ->assertOk()
            ->assertJsonPath('repeticion.recogida', null)
            ->assertJsonPath('repeticion.direcciones_que_ya_no_sirven', [
                'recogida' => 'direccion_borrada',
                'entrega' => 'direccion_borrada',
            ]);
    }

    #[TestDox('historial-E21: si la lavandería está suspendida, dada de baja o en una plaza que ya no opera, vuelve con recibe_pedidos en false')]
    public function test_historial_e21_la_lavanderia_que_ya_no_recibe_pedidos_se_dice(): void
    {
        $pedido = $this->entregado();

        foreach ([Lavanderia::SUSPENDIDA, Lavanderia::BAJA] as $estado) {
            $this->lavanderia->forceFill(['estado' => $estado])->save();

            $this->repetir($this->cuenta, $pedido->id_publico)
                ->assertOk()
                ->assertJsonPath('repeticion.lavanderia.recibe_pedidos', false)
                ->assertJsonPath('repeticion.lavanderia.nombre', $this->lavanderia->nombre);
        }

        $this->lavanderia->forceFill(['estado' => Lavanderia::ACTIVA])->save();
        $this->plaza->update(['activa' => false]);

        $this->repetir($this->cuenta, $pedido->id_publico)
            ->assertOk()
            ->assertJsonPath('repeticion.lavanderia.recibe_pedidos', false);
    }

    #[TestDox('historial-E22: el pedido repetido se crea por el recorrido normal, con la ventana nueva y los precios de hoy; el pedido original no cambia')]
    public function test_historial_e22_el_pedido_repetido_lleva_el_precio_de_hoy(): void
    {
        $pedido = $this->entregado();
        $this->assertSame('154.40', $pedido->fresh()->monto_estimado);

        // Después del pedido, la lavandería sube su precio por kilo y la libreta, el de la pieza.
        $this->servicio->update(['precio' => '20.00']);
        $this->prenda('Pieza de prueba C', 'Grande')->update(['precio_pieza' => '100.00']);

        $repeticion = $this->repetir($this->cuenta, $pedido->id_publico)->assertOk()->json('repeticion');
        $this->assertSame('100.00', $repeticion['prendas'][1]['prenda']['precio_pieza']);

        // La app manda lo que copió, con una ventana nueva, como en cualquier pedido.
        $nuevo = $this->aceptarResumen($this->cuenta, [
            'lavanderia' => $repeticion['lavanderia']['id_publico'],
            'servicio' => $repeticion['servicio']['codigo'],
            'prendas' => array_map(
                fn (array $linea): array => ['prenda' => $linea['prenda']['id_publico'], 'piezas' => $linea['piezas']],
                $repeticion['prendas'],
            ),
            'kilos' => $repeticion['kilos'],
            'ventana' => [
                'inicio' => self::JUEVES_DE_PRUEBA.'T12:00:00-06:00',
                'fin' => self::JUEVES_DE_PRUEBA.'T13:00:00-06:00',
            ],
            'recogida' => $repeticion['recogida']['id_publico'],
            'entrega' => null,
        ])->assertCreated();

        // 3.30 kg × $20.00 + $100.00: los precios de hoy, no los del pedido original.
        $nuevo->assertJsonPath('pedido.monto_estimado', '166.00')
            ->assertJsonPath('pedido.servicios.0.precio_unitario', '20.00')
            ->assertJsonPath('pedido.servicios.0.cantidad_estimada', '3.30')
            ->assertJsonPath('pedido.prendas.1.precio_pieza', '100.00')
            ->assertJsonPath('pedido.ventana.hora_inicio', '12:00')
            ->assertJsonPath('pedido.folio', null);
        $this->assertSame('154.40', $pedido->fresh()->monto_estimado);
    }

    #[TestDox('historial-E23: se repite un pedido Entregado, Cancelado o Rechazado; el historial dice cuáles con se_puede_repetir')]
    public function test_historial_e23_se_repite_un_pedido_que_termino(): void
    {
        $entregado = $this->entregado();
        $cancelado = $this->confirmado();
        $this->cancelarComoElUsuario($this->cuenta, $cancelado->id_publico)->assertOk();
        $rechazado = $this->confirmado();
        $this->rechazarComoLaLavanderia($rechazado);

        foreach ([$entregado, $cancelado, $rechazado] as $pedido) {
            $this->repetir($this->cuenta, $pedido->id_publico)->assertOk();
        }

        $lista = collect($this->pedirHistorial($this->cuenta)->assertOk()->json('pedidos'))
            ->pluck('se_puede_repetir', 'id_publico');
        $this->assertTrue($lista[$entregado->id_publico]);
        $this->assertTrue($lista[$cancelado->id_publico]);
        $this->assertTrue($lista[$rechazado->id_publico]);
    }

    #[TestDox('historial-E23: un pedido que espera su pago o que sigue en curso no se repite: el historial no lo ofrece y la API responde 409')]
    public function test_historial_e23_un_pedido_sin_terminar_no_se_repite(): void
    {
        $porPagar = $this->pedidoPorPagarEl($this->cuenta, self::JUEVES_DE_PRUEBA);
        $confirmado = $this->confirmado();
        $enProceso = $this->confirmado();
        $this->aceptarComoLaLavanderia($enProceso);

        foreach ([$porPagar, $confirmado, $enProceso] as $pedido) {
            $this->repetir($this->cuenta, $pedido->id_publico)
                ->assertConflict()
                ->assertExactJson([
                    'message' => 'Este pedido todavía no termina: se repite cuando se entrega, se cancela o lo rechaza la lavandería.',
                    'motivo' => 'pedido_sin_terminar',
                ]);
        }

        $lista = collect($this->pedirHistorial($this->cuenta)->assertOk()->json('pedidos'))
            ->pluck('se_puede_repetir', 'id_publico');
        $this->assertFalse($lista[$porPagar->id_publico]);
        $this->assertFalse($lista[$confirmado->id_publico]);
        $this->assertFalse($lista[$enProceso->id_publico]);
    }

    #[TestDox('historial-E23: el pedido de otra cuenta, un ULID que no existe y un folio responden igual, 404; sin sesión, 401, y sin el rol de usuario, 403')]
    public function test_historial_e23_solo_el_dueno_repite_su_pedido(): void
    {
        $ajeno = $this->entregado(cuenta: $this->cuentaDeUsuario());
        $noExiste = ['message' => 'No existe el pedido.'];

        foreach ([$ajeno->id_publico, Str::lower((string) Str::ulid()), $ajeno->folio] as $identificador) {
            $this->repetir($this->cuenta, $identificador)->assertNotFound()->assertExactJson($noExiste);
        }

        $this->app['auth']->forgetGuards();
        $this->withoutToken()->getJson("/api/pedidos/{$ajeno->id_publico}/repeticion")->assertUnauthorized();

        $this->repetir($this->cuentaDeLaLavanderia($ajeno), $ajeno->id_publico)->assertForbidden();
        $this->repetir(Usuario::factory()->conRol(Rol::REPARTIDOR)->create(), $ajeno->id_publico)->assertForbidden();
    }

    /**
     * Un pedido de la cuenta con las prendas y los kilos de prueba, confirmado por su cobro.
     */
    private function confirmado(?Direccion $recogida = null, ?Direccion $entrega = null, ?Usuario $cuenta = null): Pedido
    {
        $cuenta ??= $this->cuenta;
        $id = $this->aceptarResumen($cuenta, $this->resumen(
            $recogida ?? $this->direccionDe($cuenta),
            $entrega,
            [
                'prendas' => [
                    ['prenda' => $this->prenda('Prenda de prueba A', 'Normal')->id_publico, 'piezas' => 4],
                    ['prenda' => $this->prenda('Pieza de prueba C', 'Grande')->id_publico, 'piezas' => 1],
                ],
                'kilos' => 2,
            ],
        ))->assertCreated()->json('pedido.id_publico');

        return app(CobroSimulado::class)->pagar(Pedido::query()->where('id_publico', $id)->sole())->fresh();
    }

    /**
     * El mismo pedido, ya Entregado.
     */
    private function entregado(?Direccion $recogida = null, ?Direccion $entrega = null, ?Usuario $cuenta = null): Pedido
    {
        return $this->entregar($this->confirmado($recogida, $entrega, $cuenta))->fresh();
    }

    /**
     * La prenda como la da hoy GET /api/catalogos/prendas.
     *
     * @return array<string, mixed>
     */
    private function delCatalogo(string $nombre, string $variante): array
    {
        $prenda = $this->prenda($nombre, $variante);

        return collect($this->pedirComoUsuario('/api/catalogos/prendas', [], $this->cuenta)->assertOk()->json('prendas'))
            ->firstWhere('id_publico', $prenda->id_publico)
            ?? $this->fail("La prenda {$nombre} · {$variante} no está en el catálogo.");
    }

    /**
     * La dirección guardada como la da GET /api/direcciones/{id_publico}.
     *
     * @return array<string, mixed>
     */
    private function direccionComoLaDaLaApi(Direccion $direccion): array
    {
        return $this->pedirComoUsuario("/api/direcciones/{$direccion->id_publico}", [], $this->cuenta)
            ->assertOk()
            ->json('direccion');
    }

    /**
     * La app pide lo que se copia del pedido para repetirlo, con la sesión de la cuenta. Olvida la cuenta de la petición
     * anterior (forgetGuards), como dos peticiones reales al servidor.
     */
    private function repetir(Usuario $cuenta, string $pedido): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($cuenta->createToken('app')->plainTextToken)->getJson("/api/pedidos/{$pedido}/repeticion");
    }
}
