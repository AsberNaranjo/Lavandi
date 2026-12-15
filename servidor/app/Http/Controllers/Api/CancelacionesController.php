<?php

namespace App\Http\Controllers\Api;

use App\Autorizacion\Autorizacion;
use App\Http\Controllers\Controller;
use App\Http\Resources\PedidoResource;
use App\Models\Usuario;
use App\Pedidos\CancelacionDelPedido;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Su dueño cancela su pedido pagado antes de la recolección, con el reembolso de lo que pagó (estados-E28 a E30;
 * pago-E16 y pago-E24). La regla es la de DD-016, que respondieron C-259 y C-289: hasta 30 minutos antes del inicio de
 * la ventana de recolección elegida, con el reembolso por la pasarela, al mismo medio de pago. La revisa el servidor
 * con su hora (App\Pedidos\CancelacionDelPedido); la app no manda nada más que el pedido.
 *
 * Contrato para la app. La ruta lleva sesión y pasa por el componente de autorización:
 *
 *     Authorization: Bearer <token de la sesión>        (auth:sanctum y autorizar:usuario)
 *
 *     POST /api/pedidos/{id_publico}/cancelar           Cancela el pedido (estados-E28)
 *
 *     {id_publico}  el ULID del pedido, el de GET /api/pedidos/{id_publico}. Se acepta en mayúsculas o en minúsculas.
 *                   Sin cuerpo: cualquier campo, como una hora o un estado, se ignora.
 *
 *     200  { "pedido": { ...el pedido, como en GET /api/pedidos/{id_publico}... } }
 *          El pedido quedó cancelado: "estado" es { "codigo": "cancelado", "nombre": "Cancelado",
 *          "visible_usuario": false }, "cancelado_en" trae el instante en UTC, "cancelacion.se_puede" es false con
 *          "motivo" "estado", y "reembolso" dice en qué va la devolución:
 *            { "estado": "reembolsado", "monto": "180.00", "metodo": "tarjeta", "reembolsado_en": "2026-12-03T16:00:00Z" }
 *            "estado"   reembolsado: la pasarela ya lo devolvió al mismo medio de pago;
 *                       pendiente:   la pasarela lo procesa, no respondió, o el pago fue en efectivo (OXXO), que la
 *                                    pasarela no reembolsa: lo devuelve soporte (pago-E24);
 *                       fallido:     la pasarela lo rechazó
 *            "metodo"   tarjeta o efectivo, con que se pagó
 *          La cancelación no depende de la pasarela: si la pasarela falla, el pedido queda cancelado y el reembolso
 *          pendiente.
 *     404  { "message": "No existe el pedido." }
 *          No existe, es de otra cuenta, o el valor no es un ULID, como un folio: todos responden igual y sin ningún dato
 *          (estados-E30; ADR-0019, decisión 3).
 *     409  { "message": "Ya pasó la hora para cancelar este pedido: se podía hasta las 10:30.", "pedido": { ... } }
 *          Faltan menos de 30 minutos para el inicio de la ventana, o ya empezó (estados-E29). La hora es la de la plaza.
 *     409  { "message": "Este pedido ya no se puede cancelar.", "pedido": { ... } }
 *          El pedido espera su pago, ya se recolectó o va más adelante, la lavandería lo rechazó, o ya está cancelado
 *          (estados-E30).
 *          En los dos 409 el pedido, su cobro y su historial no cambian; "pedido" viene como está.
 *
 *     401  { "message": "Unauthenticated." }              sin sesión
 *     403  { "message": "Esta cuenta no tiene acceso." }  la cuenta no tiene el rol de usuario
 *
 * Antes de tocar el botón, la app sabe si se puede por "cancelacion" en GET /api/pedidos/{id_publico}:
 *
 *     "cancelacion": {
 *       "se_puede": true,                          si su dueño lo puede cancelar ahora
 *       "motivo": null,                            si no se puede: "fuera_de_plazo" (pasó el límite: la app no ofrece
 *                                                  cancelar y dice por qué, con el camino a Ayuda, estados-E32) o
 *                                                  "estado" (el pedido no está en un estado que se cancele)
 *       "limite": "2026-12-03T10:30:00-06:00",     el inicio de la ventana menos 30 minutos, con el desfase de la plaza
 *       "hora_limite": "10:30"                     en la hora de la plaza, para mostrar tal cual
 *     }
 */
class CancelacionesController extends Controller
{
    public function __construct(private readonly Autorizacion $autorizacion) {}

    public function __invoke(Request $peticion, CancelacionDelPedido $cancelacion, string $pedido): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $peticion->user();

        $encontrado = Str::isUlid($pedido)
            ? $this->autorizacion->pedidosVisibles($usuario)
                // HasUlids guarda el ULID en minúsculas.
                ->where('id_publico', Str::lower($pedido))
                ->first()
            : null;

        if ($encontrado === null) {
            return response()->json(['message' => 'No existe el pedido.'], 404);
        }

        return response()->json(['pedido' => PedidoResource::delPedido($cancelacion->cancelar($encontrado, $usuario))]);
    }
}
