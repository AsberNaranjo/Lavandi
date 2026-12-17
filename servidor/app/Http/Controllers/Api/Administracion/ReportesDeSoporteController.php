<?php

namespace App\Http\Controllers\Api\Administracion;

use App\Autorizacion\Autorizacion;
use App\Http\Controllers\Controller;
use App\Http\Resources\Administracion\ReporteDeSoporteDeLaAdministracionResource;
use App\Models\ReporteSoporte;
use App\Models\Usuario;
use App\Soporte\AtencionDeReporte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Los reportes del formulario de Soporte, en la administración de la app (NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3,
 * Módulo A #16, "formulario de reporte"; hallazgo M13 de la auditoría del 2026-12-07): la lista con el filtro por
 * estado, la ficha de cada reporte y "Marcar como atendido".
 *
 * Es la lectura provisional de DD-108, que sigue abierta: el reporte le llega a la administración. Cómo se le responde a
 * la persona no lo dice todavía la DD; la ficha da su correo y su teléfono. No valida ni calcula por su cuenta: los
 * reportes salen de Autorizacion::reportesDeSoporteDelPanel(), quién atiende cuál de puedeAtenderElReporte(), y la
 * atención de App\Soporte\AtencionDeReporte, las mismas piezas del panel (ADR-0022, decisión 9).
 *
 * Contrato para la app. Todas las rutas llevan el token de administración y pasan por el componente de autorización:
 *
 *     Authorization: Bearer <token de administración>     (auth:sanctum y autorizar:administracion)
 *
 *     401  { "message": "Unauthenticated." }              sin sesión, o con el token vencido o revocado
 *     403  { "message": "Esta cuenta no tiene acceso." }  la cuenta no es de administración, o su token no lleva la
 *                                                         habilidad administracion (administracion-app-E06 y E07)
 *     404  { "message": "No existe el reporte." }         el reporte no existe o el valor no es un ULID: responden igual
 *                                                         y sin ningún dato (ADR-0019, decisión 3)
 *
 * El reporte, igual en la lista y en la ficha:
 *
 *     {
 *       "id_publico": "01jd8x6m3v2c9q4w5e7r8t0y1z",   el ULID del reporte
 *       "descripcion": "La camisa azul llegó con una mancha.",   lo que escribió la persona, completo
 *       "estado": "recibido" | "atendido",
 *       "recibido_en": "2026-12-03T18:30:00Z",        cuándo llegó, en UTC
 *       "atendido_en": "2026-12-04T15:00:00Z" | null, cuándo se atendió, en UTC; null si no se ha atendido
 *       "usuario": {                                  quien lo mandó, también si después borró su cuenta
 *         "id_publico": "01jd8x6m3v2c9q4w5e7r8t0y1z",
 *         "correo": "persona@ejemplo.com",
 *         "nombre": "Ana" | null,
 *         "telefono": "6181234567" | null
 *       },
 *       "pedido": {                                   el pedido que eligió; null si no eligió ninguno
 *         "id_publico": "01jd8x6m3v2c9q4w5e7r8t0y1z",
 *         "folio": "7KQ2M9XA" | null                  null si el pedido no se pagó: todavía no tiene folio
 *       } | null,
 *       "plaza": "Plaza de prueba" | null             null si la cuenta no tenía de dónde tomarla (perfil-usuario-E17)
 *     }
 *
 * ---------------------------------------------------------------------------------------------------------------------
 *
 *     GET /api/administracion/reportes-de-soporte              La lista, del más reciente al más antiguo
 *
 *     ?estado=recibido   opcional: recibido (sin atender) o atendido; sin él, o con otro valor, todos
 *     ?pagina=2          opcional: la página, de 1 en adelante; si no es un número, la primera
 *
 *     200  {
 *            "reportes": [ { ...el reporte... } ],     vacía si no hay o si la página ya no tiene reportes
 *            "pagina": { "actual": 1, "ultima": 1, "por_pagina": 25, "total": 3 },
 *            "estado": "recibido" | null               el filtro que se aplicó; null sin filtro
 *          }
 *
 * ---------------------------------------------------------------------------------------------------------------------
 *
 *     GET /api/administracion/reportes-de-soporte/{id_publico}           La ficha del reporte
 *
 *     200  { "reporte": { ...el reporte... } }
 *     404  Como en todas las rutas.
 *
 * ---------------------------------------------------------------------------------------------------------------------
 *
 *     POST /api/administracion/reportes-de-soporte/{id_publico}/atencion  Lo marca atendido
 *
 *     Sin cuerpo.
 *
 *     200  { "reporte": { ...el reporte, con "estado" en "atendido" y su "atendido_en"... } }
 *          Guarda la hora de ahora. No le responde nada a la persona. Uno ya atendido se queda como está, con su hora.
 *     404  Como en todas las rutas. Nada cambia.
 */
class ReportesDeSoporteController extends Controller
{
    /** Cuántos reportes trae cada página de la lista. */
    public const POR_PAGINA = 25;

    /** Los estados por los que se filtra la lista. */
    private const ESTADOS = [ReporteSoporte::RECIBIDO, ReporteSoporte::ATENDIDO];

    public function __construct(private readonly Autorizacion $autorizacion) {}

    public function lista(Request $peticion): JsonResponse
    {
        $consulta = $this->autorizacion->reportesDeSoporteDelPanel($this->cuenta($peticion))->with(['usuario', 'pedido', 'plaza']);
        $estado = $peticion->query('estado');
        $estado = in_array($estado, self::ESTADOS, true) ? $estado : null;

        if ($estado !== null) {
            $consulta->where('estado', $estado);
        }

        $pagina = $consulta
            ->orderByDesc('created_at')
            ->orderByDesc('id_reportes_soporte')
            ->paginate(self::POR_PAGINA, pageName: 'pagina');

        return response()->json([
            'reportes' => ReporteDeSoporteDeLaAdministracionResource::collection($pagina->getCollection())->resolve($peticion),
            'pagina' => [
                'actual' => $pagina->currentPage(),
                'ultima' => $pagina->lastPage(),
                'por_pagina' => $pagina->perPage(),
                'total' => $pagina->total(),
            ],
            'estado' => $estado,
        ]);
    }

    public function mostrar(Request $peticion, string $reporte): JsonResponse
    {
        return $this->ficha($this->reporteVisible($this->cuenta($peticion), $reporte));
    }

    public function atender(Request $peticion, AtencionDeReporte $atencion, string $reporte): JsonResponse
    {
        $cuenta = $this->cuenta($peticion);
        $encontrado = $this->reporteVisible($cuenta, $reporte);

        // Hoy puedeAtenderElReporte() consulta lo mismo que reportesDeSoporteDelPanel(), así que este 403 no se alcanza:
        // si algún día se separan, la regla nueva necesita su prueba.
        abort_unless($this->autorizacion->puedeAtenderElReporte($cuenta, $encontrado), 403, 'Esta cuenta no tiene acceso.');

        return $this->ficha($atencion->atender($encontrado));
    }

    private function cuenta(Request $peticion): Usuario
    {
        /** @var Usuario $cuenta */
        $cuenta = $peticion->user();

        return $cuenta;
    }

    /**
     * Un reporte por su identificador público, de los que la cuenta ve. Uno que no existe y un valor que no es ULID
     * responden el mismo 404, sin ningún dato (ADR-0019, decisión 3).
     */
    private function reporteVisible(Usuario $cuenta, string $reporte): ReporteSoporte
    {
        $encontrado = Str::isUlid($reporte)
            ? $this->autorizacion->reportesDeSoporteDelPanel($cuenta)
                // HasUlids guarda el ULID en minúsculas.
                ->where('id_publico', Str::lower($reporte))
                ->first()
            : null;

        abort_if($encontrado === null, 404, 'No existe el reporte.');

        return $encontrado;
    }

    private function ficha(ReporteSoporte $reporte): JsonResponse
    {
        $reporte->loadMissing(['usuario', 'pedido', 'plaza']);

        return response()->json(['reporte' => new ReporteDeSoporteDeLaAdministracionResource($reporte)]);
    }
}
