<?php

namespace App\Direcciones;

use App\Http\Requests\GuardarDireccionRequest;
use App\Models\Colonia;
use App\Models\EntidadFederativa;
use App\Models\Municipio;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Empata lo que dijo un servicio de mapas con el catálogo del territorio (C-291 y C-292; direcciones-E26;
 * openspec/changes/direcciones/design.md, decisión 13):
 *
 * - **El municipio**, solo si cae en el territorio: primero el estado, por su nombre ("Coahuila" es "Coahuila de
 *   Zaragoza" en el catálogo), y dentro de él el primero de los nombres del servicio que sea un municipio del catálogo,
 *   sin "Municipio de" ("Municipio de Durango" es Durango). Sin estado, o con uno que no es del territorio, no hay
 *   municipio: Matamoros, Tamaulipas, no es Matamoros, Coahuila (design.md, decisión 10).
 * - **La colonia**: si coincide con una del catálogo de ese municipio, se escribe como en el catálogo y, si el servicio
 *   no trajo el código postal, se completa con el suyo cuando no hay duda (todas las que coinciden tienen el mismo). Si
 *   no coincide, se deja la del servicio, y la persona la corrige.
 * - **El código postal** solo si son cinco números (direcciones-E20).
 *
 * Se compara sin acentos, sin mayúsculas y sin el tipo delante ("Colonia", "Fracc."), como compara el catálogo
 * (App\Direcciones\CargaDelCatalogo).
 */
final class EmpateConElCatalogo
{
    /** Lo que se quita del nombre del municipio antes de compararlo. */
    private const ANTES_DEL_MUNICIPIO = ['municipio de '];

    /** Lo que se quita del nombre de la colonia antes de compararla, de los dos lados. */
    private const ANTES_DE_LA_COLONIA = ['colonia ', 'col. ', 'col ', 'fraccionamiento ', 'fracc. ', 'fracc '];

    /**
     * Lo que ya se leyó del catálogo en esta petición: una lista de sugerencias empata varios lugares del mismo
     * municipio.
     *
     * @var Collection<int, EntidadFederativa>|null
     */
    private ?Collection $entidades = null;

    /** @var array<int, Collection<int, Municipio>> */
    private array $municipiosPorEntidad = [];

    /** @var array<int, Collection<int, Colonia>> */
    private array $coloniasPorMunicipio = [];

    public function sugerencia(?DireccionDelServicio $direccion): SugerenciaDeDireccion
    {
        if ($direccion === null) {
            return SugerenciaDeDireccion::vacia();
        }

        $municipio = $this->municipio($direccion->municipios, $direccion->estado);
        $codigoPostal = preg_match(GuardarDireccionRequest::CODIGO_POSTAL, (string) $direccion->codigoPostal)
            ? $direccion->codigoPostal
            : null;
        $colonia = $direccion->colonia;

        if ($municipio !== null && $colonia !== null) {
            [$colonia, $codigoPostal] = $this->coloniaDelCatalogo($municipio, $colonia, $codigoPostal);
        }

        return new SugerenciaDeDireccion(
            fuente: $direccion->fuente,
            calle: $direccion->calle,
            numeroExterior: $direccion->numeroExterior,
            colonia: $colonia,
            codigoPostal: $codigoPostal,
            municipio: $municipio,
            punto: $direccion->punto,
        );
    }

    /**
     * @param  list<string>  $nombres
     */
    public function municipio(array $nombres, ?string $estado): ?Municipio
    {
        if ($estado === null || $nombres === []) {
            return null;
        }

        $buscado = self::comparable($estado);
        $this->entidades ??= EntidadFederativa::query()->get();
        $entidad = $this->entidades->first(function (EntidadFederativa $entidad) use ($buscado): bool {
            $nombre = self::comparable($entidad->nombre);

            return $nombre === $buscado || str_starts_with($nombre, $buscado.' ');
        });

        if ($entidad === null) {
            return null;
        }

        $municipios = $this->municipiosPorEntidad[$entidad->getKey()]
            ??= Municipio::query()->where('id_entidades_federativas', $entidad->getKey())->get();

        foreach ($nombres as $nombre) {
            $buscado = self::sinPrefijo(self::comparable($nombre), self::ANTES_DEL_MUNICIPIO);
            $municipio = $municipios->first(fn (Municipio $municipio): bool => self::comparable($municipio->nombre) === $buscado);

            if ($municipio !== null) {
                return $municipio->setRelation('entidadFederativa', $entidad);
            }
        }

        return null;
    }

    /**
     * La colonia como en el catálogo y el código postal completo, si coincide; si no, como vinieron.
     *
     * @return array{0: string, 1: ?string}
     */
    private function coloniaDelCatalogo(Municipio $municipio, string $colonia, ?string $codigoPostal): array
    {
        $buscada = self::sinPrefijo(self::comparable($colonia), self::ANTES_DE_LA_COLONIA);

        $colonias = $this->coloniasPorMunicipio[$municipio->getKey()] ??= Colonia::query()
            ->where('id_municipios', $municipio->getKey())
            ->orderBy('nombre')
            ->get(['nombre', 'codigo_postal']);
        $iguales = $colonias
            ->filter(fn (Colonia $una): bool => self::sinPrefijo(self::comparable($una->nombre), self::ANTES_DE_LA_COLONIA) === $buscada)
            ->values();

        if ($iguales->isEmpty()) {
            return [$colonia, $codigoPostal];
        }

        $delMismoCodigo = $codigoPostal === null
            ? null
            : $iguales->first(fn (Colonia $una): bool => $una->codigo_postal === $codigoPostal);

        if ($codigoPostal !== null) {
            return [($delMismoCodigo ?? $iguales->first())->nombre, $codigoPostal];
        }

        $codigos = $iguales->pluck('codigo_postal')->unique()->values();

        return [$iguales->first()->nombre, $codigos->count() === 1 ? (string) $codigos->first() : null];
    }

    private static function comparable(?string $nombre): string
    {
        return Str::lower(Str::ascii(trim((string) preg_replace('/\s+/u', ' ', (string) $nombre))));
    }

    /**
     * @param  list<string>  $prefijos
     */
    private static function sinPrefijo(string $nombre, array $prefijos): string
    {
        foreach ($prefijos as $prefijo) {
            if (str_starts_with($nombre, $prefijo)) {
                return trim(substr($nombre, strlen($prefijo)));
            }
        }

        return $nombre;
    }
}
