<?php

namespace App\Filament\Widgets\Indicadores;

use App\Filament\Widgets\Indicadores\Concerns\EsDeIndicadores;
use App\Indicadores\PedidosPorEstado;
use Filament\Widgets\ChartWidget;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Los pedidos del rango por estado, en una dona: activos, completados y cancelados (NSV-2026-001-v8.pdf:22:ANEXO A,
 * Sección A.5, "Pedidos por estado (activos, completados, cancelados)", "Gráfica de dona"; indicadores-E04 y E05). Las
 * cifras salen de App\Indicadores\PedidosPorEstado. Los cancelados incluyen los rechazados por la lavandería: es la
 * lectura provisional de DD-103, que sigue abierta, y la descripción lo dice.
 *
 * Tres categorías con su leyenda, y sus cifras también en texto, para no depender del color.
 */
class PedidosPorEstadoGrafica extends ChartWidget
{
    use EsDeIndicadores;

    /** Las tres primeras posiciones de la paleta categórica validada, en su orden: azul, naranja y aqua. */
    private const COLORES = ['#2a78d6', '#eb6834', '#1baf7a'];

    protected ?string $maxHeight = '300px';

    public function getHeading(): string
    {
        return 'Pedidos por estado';
    }

    /**
     * Los días del rango y las cifras, visibles sin pasar el cursor por la dona. La dona no se agrupa por periodo.
     */
    public function getDescription(): string|Htmlable|null
    {
        return $this->rango()->dias().'. '.$this->getChartAssistiveContent();
    }

    public function getChartAssistiveContent(): string
    {
        $cifras = $this->cifras();

        return "Activos: {$cifras['activos']}. Completados: {$cifras['completados']}. "
            ."Cancelados: {$cifras['cancelados']}, con los rechazados por la lavandería (por confirmar, DD-103).";
    }

    protected function getType(): string
    {
        return 'doughnut';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        $cifras = $this->cifras();

        return [
            'labels' => ['Activos', 'Completados', 'Cancelados'],
            'datasets' => [
                [
                    'label' => 'Pedidos',
                    'data' => [$cifras['activos'], $cifras['completados'], $cifras['cancelados']],
                    'backgroundColor' => self::COLORES,
                    'borderColor' => self::COLORES,
                    'borderWidth' => 2,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getOptions(): array
    {
        return [
            'plugins' => ['legend' => ['display' => true, 'position' => 'bottom']],
            'scales' => ['x' => ['display' => false], 'y' => ['display' => false]],
        ];
    }

    /**
     * @return array{activos: int, completados: int, cancelados: int}
     */
    private function cifras(): array
    {
        return app(PedidosPorEstado::class)->delRango($this->rango());
    }
}
