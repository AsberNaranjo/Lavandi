<?php

namespace App\Filament\Resources\Repartidores\Tables;

use App\Filament\Resources\Repartidores\Actions\AccionDeLavanderia;
use App\Filament\Resources\Repartidores\Actions\AccionesDeEstado;
use App\Models\Repartidor;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * La lista de repartidores del panel, con sus datos del registro, su estado, su plaza y su calificación promedio, de
 * todas las plazas y en cualquier estado (repartidor-E05 a E09; C-200). Sin acciones de borrado: la baja no borra (repartidor-E07).
 */
class RepartidoresTable
{
    /** Cómo se lee cada estado de repartidores.estado en el panel. */
    public const ESTADOS = [
        Repartidor::PENDIENTE => 'Pendiente',
        Repartidor::ACTIVO => 'Activo',
        Repartidor::SUSPENDIDO => 'Suspendido',
        Repartidor::BAJA => 'Dado de baja',
    ];

    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('cuenta.nombre')->label('Nombre')->searchable()->placeholder('Sin nombre'),
                TextColumn::make('cuenta.correo')->label('Correo')->searchable(),
                TextColumn::make('cuenta.telefono')->label('Teléfono'),
                TextColumn::make('tipo_vehiculo')->label('Vehículo'),
                TextColumn::make('estado')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::ESTADOS[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        Repartidor::ACTIVO => 'success',
                        Repartidor::PENDIENTE => 'warning',
                        Repartidor::SUSPENDIDO => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('plaza.nombre')->label('Plaza')->placeholder('Sin plaza'),
                // La lavandería que le asigna sus pedidos, si es uno de sus repartidores propios (C-260).
                TextColumn::make('lavanderia.nombre')->label('Lavandería')->placeholder('Sin lavandería'),
                // El promedio de las calificaciones que le dieron los usuarios (C-200), el mismo de su ficha en la app.
                TextColumn::make('calificaciones_avg_estrellas')
                    ->label('Calificación promedio')
                    ->formatStateUsing(fn (mixed $state): ?string => $state === null ? null : number_format((float) $state, 1, '.', ''))
                    ->placeholder('Sin calificaciones'),
            ])
            // Filament pasa la consulta por su nombre, $query.
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withAvg('calificaciones', 'estrellas'))
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                EditAction::make()->label('Editar'),
                AccionDeLavanderia::make(),
                ...AccionesDeEstado::todas(),
            ]);
    }
}
