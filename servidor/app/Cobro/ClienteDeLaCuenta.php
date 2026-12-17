<?php

namespace App\Cobro;

use App\Models\ClientePasarela;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;

/**
 * El cliente que la pasarela tiene de cada cuenta, uno por cuenta y pasarela (clientes_pasarela; perfil-usuario-E07;
 * adenda del 2026-12-15 de ADR-0024, la de los métodos de pago). Se crea la primera vez que la cuenta paga o guarda una
 * tarjeta, y después es siempre el mismo:
 *
 * - bloquea la fila de la cuenta mientras decide, así que dos peticiones a la vez no crean dos;
 * - la pasarela lo crea con una llave de idempotencia de la cuenta, así que si la fila no alcanzó a guardarse, pedirlo
 *   otra vez devuelve el mismo;
 * - la base no admite dos por cuenta y pasarela.
 *
 * Solo guarda la referencia que da la pasarela, nunca una tarjeta (NSV-2026-001-v8.pdf:20:ANEXO A, Sección A.3).
 */
final class ClienteDeLaCuenta
{
    /**
     * La referencia del cliente de la cuenta en esa pasarela, o null si todavía no tiene. No le pide nada a la pasarela.
     */
    public function existente(Usuario $cuenta, Pasarela $pasarela): ?string
    {
        return ClientePasarela::query()
            ->where('id_usuarios', $cuenta->getKey())
            ->where('pasarela', $pasarela->codigo())
            ->value('id_pasarela_cliente');
    }

    /**
     * La referencia del cliente de la cuenta en esa pasarela; si no tiene, la pasarela lo crea y se guarda.
     *
     * @throws PasarelaNoDisponible si hay que crearlo y la pasarela no responde
     */
    public function obtener(Usuario $cuenta, Pasarela $pasarela): string
    {
        return DB::transaction(function () use ($cuenta, $pasarela): string {
            Usuario::query()->whereKey($cuenta->getKey())->lockForUpdate()->first();

            $existente = $this->existente($cuenta, $pasarela);

            if ($existente !== null) {
                return $existente;
            }

            $cliente = $pasarela->crearCliente($cuenta);

            ClientePasarela::create([
                'id_usuarios' => $cuenta->getKey(),
                'pasarela' => $pasarela->codigo(),
                'id_pasarela_cliente' => $cliente,
            ]);

            return $cliente;
        });
    }
}
