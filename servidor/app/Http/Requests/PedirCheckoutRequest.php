<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Lo que manda la app para pedir el checkout de su pedido: solo el pedido (pago-E01 y pago-E02). Cualquier otro campo,
 * como un monto, un estado o un método, se ignora: el monto es el del cobro que guarda servidor/, y la persona elige
 * tarjeta u OXXO en el checkout de la pasarela, no en la app (ADR-0024).
 *
 * Solo se valida el pedido, antes de buscarlo con el componente de autorización: el pedido de otra cuenta responde 404
 * traiga lo que traiga el cuerpo (ADR-0019, decisión 3).
 */
class PedirCheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'pedido' => ['required', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pedido.required' => 'Falta el pedido.',
            'pedido.string' => 'Falta el pedido.',
        ];
    }
}
