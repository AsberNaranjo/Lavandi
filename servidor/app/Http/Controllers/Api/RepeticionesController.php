<?php

namespace App\Http\Controllers\Api;

use App\Autorizacion\Autorizacion;
use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Pedidos\RepeticionDelPedido;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Repetir un pedido del historial (NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo A #13, "opción de repetir
 * pedido"; openspec/changes/historial-y-calificacion/, historial-E05 e historial-E19 a E23): lo que la app copia al
 * pedido nuevo. La regla vive en App\Pedidos\RepeticionDelPedido; es la lectura provisional de DD-107, y la DD sigue
 * abierta.
 *
 * Contrato para la app. La ruta lleva sesión y pasa por el componente de autorización:
 *
 *     Authorization: Bearer <token de la sesión>        (auth:sanctum y autorizar:usuario)
 *
 *     GET /api/pedidos/{id_publico}/repeticion
 *
 *     {id_publico}  el ULID del pedido, el de GET /api/pedidos. Se acepta en mayúsculas o en minúsculas.
 *
 *     200  {
 *            "repeticion": {
 *              "lavanderia": {
 *                "id_publico": "01jd8x6m3v2c9q4w5e7r8t0y1u",
 *                "nombre": "Lavandería de prueba 1",
 *                "recibe_pedidos": true                   false si está suspendida, de baja o su plaza ya no opera: la
 *              },                                         app lo dice y ofrece elegir otra (historial-E21)
 *              "servicio": {
 *                "codigo": "estandar",                    el del pedido, como en el perfil de la lavandería
 *                "nombre": "Lavado estándar",
 *                "se_ofrece": true                        false si la lavandería ya no lo ofrece: la persona elige otro
 *              },                                         (historial-E19)
 *              "kilos": "2.00" | null,                    los kilos aproximados de otras prendas del pedido
 *              "prendas": [                               las que siguen en el catálogo, como hoy las da
 *                {                                        GET /api/catalogos/prendas, y sus piezas
 *                  "prenda": { "id_publico": "01jd…", "grupo": "lavanderia", "nombre": "Pantalones",
 *                              "variante": "Mezclilla", "forma_cobro": "kilo", "peso_kg": "0.600",
 *                              "precio_pieza": null },
 *                  "piezas": 4
 *                }
 *              ],
 *              "prendas_que_ya_no_estan": [               las que salieron del catálogo, con el nombre, la variante y
 *                { "nombre": "Sacos", "variante": "", "piezas": 1 }   las piezas que copió el pedido: la app avisa
 *              ],                                         y no las copia (historial-E19)
 *              "recogida": { ...la dirección... } | null, la dirección guardada, con la forma de
 *              "entrega": { ...la dirección... } | null,  GET /api/direcciones/{id_publico}; la misma en las dos si se
 *                                                         entregó en la recogida. null si ya no sirve (historial-E20)
 *              "entrega_en_la_recogida": true,            si el pedido se entregó en la misma dirección de la recogida
 *              "direcciones_que_ya_no_sirven": {
 *                "recogida": null | "direccion_borrada" | "fuera_de_la_zona_de_servicio"
 *                            | "fuera_de_la_plaza_de_la_lavanderia",
 *                "entrega": null | …igual…
 *              }
 *            }
 *          }
 *          No crea ni cobra nada, y no trae precios del pedido original: el pedido nuevo se crea con POST /api/pedidos,
 *          con su ventana nueva y los precios de hoy (historial-E22).
 *
 *     401  { "message": "Unauthenticated." }              sin sesión
 *     403  { "message": "Esta cuenta no tiene acceso." }  la cuenta no tiene el rol de usuario
 *     404  { "message": "No existe el pedido." }
 *          No existe, es de otra cuenta, o el valor no es un ULID, como un folio: todos responden igual (historial-E23).
 *     409  {
 *            "message": "Este pedido todavía no termina: se repite cuando se entrega, se cancela o lo rechaza la lavandería.",
 *            "motivo": "pedido_sin_terminar"
 *          }
 *          El pedido propio espera su pago o sigue en curso (config/pedidos.php, se_repite_en). El historial dice cuáles
 *          se repiten con "se_puede_repetir".
 */
class RepeticionesController extends Controller
{
    public function __invoke(
        Request $peticion,
        Autorizacion $autorizacion,
        RepeticionDelPedido $repeticion,
        string $pedido,
    ): JsonResponse {
        /** @var Usuario $usuario */
        $usuario = $peticion->user();

        $encontrado = Str::isUlid($pedido)
            ? $autorizacion->pedidosVisibles($usuario)
                // HasUlids guarda el ULID en minúsculas.
                ->where('id_publico', Str::lower($pedido))
                ->with('estado')
                ->first()
            : null;

        if ($encontrado === null) {
            return response()->json(['message' => 'No existe el pedido.'], 404);
        }

        if (! RepeticionDelPedido::sePuede($encontrado)) {
            return response()->json([
                'message' => 'Este pedido todavía no termina: se repite cuando se entrega, se cancela o lo rechaza la lavandería.',
                'motivo' => RepeticionDelPedido::SIN_TERMINAR,
            ], 409);
        }

        return response()->json(['repeticion' => $repeticion->paraLaApp($usuario, $encontrado, $peticion)]);
    }
}
