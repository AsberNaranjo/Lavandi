<?php

namespace App\Cobro;

use App\Models\Reembolso;

/**
 * Lo que respondió la pasarela al pedirle un reembolso, sin proveedor: la referencia del reembolso, que se guarda en
 * reembolsos.id_pasarela_reembolso, y el estado en que quedó, con los valores de reembolsos.estado (pago-E16):
 *
 * - reembolsado: la pasarela ya lo hizo;
 * - pendiente: la pasarela lo recibió y todavía lo procesa;
 * - fallido: la pasarela lo rechazó.
 *
 * No lleva ningún dato de tarjeta.
 */
final readonly class ReembolsoDePasarela
{
    /**
     * @param  string  $estado  Reembolso::REEMBOLSADO, Reembolso::PENDIENTE o Reembolso::FALLIDO
     */
    public function __construct(
        public string $id,
        public string $estado,
    ) {}

    public function yaSeHizo(): bool
    {
        return $this->estado === Reembolso::REEMBOLSADO;
    }
}
