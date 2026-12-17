<?php

namespace App\Filament\Resources\ReportesSoporte\Pages;

use App\Filament\Resources\ReportesSoporte\ReporteSoporteResource;
use Filament\Resources\Pages\ListRecords;

/**
 * La lista de los reportes de Soporte del panel (hallazgo M13). Sin botón de alta: los reportes solo llegan desde la
 * app.
 */
class ListReportesSoporte extends ListRecords
{
    protected static string $resource = ReporteSoporteResource::class;
}
