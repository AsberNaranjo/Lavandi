<?php

namespace App\Http\Requests;

use App\Direcciones\Punto;
use Illuminate\Foundation\Http\FormRequest;

/**
 * El punto del pin de GET /api/direcciones/sugerencia-del-punto, en grados decimales de WGS 84 (direcciones-E25). La
 * forma exacta está en App\Http\Controllers\Api\SugerenciasDeDireccionController. El punto viaja solo aquí: no se
 * guarda.
 */
class SugerenciaDelPuntoRequest extends FormRequest
{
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
            'latitud' => ['required', 'numeric', 'between:-90,90'],
            'longitud' => ['required', 'numeric', 'between:-180,180'],
        ];
    }

    public function punto(): Punto
    {
        return new Punto((float) $this->validated('latitud'), (float) $this->validated('longitud'));
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'latitud.required' => 'Falta la latitud del pin.',
            'latitud.numeric' => 'La latitud debe ser un número.',
            'latitud.between' => 'La latitud va de -90 a 90.',
            'longitud.required' => 'Falta la longitud del pin.',
            'longitud.numeric' => 'La longitud debe ser un número.',
            'longitud.between' => 'La longitud va de -180 a 180.',
        ];
    }
}
