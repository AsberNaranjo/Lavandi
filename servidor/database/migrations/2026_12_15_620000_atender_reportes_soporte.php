<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * La administración ve y atiende los reportes de Soporte (NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo A #16,
 * "formulario de reporte"; hallazgo M13 de la auditoría del 2026-12-07; lectura provisional de DD-108, que sigue
 * abierta; vault/arquitectura/modelo-de-datos.md, la fila de reportes_soporte del 2026-12-15).
 *
 * - id_publico: un ULID único, para que la API de la administración nombre el reporte sin su bigint (ADR-0016, regla
 *   5). Los reportes que ya existen reciben el suyo aquí, así que la columna queda no nula: todos se pueden abrir.
 * - El estado admite atendido además de recibido. Atenderlo lo hace la administración, en el panel o en la app.
 * - atendido_en lleva la hora solo si el reporte está atendido, y la base lo exige con un CHECK.
 *
 * Cómo se le responde a la persona sigue en DD-108: aquí no hay respuesta, solo el registro de que se atendió.
 *
 * No edita las migraciones de la tabla: alguien ya pudo correrlas (ADR-0016, regla 9).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('alter table reportes_soporte add column id_publico char(26)');

        foreach (DB::table('reportes_soporte')->orderBy('id_reportes_soporte')->pluck('id_reportes_soporte') as $reporte) {
            DB::table('reportes_soporte')
                ->where('id_reportes_soporte', $reporte)
                // HasUlids guarda el ULID en minúsculas.
                ->update(['id_publico' => Str::lower((string) Str::ulid())]);
        }

        DB::statement('alter table reportes_soporte alter column id_publico set not null');
        DB::statement('alter table reportes_soporte add constraint reportes_soporte_id_publico_unique unique (id_publico)');

        DB::statement('alter table reportes_soporte drop constraint reportes_soporte_estado_check');
        DB::statement(
            "alter table reportes_soporte add constraint reportes_soporte_estado_check
                check (estado in ('recibido', 'atendido'))",
        );
        DB::statement(
            "alter table reportes_soporte add constraint reportes_soporte_atendido_en_check
                check ((estado = 'atendido') = (atendido_en is not null))",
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
