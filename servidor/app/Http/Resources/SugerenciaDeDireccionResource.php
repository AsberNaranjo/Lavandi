<?php

namespace App\Http\Resources;

use App\Direcciones\SugerenciaDeDireccion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Las señas sugeridas para llenar la dirección nueva (direcciones-E25 y E26). La forma exacta está en
 * App\Http\Controllers\Api\SugerenciasDeDireccionController.
 *
 * @mixin SugerenciaDeDireccion
 */
class SugerenciaDeDireccionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var SugerenciaDeDireccion $sugerencia */
        $sugerencia = $this->resource;

        return [
            'calle' => $sugerencia->calle,
            'numero_exterior' => $sugerencia->numeroExterior,
            'colonia' => $sugerencia->colonia,
            'codigo_postal' => $sugerencia->codigoPostal,
            'municipio' => $sugerencia->municipio === null ? null : new MunicipioResource($sugerencia->municipio),
            'latitud' => $sugerencia->punto?->latitud,
            'longitud' => $sugerencia->punto?->longitud,
            'fuente' => $sugerencia->fuente,
        ];
    }
}
