Cada tarea va en rojo, verde y refactor: primero el test con el identificador del escenario en su nombre, que falla;
luego el código mínimo que lo pone en verde; al final, la limpieza con el test en verde. Tamaños de S-006: S = 2 h,
M = 5 h, L = 12 h.

## 0. Base de datos (`servidor/`)

- [x] 0.1 historial-E13 y modelo-E01 a modelo-E17 sobre `calificaciones`: migración que la completa con la llave compuesta `(id_pedidos, id_plazas)` hacia `pedidos` (índice y `ON DELETE RESTRICT`), `id_lavanderias` opcional, el `CHECK` de exactamente uno de los dos y los únicos por pedido y calificado; el modelo de Eloquent `Calificacion` (de `perfil-de-lavanderia`) recibe su `belongsTo` hacia `Pedido` con `id_pedidos`. La llave hacia `repartidores` la agrega `repartidor` — test: `servidor/tests/Feature/Historial/MigracionTest.php` y la prueba de esquema de `modelo-de-datos` — tamaño S

## 1. Servidor (`servidor/`)

- [x] 1.1 historial-E01 y historial-E02: API de la lista de pedidos del usuario, con folio, fecha, lavandería y estado, solo los suyos — test: `servidor/tests/Feature/Historial/ListaDePedidosTest.php` — tamaño S
- [x] 1.2 historial-E03 y historial-E04: filtro por rango sobre la fecha del resumen, con los días en la zona horaria de la plaza — test: `servidor/tests/Feature/Historial/FiltroPorFechaTest.php` — tamaño S
- [x] 1.3 historial-E06, historial-E07, historial-E08, historial-E09 e historial-E12: guardar la calificación del servicio de 1 a 5 con comentario opcional, solo sobre pedidos propios, ligada a la lavandería del pedido — test: `servidor/tests/Feature/Historial/CalificacionTest.php` — tamaño S

## 2. App (`movil/`)

- [x] 2.1 historial-E01: pantalla "Mis pedidos" con folio, fecha, lavandería e insignia de estado — test: `movil/__tests__/historial/lista.test.tsx` — tamaño S
- [x] 2.2 historial-E03 e historial-E04: filtro por rango de fechas y mensaje de lista vacía — test: `movil/__tests__/historial/filtro-por-fecha.test.tsx` — tamaño S
- [x] 2.3 historial-E06, historial-E07 e historial-E08: pantalla de calificación con 5 estrellas y comentario opcional — test: `movil/__tests__/historial/calificacion.test.tsx` — tamaño S

## 3. Bloqueadas: no entran al sprint hasta cerrar su fila

3.3 y 3.4 se desbloquearon el 2026-12-15 con C-200 (DD-052), en la rama `feat/calificar-al-repartidor`. 3.1 se construyó
el 2026-12-15 con la lectura provisional de DD-107 (design.md, "Repetir un pedido"), en la rama `feat/pedidos-repetir`.

- [x] 3.1 historial-E05 e historial-E19 a E23 (desbloqueadas con la implementación provisional de DD-107; la DD sigue abierta): repetir un pedido que terminó, con lo que se copia del original revisado contra hoy (`GET /api/pedidos/{id_publico}/repeticion`, `se_puede_repetir` en el historial) y el recorrido normal del pedido nuevo — test: `servidor/tests/Feature/Historial/RepetirPedidoTest.php` y `movil/__tests__/historial/repetir.test.tsx` — tamaño M
- [ ] 3.2 historial-E10 (bloqueada: BR-25): desde qué estado y hasta cuándo se califica — test: `servidor/tests/Feature/Historial/CuandoSeCalificaTest.php` — tamaño S
- [x] 3.3 historial-E11 e historial-E14 a E18 (desbloqueadas: C-200): calificar al repartidor que entregó el pedido, en su fila, una vez y solo el dueño; el historial dice si hay repartidor que calificar; no cuenta para la lavandería; su promedio en sus estadísticas, en su ficha de la administración y en el panel — test: `servidor/tests/Feature/Historial/QuienRecibeLaCalificacionTest.php` — tamaño S
- [x] 3.4 historial-E11, E14, E15 y E16 (desbloqueadas: C-200): una o dos calificaciones en la pantalla, según lo que falte; "Calificar al repartidor" en la tarjeta; el promedio en la ficha de la administración — test: `movil/__tests__/historial/quien-recibe.test.tsx` y `movil/__tests__/administracion/repartidores.test.tsx` — tamaño S

## Horas

- **Listas para entrar** (grupos 0 a 2): 7 S, **14 h**. Antes de alinear con el modelo eran 12 h; la migración de 0.1
  suma 2 h. historial-E12 entra en la tarea 1.3 sin cambiar su tamaño.
- **Bloqueadas** (grupo 3): 4 S, **8 h**, sin cambio. historial-E14 entra en la tarea 3.3.
- **Contra el plan:** el plan de sprints le da 7 h a este cambio (F-A13, M, y F-A14, S). Las listas lo pasan por 7 h
  (antes, por 5 h); con las bloqueadas, por 15 h (antes, por 13 h).
