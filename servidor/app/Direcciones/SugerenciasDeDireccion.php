<?php

namespace App\Direcciones;

use Illuminate\Support\Facades\Log;

/**
 * Las señas que el servidor sugiere para llenar la dirección nueva (C-291; openspec/changes/direcciones/specs/
 * direcciones/spec.md, direcciones-E25 a E29): la del pin, con la geocodificación inversa, empatada con el catálogo del
 * territorio.
 *
 * Nunca bloquea: si el servicio no responde, no encuentra nada o está apagado, la sugerencia viene vacía, la falla queda
 * en el registro como advertencia y la persona escribe las señas como antes (direcciones-E27).
 */
final class SugerenciasDeDireccion
{
    public function __construct(
        private readonly GeocodificadorInverso $inverso,
        private readonly EmpateConElCatalogo $empate,
    ) {}

    /**
     * Las señas del punto del pin. Su punto no viaja: el que se guarda es el del pin (direcciones-E04).
     */
    public function delPunto(Punto $punto): SugerenciaDeDireccion
    {
        try {
            $direccion = $this->inverso->direccionDe($punto);
        } catch (GeocodificacionNoDisponible $error) {
            Log::warning($error->getMessage());

            return SugerenciaDeDireccion::vacia();
        }

        $sugerencia = $this->empate->sugerencia($direccion);

        return new SugerenciaDeDireccion(
            fuente: $sugerencia->fuente,
            calle: $sugerencia->calle,
            numeroExterior: $sugerencia->numeroExterior,
            colonia: $sugerencia->colonia,
            codigoPostal: $sugerencia->codigoPostal,
            municipio: $sugerencia->municipio,
        );
    }
}
