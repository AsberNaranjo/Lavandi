<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lo que el aviso masivo a un segmento agrega a avisos_masivos (NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3, Módulo D
 * #7; administracion-E24 y administracion-app-E44; lectura provisional de DD-113). El segmento mismo ya tenía sus
 * columnas: id_plazas y segmento (App\Avisos\SegmentoDelAviso).
 *
 * - clave_de_envio: la que manda el panel o la app con cada aviso nuevo, para que mandarlo dos veces (un doble toque, un
 *   reintento tras perder la conexión) no lo mande dos veces (administracion-E27). Es única por la cuenta que lo manda;
 *   vacía, el aviso no la trae, como los de antes.
 * - cuentas: a cuántas cuentas salió, junto a destinatarios, que son sus teléfonos. Vacía hasta que sale.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('avisos_masivos', function (Blueprint $tabla) {
            $tabla->string('clave_de_envio', 100)->nullable();
            $tabla->integer('cuentas')->nullable();
            $tabla->unique(['id_usuarios', 'clave_de_envio']);
        });

        DB::statement('alter table avisos_masivos add constraint avisos_masivos_cuentas_check check (cuentas >= 0)');
    }

    public function down(): void
    {
        DB::statement('alter table avisos_masivos drop constraint avisos_masivos_cuentas_check');

        Schema::table('avisos_masivos', function (Blueprint $tabla) {
            $tabla->dropUnique(['id_usuarios', 'clave_de_envio']);
            $tabla->dropColumn(['clave_de_envio', 'cuentas']);
        });
    }
};
