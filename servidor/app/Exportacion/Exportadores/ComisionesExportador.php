<?php

namespace App\Exportacion\Exportadores;

use App\Comisiones\ComisionesDeLosPedidos;
use App\Exportacion\ExportadorDeIndicador;
use App\Indicadores\Rango;

/**
 * La descarga de las comisiones por socio y en total (NSV-2026-001-v8.pdf:22:ANEXO A, Sección A.5, F-I10;
 * NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3, Módulo D #6; indicadores-E18 y administracion-E19): la tabla del panel
 * (App\Filament\Widgets\Finanzas\Concerns\TablaDeComisiones), de la misma consulta, App\Comisiones\ComisionesDeLosPedidos, con el total al final. La
 * ofrecen el panel de indicadores y la página de ingresos. Los montos van en pesos con dos decimales.
 */
class ComisionesExportador extends ExportadorDeIndicador
{
    public const NOMBRE = 'comisiones-por-socio';

    public static function titulo(): string
    {
        return 'Comisiones por socio';
    }

    protected static function columnas(): array
    {
        return [
            'lavanderia' => 'Lavandería',
            'plaza' => 'Plaza',
            'pedidos' => 'Pedidos pagados',
            'lavado' => 'Lavado cobrado',
            'comisiones' => 'Comisión',
            'neto' => 'Para la lavandería',
        ];
    }

    protected static function columnasNumericas(): array
    {
        return ['pedidos', 'lavado', 'comisiones', 'neto'];
    }

    protected function filas(Rango $rango): iterable
    {
        return array_values(app(ComisionesDeLosPedidos::class)->tabla($rango));
    }
}
