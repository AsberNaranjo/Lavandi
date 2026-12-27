<?php

namespace App\Lavanderias;

use Illuminate\Support\Collection;

/**
 * Lo que responde la consulta de cercanas para un punto: si el punto cae en la zona de servicio de una plaza activa y,
 * si cae, las lavanderías de esa plaza (cercanas-E08 y cercanas-E11; C-293).
 *
 * Fuera de toda zona, la lista va vacía. Separar "fuera de zona" de "en zona pero sin lavanderías" deja a la app decir
 * cuál de los dos es (cercanas-E14).
 */
final readonly class CercanasDelPunto
{
    /**
     * @param  Collection<int, LavanderiaCercana>  $lavanderias
     */
    public function __construct(
        public bool $enZonaDeServicio,
        public Collection $lavanderias,
    ) {}

    public static function fueraDeZona(): self
    {
        return new self(false, new Collection);
    }

    /**
     * @return array{lavanderias: list<array<string, mixed>>, en_zona_de_servicio: bool}
     */
    public function toArray(): array
    {
        return [
            'lavanderias' => $this->lavanderias
                ->map(fn (LavanderiaCercana $lavanderia): array => $lavanderia->toArray())
                ->values()
                ->all(),
            'en_zona_de_servicio' => $this->enZonaDeServicio,
        ];
    }
}
