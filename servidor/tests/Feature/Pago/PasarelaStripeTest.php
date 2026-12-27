<?php

namespace Tests\Feature\Pago;

use App\Cobro\AvisoDePasarela;
use App\Cobro\AvisoNoReconocido;
use App\Cobro\CobroQueNoSePaga;
use App\Cobro\EfectoDelAviso;
use App\Cobro\MovimientoDePasarela;
use App\Cobro\PasarelaNoDisponible;
use App\Cobro\Pasarelas;
use App\Cobro\PasarelaStripe;
use App\Cobro\SinDatosDeTarjeta;
use App\Finanzas\ConciliacionConLaPasarela;
use App\Indicadores\Rango;
use App\Models\ClientePasarela;
use App\Models\EventoPasarela;
use App\Models\MovimientoPasarela;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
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
 * La implementación de la interfaz de la pasarela para Stripe, la que reemplaza a Conekta por la Orden de Cambio que
 * Arthur declara autorizada (C-254, C-277; ADR-0024): crea la sesión de Checkout alojada por el monto del cobro, con
 * tarjeta y OXXO, sabe si esa sesión todavía se puede pagar, comprueba la firma de sus avisos, los traduce y lee sus
 * pagos del periodo para la conciliación.
 *
 * Ninguna prueba llama a Stripe: el cliente HTTP es falso y rechaza cualquier petición que no esté simulada. Lo que
 * responde Stripe sale de su documentación pública (Tests\Feature\Pago\Soporte\CargasDeStripe: grado E, SIN
 * VERIFICAR); la tarea 3.3 lo cambia por capturas de su sandbox.
 *
 * Escenarios: pago-E01, pago-E03, pago-E04, pago-E05, pago-E09, pago-E10, pago-E12, pago-E17, pago-E21 y
 * administracion-E20 · Spec: openspec/changes/pago/specs/pago/spec.md · Tareas 3.1 y 3.2
 */
class PasarelaStripeTest extends TestCase
{
    use AgendaDePrueba;
    use CobrosDePrueba;
    use LavanderiasDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;
    use VariablesDelEntorno;

    /** La llave de prueba que este archivo pone en la configuración. No tiene la forma de una de Stripe. */
    private const LLAVE = 'llave-de-prueba-de-stripe';

    /** La llave de prueba con que se firman los avisos. Tampoco tiene la forma de una de Stripe. */
    private const LLAVE_DE_AVISOS = 'llave-de-avisos-de-prueba-de-stripe';

    private const SESIONES = 'https://api.stripe.com/v1/checkout/sessions';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->prepararPedido();
        config([
            'pasarela.pasarela' => PasarelaStripe::CODIGO,
            'pasarela.stripe.llave' => self::LLAVE,
            'pasarela.stripe.llave_avisos' => self::LLAVE_DE_AVISOS,
        ]);
    }

    #[TestDox('pago-E01: con Stripe, la app pide pagar, aunque mande otro monto, y servidor/ crea en Stripe una sesión de Checkout por el monto del cobro, en pesos, con tarjeta y OXXO, la liga al cobro por su id_pasarela_orden y devuelve su URL')]
    public function test_pago_e01_crea_en_stripe_la_sesion_por_el_monto_del_cobro_y_devuelve_su_url(): void
    {
        Http::fake([self::SESIONES => Http::response(CargasDeStripe::sesion())]);
        $pedido = $this->pedidoPorPagar();
        $cobro = $this->cobroPendiente($pedido);
        // A los 7 minutos y medio de una hora en punto: la sesión vence al final del bloque de 10 minutos más una hora.
        $hora = CarbonImmutable::now()->utc()->startOfHour()->addHour();
        $this->travelTo($hora->addMinutes(7)->addSeconds(30));

        $this->pedirCheckout($pedido, ['monto' => '1.00', 'pago' => ['monto' => '1.00', 'estado' => Pago::PAGADO]])
            ->assertOk()
            ->assertJsonPath('checkout.url', CargasDeStripe::URL_DEL_CHECKOUT)
            ->assertJsonPath('checkout.regreso', config('pasarela.regreso'))
            ->assertJsonPath('pago.id_publico', $cobro->id_publico)
            ->assertJsonPath('pago.estado', Pago::PENDIENTE)
            ->assertJsonPath('pago.monto', self::MONTO_DE_PRUEBA);

        $guardado = $cobro->fresh();
        $this->assertSame('stripe', $guardado->pasarela);
        $this->assertSame(CargasDeStripe::SESION, $guardado->id_pasarela_orden);
        $this->assertSame(Pago::PENDIENTE, $guardado->estado);
        $this->assertNull($pedido->fresh()->folio);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $peticion) use ($cobro, $pedido, $hora): bool {
            $this->assertSame('POST', $peticion->method());
            $this->assertSame(self::SESIONES, $peticion->url());
            $this->assertSame(['Bearer '.self::LLAVE], $peticion->header('Authorization'));
            $this->assertSame([PasarelaStripe::VERSION_DE_LA_API], $peticion->header('Stripe-Version'));
            $this->assertTrue($peticion->isForm());

            // Lo que de verdad viaja: el formulario, como lo lee Stripe.
            parse_str($peticion->body(), $sesion);
            $this->assertSame('payment', $sesion['mode']);
            $this->assertSame([[
                'price_data' => ['currency' => 'mxn', 'unit_amount' => '18000', 'product_data' => ['name' => 'Pedido de lavandería']],
                'quantity' => '1',
            ]], $sesion['line_items']);
            $this->assertSame(['card', 'oxxo'], $sesion['allowed_payment_method_types']);
            $this->assertSame(['pago' => $cobro->id_publico], $sesion['metadata']);
            $this->assertSame(['metadata' => ['pago' => $cobro->id_publico]], $sesion['payment_intent_data']);
            // La sesión es del cliente de Stripe de la cuenta, con la casilla para guardar la tarjeta (perfil-usuario-E07;
            // pago-E06). El correo lo toma Checkout del cliente: customer_email ya no va.
            $this->assertSame($this->clienteDe($pedido), $sesion['customer']);
            $this->assertSame(['payment_method_save' => 'enabled'], $sesion['saved_payment_method_options']);
            $this->assertArrayNotHasKey('customer_email', $sesion);
            $this->assertSame('es-419', $sesion['locale']);
            $this->assertSame((string) $hora->addMinutes(70)->getTimestamp(), $sesion['expires_at']);
            // Stripe regresa a una página del servidor, que lleva a la app (DireccionDeRegreso).
            $this->assertSame(url('/pasarela/regreso').'?resultado=exito&pago='.$cobro->id_publico, $sesion['success_url']);
            $this->assertSame(url('/pasarela/regreso').'?resultado=error&pago='.$cobro->id_publico, $sesion['cancel_url']);
            // Ningún monto que mande la app llega a Stripe.
            $this->assertStringNotContainsString('1.00', $peticion->body());

            return true;
        });
    }

    #[TestDox('pago-E01: el monto de la sesión va en centavos, sacados del texto del monto del cobro sin pasar por un flotante')]
    public function test_pago_e01_el_monto_de_la_sesion_va_en_centavos(): void
    {
        Http::fake([self::SESIONES => Http::response(CargasDeStripe::sesion())]);

        $montos = ['180.00' => '18000', '1234.56' => '123456', '0.10' => '10', '0.29' => '29', '99999.99' => '9999999'];

        foreach (array_keys($montos) as $monto) {
            $this->stripe()->crearOrden($this->cobroPendiente($this->pedidoPorPagar(), (string) $monto), CargasDeStripe::CLIENTE);
        }

        $enviados = Http::recorded()->map(function (array $par): string {
            parse_str($par[0]->body(), $sesion);

            return $sesion['line_items'][0]['price_data']['unit_amount'];
        })->all();
        $this->assertSame(array_values($montos), $enviados);
    }

    #[TestDox('pago-E01: crear la sesión lleva una llave de idempotencia por cobro, por la orden que tenía y por bloque de 10 minutos: el reintento del mismo cobro en el mismo bloque manda la misma llave y el mismo cuerpo, y Stripe no crea otra sesión')]
    public function test_pago_e01_crear_la_sesion_lleva_su_llave_de_idempotencia(): void
    {
        Http::fake([self::SESIONES => Http::response(CargasDeStripe::sesion())]);
        $cobro = $this->cobroPendiente($this->pedidoPorPagar());
        $hora = CarbonImmutable::now()->utc()->startOfHour()->addHour();

        $this->travelTo($hora->addMinute());
        $this->stripe()->crearOrden($cobro, CargasDeStripe::CLIENTE);
        $this->travelTo($hora->addMinutes(9)->addSeconds(59));
        $this->stripe()->crearOrden($cobro, CargasDeStripe::CLIENTE);
        // Otro bloque.
        $this->travelTo($hora->addMinutes(10));
        $this->stripe()->crearOrden($cobro, CargasDeStripe::CLIENTE);
        // El mismo bloque, pero el cobro ya tenía otra orden: es otro intento.
        $cobro->forceFill(['pasarela' => Pago::PASARELA_STRIPE, 'id_pasarela_orden' => 'cs_test_otra'])->save();
        $this->stripe()->crearOrden($cobro->fresh(), CargasDeStripe::CLIENTE);

        [$primera, $reintento, $otroBloque, $otraOrden] = Http::recorded()->map(fn (array $par): array => [
            'llave' => $par[0]->header('Idempotency-Key')[0] ?? null,
            'cuerpo' => $par[0]->body(),
        ])->all();

        $this->assertNotNull($primera['llave']);
        $this->assertStringContainsString($cobro->id_publico, $primera['llave']);
        $this->assertLessThanOrEqual(255, strlen($primera['llave']));
        $this->assertSame($primera, $reintento);
        $this->assertNotSame($primera['llave'], $otroBloque['llave']);
        $this->assertNotSame($otroBloque['llave'], $otraOrden['llave']);
    }

    #[TestDox('pago-E01: si el cobro ya tiene en Stripe una sesión abierta y sin vencer, servidor/ la consulta y devuelve esa misma sin crear otra')]
    public function test_pago_e01_si_la_sesion_sigue_abierta_devuelve_la_misma(): void
    {
        $venceEn = CarbonImmutable::now()->addMinutes(30)->getTimestamp();
        Http::fake([
            self::SESIONES => Http::response(CargasDeStripe::sesion(venceEn: $venceEn)),
            self::SESIONES.'/*' => Http::response(CargasDeStripe::sesion(venceEn: $venceEn)),
        ]);
        $pedido = $this->pedidoPorPagar();
        $cobro = $this->cobroPendiente($pedido);

        $primera = $this->pedirCheckout($pedido)->assertOk()->json('checkout.url');
        $segunda = $this->pedirCheckout($pedido)->assertOk()->json('checkout.url');

        $this->assertSame(CargasDeStripe::URL_DEL_CHECKOUT, $primera);
        $this->assertSame($primera, $segunda);
        $this->assertSame(CargasDeStripe::SESION, $cobro->fresh()->id_pasarela_orden);
        $this->assertSame(['POST', 'GET'], Http::recorded()->map(fn (array $par): string => $par[0]->method())->all());
        Http::assertSent(function (Request $peticion): bool {
            if ($peticion->method() !== 'GET') {
                return false;
            }

            parse_str((string) parse_url($peticion->url(), PHP_URL_QUERY), $consulta);

            return str_starts_with($peticion->url(), self::SESIONES.'/'.CargasDeStripe::SESION.'?')
                && $consulta === ['expand' => ['payment_intent']]
                && $peticion->hasHeader('Authorization', 'Bearer '.self::LLAVE);
        });
    }

    #[TestDox('pago-E01: la sesión de Stripe no se puede volver a abrir si venció, si se completó sin un pago que espere o si ya no existe; entonces se crea otra para el mismo cobro')]
    public function test_pago_e01_cuando_la_sesion_de_stripe_ya_no_se_puede_pagar(): void
    {
        $ahora = CarbonImmutable::now()->getTimestamp();
        $casos = [
            'pasó su expires_at' => Http::response(CargasDeStripe::sesion(venceEn: $ahora)),
            'Stripe la venció' => Http::response(CargasDeStripe::sesion(estado: 'expired', venceEn: $ahora + 600)),
            'el vale de OXXO venció' => Http::response(CargasDeStripe::sesion(estado: 'complete', pago: CargasDeStripe::intentoDePago('requires_payment_method'))),
            'el vale de OXXO pasó su fecha' => Http::response(CargasDeStripe::sesion(estado: 'complete', pago: CargasDeStripe::intentoDePago('requires_action', vale: CargasDeStripe::URL_DEL_VALE, valeVenceEn: $ahora))),
            'completa sin el pago expandido' => Http::response(CargasDeStripe::sesion(estado: 'complete', pago: CargasDeStripe::PAGO)),
            'no existe' => Http::response(CargasDeStripe::error('invalid_request_error', 'resource_missing', 'No such checkout.session'), 404),
        ];
        Http::fake([self::SESIONES.'/*' => Http::sequence(array_values($casos))]);

        foreach (array_keys($casos) as $caso) {
            $this->assertNull($this->stripe()->checkoutVigente(CargasDeStripe::SESION), $caso);
        }

        Http::assertSentCount(count($casos));
    }

    #[TestDox('pago-E01 y pago-E12: si la persona ya generó su vale de OXXO y no lo ha pagado, pedir el checkout otra vez devuelve la página de su vale, no una sesión nueva que se pudiera pagar aparte')]
    public function test_pago_e01_e12_con_un_vale_de_oxxo_pendiente_devuelve_el_vale(): void
    {
        Http::fake([self::SESIONES.'/*' => Http::response(CargasDeStripe::sesion(
            estado: 'complete',
            pago: CargasDeStripe::intentoDePago('requires_action', vale: CargasDeStripe::URL_DEL_VALE),
        ))]);
        $pedido = $this->pedidoPorPagar();
        $cobro = $this->cobroDeStripe($pedido);

        $this->pedirCheckout($pedido)->assertOk()->assertJsonPath('checkout.url', CargasDeStripe::URL_DEL_VALE);

        $this->assertSame(CargasDeStripe::SESION, $cobro->fresh()->id_pasarela_orden);
        Http::assertNotSent(fn (Request $peticion): bool => $peticion->method() === 'POST');
    }

    #[TestDox('pago-E21 (I1): una sesión ya pagada en Stripe, o con su pago en proceso, aunque su aviso no haya llegado y ya haya vencido, no abre otra: responde 409 y no crea una segunda orden que cobraría dos veces')]
    public function test_pago_e21_una_sesion_ya_pagada_no_abre_otra(): void
    {
        $vencida = CarbonImmutable::now()->subHour()->getTimestamp();
        Http::fake([
            self::SESIONES.'/cs_test_pagada*' => Http::response(CargasDeStripe::sesion('cs_test_pagada', estado: 'complete', estadoDelPago: 'paid', venceEn: $vencida)),
            self::SESIONES.'/cs_test_en_proceso*' => Http::response(CargasDeStripe::sesion('cs_test_en_proceso', estado: 'complete', pago: CargasDeStripe::intentoDePago('processing'))),
        ]);

        foreach (['cs_test_pagada', 'cs_test_en_proceso'] as $sesion) {
            $pedido = $this->pedidoPorPagar();
            $cobro = $this->cobroDeStripe($pedido, $sesion);

            $this->pedirCheckout($pedido)
                ->assertConflict()
                ->assertExactJson(['message' => CobroQueNoSePaga::pagoPorConfirmar()->getMessage()]);

            $this->assertSame($sesion, $cobro->fresh()->id_pasarela_orden, $sesion);
            $this->assertSame(Pago::PENDIENTE, $cobro->fresh()->estado, $sesion);
        }

        Http::assertNotSent(fn (Request $peticion): bool => $peticion->method() === 'POST');
    }

    #[TestDox('pago-E17: cada petición a Stripe va autenticada con la llave de las variables del entorno, PASARELA_STRIPE_LLAVE, y con otra llave en el entorno va con la otra')]
    public function test_pago_e17_la_peticion_a_stripe_va_con_la_llave_del_entorno(): void
    {
        Http::fake([self::SESIONES => Http::response(CargasDeStripe::sesion())]);

        foreach (['llave-del-entorno-de-prueba', 'llave-de-otro-entorno-de-prueba'] as $llave) {
            $this->configuracionDelEntorno('pasarela', ['PASARELA' => 'stripe', 'PASARELA_STRIPE_LLAVE' => $llave]);

            app(Pasarelas::class)->configurada()->crearOrden($this->cobroPendiente($this->pedidoPorPagar()), CargasDeStripe::CLIENTE);
        }

        $this->assertSame(
            [['Bearer llave-del-entorno-de-prueba'], ['Bearer llave-de-otro-entorno-de-prueba']],
            Http::recorded()->map(fn (array $par): array => $par[0]->header('Authorization'))->all(),
        );

        $configuracion = (string) file_get_contents(config_path('pasarela.php'));
        $this->assertStringContainsString("env('PASARELA_STRIPE_LLAVE')", $configuracion);
        $this->assertStringContainsString("env('PASARELA_STRIPE_LLAVE_AVISOS')", $configuracion);
    }

    #[TestDox('pago-E17: sin la llave de Stripe en la configuración, servidor/ no le manda ninguna petición y el pago no está disponible')]
    public function test_pago_e17_sin_llave_no_se_le_pide_nada_a_stripe(): void
    {
        Http::fake();
        config(['pasarela.stripe.llave' => null]);
        $pedido = $this->pedidoPorPagar();
        $cobro = $this->cobroPendiente($pedido);

        $this->pedirCheckout($pedido)->assertStatus(503)->assertExactJson(['message' => 'El pago no está disponible por ahora.']);

        Http::assertNothingSent();
        $this->assertNull($cobro->fresh()->id_pasarela_orden);
    }

    #[TestDox('pago-E17: Stripe existe en todos los entornos, local, pruebas, prueba en internet y producción: el modo, sandbox o producción, lo da su llave; Conekta ya no es una pasarela')]
    public function test_pago_e17_stripe_existe_en_todos_los_entornos(): void
    {
        foreach (['local', 'testing', 'staging', 'production'] as $entorno) {
            $this->app->detectEnvironment(fn (): string => $entorno);

            $this->assertInstanceOf(PasarelaStripe::class, app(Pasarelas::class)->configurada(), $entorno);
            $this->assertSame('stripe', app(Pasarelas::class)->porCodigo('stripe')->codigo(), $entorno);
        }

        $this->expectException(PasarelaNoDisponible::class);
        app(Pasarelas::class)->porCodigo('conekta');
    }

    #[TestDox('pago-E01: si Stripe responde con un error, no responde o no devuelve la sesión con su URL, el pago no está disponible, el cobro no cambia y el motivo no lleva la llave')]
    public function test_pago_e01_si_stripe_falla_el_pago_no_esta_disponible(): void
    {
        $casos = [
            'llave rechazada' => Http::response(CargasDeStripe::error(), 401),
            'parámetro inválido' => Http::response(CargasDeStripe::error('invalid_request_error', 'parameter_invalid_integer', 'Invalid integer'), 400),
            'falla de Stripe' => Http::response(CargasDeStripe::error('api_error', null, 'Error interno.'), 500),
            'sin respuesta' => Http::failedConnection('Tiempo de espera agotado.'),
            'sin URL' => Http::response(CargasDeStripe::sesion(estado: 'expired')),
            'sin la sesión' => Http::response(['object' => 'checkout.session']),
        ];
        Http::fake([self::SESIONES => Http::sequence([...array_values($casos), Http::response(CargasDeStripe::error(), 401)])]);

        foreach (array_keys($casos) as $caso) {
            $pedido = $this->pedidoPorPagar();
            $cobro = $this->cobroPendiente($pedido);

            $this->pedirCheckout($pedido)->assertStatus(503)->assertExactJson(['message' => 'El pago no está disponible por ahora.']);

            $guardado = $cobro->fresh();
            $this->assertNull($guardado->id_pasarela_orden, $caso);
            $this->assertSame(Pago::PASARELA_SIMULADA, $guardado->pasarela, $caso);
            $this->assertSame(Pago::PENDIENTE, $guardado->estado, $caso);
        }

        try {
            $this->stripe()->crearOrden($this->cobroPendiente($this->pedidoPorPagar()), CargasDeStripe::CLIENTE);
            $this->fail('Con la llave rechazada no debió haber sesión.');
        } catch (PasarelaNoDisponible $error) {
            $this->assertStringContainsString('401', $error->getMessage());
            $this->assertStringContainsString('invalid_request_error', $error->getMessage());
            $this->assertStringNotContainsString(self::LLAVE, $error->getMessage());
        }
    }

    #[TestDox('pago-E09: un aviso de Stripe es auténtico solo con su cabecera Stripe-Signature: una firma v1, HMAC-SHA256 de "<t>.<cuerpo>" con la llave de avisos, comparada en tiempo constante y con su t a no más de 5 minutos')]
    public function test_pago_e09_la_firma_de_stripe(): void
    {
        $cuerpo = CargasDeStripe::evento('checkout.session.completed', CargasDeStripe::sesion(estado: 'complete', estadoDelPago: 'paid'));
        $ahora = CarbonImmutable::now()->getTimestamp();
        $buena = CargasDeStripe::firma($cuerpo, self::LLAVE_DE_AVISOS, $ahora);

        $autenticas = [
            'la firma de ahora' => $buena,
            'con las entradas de depuración y la v0 de prueba' => CargasDeStripe::firma($cuerpo, self::LLAVE_DE_AVISOS, $ahora, ['v0=6ffbb59b2300aae63f272406069a9788598b792a944a07aba816edb039989a39', 'destination=we_prueba', 'payload=a25aefc6']),
            // Al cambiar la llave de avisos, Stripe firma con las dos un tiempo: basta con que una v1 coincida.
            'con otra v1 de una llave anterior' => CargasDeStripe::firma($cuerpo, 'otra-llave-anterior', $ahora, ['v1='.hash_hmac('sha256', $ahora.'.'.$cuerpo, self::LLAVE_DE_AVISOS)]),
            'de hace 5 minutos' => CargasDeStripe::firma($cuerpo, self::LLAVE_DE_AVISOS, $ahora - 300),
        ];
        $falsas = [
            'sin cabecera' => null,
            'vacía' => '',
            'firmada con otra llave' => CargasDeStripe::firma($cuerpo, 'otra-llave', $ahora),
            'de otro cuerpo' => CargasDeStripe::firma($cuerpo.' ', self::LLAVE_DE_AVISOS, $ahora),
            'de hace más de 5 minutos' => CargasDeStripe::firma($cuerpo, self::LLAVE_DE_AVISOS, $ahora - 301),
            'de más de 5 minutos en el futuro' => CargasDeStripe::firma($cuerpo, self::LLAVE_DE_AVISOS, $ahora + 301),
            'solo la v0' => 't='.$ahora.',v0='.hash_hmac('sha256', $ahora.'.'.$cuerpo, self::LLAVE_DE_AVISOS),
            'sin t' => 'v1='.hash_hmac('sha256', $ahora.'.'.$cuerpo, self::LLAVE_DE_AVISOS),
            't que no es un número' => 't=ahora,v1='.hash_hmac('sha256', 'ahora.'.$cuerpo, self::LLAVE_DE_AVISOS),
        ];

        foreach ($autenticas as $caso => $firma) {
            $this->assertTrue($this->stripe()->esAutentico($cuerpo, ['stripe-signature' => $firma]), $caso);
        }

        foreach ($falsas as $caso => $firma) {
            $this->assertFalse($this->stripe()->esAutentico($cuerpo, $firma === null ? [] : ['stripe-signature' => $firma]), $caso);
        }
    }

    #[TestDox('pago-E09: sin la llave de avisos de Stripe en la configuración, ningún aviso es auténtico: el webhook responde 503 y no guarda nada')]
    public function test_pago_e09_sin_llave_de_avisos_no_hay_aviso_autentico(): void
    {
        $pedido = $this->pedidoPorPagar();
        $cobro = $this->cobroDeStripe($pedido);
        $cuerpo = $this->eventoDeLaSesion('checkout.session.completed', $cobro, estadoDelPago: 'paid');
        $firma = CargasDeStripe::firma($cuerpo, self::LLAVE_DE_AVISOS, CarbonImmutable::now()->getTimestamp());
        config(['pasarela.stripe.llave_avisos' => null]);

        $this->avisoCrudo($cuerpo, ['Stripe-Signature' => $firma])
            ->assertStatus(503)
            ->assertExactJson(['message' => 'El pago no está disponible por ahora.']);

        $this->assertSame(0, EventoPasarela::count());
        $this->assertSame(Pago::PENDIENTE, $cobro->fresh()->estado);
    }

    #[TestDox('pago-E03 y pago-E09: el aviso firmado checkout.session.completed de una sesión pagada llega al webhook, responde 200, deja el cobro pagado con tarjeta y el pedido Confirmado; el mismo aviso sin su firma responde 401 y no cambia nada')]
    public function test_pago_e03_e09_el_aviso_firmado_de_stripe_paga_el_cobro_y_el_falso_no(): void
    {
        $pedido = $this->pedidoPorPagar();
        $cobro = $this->cobroDeStripe($pedido);
        $cuerpo = $this->eventoDeLaSesion('checkout.session.completed', $cobro, estadoDelPago: 'paid');

        $this->avisoCrudo($cuerpo, ['Stripe-Signature' => CargasDeStripe::firma($cuerpo, 'llave-falsa', CarbonImmutable::now()->getTimestamp())])
            ->assertUnauthorized();
        $this->assertSame(0, EventoPasarela::count());
        $this->assertSame(Pago::PENDIENTE, $cobro->fresh()->estado);

        $this->avisoCrudo($cuerpo, ['Stripe-Signature' => CargasDeStripe::firma($cuerpo, self::LLAVE_DE_AVISOS, CarbonImmutable::now()->getTimestamp())])
            ->assertOk()
            ->assertExactJson(['recibido' => true]);

        $pagado = $cobro->fresh();
        $this->assertSame(Pago::PAGADO, $pagado->estado);
        $this->assertSame(Pago::TARJETA, $pagado->metodo);
        $this->assertNotNull($pagado->pagado_en);
        $this->assertNotNull($pedido->fresh()->folio);

        $evento = EventoPasarela::query()->sole();
        $this->assertSame(['stripe', 'evt_1NG8Du2eZvKYlo2CUI79vXWy', EventoPasarela::APROBADO, null], [$evento->pasarela, $evento->id_pasarela_evento, $evento->tipo, $evento->error]);
        $this->assertNotNull($evento->procesado_en);
    }

    #[TestDox('pago-E03: checkout.session.completed de una sesión pagada se traduce a aprobado de la sesión, con el id del evento, el cobro de su metadata, el monto en pesos y la tarjeta como método')]
    public function test_pago_e03_la_sesion_completada_y_pagada_se_traduce_a_aprobado(): void
    {
        $cobro = $this->cobroDeStripe($this->pedidoPorPagar());

        $aviso = $this->stripe()->traducir($this->eventoDeLaSesion('checkout.session.completed', $cobro, estadoDelPago: 'paid', centavos: 18050));

        $this->assertSame('evt_1NG8Du2eZvKYlo2CUI79vXWy', $aviso->idEvento);
        $this->assertSame(EventoPasarela::APROBADO, $aviso->tipo);
        $this->assertSame(CargasDeStripe::SESION, $aviso->idOrden);
        $this->assertSame($cobro->id_publico, $aviso->idPago);
        $this->assertSame('180.50', $aviso->monto);
        $this->assertSame(Pago::TARJETA, $aviso->metodo);
        $this->assertSame('checkout.session.completed', $aviso->contenido['type']);
    }

    #[TestDox('pago-E12 y pago-E03: con OXXO, checkout.session.completed sin pagar es otro y deja el cobro pendiente mientras la persona paga su vale; checkout.session.async_payment_succeeded lo deja pagado en efectivo y confirma el pedido')]
    public function test_pago_e12_e03_el_pago_diferido_de_oxxo(): void
    {
        $pedido = $this->pedidoPorPagar();
        $cobro = $this->cobroDeStripe($pedido);

        $generado = $this->stripe()->traducir($this->eventoDeLaSesion('checkout.session.completed', $cobro, estadoDelPago: 'unpaid', id: 'evt_vale_generado'));
        $this->assertSame(EventoPasarela::OTRO, $generado->tipo);
        $this->assertNull($this->aplicar($generado));
        $this->assertSame(Pago::PENDIENTE, $cobro->fresh()->estado);

        $pagado = $this->stripe()->traducir($this->eventoDeLaSesion('checkout.session.async_payment_succeeded', $cobro, estadoDelPago: 'paid', id: 'evt_vale_pagado'));
        $this->assertSame(EventoPasarela::APROBADO, $pagado->tipo);
        $this->assertSame(Pago::EFECTIVO, $pagado->metodo);
        $this->assertNull($this->aplicar($pagado));

        $this->assertSame(Pago::PAGADO, $cobro->fresh()->estado);
        $this->assertSame(Pago::EFECTIVO, $cobro->fresh()->metodo);
        $this->assertNotNull($pedido->fresh()->folio);
    }

    #[TestDox('pago-E04: payment_intent.payment_failed se traduce a rechazado, sin sesión y con el cobro de su metadata; aplicado, el cobro queda fallido y pedir otra vez el checkout reabre el mismo cobro con la misma sesión, que sigue abierta')]
    public function test_pago_e04_el_intento_fallido_se_traduce_a_rechazado_y_se_puede_reintentar(): void
    {
        $pedido = $this->pedidoPorPagar();
        $cobro = $this->cobroDeStripe($pedido);

        $aviso = $this->stripe()->traducir(CargasDeStripe::evento('payment_intent.payment_failed', CargasDeStripe::intentoFallido(['pago' => $cobro->id_publico])));

        $this->assertSame(EventoPasarela::RECHAZADO, $aviso->tipo);
        $this->assertNull($aviso->idOrden);
        $this->assertSame($cobro->id_publico, $aviso->idPago);
        $this->assertNull($this->aplicar($aviso));
        $this->assertSame(Pago::FALLIDO, $cobro->fresh()->estado);
        $this->assertNull($pedido->fresh()->folio);

        Http::fake([self::SESIONES.'/*' => Http::response(CargasDeStripe::sesion(venceEn: CarbonImmutable::now()->addMinutes(30)->getTimestamp()))]);

        $this->pedirCheckout($pedido)
            ->assertOk()
            ->assertJsonPath('checkout.url', CargasDeStripe::URL_DEL_CHECKOUT)
            ->assertJsonPath('pago.id_publico', $cobro->id_publico)
            ->assertJsonPath('pago.estado', Pago::PENDIENTE);

        $this->assertSame(CargasDeStripe::SESION, $cobro->fresh()->id_pasarela_orden);
        $this->assertSame(1, Pago::query()->where('id_pedidos', $pedido->getKey())->count());
    }

    #[TestDox('pago-E03 y pago-E04: checkout.session.async_payment_failed (el vale de OXXO venció) y checkout.session.expired se traducen a vencido; checkout.session.completed sin pagar y cualquier otro evento, a otro; ninguno cambia el cobro')]
    public function test_pago_e03_e04_los_demas_avisos_de_stripe_no_cambian_el_cobro(): void
    {
        $pedido = $this->pedidoPorPagar();
        $cobro = $this->cobroDeStripe($pedido);

        $avisos = [
            'checkout.session.async_payment_failed' => [$this->eventoDeLaSesion('checkout.session.async_payment_failed', $cobro), EventoPasarela::VENCIDO],
            'checkout.session.expired' => [$this->eventoDeLaSesion('checkout.session.expired', $cobro, estado: 'expired'), EventoPasarela::VENCIDO],
            'checkout.session.completed sin pagar' => [$this->eventoDeLaSesion('checkout.session.completed', $cobro), EventoPasarela::OTRO],
            'payment_intent.succeeded' => [CargasDeStripe::evento('payment_intent.succeeded', CargasDeStripe::intentoDePago()), EventoPasarela::OTRO],
            'charge.succeeded' => [CargasDeStripe::evento('charge.succeeded', CargasDeStripe::cargo(18000, 711, 1686089970)), EventoPasarela::OTRO],
        ];

        foreach ($avisos as $tipo => [$cuerpo, $traducido]) {
            $aviso = $this->stripe()->traducir($cuerpo);

            $this->assertSame($traducido, $aviso->tipo, $tipo);
            $this->assertNull($this->aplicar($aviso), $tipo);
            $this->assertSame(Pago::PENDIENTE, $cobro->fresh()->estado, $tipo);
        }

        $this->assertNull($pedido->fresh()->folio);
    }

    #[TestDox('pago-E05: lo que se guarda de un aviso de Stripe no lleva el vencimiento de la tarjeta que trae el intento fallido: solo su marca y sus últimos cuatro dígitos')]
    public function test_pago_e05_lo_que_se_guarda_del_aviso_de_stripe_no_lleva_datos_de_tarjeta(): void
    {
        $aviso = $this->stripe()->traducir(CargasDeStripe::evento('payment_intent.payment_failed', CargasDeStripe::intentoFallido(['pago' => 'cualquiera'])));
        $this->assertSame(8, $aviso->contenido['data']['object']['last_payment_error']['payment_method']['card']['exp_month']);

        $guardado = SinDatosDeTarjeta::limpiar($aviso->contenido);

        $tarjeta = $guardado['data']['object']['last_payment_error']['payment_method']['card'];
        $this->assertSame(['brand' => 'visa', 'last4' => '0002'], $tarjeta);
        $this->assertDoesNotMatchRegularExpression('/exp_|"cvc"|"number"/', (string) json_encode($guardado));
    }

    #[TestDox('pago-E10: un cuerpo que no es un evento de Stripe, sin JSON, sin su id o sin su type, no se reconoce y no se guarda')]
    public function test_pago_e10_un_cuerpo_que_no_es_un_evento_de_stripe_no_se_reconoce(): void
    {
        $cuerpos = ['no es JSON', '[]', '"checkout.session.completed"', '{"type":"checkout.session.completed"}', '{"id":"","type":"checkout.session.completed"}', '{"id":5,"type":"checkout.session.completed"}', '{"id":"evt_1NG8Du2eZvKYlo2CUI79vXWy"}'];

        foreach ($cuerpos as $cuerpo) {
            try {
                $this->stripe()->traducir($cuerpo);
                $this->fail("No debió reconocerse: {$cuerpo}");
            } catch (AvisoNoReconocido $error) {
                $this->assertSame(400, $error->render()->getStatusCode(), $cuerpo);
            }
        }
    }

    #[TestDox('administracion-E20: los pagos del periodo se piden a Stripe como sesiones completas, con su intento de pago, su cargo y su movimiento del saldo, por cursor y de la más nueva hacia atrás, hasta pasar el inicio del periodo menos la vigencia de un vale de OXXO; el corte por fecha lo hace el servidor')]
    public function test_administracion_e20_los_pagos_del_periodo_salen_de_las_sesiones_completas_de_stripe(): void
    {
        [$desde, $hasta] = $this->periodo();
        Http::fake([self::SESIONES.'?*' => Http::sequence([
            Http::response(CargasDeStripe::paginaDeSesiones([
                $this->sesionPagada('cs_test_a', 18000, 711, '2026-12-14 10:05', '2026-12-14 10:00'),
                $this->sesionPagada('cs_test_b', 18000, 711, '2026-12-13 20:10', '2026-12-13 20:00'),
                $this->sesionPagada('cs_test_c', 25050, null, '2026-12-10 12:30', '2026-12-10 12:00'),
                // Completa, pero con un vale de OXXO sin pagar: no hay movimiento.
                CargasDeStripe::sesion('cs_test_d', creadaEn: $this->instante('2026-12-09 08:55'), estado: 'complete', pago: CargasDeStripe::intentoDePago('requires_action', vale: CargasDeStripe::URL_DEL_VALE)),
            ], hayMas: true)),
            Http::response(CargasDeStripe::paginaDeSesiones([
                // Un vale de OXXO generado antes del periodo y pagado ya en él.
                $this->sesionPagada('cs_test_e', 12000, 520, '2026-12-07 15:00', '2026-12-02 09:00'),
                // La primera que pasa el inicio del periodo menos la vigencia más larga de un vale: ya no se pide otra página.
                $this->sesionPagada('cs_test_f', 15000, 600, '2026-11-28 22:30', '2026-11-28 22:00'),
            ], hayMas: true)),
        ])]);

        $movimientos = $this->stripe()->pagosDelPeriodo($desde, $hasta);

        $this->assertSame(
            [
                ['cs_test_b', '180.00', '7.11', '2026-12-13T20:10:00Z'],
                ['cs_test_c', '250.50', null, '2026-12-10T12:30:00Z'],
                ['cs_test_e', '120.00', '5.20', '2026-12-07T15:00:00Z'],
            ],
            array_map(fn (MovimientoDePasarela $m): array => [$m->idOrden, $m->monto, $m->comision, $m->pagadoEn->utc()->toIso8601ZuluString()], $movimientos),
        );

        $paginas = Http::recorded()->map(function (array $par): array {
            parse_str((string) parse_url($par[0]->url(), PHP_URL_QUERY), $consulta);

            return $consulta;
        })->all();
        $expandir = ['data.payment_intent.latest_charge.balance_transaction'];
        $this->assertSame([
            ['status' => 'complete', 'limit' => '100', 'expand' => $expandir],
            ['status' => 'complete', 'limit' => '100', 'expand' => $expandir, 'starting_after' => 'cs_test_d'],
        ], $paginas);
        Http::assertSent(fn (Request $peticion): bool => $peticion->method() === 'GET'
            && $peticion->hasHeader('Authorization', 'Bearer '.self::LLAVE)
            && $peticion->hasHeader('Stripe-Version', PasarelaStripe::VERSION_DE_LA_API));
    }

    #[TestDox('administracion-E20: si Stripe responde con un error, no responde o repite el cursor, no hay pagos del periodo: la pasarela no está disponible')]
    public function test_administracion_e20_si_stripe_falla_no_hay_pagos_del_periodo(): void
    {
        [$desde, $hasta] = $this->periodo();
        $pagina = CargasDeStripe::paginaDeSesiones([$this->sesionPagada('cs_test_b', 18000, 711, '2026-12-13 20:10', '2026-12-13 20:00')], hayMas: true);
        Http::fake([self::SESIONES.'?*' => Http::sequence([
            Http::response(CargasDeStripe::error(), 401),
            Http::failedConnection(),
            Http::response($pagina),
            Http::response($pagina),
        ])]);

        foreach (['llave rechazada', 'sin respuesta', 'cursor repetido'] as $caso) {
            try {
                $this->stripe()->pagosDelPeriodo($desde, $hasta);
                $this->fail("No debió haber pagos del periodo: {$caso}.");
            } catch (PasarelaNoDisponible $error) {
                $this->assertSame(503, $error->render()->getStatusCode(), $caso);
            }
        }
    }

    #[TestDox('administracion-E20: con Stripe configurada, conciliar un periodo guarda sus pagos del periodo en movimientos_pasarela, uno por sesión y con la pasarela stripe')]
    public function test_administracion_e20_conciliar_con_stripe_guarda_sus_movimientos(): void
    {
        Http::fake([self::SESIONES.'?*' => Http::response(CargasDeStripe::paginaDeSesiones([
            $this->sesionPagada('cs_test_b', 18000, 711, '2026-12-13 20:10', '2026-12-13 20:00'),
            $this->sesionPagada('cs_test_c', 25050, null, '2026-12-10 12:30', '2026-12-10 12:00'),
        ], hayMas: false))]);

        app(ConciliacionConLaPasarela::class)->conciliar(Rango::deLosFiltros(['desde' => '2026-12-07', 'hasta' => '2026-12-13', 'granularidad' => 'dia']));

        $this->assertSame(
            [
                ['stripe', 'cs_test_b', '180.00', '7.11'],
                ['stripe', 'cs_test_c', '250.50', null],
            ],
            MovimientoPasarela::query()->orderBy('id_pasarela_orden')->get()
                ->map(fn (MovimientoPasarela $m): array => [$m->pasarela, $m->id_pasarela_orden, $m->monto, $m->comision])
                ->all(),
        );
    }

    /**
     * El periodo de las pruebas de la conciliación: la semana del 7 al 13 de diciembre de 2026, en UTC.
     *
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function periodo(): array
    {
        return [CarbonImmutable::parse('2026-12-07 00:00:00', 'UTC'), CarbonImmutable::parse('2026-12-13 23:59:59', 'UTC')];
    }

    private function instante(string $utc): int
    {
        return CarbonImmutable::parse($utc, 'UTC')->getTimestamp();
    }

    /**
     * Una sesión completa y pagada de la lista, con su intento de pago, su cargo y, si hay comisión, su movimiento del
     * saldo, con el monto y la comisión en centavos y las fechas en UTC. Sin comisión, el cargo no trae movimiento y su
     * fecha es la del cargo.
     *
     * @return array<string, mixed>
     */
    private function sesionPagada(string $id, int $centavos, ?int $comision, string $pagadaEn, string $creadaEn): array
    {
        return CargasDeStripe::sesion(
            $id,
            $centavos,
            estado: 'complete',
            estadoDelPago: 'paid',
            pago: CargasDeStripe::intentoDePago(cargo: CargasDeStripe::cargo($centavos, $comision, $this->instante($pagadaEn)), centavos: $centavos),
            creadaEn: $this->instante($creadaEn),
        );
    }

    /**
     * El evento de Stripe de la sesión del cobro, con su metadata.
     */
    private function eventoDeLaSesion(string $tipo, Pago $cobro, string $estado = 'complete', string $estadoDelPago = 'unpaid', int $centavos = 18000, string $id = 'evt_1NG8Du2eZvKYlo2CUI79vXWy'): string
    {
        return CargasDeStripe::evento($tipo, CargasDeStripe::sesion(
            centavos: $centavos,
            estado: $estado,
            estadoDelPago: $estadoDelPago,
            metadata: ['pago' => $cobro->id_publico],
            pago: CargasDeStripe::PAGO,
        ), $id);
    }

    /**
     * El cobro pendiente del pedido, ya con su sesión en Stripe: la de las cargas de prueba, u otra.
     */
    private function cobroDeStripe(Pedido $pedido, string $sesion = CargasDeStripe::SESION): Pago
    {
        return $this->cobroPendiente($pedido, datos: ['pasarela' => Pago::PASARELA_STRIPE, 'id_pasarela_orden' => $sesion]);
    }

    /**
     * Lo que el aviso le hace al cobro de su orden, en una transacción, como lo procesa App\Cobro\RecepcionDeAvisos
     * después de comprobar que es auténtico.
     */
    private function aplicar(AvisoDePasarela $aviso): ?string
    {
        return DB::transaction(fn (): ?string => app(EfectoDelAviso::class)->aplicar($this->stripe(), $aviso));
    }

    /**
     * El cliente de Stripe de la cuenta del pedido, ya guardado, como el de una cuenta que pagó antes: el checkout no le
     * pide otro a Stripe. Crearlo la primera vez se prueba en Tests\Feature\Pago\TarjetasConStripeTest.
     */
    private function clienteDe(Pedido $pedido): string
    {
        return ClientePasarela::query()->firstOrCreate(
            ['id_usuarios' => $pedido->id_usuarios, 'pasarela' => Pago::PASARELA_STRIPE],
            ['id_pasarela_cliente' => 'cus_prueba_'.$pedido->usuario->id_publico],
        )->id_pasarela_cliente;
    }

    private function stripe(): PasarelaStripe
    {
        return app(Pasarelas::class)->porCodigo(PasarelaStripe::CODIGO);
    }

    /**
     * La cuenta dueña del pedido pide su checkout, con lo que se pase encima.
     *
     * @param  array<string, mixed>  $datos
     */
    private function pedirCheckout(Pedido $pedido, array $datos = []): TestResponse
    {
        /** @var Usuario $cuenta */
        $cuenta = $pedido->usuario;
        $this->clienteDe($pedido);
        $this->app['auth']->forgetGuards();

        return $this->withToken($cuenta->createToken('app')->plainTextToken)->postJson('/api/pagos/checkout', [
            'pedido' => $pedido->id_publico,
            ...$datos,
        ]);
    }
}
