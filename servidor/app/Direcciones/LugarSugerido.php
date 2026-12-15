<?php

namespace App\Direcciones;

/**
 * Una sugerencia de la lista mientras se escribe la calle (C-292; direcciones-E21): su identificador en el servicio,
 * el texto principal y el secundario que ve la persona y, si el servicio ya la dio completa en la lista, la dirección.
 *
 * Photon da la dirección completa en la lista; Google Places solo el texto, y la dirección llega al elegirla, con el
 * detalle del lugar.
 */
final readonly class LugarSugerido
{
    public function __construct(
        public string $idLugar,
        public string $principal,
        public ?string $secundario = null,
        public ?DireccionDelServicio $direccion = null,
    ) {}
}
