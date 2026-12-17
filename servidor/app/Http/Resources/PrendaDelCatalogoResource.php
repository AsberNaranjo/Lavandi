<?php

namespace App\Http\Resources;

use App\Models\Prenda;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una prenda del catálogo como la ve la app (C-298 y C-299): la misma en el catálogo
 * (App\Http\Controllers\Api\CatalogoDePrendasController, donde está su forma exacta) y en las prendas de un pedido que
 * se repite (App\Pedidos\RepeticionDelPedido). Sin la llave interna, el orden ni si está activa.
 *
 * @mixin Prenda
 */
class PrendaDelCatalogoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id_publico' => $this->id_publico,
            'grupo' => $this->grupo,
            'nombre' => $this->nombre,
            'variante' => $this->variante,
            'forma_cobro' => $this->forma_cobro,
            'peso_kg' => $this->peso_kg,
            'precio_pieza' => $this->precio_pieza,
        ];
    }
}
