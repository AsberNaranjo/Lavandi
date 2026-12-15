<?php

namespace App\Direcciones;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * La dirección del pin con la geocodificación inversa de Google (C-291; ADR-0009, adenda del 2026-12-14 sobre la
 * dirección del pin): una consulta cada vez que el pin se asienta en un punto nuevo, solo al marcar una dirección nueva
 * en el mapa. Usa la misma llave y la misma dirección que App\Direcciones\GeocodificadorDeGoogle
 * (GOOGLE_GEOCODIFICACION_LLAVE, ADR-0012), con "latlng" en lugar de "address" (grado E, de la documentación de Google;
 * SIN VERIFICAR contra una respuesta real: no hay llave, DD-072).
 *
 * - "ZERO_RESULTS" es que no hay nada en el punto. Una llave negada, un límite pasado, un error o la falta de red dicen
 *   que el servicio no está disponible; la sugerencia viene vacía y la dirección se guarda igual.
 * - Toma las partes del primer resultado, el más preciso (App\Direcciones\ComponentesDeGoogle).
 * - No guarda nada en la caché: el contenido de Google no se guarda más allá de lo que permitan sus condiciones
 *   (grado E, SIN VERIFICAR; DD-139). La app no vuelve a pedir el mismo punto.
 *
 * Los mensajes de error no llevan la llave, porque van a los registros.
 */
final class GeocodificadorInversoDeGoogle implements GeocodificadorInverso
{
    private const SEGUNDOS_DE_ESPERA = 5;

    public function direccionDe(Punto $punto): ?DireccionDelServicio
    {
        $llave = (string) config('services.geocodificacion.llave');

        if ($llave === '') {
            throw GeocodificacionNoDisponible::porque('no hay llave de Google Geocoding en este entorno');
        }

        try {
            $respuesta = Http::timeout(self::SEGUNDOS_DE_ESPERA)
                ->acceptJson()
                ->get((string) config('services.geocodificacion.direccion'), [
                    'latlng' => sprintf('%.6F,%.6F', $punto->latitud, $punto->longitud),
                    'language' => 'es',
                    'key' => $llave,
                ]);
        } catch (ConnectionException $error) {
            throw GeocodificacionNoDisponible::porque('no se pudo llegar a Google Geocoding', $error);
        }

        if (! $respuesta->successful()) {
            throw GeocodificacionNoDisponible::porque("Google Geocoding respondió {$respuesta->status()}");
        }

        $estado = $respuesta->json('status');

        if ($estado === 'ZERO_RESULTS') {
            return null;
        }

        $componentes = $respuesta->json('results.0.address_components');

        if ($estado !== 'OK' || ! is_array($componentes)) {
            throw GeocodificacionNoDisponible::porque('Google Geocoding respondió '.(is_string($estado) ? $estado : 'sin estado'));
        }

        return ComponentesDeGoogle::direccion(array_values($componentes), 'long_name', 'short_name');
    }
}
