<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * La sugerencia que eligió la persona en GET /api/direcciones/sugerencias/elegida, con el token de la sesión de sus
 * sugerencias (direcciones-E22). La forma exacta está en App\Http\Controllers\Api\SugerenciasDeDireccionController.
 * También la usa el "lugar" de POST /api/direcciones (GuardarDireccionRequest).
 */
class LugarElegidoRequest extends FormRequest
{
    /** El identificador del lugar en el servicio: el place ID de Google ("ChIJ…") o el de OpenStreetMap ("W123"). */
    public const ID_LUGAR = '/^[A-Za-z0-9_-]{1,300}$/';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'id_lugar' => ['required', 'string', 'regex:'.self::ID_LUGAR],
            'sesion' => ['required', 'string', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'id_lugar.required' => 'Falta la sugerencia elegida.',
            'id_lugar.regex' => 'La sugerencia elegida no es válida.',
            'sesion.required' => 'Falta la sesión de la dirección.',
            'sesion.uuid' => 'La sesión de la dirección no es válida.',
            '*.string' => 'Este campo debe ser texto.',
        ];
    }
}
