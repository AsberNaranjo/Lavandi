<?php

namespace App\Filament\Widgets\Indicadores;

use App\Filament\Widgets\Indicadores\Concerns\EsDeIndicadores;
use App\Indicadores\CortesDelSemaforo;
use App\Indicadores\RankingDeLavanderias;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * La calificación promedio de cada lavandería, en un ranking con semáforo (NSV-2026-001-v8.pdf:22:ANEXO A, Sección A.5,
 * "Ranking con semáforo"; indicadores-E12 e indicadores-E13). Las cifras salen de App\Indicadores\RankingDeLavanderias.
 *
 * El semáforo es una insignia con su texto y su color de estado. La descripción dice los cortes que se usan y, mientras
 * EL CLIENTE no da los suyos (DD-114), que son provisionales. Con cortes que no sirven, la columna lo dice en lugar de
 * pintar un color.
 */
class RankingDeLavanderiasTabla extends TableWidget
{
    use EsDeIndicadores;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading('Calificación promedio por lavandería')
            ->description(fn (): string => self::descripcion())
            ->records(fn (): array => app(RankingDeLavanderias::class)->calcular())
            ->columns([
                TextColumn::make('lugar')->label('Lugar')->placeholder('—'),
                TextColumn::make('lavanderia')->label('Lavandería'),
                TextColumn::make('promedio')
                    ->label('Calificación promedio')
                    ->formatStateUsing(fn (?float $state): ?string => $state === null ? null : number_format($state, 1, '.', ''))
                    ->placeholder('Sin calificaciones'),
                TextColumn::make('semaforo')
                    ->label('Semáforo')
                    ->badge()
                    ->placeholder(fn (): string => CortesDelSemaforo::deLaConfiguracion() === null ? 'Sin cortes configurados' : '—'),
            ])
            ->paginated(false)
            ->poll(fn (): ?string => $this->getPollingInterval());
    }

    /**
     * Qué se promedia y con qué cortes se pinta el semáforo.
     */
    public static function descripcion(): string
    {
        $promedio = 'Promedio de todas las calificaciones de cada lavandería, de 1 a 5 estrellas.';
        $cortes = CortesDelSemaforo::deLaConfiguracion();

        return match (true) {
            $cortes === null => $promedio,
            $cortes->provisionales => "{$promedio} Cortes provisionales, por confirmar (DD-114): {$cortes->descripcion()}.",
            default => "{$promedio} Cortes del semáforo: {$cortes->descripcion()}.",
        };
    }
}
