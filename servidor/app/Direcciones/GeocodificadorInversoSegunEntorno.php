<?php

namespace App\Direcciones;

/**
 * Elige el servicio de la dirección del pin (C-291; ADR-0009, adenda del 2026-12-14 sobre la dirección del pin): con la
 * llave de Google Geocoding, el de Google, en cualquier entorno; sin ella, Nominatim de OpenStreetMap, que se apaga con
 * OPENSTREETMAP_ACTIVO=false. Apagado y sin llave, no hay servicio y la sugerencia viene vacía (direcciones-E27).
 */
final class GeocodificadorInversoSegunEntorno implements GeocodificadorInverso
{
    public function __construct(
        private readonly GeocodificadorInversoDeGoogle $google,
        private readonly GeocodificadorInversoDeNominatim $nominatim,
    ) {}

    public function direccionDe(Punto $punto): ?DireccionDelServicio
    {
        if ((string) config('services.geocodificacion.llave') !== '') {
            return $this->google->direccionDe($punto);
        }

        return $this->nominatim->direccionDe($punto);
    }
}
