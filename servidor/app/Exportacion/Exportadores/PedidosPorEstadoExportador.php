<?php

namespace App\Exportacion\Exportadores;

use App\Exportacion\ExportadorDeIndicador;
use App\Indicadores\PedidosPorEstado;
use App\Indicadores\Rango;

/**
 * La descarga de los pedidos del rango por estado, activos, completados y cancelados (NSV-2026-001-v8.pdf:22:ANEXO A,
 * Sección A.5, F-I02; exportacion-E03): las tres cifras de la dona del panel (App\Filament\Widgets\Indicadores\
 * PedidosPorEstadoGrafica), de la misma consulta. Los cancelados incluyen los rechazados por la lavandería
 * (indicadores-E05; lectura provisional de DD-103).
 */
class PedidosPorEstadoExportador extends ExportadorDeIndicador
{
    public const NOMBRE = 'pedidos-por-estado';

    public static function titulo(): string
    {
        return 'Pedidos por estado';
    }

    protected static function columnas(): array
    {
        return ['estado' => 'Estado', 'pedidos' => 'Pedidos'];
    }

    protected static function columnasNumericas(): array
    {
        return ['pedidos'];
    }

    protected function filas(Rango $rango): iterable
    {
        $cifras = app(PedidosPorEstado::class)->delRango($rango);

        return [
            ['estado' => 'Activos', 'pedidos' => $cifras['activos']],
            ['estado' => 'Completados', 'pedidos' => $cifras['completados']],
            ['estado' => 'Cancelados', 'pedidos' => $cifras['cancelados']],
        ];
    }
}
