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
- C-267 (Arthur Naranjo). Con una captura de `github.com/unclebob/ub-mode`: "añade esta skill a este proyecto".
- C-268 (Arthur Naranjo). A la pregunta de si la landing sale con textos provisionales o espera los del cliente:
  "provisionales inicialmente despues comentarios que si dejen las personas." Se lee así: sale con los textos
  provisionales, y los testimonios serán después comentarios reales de la gente, que la administración carga en el
  panel como hoy (landing-E15). Lo que vea el público lo sigue aprobando Nadir.
- C-269 (Arthur Naranjo). A la pregunta de si los envíos de los formularios, además del correo, se guardan para
  consultarlos: "panel supongo." Se guardan y se ven en el panel.
- C-270 (Arthur Naranjo). A la pregunta de si aprueba ADR-0023: "ok ahorita los probamos." Aprueba
  [[ADR-0023-proteccion-de-los-formularios]] y va a probar los formularios.
- C-271 (Arthur Naranjo). "ok entonces el /ub-mode que haga una auditoria": una auditoría del código con los
  principios de `ub-mode`.
- C-272 (Arthur Naranjo). Sobre las ramas sin subir: "que se suban menos la skill por obvias razones ya que deberia ir
  al ignore". Se suben `fix/auditoria-y-fotos`, `feat/landing-marketing` y `reporte-cliente/lavandi`. La skill
  `ub-mode` no se versiona: va en `.gitignore`.

## Decisiones tomadas en la sesión
| # | Decisión | Opciones consideradas | Quién decide | ADR / nota resultante |
|---|---|---|---|---|
| 1 | Las ramas `feat/repartidor-fotos-de-recoleccion` y `fix/auditoria-de-la-app` se unen en una sola, `fix/auditoria-y-fotos`, para un solo PR | Una rama unida; dos PR por separado | Claude, por la recomendación que dejó a Arthur; se revierte si Arthur pide dos PR | [[auditoria-de-la-app-2026-12-07]] |
| 2 | Los formularios de la landing se construyen con la recomendación de DD-119: cada envío sale por correo a una dirección que se configura, sin guardarse ni verse en el panel | Correo a una dirección configurable; además guardarlos; dejarlos sin destino | Claude, por C-266; la dirección es de EL CLIENTE. **La decisión 3 la cambia en parte** | DD-119 |
| 3 | Cada envío entregado, además del correo, se guarda y se ve en el panel. Lo que el campo trampa o el tope detienen no se guarda. Al construirlo, Claude leyó C-269 así: sin dirección de correo configurada, el envío no se guarda y se sigue diciendo que no se entregó; si el correo falla pero el envío quedó guardado, quien lo mandó ve la confirmación, para que no lo repita | Solo correo; correo y guardarlo | Arthur (C-269); las dos lecturas, Claude, hasta que Arthur diga otra cosa | DD-119; landing-E27 a E34 en `feat/landing-marketing`; [[modelo-de-datos]] |
| 4 | ADR-0023 pasa a vigente | Aprobarla; dejarla en borrador | Arthur (C-270) | [[ADR-0023-proteccion-de-los-formularios]] |
| 5 | `ub-mode` entra al proyecto en `.claude/skills/ub-mode/`, copia fiel del original más una sección "En Lavandi" que manda donde choca con el proyecto (push y herramientas). Iba en la rama `chore/skill-ub-mode`; **la decisión 6 la cambia** | Copiarla tal cual; traducirla; copiarla con la sección | Claude, por C-267 | [[equipo-de-agentes]] |
| 6 | `ub-mode` no se versiona: `.claude/skills/ub-mode/` va en `.gitignore`, cada quien la copia en local y la rama `chore/skill-ub-mode` no se sube. El vault guarda de dónde sale y qué ajustes lleva | Versionarla; dejarla fuera | Arthur (C-272) | [[equipo-de-agentes]]; `.gitignore` |

## Preguntas abiertas que salieron de la sesión
| # | Pregunta | Bloquea | Fila en `deuda-de-decision.md` |
|---|---|---|---|
| 1 | ¿A qué correo llega cada formulario de la landing y quién lo atiende? | Que los formularios entreguen en producción (landing-E22) | DD-119 |
| 2 | ¿Además del correo, los envíos se guardan para consultarlos después? | Respondida: sí, en el panel (C-269) | DD-119 |
| 3 | ¿Cuánto tiempo se guardan los envíos y qué dice de ellos el aviso de privacidad? | Que el guardado salga a producción sin aviso | DD-119 |
| 4 | "Comentarios que sí dejen las personas" (C-268): ¿la administración los carga en el panel, como hoy, o se quiere un formulario en la landing para que la gente deje su comentario? | Nada si es lo primero; lo segundo es trabajo nuevo | — |
| 5 | Mientras EL CLIENTE no dé la dirección de correo, ¿el panel es el único destino, de modo que el envío se guarde y se confirme? | Que la landing reciba envíos en producción sin esperar la dirección; cambia landing-E22 y E27 | DD-119 |

## Datos grado E que Nadir confirmó (suben a C)
| Dato | Fuente original (E) | Confirmación |
|---|---|---|
