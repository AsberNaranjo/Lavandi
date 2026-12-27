<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * El estado en que queda el pedido que su dueño cancela a tiempo: cancelado (ADR-0021, decisiones 2 y 3, "cancelado,
 * cuando responda DD-016", y su adenda del 2026-12-14). DD-016 la respondieron C-259 y C-289: se puede cancelar hasta 30
 * minutos antes del inicio de la ventana de recolección elegida, con el reembolso por la pasarela (estados-E28).
 *
 * No es ninguno de los cinco que ve el usuario: es la banda de excepción (C-201), como rechazado. Va con el orden 99, que
 * no comparte ningún paso del seguimiento, así que el pedido cancelado queda fuera del flujo y el usuario lo ve por su
 * propio código (estados-E20).
 *
 * Solo datos del catálogo: no cambia ninguna tabla. pedidos.cancelado_en ya existe desde la migración que creó el pedido.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ahora = now();

        DB::table('estados_pedido')->insert([
            'codigo' => 'cancelado',
            'nombre_usuario' => 'Cancelado',
            'orden' => 99,
            'visible_usuario' => false,
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ]);
    }

    public function down(): void
    {
        // Con pedidos en cancelado, la llave foránea (ON DELETE RESTRICT) impide borrarlo.
        DB::table('estados_pedido')->where('codigo', 'cancelado')->delete();
    }
};
