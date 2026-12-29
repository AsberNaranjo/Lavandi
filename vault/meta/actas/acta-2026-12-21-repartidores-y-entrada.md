---
estado: vigente
grado: C
fuente: sesión con Arthur Naranjo del 2026-12-21
fecha: 2026-12-21
dueño: Arthur Naranjo
---
# Acta — 2026-12-21 — La lavandería registra a sus repartidores, y dos mejoras de la entrada

Participantes: Arthur Naranjo · Claude Code.
Fase(s) de la sesión: desarrollo (cimiento cerrado, C-218).

Antes de numerar se revisó el mayor C-NN y el mayor DD en todas las ramas locales, de `origin` y de `upstream`: eran
C-319 y DD-158. Las declaraciones salieron mientras Arthur probaba la app en su celular con la cuenta de una lavandería.

## Declaraciones (grado C)

- C-320 (Arthur Naranjo, que transmite lo que le dijo Nadir). "Me dijo Nadir que me da libertad de modificar ciertas
  cosas fuera del contrato; entre una de esas es lo que te pedía para las lavanderías, de qué falta o faltaría: ver
  realmente cómo pueden ver y asignar eso desde la app". Se lee así: la lavandería ve a sus repartidores y les da su
  cuenta desde la app, como pidió en C-306, para después asignarles pedidos. **Revoca C-307**, que lo había dejado
  como estaba. Cuáles son las otras "ciertas cosas" no lo dijo: el permiso se aplica solo a esta. El permiso de Nadir
  llegó por Arthur; no hay mensaje de Nadir en el repo.
- C-321 (Arthur Naranjo). "Faltaría integrar un botón que nos ayude a reintentar conectarnos" y "ayúdame agregando en
  el inicio de sesión, en la contraseña, el ojito para que el usuario pueda ver la contraseña".
- C-322 (Arthur Naranjo). Probando "Aceptar" en su celular: "veo que cuando me sale el de confirmación se abre como que
  un diálogo o confirmación del Android nativo, ¿no se puede cambiar eso y mejorar?".
- C-323 (Arthur Naranjo). "El de asignar repartidor también hay que poner como que íconos para que se vea más amigable e
  intuitivo; siento que se ve muy genérica la app. Está bien, ya tenemos lo funcional, hay que llegar y mejorarlo
  visualmente también".
- C-324 (Arthur Naranjo). "Cuando voy a asignar un recolector sería importante tener un listado, porque si no, ¿cómo
  podemos diferenciar de los que se dan de alta con los que sí pertenecen a la lavandería? (las lavanderías pueden
  manejar repartidores propios)".
- C-325 (Arthur Naranjo). "Se supone que tenemos los mocks en el proyecto; el chiste es no perder los colores del proyecto
  que se asignaron en el contrato, pero sí mejorar la interfaz, que sea fresca y moderna, no que parezca el proyecto de
  universidad o preparatoria, sino algo profesional". El contrato pide una paleta de 4 colores sin decir cuáles
  (`NSV-2026-001-v8.pdf:14:ANEXO A, Sección A.1`); los de la app son los de la marca y no cambian.
- C-326 (Arthur Naranjo). "Quisiera probar esto desde un iPhone también, no sé si podamos simular también uno". Es una
  pregunta: sin Mac no hay simulador, y la cuenta de Apple es DD-069.
- C-327 (Arthur Naranjo). Como lavandería, "debería de tener algún asignar de manera masiva, y así decir: le asigno N a N
  repartidor recolector". Al rechazar un pedido como repartidor: "¿en teoría no debería volver a la lavandería? Es decir,
  rechazar ahí significa más bien que él no puede hacer ese pedido, así que sería que la lavandería lo asigne a alguien
  más". Y "faltan filtros en el de lavandería, en repartidor recolector también", "como: nuevos, en proceso, rechazados,
  cancelados (por temas de que cancele el cliente)".
- C-328 (Arthur Naranjo). Pidió el orden de lo más nuevo a lo más viejo; a la propuesta de Claude de un orden mixto
  respondió: "OK, sí, adelante el mixto, aunque sí prefiero también tener eso de lo nuevo hasta el top, para que siempre
  esté vigente para ellos. Y en el de los repartidores recolectores igual".
- C-329 (Arthur Naranjo). "En el del cliente siento que el estatus deberíamos manejar lo del detalle que tenemos también
  por fuera, es decir en los 2 lados, para que el cliente vea en dónde está su pedido actualmente". Y "la parte del
  cliente también siento que le falta modernizarse, ¿no crees? Esto siento que es como un Uber, Didi, Rappi, pero en lugar
  de comida y viajes aquí es solo lavanderías y tintorerías como tal". La comparación se lee como diseño: no agrega
  funciones.

## Decisiones tomadas en la sesión
| # | Decisión | Opciones consideradas | Quién decide | ADR / nota resultante |
|---|---|---|---|---|
| 1 | La lavandería registra a sus repartidores desde la app y los ve con su estado; cada uno queda ligado a ella y pendiente hasta que la administración lo da de alta | Las de DD-152 (rama `repartidores-de-la-lavanderia/lavandi`): A, como estaba; B, la lavandería registra y EL CLIENTE autoriza; C, la lavandería da el alta sola | Arthur pidió la función (C-320); que sea la B es la recomendación que ya traía DD-152, elegida por Claude porque conserva "El alta, validación y autorización del repartidor corresponden a EL CLIENTE" (`NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3`, Módulo C #1) | repartidor-E50 a E52; [[DD-159]] |
| 2 | La lavandería escribe la contraseña inicial de su repartidor y se la da; él la puede cambiar con "¿Olvidaste tu contraseña?" | Contraseña inicial / invitación por correo, como la del socio lavandería | Lectura de Claude de "proporcionarles usuarios" (C-306); provisional | repartidor-E50 |
| 3 | El ojo va en todo campo de contraseña de la app, y "Intentar de nuevo" en la entrada, los registros, la recuperación, las pantallas de la lavandería y del repartidor, y las direcciones guardadas. La administración y lo demás del usuario ya lo tenían | Solo el inicio de sesión / todas | Arthur (C-321); el alcance, Claude | registro-E37 y E38 |
| 4 | Todas las confirmaciones salen en un diálogo propio de la app | Solo la de aceptar / todas | Arthur (C-322); el alcance, Claude | estados-E35 |
| 5 | Íconos de `@expo/vector-icons` en los módulos de la lavandería y del repartidor | Los de la adenda | Arthur (C-323); el juego, Claude | ADR-0013, adenda del 2026-12-21 |
| 6 | La asignación de la lavandería dice que solo trae a los suyos; los independientes los sigue asignando la administración (C-260) | Decirlo / mostrarle también a los independientes, que cambia C-260 | Arthur (C-324); la lectura, Claude | repartidor-E53 |
| 7 | Los módulos de la lavandería y del repartidor siguen las imágenes de la Propuesta 04: botón de píldora, etiqueta con fondo suave, ícono en cada dato, franja en el pedido por aceptar y logotipo arriba. El botón y la etiqueta son de toda la app | El recuadro "Esta semana" del mock queda fuera: el inicio no recibe ese dato | Arthur (C-325); el detalle, Claude | `mocks/Lavandi - Propuesta 04/` |
| 8 | Rechazar un pedido no lo cierra: vuelve a la lavandería con "Falta repartidor", quién lo rechazó y "Asignar a otro" | El servidor ya lo hacía (repartidor-E18); faltaba que se notara | Arthur (C-327); cómo se ve, Claude | repartidor-E54 |
| 9 | "Asignar varios": se marcan pedidos, se elige a un repartidor y se confirma una vez; con otro repartidor se repite | Repartirlos solos entre varios: el contrato no pide asignación automática | Arthur (C-327); el recorrido, Claude | repartidor-E55 |
| 10 | Filtros con cuántos hay. Lavandería: Todos, Nuevos, Falta repartidor, En proceso, Rechazados y Cancelados. Repartidor: Todos, Nuevos, En curso, Rechazados y Cancelados | Los 50 cerrados más recientes; los entregados siguen en su historial | Arthur (C-327); los nombres y el tope, Claude | pedidos-lavanderia-E22 y E23; repartidor-E56 y E57 |
| 11 | Lo nuevo va hasta arriba, del último al primero; después lo que no tiene repartidor y lo que está en proceso, de la recolección más próxima a la más lejana | Todo de lo más nuevo a lo más viejo, que esconde lo que hay que recoger hoy | Arthur (C-328) | pedidos-lavanderia-E23; repartidor-E57 |
| 12 | La barra de los cinco estados va también en "Mis pedidos" y en la pantalla principal, que se consultan cada 30 segundos | Solo en la lista / en los dos lados | Arthur (C-329); el inicio, Claude | historial-E24; cercanas-E28 |
| 13 | La pantalla principal del usuario sigue la imagen a03-principal-mapa: mapa de orilla a orilla con "Centrar el mapa", hoja con las lavanderías en tarjetas y barra inferior. "Cerrar sesión" pasa al perfil | Del mock no entran la campana, la búsqueda por nombre ni "Recoger en", que no tienen escenario | Arthur (C-329); el detalle, Claude | cercanas-E28; `mocks/Lavandi - Propuesta 04/` |

"Asignar varios" no está escrito en el contrato, que pide "Pedidos asignados" y que la lavandería o la administración
los asigne a mano (C-260): es una comodidad de esa función y no la sustituye. Conviene que Nadir lo sepa.

**Eso está fuera del contrato.** El Módulo B no tiene ninguna función de repartidores
(`NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3`). Se construyó por C-320 en su propia rama,
`feat/lavanderia-sus-repartidores`, para que se pueda dejar fuera de la entrega si no se formaliza.

## Preguntas abiertas que salieron de la sesión
| # | Pregunta | Bloquea | Fila en `deuda-de-decision.md` |
|---|---|---|---|
| 1 | ¿Cómo se formaliza con EL CLIENTE que la lavandería registre a sus repartidores: Orden de Cambio o constancia escrita sin costo? | Que la función entre en la entrega | [[DD-159]] |
