<?php

namespace App\Http\Controllers\Api;

use App\Autorizacion\Autorizacion;
use App\Cobro\CheckoutDelCobro;
use App\Cobro\EsperaDelCobro;
use App\Cobro\PagoNoVisible;
use App\Http\Controllers\Controller;
use App\Http\Requests\PedirCheckoutRequest;
use App\Http\Resources\PagoResource;
use App\Models\Pedido;
use App\Models\Usuario;
use App\Pedidos\PedidoNoVisible;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * El cobro del pedido, del lado de la app del usuario (openspec/changes/pago/). El contrato completo está en
 * openspec/changes/pago/design.md, "Contrato de la API".
 *
 * POST /api/pagos/checkout (pago-E01 y pago-E02)
 *
 *     { "pedido": "01jd8x6m3v2c9q4w5e7r8t0y1z" }
 *
 *     200  { "checkout": { "url": "https://…", "regreso": "…" }, "pago": { …el pago… } }
 *          La app abre checkout.url en la vista de navegador del sistema, dentro de la app, con checkout.regreso como
 *          dirección de regreso (adenda del 2026-11-22 de ADR-0010, que sigue en ADR-0024). Ahí la persona elige
 *          tarjeta u OXXO. El monto es el del cobro, no uno que mande la app. Pedirlo otra vez devuelve el mismo
 *          checkout mientras siga vigente, o la ficha de OXXO que espera el pago.
 *          La primera vez crea el cobro pendiente del pedido por su precio estimado, kilos por precio por kilo, sin el
 *          envío (pago-E14; C-296).
 *     401  sin sesión · 403 sin el rol de usuario
 *     404  { "message": "No existe el pedido." }: no existe, no es ULID o es de otra cuenta (ADR-0019, decisión 3)
 *     409  { "message": "…" }: "Este pedido no tiene precio estimado. Hazlo de nuevo para pagarlo." (pago-E14: un
 *          pedido creado antes de pedir los kilos), "Este pedido ya está pagado.", "Ya recibimos tu pago; en un
 *          momento se confirma tu pedido." (la pasarela ya lo cobró y falta su aviso) o "Este cobro ya no se puede
 *          pagar."
 *     422  { "message": "…", "errors": { "pedido": ["…"] } }
 *     503  { "message": "El pago no está disponible por ahora." }: sin pasarela en el entorno
 *
 * GET /api/pagos/{id_publico} (pago-E04 y pago-E08)
 *
 *     200  { "pago": { …el pago… }, "espera": null | "pago_en_camino" | "pago_en_tienda" | "sin_completar" }:
 *          lo que consulta "Procesando pago" cada 5 s, hasta 3 minutos (decisión 32). "espera", solo con el cobro
 *          pendiente y su orden, es lo que dice la pasarela de esa orden (pago-E33; App\Cobro\EsperaDelCobro): su pago va
 *          en camino y falta el aviso; la persona eligió efectivo y su ficha espera el pago en la tienda; o no completó el
 *          pago, porque cerró el checkout o venció. null si no está pendiente o la pasarela no respondió.
 *          pendiente, sigue esperando; pagado, el pedido ya está Confirmado; fallido, el intento se rechazó y se puede
 *          volver a intentar con POST /api/pagos/checkout.
 *     401  sin sesión · 403 sin el rol de usuario
 *     404  { "message": "No existe el pago." }: no existe, no es ULID o es de un pedido de otra cuenta
 *
 * Ninguna ruta de este controlador da un cobro por pagado: eso lo hace solo el aviso auténtico de la pasarela
 * (pago-E07; App\Cobro\RecepcionDeAvisos).
 */
class PagosController extends Controller
{
    public function __construct(private readonly Autorizacion $autorizacion) {}

    public function checkout(PedirCheckoutRequest $peticion, CheckoutDelCobro $checkouts): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $peticion->user();

        $pedido = $this->pedidoDeLaCuenta($usuario, $peticion->validated('pedido'));

        $checkout = $checkouts->abrir($pedido);

        return response()->json([
            'checkout' => [
                'url' => $checkout->url,
                'regreso' => config('pasarela.regreso'),
            ],
            'pago' => new PagoResource($checkout->cobro->load('pedido')),
        ]);
    }

    /**
     * Un cobro de la cuenta, por su identificador público. Solo lee: aunque la petición diga que ya pagó, no cambia nada
     * (pago-E07).
     */
    public function mostrar(Request $peticion, string $pago, EsperaDelCobro $esperas): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $peticion->user();

        $encontrado = Str::isUlid($pago)
            ? $this->autorizacion->pagosVisibles($usuario)
                ->where('id_publico', Str::lower($pago))
                ->with('pedido')
                ->first()
            : null;

        $cobro = $encontrado ?? throw new PagoNoVisible;

        return response()->json(['pago' => new PagoResource($cobro), 'espera' => $esperas->de($cobro)]);
    }

    /**
     * El pedido de la cuenta por su identificador público. Quién ve qué lo dice el componente de autorización: uno de
     * otra cuenta, uno que no existe y un valor que no es ULID responden igual.
     *
     * @throws PedidoNoVisible
     */
    private function pedidoDeLaCuenta(Usuario $usuario, string $pedido): Pedido
    {
        $encontrado = Str::isUlid($pedido)
            ? $this->autorizacion->pedidosVisibles($usuario)
                // HasUlids guarda el ULID en minúsculas.
                ->where('id_publico', Str::lower($pedido))
                ->first()
            : null;

        return $encontrado ?? throw new PedidoNoVisible;
    }
}
