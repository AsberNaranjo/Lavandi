<?php

namespace App\Avisos;

use App\Models\Pedido;

/**
 * Arma el mensaje de Firebase Cloud Messaging del aviso de un pedido asignado al repartidor (repartidor-E14; avisos-E20):
 * el objeto message de la API HTTP v1, sin el token, que pone el canal (App\Avisos\Fcm\CanalDeFcm).
 *
 * Lleva en data el pedido, por su identificador público, con su propio tipo, para que la app no lo tome por un cambio de
 * estado del seguimiento del usuario; y la parte visible de Android y de iPhone, con el título y el texto de
 * config/avisos.php (avisos.asignacion). FCM pide que cada valor de data sea texto.
 */
final class MensajeDeAsignacion
{
    /** El tipo de mensaje que la app reconoce en data. */
    public const PEDIDO_ASIGNADO = 'pedido_asignado';

    /**
     * @return array<string, mixed>
     */
    public static function armar(Pedido $pedido): array
    {
        $titulo = self::conFolio((string) config('avisos.asignacion.titulo'), $pedido);
        $texto = self::conFolio((string) config('avisos.asignacion.texto'), $pedido);

        return [
            'data' => ['tipo' => self::PEDIDO_ASIGNADO, 'pedido' => (string) $pedido->id_publico],
            'android' => [
                'priority' => 'high',
                'notification' => ['title' => $titulo, 'body' => $texto],
            ],
            'apns' => [
                'headers' => ['apns-push-type' => 'alert', 'apns-priority' => '10'],
                'payload' => [
                    'aps' => [
                        'alert' => ['title' => $titulo, 'body' => $texto],
                        'sound' => 'default',
                    ],
                ],
            ],
        ];
    }

    private static function conFolio(string $texto, Pedido $pedido): string
    {
        return strtr($texto, [':folio' => (string) $pedido->folio]);
    }
}
