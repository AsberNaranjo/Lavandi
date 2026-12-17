<?php

namespace App\Filament\Widgets\Finanzas;

use App\Filament\Widgets\Finanzas\Concerns\EsDeReportesFinancieros;
use App\Filament\Widgets\Finanzas\Concerns\TablaDeComisiones;
use Filament\Widgets\TableWidget;

/**
 * Las comisiones del periodo por socio lavandería y en total, en el reporte financiero de ingresos (NSV-2026-001-v8.pdf:19:
 * ANEXO A, Sección A.3, Módulo D #6, "Ingresos por periodo, comisiones y conciliación"; administracion-E19). La tabla es
 * la de Concerns\TablaDeComisiones; aquí no sondea, como los demás reportes financieros.
 */
class ComisionesPorLavanderiaTabla extends TableWidget
{
    use EsDeReportesFinancieros;
    use TablaDeComisiones;

    protected int|string|array $columnSpan = 'full';
}
