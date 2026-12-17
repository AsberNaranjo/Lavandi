<?php

namespace Tests\Feature\Repartidor;

use App\Esquema\RevisorDeEsquema;
use App\Esquema\Violacion;
use App\Models\EstadoPedido;
use App\Models\Lavanderia;
use App\Models\Pedido;
use App\Models\PedidoAsignacion;
use App\Models\Plaza;
use App\Models\Repartidor;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Feature\Plazas\Soporte\PlazasDePrueba;
use Tests\TestCase;

/**
 * La migración hacia adelante 2026_12_15_100000_asignar_pedidos_a_repartidores (openspec/changes/repartidor/design.md,
 * "La asignación"; vault/arquitectura/modelo-de-datos.md; ADR-0016):
 *
 * - repartidores.id_lavanderias, opcional, con su llave compuesta con la plaza hacia lavanderias (modelo-E06): la base
 *   rechaza ligar al repartidor con una lavandería de otra plaza, o ligarlo sin plaza (C-260; repartidor-E41).
 * - pedido_asignaciones admite "retirado", con la hora del retiro, y guarda la cuenta que ofreció (repartidor-E40).
 * - Una sola oferta aceptada por pedido: el índice único parcial pedido_asignaciones_una_aceptada_por_pedido (hallazgos
 *   D2 e I10 de la auditoría con ub-mode del 2026-12-09).
 *
 * Las filas se insertan con el constructor de consultas, sin pasar por el modelo, para probar lo que hace la base.
 *
 * Escenarios: modelo-E06, modelo-E09, modelo-E10, repartidor-E39 a repartidor-E41 · Spec:
 * openspec/changes/repartidor/specs/repartidor/spec.md · Tarea 3.1
 */
class MigracionDeLaAsignacionTest extends TestCase
{
    use PlazasDePrueba;
    use RefreshDatabase;

    /** SQLSTATE de PostgreSQL cuando una llave foránea no encuentra su fila padre, o su padre tiene hijas. */
    private const LLAVE_FORANEA_ROTA = '23503';

    /** SQLSTATE de PostgreSQL cuando una fila repite un valor único. */
    private const UNICO_REPETIDO = '23505';

    /** SQLSTATE de PostgreSQL cuando una fila no cumple un CHECK. */
    private const CHECK_INCUMPLIDO = '23514';

    #[TestDox('modelo-E01 a modelo-E17: con la migración, repartidores y pedido_asignaciones siguen cumpliendo la prueba de esquema')]
    public function test_modelo_las_tablas_siguen_cumpliendo_la_prueba_de_esquema(): void
    {
        $violaciones = array_filter(
            (new RevisorDeEsquema)->revisar(),
            fn (Violacion $violacion): bool => in_array($violacion->tabla, ['repartidores', 'pedido_asignaciones'], true),
        );

        $this->assertSame([], array_values(array_map('strval', $violaciones)));
        $this->assertSame('timestamp(0) with time zone', $this->tipo('pedido_asignaciones', 'retirado_en'));
    }

    #[TestDox('repartidor-E41 y modelo-E06: el repartidor se liga a una lavandería de su misma plaza, o a ninguna; la base rechaza una de otra plaza, ligarlo sin plaza, y borrar la lavandería que tiene repartidores')]
    public function test_repartidor_e41_el_repartidor_se_liga_a_una_lavanderia_de_su_plaza(): void
    {
        $plaza = $this->plazaDePrueba('Plaza de prueba A');
        $otraPlaza = $this->plazaDePrueba('Plaza de prueba B');
        $suya = Lavanderia::factory()->en($plaza)->create();
        $deOtraPlaza = Lavanderia::factory()->en($otraPlaza)->create();
        $repartidor = Repartidor::factory()->en($plaza)->create();
        $pendiente = Repartidor::factory()->pendiente()->create();

        $this->assertRechazada(fn () => $this->ligar($repartidor, $deOtraPlaza), self::LLAVE_FORANEA_ROTA);
        $this->assertRechazada(fn () => $this->ligar($pendiente, $suya), self::CHECK_INCUMPLIDO);

        $this->ligar($repartidor, $suya);
        $this->assertTrue($suya->is($repartidor->fresh()->lavanderia));

        $this->assertRechazada(
            fn () => DB::table('lavanderias')->where('id_lavanderias', $suya->getKey())->delete(),
            self::LLAVE_FORANEA_ROTA,
        );

        // Sin lavandería otra vez: solo la administración le asigna pedidos.
        DB::table('repartidores')->where('id_repartidores', $repartidor->getKey())->update(['id_lavanderias' => null]);
        $this->assertNull($repartidor->fresh()->lavanderia);
    }

    #[TestDox('repartidor-E40: la oferta se puede retirar, con la hora del retiro; sin ella no, y la hora del retiro solo va en una retirada; la retirada conserva o no la hora de la respuesta')]
    public function test_repartidor_e40_la_oferta_retirada(): void
    {
        [$pedido, $repartidor] = $this->pedidoYRepartidorEnLaMismaPlaza();
        $ahora = now();

        $this->assertRechazada(fn () => $this->insertarAsignacion($pedido, $repartidor, ['estado' => PedidoAsignacion::RETIRADO]), self::CHECK_INCUMPLIDO);
        $this->assertRechazada(fn () => $this->insertarAsignacion($pedido, $repartidor, ['retirado_en' => $ahora]), self::CHECK_INCUMPLIDO);
        $this->assertRechazada(
            fn () => $this->insertarAsignacion($pedido, $repartidor, ['estado' => PedidoAsignacion::ACEPTADO, 'respondido_en' => $ahora, 'retirado_en' => $ahora]),
            self::CHECK_INCUMPLIDO,
        );

        // Retirada antes de responder, y retirada después de aceptarla.
        $this->insertarAsignacion($pedido, $repartidor, ['estado' => PedidoAsignacion::RETIRADO, 'retirado_en' => $ahora]);
        $this->insertarAsignacion($pedido, $repartidor, [
            'estado' => PedidoAsignacion::RETIRADO,
            'respondido_en' => $ahora,
            'retirado_en' => $ahora,
        ]);

        // La cuenta que ofreció apunta a una cuenta que existe, y la base no la borra.
        $quien = Usuario::factory()->conRol(Rol::ADMINISTRACION)->create();
        $this->assertRechazada(fn () => $this->insertarAsignacion($pedido, $repartidor, ['id_usuarios' => 999_999]), self::LLAVE_FORANEA_ROTA);
        $this->insertarAsignacion($pedido, $repartidor, ['id_usuarios' => $quien->getKey()]);
        $this->assertRechazada(fn () => DB::table('usuarios')->where('id_usuarios', $quien->getKey())->delete(), self::LLAVE_FORANEA_ROTA);

        $this->assertSame(3, DB::table('pedido_asignaciones')->where('id_pedidos', $pedido->getKey())->count());
    }

    #[TestDox('repartidor-E39, D2 e I10: un pedido tiene a lo más una oferta aceptada; otra aceptada del mismo pedido, de otro repartidor o del mismo, la rechaza la base, y la de otro pedido no')]
    public function test_repartidor_e39_una_sola_oferta_aceptada_por_pedido(): void
    {
        [$pedido, $primero] = $this->pedidoYRepartidorEnLaMismaPlaza();
        $segundo = Repartidor::factory()->en($pedido->plaza)->create();
        $otroPedido = $this->pedidoEn($pedido->plaza);
        $aceptada = ['estado' => PedidoAsignacion::ACEPTADO, 'respondido_en' => now()];

        $this->insertarAsignacion($pedido, $primero, $aceptada);

        $this->assertRechazada(fn () => $this->insertarAsignacion($pedido, $segundo, $aceptada), self::UNICO_REPETIDO);
        $this->assertRechazada(fn () => $this->insertarAsignacion($pedido, $primero, $aceptada), self::UNICO_REPETIDO);

        // Las demás ofertas del mismo pedido, y la aceptada de otro pedido, sí entran.
        $this->insertarAsignacion($pedido, $segundo);
        $this->insertarAsignacion($pedido, $segundo, ['estado' => PedidoAsignacion::RECHAZADO, 'motivo' => 'Motivo de prueba.', 'respondido_en' => now()]);
        $this->insertarAsignacion($otroPedido, $segundo, $aceptada);

        $this->assertSame(1, DB::table('pedido_asignaciones')->where('id_pedidos', $pedido->getKey())->where('estado', PedidoAsignacion::ACEPTADO)->count());
    }

    private function ligar(Repartidor $repartidor, Lavanderia $lavanderia): void
    {
        DB::table('repartidores')->where('id_repartidores', $repartidor->getKey())->update(['id_lavanderias' => $lavanderia->getKey()]);
    }

    /**
     * @return array{Pedido, Repartidor}
     */
    private function pedidoYRepartidorEnLaMismaPlaza(): array
    {
        $plaza = $this->plazaDePrueba();

        return [$this->pedidoEn($plaza), Repartidor::factory()->en($plaza)->create()];
    }

    /**
     * Un pedido de una lavandería nueva de la plaza, de una cuenta de usuario nueva, en el estado previo al pago.
     */
    private function pedidoEn(Plaza $plaza): Pedido
    {
        return Pedido::create([
            'id_plazas' => $plaza->getKey(),
            'id_usuarios' => Usuario::factory()->conRol(Rol::USUARIO)->create()->getKey(),
            'id_lavanderias' => Lavanderia::factory()->en($plaza)->create()->getKey(),
            'id_estados_pedido' => EstadoPedido::query()->where('codigo', EstadoPedido::POR_PAGAR)->value('id_estados_pedido'),
            'ventana_inicio' => '2026-12-03 17:00:00+00',
            'ventana_fin' => '2026-12-03 18:00:00+00',
        ]);
    }

    /**
     * Una asignación ofrecida del pedido al repartidor, en la plaza del pedido, con las columnas que se pasan.
     *
     * @param  array<string, mixed>  $datos
     */
    private function insertarAsignacion(Pedido $pedido, Repartidor $repartidor, array $datos = []): int
    {
        return DB::table('pedido_asignaciones')->insertGetId([
            'id_pedidos' => $pedido->getKey(),
            'id_plazas' => $pedido->id_plazas,
            'id_repartidores' => $repartidor->getKey(),
            'estado' => PedidoAsignacion::OFRECIDO,
            'motivo' => null,
            'respondido_en' => null,
            'created_at' => now(),
            'updated_at' => now(),
            ...$datos,
        ], 'id_pedido_asignaciones');
    }

    private function tipo(string $tabla, string $columna): ?string
    {
        return DB::scalar(
            'select format_type(a.atttypid, a.atttypmod)
               from pg_catalog.pg_attribute a
              where a.attrelid = to_regclass(?) and a.attname = ? and not a.attisdropped',
            [$tabla, $columna],
        );
    }

    /**
     * La operación falla con el SQLSTATE dado. Corre en una transacción anidada, un savepoint, para que el error no
     * aborte la transacción de la prueba.
     */
    private function assertRechazada(callable $operacion, string $sqlstate): void
    {
        try {
            DB::transaction($operacion);
            $this->fail("La base debió rechazar la operación con SQLSTATE {$sqlstate}.");
        } catch (QueryException $error) {
            $this->assertSame($sqlstate, $error->getCode(), $error->getMessage());
        }
    }
}
