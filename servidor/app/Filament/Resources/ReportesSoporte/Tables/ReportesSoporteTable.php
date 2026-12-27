<?php

namespace App\Filament\Resources\ReportesSoporte\Tables;

use App\Filament\Resources\ReportesSoporte\Actions\MarcarReporteComoAtendido;
use App\Filament\Resources\ReportesSoporte\ReporteSoporteResource;
use App\Models\ReporteSoporte;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * La lista de los reportes de Soporte, del más reciente al más antiguo, de solo lectura: cuándo llegó, quién lo mandó,
 * de qué pedido, de qué plaza, su estado y el principio de lo que escribió (hallazgo M13). Se filtra por estado; cada
 * uno se abre o se marca como atendido.
 */
class ReportesSoporteTable
{
    /** Cuántos caracteres de la descripción caben en la lista; la ficha la trae completa. */
    private const LARGO_DE_LA_DESCRIPCION = 80;

    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')
                    ->label('Llegó')
                    ->dateTime('d/m/Y H:i', ReporteSoporteResource::zonaHoraria())
                    ->sortable(),
                TextColumn::make('usuario.correo')->label('Cuenta')->searchable(),
                TextColumn::make('pedido.folio')->label('Pedido')->placeholder('Sin pedido'),
                TextColumn::make('plaza.nombre')->label('Plaza')->placeholder('Sin plaza'),
                TextColumn::make('estado')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ReporteSoporteResource::ESTADOS[$state] ?? $state)
                    ->color(fn (string $state): string => $state === ReporteSoporte::ATENDIDO ? 'success' : 'warning'),
                TextColumn::make('mensaje')->label('Descripción')->limit(self::LARGO_DE_LA_DESCRIPCION)->wrap(),
            ])
            ->filters([
                SelectFilter::make('estado')
                    ->label('Estado')
                    ->options(ReporteSoporteResource::ESTADOS),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                ViewAction::make()->label('Abrir'),
                MarcarReporteComoAtendido::make(),
            ])
            ->emptyStateHeading('Todavía no llega ningún reporte de soporte.');
    }
}
