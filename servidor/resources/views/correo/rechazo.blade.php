{{-- El correo del pedido que la lavandería rechazó (avisos-E23). El nombre del producto sale de la configuración. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $producto }}: la lavandería no pudo tomar tu pedido {{ $folio }}</title>
</head>
<body>
    <p>Hola:</p>
    <p>La lavandería {{ $lavanderia }} no pudo tomar tu pedido de {{ $producto }}.</p>
    <p>Folio: <strong>{{ $folio }}</strong></p>
    @if ($motivo)
        <p>Lo que nos dijo la lavandería: {{ $motivo }}</p>
    @endif
    @if ($devolucion)
        <p>{{ $devolucion }}</p>
    @endif
    <p>Puedes hacer otro pedido con otra lavandería cuando quieras.</p>
</body>
</html>
