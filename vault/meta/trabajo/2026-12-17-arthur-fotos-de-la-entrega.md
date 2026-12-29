---
estado: vigente
grado: B
fuente: sesión de Arthur Naranjo del 2026-12-17, probando la app del repartidor en su teléfono
fecha: 2026-12-17
dueño: Arthur Naranjo
rama: feat/repartidor-fotos-de-entrega
situacion: en-curso
toca: openspec/changes/repartidor/, movil/src/repartidor/, movil/src/estados/, movil/src/piezas/RecoleccionConFotos.tsx, servidor/app/Pedidos/FotosDeEvidencia.php, servidor/config/fotos.php, vault/meta/actas/
---
# Al entregar, de una a tres fotos

**Para qué.** Arthur probó la app del repartidor en su teléfono (Xiaomi, Android 14) y, al marcar Entregado, "Tomar
otra" reemplazaba la foto anterior. Pidió hasta tres, con una basta ([[acta-2026-12-17-fotos-de-la-entrega]], C-305).
El contrato guarda "las evidencias de entrega" (`NSV-2026-001-v8.pdf:20:ANEXO A, Sección A.3`); que sean obligatorias
y solo con la cámara sigue siendo C-263.

**Toca.** La spec del repartidor (repartidor-E23, E24 y el nuevo E45; tareas 1.13 y 2.12), la petición y las fotos de
evidencia del servidor, y la pantalla de la entrega de la app, que ahora usa la pieza de varias fotos de la
recolección. Sale de `fix/movil-recorrido-en-emulador` ([[2026-12-17-arthur-recorrido-en-emulador]]), para que el APK
de prueba lleve también sus cuatro correcciones: su pull request va después del de esa rama.

**Comprobado.** Las pruebas de evidencia, estados y asignación del repartidor, y las de estados y pedidos de la
lavandería en el servidor (las que fallaron por mandar el campo viejo `foto` se pasaron a `fotos`); las del repartidor,
fotos y estados en la app; tipos, lint, Pint, marca, secretos y `openspec validate --all`. Commit `6dfe4153`.

**Al terminar.** `situacion: terminada`, enlace al pull request y a lo que produjo. La nota se queda como
historial.
