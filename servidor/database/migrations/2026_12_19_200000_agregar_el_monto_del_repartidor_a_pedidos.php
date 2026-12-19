<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El monto de la entrega del repartidor, fijado en el pedido (NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3, Módulo C #4
 * y #5; repartidor-E26, E29, E46 y E47; vault/arquitectura/modelo-de-datos.md, fila de pedidos):
 *
 * - monto_repartidor: la tarifa por entrega de la plaza que regía cuando el repartidor aceptó el pedido
 *   (App\Repartidores\TarifaPorEntrega), en pesos. Vacía si la plaza no tenía tarifa, y se vacía si el pedido se le pasa a
 *   otro repartidor, hasta que el nuevo lo acepta. Nunca negativa.
 *
 * Implementación provisional de C-318 (mecanismo B de vault/negocio/propuesta-pago-al-repartidor.md); DD-019 sigue
 * abierta. Los pedidos que ya existen se quedan sin monto: no se inventa una cifra para ellos. Opcional y hacia
 * adelante, como pide ADR-0016, regla 9.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos', function (Blueprint $tabla) {
            $tabla->decimal('monto_repartidor', 12, 2)->nullable();
        });

        DB::statement('alter table pedidos add constraint pedidos_monto_repartidor_check check (monto_repartidor >= 0)');
    }

    public function down(): void
    {
        DB::statement('alter table pedidos drop constraint pedidos_monto_repartidor_check');

        Schema::table('pedidos', function (Blueprint $tabla) {
            $tabla->dropColumn('monto_repartidor');
        });
    }
};
