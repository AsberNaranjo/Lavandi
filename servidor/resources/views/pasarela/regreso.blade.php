{{--
    La página a la que regresa el checkout de la pasarela cuando el entorno no tiene dirección de regreso a la app
    (PASARELA_REGRESO; App\Http\Controllers\RegresoDelCheckoutController; ADR-0024). Mínima, sin la marca escrita: el
    nombre del producto sale de la configuración. No dice si el pago se hizo: eso lo dice la app al consultar el cobro.
--}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Regresa a la app · {{ config('app.name') }}</title>
    <style>
        body { font-family: system-ui, sans-serif; line-height: 1.5; margin: 0; padding: 16px; }
        main { max-width: 28rem; margin: 0 auto; }
    </style>
</head>
<body>
    <main>
        <h1>Regresa a la app</h1>
        <p>Cierra esta página y vuelve a la app: ahí verás si tu pago quedó confirmado.</p>
    </main>
</body>
</html>
