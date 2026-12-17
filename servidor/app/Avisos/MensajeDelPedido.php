<?php

namespace App\Avisos;

use App\Models\Pedido;

/**
 * Arma el mensaje de Firebase Cloud Messaging de un cambio de estado del pedido: el objeto message de la API HTTP v1,
 * sin el token, que pone el canal (App\Avisos\Fcm\CanalDeFcm).
 *
 * Todo mensaje lleva en data el pedido, por su identificador público, y el código de su estado nuevo, para que la app
 * adelante la consulta del seguimiento (ADR-0007). FCM pide que cada valor de data sea texto.
 *
 * Si el estado es uno de los momentos de aviso (config/avisos.php, avisos.momentos) o una de las excepciones que se
 * avisan, como el rechazo (avisos.excepciones; avisos-E22), el mensaje es además un aviso visible, con la parte de
 * Android y la de iPhone, cada una con su título y su texto de la configuración (avisos-E16). Si no, lleva solo los
 * datos y el teléfono no muestra nada (avisos-E14).
 */
final class MensajeDelPedido
{
    /** El tipo de mensaje que la app reconoce en data. */
    public const CAMBIO_DE_ESTADO = 'cambio_de_estado';

    /**
     * El título y el texto del aviso visible de ese estado: el de su momento, de la lista de config/avisos.php, la única
     * (ADR-0008), o el de su excepción; null si no se avisa.
     *
     * @return array{titulo: string, texto: string}|null
     */
    private static function avisoDelEstado(string $estado): ?array
    {
        $aviso = config("avisos.momentos.{$estado}") ?? config("avisos.excepciones.{$estado}");

        return is_array($aviso) ? $aviso : null;
    }

    /**
     * @return array<string, mixed>
     */
    public static function armar(Pedido $pedido, string $estado): array
    {
        $datos = [
            'tipo' => self::CAMBIO_DE_ESTADO,
            'pedido' => (string) $pedido->id_publico,
            'estado' => $estado,
        ];

        $aviso = self::avisoDelEstado($estado);

        return $aviso !== null
            ? ['data' => $datos, ...self::avisoVisible($pedido, $aviso)]
            : ['data' => $datos, ...self::soloDatos()];
    }

    /**
     * Un cambio que no es momento: el teléfono no muestra nada; la app, si está abierta, consulta el estado
     * (avisos-E14; ADR-0007). En iPhone, content-available la despierta en segundo plano.
     *
     * @return array<string, mixed>
     */
    private static function soloDatos(): array
    {
        return [
            'android' => ['priority' => 'high'],
            'apns' => [
                'headers' => ['apns-push-type' => 'background', 'apns-priority' => '5'],
                'payload' => ['aps' => ['content-available' => 1]],
            ],
        ];
    }

    /**
     * El aviso de un momento, con la parte de Android y la de iPhone, cada una con su título y su texto (avisos-E16).
     *
     * @param  array{titulo: string, texto: string}  $momento
     * @return array<string, mixed>
     */
    private static function avisoVisible(Pedido $pedido, array $momento): array
    {
        $titulo = self::conFolio((string) $momento['titulo'], $pedido);
        $texto = self::conFolio((string) $momento['texto'], $pedido);

        return [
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
