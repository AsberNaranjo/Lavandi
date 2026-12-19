<?php

namespace App\Agenda;

use App\Models\Lavanderia;
use App\Models\Plaza;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Qué lavanderías de una plaza están disponibles, para el filtro de disponibilidad de la búsqueda
 * (NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3, Módulo A #4; cercanas-E19).
 *
 * Lectura provisional de DD-083, recomendación de Claude; la DD sigue abierta: una lavandería está disponible si la
 * agenda le ofrece al menos una hora de recolección que la persona podría elegir ahora, con la misma regla con que la
 * agenda ofrece y valida las ventanas (Agenda::primeraVentana()): en el plazo de su plaza (anticipación mínima y días
 * hacia adelante, parametros_plaza) y, si config/cercanas.php trae un horizonte en horas, que empiece dentro de él.
 *
 * - "Libre" es "ofrecida": el cupo por ventana espera DD-099, y mientras no exista toda hora ofrecida está libre.
 * - Una plaza sin su agenda configurada no ofrece ninguna hora (AgendaSinConfigurar): ninguna de sus lavanderías está
 *   disponible, y la consulta no falla.
 * - El horario de todas las lavanderías se carga en una sola consulta, y el plazo se calcula una vez para la plaza.
 */
final class Disponibilidad
{
    public function __construct(private readonly Agenda $agenda) {}

    /**
     * De las lavanderías de la plaza con esos identificadores públicos, los de las disponibles.
     *
     * @param  Collection<int, string>  $idsPublicos
     * @return Collection<int, string>
     */
    public function disponibles(Plaza $plaza, Collection $idsPublicos): Collection
    {
        if ($idsPublicos->isEmpty()) {
            return new Collection;
        }

        try {
            $plazo = Plazo::deLaPlaza($plaza);
        } catch (AgendaSinConfigurar) {
            return new Collection;
        }

        $antesDe = $this->finDelHorizonte($plazo->ahora);

        return Lavanderia::query()
            ->where('id_plazas', $plaza->getKey())
            ->whereIn('id_publico', $idsPublicos->all())
            // Sus asuetos abiertos desde hoy, para no preguntar a la base por cada día de asueto (agenda-E07).
            ->with(['horarios', 'asuetosAbiertos' => fn ($asuetos) => $asuetos->whereDate('fecha', '>=', $plazo->primerDia)])
            ->get()
            // Todas son de la misma plaza: no se vuelve a pedir por cada una.
            ->each(fn (Lavanderia $lavanderia) => $lavanderia->setRelation('plaza', $plaza))
            ->filter(fn (Lavanderia $lavanderia): bool => $this->agenda->primeraVentana($lavanderia, $plazo, $antesDe) !== null)
            ->pluck('id_publico')
            ->values();
    }

    /**
     * Hasta cuándo cuenta una hora libre: ahora más el horizonte de config/cercanas.php, o null sin horizonte, y entonces
     * rige solo el plazo de la agenda. Vacío mientras DD-083 no responda. Un valor que no es un entero de 1 en adelante
     * no se aplica: se anota, para que no pase desapercibido.
     */
    private function finDelHorizonte(CarbonImmutable $ahora): ?CarbonImmutable
    {
        $valor = config('cercanas.disponibilidad_horas');

        if ($valor === null || $valor === '') {
            return null;
        }

        $horas = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($horas === false) {
            Log::warning('El horizonte de disponibilidad de config/cercanas.php no es un entero de 1 en adelante; no se aplica.');

            return null;
        }

        return $ahora->addHours($horas);
    }
}
