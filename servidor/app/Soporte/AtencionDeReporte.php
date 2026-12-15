<?php

namespace App\Soporte;

use App\Models\ReporteSoporte;

/**
 * Marca atendido un reporte de Soporte (NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo A #16; hallazgo M13 de la
 * auditoría del 2026-12-07). La llaman el botón del panel y la ruta de la API de la administración, después de que el
 * componente de autorización dijo que la cuenta puede atenderlo (Autorizacion::puedeAtenderReportesDeSoporte()).
 *
 * Es la lectura provisional de DD-108, que sigue abierta: el reporte le llega a la administración y ella lo marca
 * atendido. No le responde nada a la persona: cómo se le responde es lo que DD-108 todavía no dice.
 *
 * Es idempotente: un reporte ya atendido se queda como está, con su hora de atención.
 */
final class AtencionDeReporte
{
    public function atender(ReporteSoporte $reporte): ReporteSoporte
    {
        if ($reporte->estado === ReporteSoporte::ATENDIDO) {
            return $reporte;
        }

        $reporte->forceFill(['estado' => ReporteSoporte::ATENDIDO, 'atendido_en' => now()])->save();

        return $reporte;
    }
}
