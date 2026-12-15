<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lo que pide la asignación de un pedido a un repartidor (NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3, Módulo C #2,
 * "Pedidos asignados"; C-260; openspec/changes/repartidor/design.md, "La asignación"; vault/arquitectura/
 * modelo-de-datos.md; ADR-0016). Solo hacia adelante (ADR-0016, regla 9): no cambia ningún dato que ya exista.
 *
 * - repartidores.id_lavanderias: la lavandería con la que trabaja el repartidor, si es uno de sus repartidores propios
 *   (C-260: "lavanderia asigna" a sus repartidores directos). Opcional: vacía, el repartidor no es de ninguna lavandería
 *   y solo la administración se lo asigna. La llave es compuesta con la plaza, como toda llave hacia una tabla que la
 *   lleva (modelo-E06): la base rechaza ligarlo a una lavandería de otra plaza. Como la plaza del repartidor puede estar
 *   vacía y una llave compuesta con una columna vacía no se revisa, un CHECK pide la plaza para ligarlo.
 * - pedido_asignaciones: la oferta se puede retirar. Quien asigna se la pasa a otro repartidor cuando el primero no
 *   responde, lo suspenden o ya no puede (hallazgo M8 de la auditoría del 2026-12-07): la oferta abierta queda
 *   "retirado", con la hora del retiro en retirado_en, y respondido_en sigue diciendo si el repartidor alcanzó a
 *   responder. id_usuarios es la cuenta que ofreció el pedido, la de la administración o la de la lavandería; vacía en
 *   las ofertas que se sembraron antes de esta migración.
 * - Un índice único parcial: una sola oferta aceptada por pedido (hallazgos D2 e I10 de la auditoría con ub-mode del
 *   2026-12-09). Dos repartidores que aceptan a la vez ya los separa el bloqueo del pedido en
 *   App\Repartidores\RespuestaDelRepartidor; el índice es la red de abajo.
 *
 * Toda llave foránea lleva su índice y ON DELETE RESTRICT (modelo-E09 y modelo-E10).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->ligarRepartidoresConSuLavanderia();
        $this->admitirElRetiroDeLaOferta();

        DB::statement(
            "create unique index pedido_asignaciones_una_aceptada_por_pedido
                on pedido_asignaciones (id_pedidos) where estado = 'aceptado'",
        );
    }

    private function ligarRepartidoresConSuLavanderia(): void
    {
        Schema::table('repartidores', function (Blueprint $tabla) {
            // Vacía si el repartidor no es de ninguna lavandería: solo la administración se lo asigna (C-260).
            $tabla->unsignedBigInteger('id_lavanderias')->nullable();
            $tabla->index(['id_lavanderias', 'id_plazas']);
            $tabla->foreign(['id_lavanderias', 'id_plazas'])
                ->references(['id_lavanderias', 'id_plazas'])
                ->on('lavanderias')
                ->restrictOnDelete();
        });

        // La llave compuesta no se revisa si la plaza está vacía: sin plaza no hay lavandería.
        DB::statement(
            'alter table repartidores add constraint repartidores_lavanderia_check
                check (id_lavanderias is null or id_plazas is not null)',
        );
    }

    private function admitirElRetiroDeLaOferta(): void
    {
        Schema::table('pedido_asignaciones', function (Blueprint $tabla) {
            // La cuenta que ofreció el pedido. Vacía en las ofertas sembradas antes de esta migración.
            $tabla->foreignId('id_usuarios')->nullable()->index()->constrained('usuarios', 'id_usuarios')->restrictOnDelete();
            // La hora en que quien asigna le pasó el pedido a otro repartidor.
            $tabla->timestampTz('retirado_en')->nullable();
        });

        DB::statement('alter table pedido_asignaciones drop constraint pedido_asignaciones_estado_check');
        DB::statement(
            "alter table pedido_asignaciones add constraint pedido_asignaciones_estado_check
                check (estado in ('ofrecido', 'aceptado', 'rechazado', 'retirado'))",
        );

        // Ofrecida, todavía sin respuesta; aceptada o rechazada, con la hora de su respuesta; retirada, con o sin ella,
        // según el repartidor haya alcanzado a aceptarla.
        DB::statement('alter table pedido_asignaciones drop constraint pedido_asignaciones_respuesta_check');
        DB::statement(
            "alter table pedido_asignaciones add constraint pedido_asignaciones_respuesta_check
                check (
                    (estado = 'ofrecido' and respondido_en is null)
                    or (estado in ('aceptado', 'rechazado') and respondido_en is not null)
                    or estado = 'retirado'
                )",
        );

        // Solo la retirada lleva la hora del retiro, y siempre la lleva.
        DB::statement(
            "alter table pedido_asignaciones add constraint pedido_asignaciones_retiro_check
                check ((estado = 'retirado') = (retirado_en is not null))",
        );
    }

    /**
     * Solo hacia adelante (ADR-0016, regla 9).
     */
    public function down(): void
    {
        //
    }
};
