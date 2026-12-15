<?php

namespace App\Cobro;

/**
 * Un aviso de la pasarela ya traducido a un evento sin proveedor (openspec/changes/pago/design.md, decisión 2): su
 * identificador en la pasarela, su tipo (aprobado, rechazado, vencido u otro, las constantes de EventoPasarela), la
 * orden a la que se refiere, si es de una, y su contenido tal como llegó.
 *
 * Trae además, si la pasarela los dice (ADR-0024):
 * - el cobro que la plataforma le pidió guardar con la orden, su id_publico: con él se encuentra el cobro cuando la
 *   orden del aviso ya no es la suya o el aviso no trae orden (auditoria-ub-mode-2026-12-09.md, hallazgo I1);
 * - el monto que cobró, en pesos con dos decimales, para compararlo con el del cobro (hallazgo L3);
 * - el método con que se pagó, tarjeta o efectivo (las constantes de Pago), porque la persona lo elige en el checkout;
 * - en un aviso de reembolso (EventoPasarela::REEMBOLSO; refund.updated en Stripe), cómo quedó ese reembolso en la
 *   pasarela, con su referencia y su estado, y el reembolso que la plataforma le pidió guardar en su metadata, su llave:
 *   con ellos el reembolso se pone al día aunque la respuesta a la petición se haya perdido (hallazgo I11).
 */
final readonly class AvisoDePasarela
{
    /**
     * @param  string  $tipo  EventoPasarela::APROBADO, RECHAZADO, VENCIDO u OTRO
     * @param  array<array-key, mixed>  $contenido
     * @param  string|null  $metodo  Pago::TARJETA, Pago::EFECTIVO o null si la pasarela no lo dice
     * @param  ReembolsoDePasarela|null  $reembolso  cómo quedó el reembolso, en un aviso de reembolso
     * @param  string|null  $idReembolso  la llave del reembolso en la plataforma, de la metadata del aviso de reembolso
     */
    public function __construct(
        public string $idEvento,
        public string $tipo,
        public ?string $idOrden,
        public array $contenido,
        public ?string $idPago = null,
        public ?string $monto = null,
        public ?string $metodo = null,
        public ?ReembolsoDePasarela $reembolso = null,
        public ?string $idReembolso = null,
    ) {}

    public function esDe(string $tipo): bool
    {
        return $this->tipo === $tipo;
    }
}
