<?php

namespace App\Direcciones;

/**
 * Lo que un servicio de mapas dice de un lugar, tal como lo dio y antes de empatarlo con el catálogo del territorio
 * (App\Direcciones\EmpateConElCatalogo): la calle, el número, la colonia, el código postal, los nombres que pueden ser
 * el municipio, el estado y, si lo dio, el punto. Cada campo puede venir vacío.
 *
 * Los nombres del municipio van en orden de confianza: en OpenStreetMap el municipio suele venir como "county" y la
 * ciudad aparte ("Victoria de Durango" en el municipio de Durango; vault/evidencias/direcciones/
 * consultas-a-nominatim-y-photon.md).
 *
 * Se guarda en la caché como arreglo, nunca como objeto: la caché no deserializa clases (config/cache.php,
 * serializable_classes).
 */
final readonly class DireccionDelServicio
{
    /**
     * @param  string  $fuente  De dónde salió, para la atribución: GeocodificadorInversoDeGoogle::FUENTE u
     *                          GeocodificadorInversoDeNominatim::FUENTE.
     * @param  list<string>  $municipios  Los nombres que pueden ser el municipio, en orden de confianza.
     */
    public function __construct(
        public string $fuente,
        public ?string $calle = null,
        public ?string $numeroExterior = null,
        public ?string $colonia = null,
        public ?string $codigoPostal = null,
        public array $municipios = [],
        public ?string $estado = null,
        public ?Punto $punto = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function aArreglo(): array
    {
        return [
            'fuente' => $this->fuente,
            'calle' => $this->calle,
            'numero_exterior' => $this->numeroExterior,
            'colonia' => $this->colonia,
            'codigo_postal' => $this->codigoPostal,
            'municipios' => $this->municipios,
            'estado' => $this->estado,
            'punto' => $this->punto === null ? null : [$this->punto->latitud, $this->punto->longitud],
        ];
    }

    /**
     * La que se guardó con aArreglo(); null si lo guardado no tiene esa forma.
     */
    public static function desdeArreglo(mixed $guardada): ?self
    {
        if (! is_array($guardada) || ! is_string($guardada['fuente'] ?? null)) {
            return null;
        }

        $punto = $guardada['punto'] ?? null;

        return new self(
            fuente: $guardada['fuente'],
            calle: self::texto($guardada['calle'] ?? null),
            numeroExterior: self::texto($guardada['numero_exterior'] ?? null),
            colonia: self::texto($guardada['colonia'] ?? null),
            codigoPostal: self::texto($guardada['codigo_postal'] ?? null),
            municipios: array_values(array_filter((array) ($guardada['municipios'] ?? []), 'is_string')),
            estado: self::texto($guardada['estado'] ?? null),
            punto: is_array($punto) && is_numeric($punto[0] ?? null) && is_numeric($punto[1] ?? null)
                ? new Punto((float) $punto[0], (float) $punto[1])
                : null,
        );
    }

    /**
     * El texto sin espacios de sobra; null si no es texto o queda vacío.
     */
    public static function texto(mixed $valor): ?string
    {
        if (! is_string($valor) && ! is_int($valor)) {
            return null;
        }

        $limpio = trim(preg_replace('/\s+/u', ' ', (string) $valor) ?? '');

        return $limpio === '' ? null : $limpio;
    }
}
