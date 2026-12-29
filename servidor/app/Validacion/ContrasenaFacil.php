<?php

namespace App\Validacion;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * Rechaza una contraseña fácil de adivinar (registro-E40; ADR-0018, adenda del 2026-12-28): la que está entre las más
 * usadas, la de caracteres repetidos o seguidos, y la que solo es una palabra común, la marca, el nombre o el correo de
 * la persona, con o sin números alrededor.
 *
 * Todo se revisa en el servidor, con una lista del proyecto: la contraseña no se consulta con ningún servicio externo.
 */
final class ContrasenaFacil implements DataAwareRule, ValidationRule
{
    /** Las palabras en español que la lista, hecha sobre todo en inglés, no trae. Sin acentos ni eñes. */
    private const PALABRAS = [
        'acceso', 'administrador', 'bienvenido', 'bienvenida', 'clave', 'coahuila', 'contrasena', 'durango', 'lavanderia',
        'matamoros', 'mexico', 'miclave', 'micontrasena', 'password', 'repartidor', 'ropa', 'teamo', 'torreon', 'usuario',
    ];

    /** Una palabra de la persona más corta que esto no se compara: "Ana" con números ya es otra cosa. */
    private const LETRAS_MINIMAS = 4;

    /** @var array<string, mixed> */
    private array $datos = [];

    /**
     * @param  array<string, mixed>  $data
     */
    public function setData(array $data): static
    {
        $this->datos = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // De la que es corta ya avisa la regla del mínimo: un solo error a la vez.
        if (! is_string($value) || mb_strlen($value) < (int) config('acceso.contrasena_minima')) {
            return;
        }

        $password = mb_strtolower(trim($value));

        if (self::esRepetidaOSeguida($password) || $this->esUnaPalabraConocida($password) || self::esDeLasMasUsadas($password)) {
            $fail('Esa contraseña es muy fácil de adivinar. Elige otra.');
        }
    }

    /** Uno o dos caracteres repetidos, o todos seguidos hacia adelante o hacia atrás, con el cero después del nueve. */
    private static function esRepetidaOSeguida(string $password): bool
    {
        if (count(array_unique(mb_str_split($password))) <= 2) {
            return true;
        }

        foreach (['01234567890123456789', 'abcdefghijklmnopqrstuvwxyz'] as $serie) {
            if (str_contains($serie, $password) || str_contains(strrev($serie), $password)) {
                return true;
            }
        }

        return false;
    }

    /** Sin contar números ni signos, es una palabra común, la marca, el nombre o el correo de la persona. */
    private function esUnaPalabraConocida(string $password): bool
    {
        $letras = self::soloLetras($password);

        return mb_strlen($letras) >= self::LETRAS_MINIMAS
            && in_array($letras, [...self::PALABRAS, ...$this->palabrasDeLaPersona()], true);
    }

    /**
     * @return list<string>
     */
    private function palabrasDeLaPersona(): array
    {
        $nombre = is_string($nombre = $this->datos['nombre'] ?? null) ? $nombre : '';
        $correo = is_string($correo = $this->datos['correo'] ?? null) ? $correo : '';

        return array_map(self::soloLetras(...), [
            (string) config('app.name'),
            $nombre,
            ...explode(' ', $nombre),
            $correo,
            Str::before($correo, '@'),
        ]);
    }

    private static function soloLetras(string $texto): string
    {
        return (string) preg_replace('/[^a-z]/', '', Str::lower(Str::ascii($texto)));
    }

    private static function esDeLasMasUsadas(string $password): bool
    {
        $lista = file(resource_path('contrasenas/comunes.txt'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        return in_array($password, $lista ?: [], true);
    }
}
