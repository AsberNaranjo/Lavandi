<?php

namespace Tests\Feature\Historial;

use App\Filament\Resources\Repartidores\Pages\ListRepartidores;
use App\Models\Calificacion;
use App\Models\EstadoPedido;
use App\Models\Pedido;
use App\Models\Repartidor;
use App\Models\Usuario;
use App\Pedidos\CambioDeEstado;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\AdministracionEnLaApp\Soporte\SesionesDeLaApp;
use Tests\Feature\Agenda\Soporte\AgendaDePrueba;
use Tests\Feature\AltaLavanderias\Soporte\PanelDePrueba;
use Tests\Feature\Confirmacion\Soporte\PedidosDePrueba;
use Tests\Feature\Estados\Soporte\EstadosDePrueba;
use Tests\Feature\Historial\Soporte\HistorialDePrueba;
use Tests\Feature\HistorialLavanderia\Soporte\HistorialDeLaLavanderiaDePrueba;
use Tests\Feature\PerfilLavanderia\Soporte\LavanderiasDePrueba;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\Feature\Repartidor\Soporte\RepartidorDePrueba;
use Tests\TestCase;

/**
 * A quién califica el usuario: a la lavandería y al repartidor que le entregó el pedido, cada uno en su fila (C-200, que
 * responde DD-052; NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo A #14, "Escala de 1 a 5 estrellas con comentario
 * opcional"; :18:Módulo C #4, la calificación que recibe el repartidor).
 *
 * POST /api/pedidos/{id_publico}/calificacion-del-repartidor califica al repartidor que entregó el pedido: una sola vez,
 * solo el dueño del pedido y solo si su repartidor lo entregó. El historial del usuario dice, en cada pedido, si tiene
 * repartidor que calificar y si ya lo calificó. La calificación llega al historial y al promedio del repartidor, y a la
 * ficha que ve la administración, y no cuenta para la lavandería.
 *
 * Como la del servicio, parte de un pedido Entregado: desde qué estado y hasta cuándo se califica sigue en BR-25
 * (historial-E10, DD-107), con la misma lectura provisional (design.md, decisión 6).
 *
 * Escenarios: historial-E11, historial-E14 a historial-E18 · Spec:
 * openspec/changes/historial-y-calificacion/specs/historial/spec.md · Tarea 3.3
 */
class QuienRecibeLaCalificacionTest extends TestCase
{
    use AgendaDePrueba;
    use EstadosDePrueba;
    use HistorialDeLaLavanderiaDePrueba;
    use HistorialDePrueba;
    use LavanderiasDePrueba;
    use PanelDePrueba;
    use PedidosDePrueba;
    use PlazasDePrueba;
    use RefreshDatabase;
    use RepartidorDePrueba;
    use SesionesDeLaApp;

    private Usuario $cuenta;

    private Repartidor $repartidor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararPedido();
        $this->cuenta = $this->cuentaDeUsuario();
        $this->repartidor = $this->repartidorActivo();
    }

    #[TestDox('historial-E11: el historial dice que el pedido que entregó su repartidor tiene repartidor que calificar, aparte de la calificación del servicio')]
    public function test_historial_e11_el_historial_ofrece_calificar_al_repartidor_que_entrego(): void
    {
        $pedido = $this->entregadoPorElRepartidor();

        $this->pedirHistorial($this->cuenta)
            ->assertOk()
            ->assertJsonPath('pedidos.0.id_publico', $pedido->id_publico)
            ->assertJsonPath('pedidos.0.calificacion', null)
            ->assertJsonPath('pedidos.0.repartidor', ['calificacion' => null]);
    }

    #[TestDox('historial-E11: la del servicio y la del repartidor son independientes: calificar una no califica la otra, y se pueden hacer las dos')]
    public function test_historial_e11_las_dos_calificaciones_son_independientes(): void
    {
        $pedido = $this->entregadoPorElRepartidor();

        $this->calificarAlRepartidor($this->cuenta, $pedido->id_publico, ['estrellas' => 2, 'comentario' => 'Llegó tarde.'])
            ->assertCreated();

        $this->pedirHistorial($this->cuenta)
            ->assertOk()
            ->assertJsonPath('pedidos.0.calificacion', null)
            ->assertJsonPath('pedidos.0.repartidor', ['calificacion' => ['estrellas' => 2, 'comentario' => 'Llegó tarde.']]);

        $this->calificarElServicio($this->cuenta, $pedido->id_publico, ['estrellas' => 5])->assertCreated();

        $this->pedirHistorial($this->cuenta)
            ->assertOk()
            ->assertJsonPath('pedidos.0.calificacion', ['estrellas' => 5, 'comentario' => null])
            ->assertJsonPath('pedidos.0.repartidor', ['calificacion' => ['estrellas' => 2, 'comentario' => 'Llegó tarde.']]);
        $this->assertSame(2, $pedido->calificaciones()->count());
    }

    #[TestDox('historial-E14: el usuario califica al repartidor que le entregó: queda otra fila con el pedido, su plaza, la cuenta y el repartidor, sin lavandería, y el repartidor la ve en su historial')]
    public function test_historial_e14_el_usuario_califica_al_repartidor(): void
    {
        $pedido = $this->entregadoPorElRepartidor();
        $comentario = "Muy amable,\n llegó a tiempo. 😊";

        $this->calificarAlRepartidor($this->cuenta, Str::upper($pedido->id_publico), ['estrellas' => 4, 'comentario' => $comentario])
            ->assertCreated()
            ->assertExactJson(['calificacion' => ['estrellas' => 4, 'comentario' => $comentario]]);

        $calificacion = Calificacion::query()->sole();
        $this->assertSame($pedido->getKey(), $calificacion->id_pedidos);
        $this->assertSame($pedido->id_plazas, $calificacion->id_plazas);
        $this->assertSame($this->cuenta->getKey(), $calificacion->id_usuarios);
        $this->assertSame($this->repartidor->getKey(), $calificacion->id_repartidores);
        $this->assertNull($calificacion->id_lavanderias);

        $historial = $this->historialDelRepartidor($this->repartidor)->assertOk();
        $historial->assertJsonPath('pedidos.0.id_publico', $pedido->id_publico)
            ->assertJsonPath('pedidos.0.calificacion', ['estrellas' => 4, 'comentario' => $comentario]);
        $this->assertStringNotContainsString($this->cuenta->correo, $historial->getContent());
    }

    #[TestDox('historial-E14: sin comentario, o con uno vacío o solo con espacios, queda sin comentario; con 0, 6 o sin estrellas se rechaza en su campo y no guarda nada')]
    public function test_historial_e14_las_estrellas_y_el_comentario_tienen_las_reglas_del_servicio(): void
    {
        $pedido = $this->entregadoPorElRepartidor();
        $maximo = (int) config('pedidos.comentario_de_calificacion_maximo');
        $largo = "El comentario no puede pasar de {$maximo} caracteres.";

        foreach ([
            [['estrellas' => 0], 'estrellas', 'Las estrellas van de 1 a 5.'],
            [['estrellas' => 6], 'estrellas', 'Las estrellas van de 1 a 5.'],
            [[], 'estrellas', 'Elige de 1 a 5 estrellas.'],
            [['estrellas' => 4.5], 'estrellas', 'Las estrellas van como un número entero de 1 a 5.'],
            [['estrellas' => 4, 'comentario' => str_repeat('a', $maximo + 1)], 'comentario', $largo],
        ] as [$cuerpo, $campo, $mensaje]) {
            $this->calificarAlRepartidor($this->cuenta, $pedido->id_publico, $cuerpo)
                ->assertUnprocessable()
                ->assertExactJson(['message' => $mensaje, 'errors' => [$campo => [$mensaje]]]);
        }
        $this->assertSame(0, Calificacion::query()->count());

        $this->calificarAlRepartidor($this->cuenta, $pedido->id_publico, ['estrellas' => 3, 'comentario' => '   '])
            ->assertCreated()
            ->assertExactJson(['calificacion' => ['estrellas' => 3, 'comentario' => null]]);
    }

    #[TestDox('historial-E15: al repartidor se le califica una sola vez por pedido: la segunda responde 409, no se guarda y la primera queda como estaba')]
    public function test_historial_e15_al_repartidor_se_le_califica_una_sola_vez(): void
    {
        $pedido = $this->entregadoPorElRepartidor();
        $this->calificarAlRepartidor($this->cuenta, $pedido->id_publico, ['estrellas' => 5, 'comentario' => 'Primera.'])
            ->assertCreated();

        foreach ([['estrellas' => 1, 'comentario' => 'Segunda.'], ['estrellas' => 5, 'comentario' => 'Primera.']] as $cuerpo) {
            $this->calificarAlRepartidor($this->cuenta, $pedido->id_publico, $cuerpo)
                ->assertConflict()
                ->assertExactJson(['message' => 'El repartidor de este pedido ya está calificado.']);
        }

        $calificacion = Calificacion::query()->sole();
        $this->assertSame(5, $calificacion->estrellas);
        $this->assertSame('Primera.', $calificacion->comentario);
    }

    #[TestDox('historial-E15: la base rechaza una segunda calificación del mismo repartidor para el mismo pedido, aunque el código no la haya revisado')]
    public function test_historial_e15_la_base_rechaza_una_segunda_fila_del_repartidor(): void
    {
        $pedido = $this->entregadoPorElRepartidor();
        $this->calificarAlRepartidor($this->cuenta, $pedido->id_publico, ['estrellas' => 5])->assertCreated();

        $this->expectException(UniqueConstraintViolationException::class);

        Calificacion::query()->create([
            'id_pedidos' => $pedido->getKey(),
            'id_plazas' => $pedido->id_plazas,
            'id_usuarios' => $this->cuenta->getKey(),
            'id_repartidores' => $this->repartidor->getKey(),
            'estrellas' => 1,
        ]);
    }

    #[TestDox('historial-E16: un pedido que todavía no está Entregado no ofrece calificar al repartidor, aunque ya tenga uno, y la API responde 409 sin guardar nada')]
    public function test_historial_e16_un_pedido_sin_entregar_no_ofrece_al_repartidor(): void
    {
        $enCamino = $this->pedidoConfirmadoEl($this->cuenta, self::JUEVES_DE_PRUEBA);
        $this->aceptarComoLaLavanderia($enCamino);
        $this->repartidorQueLoAcepta($enCamino, $this->repartidor);
        $this->assertSame($this->repartidor->getKey(), $enCamino->fresh()->id_repartidores);

        $this->pedirHistorial($this->cuenta)->assertOk()->assertJsonPath('pedidos.0.repartidor', null);

        $this->calificarAlRepartidor($this->cuenta, $enCamino->id_publico, ['estrellas' => 4])
            ->assertConflict()
            ->assertExactJson(['message' => 'Este pedido todavía no se puede calificar.']);
        $this->assertSame(0, Calificacion::query()->count());
    }

    #[TestDox('historial-E16: un pedido Entregado sin repartidor, o que no marcó Entregado su repartidor, no ofrece calificarlo: el historial trae repartidor null y la API responde 409 sin guardar nada')]
    public function test_historial_e16_sin_repartidor_que_lo_entregara_no_se_ofrece(): void
    {
        $sinRepartidor = $this->entregadoSinSuRepartidor(conRepartidor: false);
        $otroLoEntrego = $this->entregadoSinSuRepartidor(conRepartidor: true);
        $this->assertNull($sinRepartidor->id_repartidores);
        $this->assertNotNull($otroLoEntrego->id_repartidores);

        $historial = $this->pedirHistorial($this->cuenta)->assertOk();
        foreach ($historial->json('pedidos') as $fila) {
            $this->assertSame(EstadoPedido::ENTREGADO, $fila['estado']['codigo']);
            $this->assertNull($fila['repartidor'], "El pedido {$fila['folio']} no tiene repartidor que calificar.");
        }

        foreach ([$sinRepartidor, $otroLoEntrego] as $pedido) {
            $this->calificarAlRepartidor($this->cuenta, $pedido->id_publico, ['estrellas' => 4])
                ->assertConflict()
                ->assertExactJson(['message' => 'Este pedido no tiene repartidor que calificar.']);
            // La del servicio sí se puede.
            $this->calificarElServicio($this->cuenta, $pedido->id_publico, ['estrellas' => 4])->assertCreated();
        }

        $this->assertSame(0, Calificacion::query()->whereNotNull('id_repartidores')->count());
    }

    #[TestDox('historial-E17: solo el dueño del pedido califica a su repartidor: el pedido de otra cuenta responde 404 aunque el cuerpo venga mal, y no se guarda nada')]
    public function test_historial_e17_el_pedido_de_otro_usuario_no_se_califica(): void
    {
        $ajeno = $this->entregadoPorElRepartidor($this->cuentaDeUsuario());
        $noExiste = ['message' => 'No existe el pedido.'];

        foreach ([['estrellas' => 5], [], ['estrellas' => 9]] as $cuerpo) {
            $this->calificarAlRepartidor($this->cuenta, $ajeno->id_publico, $cuerpo)
                ->assertNotFound()
                ->assertExactJson($noExiste);
        }
        // Igual que un ULID que no es de ningún pedido y que su folio.
        $this->calificarAlRepartidor($this->cuenta, Str::lower((string) Str::ulid()), ['estrellas' => 5])
            ->assertNotFound()
            ->assertExactJson($noExiste);
        $this->calificarAlRepartidor($this->cuenta, $ajeno->folio, ['estrellas' => 5])
            ->assertNotFound()
            ->assertExactJson($noExiste);

        $this->assertSame(0, Calificacion::query()->count());
    }

    #[TestDox('historial-E17: sin sesión responde 401; la cuenta de la lavandería del pedido y la del propio repartidor, 403; ninguna guarda calificación')]
    public function test_historial_e17_sin_sesion_o_sin_el_rol_de_usuario_no_se_califica(): void
    {
        $pedido = $this->entregadoPorElRepartidor();

        $this->app['auth']->forgetGuards();
        $this->withoutToken()
            ->postJson("/api/pedidos/{$pedido->id_publico}/calificacion-del-repartidor", ['estrellas' => 5])
            ->assertUnauthorized();

        foreach ([$this->cuentaDeLaLavanderia($pedido), $this->repartidor->cuenta] as $cuenta) {
            $this->calificarAlRepartidor($cuenta, $pedido->id_publico, ['estrellas' => 5])
                ->assertForbidden()
                ->assertJsonPath('message', 'Esta cuenta no tiene acceso.');
        }

        $this->assertSame(0, Calificacion::query()->count());
    }

    #[TestDox('historial-E18: la calificación del repartidor no cuenta para la lavandería: ni en su perfil, ni en sus estadísticas, ni en su historial')]
    public function test_historial_e18_la_calificacion_del_repartidor_no_cuenta_para_la_lavanderia(): void
    {
        $pedido = $this->entregadoPorElRepartidor();
        $this->calificarElServicio($this->cuenta, $pedido->id_publico, ['estrellas' => 5, 'comentario' => 'Muy limpia.'])
            ->assertCreated();
        $this->calificarAlRepartidor($this->cuenta, $pedido->id_publico, ['estrellas' => 1, 'comentario' => 'Llegó tarde.'])
            ->assertCreated();

        $perfil = $this->pedirComoUsuario("/api/lavanderias/{$this->lavanderia->id_publico}")->assertOk();
        $perfil->assertJsonPath('lavanderia.calificacion_promedio', 5)
            ->assertJsonPath('lavanderia.numero_de_calificaciones', 1)
            ->assertJsonCount(1, 'lavanderia.resenas');
        $this->assertStringNotContainsString('Llegó tarde.', $perfil->getContent());

        $this->estadisticasDeLaLavanderia($this->lavanderia->administrador)
            ->assertOk()
            ->assertJsonPath('calificacion_promedio', 5)
            ->assertJsonPath('numero_de_calificaciones', 1);

        $historial = $this->historialDeLaLavanderia($this->lavanderia->administrador)->assertOk();
        $historial->assertJsonPath('pedidos.0.calificacion', ['estrellas' => 5, 'comentario' => 'Muy limpia.']);
        $this->assertStringNotContainsString('Llegó tarde.', $historial->getContent());

        $this->assertSame(1, $this->lavanderia->calificaciones()->count());
    }

    #[TestDox('repartidor-E27: el promedio del repartidor cuenta las que le dieron los usuarios por la app, y no la del servicio; lo ve él en sus estadísticas y la administración en su ficha')]
    public function test_repartidor_e27_el_promedio_del_repartidor_cuenta_solo_las_suyas(): void
    {
        $primero = $this->entregadoPorElRepartidor();
        $segundo = $this->entregadoPorElRepartidor($this->cuentaDeUsuario());
        $this->calificarAlRepartidor($this->cuenta, $primero->id_publico, ['estrellas' => 5])->assertCreated();
        $this->calificarAlRepartidor($segundo->usuario, $segundo->id_publico, ['estrellas' => 4])->assertCreated();
        $this->calificarElServicio($this->cuenta, $primero->id_publico, ['estrellas' => 1])->assertCreated();

        $this->estadisticasDelRepartidor($this->repartidor)
            ->assertOk()
            ->assertJsonPath('calificacion_promedio', 4.5)
            ->assertJsonPath('numero_de_calificaciones', 2);

        $token = $this->tokenDeLaApp($this->cuentaDeAdministracion());
        $this->llamarConToken($token, 'GET', "/api/administracion/repartidores/{$this->repartidor->id_publico}")
            ->assertOk()
            ->assertJsonPath('repartidor.calificacion_promedio', 4.5)
            ->assertJsonPath('repartidor.numero_de_calificaciones', 2);

        // Uno sin calificaciones: sin promedio, nunca 0.
        $otro = $this->repartidorActivo();
        $this->llamarConToken($token, 'GET', "/api/administracion/repartidores/{$otro->id_publico}")
            ->assertOk()
            ->assertJsonPath('repartidor.calificacion_promedio', null)
            ->assertJsonPath('repartidor.numero_de_calificaciones', 0);
    }

    #[TestDox('repartidor-E27: el panel de la administración muestra en la lista de repartidores su calificación promedio; sin calificaciones, vacía')]
    public function test_repartidor_e27_el_panel_muestra_el_promedio_del_repartidor(): void
    {
        $primero = $this->entregadoPorElRepartidor();
        $segundo = $this->entregadoPorElRepartidor();
        $this->calificarAlRepartidor($this->cuenta, $primero->id_publico, ['estrellas' => 5])->assertCreated();
        $this->calificarAlRepartidor($this->cuenta, $segundo->id_publico, ['estrellas' => 4])->assertCreated();
        $this->calificarElServicio($this->cuenta, $primero->id_publico, ['estrellas' => 1])->assertCreated();
        $sinCalificaciones = $this->repartidorActivo();
        $this->comoAdministracion();

        Livewire::test(ListRepartidores::class)
            ->assertOk()
            ->assertTableColumnFormattedStateSet('calificaciones_avg_estrellas', '4.5', $this->repartidor)
            ->assertTableColumnStateSet('calificaciones_avg_estrellas', null, $sinCalificaciones);
    }

    /**
     * Un pedido de la cuenta, por omisión la de la prueba, que la lavandería lleva hasta En proceso de entrega y que el
     * repartidor de la prueba acepta y entrega, todo con las operaciones reales.
     */
    private function entregadoPorElRepartidor(?Usuario $cuenta = null): Pedido
    {
        $pedido = $this->pedidoConfirmadoEl($cuenta ?? $this->cuenta, self::JUEVES_DE_PRUEBA);
        $this->aceptarComoLaLavanderia($pedido);
        $this->repartidorQueLoAcepta($pedido, $this->repartidor);

        return $this->llevarHastaEntregado($pedido);
    }

    /**
     * Un pedido de la cuenta que llega a Entregado sin que lo marque su repartidor: la lavandería lo lleva hasta En
     * proceso de entrega y el paso a Entregado queda, directo en la base, con la cuenta de la lavandería. Hoy ninguna
     * operación lo hace (solo el repartidor marca Entregado), pero si una lo hiciera, ese pedido no tiene repartidor que
     * calificar. Con conRepartidor, el pedido sí tenía repartidor, que lo aceptó y no lo entregó.
     */
    private function entregadoSinSuRepartidor(bool $conRepartidor): Pedido
    {
        $pedido = $this->pedidoConfirmadoEl($this->cuenta, self::JUEVES_DE_PRUEBA);
        $this->aceptarComoLaLavanderia($pedido);
        if ($conRepartidor) {
            $this->repartidorQueLoAcepta($pedido, $this->repartidor);
        }
        foreach (CambioDeEstado::BOTONES as $codigo) {
            $this->marcarComoLaLavanderia($pedido, $codigo);
        }

        $entregado = EstadoPedido::query()->where('codigo', EstadoPedido::ENTREGADO)->sole();
        DB::transaction(function () use ($pedido, $entregado): void {
            $pedido->eventos()->create([
                'id_plazas' => $pedido->id_plazas,
                'id_estados_pedido' => $entregado->getKey(),
                'id_usuarios' => $this->cuentaDeLaLavanderia($pedido)->getKey(),
                'ocurrido_en' => now(),
            ]);
            $pedido->forceFill(['id_estados_pedido' => $entregado->getKey()])->save();
        });

        return $pedido->fresh();
    }

    /**
     * La app manda la calificación del repartidor del pedido con la sesión de la cuenta. Olvida la cuenta de la petición
     * anterior (forgetGuards), como dos peticiones reales al servidor.
     *
     * @param  array<string, mixed>  $cuerpo
     */
    private function calificarAlRepartidor(Usuario $cuenta, string $pedido, array $cuerpo): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($cuenta->createToken('app')->plainTextToken)
            ->postJson("/api/pedidos/{$pedido}/calificacion-del-repartidor", $cuerpo);
    }

    /**
     * La calificación del servicio del pedido, la de la lavandería (historial-E06).
     *
     * @param  array<string, mixed>  $cuerpo
     */
    private function calificarElServicio(Usuario $cuenta, string $pedido, array $cuerpo): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($cuenta->createToken('app')->plainTextToken)
            ->postJson("/api/pedidos/{$pedido}/calificacion", $cuerpo);
    }
}
