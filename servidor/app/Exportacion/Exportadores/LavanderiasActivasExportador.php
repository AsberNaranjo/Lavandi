<?php

namespace App\Exportacion\Exportadores;

use App\Exportacion\ExportadorDeIndicador;
use App\Indicadores\LavanderiasActivas;
use App\Indicadores\Rango;

/**
 * La descarga de las lavanderías activas frente a registradas (NSV-2026-001-v8.pdf:22:ANEXO A, Sección A.5, F-I06;
 * exportacion-E03): las cifras del indicador destacado del panel (App\Filament\Widgets\Indicadores\
 * LavanderiasActivasIndicador), de la misma consulta.
 *
 * Es la foto del día de la descarga, como el indicador: la base no guarda la historia del estado de cada lavandería, así
 * que el rango solo da el nombre del archivo. Qué es activa y qué es registrada es la lectura provisional de DD-083.
 */
class LavanderiasActivasExportador extends ExportadorDeIndicador
{
    public const NOMBRE = 'lavanderias-activas-frente-a-registradas';

    public static function titulo(): string
    {
        return 'Lavanderías activas frente a registradas';
    }

    protected static function columnas(): array
    {
        return ['lavanderias' => 'Lavanderías', 'cuantas' => 'Cuántas'];
    }

    protected static function columnasNumericas(): array
    {
        return ['cuantas'];
    }

    protected function filas(Rango $rango): iterable
    {
        $cifras = app(LavanderiasActivas::class)->hoy();

        return [
            ['lavanderias' => 'Activas', 'cuantas' => $cifras['activas']],
            ['lavanderias' => 'Registradas', 'cuantas' => $cifras['registradas']],
            ['lavanderias' => 'Pendientes de alta', 'cuantas' => $cifras['pendientes']],
            ['lavanderias' => 'Suspendidas', 'cuantas' => $cifras['suspendidas']],
        ];
    }
}
