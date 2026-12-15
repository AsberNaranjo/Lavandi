<?php

namespace App\Pedidos;

use App\Cobro\ReembolsoDelCobro;
use App\Models\EstadoPedido;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\PedidoEvento;
use App\Models\Reembolso;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * La cancelación del pedido por su dueño (estados-E28 a E30; pago-E16). La regla es la de DD-016, que respondieron
 * C-259 y C-289 (actas del 2026-12-07 y del 2026-12-13, en la rama del reporte al cliente):
 *
 * - se puede cancelar hasta 30 minutos antes de la recolección, y se reembolsa el dinero (C-259);
 * - los 30 minutos cuentan antes del inicio de la ventana de recolección elegida, pedidos.ventana_inicio (C-289);
 * - el reembolso va por la pasarela, al mismo medio de pago, no por SPEI (C-289, que revoca esa parte de C-259).
 *
 * Se cancela un pedido pagado que todavía no se recolecta: confirmado o aceptado, los dos que el usuario ve como
 * Confirmado (adenda del 2026-12-14 de ADR-0021). Pasado el límite no se cancela: es la lectura más prudente de "ya no
 * se recupera el dinero y se pierde ese servicio" (C-259), por confirmar con Arthur (estados-E32). Todo lo revisa el
 * servidor, con su hora y con el pedido bloqueado: la app solo pregunta.
 *
 * El estado, cancelado_en, el evento del historial con la cuenta del usuario y el reembolso pendiente van en una
 * transacción; ya guardados, se publica EstadoDelPedidoCambiado y se le pide el reembolso a la pasarela
 * (App\Cobro\ReembolsoDelCobro). Si la pasarela falla, el pedido sigue cancelado y el reembolso queda pendiente.
 *
 * No decide quién ve el pedido: lo recibe ya leído por App\Autorizacion\Autorizacion::pedidosVisibles().
 */
final class CancelacionDelPedido
{
    /** Los estados desde los que su dueño cancela: pagado y sin recolectar. */
    public const DESDE = [EstadoPedido::CONFIRMADO, EstadoPedido::ACEPTADO];

    /** Por qué se reembolsa, en reembolsos.motivo (C-259 y C-289). */
    public const MOTIVO_DEL_REEMBOLSO = 'Su dueño canceló el pedido antes del límite.';

    public function __construct(private readonly ReembolsoDelCobro $reembolsos) {}

    /**
     * Si el pedido se puede cancelar ahora y hasta cuándo. Espera cargado el estado del pedido.
     */
    public static function plazo(Pedido $pedido, ?CarbonImmutable $ahora = null): PlazoDeCancelacion
    {
        $limite = $pedido->ventana_inicio->subMinutes((int) config('pedidos.minutos_para_cancelar'));
        $ahora ??= CarbonImmutable::now();

        $motivo = match (true) {
            ! in_array($pedido->estado->codigo, self::DESDE, true) => PlazoDeCancelacion::ESTADO,
            // "Hasta 30 minutos antes": el límite mismo todavía se puede.
            $ahora->greaterThan($limite) => PlazoDeCancelacion::FUERA_DE_PLAZO,
            default => null,
        };

        return new PlazoDeCancelacion($limite, $motivo);
    }

    /**
     * Su dueño cancela el pedido: queda cancelado, con su evento y el reembolso de lo pagado, y se le pide a la
     * pasarela. Devuelve el pedido como quedó.
     *
     * @throws CancelacionNoPermitida si ya pasó el límite o el pedido no está en un estado que se cancele
     */
    public function cancelar(Pedido $pedido, Usuario $duenio): Pedido
    {
        [$cancelado, $reembolso] = DB::transaction(function () use ($pedido, $duenio): array {
            // Bloquea el pedido: dos toques a la vez no lo cancelan dos veces, y un botón de la lavandería no lo mueve
            // mientras tanto.
            $bloqueado = Pedido::query()->whereKey($pedido->getKey())->lockForUpdate()->with(['estado', 'plaza'])->sole();
            $plazo = self::plazo($bloqueado);

            if (! $plazo->sePuede()) {
                throw new CancelacionNoPermitida($bloqueado, $plazo);
            }

            $estado = EstadoPedido::query()->where('codigo', EstadoPedido::CANCELADO)->sole();
            // En UTC, como toda fecha que se guarda; la misma para el pedido y su evento.
            $ahora = CarbonImmutable::now()->utc();

            $bloqueado->forceFill(['id_estados_pedido' => $estado->getKey(), 'cancelado_en' => $ahora])->save();

            /** @var PedidoEvento $evento */
            $evento = $bloqueado->eventos()->create([
                'id_estados_pedido' => $estado->getKey(),
                'id_usuarios' => $duenio->getKey(),
                'ocurrido_en' => $ahora,
            ]);

            EstadoDelPedidoCambiado::dispatch($bloqueado->setRelation('estado', $estado), $evento->setRelation('estado', $estado));

            return [$bloqueado, $this->reembolsoDe($bloqueado)];
        });

        if ($reembolso !== null) {
            $this->reembolsos->enviar($reembolso);
        }

        return $cancelado->fresh();
    }

    /**
     * El reembolso pendiente de lo que se pagó del cobro. Un pedido confirmado siempre tiene su cobro pagado (pago-E19);
     * si no lo tuviera, no hay nada que reembolsar.
     */
    private function reembolsoDe(Pedido $pedido): ?Reembolso
    {
        $cobro = $pedido->cobro()->first();

        return $cobro instanceof Pago ? $this->reembolsos->registrarTodoLoPagado($cobro, self::MOTIVO_DEL_REEMBOLSO) : null;
    }
}
