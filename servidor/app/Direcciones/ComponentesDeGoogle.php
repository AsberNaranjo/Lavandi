<?php

namespace App\Direcciones;

/**
 * Lee las partes de una dirección de Google: los "address_components" de Geocoding (long_name, types) y los
 * "addressComponents" del detalle de Places (longText, types). Cada parte trae sus tipos, y se toma la primera que tenga
 * uno de los que se buscan, en el orden de la lista (grado E, de la documentación de Google; SIN VERIFICAR contra una
 * respuesta real, porque no hay llave: DD-072).
 *
 * - la calle, de "route"; el número, de "street_number";
 * - la colonia, de "sublocality_level_1", "sublocality" o "neighborhood";
 * - el código postal, de "postal_code";
 * - el municipio, de "administrative_area_level_2" y luego "locality";
 * - el estado, de "administrative_area_level_1";
 * - fuera de México ("country" con el código corto distinto de "MX") no hay dirección.
 */
final class ComponentesDeGoogle
{
    public const FUENTE = 'google';

    /**
     * @param  list<mixed>  $componentes
     * @param  string  $largo  La clave del texto largo: "long_name" en Geocoding y "longText" en Places.
     * @param  string  $corto  La del texto corto: "short_name" o "shortText".
     */
    public static function direccion(array $componentes, string $largo, string $corto, ?Punto $punto = null): ?DireccionDelServicio
    {
        $pais = self::parte($componentes, ['country'], $corto);

        if ($pais !== null && strtoupper($pais) !== 'MX') {
            return null;
        }

        return new DireccionDelServicio(
            fuente: self::FUENTE,
            calle: self::parte($componentes, ['route'], $largo),
            numeroExterior: self::parte($componentes, ['street_number'], $largo),
            colonia: self::parte($componentes, ['sublocality_level_1', 'sublocality', 'neighborhood'], $largo),
            codigoPostal: self::parte($componentes, ['postal_code'], $largo),
            municipios: array_values(array_filter([
                self::parte($componentes, ['administrative_area_level_2'], $largo),
                self::parte($componentes, ['locality'], $largo),
            ])),
            estado: self::parte($componentes, ['administrative_area_level_1'], $largo),
            punto: $punto,
        );
    }

    /**
     * El texto de la primera parte que tiene uno de los tipos, buscados en ese orden.
     *
     * @param  list<mixed>  $componentes
     * @param  list<string>  $tipos
     */
    private static function parte(array $componentes, array $tipos, string $clave): ?string
    {
        foreach ($tipos as $tipo) {
            foreach ($componentes as $componente) {
                if (is_array($componente) && in_array($tipo, (array) ($componente['types'] ?? []), true)) {
                    $texto = DireccionDelServicio::texto($componente[$clave] ?? null);

                    if ($texto !== null) {
                        return $texto;
                    }
                }
            }
        }

        return null;
    }
}
