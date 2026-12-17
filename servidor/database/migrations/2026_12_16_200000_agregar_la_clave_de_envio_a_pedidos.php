<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La clave de envío del resumen, para crear el pedido una sola vez (auditoria-ub-mode-2026-12-09.md, hallazgo I4;
 * confirmacion-E21; App\Pedidos\CreacionDePedido):
 *
 * - clave_de_envio: la que manda la app con "Confirmar y pagar", la misma mientras el resumen no cambia. Única por la
 *   cuenta que crea el pedido: el reintento de una respuesta que se perdió encuentra el pedido que ya se creó, y dos
 *   envíos a la vez con la misma clave no crean dos. Vacía, el pedido no la trajo, como los de antes; varias vacías no
 *   chocan.
 * - huella_de_envio: el SHA-256 del resumen que llegó con esa clave (App\Http\Requests\CrearPedidoRequest::huella()),
 *   para rechazar la misma clave con otro resumen.
 *
 * Opcionales y hacia adelante, como pide ADR-0016, regla 9.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos', function (Blueprint $tabla) {
            $tabla->string('clave_de_envio', 100)->nullable();
            $tabla->char('huella_de_envio', 64)->nullable();
            $tabla->unique(['id_usuarios', 'clave_de_envio']);
        });
    }

    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $tabla) {
            $tabla->dropUnique(['id_usuarios', 'clave_de_envio']);
            $tabla->dropColumn(['clave_de_envio', 'huella_de_envio']);
        });
    }
};
