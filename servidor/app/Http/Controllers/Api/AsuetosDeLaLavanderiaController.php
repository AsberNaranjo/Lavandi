<?php

namespace App\Http\Controllers\Api;

use App\Agenda\CalendarioDeAsuetos;
use App\Autorizacion\Autorizacion;
use App\Http\Controllers\Controller;
use App\Models\EstadoPedido;
use App\Models\Lavanderia;
use App\Models\Pedido;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Los días de asueto de la lavandería del socio: un día de asueto aparece cerrada por omisión, y decide con
 * anticipación si abre (C-310; NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo B #6, "Edición de información de la
 * lavandería y ventanas de disponibilidad"; openspec/changes/agenda-de-recoleccion/, tarea 4.1).
 *
 * Contrato para la app, con sesión de socio lavandería (auth:sanctum y autorizar:lavanderia):
 *
 *     GET /api/socio/lavanderias/{id_publico}/asuetos     Sus días de asueto de hoy en adelante, por un año (agenda-E14),
 *                                                         los del calendario de su plaza (agenda-E18 y agenda-E19)
 *
 *     200
 *     {
 *       "zona_horaria": "America/Mexico_City",          la de su plaza: las fechas son días de esa zona
 *       "asuetos": [
 *         { "fecha": "2026-12-25", "nombre": "Navidad", "abre": false }
 *       ]                                               en orden; abre es false salvo que haya decidido abrir
 *     }
 *
 *     PUT /api/socio/lavanderias/{id_publico}/asuetos/{fecha}    Abre o cierra ese día (agenda-E15 y agenda-E16)
 *     { "abre": true }
 *
 *     200  { "asueto": { "fecha": "2026-12-25", "nombre": "Navidad", "abre": true } }
 *          Abrir un día ya abierto, o cerrar uno cerrado, responde lo mismo sin cambiar nada.
 *     409  { "message": "No se puede cerrar: ya tienes 2 pedidos con recolección ese día.", "pedidos": 2 }
 *          Cerrar con pedidos activos (ni cancelados ni rechazados) con su recolección ese día. No se cierra.
 *     422  { "errors": { "fecha": ["Ese día no es de asueto."] } }
 *          o "Ese día ya pasó." o "La fecha va como AAAA-MM-DD."; { "errors": { "abre": [...] } } sin true o false.
 *
 * Las dos responden 404 { "message": "No existe la lavandería." } si no existe, está borrada o es de otra cuenta
 * (alta-lavanderias-E20; agenda-E17), y 403 a una cuenta sin el rol de socio lavandería.
 *
 * Límite conocido: entre contar los pedidos y cerrar, un pedido nuevo de ese día podría crearse. Se cierra la ventana
 * con el bloqueo de la fila de la lavandería; la creación del pedido no lo toma, así que queda un instante. Se resuelve
 * junto con el cupo por ventana (agenda-E05, DD-099), que necesita el mismo bloqueo.
 */
class AsuetosDeLaLavanderiaController extends Controller
{
    public function __construct(private readonly Autorizacion $autorizacion) {}

    public function lista(Request $peticion, string $lavanderia): JsonResponse
    {
        $propia = $this->deLaCuenta($peticion, $lavanderia);
        $zona = $propia->plaza->zona_horaria;
        $hoy = CarbonImmutable::now($zona);
        $abiertos = $this->abiertos($propia, $hoy->toDateString());

        $asuetos = [];

        $calendario = CalendarioDeAsuetos::deLaPlaza($propia->plaza, $hoy);

        foreach ($calendario->entre($hoy->toDateString(), $hoy->addYear()->toDateString()) as $fecha => $nombre) {
            $asuetos[] = ['fecha' => $fecha, 'nombre' => $nombre, 'abre' => in_array($fecha, $abiertos, true)];
        }

        return response()->json(['zona_horaria' => $zona, 'asuetos' => $asuetos]);
    }

    public function decidir(Request $peticion, string $lavanderia, string $fecha): JsonResponse
    {
        $propia = $this->deLaCuenta($peticion, $lavanderia);
        $abre = $peticion->validate(
            ['abre' => ['required', 'boolean']],
            ['abre.required' => 'Falta si abre o no.', 'abre.boolean' => 'Abre va como true o false.'],
        )['abre'];
        $abre = filter_var($abre, FILTER_VALIDATE_BOOLEAN);
        $nombre = $this->asuetoQueSePuedeDecidir($propia, $fecha);

        if ($abre) {
            $propia->asuetosAbiertos()->firstOrCreate(['fecha' => $fecha]);

            return $this->asueto($fecha, $nombre, true);
        }

        $pedidos = DB::transaction(function () use ($propia, $fecha): int {
            Lavanderia::query()->whereKey($propia->getKey())->lockForUpdate()->first();
            $pedidos = $this->pedidosActivosDelDia($propia, $fecha);

            if ($pedidos === 0) {
                $propia->asuetosAbiertos()->whereDate('fecha', $fecha)->delete();
            }

            return $pedidos;
        });

        if ($pedidos > 0) {
            $cuantos = $pedidos === 1 ? '1 pedido' : "{$pedidos} pedidos";

            return response()->json([
                'message' => "No se puede cerrar: ya tienes {$cuantos} con recolección ese día.",
                'pedidos' => $pedidos,
            ], 409);
        }

        return $this->asueto($fecha, $nombre, false);
    }

    /**
     * El nombre del asueto, si la fecha está bien escrita, es día de asueto y no ha pasado en la plaza (agenda-E17).
     *
     * @throws ValidationException
     */
    private function asuetoQueSePuedeDecidir(Lavanderia $lavanderia, string $fecha): string
    {
        $dia = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);

        if ($dia === false || $dia->format('Y-m-d') !== $fecha) {
            throw ValidationException::withMessages(['fecha' => 'La fecha va como AAAA-MM-DD.']);
        }

        $nombre = CalendarioDeAsuetos::deLaPlaza($lavanderia->plaza, CarbonImmutable::now())->nombre($fecha)
            ?? throw ValidationException::withMessages(['fecha' => 'Ese día no es de asueto.']);

        if ($fecha < CarbonImmutable::now($lavanderia->plaza->zona_horaria)->toDateString()) {
            throw ValidationException::withMessages(['fecha' => 'Ese día ya pasó.']);
        }

        return $nombre;
    }

    /**
     * Los pedidos de la lavandería con su recolección ese día de la plaza, sin los cancelados ni los rechazados.
     */
    private function pedidosActivosDelDia(Lavanderia $lavanderia, string $fecha): int
    {
        $inicio = CarbonImmutable::createFromFormat('!Y-m-d', $fecha, $lavanderia->plaza->zona_horaria);

        return Pedido::query()
            ->where('id_lavanderias', $lavanderia->getKey())
            ->where('ventana_inicio', '>=', $inicio->utc())
            ->where('ventana_inicio', '<', $inicio->addDay()->utc())
            ->whereHas('estado', fn (Builder $estado) => $estado->whereNotIn('codigo', [
                EstadoPedido::CANCELADO,
                EstadoPedido::RECHAZADO,
            ]))
            ->count();
    }

    /**
     * Las fechas que la lavandería decidió abrir, desde ese día.
     *
     * @return list<string>
     */
    private function abiertos(Lavanderia $lavanderia, string $desde): array
    {
        return $lavanderia->asuetosAbiertos()
            ->whereDate('fecha', '>=', $desde)
            ->pluck('fecha')
            ->map(fn (mixed $fecha): string => substr((string) $fecha, 0, 10))
            ->all();
    }

    private function asueto(string $fecha, string $nombre, bool $abre): JsonResponse
    {
        return response()->json(['asueto' => ['fecha' => $fecha, 'nombre' => $nombre, 'abre' => $abre]]);
    }

    /**
     * La lavandería de la cuenta con ese ULID. Una de otra cuenta, borrada o que no existe responde el mismo 404, sin
     * ningún dato, como en LavanderiaDelSocioController (alta-lavanderias-E20; ADR-0019, decisión 3).
     */
    private function deLaCuenta(Request $peticion, string $lavanderia): Lavanderia
    {
        /** @var Usuario $cuenta */
        $cuenta = $peticion->user();

        $encontrada = $this->autorizacion->lavanderiasDeLaCuenta($cuenta)
            // HasUlids guarda el ULID en minúsculas.
            ->where('id_publico', Str::lower($lavanderia))
            ->with('plaza')
            ->first();

        abort_if($encontrada === null, 404, 'No existe la lavandería.');

        return $encontrada;
    }
}
