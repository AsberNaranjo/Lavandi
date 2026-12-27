<?php

namespace App\Direcciones;

use Illuminate\Support\Facades\Cache;

/**
 * La dirección del pin con Nominatim de OpenStreetMap, sin llave, mientras no exista la de Google (C-291; ADR-0009,
 * adenda del 2026-12-14 sobre la dirección del pin). Las reglas de su política de uso las cumple
 * App\Direcciones\ClienteDeOpenStreetMap; aquí, la caché y la lectura de la respuesta.
 *
 * - **Caché por el punto redondeado a cuatro decimales** (unos 11 m): el mismo punto, o uno a unos metros, no vuelve a
 *   consultar en siete días, y tampoco un punto donde no encontró nada. Se consulta con el punto ya redondeado, para que
 *   lo guardado sea la respuesta de esa clave. La política pide caché y advierte que quien repite la misma consulta
 *   puede quedar bloqueado (grado E, SIN VERIFICAR).
 * - **Lo que se lee** de "address" (vault/evidencias/direcciones/consultas-a-nominatim-y-photon.md, grado B de las
 *   consultas del 2026-12-14 en Torreón, Durango y Matamoros):
 *   - la calle, de "road" (o "pedestrian");
 *   - el número, de "house_number", que en esas consultas no vino;
 *   - la colonia, de "neighbourhood", "suburb", "quarter", "city_district" o "hamlet", en ese orden ("Zona Centro" en
 *     Durango; nada en Torreón; "Ejidal", un hamlet, en Matamoros);
 *   - el código postal, de "postcode";
 *   - el municipio, de "county" primero ("Municipio de Durango", "Torreón", "Matamoros"), y luego "municipality",
 *     "city", "town" y "village": en Durango, "city" es "Victoria de Durango";
 *   - el estado, de "state" ("Durango", "Coahuila").
 * - **Fuera de México** (country_code distinto de "mx") cuenta como no encontrado. "Unable to geocode", el error con el
 *   que Nominatim dice que no hay nada en el punto, también.
 */
final class GeocodificadorInversoDeNominatim implements GeocodificadorInverso
{
    public const FUENTE = 'openstreetmap';

    private const DECIMALES = 4;

    private const DIAS_EN_CACHE = 7;

    /** El acercamiento de la búsqueda: 18 es el de un edificio (grado E, de la documentación de Nominatim). */
    private const ACERCAMIENTO = 18;

    private const CALLE = ['road', 'pedestrian'];

    private const COLONIA = ['neighbourhood', 'suburb', 'quarter', 'city_district', 'hamlet'];

    private const MUNICIPIO = ['county', 'municipality', 'city', 'town', 'village'];

    public function __construct(private readonly ClienteDeOpenStreetMap $cliente) {}

    public function direccionDe(Punto $punto): ?DireccionDelServicio
    {
        $latitud = round($punto->latitud, self::DECIMALES);
        $longitud = round($punto->longitud, self::DECIMALES);
        $clave = sprintf('direcciones:nominatim:inversa:%.4F,%.4F', $latitud, $longitud);

        $guardada = Cache::get($clave);

        if (is_array($guardada)) {
            return DireccionDelServicio::desdeArreglo($guardada['direccion'] ?? null);
        }

        $respuesta = $this->cliente->consultar(ClienteDeOpenStreetMap::NOMINATIM, '/reverse', [
            'format' => 'jsonv2',
            'lat' => sprintf('%.4F', $latitud),
            'lon' => sprintf('%.4F', $longitud),
            'zoom' => self::ACERCAMIENTO,
            'addressdetails' => 1,
            'accept-language' => 'es',
        ]);

        $direccion = self::leer($respuesta->json('address'));

        // También se guarda que no encontró nada: el mismo punto no vuelve a preguntar.
        Cache::put($clave, ['direccion' => $direccion?->aArreglo()], now()->addDays(self::DIAS_EN_CACHE));

        return $direccion;
    }

    private static function leer(mixed $direccion): ?DireccionDelServicio
    {
        if (! is_array($direccion) || ($direccion['country_code'] ?? 'mx') !== 'mx') {
            return null;
        }

        return new DireccionDelServicio(
            fuente: self::FUENTE,
            calle: self::primero($direccion, self::CALLE),
            numeroExterior: DireccionDelServicio::texto($direccion['house_number'] ?? null),
            colonia: self::primero($direccion, self::COLONIA),
            codigoPostal: DireccionDelServicio::texto($direccion['postcode'] ?? null),
            municipios: array_values(array_filter(array_map(
                fn (string $campo): ?string => DireccionDelServicio::texto($direccion[$campo] ?? null),
                self::MUNICIPIO,
            ))),
            estado: DireccionDelServicio::texto($direccion['state'] ?? null),
        );
    }

    /**
     * @param  array<string, mixed>  $direccion
     * @param  list<string>  $campos
     */
    private static function primero(array $direccion, array $campos): ?string
    {
        foreach ($campos as $campo) {
            $texto = DireccionDelServicio::texto($direccion[$campo] ?? null);

            if ($texto !== null) {
                return $texto;
            }
        }

        return null;
    }
}
