---
estado: vigente
grado: C
fuente: sesión con Arthur Naranjo del 2026-12-28, mientras probaba la app en su celular
fecha: 2026-12-28
dueño: Arthur Naranjo
---
# Acta — 2026-12-28 — La lavandería se une desde el registro

Participantes: Arthur Naranjo · Claude Code.
Fase(s) de la sesión: desarrollo (cimiento cerrado, C-218).

Antes de numerar se revisó el mayor C-NN y el mayor DD en todas las ramas: eran C-353 y DD-160 (C-355 se agregó el mismo día).

## Declaraciones (grado C)

- C-354 (Arthur Naranjo). "Ahorita en crear cuenta te pide que vas a hacer, pedir o repartir; faltaría agregar también lo de
  me quiero unir a Lavandi, ¿no es así?". Claude propuso agregar "Unir mi lavandería" al registro, con aprobación de la
  administración, y dijo que eso cambia C-256. Arthur: "ok, ponte a generar eso, sí". **Revoca de C-256** solo que las
  lavanderías se unan nada más desde la administración; la pregunta del registro y la invitación siguen.
- C-355 (Arthur Naranjo). Preguntó si hay "seguridad al momento de generar un perfil para pedir, repartir o unir la
  lavandería". Claude probó los tres registros y dijo que faltaban un límite por conexión y rechazar contraseñas fáciles.
  Arthur: "ok, sí, agrégalo porfa, no [podemos] entregar una app que no tenga esos límites seguros".

## Decisiones tomadas en la sesión
| # | Decisión | Opciones consideradas | Quién decide | ADR / nota resultante |
|---|---|---|---|---|
| 1 | El registro pregunta "¿Qué quieres hacer?": Pedir, Repartir o Unir mi lavandería. La última crea la cuenta del socio y abre el registro de su lavandería, que queda pendiente hasta que la administración la aprueba. Está en el contrato: "Registro de lavandería" (`NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3`, Módulo B #1) | Dejar solo la invitación por correo | Arthur (C-354) | alta-lavanderias-E40 y E41; registro-E35 |
| 2 | Un límite por dirección de internet en las entradas públicas y el rechazo de contraseñas fáciles. Claude extendió el límite al inicio de sesión y a la recuperación, que tenían el mismo hueco. La verificación del correo queda fuera: el contrato no la pide | Dejar solo el límite por correo y los 8 caracteres | Arthur (C-355); las cifras, propuesta técnica de Claude | ADR-0018, adenda del 2026-12-28; registro-E39 y E40 |

## Preguntas abiertas que salieron de la sesión
| # | Pregunta | Bloquea | Fila en `deuda-de-decision.md` |
|---|---|---|---|
| 1 | ¿Nadir confirma esta entrada? | Cerrar DD-053 | DD-053 |
