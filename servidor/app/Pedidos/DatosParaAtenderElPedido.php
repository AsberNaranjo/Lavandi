<?php

namespace App\Pedidos;

use App\Http\Resources\PedidoResource;
use App\Models\EstadoPedido;
use App\Models\Pedido;
use App\Models\PedidoDireccion;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lo mínimo que necesita quien atiende un pedido para ir por la ropa y llevarla: el nombre y el teléfono del cliente, y
 * las dos direcciones completas, con sus referencias y su punto, para abrirlas en el mapa (NSV-2026-001-v8.pdf:17:ANEXO
 * A, Sección A.3, Módulo B #2, y :18, Módulo C #2; :20, "Separación por tipo de usuario": los datos personales, solo a
 * quien atiende el pedido). Lo pidió el coordinador tras la prueba en el teléfono de Arthur del 2026-12-15: la lavandería
 * que aceptaba un pedido no sabía a dónde ir. Es la lectura provisional de DD-022 (qué ve la lavandería del pedido), la
 * recomendación de Claude; la DD sigue abierta.
 *
 * Quién los ve, y desde cuándo:
 *
 * - la lavandería del pedido, desde que lo acepta y mientras lo atiende, de Aceptado a En proceso de entrega
 *   (ESTADOS_DE_LA_LAVANDERIA); antes de aceptarlo, si lo rechaza, si se cancela o ya entregado, ninguno
 *   (pedidos-lavanderia-E04);
 * - el repartidor que aceptó su oferta, mientras el pedido está en curso: la dirección completa ya la veía desde que
 *   aceptaba (repartidor-E10, C-263); el contacto del cliente, desde ahora, con la misma regla (repartidor-E43).
 *
 *     "cliente": null | { "nombre": "Ana de prueba" | null, "telefono": "6181234567" | null }
 *     "recogida" y "entrega": la copia de la dirección del pedido (PedidoResource::direccion()), con "latitud" y "longitud"
 */
final class DatosParaAtenderElPedido
{
    /** Los estados en que la lavandería ve los datos del cliente: desde que acepta hasta que el pedido sale a entrega. */
    public const ESTADOS_DE_LA_LAVANDERIA = [
        EstadoPedido::ACEPTADO,
        EstadoPedido::RECOLECTADO,
        EstadoPedido::EN_PROCESO,
        EstadoPedido::LISTO,
        EstadoPedido::EN_ENTREGA,
    ];

    /**
     * Lo que se lee del pedido: la cuenta que lo hizo y sus direcciones, con sus coordenadas.
     *
     * @return array<string, mixed>
     */
    public static function relaciones(): array
    {
        return [
            'usuario',
            'direcciones' => fn (HasMany $direcciones) => $direcciones->conCoordenadas(),
        ];
    }

    /** Si la lavandería ve los datos del cliente del pedido, por su estado. Lee el estado ya cargado. */
    public static function laLavanderiaLosVe(Pedido $pedido): bool
    {
        return in_array($pedido->estado->codigo, self::ESTADOS_DE_LA_LAVANDERIA, true);
    }

    /**
     * El nombre y el teléfono de la cuenta que hizo el pedido; los dos vacíos si la cuenta ya no existe.
     *
     * @return array{nombre: string|null, telefono: string|null}
     */
    public static function cliente(Pedido $pedido): array
    {
        return ['nombre' => $pedido->usuario?->nombre, 'telefono' => $pedido->usuario?->telefono];
    }

    /**
     * Las dos direcciones del pedido, completas, y si la entrega es en la misma.
     *
     * @return array{recogida: array<string, mixed>, entrega: array<string, mixed>, entrega_en_la_recogida: bool}
     */
    public static function direcciones(Pedido $pedido): array
    {
        $porTipo = $pedido->direcciones->keyBy('tipo');
        $recogida = PedidoResource::direccion($porTipo[PedidoDireccion::RECOLECCION]);
        $entrega = PedidoResource::direccion($porTipo[PedidoDireccion::ENTREGA]);

        return ['recogida' => $recogida, 'entrega' => $entrega, 'entrega_en_la_recogida' => $recogida === $entrega];
    }
}
