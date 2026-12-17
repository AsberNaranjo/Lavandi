{{--
    Lo que muestra la página de desarrollo para guardar una tarjeta después de un botón, cuando no hay dirección de regreso
    a la app en la configuración (PASARELA_REGRESO).
--}}
@extends('desarrollo.pagina')

@section('titulo', $guardada ? 'Tarjeta guardada' : 'Sin cambios')

@section('contenido')
    <p>Regresa a la app: ella vuelve a pedir tus tarjetas.</p>
@endsection
