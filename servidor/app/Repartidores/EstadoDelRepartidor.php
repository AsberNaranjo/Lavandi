<?php

namespace App\Repartidores;

use App\Identidad\SesionesDeLaCuenta;
use App\Models\Plaza;
use App\Models\Repartidor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Los cambios de estado del repartidor que hace la administración desde el panel (NSV-2026-001-v8.pdf:19:ANEXO A,
 * Sección A.3, Módulo D #2, "Alta, baja, suspensión"; openspec/changes/repartidor/design.md, lecturas 1 y 2). Quién
 * opera con cada estado lo decide App\Autorizacion\Autorizacion::repartidorQueOpera(): solo uno activo y con su plaza.
 *
 * - Dar de alta (repartidor-E05): de pendiente a activo, en la plaza que elige la administración, con la hora en
 *   aprobado_en. Es autorizar el registro que ya existe (lectura 1); la validación ocurre fuera de la plataforma.
 * - Suspender (repartidor-E06): de activo a suspendido, con sus sesiones revocadas: no inicia sesión hasta que se le quite.
 *   Quitar la suspensión: de suspendido a activo, en su misma plaza; vuelve a entrar con su contraseña.
 * - Dar de baja (repartidor-E07): de activo o suspendido a baja, en borrado suave, y con sus sesiones revocadas: ya no
 *   inicia sesión. Sus entregas se conservan. También el pendiente que nunca se dio de alta, con aprobado_en vacía: es el
 *   registro que EL CLIENTE no autoriza, y queda de baja sin plaza, como lo admite repartidores_plaza_check
 *   (repartidor-E31; acta-2026-11-20-modelo-y-pasarela.md, decisión 54). Ninguna transición sale de baja: el contrato no
 *   pide deshacerla.
 *
 * Las sesiones las cierra App\Identidad\SesionesDeLaCuenta, con la misma regla de la lavandería: si con su estado nuevo
 * la cuenta ya no puede iniciar sesión. Sus pedidos en curso no se tocan: quedan para reasignar, y la administración los
 * ve marcados en el monitoreo (Pedido::paraReasignar()). Que el suspendido no entre y que sus pedidos queden para
 * reasignar es la lectura provisional de DD-104, recomendación de Claude; la DD sigue abierta.
 */
final class EstadoDelRepartidor
{
    public const OTRA_PLAZA = 'Es repartidor de una lavandería: dalo de alta en la plaza de ella.';

    public function __construct(private readonly SesionesDeLaCuenta $sesiones) {}

    public function puedeDarseDeAlta(Repartidor $repartidor): bool
    {
        return $repartidor->estado === Repartidor::PENDIENTE && ! $repartidor->trashed();
    }

    public function puedeSuspenderse(Repartidor $repartidor): bool
    {
        return $repartidor->estado === Repartidor::ACTIVO && ! $repartidor->trashed();
    }

    public function puedeLevantarseLaSuspension(Repartidor $repartidor): bool
    {
        return $repartidor->estado === Repartidor::SUSPENDIDO && ! $repartidor->trashed();
    }

    public function puedeDarseDeBaja(Repartidor $repartidor): bool
    {
        if ($repartidor->trashed()) {
            return false;
        }

        return in_array($repartidor->estado, [Repartidor::ACTIVO, Repartidor::SUSPENDIDO], true)
            // El registro que nunca se autorizó (repartidor-E31).
            || ($repartidor->estado === Repartidor::PENDIENTE && $repartidor->aprobado_en === null);
    }

    /**
     * El que registró una lavandería ya viene ligado a ella (repartidor-E50): su plaza es la de la lavandería, y la base
     * no admite otra.
     *
     * @throws TransicionNoPermitida
     * @throws ValidationException En plaza, si no es la de su lavandería.
     */
    public function darDeAlta(Repartidor $repartidor, Plaza $plaza): void
    {
        if ($this->puedeDarseDeAlta($repartidor)
            && $repartidor->id_lavanderias !== null
            && $repartidor->id_plazas !== $plaza->getKey()) {
            throw ValidationException::withMessages(['plaza' => self::OTRA_PLAZA]);
        }

        $this->cambiar($repartidor, 'dar de alta', $this->puedeDarseDeAlta(...), fn (): array => [
            'estado' => Repartidor::ACTIVO,
            'id_plazas' => $plaza->getKey(),
            // En UTC, como toda fecha que se guarda.
            'aprobado_en' => CarbonImmutable::now()->utc(),
        ]);
    }

    /**
     * Lo suspende y cierra sus sesiones: la siguiente petición de la app con su sesión abierta se rechaza (DD-104).
     *
     * @throws TransicionNoPermitida
     */
    public function suspender(Repartidor $repartidor): void
    {
        $this->cambiar(
            $repartidor,
            'suspender',
            $this->puedeSuspenderse(...),
            fn (): array => ['estado' => Repartidor::SUSPENDIDO],
            $this->cerrarSusSesionesSiYaNoEntra(...),
        );
    }

    /**
     * @throws TransicionNoPermitida
     */
    public function levantarSuspension(Repartidor $repartidor): void
    {
        $this->cambiar(
            $repartidor,
            'levantar de una suspensión',
            $this->puedeLevantarseLaSuspension(...),
            fn (): array => ['estado' => Repartidor::ACTIVO],
        );
    }

    /**
     * La baja deja la fila, con estado baja y en borrado suave, y revoca todos los tokens de la cuenta: la siguiente
     * petición de la app con su sesión abierta se rechaza (repartidor-E07 y E31). La cuenta no se borra.
     *
     * @throws TransicionNoPermitida
     */
    public function darDeBaja(Repartidor $repartidor): void
    {
        $this->cambiar($repartidor, 'dar de baja', $this->puedeDarseDeBaja(...), fn (): array => [
            'estado' => Repartidor::BAJA,
            'deleted_at' => CarbonImmutable::now()->utc(),
        ], $this->cerrarSusSesionesSiYaNoEntra(...));
    }

    /**
     * Una cuenta borrada ya no tiene sesiones: se le cerraron al borrarla (App\Identidad\BorradoDeCuenta).
     */
    private function cerrarSusSesionesSiYaNoEntra(Repartidor $actual): void
    {
        $cuenta = $actual->cuenta()->first();

        if ($cuenta !== null) {
            $this->sesiones->cerrarSiYaNoEntra($cuenta);
        }
    }

    /**
     * El cambio, con la fila bloqueada: la regla se revisa sobre el estado de la base, no sobre el que se leyó al abrir
     * el panel.
     *
     * @param  callable(Repartidor): bool  $permitido
     * @param  callable(Repartidor): array<string, mixed>  $cambios
     * @param  (callable(Repartidor): void)|null  $despues  Lo que se hace en la misma transacción, ya cambiado.
     *
     * @throws TransicionNoPermitida
     */
    private function cambiar(Repartidor $repartidor, string $accion, callable $permitido, callable $cambios, ?callable $despues = null): void
    {
        DB::transaction(function () use ($repartidor, $accion, $permitido, $cambios, $despues): void {
            /** @var Repartidor $actual */
            $actual = Repartidor::withTrashed()->whereKey($repartidor->getKey())->lockForUpdate()->firstOrFail();

            if (! $permitido($actual)) {
                throw TransicionNoPermitida::de($actual->estado, $accion);
            }

            $actual->forceFill($cambios($actual))->save();

            if ($despues !== null) {
                $despues($actual);
            }

            $repartidor->setRawAttributes($actual->getAttributes(), sync: true);
        });
    }
}
