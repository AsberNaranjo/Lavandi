{{--
    La página de desarrollo para guardar una tarjeta de prueba en la pasarela simulada, como el checkout de Stripe en modo
    setup (perfil-usuario-E19). Solo existe en local y en las pruebas: no es una pantalla del producto ni lleva la marca.
    No tiene campos de tarjeta: guarda siempre la misma de prueba.
--}}
@extends('desarrollo.pagina')

@section('titulo', 'Guardar tarjeta (simulada)')

@section('contenido')
    <p class="aviso">Página de desarrollo: ninguna pasarela real guarda aquí una tarjeta.</p>
    @if ($tarjetas === [])
        <p>Este cliente todavía no tiene tarjetas guardadas.</p>
    @else
        <p>Tarjetas guardadas:</p>
        <ul>
            @foreach ($tarjetas as $tarjeta)
                <li>{{ $tarjeta->marca }} terminación {{ $tarjeta->ultimos4 }}</li>
            @endforeach
        </ul>
    @endif
    @error('resultado')
        <p class="error">{{ $message }}</p>
    @enderror
    <form method="post" action="{{ route('desarrollo.pasarela.tarjeta.resultado', $cliente) }}">
        @csrf
        <button type="submit" name="resultado" value="guardar">Guardar la tarjeta de prueba (visa 4242)</button>
        <button type="submit" name="resultado" value="cancelar">Cancelar</button>
    </form>
@endsection
