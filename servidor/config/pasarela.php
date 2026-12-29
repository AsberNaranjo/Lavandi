<?php

/*
|--------------------------------------------------------------------------
| La pasarela de pago
|--------------------------------------------------------------------------
|
| openspec/changes/pago/ (pago-E17); ADR-0024 y ADR-0012. Cuál pasarela cobra y con qué llave sale del .env de cada
| entorno, nunca del código: en local y en prueba, la de su sandbox; en producción, la de la cuenta de EL CLIENTE
| (NSV-2026-001-v8.pdf:34:ANEXO B, Sección B.11).
|
*/

return [

    /*
     * El código de la pasarela que cobra en este entorno, el mismo que se guarda en pagos.pasarela (App\Cobro\Pasarelas):
     * - stripe (ADR-0024), en todos los entornos; si cobra en su sandbox o en producción lo dice su llave;
     * - simulada, la de local y las pruebas, que no llama a ningún proveedor y que el código no usa en otro entorno.
     * Vacío o con una que no existe, el pago no está disponible: la API responde 503.
     */
    'pasarela' => env('PASARELA'),

    /*
     * Stripe (App\Cobro\PasarelaStripe; ADR-0024), la que reemplaza a Conekta por la Orden de Cambio que Arthur declara
     * autorizada (C-254, C-277). En local y en prueba, las llaves del sandbox; en producción, las de la cuenta de EL
     * CLIENTE (ADR-0012; NSV-2026-001-v8.pdf:34:ANEXO B, Sección B.11).
     * - llave: la secreta (o una restringida con los permisos de Checkout), que autentica cada petición a su API. Sin
     *   ella, o con una de prueba en producción, Stripe no crea sesiones (publicacion-E14).
     * - llave_avisos: la de firma del endpoint de avisos, con la que se comprueba la cabecera Stripe-Signature de cada
     *   aviso (pago-E09). Sin ella, ningún aviso es auténtico y el webhook responde 503.
     * La llave publicable no se usa: la tarjeta se escribe en el checkout de Stripe, no en la app.
     */
    'stripe' => [
        'llave' => env('PASARELA_STRIPE_LLAVE'),
        'llave_avisos' => env('PASARELA_STRIPE_LLAVE_AVISOS'),
    ],

    /*
     * La pasarela simulada (App\Cobro\PasarelaSimulada). Su llave autentica cada petición que se le hace y firma los
     * avisos simulados; es de prueba, pero vive en el .env como cualquier llave. Sin ella, la simulada no crea órdenes.
     */
    'simulada' => [
        'llave' => env('PASARELA_SIMULADA_LLAVE'),
    ],

    /*
     * La dirección de regreso a la app desde el checkout: el esquema de la app, el mismo identificador de la app que
     * usa movil/app.config.ts, seguido de la ruta de regreso, como "<identificador>://pago". Sale del entorno, nunca
     * del código, porque lleva el identificador de la app (CLAUDE.md §5). La app la usa para abrir el checkout dentro
     * de ella y saber cuándo volvió; volver no confirma ningún pago (pago-E07). Al checkout de Stripe se le da la
     * página del servidor que redirige a ella (/pasarela/regreso; ADR-0024). Vacía, esa página y la de checkout de
     * desarrollo le dicen a la persona que regrese a la app.
     */
    'regreso' => env('PASARELA_REGRESO'),

];
