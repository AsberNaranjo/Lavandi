---
estado: vigente
grado: C
fuente: sesión con Arthur Naranjo del 2026-12-07 al 2026-12-09
fecha: 2026-12-09
dueño: Arthur Naranjo
---
# Acta — 2026-12-09 — La landing de marketing y la unión de los arreglos

Participantes: Arthur Naranjo · Claude Code.
Fase(s) de la sesión: desarrollo (cimiento cerrado, C-218).

Continúa la numeración de [[acta-2026-12-07-stripe-y-papeles]], que llega hasta C-263.

## Declaraciones (grado C)

- C-264 (Arthur Naranjo). En la misma sesión que [[acta-2026-12-07-stripe-y-papeles]], antes de C-254, propuso una
  landing en "otra proyecto pero conectados a la misma base de datos". Luego la retiró: "ok era una propuesta pero en si
  nada mas debemos hacer la landing, no es una con permisos o mejor dicho erp, solo es de marketing es decir solo
  presenta lavandi su producto y quisa te redirecciona con la app a la playstore cunado ya este ¿o la apple store cuando
  tambien ya este la app". ADR-0011 (la landing en el mismo Laravel) sigue en pie.
- C-265 (Arthur Naranjo). Después de la auditoría ([[auditoria-de-la-app-2026-12-07]]): "inicia los fix". No eligió
  entre unir las ramas de fotos y de la auditoría en una sola o abrir dos PR.
- C-266 (Arthur Naranjo). "Como nos falta la landing page esa si nos la podemos averntar tambien rapido [...] debe ser
  de esas de marketing que no necesita usuarios ni nada solo puro marketing para contactarse y asi y bajar la app
  (dejalo para futuro eso)". Se lee así:
  - la landing no lleva inicio de sesión ni registro;
  - sus formularios tienen que servir para que la gente se ponga en contacto, que es DD-119;
  - los botones de las tiendas se dejan para cuando la app esté publicada.

## Decisiones tomadas en la sesión
| # | Decisión | Opciones consideradas | Quién decide | ADR / nota resultante |
|---|---|---|---|---|
| 1 | Las ramas `feat/repartidor-fotos-de-recoleccion` y `fix/auditoria-de-la-app` se unen en una sola, `fix/auditoria-y-fotos`, para un solo PR | Una rama unida; dos PR por separado | Claude, por la recomendación que dejó a Arthur; se revierte si Arthur pide dos PR | [[auditoria-de-la-app-2026-12-07]] |
| 2 | Los formularios de la landing se construyen con la recomendación de DD-119: cada envío sale por correo a una dirección que se configura, sin guardarse ni verse en el panel | Correo a una dirección configurable; además guardarlos; dejarlos sin destino | Claude, por C-266; la dirección es de EL CLIENTE | DD-119 |

## Preguntas abiertas que salieron de la sesión
| # | Pregunta | Bloquea | Fila en `deuda-de-decision.md` |
|---|---|---|---|
| 1 | ¿A qué correo llega cada formulario de la landing y quién lo atiende? | Que los formularios entreguen en producción (landing-E22) | DD-119 |
| 2 | ¿Además del correo, los envíos se guardan para consultarlos después? | Nada por ahora; si se guardan, hace falta una vista en el panel | DD-119 |

## Datos grado E que Nadir confirmó (suben a C)
| Dato | Fuente original (E) | Confirmación |
|---|---|---|
