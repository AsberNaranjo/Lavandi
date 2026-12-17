<?php

namespace Tests\Feature\Direcciones\Soporte;

use App\Direcciones\DireccionDelServicio;
use App\Direcciones\GeocodificacionNoDisponible;
use App\Direcciones\GeocodificadorInverso;
use App\Direcciones\Punto;

/**
 * La dirección del pin simulada de las pruebas (C-291): ninguna prueba sale a la red. Devuelve siempre la misma
 * respuesta, o dice que el servicio no está disponible, y anota cada punto que le preguntaron.
 */
final class GeocodificadorInversoSimulado implements GeocodificadorInverso
{
    /** @var list<Punto> */
    public array $consultas = [];

    public function __construct(
        private readonly ?DireccionDelServicio $respuesta,
        private readonly bool $disponible = true,
    ) {}

    public function direccionDe(Punto $punto): ?DireccionDelServicio
    {
        $this->consultas[] = $punto;

        if (! $this->disponible) {
            throw GeocodificacionNoDisponible::porque('el servicio simulado no responde');
        }

        return $this->respuesta;
    }
}
