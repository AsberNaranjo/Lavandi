<?php

namespace App\Filament\Widgets\Indicadores;

use App\Filament\Widgets\Indicadores\Concerns\EsDeIndicadores;
use App\Indicadores\LavanderiasActivas;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Las lavanderías activas frente a las registradas, como indicador destacado (NSV-2026-001-v8.pdf:22:ANEXO A, Sección
 * A.5, categoría Socios, "Indicador destacado"; indicadores-E11). Las cifras salen de App\Indicadores\LavanderiasActivas.
 *
 * Dice "3 de 5" y, debajo, cuántas de las registradas no están activas por estar pendientes de alta o suspendidas, con
 * la regla en palabras: qué es activa y qué es registrada es la lectura provisional de DD-083, que sigue abierta. Es la
 * foto de hoy: no cambia con el rango de la página.
 */
class LavanderiasActivasIndicador extends StatsOverviewWidget
{
    use EsDeIndicadores;

    protected function getHeading(): string
    {
        return 'Lavanderías activas frente a registradas';
    }

    protected function getDescription(): string
    {
        return 'Hoy, sin el rango de la página. Activa es la dada de alta y no suspendida; registrada, la que no se dio de '
            .'baja (por confirmar, DD-083).';
    }

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $cifras = app(LavanderiasActivas::class)->hoy();

        return [
            Stat::make('Lavanderías activas', "{$cifras['activas']} de {$cifras['registradas']}")
                ->description(self::lasQueNoEstanActivas($cifras['pendientes'], $cifras['suspendidas']))
                ->descriptionIcon(Heroicon::BuildingStorefront)
                ->color('gray'),
        ];
    }

    /**
     * "1 pendiente de alta y 1 suspendida", o que no hay ninguna registrada sin operar.
     */
    public static function lasQueNoEstanActivas(int $pendientes, int $suspendidas): string
    {
        $partes = array_filter([
            $pendientes === 0 ? null : ($pendientes === 1 ? '1 pendiente de alta' : "{$pendientes} pendientes de alta"),
            $suspendidas === 0 ? null : ($suspendidas === 1 ? '1 suspendida' : "{$suspendidas} suspendidas"),
        ]);

        return $partes === [] ? 'Ninguna registrada está pendiente de alta ni suspendida.' : 'Sin operar: '.implode(' y ', $partes).'.';
    }
}
