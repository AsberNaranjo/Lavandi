---
estado: vigente
grado: B
fuente: recorrido a mano de la app en el emulador lavandi (Android 15) el 2026-12-17, contra el servidor local y Stripe en modo de prueba; horas, pagos y devoluciones leídos de la base; capturas en evidencias/estados/recorrido-completo-en-emulador-2026-12-17/
fecha: 2026-12-17
dueño: Arthur Naranjo
---
# Evidencia: el recorrido completo del pedido, de punta a punta, en el emulador de Android

El pedido se hizo, se pagó, se recogió, se entregó y se calificó desde la app, con las tres cuentas que intervienen
(cliente, lavandería y repartidor) y sin ningún error que lo impidiera. El contrato pide que el recorrido "elegir
lavandería, agendar, pagar y dar seguimiento" se complete así (criterio A43-2 de [[trazabilidad-criterio-test]]).

**Lo que acredita y lo que no.** Acredita que el recorrido funciona en Android, en un emulador, con pago de prueba.
**No cierra el criterio A43-2 ni la tarea 6.7 de `estados-del-pedido` (estados-E22):**
- falta en un teléfono real y en iPhone (DD-069);
- falta el flujo de Maestro y el video de cada plataforma: aquí se manejó la app a mano, con capturas;
- no se probó el pago en OXXO desde la app. Lo del servidor está en [[pago-stripe-sandbox-2026-12-14]];
- el correo se escribió en el registro del servidor, no se envió: Gmail rechaza la contraseña que hay en el `.env`.

## Los cinco pedidos

Los cinco son iguales: 6 camisas normales y 2 de mezclilla, 2.71 kg, lavado estándar a $10.00 el kilo, $27.10. Las horas
son las de la plaza (UTC−6).

| Folio | Qué se probó | Pagado | Cómo terminó |
|---|---|---|---|
| 4G46TCZ0 | Recorrido completo con tarjeta nueva, guardándola | 03:59:49 | Entregado a las 04:10:11 y calificado: 5 la lavandería, 4 el repartidor |
| HP8FH6RH | Repetir pedido, cerrar el pago sin pagar, reintentar y pagar con la tarjeta guardada | 04:14:54 | Cancelado por el cliente a las 04:19:01; devolución hecha en Stripe de prueba a las 04:19:03 |
| 6BKAC0AK | Las correcciones de cancelar, de la letra y de la lista del repartidor | 04:37:05 | Entregado a las 04:39:56 |
| WW3SP254 | El pago con la pestaña en la ventana de la app | 04:46:53 | Aceptado; el repartidor lo rechazó con motivo, y la lavandería lo ve y puede asignar a otro |
| NP37MPAW | Pagar un pedido que quedó "Por pagar", desde Mis pedidos | 04:55:56 | Rechazado por la lavandería con motivo a las 04:58:24; devolución hecha a las 04:58:26 |

Los 10 avisos de Stripe que quedaron en el registro respondieron 200, y el pedido se confirmó solo en los cinco casos.

## Lo que se vio en cada parte

- **Cliente:** bienvenida, inicio de sesión y su error, permiso de ubicación, mapa con 3 lavanderías, lista, perfil,
  prendas, horario, dirección, resumen, pago, confirmación, seguimiento con sus cinco pasos y hora, calificación, repetir
  pedido, cancelar, y agregar y quitar tarjetas.
- **Los mensajes de error ayudan:** sin dirección, dirección fuera de la zona, pago sin terminar y sin conexión con el
  servidor dicen qué pasó y dejan intentar de nuevo.
- **Lavandería:** aceptar, rechazar con motivo, asignar y reasignar repartidor, y marcar En proceso, Listo y en proceso
  de entrega.
- **Repartidor:** antes de aceptar ve solo la colonia; después, la dirección completa. Aceptar, rechazar con motivo, foto
  al recoger y al entregar (también negando el permiso de la cámara), historial y estadísticas.

## Las cuatro fallas que salieron, ya corregidas

Las cuatro son de la app, van en la rama `fix/movil-recorrido-en-emulador` con su prueba y se volvieron a ver en
pantalla con el APK corregido.

| Qué se veía mal | Qué se hizo | Commit |
|---|---|---|
| Al cancelar, la app decía "hasta las 09:30" sin decir de qué día | Dice el día y la hora (estados-E31) | `9a2f11f5` |
| Después de entregar, la lista del repartidor quedaba desplazada y sin título | Se ve desde arriba | `fb400072` |
| 27 textos salían con la letra del teléfono, no con la de la marca | Llevan la letra de la marca, y una prueba revisa todo el código | `c7b26104` |
| En Android, la página de pago seguía abierta por detrás después de pagar, con la tarjeta escrita | Se abre en la ventana de la app y se cierra al volver (pago-E02) | `508dad7c` |

### La página de pago: las dos formas, comparadas

| Qué pasa | Ventana aparte (como estaba) | Ventana de la app (como quedó) |
|---|---|---|
| Al terminar de pagar | Sigue abierta por detrás, con la tarjeta a la vista | Se cierra |
| Salir a otra app y volver por Recientes | No se probó; la página sale en Recientes aparte de la app | La página sigue donde iba |
| Salir y volver por el ícono | "No se completó el pago", con "Intentar de nuevo"; la página vieja queda en Recientes | "No se completó el pago", con "Intentar de nuevo"; la página vieja se cierra |

El detalle y cómo revertirlo: `openspec/changes/pago/design.md`, decisión 16.

## El entorno

| Pieza | Cuál |
|---|---|
| Teléfono | El emulador `lavandi`, un Pixel 7 con Android 15, de [[correr-la-app-en-local]], sección 5 |
| App | APK local de producción con el paquete `mx.ejemplo.desarrollo`: primero el del commit `6f1e45bc`, después el de cada corrección |
| Servidor | `php artisan serve` en `127.0.0.1:8000` y `queue:work`, con una copia de la base de desarrollo; el emulador llega por `adb reverse tcp:8000 tcp:8000` |
| Pago | Stripe en modo de prueba, tarjetas de prueba 4242 y 4444; los avisos llegan con `stripe listen` |
| Cuentas | `persona.tarjeta@ejemplo.com`, `lavanderia.centro@ejemplo.com` y `repartidor.durango.centro@ejemplo.com`, ficticias, de los sembradores de desarrollo |

## Los archivos

En `recorrido-completo-en-emulador-2026-12-17/`, cinco hojas de capturas. Solo traen datos de prueba:

- `1-cliente-pide-y-paga.jpg`
- `2-lavanderia-y-repartidor.jpg`
- `3-seguimiento-y-despues.jpg`
- `4-correcciones.jpg`: antes y después de las tres primeras fallas.
- `5-rechazos-y-pagina-de-pago.jpg`: los dos rechazos, y la página de pago antes y después.
