---
estado: vigente
grado: C
fuente: sesión con Arthur Naranjo del 2026-12-28; dos notas de voz del cliente del mismo día, que Arthur entregó
fecha: 2026-12-28
dueño: Arthur Naranjo
---
# Acta — 2026-12-28 — Qué necesita una lavandería para entrar, y la hora de entrega

Participantes: Arthur Naranjo · Claude Code.
Fase(s) de la sesión: desarrollo (cimiento cerrado, C-218).

Antes de numerar se revisó el mayor C-NN y el mayor DD en todas las ramas: eran C-329 y DD-159.

## Declaraciones (grado C)

- C-330 (Arthur Naranjo, que entrega dos notas de voz). "Es que me comenta esto el cliente, ¿es correcto lo que tenemos o
  nos falta algo más?". Lo que dicen está abajo, con transcripción automática hecha en la PC de Arthur: lo dicho por el
  cliente no sube a grado C por estar aquí.
- C-331 (Arthur Naranjo). Sobre las cuatro recomendaciones de Claude: "1 actualiza las diapositivas con eso, 2 ok, 3 ok
  también agrégalo para que lo [lleve] y exhibirlo, 4 eso sí es necesario y hay que añadírselo". Las cuatro eran:
  (1) dos temas nuevos en las presentaciones, los requisitos y qué pasa con un pedido; (2) que la app diga qué fotos subir;
  (3) que la credencial de elector y los equipos se revisen en la visita, fuera de la app; (4) la hora de entrega. La
  palabra entre corchetes se lee así por el contexto.

## Lo que piden las notas de voz

- **La primera (2 min):** quien quiera entrar debe "reunir varios requisitos": la credencial de elector, dónde está la
  lavandería, fotos "por dentro, por fuera" y "qué aparatos tienen". Después recibe pedidos, "si lo aceptan o no, y si lo
  aceptan, a qué horas lo van a tener listo". Pide que se vea en la app y en las diapositivas, porque se lo van a
  preguntar en sus visitas.
- **La segunda (26 s):** el lema promete seguridad y puntualidad; hay que estar seguros de que los negocios existen y
  "saber a qué hora se le va a entregar al cliente la ropa".

## Decisiones tomadas en la sesión
| # | Decisión | Opciones consideradas | Quién decide | ADR / nota resultante |
|---|---|---|---|---|
| 1 | Las cuatro presentaciones para lavanderías dicen qué necesita el negocio para entrar y que la hora de entrega está por definirse | Dejarlas como estaban | Arthur (C-331) | `notas-locales/presentacion-lavanderias-2026-12-25/`, fuera del repositorio |
| 2 | La app dice qué mostrar en las fotos: la fachada en el registro; el interior y los equipos en el perfil. No rechaza ninguna | Pedir varias fotos obligatorias | Arthur (C-331) | alta-lavanderias-E39 |
| 3 | La credencial de elector y los equipos se enseñan en la visita. La app no los pide ni los guarda | Pedirlos en la app: fuera del Módulo B #1 (`NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3`) | Arthur (C-331) | Este acta |

## Preguntas abiertas que salieron de la sesión
| # | Pregunta | Bloquea | Fila en `deuda-de-decision.md` |
|---|---|---|---|
| 1 | ¿La lavandería pone la hora de entrega al aceptar, o la app la calcula con una regla? Arthur la considera necesaria (C-331). Capturarla **está fuera del contrato**: el Módulo B #2 dice "Aceptar o rechazar con motivo" (`NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3`). Es posible Orden de Cambio y la decide Nadir; no se construye mientras tanto | La hora de entrega en la app y en las presentaciones | DD-151, en la rama `cliente/reunion-2026-12-03` de Nadir, sin unir |
| 2 | ¿El cliente está de acuerdo en revisar la credencial en la visita, sin guardarla en la app? | Repartir las presentaciones | Este acta |
