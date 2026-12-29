<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Los días de asueto que cada lavandería decidió abrir (C-310; agenda-E15 y agenda-E16). Un día de asueto la lavandería
 * aparece cerrada por omisión: solo se guarda el que decide abrir, una fila por lavandería y fecha. Los días de asueto
 * no se guardan: salen del calendario de la plaza (App\Agenda\CalendarioDeAsuetos).
 *
 * Lleva la plaza de su lavandería, con la llave compuesta (id_lavanderias, id_plazas), como las demás hijas de
 * lavanderias (modelo-E06), y su fila en vault/arquitectura/modelo-de-datos.md (ADR-0016).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lavanderia_asuetos_abiertos', function (Blueprint $tabla) {
            $tabla->id('id_lavanderia_asuetos_abiertos');
            $tabla->unsignedBigInteger('id_lavanderias');
            $tabla->foreignId('id_plazas')->index()->constrained('plazas', 'id_plazas')->restrictOnDelete();
            // Un día, no un instante: se lee en la zona horaria de la plaza (ADR-0016, regla 7).
            $tabla->date('fecha');
            $tabla->timestampsTz();
            $tabla->unique(['id_lavanderias', 'fecha']);
            $tabla->index(['id_lavanderias', 'id_plazas']);
            $tabla->foreign(['id_lavanderias', 'id_plazas'])
                ->references(['id_lavanderias', 'id_plazas'])
                ->on('lavanderias')
                ->restrictOnDelete();
        });
    }

    /**
     * Solo hacia adelante (ADR-0016, regla 9).
     */
    public function down(): void
    {
        //
    }
};
