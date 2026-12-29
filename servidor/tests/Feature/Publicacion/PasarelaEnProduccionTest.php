<?php

namespace Tests\Feature\Publicacion;

use App\Cobro\PasarelaStripe;
use App\Models\ClientePasarela;
use App\Models\EventoPasarela;
use App\Models\Pago;
use App\Models\Pedido;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\Pago\Soporte\CargasDeStripe;
use Tests\Feature\Pago\Soporte\CobrosDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\Feature\Publicacion\Soporte\VariablesDelEntorno;
use Tests\TestCase;

/**
 * La pasarela con la configuración de producción (NSV-2026-001-v8.pdf:21:ANEXO A, Sección A.4.3; ADR-0012 y ADR-0024):
 * la orden va a Stripe con la llave de producción del entorno, una llave de prueba no cobra, y los avisos entran por https
 * con su firma validada, como en el modo de prueba.
 *
 * Las llaves son inventadas: solo su prefijo, sk_live_ o sk_test_, es como el de Stripe. Ninguna petición sale a la red.
 * Las llaves reales de la cuenta de EL CLIENTE y el endpoint en el panel de Stripe van con el despliegue (tarea 1.3).
 *
 * Escenario: publicacion-E14 · Spec: openspec/changes/publicacion/specs/publicacion/spec.md · Tarea 5.1
 */
class PasarelaEnProduccionTest extends TestCase
{
    use AgendaDePrueba;
    use CobrosDePrueba;
    use LavanderiasDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;
    use VariablesDelEntorno;

    private const SERVIDOR = 'https://dominio.prueba.test';

    private const LLAVE_DE_PRODUCCION = 'sk_live_llave-inventada';

    private const LLAVE_DE_AVISOS = 'llave-de-avisos-inventada';

    private const NO_DISPONIBLE = ['message' => 'El pago no está disponible por ahora.'];

    private Pedido $pedido;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake([PasarelaStripe::URL_DE_LA_API.'/v1/checkout/sessions' => Http::response(CargasDeStripe::sesion())]);
        $this->prepararPedido();
        $this->pedido = $this->pedidoPorPagar();
        ClientePasarela::query()->create([
            'id_usuarios' => $this->pedido->id_usuarios,
            'pasarela' => Pago::PASARELA_STRIPE,
            'id_pasarela_cliente' => CargasDeStripe::CLIENTE,
        ]);
        $this->enProduccionCon(self::LLAVE_DE_PRODUCCION);
    }

    #[TestDox('publicacion-E14: con la configuración de producción, la orden de pago va a Stripe con la llave de producción del entorno')]
    public function test_publicacion_e14_la_orden_va_a_stripe_con_la_llave_de_produccion(): void
    {
        $this->pedirPagar()->assertOk()->assertJsonPath('checkout.url', CargasDeStripe::URL_DEL_CHECKOUT);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $peticion): bool => $peticion->hasHeader('Authorization', 'Bearer '.self::LLAVE_DE_PRODUCCION));
        $this->assertSame(Pago::PASARELA_STRIPE, $this->pedido->cobro()->sole()->pasarela);
    }

    #[TestDox('publicacion-E14: en producción, una llave de prueba de Stripe, secreta o restringida, no cobra: el pago no está disponible y nada sale a Stripe; fuera de producción, sí cobra en su sandbox')]
    public function test_publicacion_e14_en_produccion_no_cobra_una_llave_de_prueba(): void
    {
        foreach (['sk_test_llave-inventada', 'rk_test_llave-inventada'] as $llave) {
            $this->enProduccionCon($llave);
            $this->pedirPagar()->assertStatus(503)->assertExactJson(self::NO_DISPONIBLE);
        }
        Http::assertNothingSent();

        $this->app->detectEnvironment(fn (): string => 'staging');
        $this->pedirPagar()->assertOk();
        Http::assertSentCount(1);
    }

    #[TestDox('publicacion-E14: el aviso de Stripe llega al servidor de producción por https con su firma y confirma el pedido; con otra firma, o por http, no se procesa ni se guarda')]
    public function test_publicacion_e14_el_aviso_de_produccion_va_por_https_y_con_su_firma(): void
    {
        $this->pedirPagar()->assertOk();
        $cobro = $this->pedido->cobro()->sole();
        $cuerpo = CargasDeStripe::evento('checkout.session.completed', CargasDeStripe::sesion(
            centavos: (int) round((float) $cobro->monto * 100),
            estado: 'complete',
            estadoDelPago: 'paid',
            metadata: ['pago' => $cobro->id_publico],
            pago: CargasDeStripe::PAGO,
        ));
        $firma = CargasDeStripe::firma($cuerpo, self::LLAVE_DE_AVISOS, CarbonImmutable::now()->getTimestamp());
        $otraFirma = CargasDeStripe::firma($cuerpo, 'otra-llave-inventada', CarbonImmutable::now()->getTimestamp());

        $this->mandarAviso('http://dominio.prueba.test', $cuerpo, $firma)->assertForbidden();
        $this->mandarAviso(self::SERVIDOR, $cuerpo, $otraFirma)->assertUnauthorized();
        $this->assertSame(0, EventoPasarela::query()->count());
        $this->assertNull($this->pedido->fresh()->folio);

        $this->mandarAviso(self::SERVIDOR, $cuerpo, $firma)->assertOk();
        $this->assertSame(Pago::PAGADO, $cobro->fresh()->estado);
        $this->assertNotNull($this->pedido->fresh()->folio);
    }

    /**
     * El servidor con la configuración de producción y esa llave de Stripe en su entorno.
     */
    private function enProduccionCon(string $llave): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        config(['app.solo_https' => true, 'app.url' => self::SERVIDOR, 'app.debug' => false]);
        $this->configuracionDelEntorno('pasarela', [
            'PASARELA' => PasarelaStripe::CODIGO,
            'PASARELA_STRIPE_LLAVE' => $llave,
            'PASARELA_STRIPE_LLAVE_AVISOS' => self::LLAVE_DE_AVISOS,
        ]);
    }

    private function pedirPagar(): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->pedido->usuario->createToken('app')->plainTextToken)
            ->postJson(self::SERVIDOR.'/api/pagos/checkout', ['pedido' => $this->pedido->id_publico]);
    }

    private function mandarAviso(string $servidor, string $cuerpo, string $firma): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withoutToken()->call(
            'POST',
            "{$servidor}/api/pasarela/avisos",
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $firma],
            content: $cuerpo,
        );
    }
}
