<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * El lavado en seco se llama también tintorería: "Lavado en seco (tintorería)" (perfil-lavanderia-E19; C-309). La
 * presentación para lavanderías socias habla de lavanderías y tintorerías, y el contrato llama al servicio "lavado en
 * seco" (NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3, Módulo A #6). Cambia solo el nombre que se ve: el código `seco`,
 * su unidad y sus precios siguen igual, y el pedido ya hecho guarda el tipo, no el nombre.
 */
return new class extends Migration
{
    private const CODIGO = 'seco';

    public function up(): void
    {
        DB::table('tipos_servicio')->where('codigo', self::CODIGO)->update(['nombre' => 'Lavado en seco (tintorería)']);
    }

    public function down(): void
    {
        DB::table('tipos_servicio')->where('codigo', self::CODIGO)->update(['nombre' => 'Lavado en seco']);
    }
};
