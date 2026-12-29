<?php

namespace Tests\Feature\PerfilUsuario;

use App\Cobro\ClienteDeLaCuenta;
use App\Cobro\Pasarelas;
use App\Cobro\PasarelaSimulada;
use App\Cobro\PasarelaStripe;
use App\Models\Calificacion;
use App\Models\ClientePasarela;
use App\Models\CuentaExterna;
use App\Models\Direccion;
use App\Models\Dispositivo;
use App\Models\EstadoPedido;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\PedidoDireccion;
use App\Models\Plaza;
use App\Models\ReporteSoporte;
use App\Models\Rol;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Database\Factories\UsuarioFactory;
use Illuminate\Contracts\Filesystem\Filesystem as Disco;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\PerfilLavanderia\Soporte\DiscoLocalDeFotos;
use Tests\Feature\PerfilUsuario\Soporte\PerfilDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\Feature\Registro\Soporte\ImitaAGoogle;
use Tests\TestCase;

/**
 * Al pedir la baja desde la app, los datos de la persona se eliminan por completo, y no solo se marcan borrados (C-313,
 * decisión de Arthur del 2026-12-19). Qué pasa con sus pedidos, y que un pedido en curso detenga la baja, es la lectura
 * provisional de DD-156, recomendación de Claude, que sigue abierta: los pedidos se quedan, sin datos de la persona, para
 * que el historial de la lavandería, los reportes, los indicadores y la conciliación no cambien.
 *
 * La fila de usuarios se queda, porque los pedidos, los pagos y la bitácora la necesitan (todas las llaves son ON DELETE
 * RESTRICT), pero sin nada de la persona y con un correo que no es de nadie: el suyo queda libre (perfil-usuario-E22).
 *
 * La pasarela es la simulada, salvo en las pruebas de Stripe, donde el cliente HTTP es falso y rechaza cualquier petición
 * que no esté simulada. Todo es ficticio: las plazas son las de PlazasDePrueba y los puntos caen en el océano Pacífico.
 *
 * Escenarios: perfil-usuario-E16, E21, E22 y E23 · Spec: openspec/changes/perfil-y-soporte/specs/perfil-usuario/spec.md ·
 * Tarea 3.4 de openspec/changes/perfil-y-soporte/tasks.md
 */
class DatosDeCuentaBorradaTest extends TestCase
{
    use DiscoLocalDeFotos;
    use ImitaAGoogle;
    use PerfilDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;

    private const CORREO = 'persona@ejemplo.com';

    private const PEDIDO_EN_CURSO = 'Tienes un pedido en curso. Podrás borrar tu cuenta cuando se entregue o se cancele.';

    private const PAGO_POR_ACREDITAR = 'Tienes un pago en proceso. Podrás borrar tu cuenta cuando se acredite o cuando pase la hora de recolección de ese pedido.';

    private const CUENTA_DE_SOCIO = 'Esta cuenta también es de socio o de administración. Su baja la hace la administración.';

    private const SIN_PASARELA = 'No se pudo borrar tu cuenta por ahora. Intenta más tarde.';

    private Disco $disco;

    protected function setUp(): void
    {
        parent::setUp();

        $this->disco = $this->usarDiscoLocalDeFotos();
        $this->imitarAGoogle();
        CarbonImmutable::setTestNow('2026-12-19 18:00:00+00');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    #[TestDox('perfil-usuario-E16: al pedir la baja se eliminan su nombre, su correo, su teléfono, su foto con su archivo, su contraseña, su cuenta de Google, sus sesiones, sus teléfonos y su cliente en la pasarela con sus tarjetas')]
    public function test_perfil_usuario_e16_se_eliminan_los_datos_de_la_cuenta(): void
    {
        $cuenta = $this->cuentaDeUsuario(['correo' => self::CORREO, 'nombre' => 'Persona de Prueba', 'telefono' => '6180000000']);
        $cuenta->cuentasExternas()->create(['proveedor' => 'google', 'sujeto' => 'sujeto-de-prueba', 'correo' => self::CORREO]);
        $token = $cuenta->createToken('app')->plainTextToken;
        $cuenta->createToken('app');
        Dispositivo::create(['id_usuarios' => $cuenta->getKey(), 'token_fcm' => 'token-fcm-de-prueba', 'plataforma' => 'android', 'ultimo_uso_en' => now()]);
        $this->comoCuenta($cuenta)->post('/api/perfil/foto', ['foto' => UploadedFile::fake()->image('yo.jpg', 200, 200)])->assertSuccessful();
        $ruta = $cuenta->fresh()->foto_ruta;
        $this->assertNotNull($ruta);
        $this->assertTrue($this->disco->exists($ruta));
        $cliente = app(ClienteDeLaCuenta::class)->obtener($cuenta, app(Pasarelas::class)->configurada());
        $this->simulada()->guardarTarjeta($cliente);
        $this->comoCuenta($cuenta)->postJson('/api/contrasena/olvido', ['correo' => self::CORREO])->assertOk();

        $this->borrarCuenta($token)->assertNoContent();

        $borrada = Usuario::withTrashed()->findOrFail($cuenta->getKey());
        $this->assertTrue($borrada->trashed());
        $this->assertNull($borrada->nombre);
        $this->assertNull($borrada->telefono);
        $this->assertNull($borrada->foto_ruta);
        $this->assertNull($borrada->getAuthPassword());
        $this->assertNotSame(self::CORREO, $borrada->correo);
        $this->assertStringNotContainsString('persona', $borrada->correo);
        $this->assertStringEndsWith('.invalid', $borrada->correo);
        $this->assertFalse($this->disco->exists($ruta));
        $this->assertSame(0, CuentaExterna::count());
        $this->assertSame(0, PersonalAccessToken::count());
        $this->assertSame(0, Dispositivo::count());
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
        $this->assertSame(0, ClientePasarela::count());
        $this->assertSame([], $this->simulada()->tarjetasGuardadas($cliente));
        $this->assertSame(
            [['operacion' => 'borrar_cliente', 'autorizacion' => 'Bearer '.config('pasarela.simulada.llave'), 'cliente' => $cliente]],
            $this->peticionesDe('borrar_cliente'),
        );
    }

    #[TestDox('perfil-usuario-E16: de sus direcciones guardadas y de las copias en sus pedidos quedan solo la colonia, el código postal, el municipio, la plaza y el punto redondeado a tres decimales')]
    public function test_perfil_usuario_e16_las_direcciones_quedan_sin_lo_que_identifica_la_casa(): void
    {
        $plaza = $this->plazaDePrueba();
        $cuenta = $this->cuentaDeUsuario(['correo' => self::CORREO]);
        $guardada = $this->direccionCompletaDe($cuenta, $plaza);
        $pedido = $this->pedidoEn($cuenta, $plaza, EstadoPedido::ENTREGADO);
        $copia = $this->copiaEn($pedido, $guardada);

        $this->borrarCuenta($cuenta->createToken('app')->plainTextToken)->assertNoContent();

        $direccion = Direccion::withTrashed()->findOrFail($guardada->getKey());
        $this->assertTrue($direccion->trashed());
        foreach (['alias', 'calle', 'numero_exterior', 'numero_interior', 'referencias'] as $campo) {
            $this->assertNull($direccion->{$campo}, "direcciones.{$campo}");
        }
        $this->assertSame('Colonia de prueba', $direccion->colonia);
        $this->assertSame('34000', $direccion->codigo_postal);
        $this->assertSame($plaza->getKey(), $direccion->id_plazas);
        $this->assertSame([10.123, -119.457], $this->punto('direcciones', 'id_direcciones', $guardada->getKey()));

        $copiaDespues = PedidoDireccion::query()->findOrFail($copia->getKey());
        foreach (['alias', 'calle', 'numero_exterior', 'numero_interior', 'referencias'] as $campo) {
            $this->assertNull($copiaDespues->{$campo}, "pedido_direcciones.{$campo}");
        }
        $this->assertSame('Colonia de prueba', $copiaDespues->colonia);
        $this->assertSame('34000', $copiaDespues->codigo_postal);
        $this->assertSame('Municipio de prueba', $copiaDespues->municipio);
        $this->assertSame([10.123, -119.457], $this->punto('pedido_direcciones', 'id_pedido_direcciones', $copia->getKey()));
    }

    #[TestDox('perfil-usuario-E16: de sus calificaciones se elimina el comentario y quedan las estrellas; de sus reportes de soporte se elimina lo que escribió')]
    public function test_perfil_usuario_e16_calificaciones_y_reportes_quedan_sin_lo_que_escribio(): void
    {
        $plaza = $this->plazaDePrueba();
        $cuenta = $this->cuentaDeUsuario(['correo' => self::CORREO]);
        $pedido = $this->pedidoEn($cuenta, $plaza, EstadoPedido::ENTREGADO);
        $calificacion = Calificacion::create([
            'id_pedidos' => $pedido->getKey(),
            'id_plazas' => $plaza->getKey(),
            'id_usuarios' => $cuenta->getKey(),
            'id_lavanderias' => $pedido->id_lavanderias,
            'estrellas' => 4,
            'comentario' => 'Me atendió Juan, de la calle Olmo 12.',
        ]);
        $reporte = ReporteSoporte::create([
            'id_usuarios' => $cuenta->getKey(),
            'id_pedidos' => $pedido->getKey(),
            'id_plazas' => $plaza->getKey(),
            'mensaje' => 'Mi teléfono es 6180000000 y vivo en la calle Olmo 12.',
        ]);

        $this->borrarCuenta($cuenta->createToken('app')->plainTextToken)->assertNoContent();

        $calificacionDespues = $calificacion->fresh();
        $this->assertNull($calificacionDespues->comentario);
        $this->assertSame(4, $calificacionDespues->estrellas);
        $this->assertSame($pedido->id_lavanderias, $calificacionDespues->id_lavanderias);

        $mensaje = $reporte->fresh()->mensaje;
        $this->assertStringNotContainsString('Olmo', $mensaje);
        $this->assertStringNotContainsString('6180000000', $mensaje);
    }

    #[TestDox('perfil-usuario-E16: sus pedidos y sus pagos se quedan igual, con su folio, sus montos, sus fechas, su estado y su lavandería, y la otra cuenta no cambia en nada')]
    public function test_perfil_usuario_e16_los_pedidos_y_los_pagos_no_cambian_ni_la_otra_cuenta(): void
    {
        $plaza = $this->plazaDePrueba();
        $cuenta = $this->cuentaDeUsuario(['correo' => self::CORREO]);
        $entregado = $this->pedidoEn($cuenta, $plaza, EstadoPedido::ENTREGADO);
        $this->pedidoEn($cuenta, $plaza, EstadoPedido::CANCELADO);
        $this->pagoDe($entregado, Pago::PAGADO);
        DB::table('actividad_usuarios')->insert([
            'id_usuarios' => $cuenta->getKey(),
            'fecha' => '2026-12-18',
            'id_roles' => Rol::query()->where('codigo', Rol::USUARIO)->value('id_roles'),
        ]);
        $otra = $this->cuentaDeUsuario(['correo' => 'beto@ejemplo.com', 'nombre' => 'Beto']);
        $direccionDeOtra = $this->direccionCompletaDe($otra, $plaza);
        $pedidoDeOtra = $this->pedidoEn($otra, $plaza, EstadoPedido::ENTREGADO);
        $this->copiaEn($pedidoDeOtra, $direccionDeOtra);
        $tokenDeOtra = $otra->createToken('app')->plainTextToken;
        $pedidosAntes = DB::table('pedidos')->orderBy('id_pedidos')->get()->all();
        $pagosAntes = DB::table('pagos')->orderBy('id_pagos')->get()->all();
        $direccionesDeOtraAntes = DB::table('direcciones')->where('id_usuarios', $otra->getKey())->get()->all();
        $copiasDeOtraAntes = DB::table('pedido_direcciones')->where('id_pedidos', $pedidoDeOtra->getKey())->get()->all();

        $this->borrarCuenta($cuenta->createToken('app')->plainTextToken)->assertNoContent();

        $this->assertEquals($pedidosAntes, DB::table('pedidos')->orderBy('id_pedidos')->get()->all());
        $this->assertEquals($pagosAntes, DB::table('pagos')->orderBy('id_pagos')->get()->all());
        // Su actividad de los días anteriores se queda, para los indicadores.
        $this->assertTrue(DB::table('actividad_usuarios')->where('id_usuarios', $cuenta->getKey())->where('fecha', '2026-12-18')->exists());
        $this->assertSame([Rol::USUARIO], Usuario::withTrashed()->findOrFail($cuenta->getKey())->roles()->pluck('codigo')->all());

        $this->assertEquals($direccionesDeOtraAntes, DB::table('direcciones')->where('id_usuarios', $otra->getKey())->get()->all());
        $this->assertEquals($copiasDeOtraAntes, DB::table('pedido_direcciones')->where('id_pedidos', $pedidoDeOtra->getKey())->get()->all());
        $this->assertSame('Beto', $otra->fresh()->nombre);
        $this->comoToken($tokenDeOtra)->getJson('/api/cuenta')->assertOk()->assertJsonPath('usuario.correo', 'beto@ejemplo.com');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function estadosEnCurso(): array
    {
        return [
            'confirmado' => [EstadoPedido::CONFIRMADO],
            'aceptado' => [EstadoPedido::ACEPTADO],
            'recolectado' => [EstadoPedido::RECOLECTADO],
            'en proceso' => [EstadoPedido::EN_PROCESO],
            'listo' => [EstadoPedido::LISTO],
            'en entrega' => [EstadoPedido::EN_ENTREGA],
        ];
    }

    #[DataProvider('estadosEnCurso')]
    #[TestDox('perfil-usuario-E21: con un pedido $estado que no se ha entregado no se puede dar de baja: responde 409, no borra nada y la sesión sigue abierta')]
    public function test_perfil_usuario_e21_con_un_pedido_en_curso_no_se_puede_dar_de_baja(string $estado): void
    {
        $plaza = $this->plazaDePrueba();
        $cuenta = $this->cuentaDeUsuario(['correo' => self::CORREO, 'nombre' => 'Persona de Prueba']);
        $this->pedidoEn($cuenta, $plaza, $estado);
        $this->pedidoEn($cuenta, $plaza, EstadoPedido::ENTREGADO);
        $direccion = $this->direccionCompletaDe($cuenta, $plaza);
        $cliente = app(ClienteDeLaCuenta::class)->obtener($cuenta, app(Pasarelas::class)->configurada());
        $token = $cuenta->createToken('app')->plainTextToken;

        $this->borrarCuenta($token)->assertConflict()->assertExactJson(['message' => self::PEDIDO_EN_CURSO, 'motivo' => 'baja_no_permitida']);

        $this->assertNadaCambio($cuenta, $token, $cliente);
        $this->assertSame('Calle Olmo', $direccion->fresh()->calle);
    }

    #[TestDox('perfil-usuario-E21: con un pago en proceso de un pedido que todavía se puede pagar no se puede dar de baja: responde 409 y no borra nada')]
    public function test_perfil_usuario_e21_con_un_pago_por_acreditar_no_se_puede_dar_de_baja(): void
    {
        $plaza = $this->plazaDePrueba();
        $cuenta = $this->cuentaDeUsuario(['correo' => self::CORREO, 'nombre' => 'Persona de Prueba']);
        $porPagar = $this->pedidoEn($cuenta, $plaza, EstadoPedido::POR_PAGAR, ventana: '2026-12-21 17:00:00+00');
        $this->pagoDe($porPagar, Pago::PENDIENTE);
        $cliente = app(ClienteDeLaCuenta::class)->obtener($cuenta, app(Pasarelas::class)->configurada());
        $token = $cuenta->createToken('app')->plainTextToken;

        $this->borrarCuenta($token)->assertConflict()->assertExactJson(['message' => self::PAGO_POR_ACREDITAR, 'motivo' => 'baja_no_permitida']);

        $this->assertNadaCambio($cuenta, $token, $cliente);
    }

    #[TestDox('perfil-usuario-E21: un pedido por pagar sin pago en proceso, o cuya hora de recolección ya pasó, no detiene la baja')]
    public function test_perfil_usuario_e21_un_pedido_por_pagar_que_ya_no_se_paga_no_detiene_la_baja(): void
    {
        $plaza = $this->plazaDePrueba();
        $cuenta = $this->cuentaDeUsuario(['correo' => self::CORREO]);
        $this->pedidoEn($cuenta, $plaza, EstadoPedido::POR_PAGAR, ventana: '2026-12-21 17:00:00+00');
        $horaPasada = $this->pedidoEn($cuenta, $plaza, EstadoPedido::POR_PAGAR, ventana: '2026-12-19 17:00:00+00');
        $this->pagoDe($horaPasada, Pago::PENDIENTE);
        $rechazado = $this->pedidoEn($cuenta, $plaza, EstadoPedido::RECHAZADO);
        $this->pagoDe($rechazado, Pago::PAGADO);

        $this->borrarCuenta($cuenta->createToken('app')->plainTextToken)->assertNoContent();

        $this->assertTrue(Usuario::withTrashed()->findOrFail($cuenta->getKey())->trashed());
    }

    #[TestDox('perfil-usuario-E22: el correo de la cuenta eliminada queda libre: el registro con correo y contraseña crea una cuenta nueva, sin pedidos, ni direcciones, ni tarjetas de la anterior')]
    public function test_perfil_usuario_e22_el_correo_queda_libre_para_una_cuenta_nueva(): void
    {
        $plaza = $this->plazaDePrueba();
        $anterior = $this->cuentaDeUsuario(['correo' => self::CORREO]);
        $this->direccionCompletaDe($anterior, $plaza);
        $this->pedidoEn($anterior, $plaza, EstadoPedido::ENTREGADO);
        $cliente = app(ClienteDeLaCuenta::class)->obtener($anterior, app(Pasarelas::class)->configurada());
        $this->simulada()->guardarTarjeta($cliente);
        $this->borrarCuenta($anterior->createToken('app')->plainTextToken)->assertNoContent();

        $this->olvidarSesion();
        $registro = $this->postJson('/api/registro', ['nombre' => 'Otra Persona', 'correo' => self::CORREO, 'password' => UsuarioFactory::CONTRASENA]);

        $registro->assertCreated()->assertJsonPath('usuario.correo', self::CORREO);
        $this->assertNotSame($anterior->id_publico, $registro->json('usuario.id_publico'));
        $token = $registro->json('token');
        $this->comoToken($token)->getJson('/api/pedidos')->assertOk()->assertJsonCount(0, 'pedidos');
        $this->comoToken($token)->getJson('/api/perfil/tarjetas')->assertOk()->assertExactJson(['tarjetas' => []]);
        $nueva = Usuario::query()->where('id_publico', $registro->json('usuario.id_publico'))->sole();
        $this->assertSame(0, Direccion::withTrashed()->where('id_usuarios', $nueva->getKey())->count());
        $this->assertSame(0, ClientePasarela::query()->where('id_usuarios', $nueva->getKey())->count());
    }

    #[TestDox('perfil-usuario-E22: quien entra con Google con el correo de la cuenta eliminada abre una cuenta nueva, no la anterior')]
    public function test_perfil_usuario_e22_entrar_con_google_abre_una_cuenta_nueva(): void
    {
        $this->olvidarSesion();
        $primera = $this->postJson('/api/sesion/google', ['id_token' => $this->idTokenDeGoogle(['email' => self::CORREO])])->assertOk();
        $anterior = Usuario::sole();
        $this->borrarCuenta($primera->json('token'))->assertNoContent();

        $this->olvidarSesion();
        $otraVez = $this->postJson('/api/sesion/google', ['id_token' => $this->idTokenDeGoogle(['email' => self::CORREO])]);

        $otraVez->assertOk();
        $this->assertNotSame($anterior->id_publico, $otraVez->json('usuario.id_publico'));
        $this->assertSame(2, Usuario::withTrashed()->count());
        $this->assertTrue(Usuario::withTrashed()->findOrFail($anterior->getKey())->trashed());
        $this->assertSame(1, CuentaExterna::count());
        $this->assertNotSame($anterior->getKey(), CuentaExterna::sole()->id_usuarios);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function rolesDeSocio(): array
    {
        return [
            'lavandería' => [Rol::LAVANDERIA],
            'repartidor' => [Rol::REPARTIDOR],
            'administración' => [Rol::ADMINISTRACION],
        ];
    }

    #[DataProvider('rolesDeSocio')]
    #[TestDox('perfil-usuario-E23: una cuenta con el rol de usuario y además el de $rol no se da de baja desde la app: responde 409 y no borra nada')]
    public function test_perfil_usuario_e23_una_cuenta_de_socio_no_se_da_de_baja_desde_la_app(string $rol): void
    {
        $cuenta = $this->cuentaDeUsuario(['correo' => self::CORREO, 'nombre' => 'Persona de Prueba']);
        $cuenta->roles()->attach(Rol::query()->where('codigo', $rol)->value('id_roles'));
        $cliente = app(ClienteDeLaCuenta::class)->obtener($cuenta, app(Pasarelas::class)->configurada());
        $token = $cuenta->createToken('app')->plainTextToken;

        $this->borrarCuenta($token)->assertConflict()->assertExactJson(['message' => self::CUENTA_DE_SOCIO, 'motivo' => 'baja_no_permitida']);

        $this->assertNadaCambio($cuenta, $token, $cliente);
    }

    #[TestDox('perfil-usuario-E16: con Stripe, el cliente de la cuenta se borra con DELETE /v1/customers/{id}, y uno que Stripe ya no tiene no detiene la baja')]
    public function test_perfil_usuario_e16_con_stripe_se_borra_el_cliente(): void
    {
        Http::preventStrayRequests();
        config(['pasarela.pasarela' => PasarelaStripe::CODIGO, 'pasarela.stripe.llave' => 'llave-de-prueba-de-stripe']);
        Http::fake([
            'https://api.stripe.com/v1/customers/cus_de_prueba' => Http::response(['id' => 'cus_de_prueba', 'object' => 'customer', 'deleted' => true]),
            'https://api.stripe.com/v1/customers/cus_que_ya_no_existe' => Http::response(['error' => ['type' => 'invalid_request_error', 'code' => 'resource_missing']], 404),
        ]);
        $ana = $this->cuentaDeUsuario(['correo' => self::CORREO]);
        ClientePasarela::create(['id_usuarios' => $ana->getKey(), 'pasarela' => PasarelaStripe::CODIGO, 'id_pasarela_cliente' => 'cus_de_prueba']);
        $beto = $this->cuentaDeUsuario(['correo' => 'beto@ejemplo.com']);
        ClientePasarela::create(['id_usuarios' => $beto->getKey(), 'pasarela' => PasarelaStripe::CODIGO, 'id_pasarela_cliente' => 'cus_que_ya_no_existe']);

        $this->borrarCuenta($ana->createToken('app')->plainTextToken)->assertNoContent();
        $this->borrarCuenta($beto->createToken('app')->plainTextToken)->assertNoContent();

        Http::assertSent(fn (Request $peticion): bool => $peticion->method() === 'DELETE'
            && $peticion->url() === 'https://api.stripe.com/v1/customers/cus_de_prueba'
            && $peticion->hasHeader('Authorization', 'Bearer llave-de-prueba-de-stripe'));
        Http::assertSentCount(2);
        $this->assertSame(0, ClientePasarela::count());
        $this->assertSame(2, Usuario::onlyTrashed()->count());
    }

    #[TestDox('perfil-usuario-E16: si Stripe no responde, la baja no se hace a medias: responde 503, no borra nada y la sesión sigue abierta')]
    public function test_perfil_usuario_e16_sin_stripe_no_se_borra_nada(): void
    {
        Http::preventStrayRequests();
        config(['pasarela.pasarela' => PasarelaStripe::CODIGO, 'pasarela.stripe.llave' => 'llave-de-prueba-de-stripe']);
        Http::fake(['https://api.stripe.com/*' => Http::response(['error' => ['type' => 'api_error']], 500)]);
        $cuenta = $this->cuentaDeUsuario(['correo' => self::CORREO, 'nombre' => 'Persona de Prueba']);
        ClientePasarela::create(['id_usuarios' => $cuenta->getKey(), 'pasarela' => PasarelaStripe::CODIGO, 'id_pasarela_cliente' => 'cus_de_prueba']);
        $token = $cuenta->createToken('app')->plainTextToken;

        $this->borrarCuenta($token)->assertStatus(503)->assertExactJson(['message' => self::SIN_PASARELA, 'motivo' => 'pasarela_no_disponible']);

        $this->assertNadaCambio($cuenta, $token, 'cus_de_prueba');
    }

    /**
     * La cuenta sigue como estaba: con su nombre y su correo, sin borrar, con su cliente en la pasarela y con la sesión
     * abierta; a la pasarela no se le pidió borrar nada.
     */
    private function assertNadaCambio(Usuario $cuenta, string $token, string $cliente): void
    {
        $despues = Usuario::withTrashed()->findOrFail($cuenta->getKey());
        $this->assertFalse($despues->trashed());
        $this->assertSame(self::CORREO, $despues->correo);
        $this->assertSame('Persona de Prueba', $despues->nombre);
        $this->assertSame($cliente, ClientePasarela::query()->where('id_usuarios', $cuenta->getKey())->value('id_pasarela_cliente'));
        $this->assertSame([], config('pasarela.pasarela') === PasarelaSimulada::CODIGO ? $this->peticionesDe('borrar_cliente') : []);
        $this->comoToken($token)->getJson('/api/cuenta')->assertOk();
    }

    private function direccionCompletaDe(Usuario $cuenta, Plaza $plaza): Direccion
    {
        $direccion = $this->direccionDe($cuenta, $plaza);
        $direccion->forceFill([
            'alias' => 'Casa',
            'calle' => 'Calle Olmo',
            'numero_exterior' => '12',
            'numero_interior' => 'B',
            'codigo_postal' => '34000',
            'referencias' => 'Portón verde, junto a la tienda.',
            'ubicacion' => ['latitud' => 10.12345, 'longitud' => -119.45678],
        ])->save();

        return $direccion->fresh();
    }

    private function copiaEn(Pedido $pedido, Direccion $direccion): PedidoDireccion
    {
        return $pedido->direcciones()->create([
            'id_plazas' => $pedido->id_plazas,
            'tipo' => PedidoDireccion::RECOLECCION,
            'id_direcciones' => $direccion->getKey(),
            'alias' => 'Casa',
            'calle' => 'Calle Olmo',
            'numero_exterior' => '12',
            'numero_interior' => 'B',
            'colonia' => 'Colonia de prueba',
            'codigo_postal' => '34000',
            'municipio' => 'Municipio de prueba',
            'referencias' => 'Portón verde, junto a la tienda.',
            'ubicacion' => ['latitud' => 10.12345, 'longitud' => -119.45678],
        ]);
    }

    private function pedidoEn(Usuario $cuenta, Plaza $plaza, string $estado, string $ventana = '2026-12-10 17:00:00+00'): Pedido
    {
        $pedido = $this->pedidoDe($cuenta, $plaza);
        $inicio = CarbonImmutable::parse($ventana);
        $pedido->forceFill([
            'id_estados_pedido' => EstadoPedido::query()->where('codigo', $estado)->value('id_estados_pedido'),
            'ventana_inicio' => $inicio,
            'ventana_fin' => $inicio->addHour(),
            'monto_estimado' => '150.00',
            'folio' => $estado === EstadoPedido::POR_PAGAR ? null : 'F-'.$pedido->getKey(),
            'confirmado_en' => $estado === EstadoPedido::POR_PAGAR ? null : '2026-12-09 12:00:00+00',
        ])->save();

        return $pedido->fresh(['estado']);
    }

    private function pagoDe(Pedido $pedido, string $estado): Pago
    {
        return Pago::create([
            'id_pedidos' => $pedido->getKey(),
            'id_plazas' => $pedido->id_plazas,
            'tipo' => Pago::COBRO,
            'metodo' => Pago::TARJETA,
            'pasarela' => PasarelaSimulada::CODIGO,
            'monto' => '150.00',
            'estado' => $estado,
            'pagado_en' => $estado === Pago::PAGADO ? '2026-12-09 12:00:00+00' : null,
        ]);
    }

    /**
     * La latitud y la longitud del punto de la fila, como las guarda la base.
     *
     * @return array{float, float}
     */
    private function punto(string $tabla, string $llave, int $id): array
    {
        $fila = DB::table($tabla)
            ->selectRaw('ST_Y(ubicacion::geometry) as latitud, ST_X(ubicacion::geometry) as longitud')
            ->where($llave, $id)
            ->sole();

        return [(float) $fila->latitud, (float) $fila->longitud];
    }

    private function simulada(): PasarelaSimulada
    {
        return app(PasarelaSimulada::class);
    }

    /**
     * Las peticiones que recibió la pasarela simulada de esa operación.
     *
     * @return list<array<string, string>>
     */
    private function peticionesDe(string $operacion): array
    {
        return array_values(array_filter(
            $this->simulada()->peticiones(),
            fn (array $peticion): bool => $peticion['operacion'] === $operacion,
        ));
    }

    private function borrarCuenta(string $token): TestResponse
    {
        return $this->comoToken($token)->deleteJson('/api/cuenta');
    }

    private function comoToken(string $token): static
    {
        $this->olvidarSesion();

        return $this->withToken($token);
    }

    /**
     * La aplicación de la prueba conserva la cuenta autenticada entre peticiones; un servidor real no.
     */
    private function olvidarSesion(): void
    {
        $this->app['auth']->forgetGuards();
        $this->withoutToken();
    }
}
