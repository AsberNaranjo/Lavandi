<?php

namespace App\Filament\Widgets\Finanzas\Concerns;

use App\Comisiones\ComisionesDeLosPedidos;
use App\Finanzas\Pesos;
use App\Indicadores\Rango;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * La tabla de las comisiones del periodo por socio lavandería, con el total al final (NSV-2026-001-v8.pdf:19:ANEXO A,
 * Sección A.3, Módulo D #6; NSV-2026-001-v8.pdf:22:ANEXO A, Sección A.5, categoría Financiero; administracion-E19 e
 * indicadores-E18). La comparten el reporte financiero (App\Filament\Widgets\Finanzas\ComisionesPorLavanderiaTabla) y el
 * panel de indicadores (App\Filament\Widgets\Indicadores\ComisionesPorSocioTabla): las cifras son las mismas, de
 * App\Comisiones\ComisionesDeLosPedidos, y cada widget pone su acceso y su sondeo.
 *
 * Quien la usa da rango() y getPollingInterval(), los de EsDeReportesFinancieros o EsDeIndicadores.
 */
trait TablaDeComisiones
{
    abstract protected function rango(): Rango;

    abstract protected function getPollingInterval(): ?string;

    public function table(Table $table): Table
    {
        $pesos = fn (string $state): string => Pesos::texto($state);

        return $table
            ->heading('Comisiones por socio')
            ->description(fn (): string => $this->rango()->dias().'. La comisión de cada pedido pagado es el porcentaje que le aplicaba a su lavandería al confirmarse el pago, sobre el lavado sin el envío. No cuentan los cancelados ni los rechazados.')
            ->records(fn (): array => app(ComisionesDeLosPedidos::class)->tabla($this->rango()))
            ->columns([
                TextColumn::make('lavanderia')->label('Lavandería'),
                TextColumn::make('plaza')->label('Plaza')->placeholder(''),
                TextColumn::make('pedidos')->label('Pedidos pagados')->numeric(),
                TextColumn::make('lavado')->label('Lavado cobrado')->formatStateUsing($pesos),
                TextColumn::make('comisiones')->label('Comisión')->formatStateUsing($pesos),
                TextColumn::make('neto')->label('Para la lavandería')->formatStateUsing($pesos),
            ])
            ->emptyStateHeading('Sin pedidos pagados en el periodo.')
            ->paginated(false)
            ->poll(fn (): ?string => $this->getPollingInterval());
    }
}
