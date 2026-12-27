<?php

namespace App\Direcciones;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Las sugerencias mientras se escribe con Google Places Autocomplete (New), con la llave y encendido (C-292; ADR-0009,
 * adenda del 2026-11-21, decisión 7, y adenda del 2026-12-14 sobre las sugerencias al escribir). Se enciende en cada
 * entorno con GOOGLE_PLACES_ACTIVO y GOOGLE_PLACES_LLAVE (ADR-0012); encenderlo en producción es gasto de EL CLIENTE y
 * espera DD-137.
 *
 * Lo que dice su documentación (grado E, developers.google.com/maps/documentation/places/web-service/place-autocomplete,
 * session-pricing y data-fields, consultadas el 2026-12-14, SIN VERIFICAR contra una respuesta real: no hay llave,
 * DD-072):
 * - Las sugerencias son un POST a places:autocomplete con "input", el "sessionToken" de la dirección, solo México
 *   ("includedRegionCodes") y la caja del territorio como restricción ("locationRestriction"). La máscara de campos pide
 *   solo el placeId y sus textos.
 * - El detalle del lugar elegido es un GET a places/{placeId} con el mismo token, y cierra la sesión. La máscara pide
 *   solo "addressComponents" y "location", que son del nivel Place Details Essentials.
 * - El cobro de la sesión: las primeras 12 sugerencias de una sesión que cierra con un detalle Essentials se cobran por
 *   petición, de la 13 en adelante no, y el detalle se cobra como Essentials. Una sesión que no cierra se cobra por
 *   petición.
 *
 * Los mensajes de error no llevan la llave, porque van a los registros.
 */
final class AutocompletadoDeGoogle implements Autocompletado
{
    public const FUENTE = ComponentesDeGoogle::FUENTE;

    private const SEGUNDOS_DE_ESPERA = 5;

    private const CAMPOS_DE_LAS_SUGERENCIAS = 'suggestions.placePrediction.placeId,suggestions.placePrediction.text,'
        .'suggestions.placePrediction.structuredFormat';

    private const CAMPOS_DEL_LUGAR = 'addressComponents,location';

    public function fuente(): ?string
    {
        return self::FUENTE;
    }

    public function sugerencias(string $texto, string $sesion, ?Punto $cerca): array
    {
        $caja = (array) config('territorio.caja');
        $respuesta = $this->consultar(fn (PendingRequest $peticion): Response => $peticion
            ->withHeaders(['X-Goog-FieldMask' => self::CAMPOS_DE_LAS_SUGERENCIAS])
            ->post($this->direccion('/places:autocomplete'), [
                'input' => $texto,
                'sessionToken' => $sesion,
                'includedRegionCodes' => ['mx'],
                'languageCode' => 'es',
                'locationRestriction' => ['rectangle' => [
                    'low' => ['latitude' => (float) $caja['sur'], 'longitude' => (float) $caja['oeste']],
                    'high' => ['latitude' => (float) $caja['norte'], 'longitude' => (float) $caja['este']],
                ]],
            ]));

        $lugares = [];

        foreach ((array) $respuesta->json('suggestions', []) as $sugerencia) {
            $prediccion = is_array($sugerencia) ? ($sugerencia['placePrediction'] ?? null) : null;
            $id = is_array($prediccion) ? DireccionDelServicio::texto($prediccion['placeId'] ?? null) : null;
            $principal = is_array($prediccion)
                ? (DireccionDelServicio::texto($prediccion['structuredFormat']['mainText']['text'] ?? null)
                    ?? DireccionDelServicio::texto($prediccion['text']['text'] ?? null))
                : null;

            if ($id !== null && $principal !== null) {
                $lugares[] = new LugarSugerido(
                    idLugar: $id,
                    principal: $principal,
                    secundario: DireccionDelServicio::texto($prediccion['structuredFormat']['secondaryText']['text'] ?? null),
                );
            }
        }

        return $lugares;
    }

    public function lugar(string $idLugar, string $sesion): ?DireccionDelServicio
    {
        $respuesta = $this->consultar(
            fn (PendingRequest $peticion): Response => $peticion
                ->withHeaders(['X-Goog-FieldMask' => self::CAMPOS_DEL_LUGAR])
                ->get($this->direccion('/places/'.rawurlencode($idLugar)), [
                    'sessionToken' => $sesion,
                    'languageCode' => 'es',
                ]),
            noEncontrado: true,
        );

        if ($respuesta === null) {
            return null;
        }

        $latitud = $respuesta->json('location.latitude');
        $longitud = $respuesta->json('location.longitude');

        return ComponentesDeGoogle::direccion(
            array_values((array) $respuesta->json('addressComponents', [])),
            'longText',
            'shortText',
            is_numeric($latitud) && is_numeric($longitud) ? new Punto((float) $latitud, (float) $longitud) : null,
        );
    }

    /**
     * La consulta con la llave y su plazo. Con noEncontrado, un 404 es null: el lugar ya no existe.
     *
     * @param  callable(PendingRequest): Response  $consulta
     * @return ($noEncontrado is true ? Response|null : Response)
     *
     * @throws GeocodificacionNoDisponible
     */
    private function consultar(callable $consulta, bool $noEncontrado = false): ?Response
    {
        $llave = (string) config('services.google_places.llave');

        if ($llave === '') {
            throw GeocodificacionNoDisponible::porque('no hay llave de Google Places en este entorno');
        }

        try {
            $respuesta = $consulta(Http::timeout(self::SEGUNDOS_DE_ESPERA)->acceptJson()->withHeaders(['X-Goog-Api-Key' => $llave]));
        } catch (ConnectionException $error) {
            throw GeocodificacionNoDisponible::porque('no se pudo llegar a Google Places', $error);
        }

        if ($noEncontrado && $respuesta->status() === 404) {
            return null;
        }

        if (! $respuesta->successful()) {
            throw GeocodificacionNoDisponible::porque("Google Places respondió {$respuesta->status()}");
        }

        return $respuesta;
    }

    private function direccion(string $ruta): string
    {
        return rtrim((string) config('services.google_places.direccion'), '/').$ruta;
    }
}
