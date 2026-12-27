<?php

namespace App\Filament\Resources\ReportesSoporte\Schemas;

use App\Filament\Resources\ReportesSoporte\ReporteSoporteResource;
use App\Models\ReporteSoporte;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

/**
 * La ficha de un reporte de Soporte: cuándo llegó, su estado y cuándo se atendió; quién lo mandó, con su correo y su
 * teléfono para buscarla (cómo se le responde es DD-108); el pedido y la plaza si los tiene; y lo que escribió completo,
 * con sus renglones y escapado. Es de solo lectura.
 */
class ReporteSoporteInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $zona = ReporteSoporteResource::zonaHoraria();

        return $schema->columns(1)->components([
            Section::make('Reporte')
                ->columns(3)
                ->schema([
                    TextEntry::make('created_at')->label('Llegó')->dateTime('d/m/Y H:i', $zona),
                    TextEntry::make('estado')
                        ->label('Estado')
                        ->badge()
                        ->formatStateUsing(fn (string $state): string => ReporteSoporteResource::ESTADOS[$state] ?? $state)
                        ->color(fn (string $state): string => $state === ReporteSoporte::ATENDIDO ? 'success' : 'warning'),
                    TextEntry::make('atendido_en')->label('Atendido')->dateTime('d/m/Y H:i', $zona)->placeholder('Sin atender'),
                ]),
            Section::make('Quién lo mandó')
                ->columns(3)
                ->schema([
                    TextEntry::make('usuario.nombre')->label('Nombre')->placeholder('Sin nombre'),
                    TextEntry::make('usuario.correo')->label('Correo'),
                    TextEntry::make('usuario.telefono')->label('Teléfono')->placeholder('Sin teléfono'),
                    TextEntry::make('pedido.folio')->label('Pedido')->placeholder('Sin pedido'),
                    TextEntry::make('plaza.nombre')->label('Plaza')->placeholder('Sin plaza'),
                ]),
            Section::make('Lo que escribió')
                ->schema([
                    // Escapado primero y con sus renglones después: nada de lo que se escribió llega como HTML.
                    TextEntry::make('mensaje')
                        ->hiddenLabel()
                        ->formatStateUsing(fn (string $state): HtmlString => new HtmlString(nl2br(e($state), false))),
                ]),
        ]);
    }
}
