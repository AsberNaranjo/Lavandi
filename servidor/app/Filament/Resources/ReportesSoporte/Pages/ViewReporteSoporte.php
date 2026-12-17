<?php

namespace App\Filament\Resources\ReportesSoporte\Pages;

use App\Filament\Resources\ReportesSoporte\Actions\MarcarReporteComoAtendido;
use App\Filament\Resources\ReportesSoporte\ReporteSoporteResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

/**
 * La ficha de un reporte de Soporte en el panel, de solo lectura, con el botón de marcarlo como atendido (hallazgo M13).
 */
class ViewReporteSoporte extends ViewRecord
{
    protected static string $resource = ReporteSoporteResource::class;

    /**
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return [MarcarReporteComoAtendido::make()];
    }
}
