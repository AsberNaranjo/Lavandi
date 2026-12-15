<?php

namespace App\Http\Controllers\Api;

use App\Direcciones\SugerenciasDeDireccion;
use App\Http\Controllers\Controller;
use App\Http\Requests\SugerenciaDelPuntoRequest;
use App\Http\Resources\SugerenciaDeDireccionResource;
use Illuminate\Http\JsonResponse;

/**
 * Las señas que el servidor sugiere para llenar la dirección nueva del usuario (NSV-2026-001-v8.pdf:16:ANEXO A, Sección
 * A.3, Módulo A #8; C-291; openspec/changes/direcciones/, direcciones-E25 a E29; ADR-0009, adenda del 2026-12-14 sobre
 * la dirección del pin).
 *
 * Contrato para la app. Las rutas llevan sesión y pasan por el componente de autorización, como las demás direcciones:
 *
 *     Authorization: Bearer <token de la sesión>        (auth:sanctum y autorizar:usuario)
 *
 *     401  { "message": "Unauthenticated." }              sin sesión
 *     403  { "message": "Esta cuenta no tiene acceso." }  la cuenta no tiene el rol de usuario
 *
 * La sugerencia, como sale en todas las respuestas. Cada campo puede venir vacío; la app llena solo los campos que la
 * persona no escribió, y la persona la corrige:
 *
 *     {
 *       "calle": "Avenida Allende" | null,
 *       "numero_exterior": "123" | null,
 *       "colonia": "Zona Centro" | null,       la del catálogo si coincide con una del municipio; si no, la del servicio
 *       "codigo_postal": "34000" | null,       cinco números; el del catálogo si el servicio no lo trajo y la colonia
 *                                              coincide sin duda
 *       "municipio": {                         solo si el lugar cae en un municipio del catálogo del territorio
 *         "codigo": "05035",                   el que la app manda en POST /api/direcciones
 *         "nombre": "Torreón",
 *         "estado": { "codigo": "05", "nombre": "Coahuila de Zaragoza" }
 *       } | null,
 *       "latitud": null, "longitud": null,     el punto del lugar; en la del pin, siempre null: el punto es el del pin
 *       "fuente": "openstreetmap" | "google" | null   de dónde salió, para la atribución; null si viene vacía
 *     }
 *
 * ---------------------------------------------------------------------------------------------------------------------
 *
 *     GET /api/direcciones/sugerencia-del-punto?latitud=25.5428&longitud=-103.4068
 *                                                 Las señas del punto del pin (direcciones-E25 a E27)
 *
 *     latitud   obligatorio, número de -90 a 90
 *     longitud  obligatorio, número de -180 a 180
 *
 *     200  { "sugerencia": { ...la sugerencia... } }
 *          Con la llave de Google Geocoding, de Google; sin ella, de Nominatim de OpenStreetMap, que se apaga con
 *          OPENSTREETMAP_ACTIVO=false. Si el servicio no respondió, no encontró nada o está apagado, todos los campos
 *          vienen en null: no es un error, y la dirección se guarda igual (direcciones-E27). No guarda nada.
 *     422  { "message": "...", "errors": { "latitud": ["Falta la latitud del pin."] } }
 *          Falta el punto o no es válido. No se consultó ningún servicio.
 *     429  { "message": "Demasiadas consultas. Espera un minuto y vuelve a intentarlo." }
 *          La cuenta pasó de 20 por minuto (throttle:sugerencia-del-punto). La app lo ignora y la persona escribe.
 */
class SugerenciasDeDireccionController extends Controller
{
    public function __construct(private readonly SugerenciasDeDireccion $sugerencias) {}

    public function delPunto(SugerenciaDelPuntoRequest $peticion): JsonResponse
    {
        return response()->json([
            'sugerencia' => new SugerenciaDeDireccionResource($this->sugerencias->delPunto($peticion->punto())),
        ]);
    }
}
