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

**Lo que queda abierto.**
- El mismo recorrido en un teléfono real y en iPhone (tarea 6.7 de `estados-del-pedido`; DD-069).
- La contraseña de aplicación de Gmail, para que el correo salga de verdad. La pone Arthur en `servidor/.env`.
- La rama está solo en la PC de Arthur: falta subirla y abrir el pull request.

**Al terminar.** `situacion: terminada`, con el enlace al pull request.
