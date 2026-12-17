<?php

namespace App\Http\Requests;

use App\Pedidos\KilosEstimados;
use App\Pedidos\KilosSinConfigurar;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * El resumen que acepta el usuario: la lavandería, el servicio con los kilos que la persona calcula que lleva, la
 * ventana como la dio la agenda y la recogida y la entrega, por sus identificadores públicos
 * (openspec/changes/resumen-y-confirmacion/specs/confirmacion/spec.md; C-296). La forma exacta está en
 * App\Http\Controllers\Api\PedidosController.
 *
 * Solo se leen estos campos: cualquier otro que mande la app, como un folio, un estado o que ya pagó, se ignora
 * (confirmacion-E07).
 *
 * La clave de envío es opcional: la manda la app para que el reintento de un envío cuya respuesta se perdió no cree otro
 * pedido (auditoria-ub-mode-2026-12-09.md, hallazgo I4; confirmacion-E21). huella() resume el resto del resumen, para
 * reconocer la misma clave con otro resumen.
 */
class CrearPedidoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws KilosSinConfigurar
     */
    public function rules(): array
    {
        return [
            'lavanderia' => ['required', 'string'],
            'servicio' => ['required', 'string'],
            // Las prendas del catálogo y cuántas piezas de cada una (C-298 y C-299); contra el servicio las revisa
            // App\Pedidos\PrendasDelPedido. Sin prendas, los kilos de otras prendas son obligatorios.
            'prendas' => ['nullable', 'array', 'max:'.self::lineasMaximas()],
            'prendas.*' => ['array'],
            'prendas.*.prenda' => ['required', 'string', 'distinct'],
            'prendas.*.piezas' => ['required', 'integer', 'min:1', 'max:'.self::piezasMaximas()],
            // Los kilos aproximados de otras prendas, con el mínimo, el máximo y el paso de la configuración
            // (confirmacion-E17).
            'kilos' => $this->kilos()->reglas(),
            // Su forma y si se ofrece los revisa la agenda, con el error en "ventana" (agenda-E09; confirmacion-E08).
            'ventana' => ['required', 'array'],
            'ventana.inicio' => ['required'],
            'ventana.fin' => ['required'],
            'recogida' => ['required', 'string'],
            'entrega' => ['nullable', 'string'],
            'clave_de_envio' => ['nullable', 'string', 'max:'.self::TOPE_DE_LA_CLAVE],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lavanderia.required' => 'Falta la lavandería del pedido.',
            'servicio.required' => 'Falta el servicio del pedido.',
            'ventana.required' => 'Falta la hora de recolección.',
            'ventana.array' => 'La hora de recolección va con su inicio y su fin, como los da la agenda.',
            'ventana.*.required' => 'La hora de recolección va con su inicio y su fin, como los da la agenda.',
            'recogida.required' => 'Falta la dirección de recogida.',
            '*.string' => 'Este campo va en texto.',
            'prendas.array' => 'Las prendas van en una lista.',
            'prendas.max' => 'Son demasiadas prendas distintas para un pedido.',
            'prendas.*.array' => 'Cada prenda va con su prenda y sus piezas.',
            'prendas.*.prenda.required' => 'Falta la prenda.',
            'prendas.*.prenda.distinct' => 'Esa prenda ya está en el pedido.',
            'prendas.*.piezas.*' => sprintf('Las piezas de cada prenda van de 1 a %d.', self::piezasMaximas()),
            'clave_de_envio.string' => 'La clave de envío va en texto.',
            'clave_de_envio.max' => 'La clave de envío no puede pasar de '.self::TOPE_DE_LA_CLAVE.' caracteres.',
            ...$this->kilos()->mensajes(),
        ];
    }

    /** El largo máximo de la clave de envío, el de pedidos.clave_de_envio. */
    public const TOPE_DE_LA_CLAVE = 100;

    /**
     * El SHA-256 del resumen validado, sin la clave de envío: los identificadores en minúsculas, como los guarda la base,
     * y los kilos normalizados, para que el mismo resumen dé la misma huella (confirmacion-E21).
     */
    public function huella(): string
    {
        $prendas = array_map(
            fn (array $linea): array => ['prenda' => Str::lower((string) $linea['prenda']), 'piezas' => (int) $linea['piezas']],
            array_values($this->validated('prendas') ?? []),
        );
        $kilos = $this->validated('kilos');
        $entrega = $this->validated('entrega');

        return hash('sha256', (string) json_encode([
            'lavanderia' => Str::lower((string) $this->validated('lavanderia')),
            'servicio' => (string) $this->validated('servicio'),
            'prendas' => $prendas,
            'kilos' => $kilos === null ? null : KilosEstimados::normalizar($kilos),
            'ventana' => [(string) $this->validated('ventana.inicio'), (string) $this->validated('ventana.fin')],
            'recogida' => Str::lower((string) $this->validated('recogida')),
            'entrega' => $entrega === null ? null : Str::lower((string) $entrega),
        ]));
    }

    /** Cuántas prendas distintas lleva un pedido, a lo más: un límite técnico (config/pedidos.php). */
    private static function lineasMaximas(): int
    {
        return max(1, (int) config('pedidos.prendas.lineas_maximas'));
    }

    /** Cuántas piezas de una prenda, a lo más: un límite técnico (config/pedidos.php). */
    private static function piezasMaximas(): int
    {
        return max(1, (int) config('pedidos.prendas.piezas_maximas'));
    }

    /**
     * @throws KilosSinConfigurar
     */
    private function kilos(): KilosEstimados
    {
        return KilosEstimados::configurados() ?? throw new KilosSinConfigurar;
    }
}
