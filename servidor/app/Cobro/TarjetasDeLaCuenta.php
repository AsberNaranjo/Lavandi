<?php

namespace App\Cobro;

use App\Models\Usuario;

/**
 * Los métodos de pago del perfil (NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo A #15; C-198; DD-055, lectura
 * provisional; adenda del 2026-12-15 de ADR-0024, la de los métodos de pago): las tarjetas que la cuenta guardó en la
 * pasarela que cobra en este entorno, leídas de la pasarela cada vez; quitar una; y el checkout de la pasarela para
 * guardar otra.
 *
 * Siempre de la cuenta que pide: ve y quita solo las tarjetas de su propio cliente. Una tarjeta de otra cuenta, una que no
 * existe y una que ya se quitó responden igual (App\Cobro\TarjetaNoEncontrada). El efectivo en OXXO no se guarda: es un
 * pago en tienda, cada uno con su propia referencia.
 */
final class TarjetasDeLaCuenta
{
    public function __construct(
        private readonly Pasarelas $pasarelas,
        private readonly ClienteDeLaCuenta $clientes,
    ) {}

    /**
     * Las tarjetas guardadas de la cuenta (perfil-usuario-E07). Sin cliente en la pasarela todavía, ninguna, y no se le
     * pregunta.
     *
     * @return list<TarjetaGuardada>
     *
     * @throws PasarelaNoDisponible si no hay pasarela en este entorno o no responde
     */
    public function lista(Usuario $cuenta): array
    {
        $pasarela = $this->pasarelas->configurada();
        $cliente = $this->clientes->existente($cuenta, $pasarela);

        return $cliente === null ? [] : $pasarela->tarjetasGuardadas($cliente);
    }

    /**
     * Quita esa tarjeta, si es de las que la cuenta tiene guardadas (perfil-usuario-E18 y E20).
     *
     * @throws TarjetaNoEncontrada si no es de las suyas
     * @throws PasarelaNoDisponible si no hay pasarela en este entorno o no responde
     */
    public function quitar(Usuario $cuenta, string $idTarjeta): void
    {
        $pasarela = $this->pasarelas->configurada();
        $cliente = $this->clientes->existente($cuenta, $pasarela);
        $suyas = $cliente === null ? [] : $pasarela->tarjetasGuardadas($cliente);

        if (! in_array($idTarjeta, array_map(fn (TarjetaGuardada $tarjeta): string => $tarjeta->id, $suyas), true)) {
            throw new TarjetaNoEncontrada;
        }

        $pasarela->quitarTarjeta($idTarjeta);
    }

    /**
     * La URL del checkout de la pasarela para guardar una tarjeta en el cliente de la cuenta, que se crea si no tiene
     * (perfil-usuario-E19).
     *
     * @throws PasarelaNoDisponible si no hay pasarela en este entorno o no responde
     */
    public function checkoutParaAgregar(Usuario $cuenta): string
    {
        $pasarela = $this->pasarelas->configurada();

        return $pasarela->checkoutParaGuardarTarjeta($this->clientes->obtener($cuenta, $pasarela));
    }
}
