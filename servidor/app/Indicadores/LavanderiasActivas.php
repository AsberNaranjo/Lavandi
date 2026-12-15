<?php

namespace App\Indicadores;

use App\Models\Lavanderia;

/**
 * El indicador de lavanderías activas frente a registradas (NSV-2026-001-v8.pdf:22:ANEXO A, Sección A.5, categoría
 * Socios, "Indicador destacado"; indicadores-E11): cuántas de las lavanderías registradas operan hoy.
 *
 * Qué lavandería cuenta como activa y si una pendiente de aprobación cuenta como registrada son DD-083 (preguntas sobre
 * "activa" y 6), que sigue abierta. Esta es su lectura provisional, por el estado de cada lavandería
 * (lavanderias.estado):
 *
 * - Activa: la que tiene el estado activa, la que la administración dio de alta y no suspendió.
 * - Registrada: la que se registró y no se dio de baja: pendiente de alta, activa o suspendida. La dada de baja ya no
 *   está registrada; la borrada tampoco.
 *
 * Es una foto de hoy, sin el rango de la página: la base no guarda la historia del estado de cada lavandería. Por eso la
 * cifra no cambia con el rango, como el ranking de calificaciones. Cuenta las de todas las plazas, como el panel.
 */
final class LavanderiasActivas
{
    /** Los estados de una lavandería registrada: todos salvo la baja. */
    public const REGISTRADAS = [Lavanderia::PENDIENTE, Lavanderia::ACTIVA, Lavanderia::SUSPENDIDA];

    /**
     * Las activas, las registradas, y las registradas que no están activas por su estado: pendientes de alta y
     * suspendidas.
     *
     * @return array{activas: int, registradas: int, pendientes: int, suspendidas: int}
     */
    public function hoy(): array
    {
        $porEstado = Lavanderia::query()
            ->whereIn('estado', self::REGISTRADAS)
            ->toBase()
            ->selectRaw('estado, count(*) as cuantas')
            ->groupBy('estado')
            ->pluck('cuantas', 'estado')
            ->map(fn (mixed $cuantas): int => (int) $cuantas);

        return [
            'activas' => $porEstado->get(Lavanderia::ACTIVA, 0),
            'registradas' => $porEstado->sum(),
            'pendientes' => $porEstado->get(Lavanderia::PENDIENTE, 0),
            'suspendidas' => $porEstado->get(Lavanderia::SUSPENDIDA, 0),
        ];
    }
}
