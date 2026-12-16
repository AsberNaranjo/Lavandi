<?php

namespace Tests\Feature\Confirmacion;

use App\Models\Pedido;
use App\Models\PedidoServicio;
use App\Models\Usuario;
use App\Pedidos\MontoMinimo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * El monto mínimo del pedido (config/pedidos.php, monto_minimo; App\Pedidos\MontoMinimo): un pedido cuyo precio
 * estimado queda debajo no se crea, porque la pasarela no daría su checkout, y el perfil de la lavandería le da a la app
 * el mismo mínimo para que lo diga antes del resumen. Por omisión es el cobro mínimo de la pasarela en pesos mexicanos
 * (grado E, SIN VERIFICAR); no es un dato del negocio (DD-012, DD-025).
 *
 * La lavandería de prueba cobra el lavado estándar a $18.00 el kilo. Los montos son de prueba.
 *
 * Escenario: confirmacion-E20 · Spec: openspec/changes/resumen-y-confirmacion/specs/confirmacion/spec.md · Tarea 3.8
 */
class MontoMinimoTest extends TestCase
{
    use AgendaDePrueba;
    use LavanderiasDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedido();
        config(['pedidos.kilos' => ['minimo' => '1', 'maximo' => '50', 'paso' => '0.5']]);
    }

    #[TestDox('confirmacion-E20: un pedido cuyo precio estimado queda debajo del monto mínimo se rechaza en "monto" con el mínimo en el mensaje, y no se crea nada')]
    public function test_confirmacion_e20_debajo_del_minimo_no_se_crea(): void
    {
        config(['pedidos.monto_minimo' => '50.00']);
        $cuenta = $this->cuentaDeUsuario();

        // 2 × 18.00 = 36.00, debajo de 50.00.
        $this->aceptarResumen($cuenta, $this->resumen($this->direccionDe($cuenta), datos: ['kilos' => 2]))
            ->assertUnprocessable()
            ->assertJsonPath('errors', ['monto' => ['El pedido mínimo es de $50.00; agrega más prendas.']]);

        $this->assertSame(0, Pedido::query()->count());
        $this->assertSame(0, PedidoServicio::query()->count());
    }

    #[TestDox('confirmacion-E20: un pedido justo en el monto mínimo, o arriba, sí se crea')]
    public function test_confirmacion_e20_en_el_minimo_se_crea(): void
    {
        config(['pedidos.monto_minimo' => '36']);
        $cuenta = $this->cuentaDeUsuario();

        $this->aceptarResumen($cuenta, $this->resumen($this->direccionDe($cuenta), datos: ['kilos' => 2]))
            ->assertCreated()
            ->assertJsonPath('pedido.monto_estimado', '36.00');
        $this->aceptarResumen($cuenta, $this->resumen($this->direccionDe($cuenta), datos: ['kilos' => 2.5]))
            ->assertCreated()
            ->assertJsonPath('pedido.monto_estimado', '45.00');
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function sinMinimo(): array
    {
        return [
            'vacío' => [''],
            'nulo' => [null],
            'cero' => ['0'],
            'negativo' => ['-10'],
            'no es número' => ['diez'],
            'más de dos decimales' => ['10.001'],
        ];
    }

    #[DataProvider('sinMinimo')]
    #[TestDox('confirmacion-E20: si la configuración del mínimo no sirve ($_dataName), no hay mínimo: el pedido se crea y el perfil lo manda en null')]
    public function test_confirmacion_e20_sin_minimo(mixed $valor): void
    {
        config(['pedidos.monto_minimo' => $valor]);
        $cuenta = $this->cuentaDeUsuario();

        $this->assertNull(MontoMinimo::configurado());
        $this->aceptarResumen($cuenta, $this->resumen($this->direccionDe($cuenta), datos: ['kilos' => 1]))->assertCreated();
        $this->perfilCon($cuenta)->assertJsonPath('lavanderia.monto_minimo', null);
    }

    #[TestDox('confirmacion-E20: el perfil de la lavandería le da a la app el monto mínimo, en texto con dos decimales, el mismo que valida el pedido')]
    public function test_confirmacion_e20_el_perfil_da_el_minimo(): void
    {
        $cuenta = $this->cuentaDeUsuario();

        $this->perfilCon($cuenta)->assertOk()->assertJsonPath('lavanderia.monto_minimo', '10.00');

        config(['pedidos.monto_minimo' => '25.5']);
        $this->app['auth']->forgetGuards();
        $this->perfilCon($cuenta)->assertJsonPath('lavanderia.monto_minimo', '25.50');
    }

    #[TestDox('confirmacion-E20: por omisión el mínimo es 10.00, el cobro mínimo de la pasarela en pesos mexicanos, citado como grado E sin verificar y marcado provisional')]
    public function test_confirmacion_e20_el_valor_de_omision(): void
    {
        $archivo = (string) file_get_contents(config_path('pedidos.php'));

        $this->assertStringContainsString("env('PEDIDOS_MONTO_MINIMO', '10.00')", $archivo);
        $this->assertStringContainsString('docs.stripe.com/currencies', $archivo);
        $this->assertStringContainsString('SIN VERIFICAR', $archivo);
        $this->assertStringContainsString('PROVISIONAL', $archivo);
    }

    private function perfilCon(Usuario $cuenta): TestResponse
    {
        return $this->withToken($cuenta->createToken('app')->plainTextToken)
            ->getJson('/api/lavanderias/'.$this->lavanderia->id_publico);
    }
}
