<?php

namespace Tests\Feature\Confirmacion;

use App\Models\Pedido;
use App\Models\TipoServicio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\Confirmacion\Soporte\PrendasDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * Los kilos que la persona calcula que lleva y el precio estimado del pedido (C-296): el contrato cobra por kilo
 * ("precios por kilo", NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3, Módulo A #5) y pide un "precio estimado" en el
 * resumen (Módulo A #9). Al aceptar el resumen, el servidor valida los kilos con el mínimo, el máximo y el paso de
 * config/pedidos.php, y guarda el precio estimado, kilos por precio por kilo, que calcula la base, sin el envío. El
 * perfil de la lavandería le da a la app los mismos límites.
 *
 * Los límites de omisión son provisionales (1, 50 y 0.5): las pruebas que dependen de ellos los fijan en la
 * configuración. Los kilos y los precios son de prueba.
 *
 * Escenarios: confirmacion-E16 y confirmacion-E17 · Spec: openspec/changes/resumen-y-confirmacion/specs/confirmacion/spec.md
 * · Tarea 3.1
 */
class KilosEstimadosTest extends TestCase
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
        config(['pedidos.kilos' => ['minimo' => '1', 'maximo' => '50', 'paso' => '0.5']]);
    }

    /**
     * @return array<string, array{0: int|float|string, 1: string, 2: string, 3: string}>
     */
    public static function kilosYPrecios(): array
    {
        return [
            'un kilo' => [1, '18.00', '1.00', '18.00'],
            'kilos con medio' => [5.5, '18.00', '5.50', '99.00'],
            'en texto' => ['12.5', '18.00', '12.50', '225.00'],
            'el máximo' => [50, '18.00', '50.00', '900.00'],
            // 2.5 × 18.25 = 45.625: la base redondea al centavo, la mitad hacia arriba.
            'con centavos que redondear' => [2.5, '18.25', '2.50', '45.63'],
        ];
    }

    #[DataProvider('kilosYPrecios')]
    #[TestDox('confirmacion-E16: con $kilos kilos a $precio por kilo, el pedido guarda esos kilos y su precio estimado es kilos por precio, sin el envío')]
    public function test_confirmacion_e16_el_precio_estimado_es_kilos_por_precio_por_kilo(
        int|float|string $kilos,
        string $precio,
        string $guardados,
        string $estimado,
    ): void {
        $this->servicio->update(['precio' => $precio]);
        $cuenta = $this->cuentaDeUsuario();

        $this->aceptarResumen($cuenta, $this->resumen($this->direccionDe($cuenta), datos: ['kilos' => $kilos]))
            ->assertCreated()
            ->assertJsonPath('pedido.servicios.0.cantidad_estimada', $guardados)
            ->assertJsonPath('pedido.servicios.0.precio_unitario', $precio)
            ->assertJsonPath('pedido.servicios.0.monto_estimado', $estimado)
            ->assertJsonPath('pedido.monto_estimado', $estimado)
            // El envío sigue sin precio (DD-019, DD-025): ni se suma ni se inventa.
            ->assertJsonPath('pedido.envio', null);

        $pedido = Pedido::sole();
        $this->assertSame($estimado, $pedido->monto_estimado);
        $this->assertSame($guardados, $pedido->servicios()->sole()->cantidad_estimada);
    }

    #[TestDox('confirmacion-E16: el precio estimado es el de la lavandería al aceptar el resumen; si después cambia su precio, el pedido no cambia')]
    public function test_confirmacion_e16_el_precio_estimado_no_cambia_con_el_precio_de_la_lavanderia(): void
    {
        $cuenta = $this->cuentaDeUsuario();
        $this->aceptarResumen($cuenta, $this->resumen($this->direccionDe($cuenta)))->assertCreated();

        $this->servicio->update(['precio' => '30.00']);

        $pedido = Pedido::sole()->fresh();
        $this->assertSame(self::PRECIO_ESTIMADO_DE_PRUEBA, $pedido->monto_estimado);
        $this->assertSame(self::PRECIO_POR_KILO, $pedido->servicios()->sole()->precio_unitario);
    }

    /**
     * @return array<string, array{0: mixed, 1: string}>
     */
    public static function kilosQueNoSirven(): array
    {
        return [
            // Sin prendas del catálogo, los kilos de otras prendas son obligatorios (C-298).
            'sin kilos ni prendas' => [null, 'Agrega tus prendas o los kilos aproximados de otras prendas.'],
            'en blanco' => ['', 'Agrega tus prendas o los kilos aproximados de otras prendas.'],
            'texto' => ['cinco', 'Los kilos van en número.'],
            'una lista' => [[5], 'Los kilos van en número.'],
            'cero' => [0, 'Los kilos van de 1 a 50.'],
            'negativos' => [-2, 'Los kilos van de 1 a 50.'],
            'debajo del mínimo' => [0.5, 'Los kilos van de 1 a 50.'],
            'arriba del máximo' => [50.5, 'Los kilos van de 1 a 50.'],
            'fuera del paso' => [2.25, 'Los kilos van de 0.5 en 0.5.'],
            'con tres decimales' => ['2.505', 'Los kilos van con hasta dos decimales.'],
        ];
    }

    #[DataProvider('kilosQueNoSirven')]
    #[TestDox('confirmacion-E17: con $_dataName, el resumen se rechaza en el campo kilos con su motivo y no se crea el pedido')]
    public function test_confirmacion_e17_los_kilos_que_no_sirven_se_rechazan(mixed $kilos, string $motivo): void
    {
        $cuenta = $this->cuentaDeUsuario();
        $resumen = $this->resumen($this->direccionDe($cuenta), datos: ['kilos' => $kilos]);

        $this->aceptarResumen($cuenta, $resumen)
            ->assertUnprocessable()
            ->assertJsonPath('errors.kilos', [$motivo])
            ->assertJsonPath('message', $motivo);

        $this->assertSame(0, Pedido::count());
    }

    #[TestDox('confirmacion-E17: el mínimo, el máximo y el paso salen de la configuración, y los motivos los nombran')]
    public function test_confirmacion_e17_los_limites_salen_de_la_configuracion(): void
    {
        config(['pedidos.kilos' => ['minimo' => '3', 'maximo' => '12', 'paso' => '1.5']]);
        $cuenta = $this->cuentaDeUsuario();
        $casa = $this->direccionDe($cuenta);

        foreach ([[1.5, 'Los kilos van de 3 a 12.'], [13.5, 'Los kilos van de 3 a 12.'], [4, 'Los kilos van de 1.5 en 1.5.']] as [$kilos, $motivo]) {
            $this->aceptarResumen($cuenta, $this->resumen($casa, datos: ['kilos' => $kilos]))
                ->assertUnprocessable()
                ->assertJsonPath('errors.kilos', [$motivo]);
        }
        $this->assertSame(0, Pedido::count());

        $this->aceptarResumen($cuenta, $this->resumen($casa, datos: ['kilos' => 4.5]))
            ->assertCreated()
            ->assertJsonPath('pedido.monto_estimado', '81.00');
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function configuracionesQueNoSirven(): array
    {
        return [
            'sin paso' => [['minimo' => '1', 'maximo' => '50', 'paso' => null]],
            'paso en cero' => [['minimo' => '1', 'maximo' => '50', 'paso' => '0']],
            'un texto' => [['minimo' => 'uno', 'maximo' => '50', 'paso' => '0.5']],
            'mínimo arriba del máximo' => [['minimo' => '60', 'maximo' => '50', 'paso' => '0.5']],
            'mínimo fuera del paso' => [['minimo' => '1.25', 'maximo' => '50', 'paso' => '0.5']],
            'tres decimales' => [['minimo' => '1', 'maximo' => '50', 'paso' => '0.125']],
        ];
    }

    #[DataProvider('configuracionesQueNoSirven')]
    #[TestDox('confirmacion-E17: si la configuración de los kilos no sirve ($_dataName), el servidor no crea pedidos y responde 503, y el perfil de la lavandería se muestra sin límites')]
    public function test_confirmacion_e17_sin_configuracion_que_sirva_no_se_crean_pedidos(array $kilos): void
    {
        config(['pedidos.kilos' => $kilos]);
        $cuenta = $this->cuentaDeUsuario();

        $this->aceptarResumen($cuenta, $this->resumen($this->direccionDe($cuenta)))
            ->assertStatus(503)
            ->assertExactJson(['message' => 'Todavía no se pueden crear pedidos.']);
        $this->assertSame(0, Pedido::count());

        $this->app['auth']->forgetGuards();
        $this->withToken($cuenta->createToken('app')->plainTextToken)
            ->getJson('/api/lavanderias/'.$this->lavanderia->id_publico)
            ->assertOk()
            ->assertJsonPath('lavanderia.kilos', null);
    }

    #[TestDox('confirmacion-E16: el perfil de la lavandería le da a la app el mínimo, el máximo y el paso de los kilos, en texto con dos decimales, los mismos que valida el pedido')]
    public function test_confirmacion_e16_el_perfil_da_los_limites_de_los_kilos(): void
    {
        $cuenta = $this->cuentaDeUsuario();

        $this->withToken($cuenta->createToken('app')->plainTextToken)
            ->getJson('/api/lavanderias/'.$this->lavanderia->id_publico)
            ->assertOk()
            ->assertJsonPath('lavanderia.kilos', ['minimo' => '1.00', 'maximo' => '50.00', 'paso' => '0.50']);

        config(['pedidos.kilos' => ['minimo' => '2', 'maximo' => '20', 'paso' => '1']]);
        $this->app['auth']->forgetGuards();

        $this->withToken($cuenta->createToken('app')->plainTextToken)
            ->getJson('/api/lavanderias/'.$this->lavanderia->id_publico)
            ->assertJsonPath('lavanderia.kilos', ['minimo' => '2.00', 'maximo' => '20.00', 'paso' => '1.00']);
    }

    #[TestDox('confirmacion-E16: los valores de omisión de config/pedidos.php son 1, 50 y 0.5 kilos, provisionales y técnicos (DD-012, DD-025): los mismos que usa la app si el perfil no los trae')]
    public function test_confirmacion_e16_los_valores_de_omision(): void
    {
        $archivo = (string) file_get_contents(config_path('pedidos.php'));

        $this->assertStringContainsString("env('PEDIDOS_KILOS_MINIMO', '1')", $archivo);
        $this->assertStringContainsString("env('PEDIDOS_KILOS_MAXIMO', '50')", $archivo);
        $this->assertStringContainsString("env('PEDIDOS_KILOS_PASO', '0.5')", $archivo);
        $this->assertStringContainsString('PROVISIONALES', $archivo);
    }

    #[TestDox('confirmacion-E19: un servicio que no se cobra por kilo, como el lavado en seco, no se pide por kilos: se rechaza en servicio; con sus prendas de tintorería por pieza, sí (C-299)')]
    public function test_confirmacion_e16_un_servicio_que_no_es_por_kilo_se_rechaza(): void
    {
        // Una unidad de prueba por pieza: la que tendría el lavado en seco si DD-010 se la cambiara (hoy es por kilo,
        // P8 c; PrendasDelPedidoTest prueba el seco por kilo).
        $pieza = DB::table('unidades_medida')->insertGetId(
            ['codigo' => 'pieza_de_prueba', 'nombre' => 'pieza', 'created_at' => now(), 'updated_at' => now()],
            'id_unidades_medida',
        );
        $this->lavanderia->servicios()->create([
            'id_tipos_servicio' => TipoServicio::where('codigo', 'seco')->sole()->getKey(),
            'id_unidades_medida' => $pieza,
            'precio' => '40.00',
            'activo' => true,
        ]);
        $cuenta = $this->cuentaDeUsuario();

        $this->aceptarResumen($cuenta, $this->resumen($this->direccionDe($cuenta), datos: ['servicio' => 'seco']))
            ->assertUnprocessable()
            ->assertJsonPath('errors.servicio', ['Ese servicio no se cobra por kilo: agrega tus prendas por pieza.']);

        $this->assertSame(0, Pedido::count());

        $this->cargarPrendasDePrueba();
        $deTintoreria = $this->prenda('Prenda de tintorería D', 'Normal');

        $this->aceptarResumen($cuenta, $this->resumen($this->direccionDe($cuenta), datos: [
            'servicio' => 'seco',
            'kilos' => null,
            'prendas' => [['prenda' => $deTintoreria->id_publico, 'piezas' => 2]],
        ]))
            ->assertCreated()
            ->assertJsonPath('pedido.servicios.0.cantidad_estimada', null)
            ->assertJsonPath('pedido.monto_estimado', '234.00');
    }
}
