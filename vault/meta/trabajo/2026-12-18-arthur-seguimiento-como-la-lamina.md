---
estado: vigente
grado: B
fuente: sesión de Arthur Naranjo del 2026-12-18; commit b36a3673
fecha: 2026-12-18
dueño: Arthur Naranjo
rama: feat/app-seguimiento-como-la-lamina
situacion: en-curso
toca: openspec/changes/estados-del-pedido/, openspec/changes/perfil-de-lavanderia/, movil/src/piezas/SeguimientoDelPedido.tsx, movil/src/estados/, movil/src/alta-lavanderias/formulario.ts, servidor/database/migrations/
---
# El seguimiento como la lámina, y la tintorería por su nombre

**Para qué.** La presentación para lavanderías socias enseña el seguimiento del pedido con piezas que la app no tenía.
Arthur aprobó agregarlas, con sus cinco frases, y llamar "Lavado en seco (tintorería)" al lavado en seco (C-309,
`acta-2026-12-18-repartidores-de-la-lavanderia.md`, en la rama `repartidores-de-la-lavanderia/lavandi`).

**Toca.** Los escenarios nuevos estados-E33 (la barra y la frase), estados-E34 (hace cuánto se consultó) y
perfil-lavanderia-E19 (el nombre), con su código y una migración que cambia solo el nombre del servicio. Sale de
`feat/repartidor-fotos-de-entrega` ([[2026-12-17-arthur-fotos-de-la-entrega]]): su pull request va después del de esa
rama. Al unirla hay que correr `php artisan migrate`.

**Comprobado en el emulador** (`lavandi`, Android 15, 2026-12-18), con el APK de `b36a3673` y la base de prueba:

| Pedido de prueba | Qué se vio |
|---|---|
| Confirmado | El primer tramo en azul, su frase y "Actualizado hace 2 s · se consulta cada 30 s" |
| Entregado | Cuatro tramos en verde con palomita, "Entregamos tu ropa. Gracias por tu pedido." |
| Cancelado | Dos tramos, Confirmado y Cancelado, sin frase |
| Rechazado | Un tramo en verde y cuatro en gris, sin frase, con el motivo y la devolución abajo |
| Elegir servicio | "Lavado en seco (tintorería)", con su precio por kilo |

Recolectado, En proceso y Listo se comprobaron solo con las pruebas automáticas. En iPhone no se ha visto.

**Sin comprobar.** El recorrido de Maestro de los 60 segundos (`movil/.maestro/estados/cambio-en-60-segundos.yaml`) usa
esta pantalla, que ahora cambia cada segundo. Maestro no está instalado en esta PC. `uiautomator dump` ya no logró leer
la pantalla, al parecer porque espera a que se quede quieta: hay que correr ese recorrido antes de usarlo como evidencia
de A43-3.

**Al terminar.** `situacion: terminada`, enlace al pull request y a lo que produjo. La nota se queda como historial.
