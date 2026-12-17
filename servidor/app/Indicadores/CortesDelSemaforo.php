<?php

namespace App\Indicadores;

/**
 * Los dos cortes del semáforo del ranking de lavanderías, de config/indicadores.php (indicadores-E13). Sus valores los
 * da EL CLIENTE (indicadores-E14; DD-114).
 *
 * Mientras EL CLIENTE no los da (los dos vacíos en el entorno), valen los provisionales de la configuración, una
 * recomendación de Claude: provisionales dice que son esos, para que el panel y la app no los presenten como de EL
 * CLIENTE. DD-114 sigue abierta.
 *
 * Verde desde el corte alto; amarillo desde el corte bajo y por debajo del alto; rojo por debajo del bajo. Un promedio
 * igual a un corte alcanza el color de ese corte.
 */
final readonly class CortesDelSemaforo
{
    /** Las estrellas posibles de una calificación (perfil-lavanderia-E16). */
    private const MINIMO = 1.0;

    private const MAXIMO = 5.0;

    private function __construct(
        public float $alto,
        public float $bajo,
        public bool $provisionales,
    ) {}

    /**
     * Los cortes de EL CLIENTE en la configuración; si no hay ninguno, los provisionales. Null si falta uno de los dos,
     * si no son números entre 1 y 5 o si el bajo queda arriba del alto: sin cortes que sirvan no hay semáforo.
     */
    public static function deLaConfiguracion(): ?self
    {
        $alto = config('indicadores.semaforo.corte_alto');
        $bajo = config('indicadores.semaforo.corte_bajo');

        if (self::vacio($alto) && self::vacio($bajo)) {
            return self::validos(
                config('indicadores.semaforo.provisionales.corte_alto'),
                config('indicadores.semaforo.provisionales.corte_bajo'),
                provisionales: true,
            );
        }

        return self::validos($alto, $bajo, provisionales: false);
    }

    public function color(float $promedio): Semaforo
    {
        return match (true) {
            $promedio >= $this->alto => Semaforo::Verde,
            $promedio >= $this->bajo => Semaforo::Amarillo,
            default => Semaforo::Rojo,
        };
    }

    /**
     * Los cortes en palabras, para el panel y la app: "verde desde 4.0, amarillo desde 3.0 y rojo por debajo de 3.0".
     */
    public function descripcion(): string
    {
        $alto = number_format($this->alto, 1, '.', '');
        $bajo = number_format($this->bajo, 1, '.', '');

        return "verde desde {$alto}, amarillo desde {$bajo} y rojo por debajo de {$bajo}";
    }

    private static function validos(mixed $alto, mixed $bajo, bool $provisionales): ?self
    {
        $alto = self::corte($alto);
        $bajo = self::corte($bajo);

        if ($alto === null || $bajo === null || $bajo > $alto) {
            return null;
        }

        return new self($alto, $bajo, $provisionales);
    }

    private static function vacio(mixed $valor): bool
    {
        return $valor === null || (is_string($valor) && trim($valor) === '');
    }

    private static function corte(mixed $valor): ?float
    {
        if (! is_numeric($valor)) {
            return null;
        }

        $corte = (float) $valor;

        return $corte >= self::MINIMO && $corte <= self::MAXIMO ? $corte : null;
    }
}
