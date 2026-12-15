<?php

namespace App\Http\Requests;

use App\Pedidos\KilosEstimados;
use App\Pedidos\KilosSinConfigurar;
use Illuminate\Foundation\Http\FormRequest;

/**
 * El resumen que acepta el usuario: la lavandería, el servicio con los kilos que la persona calcula que lleva, la
 * ventana como la dio la agenda y la recogida y la entrega, por sus identificadores públicos
 * (openspec/changes/resumen-y-confirmacion/specs/confirmacion/spec.md; C-296). La forma exacta está en
 * App\Http\Controllers\Api\PedidosController.
 *
 * Solo se leen estos campos: cualquier otro que mande la app, como un folio, un estado o que ya pagó, se ignora
 * (confirmacion-E07).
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
            // Con el mínimo, el máximo y el paso de la configuración (confirmacion-E17).
            'kilos' => $this->kilos()->reglas(),
            // Su forma y si se ofrece los revisa la agenda, con el error en "ventana" (agenda-E09; confirmacion-E08).
            'ventana' => ['required', 'array'],
            'ventana.inicio' => ['required'],
            'ventana.fin' => ['required'],
            'recogida' => ['required', 'string'],
            'entrega' => ['nullable', 'string'],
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
            ...$this->kilos()->mensajes(),
        ];
    }

    /**
     * @throws KilosSinConfigurar
     */
    private function kilos(): KilosEstimados
    {
        return KilosEstimados::configurados() ?? throw new KilosSinConfigurar;
    }
}
