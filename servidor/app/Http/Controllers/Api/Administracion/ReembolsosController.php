<?php

namespace App\Http\Controllers\Api\Administracion;

use App\Autorizacion\Autorizacion;
use App\Cobro\ReembolsoDelCobro;
use App\Http\Controllers\Controller;
use App\Http\Resources\Administracion\ReembolsoDeLaAdministracionResource;
use App\Models\Reembolso;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Los reembolsos que la administración tiene que atender, en la app (pago-E27; tarea 6.4 de
 * openspec/changes/pago/tasks.md): los que la pasarela no hizo ni está haciendo. Los mismos que la página "Reembolsos por
 * atender" del panel (App\Filament\Pages\ReembolsosPorAtender), de la misma consulta (Reembolso::porAtender(), desde
 * Autorizacion::reembolsosDelPanel()) y con las mismas operaciones (App\Cobro\ReembolsoDelCobro).
 *
 * Contrato para la app. Las rutas llevan sesión y pasan por el componente de autorización:
 *
 *     Authorization: Bearer <token de la app>        (auth:sanctum y autorizar:administracion)
 *
 *     GET /api/administracion/reembolsos            Los que esperan, del más antiguo al más nuevo
 *
 *     200  { "reembolsos": [ {
 *             "id_publico": "01jd8x6m3v2c9q4w5e7r8t0y1u",
 *             "estado": "pendiente",                 pendiente o fallido mientras espera; reembolsado ya resuelto
 *             "razon": "efectivo",                   por qué espera: efectivo (se pagó en OXXO, que la pasarela no
 *                                                    reembolsa; DD-148), sin_respuesta (la pasarela no respondió: se
 *                                                    puede reintentar) o fallido (la pasarela lo rechazó); null ya resuelto
 *             "monto": "180.00",                     en pesos, como texto
 *             "metodo": "efectivo",                  tarjeta o efectivo, con que se pagó
 *             "motivo": "La lavandería rechazó el pedido.",   por qué se reembolsa
 *             "creado_en": "2026-12-03T15:30:00Z",   cuándo se registró, en UTC
 *             "resuelto_en": null,                   cuándo se resolvió a mano, en UTC
 *             "nota": null,                          cómo se resolvió
 *             "pedido": { "id_publico": "01jd…", "folio": "7KQ2M9XA" },
 *             "plaza": { "nombre": "Durango" }
 *           } ] }
 *          Sin reembolsos que atender, la lista llega vacía. Sin paginación: son los que esperan, no el historial.
 *
 *     POST /api/administracion/reembolsos/{id_publico}/resolucion   Lo resuelve a mano (pago-E27)
 *
 *     { "nota": "Transferencia SPEI del 15 de diciembre, folio 123." }   obligatoria, hasta 1000 caracteres
 *
 *     200  { "reembolso": { ...como en la lista, con "estado": "reembolsado", "razon": null, "resuelto_en" y "nota" } }
 *          El dinero se devolvió por otro medio: el reembolso queda reembolsado, con la hora, la cuenta y la nota, y el
 *          usuario ve su devolución hecha.
 *     422  { "message": "Escribe cómo se devolvió el dinero.", "errors": { "nota": ["Escribe cómo se devolvió el dinero."] } }
 *     409  { "message": "Este reembolso ya no está por atender." }
 *          La pasarela ya lo hizo o lo está haciendo, o alguien más ya lo resolvió. No cambia.
 *
 *     POST /api/administracion/reembolsos/{id_publico}/reintento    Se lo vuelve a pedir a la pasarela (pago-E26)
 *
 *     Sin cuerpo. Va con la misma llave de idempotencia: si la pasarela ya lo había hecho, devuelve el mismo.
 *     200  { "reembolso": { ...como en la lista... } }
 *          Como quedó: reembolsado o pendiente con la pasarela, ya fuera de la lista; o igual, con "razon"
 *          "sin_respuesta", si la pasarela sigue sin responder.
 *     409  { "message": "Este reembolso no se puede reintentar en la pasarela." }
 *          No se quedó sin respuesta: es efectivo, la pasarela lo rechazó, ya se hizo o ya se resolvió.
 *
 *     En las dos, un reembolso que no existe o un valor que no es ULID:
 *     404  { "message": "No existe el reembolso." }
 *
 *     401  { "message": "Unauthenticated." }              sin sesión
 *     403  { "message": "Esta cuenta no tiene acceso." }  la cuenta no es de administración
 */
class ReembolsosController extends Controller
{
    /** El largo máximo de la nota con que se resuelve un reembolso. */
    public const NOTA_MAXIMA = 1000;

    public const SIN_NOTA = 'Escribe cómo se devolvió el dinero.';

    public function __construct(
        private readonly Autorizacion $autorizacion,
        private readonly ReembolsoDelCobro $reembolsos,
    ) {}

    public function lista(Request $peticion): JsonResponse
    {
        $reembolsos = $this->autorizacion->reembolsosDelPanel($this->cuenta($peticion))
            ->porAtender()
            ->with(['pago.pedido', 'plaza'])
            ->orderBy('reembolsos.created_at')
            ->orderBy('reembolsos.id_reembolsos')
            ->get();

        return response()->json(['reembolsos' => ReembolsoDeLaAdministracionResource::collection($reembolsos)]);
    }

    public function resolver(Request $peticion, string $reembolso): JsonResponse
    {
        $cuenta = $this->cuenta($peticion);
        $encontrado = $this->reembolsoVisible($cuenta, $reembolso);
        $datos = $peticion->validate(
            ['nota' => ['required', 'string', 'max:'.self::NOTA_MAXIMA]],
            [
                'nota.required' => self::SIN_NOTA,
                'nota.string' => self::SIN_NOTA,
                'nota.max' => 'La nota no puede pasar de :max caracteres.',
            ],
        );

        return $this->respuesta($this->reembolsos->resolver($encontrado, $cuenta, $datos['nota']));
    }

    public function reintentar(Request $peticion, string $reembolso): JsonResponse
    {
        return $this->respuesta($this->reembolsos->reintentar($this->reembolsoVisible($this->cuenta($peticion), $reembolso)));
    }

    private function cuenta(Request $peticion): Usuario
    {
        /** @var Usuario $cuenta */
        $cuenta = $peticion->user();

        return $cuenta;
    }

    /**
     * Un reembolso por su identificador público, de los que ve la cuenta. Uno que no existe y un valor que no es ULID
     * responden el mismo 404, sin ningún dato (ADR-0019, decisión 3).
     */
    private function reembolsoVisible(Usuario $cuenta, string $reembolso): Reembolso
    {
        $encontrado = Str::isUlid($reembolso)
            ? $this->autorizacion->reembolsosDelPanel($cuenta)
                // HasUlids guarda el ULID en minúsculas.
                ->where('reembolsos.id_publico', Str::lower($reembolso))
                ->first()
            : null;

        abort_if($encontrado === null, 404, 'No existe el reembolso.');

        return $encontrado;
    }

    private function respuesta(Reembolso $reembolso): JsonResponse
    {
        return response()->json([
            'reembolso' => new ReembolsoDeLaAdministracionResource($reembolso->fresh(['pago.pedido', 'plaza'])),
        ]);
    }
}
