<?php

namespace App\Lavanderias;

use App\Identidad\SesionesDeLaCuenta;
use App\Models\Lavanderia;
use Illuminate\Support\Facades\DB;

/**
 * Los cambios de estado de una lavandería que hace la administración desde el panel (NSV-2026-001-v8.pdf:19:ANEXO A,
 * Sección A.3, Módulo D #1, "Alta, baja, suspensión"; openspec/changes/alta-de-lavanderias/design.md, "Cómo usa los
 * estados este cambio"). Solo una lavandería activa aparece al usuario y recibe pedidos nuevos; quién aparece lo decide
 * Lavanderia::visiblesParaElUsuario(), que deja fuera a las pendientes, las suspendidas y las de baja.
 *
 * - Dar de alta (alta-lavanderias-E11): de pendiente a activa, con la fecha del alta en aprobada_en. La da la
 *   administración, que gestiona y aprueba a las lavanderías (C-256; A9 de la auditoría del 2026-12-07, C-263). Cómo
 *   obtiene su cuenta el socio sigue en DD-053.
 * - Suspender (alta-lavanderias-E14): de activa o pendiente a suspendida.
 * - Levantar la suspensión (alta-lavanderias-E15): de suspendida al estado que tenía, sin otra columna: activa si ya
 *   tuvo alta (aprobada_en con fecha), pendiente si no.
 * - Dar de baja (alta-lavanderias-E17): de cualquier otro estado a baja. La fila no se borra, ni en suave, y sus pedidos
 *   pasados se quedan.
 *
 * Al suspenderla o darla de baja, si su socio ya no tiene otra lavandería que opere, se cierran sus sesiones y no entra
 * a la app mientras siga así; al levantar la suspensión vuelve a entrar con su contraseña. Las cierra
 * App\Identidad\SesionesDeLaCuenta, con la misma regla del repartidor. Sus pedidos en curso no se tocan: quedan para
 * reasignar, y la administración los ve marcados en el monitoreo (Pedido::paraReasignar(); alta-lavanderias-E16). Es la
 * lectura provisional de DD-104, recomendación de Claude; la DD sigue abierta.
 */
final class EstadoDeLaLavanderia
{
    public function __construct(private readonly SesionesDeLaCuenta $sesiones) {}

    public function puedeDarseDeAlta(Lavanderia $lavanderia): bool
    {
        return $lavanderia->estado === Lavanderia::PENDIENTE;
    }

    public function puedeSuspenderse(Lavanderia $lavanderia): bool
    {
        return in_array($lavanderia->estado, [Lavanderia::ACTIVA, Lavanderia::PENDIENTE], true);
    }

    public function puedeLevantarseLaSuspension(Lavanderia $lavanderia): bool
    {
        return $lavanderia->estado === Lavanderia::SUSPENDIDA;
    }

    /**
     * Ninguna transición sale de baja: el contrato no pide deshacerla.
     */
    public function puedeDarseDeBaja(Lavanderia $lavanderia): bool
    {
        return $lavanderia->estado !== Lavanderia::BAJA;
    }

    /**
     * El alta la deja activa y guarda cuándo la tuvo: si después se suspende, al levantar la suspensión vuelve a activa.
     *
     * @throws TransicionNoPermitida
     */
    public function darDeAlta(Lavanderia $lavanderia): void
    {
        $this->cambiar(
            $lavanderia,
            'dar de alta',
            $this->puedeDarseDeAlta(...),
            fn (): string => Lavanderia::ACTIVA,
            ['aprobada_en' => now()],
        );
    }

    /**
     * La baja no borra la fila, ni en suave: deleted_at queda vacío, para que el panel la siga listando y sus pedidos
     * la sigan encontrando (alta-lavanderias-E17).
     *
     * @throws TransicionNoPermitida
     */
    public function darDeBaja(Lavanderia $lavanderia): void
    {
        $this->cambiar(
            $lavanderia,
            'dar de baja',
            $this->puedeDarseDeBaja(...),
            fn (): string => Lavanderia::BAJA,
            despues: $this->cerrarLasSesionesDelSocioSiYaNoEntra(...),
        );
    }

    /**
     * @throws TransicionNoPermitida
     */
    public function suspender(Lavanderia $lavanderia): void
    {
        $this->cambiar(
            $lavanderia,
            'suspender',
            $this->puedeSuspenderse(...),
            fn (): string => Lavanderia::SUSPENDIDA,
            despues: $this->cerrarLasSesionesDelSocioSiYaNoEntra(...),
        );
    }

    /**
     * @throws TransicionNoPermitida
     */
    public function levantarSuspension(Lavanderia $lavanderia): void
    {
        $this->cambiar(
            $lavanderia,
            'levantar de una suspensión',
            $this->puedeLevantarseLaSuspension(...),
            fn (Lavanderia $actual): string => $actual->aprobada_en === null ? Lavanderia::PENDIENTE : Lavanderia::ACTIVA,
        );
    }

    /**
     * El cambio, con la fila bloqueada: la regla se revisa sobre el estado de la base, no sobre el que se leyó al abrir
     * el panel.
     *
     * @param  callable(Lavanderia): bool  $permitido
     * @param  callable(Lavanderia): string  $nuevo
     * @param  array<string, mixed>  $ademas  otras columnas que cambian con el estado
     * @param  (callable(Lavanderia): void)|null  $despues  Lo que se hace en la misma transacción, ya cambiado.
     *
     * @throws TransicionNoPermitida
     */
    private function cambiar(
        Lavanderia $lavanderia,
        string $accion,
        callable $permitido,
        callable $nuevo,
        array $ademas = [],
        ?callable $despues = null,
    ): void {
        DB::transaction(function () use ($lavanderia, $accion, $permitido, $nuevo, $ademas, $despues): void {
            /** @var Lavanderia $actual */
            $actual = Lavanderia::query()->whereKey($lavanderia->getKey())->lockForUpdate()->firstOrFail();

            if (! $permitido($actual)) {
                throw TransicionNoPermitida::de($actual->estado, $accion);
            }

            $actual->update(['estado' => $nuevo($actual), ...$ademas]);

            if ($despues !== null) {
                $despues($actual);
            }

            $lavanderia->setRawAttributes($actual->getAttributes(), sync: true);
        });
    }

    /**
     * Una cuenta borrada ya no tiene sesiones: se le cerraron al borrarla (App\Identidad\BorradoDeCuenta).
     */
    private function cerrarLasSesionesDelSocioSiYaNoEntra(Lavanderia $actual): void
    {
        $socio = $actual->administrador()->first();

        if ($socio !== null) {
            $this->sesiones->cerrarSiYaNoEntra($socio);
        }
    }
}
