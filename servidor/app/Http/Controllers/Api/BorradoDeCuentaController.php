<?php

namespace App\Http\Controllers\Api;

use App\Cobro\PasarelaNoDisponible;
use App\Http\Controllers\Controller;
use App\Identidad\BajaNoPermitida;
use App\Identidad\BorradoDeCuenta;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Borrar la cuenta desde el perfil (ADR-0005; openspec/changes/perfil-y-soporte/, tareas 1.5 y 3.4).
 *
 * Contrato para la app. La ruta lleva sesión y pasa por el componente de autorización:
 *
 *     Authorization: Bearer <token de la sesión>        (auth:sanctum y autorizar:usuario)
 *
 *     401  { "message": "Unauthenticated." }              sin sesión
 *     403  { "message": "Esta cuenta no tiene acceso." }  la cuenta no tiene el rol de usuario
 *
 * ---------------------------------------------------------------------------------------------------------------------
 *
 *     DELETE /api/cuenta                              Da de baja la cuenta de la sesión (perfil-usuario-E15 y E16)
 *
 *     Sin cuerpo. La confirmación previa la pide la app antes de llamar (tarea 2.6). Siempre es la cuenta de la
 *     sesión: la ruta no recibe de quién.
 *
 *     204  (sin cuerpo)
 *          Los datos de la persona quedan eliminados (App\Identidad\BorradoDeCuenta; C-313) y todos sus tokens
 *          revocados, también los de sus otros teléfonos: cualquier petición con ellos responde 401. La cuenta ya no
 *          inicia sesión: con su correo y su contraseña, POST /api/sesion responde 422, "Las credenciales no son
 *          válidas.", y quien entra otra vez con ese correo, con contraseña o con Google, abre una cuenta nueva, sin
 *          nada de la anterior (perfil-usuario-E22). La app vuelve a la bienvenida.
 *
 *     409  { "message": "Tienes un pedido en curso. Podrás borrar tu cuenta cuando se entregue o se cancele.",
 *            "motivo": "baja_no_permitida" }
 *          o con el message "Tienes un pago en proceso. Podrás borrar tu cuenta cuando se acredite o cuando pase la
 *          hora de recolección de ese pedido.", o "Esta cuenta también es de socio o de administración. Su baja la
 *          hace la administración.", con el mismo motivo.
 *          No se borró nada y la sesión sigue abierta (perfil-usuario-E21 y E23). Con ese motivo, la app muestra el
 *          mensaje tal cual.
 *
 *     503  { "message": "No se pudo borrar tu cuenta por ahora. Intenta más tarde.", "motivo": "pasarela_no_disponible" }
 *          La pasarela no respondió al borrar el cliente de la cuenta. No se borró nada y la sesión sigue abierta.
 *
 * Qué pasa con los pedidos de la cuenta, y que un pedido en curso detenga la baja, es la lectura provisional de DD-156,
 * que sigue abierta.
 */
class BorradoDeCuentaController extends Controller
{
    private const SIN_PASARELA = 'No se pudo borrar tu cuenta por ahora. Intenta más tarde.';

    public function __invoke(Request $peticion, BorradoDeCuenta $borrado): Response|JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $peticion->user();

        try {
            $borrado->borrar($usuario);
        } catch (BajaNoPermitida $motivo) {
            return response()->json(['message' => $motivo->getMessage(), 'motivo' => 'baja_no_permitida'], 409);
        } catch (PasarelaNoDisponible $error) {
            // Queda en el registro con su motivo, como cuando la excepción responde sola.
            report($error);

            return response()->json(['message' => self::SIN_PASARELA, 'motivo' => 'pasarela_no_disponible'], 503);
        }

        return response()->noContent();
    }
}
