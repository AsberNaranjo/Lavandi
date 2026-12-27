<?php

namespace App\Cobro;

use App\Models\Pago;
use App\Models\Pedido;
use App\Pedidos\PagoPendiente;
use Illuminate\Support\Facades\DB;

/**
 * El checkout del cobro de un pedido (pago-E01; ADR-0024): crea en la pasarela la orden por el monto del cobro, el que
 * guarda servidor/ y nunca uno que mande la app, y la liga al cobro por su id_pasarela_orden. Si el cobro ya tiene un
 * checkout vigente en la pasarela configurada, o una ficha de efectivo que espera el pago, devuelve ese mismo en lugar
 * de crear otro; si la pasarela ya cobró su orden y falta el aviso, no crea otro y responde 409
 * (auditoria-ub-mode-2026-12-09.md, hallazgo I1).
 *
 * Abrir el checkout no da nada por pagado: el cobro sigue pendiente hasta el aviso auténtico de la pasarela (pago-E07).
 * Un cobro fallido, cuyo último intento se rechazó, se reabre: vuelve a pendiente, con el mismo checkout si sigue
 * vigente, para volver a intentar el pago del mismo cobro (pago-E04).
 *
 * El primer checkout del pedido crea su cobro (pago-E14): cuando la persona pide pagar, después de aceptar el resumen y
 * antes de la recolección (C-188, C-197), por el precio estimado del pedido, kilos por precio por kilo, sin el envío
 * (C-296; pedidos.monto_estimado, que guardó App\Pedidos\CreacionDePedido). Un pedido sin precio estimado, como uno
 * creado antes de pedir los kilos, no se cobra.
 *
 * La orden nueva es del cliente de la pasarela de la cuenta, que se crea la primera vez (App\Cobro\ClienteDeLaCuenta;
 * adenda del 2026-12-15 de ADR-0024, la de los métodos de pago).
 *
 * Bloquea el pedido y su cobro mientras decide, así que dos peticiones a la vez del mismo pedido no crean dos cobros ni
 * dos órdenes. Quién puede pedirlo lo decide antes el componente de autorización: aquí llega el pedido de la cuenta.
 */
final class CheckoutDelCobro
{
    public function __construct(
        private readonly Pasarelas $pasarelas,
        private readonly ClienteDeLaCuenta $clientes,
    ) {}

    /**
     * @throws CobroQueNoSePaga si el pedido no tiene precio estimado, ya está pagado, la pasarela ya lo cobró o ya no se
     *                          puede pagar
     * @throws PasarelaNoDisponible si no hay pasarela en este entorno, le falta su llave o no responde
     */
    public function abrir(Pedido $pedido): Checkout
    {
        return DB::transaction(function () use ($pedido): Checkout {
            $bloqueado = Pedido::query()->whereKey($pedido->getKey())->lockForUpdate()->with('estado')->sole();

            $cobro = Pago::query()
                ->where('id_pedidos', $bloqueado->getKey())
                ->where('tipo', Pago::COBRO)
                ->lockForUpdate()
                ->first();

            if ($cobro === null) {
                $this->revisarQueSeCobra($bloqueado);
            } else {
                $this->revisar($cobro);
                $this->revisarLaHora($bloqueado);
            }

            $pasarela = $this->pasarelas->configurada();
            $cobro ??= $this->cobroNuevo($bloqueado, $pasarela);
            $url = $this->checkoutVigente($pasarela, $cobro);

            if ($url === null) {
                // La orden es del cliente de la pasarela de la cuenta: su checkout le muestra sus tarjetas guardadas y le
                // ofrece guardar la que escriba (perfil-usuario-E07; pago-E06).
                $orden = $pasarela->crearOrden($cobro, $this->clientes->obtener($bloqueado->usuario, $pasarela));
                $cobro->forceFill(['pasarela' => $pasarela->codigo(), 'id_pasarela_orden' => $orden->id]);
                $url = $orden->urlDelCheckout;
            }

            // Un intento nuevo después de un rechazo.
            $cobro->forceFill(['estado' => Pago::PENDIENTE])->save();

            return new Checkout($cobro, $url);
        });
    }

    /**
     * Un pedido sin cobro se cobra si espera su pago y se puede pagar: con su precio estimado y antes de que empiece su
     * ventana de recolección (App\Pedidos\PagoPendiente; pago-E14 y pago-E31).
     *
     * @throws CobroQueNoSePaga
     */
    private function revisarQueSeCobra(Pedido $pedido): void
    {
        $pendiente = PagoPendiente::de($pedido) ?? throw CobroQueNoSePaga::yaNoSePaga();

        match ($pendiente->motivo) {
            PagoPendiente::SIN_PRECIO_ESTIMADO => throw CobroQueNoSePaga::sinPrecioEstimado(),
            PagoPendiente::HORA_PASADA => throw CobroQueNoSePaga::horaPasada(),
            default => null,
        };
    }

    /**
     * Un cobro que ya existe no abre otro checkout si su pedido sigue por pagar y su ventana de recolección ya empezó
     * (pago-E31): no se paga una recolección cuya hora pasó.
     *
     * @throws CobroQueNoSePaga
     */
    private function revisarLaHora(Pedido $pedido): void
    {
        if (PagoPendiente::de($pedido) !== null && ! $pedido->ventana_inicio->isFuture()) {
            throw CobroQueNoSePaga::horaPasada();
        }
    }

    /**
     * El cobro pendiente del pedido por su precio estimado, en la pasarela que cobra en este entorno. El método es
     * provisional: la persona elige tarjeta u OXXO en el checkout, y el aviso de la pasarela dice con cuál pagó
     * (pago-E11). La plaza la toma de su pedido.
     */
    private function cobroNuevo(Pedido $pedido, Pasarela $pasarela): Pago
    {
        return Pago::create([
            'id_pedidos' => $pedido->getKey(),
            'tipo' => Pago::COBRO,
            'metodo' => Pago::TARJETA,
            'pasarela' => $pasarela->codigo(),
            'monto' => $pedido->monto_estimado,
            'estado' => Pago::PENDIENTE,
        ])->fresh();
    }

    /**
     * @throws CobroQueNoSePaga
     */
    private function revisar(Pago $cobro): void
    {
        if ($cobro->estado === Pago::PAGADO) {
            throw CobroQueNoSePaga::yaPagado();
        }

        if (! in_array($cobro->estado, [Pago::PENDIENTE, Pago::FALLIDO], true)) {
            throw CobroQueNoSePaga::yaNoSePaga();
        }
    }

    /**
     * La URL del checkout que el cobro ya tiene, si sigue vigente en la pasarela que cobra en este entorno.
     */
    private function checkoutVigente(Pasarela $pasarela, Pago $cobro): ?string
    {
        if ($cobro->id_pasarela_orden === null || $cobro->pasarela !== $pasarela->codigo()) {
            return null;
        }

        return $pasarela->checkoutVigente($cobro->id_pasarela_orden);
    }
}
