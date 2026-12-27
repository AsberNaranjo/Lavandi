<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * El porcentaje de comisión de los pedidos que se confirmaron antes de que se congelara al confirmar
 * (NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3, Módulo D #5 y #6; administracion-E15 y E16;
 * App\Comisiones\ComisionesDeLosPedidos).
 *
 * Desde ahora, App\Pedidos\ConfirmacionDePedido guarda en pedidos.comision_porcentaje el porcentaje que le aplicaba a su
 * lavandería en el instante en que la pasarela confirmó el pago (la regla de App\Comisiones\PorcentajesDeComision::
 * queAplica(): el propio de la lavandería, si no el global). Los pedidos que ya estaban confirmados reciben aquí el que
 * les aplicaba en su confirmado_en, leído del historial de comisiones: el mismo que habrían recibido al confirmarse.
 *
 * - Solo los confirmados sin porcentaje: no cambia uno que ya lo tiene.
 * - Si en su instante no regía ningún porcentaje, se quedan sin él: no causan comisión (administracion-E11).
 * - Desde cuándo aplica un cambio de porcentaje es DD-020; la lectura provisional, recomendación de Claude, es que rige
 *   para los pedidos que se confirman después del cambio, y por eso se congela.
 *
 * Solo datos: no cambia ninguna tabla. Solo hacia adelante (ADR-0016, regla 9).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            update pedidos p set comision_porcentaje = coalesce(
                (select c.porcentaje from comisiones c
                    where c.id_lavanderias = p.id_lavanderias
                        and c.vigente_desde <= p.confirmado_en
                        and (c.vigente_hasta is null or c.vigente_hasta > p.confirmado_en)
                    order by c.vigente_desde desc limit 1),
                (select c.porcentaje from comisiones c
                    where c.id_lavanderias is null
                        and c.vigente_desde <= p.confirmado_en
                        and (c.vigente_hasta is null or c.vigente_hasta > p.confirmado_en)
                    order by c.vigente_desde desc limit 1)
            )
            where p.confirmado_en is not null and p.comision_porcentaje is null
            SQL);
    }

    /**
     * Solo hacia adelante (ADR-0016, regla 9).
     */
    public function down(): void
    {
        //
    }
};
