---
estado: vigente
grado: C
fuente: sesión con Arthur Naranjo del 2026-12-29
fecha: 2026-12-29
dueño: Arthur Naranjo
---
# Acta — 2026-12-29 — Una muestra para mejorar el aspecto de la app

Participantes: Arthur Naranjo · Claude Code.
Fase(s) de la sesión: desarrollo (cimiento cerrado, C-218).

Antes de numerar se revisó el mayor C-NN en todas las ramas: era C-359.

## Declaraciones (grado C)

- C-360 (Arthur Naranjo). Mandó una captura con seis ideas: "Jerarquía visual, cuadrícula de 8 puntos, escala tipográfica,
  imagen a pantalla completa, vidrio en capas, luz ambiental". Dijo: "vi esto, hay que aplicarlo también para la app para que
  mejore profesionalmente; dame una captura con imágenes de cómo se vería, sin generar mucho código".
- C-361 (Arthur Naranjo). Al ver la primera versión de la muestra: "ok, mucho mejor, pero respeta los logos que tenemos,
  para verlo un poco mejor, sí".
- C-362 (Arthur Naranjo). Vio la segunda versión y la pregunta "¿Aplico este diseño a esas cinco pantallas de la app, en una
  rama aparte, y te instalo la APK para que lo veas en tu celular?". Respondió: "sí, mucho mejor, aplícalo".

## Lo que se hizo

Una muestra en imágenes, sin tocar la app: la bienvenida, el inicio, el perfil de la lavandería y el seguimiento del
pedido, con los colores y las funciones que ya existen, junto al inicio de hoy. Vive fuera del repo, en
`notas-locales/muestra-visual-2026-12-29/` de la PC de Arthur, mientras no la apruebe. Las fotos son CC0 y su origen está en
`fuente/fotos.txt` de esa carpeta.

Segunda versión, por C-361. La primera traía el nombre escrito con la letra de los títulos, no con el logotipo. Se entendió
"los logos" como el logotipo y también los iconos (lectura de Claude, no palabras de Arthur):

- el símbolo y la palabra son los archivos de `vault/marca/visual/logotipo/`, sin cambios, en la versión horizontal del
  manual de identidad 1.2 y sin efectos. No se usó el logotipo de los mocks de la Propuesta 04, que es otro dibujo;
- los iconos del menú, de la lavandería y del servicio son los de `movil/src/piezas/Icono.tsx`;
- se agregó la pantalla de iniciar sesión, que es donde la app muestra hoy el logotipo.

La versión horizontal con el símbolo y la palabra sigue pendiente de EL CLIENTE en DD-059. En el código, el logotipo seguirá
en su archivo de nombre neutro (`movil/src/contenido/logotipo.ts`).

Con C-362 el aspecto se aplicó en la rama `feat/base-aspecto-nuevo` a las cinco pantallas de la muestra: Bienvenida, Iniciar
sesión, Inicio, Lavandería y Tu pedido. El botón principal, los campos de texto y la barra inferior son piezas compartidas,
así que cambian también en las demás. Lo técnico está en la adenda del 2026-12-29 de
[[ADR-0013-adaptador-de-tokens]] y en los escenarios que nombra la tarea [[2026-12-29-arthur-aspecto-nuevo]].

Lo que quedó distinto de la muestra, y por qué:

- "‹ Atrás" conserva la palabra, no solo la flecha: así lo pidió la auditoría (M16, C-263);
- "Tu pedido" conserva su título junto al regreso, para que la pantalla diga dónde está;
- el panel es translúcido pero no desenfoca lo de atrás: eso pide una librería nativa y pesa en teléfonos sencillos.

La foto de la bienvenida es provisional y de uso libre: [[foto-de-la-bienvenida]].

## Preguntas abiertas que salieron de la sesión
| # | Pregunta | Bloquea |
|---|---|---|
| 1 | ¿Las demás pantallas y los módulos de lavandería, repartidor y administración toman también este aspecto? | Nada: siguen funcionando con el de antes |
