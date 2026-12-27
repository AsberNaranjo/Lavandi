<?php

namespace App\Http\Controllers\Api;

use App\Autorizacion\Autorizacion;
use App\Http\Controllers\Controller;
use App\Http\Resources\PedidoDeLaLavanderiaResource;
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
 * La lavandería asigna a mano su pedido a uno de sus repartidores, en la app del Módulo B (C-260: "lavanderia asigna" a
 * sus repartidores directos; NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3, Módulo C #2, "Pedidos asignados", sin
 * asignación automática; repartidor-E38 a E41). La operación es App\Repartidores\AsignacionDeRepartidor, la misma de la
 * administración; a quién se le puede asignar lo dice Autorizacion::repartidoresQueAsigna(): a la lavandería, solo los
 * repartidores ligados a ella, activos en su plaza.
 *
 * Contrato para la app. Las rutas llevan sesión y pasan por el componente de autorización:
 *
 *     Authorization: Bearer <token de la sesión>        (auth:sanctum y autorizar:lavanderia)
 *
 *     401  { "message": "Unauthenticated." }              sin sesión
 *     403  { "message": "Esta cuenta no tiene acceso." }  la cuenta no tiene el rol de lavandería
 *     404  { "message": "No existe el pedido." }          el pedido no existe, es de otra lavandería o de otra plaza,
 *                                                         su pago no está acreditado, o el valor no es un ULID: todos
 *                                                         responden igual y sin ningún dato (ADR-0019)
 *
 * El pedido sale como en GET /api/lavanderia/pedidos (App\Http\Controllers\Api\PedidosDeLaLavanderiaController), con
 * quién lo reparte ("repartidor": null o { id_publico, nombre, asignacion, motivo }) y si se le puede asignar uno
 * ("asignable").
 *
 * ---------------------------------------------------------------------------------------------------------------------
 *
 *     GET /api/lavanderia/pedidos/{id_publico}/repartidores   El pedido y sus repartidores (repartidor-E41)
 *
 *     200  {
 *            "pedido": { ...el pedido... },
 *            "repartidores": [
 *              { "id_publico": "01jd8x6m3v2c9q4w5e7r8t0r01", "nombre": "Repartidor de prueba",
 *                "tipo_vehiculo": "Motocicleta", "lavanderia": "Lavandería de prueba" }
 *            ]
 *          }
 *          "repartidores": los ligados a la lavandería del pedido, activos en su plaza, por nombre. Nunca uno de otra
 *          lavandería ni uno sin lavandería: a esos los asigna la administración. Sin ninguno, la lista llega vacía.
 *
 * ---------------------------------------------------------------------------------------------------------------------
 *
 *     POST /api/lavanderia/pedidos/{id_publico}/asignacion    Asigna o reasigna el pedido (repartidor-E38 a E41)
 *
 *     { "repartidor": "01jd8x6m3v2c9q4w5e7r8t0r01" }    obligatorio: el id_publico de uno de sus repartidores
 *
 *     200  { "pedido": { ...el pedido, con "repartidor.asignacion" en "ofrecido"... } }
 *          Igual que en la administración: si otro repartidor lo tenía, su oferta se retira; si ese mismo ya lo tiene,
 *          nada cambia (repartidor-E39 y E40).
 *     422  { "message": "…", "errors": { "repartidor": ["Elige un repartidor."] } }
 *          Sin repartidor. O, si no es uno de los suyos (de otra lavandería, sin lavandería, suspendido, de baja, que no
 *          existe o que no es ULID): "Ese repartidor no se puede asignar a este pedido. Elige otro de la lista.". Nada
 *          cambia.
 *     409  { "message": "El pedido ya no se puede asignar." }
 *          El pedido ya se entregó, se rechazó o se canceló. O, si el repartidor dejó de operar mientras se elegía:
 *          "Ese repartidor ya no puede recibir pedidos en esta plaza. Elige otro.". Nada cambia.
 */
class AsignacionDeLaLavanderiaController extends Controller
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
            'pedido' => PedidoDeLaLavanderiaResource::delPedido($encontrado),
            'repartidores' => $repartidores,
        ]);
    }

    public function asignar(Request $peticion, string $pedido): JsonResponse
    {
        $cuenta = $this->cuenta($peticion);
        $encontrado = $this->pedidoVisible($cuenta, $pedido);
        $repartidor = RepartidorElegido::de($peticion, $this->autorizacion->repartidoresQueAsigna($cuenta, $encontrado));

        $this->asignacion->asignar($encontrado, $repartidor, $cuenta);

        return response()->json(['pedido' => PedidoDeLaLavanderiaResource::delPedido($encontrado->fresh())]);
    }

    private function cuenta(Request $peticion): Usuario
    {
        /** @var Usuario $cuenta */
        $cuenta = $peticion->user();

        return $cuenta;
    }

    /**
     * Un pedido de la lavandería por su identificador público (Autorizacion::pedidosDeLaLavanderia()): uno ajeno, uno sin
     * pago, uno que no existe y un valor que no es ULID responden igual.
     *
     * @throws PedidoNoVisible
     */
    private function pedidoVisible(Usuario $cuenta, string $pedido): Pedido
    {
        $encontrado = Str::isUlid($pedido)
            ? $this->autorizacion->pedidosDeLaLavanderia($cuenta)->where('id_publico', Str::lower($pedido))->first()
            : null;

        return $encontrado ?? throw new PedidoNoVisible;
    }
}
