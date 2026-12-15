<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Lo que le falta a reembolsos para el rechazo de un pedido pagado y para que la administración atienda los que no salen
 * solos (openspec/changes/pago/, tareas 6.4 a 6.7; ADR-0024, adenda del 2026-12-15; vault/arquitectura/modelo-de-datos.md,
 * "Dinero"). Hacia adelante y opcional, como pide ADR-0016, regla 9: no edita la migración que creó la tabla.
 *
 * - id_publico, un ULID, para que la API de la administración nombre el reembolso sin su bigint (ADR-0016, regla 5). Las
 *   filas de antes reciben el suyo aquí.
 * - Un único parcial en id_pasarela_reembolso: la misma referencia de la pasarela no queda en dos reembolsos, aunque un
 *   reintento o un aviso repetido la traigan otra vez (auditoria-ub-mode-2026-12-09.md, hallazgo I11). Sin referencia,
 *   varios pueden esperar.
 * - resuelto_en, id_usuarios y nota: la administración devolvió el dinero por otro medio, como el efectivo de OXXO que la
 *   pasarela no reembolsa (pago-E24; DD-148), y lo anota. Van las tres juntas, con una nota no vacía, y solo en un
 *   reembolso que quedó reembolsado (CHECK).
 * - eventos_pasarela admite el tipo reembolso: el aviso de la pasarela de que un reembolso cambió (refund.updated en
 *   Stripe), traducido sin proveedor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reembolsos', function (Blueprint $tabla) {
            $tabla->ulid('id_publico')->nullable()->unique();
            // Cuándo la administración lo dio por resuelto, quién y cómo; vacías mientras no.
            $tabla->timestampTz('resuelto_en')->nullable();
            $tabla->foreignId('id_usuarios')->nullable()->index()->constrained('usuarios', 'id_usuarios')->restrictOnDelete();
            $tabla->text('nota')->nullable();
        });

        // Las filas de antes, con su identificador público, en minúsculas como lo guarda HasUlids.
        DB::table('reembolsos')->whereNull('id_publico')->pluck('id_reembolsos')->each(
            fn (int $id) => DB::table('reembolsos')->where('id_reembolsos', $id)->update(['id_publico' => Str::lower((string) Str::ulid())]),
        );

        DB::statement(
            'create unique index reembolsos_un_reembolso_de_la_pasarela
                on reembolsos (id_pasarela_reembolso) where id_pasarela_reembolso is not null',
        );
        DB::statement(
            "alter table reembolsos add constraint reembolsos_resuelto_check check (
                (resuelto_en is null and id_usuarios is null and nota is null)
                or (resuelto_en is not null and id_usuarios is not null and nota is not null and btrim(nota) <> ''
                    and estado = 'reembolsado')
            )",
        );

        DB::statement('alter table eventos_pasarela drop constraint eventos_pasarela_tipo_check');
        DB::statement(
            "alter table eventos_pasarela add constraint eventos_pasarela_tipo_check
                check (tipo in ('aprobado', 'rechazado', 'vencido', 'reembolso', 'otro'))",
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
