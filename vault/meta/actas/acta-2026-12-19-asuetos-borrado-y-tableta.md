---
estado: vigente
grado: C
fuente: sesión con Arthur Naranjo del 2026-12-19
fecha: 2026-12-19
dueño: Arthur Naranjo
---
# Acta — 2026-12-19 — Asuetos de la lavandería, borrado de la cuenta y el Módulo B en tableta

Participantes: Arthur Naranjo · Claude Code.
Fase(s) de la sesión: desarrollo (cimiento cerrado, C-218).

Es la misma sesión del 2026-12-18. A media sesión cambió la cuenta de claude.ai; quien escribe sigue siendo Arthur.
Antes de numerar se revisó el mayor C-NN y el mayor DD en todas las ramas locales, de `origin` y de `upstream`: eran
C-309 y DD-154 (`acta-2026-12-18-repartidores-de-la-lavanderia.md`, rama `repartidores-de-la-lavanderia/lavandi`, sin
unir).

Las declaraciones responden al PDF de avance del 2026-12-19 (`notas-locales/lavandi-donde-estamos-2026-12-19.pdf`, fuera
de git), que marca cada función del inventario como lista, con algo pendiente o faltante. Los códigos A07, A11, A14 y
A15 son las funciones F-A07, F-A11, F-A14 y F-A15 de `contrato/inventario-funcional.md`.

## Declaraciones (grado C)

- C-310 (Arthur Naranjo). Sobre F-A07, la fecha y la hora de la recolección: "el A07 del PDF debería ser por parte de
  cada lavandería; por defecto, como que debería ser una función mutable en la que se muestre que es asueto y no
  estarán disponibles, pero las lavanderías tienen la oportunidad de decidir si abren o no desde días antes, para que se
  muestre que sí estarán disponibles". Se lee así: un día de asueto, por omisión, cada lavandería aparece cerrada y la
  agenda lo dice; cada lavandería puede decidir con anticipación abrir ese día, y entonces ofrece sus ventanas de
  siempre. Responde la parte de los festivos de DD-078 (su pregunta 5); la noche y "un día para lavar" siguen abiertos.
  Cuáles días son de asueto no lo dijo: Claude propone los del artículo 74 de la Ley Federal del Trabajo (abajo).
- C-311 (Arthur Naranjo). Sobre F-A11, la confirmación: "A11 ya tenemos las claves en el env". Claude revisó, sin
  mostrar valores, `servidor/.env` y `movil/.env` de esta PC: tienen valor `MAIL_MAILER` y `MAIL_PASSWORD`, las del
  correo; `FCM_CREDENCIALES`, `GOOGLE_SERVICES_JSON` y las de Google están vacías, no hay `google-services.json` en el
  repositorio, y los dos archivos no cambian desde el 2026-12-16. Queda la pregunta 1.
- C-312 (Arthur Naranjo). Enseguida: "la clasificación falta". Claude lo lee, sin confirmar, como F-A14, la calificación,
  que va entre A11 y A15 en el PDF: sigue faltando desde qué paso y hasta cuándo se califica (BR-25). No decide nada.
- C-313 (Arthur Naranjo). Sobre F-A15, el perfil, y lo que pasa con los datos al borrar la cuenta: "la A15 pues sería
  una eliminación completa, para que no quede como un soft delete, siempre y cuando soliciten dar de baja la cuenta; si
  no, solo sería soft delete". Responde DD-109 en los datos: cuando la persona pide dar de baja su cuenta, sus datos se
  eliminan por completo; en los demás casos la cuenta se borra en suave, como hoy (`servidor/app/Identidad/BorradoDeCuenta.php`).
- C-314 (Arthur Naranjo). Sobre el Módulo B: "lo de la lavandería hay que atacar todo de una vez también, que sea
  intuitivo, apegado al contrato y de forma en que se pueda ver como tipo tablet; obvio, adaptarlo a celular, pero para
  mejor legibilidad". Se lee así: las seis funciones del Módulo B se trabajan juntas, sin salir del contrato, con
  pantallas pensadas para leerse bien en una tableta y que se acomoden al celular. Hoy la app está fijada en vertical y
  declara que no es para iPad (`movil/app.config.ts:166` y `:177`).
- C-315 (Arthur Naranjo). Sobre el Módulo C: "módulo C, el 4 y 5 hay que definirlo bien". Son F-C04, el historial con el
  monto de cada entrega, y F-C05, el ingreso total acumulado, que esperan DD-019 y DD-013. Pide definirlos; no dijo cómo.
- C-316 (Arthur Naranjo). Más tarde, sobre los asuetos: "lo de los días de asueto investígame cómo los podemos tener
  actualizados siempre según la región. Inicialmente sería México, y deberíamos tener una API o algo que aparezca, obvio
  solo las de ley, porque tenemos asuetos como Semana Santa que no son válidos al 100 % ya que no son oficiales, pero eso
  depende de las empresas si los dan o no". Responde DD-155: solo los días de descanso obligatorio por ley. La
  investigación está en [[investigacion-dias-de-asueto]].
- C-317 (Arthur Naranjo). Sobre las llaves y los trámites: "las llaves de Google y Firebase, hay que esperar Google";
  "servidor es lo de dónde se va a hostear, ¿verdad? Si es así también queda pendiente, cuenta de Apple también". Y: "ya
  borré yo el proyecto Lavandi de la otra PC". Claude aclaró que Firebase no es Postgres: es el servicio de Google de los
  avisos al teléfono, y no está en el `.env` de esta PC ni en el respaldo del 2026-12-17. Desde hoy la copia de la otra
  PC ya no existe: lo local que no esté en el repo vive solo en esta PC y en ese respaldo.
- C-318 (Arthur Naranjo). En la tarde, al leer el PDF de avance actualizado, que marcaba "En curso" lo que esperaba algo:
  "ok, solo que veo que quedaron varios pendientes, pusiste en curso varios en el PDF, yo pensé que eso ya había
  quedado. Haz que quede todo, porfa, y después testeamos". Lectura de Claude, que Arthur puede corregir: pide terminar
  lo que no depende del cliente ni de las llaves, con las recomendaciones de Claude como implementación provisional.
  Son tres cosas: el monto del repartidor con el mecanismo B de [[propuesta-pago-al-repartidor]], la pantalla de
  asuetos de la lavandería (tarea 4.3 de `agenda-de-recoleccion`) y el Módulo B legible en tableta Android, sin
  declarar iPad (opción 1 de [[DD-157]], que sigue abierta). El resto sigue esperando: las llaves, el servidor, la
  cuenta de Apple y las respuestas del cliente.
- C-319 (Arthur Naranjo). Enseguida: "A14 sí, del 1 al 5". Confirma la lectura de C-312: "la clasificación" es F-A14, la
  calificación de 1 a 5 estrellas; lo que le falta es la regla de cuándo se califica (DD-107, del cliente). Y sobre
  A11: "las de Google ya están; las de Firebase, sigo diciendo, ¿me preguntas las de producción o las que tenemos
  ahorita locales? Porque todo lo de producción aún no está, solo está lo local". Claude revisó en ese momento, sin
  mostrar valores, `servidor/.env` y `movil/.env`: las llaves de Google siguen vacías y los dos archivos no cambian
  desde el 2026-12-16. Queda la pregunta 1 de abajo: dónde están las de Google.

## Decisiones tomadas en la sesión

| # | Decisión | Opciones consideradas | Quién decide | ADR / nota resultante |
|---|---|---|---|---|
| 1 | Un día de asueto, cada lavandería aparece cerrada por omisión, con el aviso de asueto; la lavandería puede decidir antes abrir ese día y entonces ofrece sus ventanas de siempre (C-310) | asueto por plaza para todas / por lavandería, cerrada por omisión / sin asuetos | Arthur (C-310) | `openspec/changes/agenda-de-recoleccion/`, agenda-E07; DD-078 |
| 2 | Al pedir la baja de su cuenta, los datos de la persona se eliminan por completo; en los demás casos la cuenta se borra en suave (C-313) | borrado suave siempre / eliminación completa al pedir la baja | Arthur (C-313) | `openspec/changes/perfil-y-soporte/`, perfil-usuario-E16; DD-109 |
| 3 | El Módulo B se trabaja completo, apegado al contrato y legible en tableta, adaptado al celular (C-314) | — | Arthur (C-314) | `openspec/changes/pedidos-de-la-lavanderia/` y la nota de tarea del 2026-12-19 |
| 4 | Solo los días de descanso obligatorio por ley son asueto; la Semana Santa y los días que cada negocio decide dar, no (C-316). Cada plaza dice en su configuración qué calendario usa: el de su país, calculado en el código, y los días que agregue, como la jornada electoral | una API de días feriados / una librería / las reglas en el código más los días que agrega la plaza | Arthur (C-316); el mecanismo es la recomendación de Claude, construida con agenda-E18 a E20 | [[investigacion-dias-de-asueto]]; DD-155 cerrada |
| 5 | El monto de cada entrega del repartidor es una tarifa por entrega de su plaza, que se guarda en el pedido; el ingreso acumulado es la suma de sus entregas completadas desde su alta. La app informa, no liquida. **Implementación provisional:** la cifra de producción la da EL CLIENTE (DD-019) | A, lo que pagó el usuario de envío / B, tarifa por entrega de la plaza / C, B menos una comisión / D, por zona, distancia u hora | Arthur pidió que quede (C-318); el mecanismo es la recomendación de Claude | [[propuesta-pago-al-repartidor]]; `openspec/changes/repartidor/` |
| 6 | El Módulo B se acomoda al ancho: legible en tableta Android y en celular, sin declarar iPad mientras [[DD-157]] siga abierta | 1, solo tabletas Android / 2, también iPad / 3, girar la pantalla en tableta | Arthur pidió que quede (C-314 y C-318); la opción es la recomendación de Claude | `openspec/changes/pedidos-de-la-lavanderia/` |

## Preguntas abiertas que salieron de la sesión

| # | Pregunta | Bloquea | Fila en `deuda-de-decision.md` |
|---|---|---|---|
| 1 | ¿Qué llaves son las que ya están en el `.env` (C-311), y en qué archivo o máquina? En esta PC solo están las del correo | Los avisos al teléfono (Firebase) y los mapas y la entrada con Google | — (se le pregunta a Arthur en la sesión) |
| 2 | ¿Los días de asueto por omisión son las fracciones I a VIII del artículo 74 de la Ley Federal del Trabajo? La IX, la jornada electoral, cambia cada elección y no se puede calcular | La lista de asuetos de la agenda | [[DD-155]] |
| 3 | En la eliminación completa (C-313), ¿qué pasa con un pedido en curso y con los pedidos ya entregados, que la lavandería, los reportes y la conciliación necesitan? | perfil-usuario-E16 | [[DD-156]] |
| 4 | ¿La app se declara también para iPad, o la tableta es solo Android? Declararla para iPad hace que Apple la revise como app de iPad | El Módulo B en tableta en iPhone y iPad | [[DD-157]] |
| 5 | ¿Cómo se calcula el monto de cada entrega del repartidor y desde cuándo se acumula su ingreso (C-315)? | repartidor-E26 y E29 | DD-019 y DD-013, ya abiertas. El mecanismo quedó con C-318 (decisión 5); la cifra sigue en DD-019 |

## Datos grado E de la sesión

| Dato | Fuente | Estado |
|---|---|---|
| "Artículo 74. Son días de descanso obligatorio: I. El 1o. de enero; II. El primer lunes de febrero en conmemoración del 5 de febrero; III. El tercer lunes de marzo en conmemoración del 21 de marzo; IV. El 1o. de mayo; V. El 16 de septiembre; VI. El tercer lunes de noviembre en conmemoración del 20 de noviembre; VII. El 1o. de octubre de cada seis años, cuando corresponda a la transmisión del Poder Ejecutivo Federal; VIII. El 25 de diciembre, y IX. El que determinen las leyes federales y locales electorales, en el caso de elecciones ordinarias, para efectuar la jornada electoral." | Ley Federal del Trabajo, texto vigente, última reforma DOF 14-05-2026, https://www.diputados.gob.mx/LeyesBiblio/pdf/LFT.pdf, p. 23, consultada el 2026-12-19. La fracción VII se reformó en el DOF del 30-09-2024 | Grado E, `SIN VERIFICAR` por Arthur o Nadir (DD-155) |
| Nager.Date, la API gratuita de días feriados, da para México en 2027 nueve días; entre ellos, "Día del Trabajo" el 30 de abril de 2027, y Jueves y Viernes Santo con tipo Bank, School y Authorities, no Public. Para 2030 incluye el 1 de octubre | https://date.nager.at/api/v3/PublicHolidays/2027/MX y /2030/MX, consultadas el 2026-12-19 | SIN VERIFICAR |
| La jornada electoral federal de 2027 es el domingo 6 de junio de 2027; Coahuila no tendría elecciones locales ordinarias ese año (las fuentes no coinciden sobre las municipales) | Prensa: politica.expansion.mx (2026-09-30), unotv.com, nmas.com.mx, consultadas el 2026-12-19 | SIN VERIFICAR: confirmar con el INE y los institutos electorales de Durango y Coahuila |
