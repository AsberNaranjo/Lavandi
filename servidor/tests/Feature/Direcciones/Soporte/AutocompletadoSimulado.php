<?php

namespace Tests\Feature\Direcciones\Soporte;

use App\Direcciones\Autocompletado;
use App\Direcciones\DireccionDelServicio;
use App\Direcciones\GeocodificacionNoDisponible;
use App\Direcciones\LugarSugerido;
use App\Direcciones\Punto;

/**
 * Las sugerencias al escribir simuladas de las pruebas (C-292): ninguna prueba sale a la red. Devuelve siempre las
 * mismas sugerencias y el mismo lugar, o dice que el servicio no está disponible, y anota cada consulta.
 */
final class AutocompletadoSimulado implements Autocompletado
{
    /** @var list<array{texto: string, sesion: string, cerca: ?Punto}> */
    public array $consultas = [];

    /** @var list<array{id_lugar: string, sesion: string}> */
    public array $lugaresPedidos = [];

    /**
     * @param  list<LugarSugerido>  $sugerencias
     */
    public function __construct(
        private readonly array $sugerencias = [],
        private readonly ?DireccionDelServicio $lugar = null,
        private readonly ?string $fuente = 'openstreetmap',
        private readonly bool $disponible = true,
    ) {}

    public function fuente(): ?string
    {
        return $this->fuente;
    }

    public function sugerencias(string $texto, string $sesion, ?Punto $cerca): array
    {
        $this->consultas[] = ['texto' => $texto, 'sesion' => $sesion, 'cerca' => $cerca];
        $this->exigirQueResponda();

        return $this->sugerencias;
    }

    public function lugar(string $idLugar, string $sesion): ?DireccionDelServicio
    {
        $this->lugaresPedidos[] = ['id_lugar' => $idLugar, 'sesion' => $sesion];
        $this->exigirQueResponda();

        return $this->lugar;
    }

    private function exigirQueResponda(): void
    {
        if (! $this->disponible) {
            throw GeocodificacionNoDisponible::porque('el servicio simulado no responde');
        }
    }
}
