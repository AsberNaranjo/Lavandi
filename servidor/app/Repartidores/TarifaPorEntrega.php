<?php

namespace App\Repartidores;

use App\Models\ParametroPlaza;
use App\Models\Plaza;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;

/**
 * La tarifa por entrega del repartidor en una plaza: lo que se le muestra como monto de cada entrega en su historial y
 * lo que suma su ingreso total acumulado (NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3, Módulo C #4 y #5; repartidor-E26
 * y E29). Es una clave de parametros_plaza con su vigencia (ADR-0016, alternativa C): cambiarla es cargar una fila.
 *
 *     repartidor_tarifa_por_entrega   {"pesos": "35.00"}   texto de pesos con dos decimales, de 0 en adelante
 *
 * Implementación provisional de C-318, el mecanismo B de vault/negocio/propuesta-pago-al-repartidor.md. Ningún valor
 * está escrito en el código: el de producción lo fija EL CLIENTE (DD-019, abierta). Sin tarifa vigente, o con una que
 * no vale, la entrega queda sin monto: nunca se inventa una cifra (repartidor-E46). La app informa; no liquida ni
 * dispersa pagos, que el contrato excluye del Módulo C.
 *
 * El monto se fija en el pedido cuando el repartidor lo acepta (App\Repartidores\RespuestaDelRepartidor::aceptar()):
 * un cambio de tarifa no toca lo ya fijado (repartidor-E47).
 */
final class TarifaPorEntrega
{
    public const CLAVE = 'repartidor_tarifa_por_entrega';

    public const MENSAJE = 'La tarifa por entrega va en pesos con dos decimales, como {"pesos": "35.00"}.';

    /**
     * La tarifa que rige en la plaza en ese instante, en pesos con dos decimales; null si no tiene una vigente que valga.
     * Si dos vigencias se encimaran, rige la que empezó después, como las de la agenda (plazas-E15).
     */
    public static function deLaPlaza(Plaza $plaza, CarbonImmutable $ahora): ?string
    {
        $ahora = $ahora->utc();

        $vigente = $plaza->parametros()
            ->where('clave', self::CLAVE)
            ->where('vigente_desde', '<=', $ahora)
            ->where(fn (Builder $vigencia) => $vigencia
                ->whereNull('vigente_hasta')
                ->orWhere('vigente_hasta', '>', $ahora))
            ->orderByDesc('vigente_desde')
            ->first();

        // Se valida otra vez al leerse, por si la fila entró sin el modelo.
        if (! $vigente instanceof ParametroPlaza || ! Validator::make(['valor' => $vigente->valor], self::reglas())->passes()) {
            return null;
        }

        return $vigente->valor['pesos'];
    }

    /**
     * Las reglas del valor de la clave, o null si la clave es otra.
     *
     * @return array{reglas: array<string, list<string>>, mensajes: array<string, string>}|null
     */
    public static function validacion(string $clave): ?array
    {
        if ($clave !== self::CLAVE) {
            return null;
        }

        return [
            'reglas' => self::reglas(),
            'mensajes' => [
                'valor.required' => self::MENSAJE,
                'valor.array' => self::MENSAJE,
                'valor.pesos.required' => self::MENSAJE,
                'valor.pesos.string' => self::MENSAJE,
                'valor.pesos.regex' => self::MENSAJE,
            ],
        ];
    }

    /**
     * Un texto de pesos con dos decimales: "35.00". Como texto y no como número, para no perder centavos en el camino.
     *
     * @return array<string, list<string>>
     */
    private static function reglas(): array
    {
        return [
            'valor' => ['required', 'array:pesos'],
            'valor.pesos' => ['required', 'string', 'regex:/^\d{1,10}\.\d{2}$/'],
        ];
    }
}
