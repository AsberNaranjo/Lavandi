---
estado: vigente
grado: B
fuente: pedido de Arthur del 2026-12-17 ("usalo y retoma"), sobre la bitácora RETOMAR-AQUI.md de su laptop; contrato v8, ANEXO A, Secciones A.3 y A.4.3 (A)
fecha: 2026-12-17
dueño: Arthur Naranjo
rama: fix/movil-recorrido-en-emulador
situacion: en-curso
toca: movil/, openspec/changes/estados-del-pedido/, openspec/changes/pago/, vault/evidencias/estados/, vault/meta/indice.md
---
# Probar el recorrido completo de la app y corregir lo que salga

**Para qué.** Arthur pidió retomar los pendientes de su bitácora: el repartidor, repetir pedido y las tarjetas guardadas
no se habían probado en pantalla. Es el recorrido del criterio A43-2 (`NSV-2026-001-v8.pdf:21:ANEXO A, Sección A.4.3`).

**Toca.** Lo de arriba. La única otra tarea en curso, [[2026-12-01-arthur-reporte-para-el-cliente]], comparte
`vault/meta/indice.md`.

**Lo hecho.**
- El recorrido completo en el emulador de Android, con las tres cuentas y Stripe en modo de prueba, en cinco pedidos:
  [[recorrido-completo-en-emulador-2026-12-17]]. Todo se completó.
- Cuatro fallas de la app corregidas, con su prueba: el día al cancelar (`9a2f11f5`), la lista del repartidor
  (`fb400072`), la letra de 27 textos (`c7b26104`) y la página de pago que no se cerraba en Android (`508dad7c`).

**De paso, en ramas aparte:**
- `fix/servidor-parches-de-seguridad`: `composer audit` daba 83 alertas en 22 paquetes del servidor; quedan en cero. De
  las 2,032 pruebas, 2,030 pasaron tal cual y 2 se ajustaron a Filament 5.12, sin aflojarlas.
- `ci/analisis-estatico`, encima de la anterior: PHPStan corre de verdad en la CI (hallazgo T1 de
  [[auditoria-ub-mode-2026-12-09]]) y un parche nuevo de Expo ya no la tumba.
- `kit/presentaciones-lavandi`: los 2 commits del kit que solo estaban en la laptop. Choca con el PR #8 de Nadir en las
  mismas piezas.
- **El mapa de OpenStreetMap en el panel no se hizo:** la administración vive en la app, que ya lo tiene, y el panel web
  es un respaldo que no se muestra ([[ADR-0022-administracion-en-la-app]], decisión 18). Se propone quitarlo de la
  lista.

**Lo que queda abierto.**
- El mismo recorrido en un teléfono real y en iPhone (tarea 6.7 de `estados-del-pedido`; DD-069).
- La contraseña de aplicación de Gmail, para que el correo salga de verdad. La pone Arthur en `servidor/.env`.
- Las cuatro ramas están solo en la PC de Arthur: falta subirlas y abrir sus pull requests.
- `npm audit` da 28 alertas en `movil/`, en herramientas de compilación y en partes de Firebase para la web. Su arreglo
  automático bajaría Expo y Firebase a versiones viejas, así que no se aplicó.

**Al terminar.** `situacion: terminada`, con el enlace al pull request.
