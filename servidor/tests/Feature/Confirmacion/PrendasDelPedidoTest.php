<?php

namespace Tests\Feature\Confirmacion;

use App\Http\Resources\PedidoDeLaLavanderiaResource;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Prenda;
use App\Models\Rol;
use App\Models\TipoServicio;
use App\Models\UnidadMedida;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\Confirmacion\Soporte\PrendasDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * Lo que la persona dice que lleva (C-298 y C-299, que revisan C-296): sus prendas del catálogo y cuántas, y los kilos
 * aproximados de otras prendas. Las prendas por kilo suman su peso teórico; con los kilos de otras prendas dan los kilos
 * del servicio, que se cobran por el precio por kilo de la lavandería; las prendas por pieza se cobran con su precio de
 * la libreta. El precio estimado es la suma, sin el envío, y es el monto del cobro (pago-E14).
 *
 * El catálogo es el de prueba (PrendasDePrueba) y la lavandería cobra el lavado estándar a $18.00 el kilo. Todo es
 * inventado.
 *
 * Escenarios: confirmacion-E16, E17 y E19 · Spec: openspec/changes/resumen-y-confirmacion/specs/confirmacion/spec.md ·
 * Tarea 3.5
 */
class PrendasDelPedidoTest extends TestCase
{
    use AgendaDePrueba;
    use LavanderiasDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use PrendasDePrueba;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedido();
        $this->cargarPrendasDePrueba();
    }

    #[TestDox('confirmacion-E19: con prendas por kilo, por pieza y kilos de otras prendas, el pedido guarda cada prenda con su copia, los kilos del servicio y el precio estimado de las dos partes')]
    public function test_confirmacion_e19_el_precio_estimado_suma_kilos_y_piezas(): void
    {
        $cuenta = $this->cuentaDeUsuario();

        // 3 × 0.325 + 2 × 0.6 = 2.175 kg teóricos, más 1 kg de otras prendas: 3.175, que se redondea a 3.18 kg.
        // 3.18 × 18.00 = 57.24 por kilo, más 2 × 95.00 = 190.00 por pieza: 247.24.
        $respuesta = $this->aceptarResumen($cuenta, $this->resumen($this->direccionDe($cuenta), datos: [
            'prendas' => [
                ['prenda' => $this->prenda('Prenda de prueba A', 'Normal')->id_publico, 'piezas' => 3],
                ['prenda' => $this->prenda('Prenda de prueba A', 'Gruesa')->id_publico, 'piezas' => 2],
                ['prenda' => strtoupper($this->prenda('Pieza de prueba C', 'Grande')->id_publico), 'piezas' => 2],
            ],
            'kilos' => 1,
        ]))->assertCreated();

        $respuesta
            ->assertJsonPath('pedido.servicios.0.cantidad_estimada', '3.18')
            ->assertJsonPath('pedido.servicios.0.cantidad_otras_prendas', '1.00')
            ->assertJsonPath('pedido.servicios.0.monto_estimado', '57.24')
            ->assertJsonPath('pedido.monto_estimado', '247.24')
            ->assertJsonPath('pedido.envio', null)
            ->assertJsonPath('pedido.prendas', [
                ['nombre' => 'Prenda de prueba A', 'variante' => 'Normal', 'forma_cobro' => 'kilo', 'piezas' => 3, 'peso_kg' => '0.325', 'precio_pieza' => null, 'monto' => null],
                ['nombre' => 'Prenda de prueba A', 'variante' => 'Gruesa', 'forma_cobro' => 'kilo', 'piezas' => 2, 'peso_kg' => '0.600', 'precio_pieza' => null, 'monto' => null],
                ['nombre' => 'Pieza de prueba C', 'variante' => 'Grande', 'forma_cobro' => 'pieza', 'piezas' => 2, 'peso_kg' => null, 'precio_pieza' => '95.00', 'monto' => '190.00'],
            ]);

        $pedido = Pedido::sole();
        $this->assertSame('247.24', $pedido->monto_estimado);
        $this->assertSame(3, $pedido->prendas()->count());
        $this->assertSame([$pedido->id_plazas], $pedido->prendas()->distinct()->pluck('id_plazas')->all());
    }

    #[TestDox('confirmacion-E19: con el lavado en seco por kilo (P8 c), sus prendas de tintorería van por pieza con su precio de la libreta y los kilos de otras prendas por el precio por kilo del seco de la lavandería (C-299); una prenda de lavandería no es del seco')]
    public function test_confirmacion_e19_el_lavado_en_seco_por_kilo(): void
    {
        // El lavado en seco como lo registra la lavandería desde P8 c: por kilo, aquí a $30.00 el kilo (inventado).
        $this->lavanderia->servicios()->create([
            'id_tipos_servicio' => TipoServicio::query()->where('codigo', TipoServicio::SECO)->sole()->getKey(),
            'id_unidades_medida' => UnidadMedida::query()->where('codigo', UnidadMedida::KILO)->sole()->getKey(),
            'precio' => '30.00',
            'activo' => true,
        ]);
        $cuenta = $this->cuentaDeUsuario();
        $deTintoreria = $this->prenda('Prenda de tintorería D', 'Normal');

        // 2 × 117.00 = 234.00 por pieza, más 1.5 kg de otras prendas × 30.00 = 45.00: 279.00.
        $this->aceptarResumen($cuenta, $this->resumen($this->direccionDe($cuenta), datos: [
            'servicio' => TipoServicio::SECO,
            'prendas' => [['prenda' => $deTintoreria->id_publico, 'piezas' => 2]],
            'kilos' => 1.5,
        ]))
            ->assertCreated()
            ->assertJsonPath('pedido.servicios.0.cantidad_estimada', '1.50')
            ->assertJsonPath('pedido.servicios.0.cantidad_otras_prendas', '1.50')
            ->assertJsonPath('pedido.servicios.0.monto_estimado', '45.00')
            ->assertJsonPath('pedido.monto_estimado', '279.00')
            ->assertJsonPath('pedido.prendas.0.forma_cobro', Prenda::POR_PIEZA)
            ->assertJsonPath('pedido.prendas.0.monto', '234.00');

        $this->aceptarResumen($cuenta, $this->resumen($this->direccionDe($cuenta), datos: [
            'servicio' => TipoServicio::SECO,
            'prendas' => [['prenda' => $this->prenda('Prenda de prueba B')->id_publico, 'piezas' => 1]],
            'kilos' => null,
        ]))
            ->assertUnprocessable()
            ->assertJsonPath('errors', ['prendas.0.prenda' => ['Esa prenda no es de este servicio.']]);
        $this->assertSame(1, Pedido::query()->count());
    }

    #[TestDox('confirmacion-E19: solo con prendas por pieza el servicio no lleva kilos y el precio estimado es el de las piezas')]
    public function test_confirmacion_e19_solo_piezas(): void
    {
        $cuenta = $this->cuentaDeUsuario();

        $this->aceptarResumen($cuenta, $this->resumen($this->direccionDe($cuenta), datos: [
            'prendas' => [['prenda' => $this->prenda('Pieza de prueba C', 'Grande')->id_publico, 'piezas' => 1]],
            'kilos' => null,
        ]))
            ->assertCreated()
            ->assertJsonPath('pedido.servicios.0.cantidad_estimada', null)
            ->assertJsonPath('pedido.servicios.0.monto_estimado', null)
            ->assertJsonPath('pedido.monto_estimado', '95.00');
    }

    #[TestDox('confirmacion-E19: solo con prendas por kilo, sin otras prendas, los kilos son los teóricos')]
    public function test_confirmacion_e19_solo_prendas_por_kilo(): void
    {
        $cuenta = $this->cuentaDeUsuario();

        $this->aceptarResumen($cuenta, $this->resumen($this->direccionDe($cuenta), datos: [
            'prendas' => [['prenda' => $this->prenda('Prenda de prueba B')->id_publico, 'piezas' => 4]],
            'kilos' => null,
        ]))
            ->assertCreated()
            ->assertJsonPath('pedido.servicios.0.cantidad_estimada', '4.00')
            ->assertJsonPath('pedido.servicios.0.cantidad_otras_prendas', null)
            ->assertJsonPath('pedido.monto_estimado', '72.00');
    }

    #[TestDox('confirmacion-E19: si después cambian el catálogo o sus precios, el pedido conserva la copia de sus prendas y su precio estimado')]
    public function test_confirmacion_e19_la_copia_no_cambia_con_el_catalogo(): void
    {
        $cuenta = $this->cuentaDeUsuario();
        $c = $this->prenda('Pieza de prueba C', 'Grande');
        $this->aceptarResumen($cuenta, $this->resumen($this->direccionDe($cuenta), datos: [
            'prendas' => [['prenda' => $c->id_publico, 'piezas' => 1]],
            'kilos' => null,
        ]))->assertCreated();

        $c->update(['precio_pieza' => '300.00', 'nombre' => 'Otro nombre']);

        $pedido = Pedido::sole();
        $this->assertSame('95.00', $pedido->prendas()->sole()->precio_pieza);
        $this->assertSame('Pieza de prueba C', $pedido->prendas()->sole()->nombre);
        $this->assertSame('95.00', $pedido->fresh()->monto_estimado);
    }

    #[TestDox('confirmacion-E17: sin prendas ni kilos, una prenda de otro servicio, de otro grupo, inactiva o que no existe, repetida, o con piezas fuera de 1 a 99, el resumen se rechaza con su motivo y no se crea el pedido')]
    public function test_confirmacion_e17_las_prendas_que_no_sirven_se_rechazan(): void
    {
        $cuenta = $this->cuentaDeUsuario();
        $casa = $this->direccionDe($cuenta);
        $a = $this->prenda('Prenda de prueba A', 'Normal')->id_publico;
        $inactiva = $this->prenda('Prenda de prueba B');
        $inactiva->update(['activo' => false]);
        $deTintoreria = $this->prenda('Prenda de tintorería D', 'Normal')->id_publico;

        $casos = [
            [['prendas' => [], 'kilos' => null], 'kilos', 'Agrega tus prendas o los kilos aproximados de otras prendas.'],
            [['prendas' => [['prenda' => $deTintoreria, 'piezas' => 1]]], 'prendas.0.prenda', 'Esa prenda no es de este servicio.'],
            [['prendas' => [['prenda' => $inactiva->id_publico, 'piezas' => 1]]], 'prendas.0.prenda', 'Esa prenda no es de este servicio.'],
            [['prendas' => [['prenda' => '01jd8x6m3v2c9q4w5e7r8t0y00', 'piezas' => 1]]], 'prendas.0.prenda', 'Esa prenda no es de este servicio.'],
            [['prendas' => [['prenda' => $a, 'piezas' => 1], ['prenda' => $a, 'piezas' => 2]]], 'prendas.0.prenda', 'Esa prenda ya está en el pedido.'],
            [['prendas' => [['prenda' => $a, 'piezas' => 0]]], 'prendas.0.piezas', 'Las piezas de cada prenda van de 1 a 99.'],
            [['prendas' => [['prenda' => $a, 'piezas' => 100]]], 'prendas.0.piezas', 'Las piezas de cada prenda van de 1 a 99.'],
            [['prendas' => [['prenda' => $a]]], 'prendas.0.piezas', 'Las piezas de cada prenda van de 1 a 99.'],
            [['prendas' => 'tres camisas'], 'prendas', 'Las prendas van en una lista.'],
        ];

        foreach ($casos as [$datos, $campo, $motivo]) {
            $this->aceptarResumen($cuenta, $this->resumen($casa, datos: ['kilos' => null, ...$datos]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors([$campo => $motivo]);
        }

        $this->assertSame(0, Pedido::count());
    }

    #[TestDox('confirmacion-E19: el cobro del pedido con prendas es su precio estimado, y la lavandería ve qué prendas y cuántas recoge')]
    public function test_confirmacion_e19_el_cobro_y_lo_que_ve_la_lavanderia(): void
    {
        $cuenta = $this->cuentaDeUsuario();
        $id = $this->aceptarResumen($cuenta, $this->resumen($this->direccionDe($cuenta), datos: [
            'prendas' => [
                ['prenda' => $this->prenda('Prenda de prueba B')->id_publico, 'piezas' => 2],
                ['prenda' => $this->prenda('Pieza de prueba C', 'Grande')->id_publico, 'piezas' => 1],
            ],
            'kilos' => 1.5,
        ]))->assertCreated()->json('pedido.id_publico');

        // 2 × 1.000 + 1.5 = 3.5 kg × 18.00 = 63.00, más 95.00: 158.00.
        $this->app['auth']->forgetGuards();
        $this->withToken($cuenta->createToken('app')->plainTextToken)
            ->postJson('/api/pagos/checkout', ['pedido' => $id])
            ->assertOk()
            ->assertJsonPath('pago.monto', '158.00');
        $this->assertSame('158.00', Pago::sole()->monto);

        $pedido = Pedido::query()->where('id_publico', $id)->sole();
        $this->assertSame(
            [
                ['nombre' => 'Prenda de prueba B', 'variante' => '', 'piezas' => 2],
                ['nombre' => 'Pieza de prueba C', 'variante' => 'Grande', 'piezas' => 1],
            ],
            PedidoDeLaLavanderiaResource::delPedido($pedido)->resolve()['prendas'],
        );
    }

    #[TestDox('confirmacion-E18: el catálogo de prendas, con la sesión del usuario: las activas, en el orden de la libreta, con su grupo, su forma de cobro y su peso o su precio; sin sesión o sin el rol, no')]
    public function test_confirmacion_e18_el_catalogo_para_la_app(): void
    {
        $this->prenda('Prenda de prueba B')->update(['activo' => false]);
        $cuenta = $this->cuentaDeUsuario();

        $prendas = $this->withToken($cuenta->createToken('app')->plainTextToken)
            ->getJson('/api/catalogos/prendas')
            ->assertOk()
            ->json('prendas');

        $this->assertSame(
            [
                ['lavanderia', 'Prenda de prueba A', 'Normal', 'kilo', '0.325', null],
                ['lavanderia', 'Prenda de prueba A', 'Gruesa', 'kilo', '0.600', null],
                ['lavanderia', 'Pieza de prueba C', 'Grande', 'pieza', null, '95.00'],
                ['tintoreria', 'Prenda de tintorería D', 'Normal', 'pieza', null, '117.00'],
            ],
            array_map(fn (array $p): array => [$p['grupo'], $p['nombre'], $p['variante'], $p['forma_cobro'], $p['peso_kg'], $p['precio_pieza']], $prendas),
        );
        $this->assertSame(Prenda::query()->where('nombre', 'Pieza de prueba C')->value('id_publico'), $prendas[2]['id_publico']);
        $this->assertSame(['id_publico', 'grupo', 'nombre', 'variante', 'forma_cobro', 'peso_kg', 'precio_pieza'], array_keys($prendas[0]));

        $this->app['auth']->forgetGuards();
        $this->withoutToken()->getJson('/api/catalogos/prendas')->assertUnauthorized();
        $socio = Usuario::factory()->conRol(Rol::LAVANDERIA)->create();
        $this->app['auth']->forgetGuards();
        $this->withToken($socio->createToken('app')->plainTextToken)->getJson('/api/catalogos/prendas')->assertForbidden();
    }
}
