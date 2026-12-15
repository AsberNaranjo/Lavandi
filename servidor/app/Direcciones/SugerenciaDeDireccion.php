<?php

namespace App\Direcciones;

use App\Models\Municipio;

/**
 * Las señas que el servidor sugiere para llenar el formulario de una dirección nueva, ya empatadas con el catálogo del
 * territorio (C-291 y C-292; openspec/changes/direcciones/specs/direcciones/spec.md, direcciones-E25 a E30): la calle,
 * el número, la colonia, el código postal, el municipio del catálogo (solo si el lugar cae en el territorio), el punto
 * si el servicio lo dio, y la fuente, para la atribución.
 *
 * Es una sugerencia: la app la usa para llenar los campos que la persona no escribió, y la persona la corrige. Nunca
 * bloquea guardar: si el servicio falla o no encuentra nada, la sugerencia viene vacía.
 */
final readonly class SugerenciaDeDireccion
{
    public function __construct(
        public ?string $fuente = null,
        public ?string $calle = null,
        public ?string $numeroExterior = null,
        public ?string $colonia = null,
        public ?string $codigoPostal = null,
        public ?Municipio $municipio = null,
        public ?Punto $punto = null,
    ) {}

    /** La sugerencia sin nada: el servicio no respondió o no encontró el lugar. */
    public static function vacia(): self
    {
        return new self;
    }
}
