<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Cambia la pasarela que admite la base de conekta a stripe, en pagos, eventos_pasarela y movimientos_pasarela
 * (ADR-0024; ADR-0016, regla 9: hacia adelante, sin editar las migraciones que crearon los CHECK). Stripe reemplaza a
 * Conekta por la Orden de Cambio que Arthur declara autorizada (C-254, C-277). La simulada, la de local y las pruebas,
 * sigue.
 *
 * Ninguna columna nombra al proveedor: solo cambia el valor que admite la columna pasarela (C-192; modelo-E14).
 *
 * Conekta nunca confirmó un pago (sus avisos no eran auténticos hasta la tarea 3.1, que no se hizo) y en prueba y en
 * producción no hay cobros mientras DD-012 no fije el monto. Si una base local tiene filas de conekta, de una prueba
 * contra su sandbox, la migración se detiene y lo dice, en lugar de borrarlas: se revisan y se quitan a mano.
 */
return new class extends Migration
{
    /** Cada tabla con la columna pasarela, con el nombre de su CHECK. */
    private const CHECKS = [
        'pagos' => 'pagos_pasarela_check',
        'eventos_pasarela' => 'eventos_pasarela_pasarela_check',
        'movimientos_pasarela' => 'movimientos_pasarela_pasarela_check',
    ];

    public function up(): void
    {
        foreach (self::CHECKS as $tabla => $check) {
            if (DB::table($tabla)->where('pasarela', 'conekta')->exists()) {
                throw new RuntimeException("La tabla {$tabla} tiene filas de conekta: revísalas y quítalas antes de cambiar la pasarela a stripe (ADR-0024).");
            }

            DB::statement("alter table {$tabla} drop constraint {$check}");
            DB::statement("alter table {$tabla} add constraint {$check} check (pasarela in ('stripe', 'simulada'))");
        }
    }

    /**
     * Solo hacia adelante (ADR-0016, regla 9).
     */
    public function down(): void
    {
        //
    }
};
