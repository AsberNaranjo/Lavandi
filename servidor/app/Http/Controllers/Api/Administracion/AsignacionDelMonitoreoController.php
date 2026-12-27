<?php

namespace App\Http\Controllers\Api\Administracion;

use App\Autorizacion\Autorizacion;
use App\Http\Controllers\Controller;
use App\Http\Resources\Administracion\PedidoDelMonitoreoResource;
use App\Http\Resources\RepartidorQueSeAsignaResource;
use App\Models\Pedido;
use App\Models\Usuario;
use App\Pedidos\PedidoNoVisible;
use App\Repartidores\AsignacionDeRepartidor;
use App\Repartidores\RepartidorElegido;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * La administración asigna a mano un pedido activo a un repartidor, desde el monitoreo de la app
 * (NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3, Módulo C #2, "Pedidos asignados", sin asignación automática; :19, Módulo
 * D #4; C-260; repartidor-E38 a E40). La operación es App\Repartidores\AsignacionDeRepartidor, la misma de la acción del
 * monitoreo del panel; a quién se le puede asignar lo dice Autorizacion::repartidoresQueAsigna(): a la administración,
 * cualquier repartidor activo de la plaza del pedido.
 *
 * Contrato para la app. Las rutas llevan sesión y pasan por el componente de autorización, con el grupo de
 * /api/administracion de routes/api.php:
 *
 *     Authorization: Bearer <token de administración>      (auth:sanctum y autorizar:administracion)
 *
 *     401  { "message": "Unauthenticated." }                sin sesión, o con el token vencido o revocado
 *     403  { "message": "Esta cuenta no tiene acceso." }    la cuenta no es de administración, o su token no lleva la
 *                                                           habilidad de administración
 *     404  { "message": "No existe el pedido." }            el pedido no existe, no está pagado o el valor no es un
 *                                                           ULID: todos responden igual (ADR-0019)
 *
 * El pedido sale como en GET /api/administracion/monitoreo (App\Http\Controllers\Api\Administracion\MonitoreoController),
 * con quién lo reparte y si se le puede asignar uno:
 *
 *     "repartidor": null | {                         null si nunca se asignó
 *       "id_publico": "01jd8x6m3v2c9q4w5e7r8t0r01",
 *       "nombre": "Repartidor de prueba",
 *       "asignacion": "ofrecido",                    "ofrecido", "aceptado" o "rechazado"
 *       "motivo": null                               el motivo del rechazo; null si no lo rechazó
 *     },
 *     "asignable": true                              si se le puede asignar uno ahora: pagado, de Confirmado a En proceso
 *                                                    de entrega
 *
 * ---------------------------------------------------------------------------------------------------------------------
 *
 *     GET /api/administracion/monitoreo/{id_publico}/repartidores
 *                                            El pedido y los repartidores a los que se le puede asignar (repartidor-E38)
 *
 *     200  {
 *            "pedido": { ...el pedido del monitoreo... },
 *            "repartidores": [
 *              {
 *                "id_publico": "01jd8x6m3v2c9q4w5e7r8t0r01",
 *                "nombre": "Repartidor de prueba",
 *                "tipo_vehiculo": "Motocicleta",
 *                "lavanderia": "Lavandería de prueba"    null si no es de ninguna lavandería
 *              }
 *            ]
 *          }
 *          "repartidores": los activos de la plaza del pedido, de cualquier lavandería o de ninguna, por nombre. Nunca
 *          uno pendiente, suspendido o de baja. Sin ninguno, la lista llega vacía.
 *
 * ---------------------------------------------------------------------------------------------------------------------
 *
 *     POST /api/administracion/monitoreo/{id_publico}/asignacion
 *                                            Asigna o reasigna el pedido (repartidor-E38 a E40)
 *
 *     { "repartidor": "01jd8x6m3v2c9q4w5e7r8t0r01" }    obligatorio: el id_publico de uno de "repartidores"
 *
 *     200  { "pedido": { ...el pedido, con "repartidor.asignacion" en "ofrecido"... } }
 *          Se le ofrece el pedido; si otro repartidor lo tenía, su oferta se retira. Si ese mismo repartidor ya lo tiene
 *          ofrecido o aceptado, nada cambia y responde igual (repartidor-E39).
 *     422  { "message": "…", "errors": { "repartidor": ["Elige un repartidor."] } }
 *          Sin repartidor. O, si no es uno de "repartidores" (de otra plaza, suspendido, de baja, que no existe o que
 *          no es ULID): "Ese repartidor no se puede asignar a este pedido. Elige otro de la lista.". Nada cambia.
 *     409  { "message": "El pedido ya no se puede asignar." }
 *          El pedido ya se entregó, lo rechazó la lavandería o se canceló. O, si el repartidor dejó de operar mientras
 *          se elegía: "Ese repartidor ya no puede recibir pedidos en esta plaza. Elige otro.". Nada cambia.
 */
class AsignacionDelMonitoreoController extends Controller
{
    public function __construct(
        private readonly Autorizacion $autorizacion,
        private readonly AsignacionDeRepartidor $asignacion,
    ) {}

    public function repartidores(Request $peticion, string $pedido): JsonResponse
    {
        $cuenta = $this->cuenta($peticion);
        $encontrado = $this->pedidoVisible($cuenta, $pedido);

        $repartidores = RepartidorQueSeAsignaResource::deLaLista(
            $this->autorizacion->repartidoresQueAsigna($cuenta, $encontrado),
        );

        return response()->json([
            'pedido' => PedidoDelMonitoreoResource::delPedido($encontrado),
            'repartidores' => $repartidores,
        ]);
    }

    public function asignar(Request $peticion, string $pedido): JsonResponse
    {
        $cuenta = $this->cuenta($peticion);
        $encontrado = $this->pedidoVisible($cuenta, $pedido);
        $repartidor = RepartidorElegido::de($peticion, $this->autorizacion->repartidoresQueAsigna($cuenta, $encontrado));

        $this->asignacion->asignar($encontrado, $repartidor, $cuenta);

        return response()->json(['pedido' => PedidoDelMonitoreoResource::delPedido($encontrado->fresh())]);
    }

    private function cuenta(Request $peticion): Usuario
    {
        /** @var Usuario $cuenta */
        $cuenta = $peticion->user();

        return $cuenta;
    }

    /**
     * Un pedido del panel por su identificador público: los pagados de todas las plazas (Autorizacion::pedidosDelPanel()).
     * Uno sin pago, uno que no existe y un valor que no es ULID responden igual.
     *
     * @throws PedidoNoVisible
     */
    private function pedidoVisible(Usuario $cuenta, string $pedido): Pedido
    {
        $encontrado = Str::isUlid($pedido)
            ? $this->autorizacion->pedidosDelPanel($cuenta)->where('id_publico', Str::lower($pedido))->first()
            : null;

        return $encontrado ?? throw new PedidoNoVisible;
    }
}
