<?php

namespace App\Filament\Resources\ReportesSoporte;

use App\Autorizacion\Autorizacion;
use App\Filament\Resources\ReportesSoporte\Pages\ListReportesSoporte;
use App\Filament\Resources\ReportesSoporte\Pages\ViewReporteSoporte;
use App\Filament\Resources\ReportesSoporte\Schemas\ReporteSoporteInfolist;
use App\Filament\Resources\ReportesSoporte\Tables\ReportesSoporteTable;
use App\Models\ReporteSoporte;
use App\Models\Usuario;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Los reportes del formulario de Soporte de la app, en el panel (NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo A
 * #16, "formulario de reporte"; hallazgo M13 de la auditoría del 2026-12-07): la lista con el filtro por estado, la
 * ficha de cada reporte y "Marcar como atendido".
 *
 * Es la lectura provisional de DD-108, que sigue abierta: el reporte le llega a la administración. Cómo se le responde a
 * la persona no lo dice todavía la DD: la ficha da su correo y su teléfono para buscarla.
 *
 * - No da de alta, no edita ni borra: lo que escribió la persona no se cambia.
 * - Solo la administración entra, ve y atiende: lo decide el componente único de autorización
 *   (Autorizacion::reportesDeSoporteDelPanel() y puedeAtenderElReporte()), no una Policy de Filament (ADR-0019). La URL
 *   nombra cada reporte por su id_publico.
 */
class ReporteSoporteResource extends Resource
{
    protected static ?string $model = ReporteSoporte::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLifebuoy;

    protected static ?string $modelLabel = 'reporte de soporte';

    protected static ?string $pluralModelLabel = 'reportes de soporte';

    protected static ?string $navigationLabel = 'Reportes de soporte';

    protected static ?string $slug = 'reportes-de-soporte';

    /** Cómo se lee cada estado del reporte en el panel. */
    public const ESTADOS = [
        ReporteSoporte::RECIBIDO => 'Sin atender',
        ReporteSoporte::ATENDIDO => 'Atendido',
    ];

    public static function infolist(Schema $schema): Schema
    {
        return ReporteSoporteInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ReportesSoporteTable::configure($table);
    }

    /**
     * @return Builder<ReporteSoporte>
     */
    public static function getEloquentQuery(): Builder
    {
        return app(Autorizacion::class)->reportesDeSoporteDelPanel(self::cuenta())->with(['usuario', 'pedido', 'plaza']);
    }

    public static function canAccess(): bool
    {
        $cuenta = Filament::auth()->user();

        return $cuenta instanceof Usuario && app(Autorizacion::class)->puedeEntrarAlPanel($cuenta);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReportesSoporte::route('/'),
            'view' => ViewReporteSoporte::route('/{record}'),
        ];
    }

    /**
     * La hora de un reporte en el panel: en la zona horaria de referencia de lo que no tiene plaza, como el resto de lo
     * que no es de una plaza (indicadores-E24).
     */
    public static function zonaHoraria(): string
    {
        return (string) config('app.zona_horaria_sin_plaza');
    }

    private static function cuenta(): Usuario
    {
        /** @var Usuario */
        return Filament::auth()->user();
    }
}
