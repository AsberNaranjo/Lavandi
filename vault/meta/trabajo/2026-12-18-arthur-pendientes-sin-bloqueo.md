---
estado: vigente
grado: B
fuente: sesión de Arthur Naranjo del 2026-12-18; commits 92b97a27 a 12e9c578
fecha: 2026-12-18
dueño: Arthur Naranjo
rama: feat/app-pendientes-sin-bloqueo
situacion: en-curso
toca: openspec/changes/ (administracion, administracion-en-la-app, avisos, estados-del-pedido, exportacion, pago, pedidos-de-la-lavanderia, publicacion, repartidor), movil/src/administracion/tablero/, movil/src/avisos/, servidor/app/Cobro/PasarelaStripe.php, vault/meta/deuda/DD-139.md
---
# Las tareas que no esperaban a nadie

**Para qué.** De las 77 tareas sin marcar, 12 no dependían del cliente, de Nadir ni de un trámite (C-309: "ya tenemos
que finalizar esto"). Cinco ya estaban hechas y siete eran trabajo.

| Tarea | Cómo quedó |
|---|---|
| pedidos-de-la-lavanderia 3.1, administracion-en-la-app 21.8 y 22.9, exportacion 1.3, avisos 5.4 | Ya hechas: se marcaron después de correr sus pruebas |
| estados-del-pedido 6.6 | Hecha: el ciclo completo por la API, de la búsqueda a la entrega |
| publicacion 5.1 | Hecha. La prueba encontró que en producción sí cobraba una llave de prueba de Stripe; ya no |
| administracion 2.3 | Hecha: el cancelado sale del monitoreo |
| administracion-en-la-app 24.16 | Hecha: el tablero dice cuántos usuarios activos hubo en el mes |
| administracion-en-la-app 21.11 | Hecha: el cancelado sale también del monitoreo de la app. DD-016 ya estaba cerrada |
| repartidor 3.5 | Hecha: tocar el aviso de un pedido asignado abre la lista |
| pago 3.3 | Abierta: falta ver el regreso del pago en un iPhone (DD-069) |
| direcciones 3.5 | Abierta: espera [[DD-139]], que ya tiene lo que dicen los términos de Google |

**Lo que sigue siendo provisional.** El ciclo completo, los usuarios activos, las comisiones y el aviso al repartidor usan
la lectura provisional de DD-012, DD-014, DD-020, DD-022, DD-054, DD-083 y DD-111, que siguen abiertas.

**Vista en el emulador (2026-12-18).** La tarjeta "Usuarios activos" dice 1, la única cuenta de cliente con actividad en
diciembre en la base de prueba, y al tocarla abre los indicadores en Usuarios.

**Sin comprobar.** El aviso en un teléfono de verdad espera las llaves de Firebase.

**Orden para unir.** Sale de `feat/app-seguimiento-como-la-lamina` ([[2026-12-18-arthur-seguimiento-como-la-lamina]]): su
pull request va después del de esa rama.
