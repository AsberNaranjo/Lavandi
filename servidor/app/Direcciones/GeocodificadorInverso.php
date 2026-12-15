<?php

namespace App\Direcciones;

use Illuminate\Container\Attributes\Bind;

/**
 * El servicio que dice qué dirección hay en un punto del mapa: la geocodificación inversa, para llenar las señas cuando
 * la persona marca su dirección con el pin (C-291; ADR-0009, adenda del 2026-12-14 sobre la dirección del pin;
 * openspec/changes/direcciones/specs/direcciones/spec.md, direcciones-E25 a E27).
 *
 * Se consulta solo desde la dirección nueva marcada en el mapa, cuando el pin se asienta: una o pocas veces por
 * dirección nueva, nunca por pedido. Guardar la dirección no lo consulta (direcciones-E04): guarda el punto del pin.
 *
 * Con la llave de Google Geocoding, el de Google (App\Direcciones\GeocodificadorInversoDeGoogle); sin ella, Nominatim de
 * OpenStreetMap (App\Direcciones\GeocodificadorInversoDeNominatim). Quién decide es
 * App\Direcciones\GeocodificadorInversoSegunEntorno. Las pruebas lo sustituyen por uno simulado.
 */
#[Bind(GeocodificadorInversoSegunEntorno::class)]
interface GeocodificadorInverso
{
    /**
     * Lo que el servicio dice del punto, o null si no encontró nada ahí (en el mar, fuera de México).
     *
     * @throws GeocodificacionNoDisponible Si el servicio no se pudo consultar: sin llave, apagado, sin red o con error.
     */
    public function direccionDe(Punto $punto): ?DireccionDelServicio;
}
