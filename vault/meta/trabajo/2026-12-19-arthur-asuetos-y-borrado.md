---
estado: vigente
grado: B
fuente: sesión de Arthur Naranjo del 2026-12-19; acta-2026-12-19-asuetos-borrado-y-tableta.md (C-310 a C-315)
fecha: 2026-12-19
dueño: Arthur Naranjo
rama: feat/asuetos-borrado-y-tableta
situacion: en-curso
toca: openspec/changes/agenda-de-recoleccion/, openspec/changes/perfil-y-soporte/, servidor/app/Agenda/, servidor/app/Identidad/BorradoDeCuenta.php, servidor/app/Cobro/ (borrarCliente), servidor/routes/api.php, movil/src/agenda/, movil/src/perfil-usuario/BorrarCuenta.tsx, vault/arquitectura/modelo-de-datos.md, vault/negocio/propuesta-pago-al-repartidor.md, vault/formas-de-trabajo/trazabilidad-criterio-test.md, vault/meta/deuda/DD-158.md, openspec/changes/administracion/, openspec/changes/administracion-en-la-app/
---
# Asuetos por lavandería, la baja completa de la cuenta y el pago al repartidor

**Para qué.** Las correcciones de Arthur al PDF de avance del 2026-12-19
([[acta-2026-12-19-asuetos-borrado-y-tableta]]). Primero lo del servidor; el diseño en tableta del Módulo B espera los
mocks de la otra cuenta (C-314).

| Qué | Cómo quedó |
|---|---|
| A07, asuetos por lavandería (C-310) | Hecho en el servidor y en el selector de la app: agenda-E07 y agenda-E13 a E17, tareas 4.1 y 4.2 de `agenda-de-recoleccion`. La pantalla de la lavandería para abrir un asueto (4.3) espera el diseño en tableta |
| Asuetos por región (C-316) | Cada plaza dice su calendario: el de su país y los días que agregue, como la jornada electoral (agenda-E18 a E20, tarea 4.4). Investigación en [[investigacion-dias-de-asueto]]; DD-155 cerrada |
| A15, baja completa (C-313) | Hecho: perfil-usuario-E16 y E21 a E23, tarea 3.4 de `perfil-y-soporte`. La app muestra por qué el servidor no la da de baja |
| C04 y C05, el dinero del repartidor (C-315) | Propuesta en [[propuesta-pago-al-repartidor]]: espera que Arthur apruebe el mecanismo |
| Módulo B en tableta (C-314) | Espera los mocks |
| Trazabilidad | El verificador de aceptación puso al día la tabla ([[trazabilidad-criterio-test]]). Suben a `implementado` SEG-1, SEG-2, SEG-4 y A44-2, con sus pruebas en verde en `main` y en la rama ([[corrida-de-pruebas-2026-12-19]]). Suben a `especificado` A43-2, A43-7, A44-1 y SEG-3. Ninguna fila se acredita |
| DD-016 en los pendientes | Cuatro escenarios seguían bloqueados por DD-016, que ya está cerrada. Lo del bloqueo con un pedido en curso no lo respondía: pasó a [[DD-158]] (administracion-E05 y administracion-app-E27). Los reembolsos y ajustes (E18 y E39) se quedan con DD-012, y el pedido rechazado, con DD-103. Cambian solo los marcadores, en las specs, las tareas y los comentarios; la app no muestra el número de la DD (C-263) y nada cambia en pantalla |

**Lo que sigue siendo provisional.** Los pedidos de una cuenta dada de baja son la lectura de [[DD-156]], que sigue
abierta. [[DD-155]] se cerró con C-316.

**Falta al cargar las plazas reales.** Cada una lleva su calendario de asuetos, junto con su anticipación y sus días
hacia adelante (DD-099).

**Sin comprobar.** El borrado del cliente en Stripe se probó con la pasarela simulada; no se llamó a Stripe.

**Orden para unir.** Sale de `feat/app-pendientes-sin-bloqueo` ([[2026-12-18-arthur-pendientes-sin-bloqueo]]): su pull
request va después del de esa rama.
