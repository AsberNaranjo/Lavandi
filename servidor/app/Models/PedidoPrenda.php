<?php

namespace App\Models;

use App\Models\Concerns\HeredaLaPlazaDelPedido;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una prenda que la persona agregó a su pedido y cuántas piezas (C-298 y C-299), con la copia de su nombre, su variante,
 * su forma de cobro, su peso y su precio al crear el pedido: si el catálogo cambia después, el pedido no cambia
 * (ADR-0016, primera excepción). La lavandería la ve en el detalle del pedido, para saber qué recoge.
 *
 * monto es una columna generada por la base, piezas por precio, solo en las que se cobran por pieza: se lee, nunca se
 * escribe.
 */
class PedidoPrenda extends Modelo
{
    use HeredaLaPlazaDelPedido;

    protected $table = 'pedido_prendas';

    protected $primaryKey = 'id_pedido_prendas';

    protected $fillable = [
        'id_plazas',
        'id_prendas',
        'nombre',
        'variante',
        'forma_cobro',
        'peso_kg',
        'precio_pieza',
        'piezas',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'peso_kg' => 'decimal:3',
            'precio_pieza' => 'decimal:2',
            'piezas' => 'integer',
            'monto' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Prenda, $this>
     */
    public function prenda(): BelongsTo
    {
        return $this->belongsTo(Prenda::class, 'id_prendas');
    }
}
