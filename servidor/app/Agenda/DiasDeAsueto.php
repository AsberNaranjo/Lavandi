<?php

namespace App\Agenda;

use Carbon\CarbonImmutable;

/**
 * El calendario de México: los días de asueto de una plaza que dice "pais": "MX" (CalendarioDeAsuetos; C-310;
 * agenda-E13). Se calculan para cualquier año, sin capturarlos a mano: son los días de descanso obligatorio de las
 * fracciones I a VIII del artículo 74 de la Ley Federal del Trabajo (grado E, diputados.gob.mx, consultado el
 * 2026-12-19; vault/meta/actas/acta-2026-12-19-asuetos-borrado-y-tableta.md). La IX, la jornada electoral, la agrega
 * cada plaza (agenda-E18).
 *
 * Es la lectura provisional de DD-155. Si DD-155 responde otra lista, se cambia aquí y en sus pruebas.
 */
final class DiasDeAsueto
{
    /** El primer año de la fracción VII, el 1 de octubre cada seis años: 2024, 2030, 2036… */
    private const PRIMERA_TRANSMISION = 2024;

    /**
     * Los días de asueto del año, de enero a diciembre.
     *
     * @return array<string, string> La fecha AAAA-MM-DD y su nombre.
     */
    public function delAnio(int $anio): array
    {
        $dias = [
            sprintf('%04d-01-01', $anio) => 'Año Nuevo',
            $this->lunes($anio, 2, 1) => 'Día de la Constitución',
            $this->lunes($anio, 3, 3) => 'Natalicio de Benito Juárez',
            sprintf('%04d-05-01', $anio) => 'Día del Trabajo',
            sprintf('%04d-09-16', $anio) => 'Día de la Independencia',
            $this->lunes($anio, 11, 3) => 'Día de la Revolución',
            sprintf('%04d-12-25', $anio) => 'Navidad',
        ];

        if (($anio - self::PRIMERA_TRANSMISION) % 6 === 0) {
            $dias[sprintf('%04d-10-01', $anio)] = 'Transmisión del Poder Ejecutivo Federal';
        }

        ksort($dias);

        return $dias;
    }

    /**
     * El nombre del asueto de esa fecha, o null si no es día de asueto.
     *
     * @param  string  $fecha  AAAA-MM-DD.
     */
    public function nombre(string $fecha): ?string
    {
        return $this->delAnio((int) substr($fecha, 0, 4))[$fecha] ?? null;
    }

    /**
     * Los días de asueto desde $desde hasta antes de $hasta, en orden.
     *
     * @param  string  $desde  AAAA-MM-DD, incluido.
     * @param  string  $hasta  AAAA-MM-DD, excluido.
     * @return array<string, string> La fecha AAAA-MM-DD y su nombre.
     */
    public function entre(string $desde, string $hasta): array
    {
        $dias = [];

        for ($anio = (int) substr($desde, 0, 4); $anio <= (int) substr($hasta, 0, 4); $anio++) {
            foreach ($this->delAnio($anio) as $fecha => $nombre) {
                if ($fecha >= $desde && $fecha < $hasta) {
                    $dias[$fecha] = $nombre;
                }
            }
        }

        return $dias;
    }

    /**
     * El enésimo lunes del mes, AAAA-MM-DD.
     */
    private function lunes(int $anio, int $mes, int $cual): string
    {
        $primero = CarbonImmutable::create($anio, $mes, 1);
        $primerLunes = $primero->addDays((8 - $primero->isoWeekday()) % 7);

        return $primerLunes->addWeeks($cual - 1)->toDateString();
    }
}
