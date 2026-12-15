<?php

namespace App\Direcciones;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Las consultas a los servicios públicos de OpenStreetMap, sin llave, mientras no exista la de Google (C-291 y C-292;
 * ADR-0009, adenda del 2026-12-14 sobre la dirección del pin y las sugerencias): Nominatim, para la dirección del pin,
 * y Photon, para las sugerencias mientras se escribe. Las dos van solo desde el servidor, que hace de intermediario con
 * caché, como pide la política de Nominatim.
 *
 * Sus políticas de uso, grado E, consultadas el 2026-12-14, SIN VERIFICAR (vault/evidencias/direcciones/
 * consultas-a-nominatim-y-photon.md):
 * - Nominatim (https://operations.osmfoundation.org/policies/nominatim/): un máximo absoluto de una petición por segundo
 *   para toda la aplicación; un User-Agent que identifique la aplicación, no el de la librería; caché de lo que se
 *   consulta; la atribución a la vista; prohibido el autocompletado (para eso va Photon); y la aplicación debe poder
 *   dejar de usarlo en cualquier momento si se lo piden. El código que genera un modelo de lenguaje debe cumplir toda
 *   la política: esta clase es de ese código.
 * - Photon (https://photon.komoot.io y https://github.com/komoot/photon): su servidor público acepta "very occasional
 *   searches"; el uso extenso se limita, y para lo demás pide un servidor propio.
 *
 * Así se cumple aquí:
 * - **Se apaga sin otra versión de la app:** OPENSTREETMAP_ACTIVO=false en el .env del entorno. Apagado, no se consulta
 *   nada y la sugerencia viene vacía.
 * - **Un turno por segundo para todo el servidor, por servicio:** un candado de la caché que dura un segundo y no se
 *   suelta; vence solo. Quien llega antes espera su turno hasta dos segundos; si no llega, no consulta.
 * - **El User-Agent sale de la configuración** (APP_NAME y APP_URL), nunca de un literal (CLAUDE.md §5).
 * - **La caché** vive en quien consulta, con su propia clave: la del pin, en GeocodificadorInversoDeNominatim, y la de
 *   las sugerencias, en AutocompletadoDePhoton.
 */
final class ClienteDeOpenStreetMap
{
    public const NOMINATIM = 'nominatim';

    public const PHOTON = 'photon';

    private const SEGUNDOS_DE_ESPERA = 5;

    /** Uno por segundo: la política de Nominatim. A Photon se le da el mismo trato, aunque no da un número. */
    private const SEGUNDOS_DEL_TURNO = 1;

    private const SEGUNDOS_PARA_ESPERAR_EL_TURNO = 2;

    public function activo(): bool
    {
        return (bool) config('services.openstreetmap.activo');
    }

    /**
     * Un GET al servicio, en su turno y con el User-Agent de la aplicación.
     *
     * @param  self::NOMINATIM|self::PHOTON  $servicio
     * @param  array<string, scalar|list<scalar>>  $parametros  Una lista se manda repitiendo el parámetro:
     *                                                          layer=house&layer=street, como lo lee Photon.
     *
     * @throws GeocodificacionNoDisponible Apagado, sin turno, sin red o con un error del servicio.
     */
    public function consultar(string $servicio, string $ruta, array $parametros): Response
    {
        if (! $this->activo()) {
            throw GeocodificacionNoDisponible::porque('OpenStreetMap está apagado en este entorno');
        }

        try {
            Cache::lock("direcciones:openstreetmap:turno:{$servicio}", self::SEGUNDOS_DEL_TURNO)
                ->block(self::SEGUNDOS_PARA_ESPERAR_EL_TURNO);
        } catch (LockTimeoutException $error) {
            throw GeocodificacionNoDisponible::porque("no llegó el turno para consultar {$servicio}", $error);
        }

        $direccion = rtrim((string) config("services.openstreetmap.{$servicio}"), '/').$ruta.'?'.self::consulta($parametros);

        try {
            $respuesta = Http::timeout(self::SEGUNDOS_DE_ESPERA)
                ->withUserAgent($this->agente())
                ->acceptJson()
                ->get($direccion);
        } catch (ConnectionException $error) {
            throw GeocodificacionNoDisponible::porque("no se pudo llegar a {$servicio}", $error);
        }

        if (! $respuesta->successful()) {
            throw GeocodificacionNoDisponible::porque("{$servicio} respondió {$respuesta->status()}");
        }

        return $respuesta;
    }

    /**
     * "Nombre-de-la-app/1.0 (+https://dirección-de-la-app)": el nombre de APP_NAME, con solo letras sin acento, números,
     * punto y guion, como el del mapa alterno de la app (movil/src/mapa-alterno/MapaAlterno.tsx); y la dirección de
     * APP_URL, para que el servicio sepa a quién avisar.
     */
    public function agente(): string
    {
        $nombre = trim((string) preg_replace('/[^A-Za-z0-9.-]+/', '-', Str::ascii(trim((string) config('app.name')))), '-');
        $url = trim((string) config('app.url'));

        return ($nombre === '' ? 'servidor' : $nombre).'/1.0'.($url === '' ? '' : " (+{$url})");
    }

    /**
     * @param  array<string, scalar|list<scalar>>  $parametros
     */
    private static function consulta(array $parametros): string
    {
        $partes = [];

        foreach ($parametros as $nombre => $valor) {
            foreach ((array) $valor as $uno) {
                $partes[] = rawurlencode((string) $nombre).'='.rawurlencode((string) $uno);
            }
        }

        return implode('&', $partes);
    }
}
