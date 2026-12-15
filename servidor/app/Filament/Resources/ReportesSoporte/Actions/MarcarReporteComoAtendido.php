<?php

namespace App\Filament\Resources\ReportesSoporte\Actions;

use App\Autorizacion\Autorizacion;
use App\Models\ReporteSoporte;
use App\Models\Usuario;
use App\Soporte\AtencionDeReporte;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;

/**
 * "Marcar como atendido", en la lista de reportes y en la ficha de cada uno (hallazgo M13; lectura provisional de
 * DD-108). Solo aparece en un reporte sin atender. Guarda la hora de ahora con App\Soporte\AtencionDeReporte, la misma
 * clase que usa la API de la administración, y no toca lo que escribió la persona ni le responde nada. No se desmarca:
 * por eso pide confirmación. Quién puede lo decide el componente de autorización.
 */
final class MarcarReporteComoAtendido
{
    public static function make(): Action
    {
        return Action::make('atender')
            ->label('Marcar como atendido')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading('Marcar como atendido')
            ->modalDescription('El reporte queda atendido con la fecha y hora de ahora. No se puede desmarcar, y a la persona no le llega ningún aviso.')
            ->modalSubmitActionLabel('Marcar como atendido')
            ->visible(fn (ReporteSoporte $record): bool => $record->estado === ReporteSoporte::RECIBIDO)
            ->authorize(fn (ReporteSoporte $record): bool => self::puedeAtender($record))
            ->action(function (ReporteSoporte $record, Action $action): void {
                app(AtencionDeReporte::class)->atender($record);
                $action->success();
            })
            ->successNotificationTitle('El reporte quedó atendido.');
    }

    private static function puedeAtender(ReporteSoporte $reporte): bool
    {
        $cuenta = Filament::auth()->user();

        return $cuenta instanceof Usuario && app(Autorizacion::class)->puedeAtenderElReporte($cuenta, $reporte);
    }
}
