<?php

namespace App\Http\Controllers\Desarrollo;

use App\Cobro\DireccionDeRegreso;
use App\Cobro\PasarelaSimulada;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * La página de desarrollo para guardar una tarjeta de prueba en la pasarela simulada: hace lo que el checkout de Stripe
 * en modo setup (perfil-usuario-E19; adenda del 2026-12-15 de ADR-0024, la de los métodos de pago). Sirve para probar
 * "Métodos de pago" del perfil en local sin ninguna pasarela real. No es una pantalla del producto: sus rutas solo se
 * registran en local y en las pruebas (routes/web.php).
 *
 *     GET  /desarrollo/pasarela/tarjeta/{cliente}   las tarjetas del cliente, con Guardar y Cancelar
 *     POST /desarrollo/pasarela/tarjeta/{cliente}   resultado=guardar|cancelar
 *
 * Guardar pone en el cliente una tarjeta de prueba (Visa terminación 4242). Después regresa a la app por su dirección de
 * regreso con tarjeta=nueva (App\Cobro\DireccionDeRegreso). Un cliente que la pasarela simulada no tiene, 404.
 */
class TarjetaDeDesarrolloController extends Controller
{
    /** Lo que se puede hacer en la página. */
    private const RESULTADOS = ['guardar', 'cancelar'];

    public function mostrar(string $cliente, PasarelaSimulada $simulada): Response
    {
        abort_unless($simulada->esSuCliente($cliente), 404);

        return response()->view('desarrollo.tarjeta', ['cliente' => $cliente, 'tarjetas' => $simulada->tarjetasGuardadas($cliente)]);
    }

    public function resultado(
        Request $peticion,
        string $cliente,
        PasarelaSimulada $simulada,
        DireccionDeRegreso $regreso,
    ): RedirectResponse|Response {
        abort_unless($simulada->esSuCliente($cliente), 404);

        $guardar = $peticion->validate(['resultado' => ['required', Rule::in(self::RESULTADOS)]])['resultado'] === 'guardar';

        if ($guardar) {
            $simulada->guardarTarjeta($cliente);
        }

        $direccion = $regreso->haciaLaAppDeLaTarjeta($guardar ? 'exito' : 'error');

        if ($direccion !== null) {
            return redirect()->away($direccion);
        }

        return response()->view('desarrollo.tarjeta-lista', ['guardada' => $guardar]);
    }
}
