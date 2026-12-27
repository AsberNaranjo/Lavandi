<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Las prendas del pedido (C-298 y C-299, que revisan C-296; openspec/changes/resumen-y-confirmacion/design.md, "Las
 * prendas del pedido"):
 *
 * - prendas: el catálogo de la libreta de EL CLIENTE, sin plaza (config/modelo.php), que carga el comando
 *   pedidos:cargar-prendas, nunca la migración: la libreta no se versiona. Cada prenda es de un grupo (lavandería y
 *   planchaduría, o tintorería) y se cobra por kilo, con su peso teórico, o por pieza, con su precio de la libreta.
 *   Una prenda no se repite en su grupo con su nombre y su variante: así la carga es idempotente.
 * - pedido_prendas: las prendas que la persona agregó al pedido y cuántas, con la copia de su nombre, su peso y su
 *   precio al crear el pedido (ADR-0016, primera excepción). Lleva la plaza de su pedido, con la llave compuesta
 *   (modelo-E06). El monto de una prenda por pieza lo calcula la base.
 * - pedido_servicios.cantidad_otras_prendas: los kilos aproximados de lo que no está en el catálogo, que también se
 *   cobran por kilo. pedido_servicios.cantidad_estimada sigue siendo el total de kilos del servicio.
 *
 * Toda llave foránea lleva su índice y ON DELETE RESTRICT (modelo-E09 y modelo-E10). Solo hacia adelante.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prendas', function (Blueprint $tabla) {
            $tabla->id('id_prendas');
            $tabla->ulid('id_publico')->unique();
            $tabla->string('grupo');
            $tabla->string('nombre');
            // Vacía si la libreta no le pone variante.
            $tabla->string('variante')->default('');
            $tabla->string('forma_cobro');
            // En kilos, la de una pieza: solo las que se cobran por kilo.
            $tabla->decimal('peso_kg', 6, 3)->nullable();
            // En pesos: solo las que se cobran por pieza.
            $tabla->decimal('precio_pieza', 12, 2)->nullable();
            // El orden de la libreta.
            $tabla->integer('orden')->default(0);
            $tabla->boolean('activo')->default(true);
            $tabla->timestampsTz();
            $tabla->unique(['grupo', 'nombre', 'variante']);
        });

        $this->restricciones('prendas');
        DB::statement("alter table prendas add constraint prendas_grupo_check check (grupo in ('lavanderia', 'tintoreria'))");

        Schema::create('pedido_prendas', function (Blueprint $tabla) {
            $tabla->id('id_pedido_prendas');
            $tabla->unsignedBigInteger('id_pedidos');
            $tabla->foreignId('id_plazas')->index()->constrained('plazas', 'id_plazas')->restrictOnDelete();
            $tabla->foreignId('id_prendas')->index()->constrained('prendas', 'id_prendas')->restrictOnDelete();
            $tabla->string('nombre');
            $tabla->string('variante')->default('');
            $tabla->string('forma_cobro');
            $tabla->decimal('peso_kg', 6, 3)->nullable();
            $tabla->decimal('precio_pieza', 12, 2)->nullable();
            $tabla->integer('piezas');
            // Lo calcula la base: piezas por precio, en las que se cobran por pieza.
            $tabla->decimal('monto', 12, 2)->nullable()
                ->storedAs("case when forma_cobro = 'pieza' then piezas * precio_pieza end");
            $tabla->timestampsTz();
            $tabla->index(['id_pedidos', 'id_plazas']);
            $tabla->foreign(['id_pedidos', 'id_plazas'])
                ->references(['id_pedidos', 'id_plazas'])
                ->on('pedidos')
                ->restrictOnDelete();
        });

        $this->restricciones('pedido_prendas');
        DB::statement('alter table pedido_prendas add constraint pedido_prendas_piezas_check check (piezas > 0)');

        Schema::table('pedido_servicios', function (Blueprint $tabla) {
            $tabla->decimal('cantidad_otras_prendas', 8, 2)->nullable();
        });

        DB::statement(
            'alter table pedido_servicios add constraint pedido_servicios_cantidad_otras_prendas_check
                check (cantidad_otras_prendas > 0)',
        );
    }

    /**
     * La forma de cobro, de las que hay; una prenda que se cobra por kilo lleva su peso, y una por pieza, su precio.
     */
    private function restricciones(string $tabla): void
    {
        DB::statement("alter table {$tabla} add constraint {$tabla}_forma_cobro_check check (forma_cobro in ('kilo', 'pieza'))");
        DB::statement(
            "alter table {$tabla} add constraint {$tabla}_cobro_check
                check ((forma_cobro = 'kilo' and peso_kg > 0) or (forma_cobro = 'pieza' and precio_pieza > 0))",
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
