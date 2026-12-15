<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * El papel de cada día de actividad: actividad_usuarios pasa de una fila por persona y día a una fila por cuenta, papel
 * y día (openspec/changes/indicadores/, tarea 2.2; indicadores-E07; vault/arquitectura/modelo-de-datos.md, la fila de
 * actividad_usuarios del 2026-12-15).
 *
 * - id_roles es el papel con el que la petición entró: lo escribe App\Indicadores\RegistroDeActividad desde la puerta de
 *   las rutas con sesión (App\Http\Middleware\Autorizar). Los usuarios activos del A.5 cuentan solo el papel de usuario
 *   (lectura provisional de DD-111); los socios quedan guardados para medirse aparte.
 * - La llave primaria pasa a (id_usuarios, fecha, id_roles). Empieza con id_usuarios, así que sigue siendo el índice de
 *   su llave a usuarios (modelo-E10). La llave a roles lleva ON DELETE RESTRICT y su índice, (id_roles, fecha), que sirve
 *   además al conteo por día del indicador.
 * - Antes de esta migración nada escribía la tabla, así que en producción está vacía. Si una base de desarrollo tuviera
 *   filas sembradas a mano, se quedan con el papel de usuario: era lo único que contaba el indicador.
 *
 * No edita la migración que creó la tabla: alguien ya pudo correrla (ADR-0016, regla 9).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('alter table actividad_usuarios add column id_roles bigint');
        DB::statement("update actividad_usuarios set id_roles = (select id_roles from roles where codigo = 'usuario')");
        DB::statement('alter table actividad_usuarios alter column id_roles set not null');
        DB::statement(
            'alter table actividad_usuarios add constraint actividad_usuarios_id_roles_foreign
                foreign key (id_roles) references roles (id_roles) on delete restrict',
        );
        DB::statement('alter table actividad_usuarios drop constraint actividad_usuarios_pkey');
        DB::statement('alter table actividad_usuarios add primary key (id_usuarios, fecha, id_roles)');
        DB::statement('create index actividad_usuarios_id_roles_fecha_index on actividad_usuarios (id_roles, fecha)');
    }

    /**
     * Solo hacia adelante (ADR-0016, regla 9).
     */
    public function down(): void
    {
        //
    }
};
