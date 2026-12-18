<?php

namespace App\Http\Requests;

use App\Models\EstadoPedido;
use App\Pedidos\CambioDeEstado;
use App\Pedidos\FotosDeEvidencia;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * El botón que toca el repartidor: uno de los tres de su módulo, "Recolectado → En tránsito → Entregado"
 * (NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3, Módulo C #3), por el código del estado al que lleva: recolectado,
 * en_entrega (En tránsito) o entregado. Cualquier otro valor, como confirmado, aceptado o los botones de la lavandería, no
 * es un botón del repartidor (repartidor-E20). Si es el paso siguiente del pedido lo decide App\Pedidos\CambioDeEstado.
 *
 * Con Recolectado y con Entregado van sus fotos de evidencia, obligatorias, en multipart como fotos[0], fotos[1]…, de
 * una al máximo de config/fotos.php para ese paso, cada una con las reglas de toda foto (App\Fotos\ReglasDeLaFoto): las
 * de lo que recolecta (C-257; repartidor-E35) y las de la entrega, hasta tres (C-263 y C-305; repartidor-E24 y E45;
 * ADR-0006). Con En tránsito, las fotos se rechazan. Todo se valida antes de buscar el pedido, y un 422 no guarda nada.
 */
class MarcarPedidoDelRepartidorRequest extends FormRequest
{
    private const NO_ES_UN_BOTON = 'Ese no es un botón del repartidor.';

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
            'estado' => ['required', 'string', Rule::in(CambioDeEstado::BOTONES_DEL_REPARTIDOR)],
            ...FotosDeEvidencia::reglasDelRepartidor($this->input('estado')),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'estado.required' => self::NO_ES_UN_BOTON,
            'estado.string' => self::NO_ES_UN_BOTON,
            'estado.in' => self::NO_ES_UN_BOTON,
            ...FotosDeEvidencia::mensajesDelRepartidor($this->input('estado')),
        ];
    }

    /**
     * Las fotos de evidencia del botón, en el orden en que las mandó la app: las de la recolección con Recolectado, las
     * de la entrega con Entregado; vacía con En tránsito.
     *
     * @return list<UploadedFile>
     */
    public function fotosDeEvidencia(): array
    {
        $fotos = in_array($this->validated('estado'), [EstadoPedido::RECOLECTADO, EstadoPedido::ENTREGADO], true)
            ? $this->file('fotos')
            : [];

        return is_array($fotos) ? array_values(array_filter($fotos, fn (mixed $foto): bool => $foto instanceof UploadedFile)) : [];
    }
}
