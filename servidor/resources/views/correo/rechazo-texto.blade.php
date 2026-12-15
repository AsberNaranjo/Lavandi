{{-- La versión en texto del correo del pedido que la lavandería rechazó (avisos-E23). --}}
Hola:

La lavandería {!! $lavanderia !!} no pudo tomar tu pedido de {!! $producto !!}.

Folio: {!! $folio !!}
@if ($motivo)

Lo que nos dijo la lavandería: {!! $motivo !!}
@endif
@if ($devolucion)

{!! $devolucion !!}
@endif

Puedes hacer otro pedido con otra lavandería cuando quieras.
