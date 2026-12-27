<?php

namespace App\Models;

use App\Models\Concerns\TieneIdPublico;
use Illuminate\Database\Eloquent\Builder;

/**
 * Una prenda del catálogo de la libreta de EL CLIENTE (C-298 y C-299; los pesos y los precios de la libreta son grado C,
 * C-287), con la que la persona dice qué lleva en su pedido. Es de un grupo, lavandería y planchaduría o tintorería, que
 * decide en qué servicio se ofrece, y se cobra por kilo, con su peso teórico por el precio por kilo de la lavandería, o
 * por pieza, con su precio de la libreta.
 *
 * Sin plaza: es un catálogo (config/modelo.php). Lo carga el comando pedidos:cargar-prendas desde la libreta, que no se
 * versiona (App\Pedidos\CargaDeLasPrendas). La API la identifica por su id_publico.
 */
class Prenda extends Modelo
{
    use TieneIdPublico;

    /** Lavandería y planchaduría: las del lavado estándar y el lavado con planchado. */
    public const LAVANDERIA = 'lavanderia';

    /** Tintorería: las del lavado en seco. */
    public const TINTORERIA = 'tintoreria';

    /** Se cobra por kilo: su peso teórico por el precio por kilo del servicio en la lavandería. */
    public const POR_KILO = 'kilo';

    /** Se cobra por pieza, con su precio de la libreta. */
    public const POR_PIEZA = 'pieza';

    protected $table = 'prendas';

    protected $primaryKey = 'id_prendas';

    protected $fillable = ['grupo', 'nombre', 'variante', 'forma_cobro', 'peso_kg', 'precio_pieza', 'orden', 'activo'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'peso_kg' => 'decimal:3',
            'precio_pieza' => 'decimal:2',
            'orden' => 'integer',
            'activo' => 'boolean',
        ];
    }

    /**
     * Las activas, en el orden de la libreta: primero lavandería y planchaduría, luego tintorería.
     *
     * @param  Builder<Prenda>  $consulta
     */
    public function scopeDelCatalogo(Builder $consulta): void
    {
        $consulta->where('activo', true)->orderBy('grupo')->orderBy('orden')->orderBy('id_prendas');
    }
}
