<?php

namespace App\Filament\Resources\AvisosMasivos\Schemas;

use App\Avisos\CreacionDeAvisoMasivo;
use App\Avisos\SegmentoDelAviso;
use App\Filament\Resources\AvisosMasivos\Pages\CreateAvisoMasivo;
use App\Models\Usuario;
use App\Repartidores\PlazasDelAlta;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * El formulario de un aviso masivo: su título y su texto, los dos obligatorios, como en la base (administracion-E23), y
 * a quién le llega (administracion-E24): el papel ("Para quién") y la plaza, los dos opcionales; sin ninguno, a todas
 * las cuentas con un teléfono registrado. Es la lectura provisional de DD-113, recomendación de Claude; la DD sigue
 * abierta (App\Avisos\SegmentoDelAviso). Las plazas son las activas (App\Repartidores\PlazasDelAlta).
 *
 * "A quién le llega" cuenta, al cambiar el papel o la plaza, a cuántas cuentas y teléfonos saldría
 * (CreateAvisoMasivo::aCuantosSale(); administracion-E26). Un papel o una plaza que no son de la lista los rechaza
 * CreacionDeAvisoMasivo::segmento() al mandarlo, con el error bajo su campo.
 *
 * Las reglas, los topes y los mensajes de los dos campos son los de App\Avisos\CreacionDeAvisoMasivo, que crea el aviso
 * del panel y el de la API (administracion-app-E11). Se aplican a cada campo como en App\Filament\CamposDelRango, sin
 * cambiarlas:
 * - "required" va con required(), que además marca el campo como obligatorio en el formulario;
 * - el tope ("max") va con maxLength(), que además se lo pone al campo en el navegador;
 * - las demás van como reglas del campo;
 * - los mensajes van como mensajes del campo, que el panel pone bajo él.
 *
 * Los dos campos se recortan antes de validarlos, como los recorta esa clase: Livewire no pasa por el middleware
 * TrimStrings, y sin el recorte el panel contaría los espacios de los extremos que la API no cuenta.
 */
class AvisoMasivoForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('titulo')
                    ->label('Título')
                    ->trim()
                    ->required(self::esObligatorio('titulo'))
                    ->maxLength(CreacionDeAvisoMasivo::TOPE_DEL_TITULO)
                    ->rules(self::demasReglasDe('titulo', CreacionDeAvisoMasivo::TOPE_DEL_TITULO))
                    ->validationMessages(self::mensajesDe('titulo')),
                Textarea::make('mensaje')
                    ->label('Texto')
                    ->trim()
                    ->required(self::esObligatorio('mensaje'))
                    ->maxLength(CreacionDeAvisoMasivo::TOPE_DEL_MENSAJE)
                    ->rules(self::demasReglasDe('mensaje', CreacionDeAvisoMasivo::TOPE_DEL_MENSAJE))
                    ->validationMessages(self::mensajesDe('mensaje'))
                    ->rows(4),
                Select::make('papel')
                    ->label('Para quién')
                    ->placeholder(SegmentoDelAviso::TODOS_LOS_PAPELES)
                    ->options(SegmentoDelAviso::NOMBRES)
                    ->live(),
                Select::make('plaza')
                    ->label('Plaza')
                    ->placeholder(SegmentoDelAviso::TODAS_LAS_PLAZAS)
                    ->options(fn (): array => self::plazas())
                    ->live(),
                TextEntry::make('destinatarios')
                    ->label('A quién le llega')
                    ->state(fn (Get $get): string => CreateAvisoMasivo::aCuantosSale($get('papel'), $get('plaza'))),
            ])
            ->columns(1);
    }

    /**
     * Las plazas activas que puede elegir la cuenta, por su nombre.
     *
     * @return array<string, string>
     */
    private static function plazas(): array
    {
        $cuenta = Filament::auth()->user();

        if (! $cuenta instanceof Usuario) {
            return [];
        }

        $nombres = app(PlazasDelAlta::class)->de($cuenta)->orderBy('nombre')->pluck('nombre')->all();

        return array_combine($nombres, $nombres);
    }

    private static function esObligatorio(string $campo): bool
    {
        return in_array('required', CreacionDeAvisoMasivo::reglas()[$campo], true);
    }

    /**
     * Las reglas de la creación del aviso para ese campo, menos las que el campo de Filament ya pone por su cuenta:
     * required() y maxLength() con su tope. Si cambian las reglas de CreacionDeAvisoMasivo::reglas(), esto se revisa en
     * el mismo cambio.
     *
     * @return list<string>
     */
    private static function demasReglasDe(string $campo, int $tope): array
    {
        return array_values(array_diff(CreacionDeAvisoMasivo::reglas()[$campo], ['required', "max:{$tope}"]));
    }

    /**
     * Los mensajes de la creación del aviso para ese campo, por regla, como los pide Filament.
     *
     * @return array<string, string>
     */
    private static function mensajesDe(string $campo): array
    {
        $mensajes = [];

        foreach (CreacionDeAvisoMasivo::mensajes() as $clave => $mensaje) {
            if (str_starts_with($clave, "{$campo}.")) {
                $mensajes[substr($clave, strlen($campo) + 1)] = $mensaje;
            }
        }

        return $mensajes;
    }
}
