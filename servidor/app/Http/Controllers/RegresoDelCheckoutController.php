<?php

namespace App\Http\Controllers;

use App\Cobro\DireccionDeRegreso;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * La página a la que regresa el checkout de la pasarela, que lleva a la persona de vuelta a la app (ADR-0024;
 * openspec/changes/pago/design.md, "El regreso desde el checkout"). Stripe pide que sus direcciones de éxito y de
 * cancelación sean páginas web y que el esquema de la app vaya detrás de una página (grado E, SIN VERIFICAR:
 * docs.stripe.com/mobile/digital-goods/checkout, consultada el 2026-12-12).
 *
 *     GET /pasarela/regreso?resultado=exito|error&pago=<id_publico del cobro>
 *     GET /pasarela/regreso?resultado=exito|error&tarjeta=nueva      del checkout para guardar una tarjeta
 *                                                                   (perfil-usuario-E19)
 *
 *     302  a <PASARELA_REGRESO>?resultado=…&pago=… (o &tarjeta=nueva): la vista de navegador de la app la reconoce y se
 *          cierra
 *     200  sin PASARELA_REGRESO, una página que pide volver a la app
 *     404  un resultado, un cobro o una tarjeta que no tienen la forma esperada: no se redirige a ningún otro lado
 *
 * No lleva sesión: la abre el navegador del checkout. No lee ni cambia ningún cobro ni ninguna tarjeta, así que regresar
 * no confirma nada (pago-E07): la app consulta el cobro (pago-E08) o vuelve a pedir sus tarjetas. La declara pública
 * App\Autorizacion\Autorizacion::rutasSinSesion().
 */
class RegresoDelCheckoutController extends Controller
{
    public function __invoke(Request $peticion, DireccionDeRegreso $regreso): RedirectResponse|Response
    {
        $resultado = $peticion->query('resultado');
        $cobro = $peticion->query('pago');
        $deLaTarjeta = $cobro === null && $peticion->query('tarjeta') === DireccionDeRegreso::TARJETA_NUEVA;

        if (! in_array($resultado, DireccionDeRegreso::RESULTADOS, true)
            || (! $deLaTarjeta && (! is_string($cobro) || ! Str::isUlid($cobro)))) {
            abort(404);
        }

        $direccion = $deLaTarjeta
            ? $regreso->haciaLaAppDeLaTarjeta($resultado)
            : $regreso->haciaLaApp($resultado, Str::lower($cobro));

        if ($direccion !== null) {
            return redirect()->away($direccion);
        }

        return response()->view('pasarela.regreso');
    }
}
