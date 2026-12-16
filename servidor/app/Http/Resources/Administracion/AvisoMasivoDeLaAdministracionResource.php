<?php

namespace App\Http\Resources\Administracion;

use App\Avisos\SegmentoDelAviso;
use App\Models\AvisoMasivo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un aviso masivo enviado, como lo ve la administración en la app: su título, su texto, cuándo lo mandaron, si lo mandó
 * la cuenta de la sesión, a quién iba (su segmento, papel y plaza) y a cuántas cuentas y teléfonos salió
 * (administracion-app-E43 y E44). La forma exacta está en App\Http\Controllers\Api\Administracion\
 * AvisosMasivosController. Un segmento guardado que no se reconoce (App\Avisos\SegmentoDelAviso::delAviso()) sale con
 * los dos en null, como el global: no salió a ningún teléfono, y destinatarios lo dice.
 *
 * Quién lo mandó va como "esta cuenta u otra": no lleva la llave interna ni el correo de la cuenta que lo mandó, porque
 * el correo de otra cuenta de administración no sale en ninguna respuesta (delta de autorizacion-E14). El correo de la
 * propia cuenta la app ya lo tiene de GET /api/cuenta (openspec/changes/administracion-en-la-app/design.md, F-D07).
 *
 * @mixin AvisoMasivo
 */
class AvisoMasivoDeLaAdministracionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $segmento = SegmentoDelAviso::delAviso($this->resource);

        return [
            'titulo' => $this->titulo,
            'mensaje' => $this->mensaje,
            'enviado_en' => $this->enviado_en->utc()->toIso8601ZuluString(),
            'enviado_por_esta_cuenta' => $this->id_usuarios === $request->user()?->getKey(),
            'segmento' => [
                'papel' => $segmento?->papel,
                'plaza' => $segmento?->plaza?->nombre,
            ],
            // Vacíos mientras el trabajo de la cola no los cuenta: la app dice "En cola".
            'cuentas' => $this->cuentas,
            'destinatarios' => $this->destinatarios,
        ];
    }
}
