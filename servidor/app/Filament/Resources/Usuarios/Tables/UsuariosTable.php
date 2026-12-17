<?php

namespace App\Filament\Resources\Usuarios\Tables;

use App\Filament\Resources\Usuarios\Actions\AccionesDeBloqueo;
use App\Indicadores\UsuariosActivos;
use App\Models\Usuario;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * La lista de usuarios del panel, con su correo, su nombre y su estado (administracion-E01), y los botones de bloquear
 * y levantar el bloqueo (administracion-E03 y E04). Sin acciones de alta, edición ni borrado: el panel consulta y
 * bloquea, nada más.
 *
 * El filtro "Activos en un periodo" deja solo las cuentas que usaron la aplicación entre dos días, con la regla del
 * indicador de usuarios activos (App\Indicadores\UsuariosActivos; administracion-E02, lectura provisional de DD-111).
 */
class UsuariosTable
{
    /** Cómo se lee cada valor de usuarios.estado en el panel. */
    public const ESTADOS = [
        Usuario::ACTIVO => 'Activo',
        Usuario::BLOQUEADO => 'Bloqueado',
    ];

    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('correo')->label('Correo')->searchable()->sortable(),
                TextColumn::make('nombre')->label('Nombre')->placeholder('Sin nombre')->searchable()->sortable(),
                TextColumn::make('estado')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::ESTADOS[$state] ?? $state)
                    ->color(fn (string $state): string => $state === Usuario::BLOQUEADO ? 'danger' : 'success'),
            ])
            ->filters([
                Filter::make('activos')
                    ->label('Activos en un periodo')
                    ->schema([
                        DatePicker::make('desde')->label('Usaron la aplicación desde'),
                        DatePicker::make('hasta')->label('Hasta'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => self::soloLasActivas($query, $data))
                    ->indicateUsing(fn (array $data): ?string => self::indicador($data)),
            ])
            ->defaultSort('correo')
            ->recordActions([
                ViewAction::make()->label('Ver'),
                ...AccionesDeBloqueo::todas(),
            ]);
    }

    /**
     * @param  Builder<Usuario>  $cuentas
     * @param  array<string, mixed>  $datos
     * @return Builder<Usuario>
     */
    private static function soloLasActivas(Builder $cuentas, array $datos): Builder
    {
        $periodo = UsuariosActivos::periodoDelFiltro($datos['desde'] ?? null, $datos['hasta'] ?? null);

        return $periodo === null ? $cuentas : UsuariosActivos::filtrarLosActivos($cuentas, $periodo->desde, $periodo->hasta);
    }

    /**
     * "Activos del 01/12/2026 al 15/12/2026", el periodo que se aplicó, ya completo.
     *
     * @param  array<string, mixed>  $datos
     */
    private static function indicador(array $datos): ?string
    {
        $periodo = UsuariosActivos::periodoDelFiltro($datos['desde'] ?? null, $datos['hasta'] ?? null);

        return $periodo === null ? null : 'Activos '.mb_lcfirst($periodo->dias());
    }
}
