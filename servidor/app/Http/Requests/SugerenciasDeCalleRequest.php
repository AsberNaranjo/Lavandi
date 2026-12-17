<?php

namespace App\Http\Requests;

use App\Direcciones\Punto;
use App\Models\Lavanderia;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Lo que lleva escrito la calle en GET /api/direcciones/sugerencias, con el token de la sesión de esa dirección y, si la
 * app la da, la lavandería del pedido, para ordenar primero lo cercano (direcciones-E21). La forma exacta está en
 * App\Http\Controllers\Api\SugerenciasDeDireccionController.
 */
class SugerenciasDeCalleRequest extends FormRequest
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
            'texto' => ['required', 'string', 'min:3', 'max:255'],
            'sesion' => ['required', 'string', 'uuid'],
            'lavanderia' => ['nullable', 'string', 'ulid'],
        ];
    }

    /**
     * El punto de la lavandería del pedido, si la app la dio y el usuario la ve; si no, null. No es un error: las
     * sugerencias salen igual, sin ese orden.
     */
    public function cerca(): ?Punto
    {
        $idPublico = $this->validated('lavanderia');

        if ($idPublico === null) {
            return null;
        }

        $lavanderia = Lavanderia::query()
            ->visiblesParaElUsuario()
            // HasUlids guarda el ULID en minúsculas.
            ->where('id_publico', Str::lower($idPublico))
            ->selectRaw('ST_Y(ubicacion::geometry) as latitud, ST_X(ubicacion::geometry) as longitud')
            ->toBase()
            ->first();

        return $lavanderia === null ? null : new Punto((float) $lavanderia->latitud, (float) $lavanderia->longitud);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'texto.required' => 'Falta lo que se busca.',
            'texto.min' => 'Escribe al menos tres letras.',
            'texto.max' => 'Lo que se busca es demasiado largo.',
            'sesion.required' => 'Falta la sesión de la dirección.',
            'sesion.uuid' => 'La sesión de la dirección no es válida.',
            'lavanderia.ulid' => 'La lavandería no es válida.',
            '*.string' => 'Este campo debe ser texto.',
        ];
    }
}
