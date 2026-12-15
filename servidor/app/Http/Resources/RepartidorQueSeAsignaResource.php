<?php

namespace App\Http\Resources;

use App\Models\Repartidor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * Un repartidor al que se le puede asignar el pedido, en la lista de quien asigna: la administración o la lavandería
 * (repartidor-E38 y E41). Cuáles salen lo decide App\Autorizacion\Autorizacion::repartidoresQueAsigna().
 *
 *     {
 *       "id_publico": "01jd8x6m3v2c9q4w5e7r8t0r01",   el que se manda para asignarlo
 *       "nombre": "Repartidor de prueba",            el de su cuenta
 *       "tipo_vehiculo": "Motocicleta",
 *       "lavanderia": "Lavandería de prueba" | null  la lavandería con la que trabaja; null si no es de ninguna
 *     }
 *
 * No lleva el teléfono, el correo ni la foto: para elegir basta su nombre y su vehículo.
 *
 * @mixin Repartidor
 */
class RepartidorQueSeAsignaResource extends JsonResource
{
    /** Lo que la respuesta lee del repartidor, para cargarlo junto con una lista. */
    public const RELACIONES = ['cuenta', 'lavanderia'];

    /**
     * La lista de quien asigna, por nombre, sin distinguir mayúsculas.
     *
     * @param  Builder<Repartidor>  $candidatos  Los que la cuenta puede asignar al pedido.
     */
    public static function deLaLista(Builder $candidatos): AnonymousResourceCollection
    {
        return self::collection($candidatos->with(self::RELACIONES)
            ->get()
            ->sortBy(fn (Repartidor $repartidor): string => Str::lower((string) $repartidor->cuenta?->nombre))
            ->values());
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id_publico' => $this->id_publico,
            'nombre' => $this->cuenta?->nombre,
            'tipo_vehiculo' => $this->tipo_vehiculo,
            'lavanderia' => $this->lavanderia?->nombre,
        ];
    }
}
