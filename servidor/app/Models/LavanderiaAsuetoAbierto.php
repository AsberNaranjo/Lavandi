<?php

namespace App\Models;

use App\Models\Concerns\HeredaLaPlazaDeLaLavanderia;

/**
 * Un día de asueto que la lavandería decidió abrir (C-310; agenda-E15). Sin esta fila, ese día la lavandería aparece
 * cerrada (agenda-E07). La fecha es un día de la plaza, AAAA-MM-DD, y se guarda tal cual, sin convertir.
 */
class LavanderiaAsuetoAbierto extends Modelo
{
    use HeredaLaPlazaDeLaLavanderia;

    protected $table = 'lavanderia_asuetos_abiertos';

    protected $primaryKey = 'id_lavanderia_asuetos_abiertos';

    protected $fillable = ['id_plazas', 'fecha'];
}
