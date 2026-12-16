<?php

namespace App\Filament\Resources\AvisosMasivos\Pages;

use App\Avisos\CreacionDeAvisoMasivo;
use App\Avisos\SegmentoDelAviso;
use App\Filament\Resources\AvisosMasivos\AvisoMasivoResource;
use App\Models\Usuario;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Escribir y mandar un aviso masivo (administracion-E23 y E24). Lo crea App\Avisos\CreacionDeAvisoMasivo, la misma clase
 * que usa la API de la administración (administracion-app-E11): el aviso queda con la cuenta que lo mandó, la hora y su
 * segmento, papel y plaza, y su salida por FCM va en cola (App\Avisos\MandarAvisoMasivo), así que el panel no espera a
 * Google.
 *
 * "Mandar aviso" pide confirmación con a cuántas cuentas y teléfonos sale, como la app (M3 de la auditoría del
 * 2026-12-07; C-263; administracion-E50): primero revisa el formulario, así el diálogo solo se abre con un aviso que se
 * puede mandar.
 *
 * La página toma una clave de envío al abrirse y la manda con el aviso (administracion-E51): si "Mandar" se confirma dos
 * veces, o Livewire repite la petición, el segundo intento devuelve el aviso que ya salió y no lo manda otra vez.
 */
class CreateAvisoMasivo extends CreateRecord
{
    protected static string $resource = AvisoMasivoResource::class;

    protected static bool $canCreateAnother = false;

    /** La clave de envío de este aviso: una por cada vez que se abre la página. */
    public string $claveDeEnvio = '';

    public function mount(): void
    {
        parent::mount();

        $this->claveDeEnvio = (string) Str::uuid();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var Usuario $cuenta */
        $cuenta = Filament::auth()->user();

        try {
            return app(CreacionDeAvisoMasivo::class)->crear(
                $cuenta,
                $data['titulo'],
                $data['mensaje'],
                $data['papel'] ?? null,
                $data['plaza'] ?? null,
                $this->claveDeEnvio,
            );
        } catch (ValidationException $rechazo) {
            // Los errores del segmento van bajo su campo del formulario, como los del título y el texto.
            throw ValidationException::withMessages(
                collect($rechazo->errors())->mapWithKeys(fn (array $mensajes, string $campo): array => ["data.{$campo}" => $mensajes])->all(),
            );
        }
    }

    public function getTitle(): string
    {
        return 'Escribir aviso masivo';
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'El aviso quedó en cola para salir a los teléfonos registrados.';
    }

    /**
     * Sin el <form> alrededor: Enter en un campo no manda el aviso sin la confirmación.
     */
    public function hasFormWrapper(): bool
    {
        return false;
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()
            ->label('Mandar aviso')
            // El botón abre la confirmación, y el aviso se crea al confirmar.
            ->mountUsing(fn () => $this->form->validate())
            ->requiresConfirmation()
            ->modalHeading('¿Mandar el aviso?')
            ->modalDescription(fn (): string => self::aCuantosSale($this->data['papel'] ?? null, $this->data['plaza'] ?? null))
            ->modalSubmitActionLabel('Mandar')
            ->action(fn () => $this->create());
    }

    /**
     * "Le llega a 2 cuentas. Sale a 3 teléfonos registrados.": las cuentas y los teléfonos que recibirían ahora un aviso a
     * ese papel y esa plaza (vacíos, todos), contados con la misma regla que el envío (CreacionDeAvisoMasivo::alcance()).
     * Al salir puede ser otro número, si alguien registra o borra un teléfono entre tanto. Con un papel o una plaza que no
     * son de la lista, lo dice: el aviso no se podría mandar así.
     */
    public static function aCuantosSale(mixed $papel = null, mixed $plaza = null): string
    {
        $cuenta = Filament::auth()->user();
        $creacion = app(CreacionDeAvisoMasivo::class);

        try {
            $segmento = $cuenta instanceof Usuario ? $creacion->segmento($cuenta, $papel, $plaza) : new SegmentoDelAviso;
        } catch (ValidationException) {
            return 'Elige a quién le llega de la lista.';
        }

        ['cuentas' => $cuentas, 'telefonos' => $telefonos] = $creacion->alcance($segmento);

        $aCuentas = $cuentas === 1 ? 'Le llega a 1 cuenta.' : "Le llega a {$cuentas} cuentas.";
        $aTelefonos = $telefonos === 1 ? 'Sale a 1 teléfono registrado.' : "Sale a {$telefonos} teléfonos registrados.";

        return "{$aCuentas} {$aTelefonos}";
    }
}
