<?php

namespace App\Http\Controllers\Api;

use App\Cobro\TarjetaGuardada;
use App\Cobro\TarjetasDeLaCuenta;
use App\Http\Controllers\Controller;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * "Métodos de pago" del perfil: las tarjetas que la cuenta guardó en la pasarela (NSV-2026-001-v8.pdf:17:ANEXO A,
 * Sección A.3, Módulo A #15; C-198; DD-055, lectura provisional; adenda del 2026-12-15 de ADR-0024, la de los métodos de
 * pago; openspec/changes/perfil-y-soporte/, perfil-usuario-E07 y E18 a E20).
 *
 * Contrato para la app. Las tres rutas llevan sesión y pasan por el componente de autorización. Siempre son las tarjetas
 * de la cuenta de la sesión: la ruta no recibe de quién.
 *
 *     Authorization: Bearer <token de la sesión>        (auth:sanctum y autorizar:usuario)
 *
 *     401  { "message": "Unauthenticated." }              sin sesión
 *     403  { "message": "Esta cuenta no tiene acceso." }  la cuenta no tiene el rol de usuario
 *     503  { "message": "El pago no está disponible por ahora." }   sin pasarela en el entorno, o no responde
 *
 * La tarjeta, como sale en la lista. Las tarjetas viven en la pasarela y el servidor se las pide cada vez: ninguna tabla
 * guarda una, ni su marca (NSV-2026-001-v8.pdf:20:ANEXO A, Sección A.3). Nunca va el número ni el código de seguridad.
 *
 *     {
 *       "id": "pm_…",               la referencia de la tarjeta en la pasarela, con la que se quita
 *       "marca": "visa",            como la nombra la pasarela, en minúsculas: visa, mastercard, amex…
 *       "ultimos_4": "4242",
 *       "vence_mes": 12,            de 1 a 12
 *       "vence_anio": 2034
 *     }
 *
 * El efectivo en OXXO no aparece: no se guarda, porque cada pago en tienda lleva su propia referencia.
 *
 * ---------------------------------------------------------------------------------------------------------------------
 *
 *     GET /api/perfil/tarjetas                                  Las tarjetas guardadas (perfil-usuario-E07)
 *
 *     200  { "tarjetas": [ ...la tarjeta... ] }       en el orden en que las da la pasarela; vacía si no tiene
 *
 * ---------------------------------------------------------------------------------------------------------------------
 *
 *     POST /api/perfil/tarjetas                         El checkout para guardar una tarjeta (perfil-usuario-E19)
 *
 *     Sin cuerpo; cualquier campo se ignora, también un número de tarjeta.
 *
 *     200  { "checkout": { "url": "https://…", "regreso": "…" | null } }
 *          La app abre checkout.url en la vista de navegador del sistema, dentro de la app, con checkout.regreso como
 *          dirección de regreso, como el checkout del cobro. Ahí la persona escribe la tarjeta, en la página de la
 *          pasarela; al terminar o cancelar regresa por <regreso>?resultado=exito|error&tarjeta=nueva. Regresar no dice
 *          nada: la app vuelve a pedir la lista.
 *
 * ---------------------------------------------------------------------------------------------------------------------
 *
 *     DELETE /api/perfil/tarjetas/{id}                  Quita una tarjeta guardada (perfil-usuario-E18 y E20)
 *
 *     204  sin cuerpo: la tarjeta ya no está en la pasarela
 *     404  { "message": "No existe la tarjeta." }  no es de las que la cuenta tiene guardadas: no existe, ya se quitó o
 *          es de otra cuenta (ADR-0019, decisión 3)
 */
class MetodosDePagoController extends Controller
{
    public function __construct(private readonly TarjetasDeLaCuenta $tarjetas) {}

    public function lista(Request $peticion): JsonResponse
    {
        /** @var Usuario $cuenta */
        $cuenta = $peticion->user();

        return response()->json(['tarjetas' => array_map(self::tarjeta(...), $this->tarjetas->lista($cuenta))]);
    }

    public function agregar(Request $peticion): JsonResponse
    {
        /** @var Usuario $cuenta */
        $cuenta = $peticion->user();

        return response()->json([
            'checkout' => [
                'url' => $this->tarjetas->checkoutParaAgregar($cuenta),
                'regreso' => config('pasarela.regreso'),
            ],
        ]);
    }

    public function quitar(Request $peticion, string $tarjeta): Response
    {
        /** @var Usuario $cuenta */
        $cuenta = $peticion->user();

        $this->tarjetas->quitar($cuenta, $tarjeta);

        return response()->noContent();
    }

    /**
     * @return array{id: string, marca: string, ultimos_4: string, vence_mes: int, vence_anio: int}
     */
    private static function tarjeta(TarjetaGuardada $tarjeta): array
    {
        return [
            'id' => $tarjeta->id,
            'marca' => $tarjeta->marca,
            'ultimos_4' => $tarjeta->ultimos4,
            'vence_mes' => $tarjeta->mesDeVencimiento,
            'vence_anio' => $tarjeta->anioDeVencimiento,
        ];
    }
}
