<?php

namespace Tests\Feature\PerfilUsuario;

use App\Cobro\ClienteDeLaCuenta;
use App\Cobro\Pasarelas;
use App\Cobro\PasarelaSimulada;
use App\Esquema\RevisorDeEsquema;
use App\Esquema\Violacion;
use App\Models\ClientePasarela;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\PerfilUsuario\Soporte\PerfilDePrueba;
use Tests\TestCase;

/**
 * "Métodos de pago" del perfil, con la pasarela simulada (NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo A #15;
 * C-198; DD-055, lectura provisional de Claude, que sigue abierta; adenda del 2026-12-15 de ADR-0024, la de los métodos
 * de pago): la cuenta ve las tarjetas que guardó en la pasarela, leídas de ella; quita una; y abre el checkout de la
 * pasarela para guardar otra. Nadie ve ni quita las tarjetas de otra cuenta. La plataforma solo guarda el cliente de la
 * pasarela de cada cuenta, en clientes_pasarela: ninguna tarjeta.
 *
 * Lo mismo contra la API de Stripe, simulada, está en Tests\Feature\Pago\TarjetasConStripeTest; y contra su sandbox, en
 * Tests\Integracion\Pago\SandboxPasarelaTest.
 *
 * Escenarios: perfil-usuario-E07, E18, E19 y E20, y modelo-E01 a modelo-E17 sobre la tabla nueva · Spec:
 * openspec/changes/perfil-y-soporte/specs/perfil-usuario/spec.md · Tareas 3.0 y 3.1
 */
class TarjetaGuardadaTest extends TestCase
{
    use PerfilDePrueba;
    use RefreshDatabase;

    /** SQLSTATE de PostgreSQL cuando un valor repite un único. */
    private const VALOR_REPETIDO = '23505';

    /** SQLSTATE de PostgreSQL cuando una fila no cumple un CHECK. */
    private const CHECK_INCUMPLIDO = '23514';

    #[TestDox('perfil-usuario-E07: la cuenta ve las tarjetas que guardó en la pasarela, con su marca, sus últimos cuatro y su vencimiento, y nada más')]
    public function test_perfil_usuario_e07_la_cuenta_ve_sus_tarjetas_guardadas(): void
    {
        $cuenta = $this->cuentaDeUsuario();
        $cliente = $this->clienteDe($cuenta);
        $visa = $this->simulada()->guardarTarjeta($cliente);
        $mastercard = $this->simulada()->guardarTarjeta($cliente, 'mastercard', '4444', 3, 2029);

        $this->comoCuenta($cuenta)->getJson('/api/perfil/tarjetas')
            ->assertOk()
            ->assertExactJson(['tarjetas' => [
                ['id' => $visa->id, 'marca' => 'visa', 'ultimos_4' => '4242', 'vence_mes' => 12, 'vence_anio' => 2034],
                ['id' => $mastercard->id, 'marca' => 'mastercard', 'ultimos_4' => '4444', 'vence_mes' => 3, 'vence_anio' => 2029],
            ]]);

        // Se las pidió a la pasarela, con su llave y por el cliente de la cuenta.
        $this->assertSame(
            [['operacion' => 'tarjetas_guardadas', 'autorizacion' => 'Bearer '.config('pasarela.simulada.llave'), 'cliente' => $cliente]],
            $this->peticionesDe('tarjetas_guardadas'),
        );
    }

    #[TestDox('perfil-usuario-E07: una cuenta que nunca pagó ni guardó una tarjeta no tiene ninguna, y no se le pregunta a la pasarela ni se le crea un cliente')]
    public function test_perfil_usuario_e07_sin_cliente_en_la_pasarela_no_hay_tarjetas(): void
    {
        $this->comoCuenta($this->cuentaDeUsuario())->getJson('/api/perfil/tarjetas')
            ->assertOk()
            ->assertExactJson(['tarjetas' => []]);

        $this->assertSame([], $this->simulada()->peticiones());
        $this->assertSame(0, ClientePasarela::count());
    }

    #[TestDox('perfil-usuario-E07: el cliente de la pasarela es uno por cuenta: pedirlo otra vez devuelve el mismo, sin pedirle otro a la pasarela, y la pasarela misma devuelve el mismo a la misma cuenta')]
    public function test_perfil_usuario_e07_el_cliente_de_la_pasarela_es_uno_por_cuenta(): void
    {
        $cuenta = $this->cuentaDeUsuario();
        $otra = $this->cuentaDeUsuario();

        $primero = $this->clienteDe($cuenta);
        $this->assertSame($primero, $this->clienteDe($cuenta));
        $this->assertNotSame($primero, $this->clienteDe($otra));

        $this->assertCount(2, $this->peticionesDe('crear_cliente'));
        $this->assertSame(1, ClientePasarela::query()->where('id_usuarios', $cuenta->getKey())->count());
        $guardado = ClientePasarela::query()->where('id_usuarios', $cuenta->getKey())->sole();
        $this->assertSame(PasarelaSimulada::CODIGO, $guardado->pasarela);
        $this->assertSame($primero, $guardado->id_pasarela_cliente);

        // Como la llave de idempotencia de Stripe: si la fila no alcanzó a guardarse, la pasarela devuelve el mismo.
        $this->assertSame($primero, $this->simulada()->crearCliente($cuenta));
    }

    #[TestDox('perfil-usuario-E18: la cuenta quita una de sus tarjetas; la pasarela la quita y la lista ya no la trae')]
    public function test_perfil_usuario_e18_la_cuenta_quita_una_de_sus_tarjetas(): void
    {
        $cuenta = $this->cuentaDeUsuario();
        $cliente = $this->clienteDe($cuenta);
        $quitada = $this->simulada()->guardarTarjeta($cliente);
        $queda = $this->simulada()->guardarTarjeta($cliente, 'amex', '0005', 1, 2030);

        $this->comoCuenta($cuenta)->deleteJson('/api/perfil/tarjetas/'.$quitada->id)->assertNoContent();

        $this->assertSame([$quitada->id], array_column($this->peticionesDe('quitar_tarjeta'), 'tarjeta'));
        $this->comoCuenta($cuenta)->getJson('/api/perfil/tarjetas')
            ->assertOk()
            ->assertJsonPath('tarjetas.*.id', [$queda->id]);

        // Otra vez la misma: ya no es de las suyas.
        $this->comoCuenta($cuenta)->deleteJson('/api/perfil/tarjetas/'.$quitada->id)
            ->assertNotFound()
            ->assertExactJson(['message' => 'No existe la tarjeta.']);
    }

    #[TestDox('perfil-usuario-E20: nadie ve ni quita las tarjetas de otra cuenta: su lista no las trae, y quitarla responde 404 como una que no existe, sin pedirle nada a la pasarela')]
    public function test_perfil_usuario_e20_nadie_ve_ni_quita_las_tarjetas_de_otra_cuenta(): void
    {
        $cuenta = $this->cuentaDeUsuario();
        $propia = $this->simulada()->guardarTarjeta($this->clienteDe($cuenta));
        $otra = $this->cuentaDeUsuario();
        $ajena = $this->simulada()->guardarTarjeta($this->clienteDe($otra), 'mastercard', '5100');

        $this->comoCuenta($cuenta)->getJson('/api/perfil/tarjetas')
            ->assertOk()
            ->assertJsonPath('tarjetas.*.id', [$propia->id])
            ->assertDontSee($ajena->id)
            ->assertDontSee('5100');

        foreach ([$ajena->id, 'tarjeta-que-no-existe'] as $tarjeta) {
            $this->comoCuenta($cuenta)->deleteJson('/api/perfil/tarjetas/'.$tarjeta)
                ->assertNotFound()
                ->assertExactJson(['message' => 'No existe la tarjeta.']);
        }

        // Una cuenta sin cliente tampoco quita nada.
        $this->comoCuenta($this->cuentaDeUsuario())->deleteJson('/api/perfil/tarjetas/'.$ajena->id)->assertNotFound();

        $this->assertSame([], $this->peticionesDe('quitar_tarjeta'));
        $this->comoCuenta($otra)->getJson('/api/perfil/tarjetas')->assertJsonPath('tarjetas.*.id', [$ajena->id]);
    }

    #[TestDox('perfil-usuario-E20: las rutas de los métodos de pago son del usuario: un socio de lavandería recibe 403 y una petición sin sesión, 401')]
    public function test_perfil_usuario_e20_los_metodos_de_pago_son_del_rol_de_usuario(): void
    {
        $socio = Usuario::factory()->conRol(Rol::LAVANDERIA)->create();

        $this->comoCuenta($socio)->getJson('/api/perfil/tarjetas')->assertForbidden();
        $this->comoCuenta($socio)->postJson('/api/perfil/tarjetas')->assertForbidden();
        $this->comoCuenta($socio)->deleteJson('/api/perfil/tarjetas/tarjeta')->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => ''])->getJson('/api/perfil/tarjetas')->assertUnauthorized();
    }

    #[TestDox('perfil-usuario-E19: "Agregar tarjeta" da el checkout de la pasarela para guardarla, con el cliente de la cuenta, que se crea si no tenía; al guardarla ahí, regresa a la app y la lista la trae')]
    public function test_perfil_usuario_e19_agregar_una_tarjeta_por_el_checkout_de_la_pasarela(): void
    {
        $cuenta = $this->cuentaDeUsuario();

        $respuesta = $this->comoCuenta($cuenta)->postJson('/api/perfil/tarjetas', ['numero' => '4242424242424242'])->assertOk();

        $cliente = ClientePasarela::query()->where('id_usuarios', $cuenta->getKey())->sole()->id_pasarela_cliente;
        $respuesta->assertExactJson(['checkout' => [
            'url' => route('desarrollo.pasarela.tarjeta', $cliente),
            'regreso' => config('pasarela.regreso'),
        ]]);
        $this->assertSame([$cliente], array_column($this->peticionesDe('checkout_para_guardar_tarjeta'), 'cliente'));
        // Ningún número de tarjeta llega a la pasarela ni a la base.
        $this->assertStringNotContainsString('4242424242424242', json_encode($this->simulada()->peticiones()));

        // En la página de la pasarela, la persona la guarda y regresa a la app.
        $this->get(route('desarrollo.pasarela.tarjeta', $cliente))->assertOk()->assertSee('Guardar la tarjeta de prueba');
        $this->post(route('desarrollo.pasarela.tarjeta.resultado', $cliente), ['resultado' => 'guardar'])
            ->assertRedirect(config('pasarela.regreso').'?resultado=exito&tarjeta=nueva');

        $this->comoCuenta($cuenta)->getJson('/api/perfil/tarjetas')
            ->assertOk()
            ->assertJsonPath('tarjetas.0.marca', 'visa')
            ->assertJsonPath('tarjetas.0.ultimos_4', '4242')
            ->assertJsonCount(1, 'tarjetas');

        // Pedir otra vez el checkout usa el mismo cliente.
        $this->comoCuenta($cuenta)->postJson('/api/perfil/tarjetas')->assertOk();
        $this->assertCount(1, $this->peticionesDe('crear_cliente'));
    }

    #[TestDox('perfil-usuario-E19: si la persona cancela en la página de la pasarela, regresa a la app con error y no se guarda nada')]
    public function test_perfil_usuario_e19_cancelar_no_guarda_nada(): void
    {
        $cuenta = $this->cuentaDeUsuario();
        $cliente = $this->clienteDe($cuenta);

        $this->post(route('desarrollo.pasarela.tarjeta.resultado', $cliente), ['resultado' => 'cancelar'])
            ->assertRedirect(config('pasarela.regreso').'?resultado=error&tarjeta=nueva');

        $this->assertSame([], $this->simulada()->tarjetasGuardadas($cliente));
        // Un cliente que la pasarela simulada no tiene no tiene página.
        $this->get(route('desarrollo.pasarela.tarjeta', 'cliente-que-no-existe'))->assertNotFound();
    }

    #[TestDox('perfil-usuario-E19: la página de regreso lleva a la app con tarjeta=nueva, sin leer ni cambiar nada; otro valor de tarjeta responde 404')]
    public function test_perfil_usuario_e19_la_pagina_de_regreso_de_la_tarjeta(): void
    {
        $this->get('/pasarela/regreso?resultado=exito&tarjeta=nueva')
            ->assertRedirect(config('pasarela.regreso').'?resultado=exito&tarjeta=nueva');
        $this->get('/pasarela/regreso?resultado=error&tarjeta=nueva')
            ->assertRedirect(config('pasarela.regreso').'?resultado=error&tarjeta=nueva');
        $this->get('/pasarela/regreso?resultado=exito&tarjeta=otra')->assertNotFound();
        $this->get('/pasarela/regreso?resultado=otro&tarjeta=nueva')->assertNotFound();

        config(['pasarela.regreso' => null]);
        $this->get('/pasarela/regreso?resultado=exito&tarjeta=nueva')->assertOk();
    }

    #[TestDox('perfil-usuario-E07: sin pasarela en el entorno, los métodos de pago responden 503 sin datos')]
    public function test_perfil_usuario_e07_sin_pasarela_responde_503(): void
    {
        $cuenta = $this->cuentaDeUsuario();
        config(['pasarela.pasarela' => null]);
        $sinPasarela = ['message' => 'El pago no está disponible por ahora.'];

        $this->comoCuenta($cuenta)->getJson('/api/perfil/tarjetas')->assertStatus(503)->assertExactJson($sinPasarela);
        $this->comoCuenta($cuenta)->postJson('/api/perfil/tarjetas')->assertStatus(503)->assertExactJson($sinPasarela);
        $this->comoCuenta($cuenta)->deleteJson('/api/perfil/tarjetas/tarjeta')->assertStatus(503)->assertExactJson($sinPasarela);
        $this->assertSame(0, ClientePasarela::count());
    }

    #[TestDox('modelo-E01 a modelo-E17: la tabla clientes_pasarela existe, cumple la prueba de esquema y solo guarda la referencia del cliente')]
    public function test_modelo_e01_a_e17_la_tabla_clientes_pasarela(): void
    {
        $this->assertSame(
            ['id_clientes_pasarela', 'id_usuarios', 'pasarela', 'id_pasarela_cliente', 'created_at', 'updated_at'],
            Schema::getColumnListing('clientes_pasarela'),
        );

        $violaciones = array_filter(
            (new RevisorDeEsquema)->revisar(),
            fn (Violacion $violacion): bool => $violacion->tabla === 'clientes_pasarela',
        );
        $this->assertSame([], array_values(array_map('strval', $violaciones)));
    }

    #[TestDox('modelo-E06 y modelo-E14: la base no admite dos clientes de la misma pasarela para una cuenta, ni el mismo cliente para dos cuentas, ni otra pasarela que stripe o simulada')]
    public function test_modelo_e06_y_e14_los_unicos_y_la_pasarela_de_clientes_pasarela(): void
    {
        $cuenta = $this->cuentaDeUsuario();
        $otra = $this->cuentaDeUsuario();
        $fila = fn (Usuario $de, string $pasarela, string $cliente) => DB::table('clientes_pasarela')->insert([
            'id_usuarios' => $de->getKey(),
            'pasarela' => $pasarela,
            'id_pasarela_cliente' => $cliente,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $fila($cuenta, 'simulada', 'cliente-uno');
        $fila($cuenta, 'stripe', 'cus_uno');

        $this->assertRechazada(fn () => $fila($cuenta, 'simulada', 'cliente-dos'), self::VALOR_REPETIDO);
        $this->assertRechazada(fn () => $fila($otra, 'simulada', 'cliente-uno'), self::VALOR_REPETIDO);
        $this->assertRechazada(fn () => $fila($otra, 'conekta', 'cliente-tres'), self::CHECK_INCUMPLIDO);
        $this->assertRechazada(fn () => $fila($otra, 'simulada', ' '), self::CHECK_INCUMPLIDO);
        $this->assertSame(2, ClientePasarela::count());
    }

    /**
     * El cliente de la pasarela simulada de la cuenta, por el camino real.
     */
    private function clienteDe(Usuario $cuenta): string
    {
        return app(ClienteDeLaCuenta::class)->obtener($cuenta, app(Pasarelas::class)->configurada());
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

    /**
     * La base rechaza la fila con ese SQLSTATE. Cada intento va en su punto de guardado, para seguir después del error.
     */
    private function assertRechazada(callable $insertar, string $estado): void
    {
        try {
            DB::transaction(fn () => $insertar());
            $this->fail("La base aceptó la fila; se esperaba el SQLSTATE {$estado}.");
        } catch (QueryException $error) {
            $this->assertSame($estado, $error->getCode());
        }
    }
}
