<?php

namespace Tests\Feature\Repartidor;

use App\Models\EstadoPedido;
use App\Models\Pedido;
use App\Models\PedidoAsignacion;
use App\Models\Repartidor;
use App\Models\Usuario;
use App\Repartidores\AsignacionDeRepartidor;
use App\Repartidores\RepartidorElegido;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\AdministracionEnLaApp\Soporte\SesionesDeLaApp;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\Estados\Soporte\EstadosDePrueba;
use Tests\Feature\PedidosLavanderia\Soporte\PedidosDeLaLavanderiaDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\Feature\Repartidor\Soporte\RepartidorDePrueba;
use Tests\TestCase;

/**
 * La asignación a mano de un pedido a un repartidor (NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3, Módulo C #2, "Pedidos
 * asignados", sin asignación automática; C-260; hallazgos A6, M8, D2 e I10 de las auditorías del 2026-12-07 y del
 * 2026-12-09), por la API de la administración, POST /api/administracion/monitoreo/{id_publico}/asignacion, y por la de la
 * lavandería, POST /api/lavanderia/pedidos/{id_publico}/asignacion. Las dos llaman a App\Repartidores\
 * AsignacionDeRepartidor; a quién se le puede asignar lo decide Autorizacion::repartidoresQueAsigna().
 *
 * Aquí ninguna oferta se crea con la fábrica: todas salen de la operación nueva, como en producción.
 *
 * Escenarios: repartidor-E13, repartidor-E18, repartidor-E38 a repartidor-E42 · Spec:
 * openspec/changes/repartidor/specs/repartidor/spec.md · Tareas 3.1 a 3.5
 */
class AsignacionTest extends TestCase
{
    use AgendaDePrueba;
    use EstadosDePrueba;
    use LavanderiasDePrueba;
    use PedidosDeLaLavanderiaDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;
    use RepartidorDePrueba;
    use SesionesDeLaApp;

    private Usuario $administracion;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedido();
        $this->administracion = $this->cuentaDeAdministracion();
    }

    #[TestDox('repartidor-E13 y E38: la administración asigna un pedido pagado a un repartidor activo de su plaza; queda una oferta "ofrecido" con la cuenta que asignó, el pedido no cambia de estado, y el repartidor lo ve en su lista y lo puede aceptar')]
    public function test_repartidor_e38_la_administracion_asigna_el_pedido(): void
    {
        $pedido = $this->pedidoConfirmadoDe($this->cuentaDeUsuario());
        $repartidor = $this->repartidorActivo();
        $eventos = $this->eventosDe($pedido);

        $this->asignarComoAdministracion($pedido, $repartidor)
            ->assertOk()
            ->assertJsonPath('pedido.id_publico', $pedido->id_publico)
            ->assertJsonPath('pedido.asignable', true)
            ->assertJsonPath('pedido.repartidor', [
                'id_publico' => $repartidor->id_publico,
                'nombre' => $repartidor->cuenta->nombre,
                'asignacion' => PedidoAsignacion::OFRECIDO,
                'motivo' => null,
            ]);

        $oferta = $pedido->asignaciones()->sole();
        $this->assertSame(PedidoAsignacion::OFRECIDO, $oferta->estado);
        $this->assertSame($repartidor->getKey(), $oferta->id_repartidores);
        $this->assertSame($this->administracion->getKey(), $oferta->id_usuarios);
        $this->assertNull($oferta->respondido_en);
        // La oferta no es un estado del pedido (ADR-0021).
        $this->assertPedidoSinCambio($pedido, EstadoPedido::CONFIRMADO, $eventos);
        $this->assertNull($pedido->fresh()->id_repartidores);

        $this->assertSame([$pedido->id_publico], $this->idsDeLaListaDelRepartidor($this->listaDelRepartidor($repartidor)));
        $this->comoRepartidor($repartidor)->postJson("/api/repartidor/pedidos/{$pedido->id_publico}/aceptar")
            ->assertOk()
            ->assertJsonPath('pedido.asignacion.estado', PedidoAsignacion::ACEPTADO);
    }

    #[TestDox('repartidor-E38: la lista de la administración trae el pedido y los repartidores activos de su plaza, de cualquier lavandería o de ninguna, por nombre; nunca uno pendiente, suspendido, de baja o de otra plaza')]
    public function test_repartidor_e38_los_repartidores_que_ve_la_administracion(): void
    {
        $pedido = $this->pedidoConfirmadoDe($this->cuentaDeUsuario());
        $beto = $this->repartidorLlamado('Beto de prueba', Repartidor::factory()->en($this->plaza));
        $ana = $this->repartidorLlamado('Ana de prueba', Repartidor::factory()->deLaLavanderia($this->lavanderia));
        $this->repartidorLlamado('Suspendido de prueba', Repartidor::factory()->en($this->plaza)->suspendido());
        $this->repartidorLlamado('De baja de prueba', Repartidor::factory()->en($this->plaza)->deBaja());
        $this->repartidorLlamado('Pendiente de prueba', Repartidor::factory()->pendiente());
        [$otraPlaza] = $this->otraPlazaConLavanderia();
        $this->repartidorLlamado('De otra plaza', Repartidor::factory()->en($otraPlaza));

        $this->repartidoresComoAdministracion($pedido)
            ->assertOk()
            ->assertJsonPath('pedido.id_publico', $pedido->id_publico)
            ->assertJsonPath('pedido.repartidor', null)
            ->assertJsonPath('pedido.asignable', true)
            ->assertJsonPath('repartidores', [
                [
                    'id_publico' => $ana->id_publico,
                    'nombre' => 'Ana de prueba',
                    'tipo_vehiculo' => 'Motocicleta',
                    'lavanderia' => $this->lavanderia->nombre,
                ],
                ['id_publico' => $beto->id_publico, 'nombre' => 'Beto de prueba', 'tipo_vehiculo' => 'Motocicleta', 'lavanderia' => null],
            ]);
    }

    #[TestDox('repartidor-E41 y E44: la lavandería asigna su pedido a uno de sus repartidores; su lista trae solo los suyos que operan, activos en su plaza (nunca uno suspendido o de baja), y el pedido sale con quién lo reparte')]
    public function test_repartidor_e41_la_lavanderia_asigna_a_uno_de_los_suyos(): void
    {
        $pedido = $this->pedidoAceptadoDe($this->cuentaDeUsuario());
        $suyo = $this->repartidorLlamado('Repartidor de la lavandería', Repartidor::factory()->deLaLavanderia($this->lavanderia));
        $this->repartidorLlamado('Suyo suspendido', Repartidor::factory()->deLaLavanderia($this->lavanderia)->suspendido());
        $this->repartidorLlamado('Suyo de baja', Repartidor::factory()->deLaLavanderia($this->lavanderia)->deBaja());
        $this->repartidorActivo();
        Repartidor::factory()->deLaLavanderia($this->otraLavanderia())->create();
        $socio = $this->cuentaDeLaLavanderia($pedido);

        $this->repartidoresComoLavanderia($socio, $pedido)
            ->assertOk()
            ->assertJsonPath('pedido.id_publico', $pedido->id_publico)
            ->assertJsonPath('repartidores', [[
                'id_publico' => $suyo->id_publico,
                'nombre' => 'Repartidor de la lavandería',
                'tipo_vehiculo' => 'Motocicleta',
                'lavanderia' => $this->lavanderia->nombre,
            ]]);

        $this->asignarComoLavanderia($socio, $pedido, $suyo)
            ->assertOk()
            ->assertJsonPath('pedido.repartidor.id_publico', $suyo->id_publico)
            ->assertJsonPath('pedido.repartidor.asignacion', PedidoAsignacion::OFRECIDO)
            ->assertJsonPath('pedido.asignable', true);

        $this->assertSame($socio->getKey(), $pedido->asignaciones()->sole()->id_usuarios);
        $this->listaDeLaLavanderia($socio)
            ->assertOk()
            ->assertJsonPath('pedidos.0.repartidor.nombre', 'Repartidor de la lavandería');
    }

    #[TestDox('repartidor-E41 y E44: la lavandería no asigna a un repartidor ajeno (de otra lavandería, sin lavandería, suspendido, de baja o que no existe): 422 en "repartidor" y nada cambia; un pedido de otra lavandería responde 404, sin datos')]
    public function test_repartidor_e41_la_lavanderia_no_asigna_a_repartidores_ajenos(): void
    {
        $pedido = $this->pedidoAceptadoDe($this->cuentaDeUsuario());
        $socio = $this->cuentaDeLaLavanderia($pedido);
        $ajenos = [
            'de otra lavandería' => Repartidor::factory()->deLaLavanderia($this->otraLavanderia())->create()->id_publico,
            'sin lavandería' => $this->repartidorActivo()->id_publico,
            'suyo, suspendido' => Repartidor::factory()->deLaLavanderia($this->lavanderia)->suspendido()->create()->id_publico,
            'suyo, de baja' => Repartidor::factory()->deLaLavanderia($this->lavanderia)->deBaja()->create()->id_publico,
            'que no existe' => '01jd8x6m3v2c9q4w5e7r8t0zzz',
            'que no es ULID' => 'repartidor',
        ];

        foreach ($ajenos as $cual => $valor) {
            $this->asignarComoLavanderia($socio, $pedido, $valor)
                ->assertUnprocessable()
                ->assertJsonPath('errors.repartidor', [RepartidorElegido::NO_SE_PUEDE]);
            $this->assertSame(0, PedidoAsignacion::query()->count(), "Asignó a un repartidor {$cual}.");
        }

        $this->asignarComoLavanderia($socio, $pedido, null)
            ->assertUnprocessable()
            ->assertJsonPath('errors.repartidor', [RepartidorElegido::SIN_REPARTIDOR]);

        // Un pedido de otra lavandería: igual que uno que no existe, y sin mirar el cuerpo.
        $deOtra = $this->pedidoConfirmadoEn($this->otraLavanderia(), $this->cuentaDeUsuario(), '12:00');
        $suyo = Repartidor::factory()->deLaLavanderia($this->lavanderia)->create();
        foreach ([$this->asignarComoLavanderia($socio, $deOtra, $suyo), $this->repartidoresComoLavanderia($socio, $deOtra)] as $respuesta) {
            $respuesta->assertNotFound()->assertExactJson(['message' => 'No existe el pedido.']);
        }
        $this->assertSame(0, PedidoAsignacion::query()->count());
    }

    #[TestDox('repartidor-E41: el usuario y el repartidor no asignan: las rutas de la lavandería y de la administración les responden 403 sin datos, y nada cambia')]
    public function test_repartidor_e41_el_usuario_y_el_repartidor_no_asignan(): void
    {
        $usuario = $this->cuentaDeUsuario();
        $pedido = $this->pedidoAceptadoDe($usuario);
        $repartidor = Repartidor::factory()->deLaLavanderia($this->lavanderia)->create();

        foreach ([$usuario, $repartidor->cuenta] as $cuenta) {
            foreach ([
                "/api/lavanderia/pedidos/{$pedido->id_publico}/asignacion",
                "/api/administracion/monitoreo/{$pedido->id_publico}/asignacion",
            ] as $ruta) {
                $this->llamarConToken($cuenta->createToken('app')->plainTextToken, 'POST', $ruta, ['repartidor' => $repartidor->id_publico])
                    ->assertForbidden()
                    ->assertExactJson(['message' => 'Esta cuenta no tiene acceso.']);
            }
        }

        $this->assertSame(0, PedidoAsignacion::query()->count());
    }

    #[TestDox('repartidor-E39: asignar otra vez el mismo pedido al mismo repartidor no duplica la oferta, ni ofrecida ni aceptada, y responde igual')]
    public function test_repartidor_e39_la_asignacion_es_idempotente(): void
    {
        $pedido = $this->pedidoAceptadoDe($this->cuentaDeUsuario());
        $repartidor = Repartidor::factory()->deLaLavanderia($this->lavanderia)->create();
        $socio = $this->cuentaDeLaLavanderia($pedido);

        $this->asignarComoAdministracion($pedido, $repartidor)->assertOk();
        $this->asignarComoAdministracion($pedido, $repartidor)->assertOk()->assertJsonPath('pedido.repartidor.asignacion', PedidoAsignacion::OFRECIDO);
        $this->asignarComoLavanderia($socio, $pedido, $repartidor)->assertOk();
        $this->assertSame(1, $pedido->asignaciones()->count());

        $this->comoRepartidor($repartidor)->postJson("/api/repartidor/pedidos/{$pedido->id_publico}/aceptar")->assertOk();
        $this->asignarComoAdministracion($pedido, $repartidor)->assertOk()->assertJsonPath('pedido.repartidor.asignacion', PedidoAsignacion::ACEPTADO);

        $oferta = $pedido->asignaciones()->sole();
        $this->assertSame(PedidoAsignacion::ACEPTADO, $oferta->estado);
        $this->assertSame($repartidor->getKey(), $pedido->fresh()->id_repartidores);
    }

    #[TestDox('repartidor-E40: reasignar un pedido ofrecido retira la oferta del primero, que deja de verlo; el nuevo lo ve y lo acepta')]
    public function test_repartidor_e40_reasignar_un_pedido_ofrecido(): void
    {
        $pedido = $this->pedidoAceptadoDe($this->cuentaDeUsuario());
        $primero = $this->repartidorActivo();
        $segundo = $this->repartidorActivo();

        $this->asignarComoAdministracion($pedido, $primero)->assertOk();
        $this->asignarComoAdministracion($pedido, $segundo)
            ->assertOk()
            ->assertJsonPath('pedido.repartidor.id_publico', $segundo->id_publico)
            ->assertJsonPath('pedido.repartidor.asignacion', PedidoAsignacion::OFRECIDO);

        $retirada = $pedido->asignaciones()->where('id_repartidores', $primero->getKey())->sole();
        $this->assertSame(PedidoAsignacion::RETIRADO, $retirada->estado);
        $this->assertNotNull($retirada->retirado_en);
        $this->assertNull($retirada->respondido_en);

        $this->assertSame([], $this->idsDeLaListaDelRepartidor($this->listaDelRepartidor($primero)));
        $this->pedidoComoRepartidor($primero, $pedido->id_publico)->assertNotFound();
        $this->comoRepartidor($primero)->postJson("/api/repartidor/pedidos/{$pedido->id_publico}/aceptar")->assertNotFound();
        $this->assertSame([$pedido->id_publico], $this->idsDeLaListaDelRepartidor($this->listaDelRepartidor($segundo)));
        $this->comoRepartidor($segundo)->postJson("/api/repartidor/pedidos/{$pedido->id_publico}/aceptar")->assertOk();
    }

    #[TestDox('repartidor-E40: reasignar un pedido que el primero ya aceptó, porque lo suspendieron, retira su oferta aceptada y el pedido deja de ser suyo; el nuevo lo acepta y lo lleva; nunca hay dos aceptadas')]
    public function test_repartidor_e40_reasignar_un_pedido_aceptado(): void
    {
        $pedido = $this->pedidoAceptadoDe($this->cuentaDeUsuario());
        $primero = $this->repartidorActivo();
        $segundo = $this->repartidorActivo();
        $this->asignarComoAdministracion($pedido, $primero)->assertOk();
        $this->comoRepartidor($primero)->postJson("/api/repartidor/pedidos/{$pedido->id_publico}/aceptar")->assertOk();
        $primero->forceFill(['estado' => Repartidor::SUSPENDIDO])->save();

        // Ya suspendido, la administración no se lo puede volver a asignar a él.
        $this->repartidoresComoAdministracion($pedido)->assertOk()->assertJsonPath('repartidores.0.id_publico', $segundo->id_publico);
        $this->asignarComoAdministracion($pedido, $primero)->assertUnprocessable();

        $this->asignarComoAdministracion($pedido, $segundo)->assertOk();

        $retirada = $pedido->asignaciones()->where('id_repartidores', $primero->getKey())->sole();
        $this->assertSame(PedidoAsignacion::RETIRADO, $retirada->estado);
        $this->assertNotNull($retirada->respondido_en, 'Alcanzó a aceptarla.');
        $this->assertNull($pedido->fresh()->id_repartidores);

        $this->comoRepartidor($segundo)->postJson("/api/repartidor/pedidos/{$pedido->id_publico}/aceptar")->assertOk();
        $this->assertSame($segundo->getKey(), $pedido->fresh()->id_repartidores);
        $this->assertSame(1, $pedido->asignaciones()->where('estado', PedidoAsignacion::ACEPTADO)->count());
        $this->recolectarComoRepartidor($segundo, $pedido)->assertOk();
    }

    #[TestDox('repartidor-E18 y E40: cuando el repartidor rechaza la asignación con su motivo, el pedido queda otra vez para asignar, con quién lo rechazó y por qué; la lavandería lo asigna a otro de los suyos, y el que lo rechazó no lo vuelve a ver')]
    public function test_repartidor_e18_el_pedido_rechazado_queda_para_asignar(): void
    {
        $pedido = $this->pedidoAceptadoDe($this->cuentaDeUsuario());
        $socio = $this->cuentaDeLaLavanderia($pedido);
        $primero = $this->repartidorLlamado('Primero de prueba', Repartidor::factory()->deLaLavanderia($this->lavanderia));
        $segundo = Repartidor::factory()->deLaLavanderia($this->lavanderia)->create();
        $this->asignarComoLavanderia($socio, $pedido, $primero)->assertOk();

        $this->comoRepartidor($primero)
            ->postJson("/api/repartidor/pedidos/{$pedido->id_publico}/rechazar", ['motivo' => 'Se me descompuso la moto.'])
            ->assertOk();

        $this->pedidoComoLavanderia($socio, $pedido->id_publico)
            ->assertOk()
            ->assertJsonPath('pedido.asignable', true)
            ->assertJsonPath('pedido.repartidor', [
                'id_publico' => $primero->id_publico,
                'nombre' => 'Primero de prueba',
                'asignacion' => PedidoAsignacion::RECHAZADO,
                'motivo' => 'Se me descompuso la moto.',
            ]);

        $this->asignarComoLavanderia($socio, $pedido, $segundo)
            ->assertOk()
            ->assertJsonPath('pedido.repartidor.id_publico', $segundo->id_publico)
            ->assertJsonPath('pedido.repartidor.asignacion', PedidoAsignacion::OFRECIDO);

        // El rechazo queda en el historial de ofertas, sin retirarse.
        $this->assertSame(
            [PedidoAsignacion::RECHAZADO, PedidoAsignacion::OFRECIDO],
            $pedido->asignaciones()->orderBy('id_pedido_asignaciones')->pluck('estado')->all(),
        );
        $this->assertSame([], $this->idsDeLaListaDelRepartidor($this->listaDelRepartidor($primero)));
        $this->assertSame([$pedido->id_publico], $this->idsDeLaListaDelRepartidor($this->listaDelRepartidor($segundo)));
    }

    #[TestDox('repartidor-E38: un pedido entregado o rechazado por la lavandería ya no se asigna: sale con "asignable" en false y la asignación responde 409, sin cambiar nada')]
    public function test_repartidor_e38_un_pedido_fuera_de_curso_no_se_asigna(): void
    {
        $rechazado = $this->pedidoConfirmadoDe($this->cuentaDeUsuario());
        $this->rechazarComoLaLavanderia($rechazado);
        $entregado = $this->pedidoAceptadoDe($this->cuentaDeUsuario());
        $this->llevarHastaEntregado($entregado);
        $repartidor = $this->repartidorActivo();
        $antes = PedidoAsignacion::query()->count();

        foreach ([$rechazado, $entregado] as $pedido) {
            $this->repartidoresComoAdministracion($pedido)->assertOk()->assertJsonPath('pedido.asignable', false);
            $this->asignarComoAdministracion($pedido, $repartidor)
                ->assertStatus(409)
                ->assertExactJson(['message' => AsignacionDeRepartidor::NO_SE_ASIGNA]);
        }

        $this->assertSame($antes, PedidoAsignacion::query()->count());
    }

    #[TestDox('repartidor-E38: si el repartidor deja de operar entre que se elige y que llega la asignación, la operación lo rechaza con su mensaje y no crea la oferta')]
    public function test_repartidor_e38_un_repartidor_que_ya_no_opera_no_recibe_el_pedido(): void
    {
        $pedido = $this->pedidoConfirmadoDe($this->cuentaDeUsuario());
        $repartidor = $this->repartidorActivo();
        $repartidor->forceFill(['estado' => Repartidor::SUSPENDIDO])->save();

        $this->expectExceptionMessage(AsignacionDeRepartidor::REPARTIDOR_QUE_NO_OPERA);

        try {
            app(AsignacionDeRepartidor::class)->asignar($pedido, $repartidor, $this->administracion);
        } finally {
            $this->assertSame(0, PedidoAsignacion::query()->count());
        }
    }

    #[TestDox('repartidor-E19, E38 y A.4.3: el recorrido completo con la asignación de la operación nueva: Confirmado, la lavandería acepta y asigna a su repartidor, él acepta y marca Recolectado, la lavandería marca En proceso, Listo y En proceso de entrega, él marca Entregado, y el usuario ve su pedido entregado y lo califica')]
    public function test_a43_el_recorrido_completo_con_la_asignacion(): void
    {
        $usuario = $this->cuentaDeUsuario();
        $pedido = $this->pedidoConfirmadoDe($usuario);
        $socio = $this->cuentaDeLaLavanderia($pedido);
        $repartidor = Repartidor::factory()->deLaLavanderia($this->lavanderia)->create();
        $this->consultarPedido($usuario, $pedido->id_publico)->assertOk()->assertJsonPath('pedido.estado.codigo', EstadoPedido::CONFIRMADO);

        $this->aceptarPedido($socio, $pedido->id_publico)->assertOk();
        $this->asignarComoLavanderia($socio, $pedido, $repartidor)->assertOk();
        $this->comoRepartidor($repartidor)->postJson("/api/repartidor/pedidos/{$pedido->id_publico}/aceptar")->assertOk();

        $this->recolectarComoRepartidor($repartidor, $pedido)->assertOk()->assertJsonPath('pedido.estado.codigo', EstadoPedido::RECOLECTADO);
        foreach ([EstadoPedido::EN_PROCESO, EstadoPedido::LISTO, EstadoPedido::EN_ENTREGA] as $paso) {
            $this->marcarPedido($socio, $pedido->id_publico, $paso)->assertOk()->assertJsonPath('pedido.estado.codigo', $paso);
        }
        $this->comoRepartidor($repartidor)
            ->postJson("/api/repartidor/pedidos/{$pedido->id_publico}/estado", ['estado' => EstadoPedido::ENTREGADO, 'fotos' => [$this->fotoDePrueba('entrega.jpg')]])
            ->assertOk()
            ->assertJsonPath('pedido.estado.codigo', EstadoPedido::ENTREGADO);

        $this->assertSame(
            [EstadoPedido::POR_PAGAR, EstadoPedido::CONFIRMADO, EstadoPedido::ACEPTADO, EstadoPedido::RECOLECTADO,
                EstadoPedido::EN_PROCESO, EstadoPedido::LISTO, EstadoPedido::EN_ENTREGA, EstadoPedido::ENTREGADO],
            $pedido->eventos()->with('estado')->orderBy('id_pedido_eventos')->get()->pluck('estado.codigo')->all(),
        );
        $this->consultarPedido($usuario, $pedido->id_publico)->assertOk()->assertJsonPath('pedido.estado.codigo', EstadoPedido::ENTREGADO);

        $this->app['auth']->forgetGuards();
        $this->withToken($usuario->createToken('app')->plainTextToken)
            ->postJson("/api/pedidos/{$pedido->id_publico}/calificacion", ['estrellas' => 5, 'comentario' => 'Todo bien.'])
            ->assertCreated();
        $this->assertSame([$pedido->id_publico], array_column($this->historialDelRepartidor($repartidor)->json('pedidos') ?? [], 'id_publico'));
    }

    /**
     * Un repartidor de esa fábrica, con su cuenta llamada así.
     */
    private function repartidorLlamado(string $nombre, mixed $fabrica): Repartidor
    {
        /** @var Repartidor $repartidor */
        $repartidor = $fabrica->create();
        $repartidor->cuenta->forceFill(['nombre' => $nombre])->save();

        return $repartidor->fresh();
    }

    private function asignarComoAdministracion(Pedido $pedido, Repartidor|string|null $repartidor): TestResponse
    {
        return $this->llamarConToken(
            $this->tokenDeLaApp($this->administracion),
            'POST',
            "/api/administracion/monitoreo/{$pedido->id_publico}/asignacion",
            $this->cuerpo($repartidor),
        );
    }

    private function repartidoresComoAdministracion(Pedido $pedido): TestResponse
    {
        return $this->llamarConToken(
            $this->tokenDeLaApp($this->administracion),
            'GET',
            "/api/administracion/monitoreo/{$pedido->id_publico}/repartidores",
        );
    }

    private function asignarComoLavanderia(Usuario $socio, Pedido $pedido, Repartidor|string|null $repartidor): TestResponse
    {
        return $this->llamarConToken(
            $socio->createToken('app')->plainTextToken,
            'POST',
            "/api/lavanderia/pedidos/{$pedido->id_publico}/asignacion",
            $this->cuerpo($repartidor),
        );
    }

    private function repartidoresComoLavanderia(Usuario $socio, Pedido $pedido): TestResponse
    {
        return $this->llamarConToken($socio->createToken('app')->plainTextToken, 'GET', "/api/lavanderia/pedidos/{$pedido->id_publico}/repartidores");
    }

    /**
     * @return array<string, string>
     */
    private function cuerpo(Repartidor|string|null $repartidor): array
    {
        return match (true) {
            $repartidor === null => [],
            $repartidor instanceof Repartidor => ['repartidor' => $repartidor->id_publico],
            default => ['repartidor' => $repartidor],
        };
    }
}
