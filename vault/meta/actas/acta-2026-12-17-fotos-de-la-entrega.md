---
estado: vigente
grado: C
fuente: sesión con Arthur Naranjo del 2026-12-17
fecha: 2026-12-17
dueño: Arthur Naranjo
---
# Acta — 2026-12-17 — Hasta tres fotos al entregar

Participantes: Arthur Naranjo · Claude Code.
Fase(s) de la sesión: desarrollo (cimiento cerrado, C-218).

Antes de numerar se revisó el mayor C-NN en todas las ramas locales, de `origin` y de `upstream`: era C-304, en
`acta-2026-12-16-notas-de-conversacion.md` de la rama `cliente/reunion-2026-12-03` de Nadir, todavía sin unir.

## Declaraciones (grado C)

- C-305 (Arthur Naranjo). Probando la app del repartidor en su teléfono, al marcar Entregado: "las fotos aunque vuelvas
  a tomar otra solo reemplaza la que ya estaba tomada, y eso está mal, debería dejarme tomar al menos hasta 3 fotos de
  evidencia (opcionales, con 1 está bien)". Se lee así: al entregar, la evidencia es de una a tres fotos; la primera es
  obligatoria, como ya decía C-263, y las otras dos son opcionales. Cambia solo cuántas fotos admite Entregado: siguen
  siendo obligatorias y solo con la cámara (C-263). En Recolectado ya se podían tomar de una a cinco (C-257).

## Decisiones tomadas en la sesión
| # | Decisión | Opciones consideradas | Quién decide | ADR / nota resultante |
|---|---|---|---|---|
| 1 | Entregado lleva de una a tres fotos, con la misma pantalla de varias fotos que Recolectado; el tope es un valor de configuración del servidor (`FOTOS_MAXIMO_POR_ENTREGA`, 3), que la app recibe en el paso siguiente | Una sola foto, como hasta hoy; hasta tres | Arthur (C-305) | `openspec/changes/repartidor/specs/repartidor/spec.md`, repartidor-E23, E24 y E45 |

## Preguntas abiertas que salieron de la sesión
| # | Pregunta | Bloquea | Fila en `deuda-de-decision.md` |
|---|---|---|---|

Ninguna.

## Datos grado E que Nadir confirmó (suben a C)
| Dato | Fuente original (E) | Confirmación |
|---|---|---|
