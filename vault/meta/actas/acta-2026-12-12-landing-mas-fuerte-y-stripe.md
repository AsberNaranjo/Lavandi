---
estado: vigente
grado: C
fuente: sesión con Arthur Naranjo del 2026-12-12
fecha: 2026-12-12
dueño: Arthur Naranjo
---
# Acta — 2026-12-12 — Una landing más fuerte y el cambio a Stripe

Participantes: Arthur Naranjo · Claude Code.
Fase(s) de la sesión: desarrollo (cimiento cerrado, C-218).

Continúa después de C-275. Antes de numerar se revisó el mayor C-NN en todas las ramas de `origin` y de `upstream`,
incluidas las de Nadir sin unir: era C-275.

## Declaraciones (grado C)

- C-276 (Arthur Naranjo). "Genera un mock más fuerte, busca las mejores landings en web y busquemos mejorar la que
  hicimos". Se lee así: una propuesta visual nueva de la landing de `feat/landing-marketing`, apoyada en una
  investigación de referencias.
- C-277 (Arthur Naranjo). "Ya implementa el cambio de pago, ya estamos autorizados; si te frena el contrato, fórzalo en
  cambiarlo; ya vamos atrasados y ya lo que quiero es entregar el proyecto para que nos paguen". Declara que el cambio
  de Conekta a Stripe está autorizado (lo había anticipado C-254) y pide construirlo ya.

## Decisiones tomadas en la sesión
| # | Decisión | Opciones consideradas | Quién decide | ADR / nota resultante |
|---|---|---|---|---|
| 1 | Stripe reemplaza a Conekta. Lo construye un agente en la rama `feat/pago-stripe`, que sale de `fix/auditoria-y-fotos` | Construirlo ya; esperar la hoja firmada (DD-079) | Arthur (C-277) | ADR-0024, en esa rama |
| 2 | El contrato no se edita: `legal/` no se toca. La restricción de Conekta se marca en el vault como reemplazada por la Orden de Cambio que Arthur declara autorizada (C-254, C-277), con la nota de que el documento firmado no está en el repo | Editar el contrato; marcarlo en el vault | Claude, por C-277 y `CLAUDE.md` §5 | `vault/contrato/restricciones-no-negociables.md` y DD-079, en esa rama |
| 3 | La propuesta nueva de la landing va como Propuesta 08 en `mocks/`, con una nota de investigación grado E de las referencias | Mock en `mocks/`; directo al código | Claude, por C-276 | `mocks/Lavandi - Propuesta 08 - Landing/` y `vault/design-system/referencias-de-landing-2026-12-12.md`, en la rama `mocks/landing-lavandi` |

## Preguntas abiertas que salieron de la sesión
| # | Pregunta | Bloquea | Fila en `deuda-de-decision.md` |
|---|---|---|---|
| 1 | ¿Dónde está la Orden de Cambio firmada que autoriza Stripe? Hay que archivarla en `vault/cliente/ordenes-de-cambio/` | Cerrar DD-079; que la aceptación del pago (A.4) se mida con Stripe y no con Conekta sin objeción del cliente | DD-079 |
| 2 | Las llaves del entorno de prueba de Stripe, a nombre de EL CLIENTE (ANEXO B, B.11) | Probar Stripe de punta a punta | DD-079 |

## Datos grado E que Nadir confirmó (suben a C)
| Dato | Fuente original (E) | Confirmación |
|---|---|---|
