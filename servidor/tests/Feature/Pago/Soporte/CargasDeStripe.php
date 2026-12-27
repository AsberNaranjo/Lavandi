<?php

namespace Tests\Feature\Pago\Soporte;

/**
 * Las cargas de Stripe con que se prueba App\Cobro\PasarelaStripe (ADR-0024): lo que responde su API y lo que mandan sus
 * avisos.
 *
 * GRADO E, SIN VERIFICAR. Ninguna es una captura: salen de la documentación pública de Stripe, consultada el
 * 2026-12-12 (las fuentes van en cada una), recortadas a lo que lee el servidor y con los mismos nombres de campos. Las
 * llaves del sandbox no están en este repositorio y ninguna prueba las usa. Los avisos reales del sandbox, capturados el
 * 2026-12-14 (tarea 3.3), están en Soporte/CapturasDeStripe/ y los prueba Tests\Feature\Pago\CapturasDeStripeTest; estas
 * cargas se quedan para lo que el sandbox no da a voluntad: errores de la API, firmas falsas y páginas largas de sesiones.
 *
 * Los montos van en centavos y las fechas en segundos desde 1970, como en la documentación. Ninguna lleva una llave: el
 * verificador de secretos revisa también las pruebas.
 */
final class CargasDeStripe
{
    /** La sesión de Checkout de los ejemplos de la documentación (docs.stripe.com/api/checkout/sessions/object). */
    public const SESION = 'cs_test_a11YYufWQzNY63zpQ6QSNRQhkUpVph4WRmzW0zWJO2znZKdVujZ0N0S22u';

    /** La URL de esa sesión, recortada: en la documentación sigue un fragmento largo después de #. */
    public const URL_DEL_CHECKOUT = 'https://checkout.stripe.com/c/pay/cs_test_a11YYufWQzNY63zpQ6QSNRQhkUpVph4WRmzW0zWJO2znZKdVujZ0N0S22u';

    /** El PaymentIntent de los ejemplos de la documentación (docs.stripe.com/api/payment_intents/object). */
    public const PAGO = 'pi_3MtwBwLkdIwHu7ix28a3tqPa';

    /** La página del vale de OXXO de un pago en efectivo que espera. Inventada: la documentación no trae un ejemplo. */
    public const URL_DEL_VALE = 'https://payments.stripe.com/oxxo/voucher/test_YWNjdF8xTW9ja1ZhbGU';

    /**
     * La sesión de Checkout, la que responden POST /v1/checkout/sessions y GET /v1/checkout/sessions/{id}.
     *
     * Grado E, SIN VERIFICAR: docs.stripe.com/api/checkout/sessions/create y /object, consultadas el 2026-12-12. url "solo
     * está presente cuando la sesión está activa"; status es open, complete o expired; payment_status es paid, unpaid o
     * no_payment_required; payment_intent es null hasta que la sesión se confirma.
     *
     * @param  array<string, string>  $metadata
     * @param  array<string, mixed>|string|null  $pago  el payment_intent: su id, el objeto expandido o null
     * @return array<string, mixed>
     */
    public static function sesion(
        string $id = self::SESION,
        int $centavos = 18000,
        string $estado = 'open',
        string $estadoDelPago = 'unpaid',
        ?int $venceEn = 1679686615,
        array $metadata = [],
        array|string|null $pago = null,
        int $creadaEn = 1679600215,
    ): array {
        return [
            'id' => $id,
            'object' => 'checkout.session',
            'amount_subtotal' => $centavos,
            'amount_total' => $centavos,
            'created' => $creadaEn,
            'currency' => 'mxn',
            'customer_email' => 'persona@ejemplo.com',
            'expires_at' => $venceEn,
            'livemode' => false,
            'metadata' => $metadata,
            'mode' => 'payment',
            'payment_intent' => $pago,
            'payment_method_types' => ['card', 'oxxo'],
            'payment_status' => $estadoDelPago,
            'status' => $estado,
            'ui_mode' => 'hosted_page',
            'url' => $estado === 'open' ? self::URL_DEL_CHECKOUT : null,
        ];
    }

    /**
     * Un PaymentIntent expandido dentro de la sesión.
     *
     * Grado E, SIN VERIFICAR: docs.stripe.com/api/payment_intents/object, consultada el 2026-12-12. Un pago de OXXO que
     * espera queda en requires_action con next_action.oxxo_display_details (expires_after, hosted_voucher_url y number);
     * si el vale vence, el PaymentIntent "vuelve a ser requires_payment_method" (docs.stripe.com/payments/oxxo/
     * accept-a-payment?payment-ui=checkout).
     *
     * @param  array<string, mixed>|string|null  $cargo  el latest_charge: su id, el objeto expandido o null
     * @param  int  $valeVenceEn  next_action.oxxo_display_details.expires_after; por omisión, el 2100-01-01
     * @return array<string, mixed>
     */
    public static function intentoDePago(
        string $estado = 'succeeded',
        array|string|null $cargo = null,
        ?string $vale = null,
        int $centavos = 18000,
        int $valeVenceEn = 4102444800,
    ): array {
        return [
            'id' => self::PAGO,
            'object' => 'payment_intent',
            'amount' => $centavos,
            'amount_received' => $estado === 'succeeded' ? $centavos : 0,
            'currency' => 'mxn',
            'latest_charge' => $cargo,
            'metadata' => [],
            'next_action' => $vale === null ? null : [
                'type' => 'oxxo_display_details',
                'oxxo_display_details' => [
                    'expires_after' => $valeVenceEn,
                    'hosted_voucher_url' => $vale,
                    'number' => '12345678901234657890123456789012',
                ],
            ],
            'status' => $estado,
        ];
    }

    /**
     * Un cargo expandido dentro del PaymentIntent, con su movimiento del saldo (balance transaction) expandido.
     *
     * Grado E, SIN VERIFICAR: docs.stripe.com/api/charges/object y /api/balance_transactions/object, consultadas el
     * 2026-12-12: amount es el monto bruto y fee la comisión, los dos "en la unidad más chica de la moneda"; created es
     * cuándo se creó.
     *
     * @return array<string, mixed>
     */
    public static function cargo(int $centavos, ?int $comision, int $creadoEn): array
    {
        return [
            'id' => 'ch_3MmlLrLkdIwHu7ix0snN0B15',
            'object' => 'charge',
            'amount' => $centavos,
            'amount_captured' => $centavos,
            'created' => $creadoEn,
            'currency' => 'mxn',
            'paid' => true,
            'status' => 'succeeded',
            'balance_transaction' => $comision === null ? null : [
                'id' => 'txn_3MmlLrLkdIwHu7ix0uke3Ezy',
                'object' => 'balance_transaction',
                'amount' => $centavos,
                'created' => $creadoEn,
                'currency' => 'mxn',
                'fee' => $comision,
                'net' => $centavos - $comision,
                'type' => 'charge',
            ],
        ];
    }

    /**
     * Una página de GET /v1/checkout/sessions: { "object": "list", "data": […], "has_more": … }.
     *
     * Grado E, SIN VERIFICAR: docs.stripe.com/api/checkout/sessions/list y /api/pagination, consultadas el 2026-12-12: las
     * listas van "en orden cronológico inverso" y la siguiente página se pide con starting_after igual al id del último.
     *
     * @param  list<array<string, mixed>>  $sesiones
     * @return array<string, mixed>
     */
    public static function paginaDeSesiones(array $sesiones, bool $hayMas): array
    {
        return ['object' => 'list', 'url' => '/v1/checkout/sessions', 'has_more' => $hayMas, 'data' => $sesiones];
    }

    /**
     * Un evento de Stripe, como llega al webhook: { "id": "evt_…", "object": "event", "type": …, "data": { "object": … } }.
     *
     * Grado E, SIN VERIFICAR: docs.stripe.com/api/events/object y /webhooks, consultadas el 2026-12-12.
     *
     * @param  array<string, mixed>  $objeto
     */
    public static function evento(string $tipo, array $objeto, string $id = 'evt_1NG8Du2eZvKYlo2CUI79vXWy'): string
    {
        return (string) json_encode([
            'id' => $id,
            'object' => 'event',
            'api_version' => '2026-11-18.endive',
            'created' => 1686089970,
            'data' => ['object' => $objeto],
            'livemode' => false,
            'pending_webhooks' => 1,
            'request' => ['id' => null, 'idempotency_key' => null],
            'type' => $tipo,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * El PaymentIntent de un intento de pago que falló, como lo trae payment_intent.payment_failed: con su metadata y el
     * error del último intento, que trae la tarjeta con su vencimiento.
     *
     * Grado E, SIN VERIFICAR: docs.stripe.com/api/payment_intents/object (last_payment_error.payment_method.card con
     * brand, last4, exp_month y exp_year), consultada el 2026-12-12.
     *
     * @param  array<string, string>  $metadata
     * @return array<string, mixed>
     */
    public static function intentoFallido(array $metadata, int $centavos = 18000): array
    {
        return [
            'id' => self::PAGO,
            'object' => 'payment_intent',
            'amount' => $centavos,
            'currency' => 'mxn',
            'metadata' => $metadata,
            'status' => 'requires_payment_method',
            'last_payment_error' => [
                'code' => 'card_declined',
                'decline_code' => 'generic_decline',
                'type' => 'card_error',
                'payment_method' => [
                    'id' => 'pm_1NG8Du2eZvKYlo2C2dIhGrJ9',
                    'object' => 'payment_method',
                    'type' => 'card',
                    'card' => ['brand' => 'visa', 'last4' => '0002', 'exp_month' => 8, 'exp_year' => 2027],
                ],
            ],
        ];
    }

    /** El reembolso de los ejemplos de la documentación (docs.stripe.com/api/refunds/object). */
    public const REEMBOLSO = 're_1Nispe2eZvKYlo2Cd31jOCgZ';

    /**
     * El reembolso que responde POST /v1/refunds, y el objeto de los avisos refund.created, refund.updated y
     * refund.failed, con la metadata que se le pidió guardar.
     *
     * Grado E, SIN VERIFICAR: docs.stripe.com/api/refunds/create y /api/refunds/object, consultadas el 2026-12-14, y
     * /api/events/types, consultada el 2026-12-15. status es pending, requires_action, succeeded, failed o canceled;
     * amount va en centavos.
     *
     * @param  array<string, string>  $metadata
     * @return array<string, mixed>
     */
    public static function reembolso(string $estado = 'succeeded', int $centavos = 18000, array $metadata = [], string $id = self::REEMBOLSO): array
    {
        return [
            'id' => $id,
            'object' => 'refund',
            'amount' => $centavos,
            'charge' => 'ch_3MmlLrLkdIwHu7ix0snN0B15',
            'created' => 1692942318,
            'currency' => 'mxn',
            'metadata' => $metadata,
            'payment_intent' => self::PAGO,
            'reason' => 'requested_by_customer',
            'status' => $estado,
        ];
    }

    /** El cliente de los ejemplos de la documentación (docs.stripe.com/api/customers/object). */
    public const CLIENTE = 'cus_9s6XKzkNRiz8i3';

    /** La tarjeta de los ejemplos de la documentación (docs.stripe.com/api/payment_methods/customer_list). */
    public const TARJETA = 'pm_1NVChw2eZvKYlo2CHxiM5E2E';

    /** La URL de una sesión de Checkout en modo setup, recortada como la del cobro. */
    public const URL_DEL_GUARDADO = 'https://checkout.stripe.com/c/setup/cs_test_c1Setup0Guardado0De0Tarjeta';

    /**
     * El cliente que responde POST /v1/customers, recortado a lo que lee el servidor.
     *
     * Grado E, SIN VERIFICAR: docs.stripe.com/api/customers/create y /api/customers/object, consultadas el 2026-12-15.
     *
     * @param  array<string, string>  $metadata
     * @return array<string, mixed>
     */
    public static function cliente(string $id = self::CLIENTE, string $correo = 'persona@ejemplo.com', array $metadata = []): array
    {
        return ['id' => $id, 'object' => 'customer', 'email' => $correo, 'metadata' => $metadata, 'livemode' => false];
    }

    /**
     * Un método de pago con tarjeta, como sale en GET /v1/customers/{id}/payment_methods y en la respuesta de
     * POST /v1/payment_methods/{id}/detach (con customer en null).
     *
     * Grado E, SIN VERIFICAR: docs.stripe.com/api/payment_methods/customer_list y /api/payment_methods/detach,
     * consultadas el 2026-12-15. card trae brand, last4, exp_month y exp_year; nunca el número ni el código de seguridad.
     *
     * @return array<string, mixed>
     */
    public static function tarjeta(
        string $id = self::TARJETA,
        string $marca = 'visa',
        string $ultimos4 = '4242',
        int $mes = 12,
        int $anio = 2034,
        ?string $cliente = self::CLIENTE,
    ): array {
        return [
            'id' => $id,
            'object' => 'payment_method',
            'allow_redisplay' => 'always',
            'card' => [
                'brand' => $marca,
                'country' => 'US',
                'exp_month' => $mes,
                'exp_year' => $anio,
                'fingerprint' => 'Xt5EWLLDS7FJjR1c',
                'funding' => 'credit',
                'last4' => $ultimos4,
            ],
            'created' => 1689682128,
            'customer' => $cliente,
            'livemode' => false,
            'type' => 'card',
        ];
    }

    /**
     * La lista de GET /v1/customers/{id}/payment_methods.
     *
     * @param  list<array<string, mixed>>  $tarjetas
     * @return array<string, mixed>
     */
    public static function tarjetas(array $tarjetas, string $cliente = self::CLIENTE): array
    {
        return ['object' => 'list', 'url' => "/v1/customers/{$cliente}/payment_methods", 'has_more' => false, 'data' => $tarjetas];
    }

    /**
     * La sesión de Checkout en modo setup que responde POST /v1/checkout/sessions, recortada.
     *
     * Grado E, SIN VERIFICAR: docs.stripe.com/payments/checkout/save-and-reuse, consultada el 2026-12-15.
     *
     * @return array<string, mixed>
     */
    public static function sesionDeGuardado(string $url = self::URL_DEL_GUARDADO): array
    {
        return [
            'id' => 'cs_test_c1Setup0Guardado0De0Tarjeta',
            'object' => 'checkout.session',
            'customer' => self::CLIENTE,
            'mode' => 'setup',
            'setup_intent' => null,
            'status' => 'open',
            'url' => $url,
        ];
    }

    /**
     * El cuerpo de un error de la API: { "error": { "type": …, "code": …, "message": … } }.
     *
     * Grado E, SIN VERIFICAR: docs.stripe.com/api/errors, consultada el 2026-12-12.
     *
     * @return array<string, mixed>
     */
    public static function error(string $tipo = 'invalid_request_error', ?string $codigo = null, string $mensaje = 'Invalid API Key provided.'): array
    {
        return ['error' => array_filter(['type' => $tipo, 'code' => $codigo, 'message' => $mensaje], fn (?string $valor): bool => $valor !== null)];
    }

    /**
     * La cabecera Stripe-Signature con que Stripe firmaría ese cuerpo con esa llave de avisos en ese instante: t=<segundos>,
     * v1=<HMAC-SHA256 de "<t>.<cuerpo>">, más las entradas que se pidan.
     *
     * Grado E, SIN VERIFICAR: docs.stripe.com/webhooks, "Haz la verificación manual de las firmas de webhook", consultada
     * el 2026-12-12.
     *
     * @param  list<string>  $otras  entradas que se agregan tal cual, como v0=… o una segunda v1=…
     */
    public static function firma(string $cuerpo, string $llaveDeAvisos, int $instante, array $otras = []): string
    {
        return implode(',', ['t='.$instante, 'v1='.hash_hmac('sha256', $instante.'.'.$cuerpo, $llaveDeAvisos), ...$otras]);
    }
}
