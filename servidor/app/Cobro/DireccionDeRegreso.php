<?php

namespace App\Cobro;

use App\Models\Pago;

/**
 * La dirección de regreso a la app desde el checkout, con el resultado y el cobro (openspec/changes/pago/design.md,
 * "Contrato de la API"; adenda del 2026-11-22 de ADR-0010, que sigue en ADR-0024). Sale de PASARELA_REGRESO, el esquema
 * de la app de la configuración, nunca del código (CLAUDE.md §5):
 *
 *     <regreso>?resultado=exito&pago=<id_publico del cobro>
 *     <regreso>?resultado=error&pago=<id_publico del cobro>
 *
 * La usan la página de checkout de desarrollo y la página de regreso del servidor, /pasarela/regreso, que es a la que
 * regresa el checkout de Stripe: Stripe pide páginas web como direcciones de éxito y de cancelación, y la página lleva
 * al esquema de la app (ADR-0024). Regresar por ella no confirma ningún pago: la app consulta el cobro (pago-E07 y
 * pago-E08).
 */
final class DireccionDeRegreso
{
    /** Los resultados con que se regresa: el pago se hizo, o la persona salió sin pagar o el intento falló. */
    public const RESULTADOS = ['exito', 'error'];

    public function exito(Pago $cobro): ?string
    {
        return $this->haciaLaApp('exito', $cobro->id_publico);
    }

    public function error(Pago $cobro): ?string
    {
        return $this->haciaLaApp('error', $cobro->id_publico);
    }

    /**
     * La dirección de la app con ese resultado y ese cobro, o null si el entorno no tiene PASARELA_REGRESO.
     */
    public function haciaLaApp(string $resultado, string $idPublicoDelCobro): ?string
    {
        $regreso = (string) config('pasarela.regreso');

        if ($regreso === '') {
            return null;
        }

        $separador = str_contains($regreso, '?') ? '&' : '?';

        return $regreso.$separador.http_build_query(['resultado' => $resultado, 'pago' => $idPublicoDelCobro]);
    }

    /**
     * La página del servidor a la que regresa el checkout de la pasarela con ese resultado, absoluta, en APP_URL. Ella
     * lleva a la app (App\Http\Controllers\RegresoDelCheckoutController).
     */
    public function paginaDelServidor(string $resultado, Pago $cobro): string
    {
        return route('pasarela.regreso', ['resultado' => $resultado, 'pago' => $cobro->id_publico]);
    }
}
