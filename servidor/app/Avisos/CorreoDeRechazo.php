<?php

namespace App\Avisos;

use App\Models\Pago;
use App\Models\Pedido;
use App\Models\PedidoEvento;
use App\Models\Reembolso;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * El correo a su dueño cuando la lavandería rechaza el pedido (avisos-E23): el folio, la lavandería, el motivo que
 * escribió y la devolución de su pago (pago-E25, lectura provisional de DD-103). Si pagó con tarjeta, se le devuelve a
 * esa tarjeta; si pagó en efectivo en OXXO, que la pasarela no reembolsa, la devolución la hace soporte (pago-E24;
 * DD-148). No promete plazos: cuánto tarda en verse la devolución no lo dice la plataforma.
 *
 * Como el de confirmación (App\Avisos\CorreoDeConfirmacion): va en cola, se reintenta con espera creciente, el nombre del
 * producto sale de APP_NAME y el remitente de MAIL_FROM_ADDRESS. Sin transporte de correo, queda en la bitácora
 * (ADR-0014). El motivo lo escribió la lavandería: en el HTML va escapado. Los textos son propuesta de EL PRESTADOR
 * hasta que Nadir los apruebe (DD-106).
 */
class CorreoDeRechazo extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    /** Los intentos de envío antes de dejarlo en failed_jobs. */
    public int $tries = 5;

    /**
     * La espera, en segundos, antes de cada reintento.
     *
     * @var list<int>
     */
    public array $backoff = [60, 300, 900, 3600];

    /**
     * @param  PedidoEvento  $rechazo  El evento del rechazo, con el motivo de la lavandería.
     */
    public function __construct(
        public readonly Pedido $pedido,
        public readonly PedidoEvento $rechazo,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: config('app.name').": la lavandería no pudo tomar tu pedido {$this->pedido->folio}",
        );
    }

    public function content(): Content
    {
        $pedido = $this->pedido->loadMissing(['lavanderia', 'cobro.reembolsos']);

        return new Content(
            view: 'correo.rechazo',
            text: 'correo.rechazo-texto',
            with: [
                'producto' => (string) config('app.name'),
                'folio' => $pedido->folio,
                'lavanderia' => $pedido->lavanderia->nombre,
                'motivo' => $this->rechazo->motivo,
                'devolucion' => self::devolucion($pedido->cobro),
            ],
        );
    }

    /**
     * Cómo se le devuelve el pago, en palabras de quien manda su ropa a lavar, con el monto del reembolso; null si no hay
     * reembolso, como un pedido sin cobro pagado.
     */
    private static function devolucion(?Pago $cobro): ?string
    {
        /** @var Reembolso|null $reembolso */
        $reembolso = $cobro?->reembolsos->sortByDesc('id_reembolsos')->first();

        if ($cobro === null || $reembolso === null) {
            return null;
        }

        return $cobro->metodo === Pago::EFECTIVO
            ? "Pagaste en efectivo en OXXO, así que la devolución de \${$reembolso->monto} no es automática: la hace soporte. Si tienes dudas, escríbenos desde Ayuda en la app."
            : "Te devolvemos \${$reembolso->monto} a la tarjeta con que pagaste.";
    }
}
