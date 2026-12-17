<?php

namespace Tests\Feature\Confirmacion;

use App\Models\Pedido;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * Crear el pedido una sola vez por envío del resumen (auditoria-ub-mode-2026-12-09.md, hallazgo I4; confirmacion-E21):
 * la app manda con "Confirmar y pagar" una clave de envío, la misma mientras el resumen no cambie. Si la respuesta se
 * pierde (la red lenta, "sin conexión") y la persona vuelve a tocar, el servidor no crea otro pedido: responde 200 con
 * el que ya creó con esa clave, aunque la ventana ya haya empezado. La misma clave con otro resumen se rechaza. Sin
 * clave, como antes, cada envío crea su pedido.
 *
 * El reloj se fija en el jueves de prueba (PedidosDePrueba). Todo es ficticio.
 *
 * Escenario: confirmacion-E21 · Spec: openspec/changes/resumen-y-confirmacion/specs/confirmacion/spec.md
 */
class CrearPedidoUnaVezTest extends TestCase
{
    use AgendaDePrueba;
    use LavanderiasDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;

    private const CLAVE = 'mj8x2k-4f9a1b-77c0de';

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedido();
    }

    #[TestDox('confirmacion-E21 (I4): el mismo resumen con la misma clave, enviado dos veces, crea un solo pedido; la segunda respuesta es 200 con el mismo pedido')]
    public function test_confirmacion_e21_la_misma_clave_crea_un_solo_pedido(): void
    {
        $cuenta = $this->cuentaDeUsuario();
        $resumen = $this->resumen($this->direccionDe($cuenta), datos: ['clave_de_envio' => self::CLAVE]);

        $primero = $this->aceptarResumen($cuenta, $resumen)->assertCreated()->json('pedido');
        $segundo = $this->aceptarResumen($cuenta, $resumen)->assertOk()->json('pedido');

        $this->assertSame($primero['id_publico'], $segundo['id_publico']);
        $this->assertSame($primero, $segundo);
        $this->assertSame(1, Pedido::query()->count());
    }

    #[TestDox('confirmacion-E21 (I4): el reintento con la misma clave cuando la ventana ya empezó devuelve el pedido creado, en lugar de rechazar la ventana')]
    public function test_confirmacion_e21_el_reintento_tardio_devuelve_el_mismo(): void
    {
        $cuenta = $this->cuentaDeUsuario();
        $resumen = $this->resumen($this->direccionDe($cuenta), datos: ['clave_de_envio' => self::CLAVE]);
        $creado = $this->aceptarResumen($cuenta, $resumen)->assertCreated()->json('pedido.id_publico');

        $this->travelTo(CarbonImmutable::parse(self::JUEVES_DE_PRUEBA.' 11:30', self::ZONA_HORARIA));

        $this->aceptarResumen($cuenta, $resumen)->assertOk()->assertJsonPath('pedido.id_publico', $creado);
        // Sin la clave, el mismo resumen ya no se acepta: la ventana empezó.
        $sinClave = $resumen;
        unset($sinClave['clave_de_envio']);
        $this->aceptarResumen($cuenta, $sinClave)->assertUnprocessable()->assertJsonValidationErrors('ventana');
        $this->assertSame(1, Pedido::query()->count());
    }

    #[TestDox('confirmacion-E21 (I4): la misma clave con otro resumen se rechaza en clave_de_envio, sin crear otro pedido')]
    public function test_confirmacion_e21_la_misma_clave_con_otro_resumen_se_rechaza(): void
    {
        $cuenta = $this->cuentaDeUsuario();
        $recogida = $this->direccionDe($cuenta);
        $this->aceptarResumen($cuenta, $this->resumen($recogida, datos: ['clave_de_envio' => self::CLAVE]))->assertCreated();

        $this->aceptarResumen($cuenta, $this->resumen($recogida, datos: ['clave_de_envio' => self::CLAVE, 'kilos' => 7]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.clave_de_envio', ['Esta clave de envío ya se usó con otro pedido.']);

        $this->assertSame(1, Pedido::query()->count());
    }

    #[TestDox('confirmacion-E21: la clave es de cada cuenta: otra cuenta con la misma clave crea su propio pedido; sin clave, cada envío crea el suyo, como antes')]
    public function test_confirmacion_e21_la_clave_es_de_cada_cuenta_y_sin_clave_crea_cada_vez(): void
    {
        $una = $this->cuentaDeUsuario();
        $otra = $this->cuentaDeUsuario();

        $deUna = $this->aceptarResumen($una, $this->resumen($this->direccionDe($una), datos: ['clave_de_envio' => self::CLAVE]))
            ->assertCreated()->json('pedido.id_publico');
        $deOtra = $this->aceptarResumen($otra, $this->resumen($this->direccionDe($otra), datos: ['clave_de_envio' => self::CLAVE]))
            ->assertCreated()->json('pedido.id_publico');
        $this->assertNotSame($deUna, $deOtra);

        $sinClave = $this->resumen($this->direccionDe($una));
        $this->aceptarResumen($una, $sinClave)->assertCreated();
        $this->aceptarResumen($una, $sinClave)->assertCreated();
        $this->assertSame(4, Pedido::query()->count());
    }

    #[TestDox('confirmacion-E21: una clave que no es texto o que pasa de 100 caracteres se rechaza en su campo, sin crear nada')]
    public function test_confirmacion_e21_una_clave_que_no_sirve_se_rechaza(): void
    {
        $cuenta = $this->cuentaDeUsuario();
        $recogida = $this->direccionDe($cuenta);

        foreach ([['una', 'lista'], Str::repeat('k', 101)] as $clave) {
            $this->aceptarResumen($cuenta, $this->resumen($recogida, datos: ['clave_de_envio' => $clave]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors('clave_de_envio');
        }

        $this->assertSame(0, Pedido::query()->count());
    }
}
