<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La tabla clientes_pasarela: el cliente que la pasarela tiene de cada cuenta, para que la persona guarde su tarjeta en
 * la pasarela y la vuelva a usar (NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo A #15, "métodos de pago"; C-198;
 * DD-055, lectura provisional; adenda del 2026-12-15 de ADR-0024, la de los métodos de pago).
 *
 * - Solo la referencia que da la pasarela: el id de su cliente. Ninguna tarjeta, ni su marca ni sus últimos cuatro: las
 *   tarjetas viven en la pasarela y el servidor se las pide cada vez que el perfil las muestra
 *   (NSV-2026-001-v8.pdf:20:ANEXO A, Sección A.3: "Los números de tarjeta nunca se guardan en la plataforma"). Por eso
 *   no nace metodos_pago_guardados, la que esperaba el modelo de datos con una fila por tarjeta: guardarlas aquí sería
 *   una copia que se desfasa en cuanto la persona guarda o quita una en la página de la pasarela.
 * - Una por cuenta y pasarela (único (id_usuarios, pasarela)), y un cliente de la pasarela es de una sola cuenta (único
 *   (pasarela, id_pasarela_cliente)). La columna pasarela admite las mismas que pagos (ADR-0024): stripe y simulada.
 * - Sin id_plazas: la cuenta no es de una plaza y la de la pasarela es una para todas (lista sin_plaza de
 *   config/modelo.php). Ningún nombre nombra al proveedor (C-192; modelo-E14).
 * - Nace vacía: el cliente se crea al primer pago o al guardar la primera tarjeta (App\Cobro\ClienteDeLaCuenta).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clientes_pasarela', function (Blueprint $tabla) {
            $tabla->id('id_clientes_pasarela');
            $tabla->foreignId('id_usuarios')->constrained('usuarios', 'id_usuarios')->restrictOnDelete();
            $tabla->string('pasarela');
            $tabla->string('id_pasarela_cliente');
            $tabla->timestampsTz();
            // Empieza con id_usuarios: es también el índice de su llave foránea (modelo-E09).
            $tabla->unique(['id_usuarios', 'pasarela']);
            $tabla->unique(['pasarela', 'id_pasarela_cliente']);
        });

        DB::statement("alter table clientes_pasarela add constraint clientes_pasarela_pasarela_check check (pasarela in ('stripe', 'simulada'))");
        DB::statement("alter table clientes_pasarela add constraint clientes_pasarela_id_pasarela_cliente_check check (btrim(id_pasarela_cliente) <> '')");
    }

    /**
     * Solo hacia adelante (ADR-0016, regla 9).
     */
    public function down(): void
    {
        //
    }
};
