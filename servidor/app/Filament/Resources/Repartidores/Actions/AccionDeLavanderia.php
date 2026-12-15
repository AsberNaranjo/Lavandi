<?php

namespace App\Filament\Resources\Repartidores\Actions;

use App\Models\Lavanderia;
use App\Models\Repartidor;
use App\Repartidores\LavanderiaDelRepartidor;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Support\Icons\Heroicon;

/**
 * "Lavandería": la administración liga al repartidor con la lavandería con la que trabaja, o lo deja sin ninguna (C-260;
 * repartidor-E41). La regla vive en App\Repartidores\LavanderiaDelRepartidor, no aquí. Solo aparece cuando el
 * repartidor tiene plaza: un pendiente sin alta todavía no se liga.
 */
final class AccionDeLavanderia
{
    public static function make(): Action
    {
        return Action::make('lavanderia')
            ->label('Lavandería')
            ->icon(Heroicon::OutlinedBuildingStorefront)
            ->modalHeading('La lavandería del repartidor')
            ->modalDescription('Ligado a una lavandería, esa lavandería le asigna sus pedidos. Sin lavandería, solo la administración se los asigna.')
            ->modalSubmitActionLabel('Guardar')
            ->fillForm(fn (Repartidor $record): array => ['lavanderia' => $record->id_lavanderias])
            ->schema([
                Select::make('lavanderia')
                    ->label('Lavandería')
                    ->placeholder('Sin lavandería')
                    ->options(fn (Repartidor $record): array => app(LavanderiaDelRepartidor::class)->lavanderiasPara($record)
                        ->orderBy('nombre')
                        ->pluck('nombre', 'id_lavanderias')
                        ->all()),
            ])
            ->visible(fn (Repartidor $record): bool => $record->id_plazas !== null && ! $record->trashed())
            ->action(function (Repartidor $record, array $data, Action $action): void {
                $lavanderia = filled($data['lavanderia'] ?? null) ? Lavanderia::query()->find($data['lavanderia']) : null;
                app(LavanderiaDelRepartidor::class)->ligar($record, $lavanderia);
                $action->success();
            })
            ->successNotificationTitle('Se guardó la lavandería del repartidor.');
    }
}
