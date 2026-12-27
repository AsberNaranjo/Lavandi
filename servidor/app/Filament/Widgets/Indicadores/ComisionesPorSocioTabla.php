<?php

namespace App\Filament\Widgets\Indicadores;

use App\Filament\Widgets\Finanzas\Concerns\TablaDeComisiones;
use App\Filament\Widgets\Indicadores\Concerns\EsDeIndicadores;
use Filament\Widgets\TableWidget;

/**
 * F-I10, las comisiones por socio y en total del rango, en el panel de indicadores (NSV-2026-001-v8.pdf:22:ANEXO A,
 * Sección A.5, categoría Financiero; indicadores-E18). Es la misma tabla que el reporte financiero
 * (Concerns\TablaDeComisiones), con las mismas cifras, y sondea como los demás indicadores (indicadores-E21).
 */
class ComisionesPorSocioTabla extends TableWidget
{
    use EsDeIndicadores;
    use TablaDeComisiones;

    protected int|string|array $columnSpan = 'full';
}
