<?php

namespace App\Indicadores;

use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Escribe actividad_usuarios: el día en que una cuenta usó la aplicación con un papel (NSV-2026-001-v8.pdf:46:ANEXO D,
 * Sección D.5, "Cuántas personas distintas usaron la aplicación en un periodo"; NSV-2026-001-v8.pdf:21:ANEXO A, Sección
 * A.4.3, "usuarios activos reales"; indicadores-E07).
 *
 * Qué cuenta como usar la aplicación es la lectura provisional de DD-111, la recomendación de Claude que la DD deja
 * escrita; la DD sigue abierta: una petición a la API con la sesión de la cuenta que el componente de autorización deja
 * pasar. La llama la puerta de las rutas con sesión (App\Http\Middleware\Autorizar), con el papel que dejó pasar la
 * petición, así que ninguna ruta con sesión se queda sin contar y una cuenta bloqueada no cuenta.
 *
 * - Una fila por cuenta, papel y día: el día es el de la zona horaria de referencia de lo que no tiene plaza
 *   (app.zona_horaria_sin_plaza; indicadores-E24), como el hoy del panel.
 * - No escribe en cada petición: la primera del día deja una marca en la caché, y las siguientes la encuentran y no tocan
 *   la tabla. La marca se deja después de escribir, así que una escritura que falla se intenta en la siguiente petición.
 * - Es idempotente: si la marca se pierde (la caché se vació o dos peticiones llegaron a la vez), la segunda escritura
 *   choca con la llave primaria y se ignora.
 */
final class RegistroDeActividad
{
    /** Cuánto dura la marca de la caché: un día basta, porque la llave ya lleva la fecha. */
    private const DURACION_DE_LA_MARCA = 86400;

    public function registrar(Usuario $cuenta, string $papel): void
    {
        $fecha = Rango::hoy()->toDateString();
        $marca = "actividad_usuarios:{$cuenta->getKey()}:{$papel}:{$fecha}";

        if (Cache::has($marca)) {
            return;
        }

        // El papel es uno de los de la cuenta: la puerta solo llama con el que dejó pasar la petición.
        $rol = $cuenta->roles->firstWhere('codigo', $papel);

        if (! $rol instanceof Rol) {
            return;
        }

        DB::table('actividad_usuarios')->insertOrIgnore([
            'id_usuarios' => $cuenta->getKey(),
            'id_roles' => $rol->getKey(),
            'fecha' => $fecha,
        ]);

        Cache::put($marca, true, self::DURACION_DE_LA_MARCA);
    }
}
