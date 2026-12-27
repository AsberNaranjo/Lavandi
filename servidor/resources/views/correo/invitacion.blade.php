{{-- El correo de la invitación del socio lavandería (alta-lavanderias-E32 y E33). El nombre del producto sale de la configuración. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tu cuenta de socio lavandería en {{ $producto }}</title>
</head>
<body>
    <p>Hola{{ $nombre ? ' '.$nombre : '' }}:</p>
    <p>La administración de {{ $producto }} te dio de alta como socio lavandería.</p>
    <p>Primero crea tu contraseña:</p>
    <p><a href="{{ $enlace }}">Crear mi contraseña</a></p>
    <p>El enlace vence en {{ $minutos }} minutos y sirve una sola vez. Si vence, pide otro en la app con "¿Olvidaste tu contraseña?".</p>
    <p>Después entra a la app con tu correo y tu contraseña, y registra tu lavandería: nombre, dirección, foto, servicios, precios y horario. Cuando la administración la revise y le dé de alta, empezará a recibir pedidos.</p>
    <p>Si no esperabas este correo, ignóralo: sin contraseña nadie entra a la cuenta.</p>
    <p>Si el enlace no abre, copia esta dirección en tu navegador:<br>{{ $enlace }}</p>
</body>
</html>
