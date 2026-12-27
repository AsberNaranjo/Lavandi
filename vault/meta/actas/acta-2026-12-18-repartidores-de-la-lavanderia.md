---
estado: vigente
grado: C
fuente: sesión con Arthur Naranjo del 2026-12-18
fecha: 2026-12-18
dueño: Arthur Naranjo
---
# Acta — 2026-12-18 — Los repartidores de la lavandería y la presentación corregida

Participantes: Arthur Naranjo · Claude Code.
Fase(s) de la sesión: desarrollo (cimiento cerrado, C-218).

Antes de numerar se revisó el mayor C-NN y el mayor DD en todas las ramas locales, de `origin` y de `upstream`: eran
C-305 (`acta-2026-12-17-fotos-de-la-entrega.md`, rama `feat/repartidor-fotos-de-entrega`, sin unir) y DD-151 (rama
`cliente/reunion-2026-12-03` de Nadir, sin unir).

## Declaraciones (grado C)

- C-306 (Arthur Naranjo). Después de ver cómo asigna la lavandería: "a lo que voy es que debemos tener una forma de
  distinguir a los de lavandería de los independientes, porque los independientes se dan de alta ellos; los de
  lavandería, ellos deberían de darlos de alta, o algo con lo que podamos vincularlos". Y luego: "en teoría la
  lavandería debería proporcionarles usuarios". Se lee así: hay dos clases de repartidor, los de una lavandería y los
  independientes; los independientes se registran solos en la app, y a los de una lavandería la lavandería debería
  crearles su cuenta, o al menos debe haber algo que los ligue a ella.
- C-307 (Arthur Naranjo). Al saber que eso está fuera del contrato: "ok entonces pues así hay que dejarlo pues". Cierra
  DD-152 con la opción A: no se propone Orden de Cambio; todos los repartidores se registran en la app, EL CLIENTE los da
  de alta y la administración liga a los de una lavandería desde el panel. Las tres mejoras que cabían dentro del
  contrato (ligar también desde la app, alta y lavandería en un paso, etiqueta "Independiente") no se piden.
- C-308 (Arthur Naranjo). Compartió `Lavandi_corregida (1).pdf`: "puedes checar este documento, creo que piden algo".
  Lo que dice el documento está abajo; no sube a grado C por estar aquí.
- C-309 (Arthur Naranjo). Sobre la imagen "Ve en qué va su pedido" de la lámina 5, que la app no tenía igual, y las
  cinco frases que propuso Claude para cada estado: "sí, adelante, ya tenemos que finalizar esto". Aprueba agregar al
  seguimiento la barra de los cinco estados, la frase del estado actual con esos cinco textos y "Actualizado hace…",
  y llamar "Lavado en seco (tintorería)" al lavado en seco (estados-E33 y E34, perfil-lavanderia-E19; rama
  `feat/app-seguimiento-como-la-lamina`).

## La presentación corregida

Es la presentación para lavanderías socias del kit de prospección (`herramientas/kit-de-prospeccion/presentacion.py`),
17 láminas, con correcciones escritas encima del PDF. El documento no dice quién lo corrigió. Lo que cambia, lámina por
lámina, leído de lo que se ve en cada imagen:

1. **Lavandería y tintorería** en todo el documento: el título dice "pedidos de lavandería y tintorería a domicilio" y la
   lámina 3 agrega planchaduría ("Una aplicación para pedir lavandería, tintorería y planchaduría a domicilio"). En la
   app, la tintorería es el lavado en seco, uno de los tres tipos del contrato (`NSV-2026-001-v8.pdf:16:ANEXO A,
   Sección A.3`, Módulo A #6; `movil/src/pedido/prendas.ts:6`). La planchaduría sola, sin lavado, no es ninguno de los
   tres: [[DD-154]].
2. **"El cliente"** en lugar de "Alguien" o "Quien pide" (láminas 3 y 4), y "Lavandi conecta al cliente con sus
   negocios socios" en lugar de "Lavandi no lava: lavan sus socios".
3. **Lámina 7:** se quita "deja de preguntarle por WhatsApp"; queda "Su cliente ve el estado del pedido desde su
   celular".
4. **Lámina 8:** agrega "Y se compromete a entregar a la hora estipulada"; la capa de texto trae además "Agende a qué
   hora tendrá listo el pedido". Es lo que pregunta DD-151 (rama `cliente/reunion-2026-12-03` de Nadir, sin unir): que
   la lavandería ponga la hora de entrega al aceptar. Esa DD ya dice que capturarla a mano está fuera del contrato.
5. **Lámina 11:** cinco beneficios en lugar de cuatro; el nuevo es "Controle sus ingresos" (estadísticas del día y la
   semana, Módulo B #5).
6. **Lámina 12, condiciones:** comisión regular de 5 % (antes 20 %) y "0.005 %" para fundadoras durante el primer año
   (la capa de texto dice "0.05 %" en dos lugares); "Lavandi establece los precios según el servicio"; se quita "igual
   para todas las socias, con envío incluido". La recolección y entrega sigue igual: "Repartidores de Lavandi o personal
   propio de las lavanderías y tintorerías que ya entregan a domicilio", que es lo que ya funciona con C-307 y C-260.
   Comisión: [[DD-153]]. El envío sigue en DD-022.
7. **Lámina 13:** "¿Quién pone el precio? Lavandi, para lavanderías y tintorerías socias, según el servicio" y "No
   garantizamos un número de pedidos".
8. **Lámina 14:** "0.005 % de comisión durante el primer año, en lugar del 5 % regular. Incluye distintivo de negocio
   fundador" (antes 10 % durante tres años, en lugar del 20 %). [[DD-153]].
9. **Lámina 17:** "Reciba pedidos de lavandería, tintorería y planchaduría, según los servicios que ofrece" y "Lavandi
   establece los precios según el servicio".
10. Los encabezados de las láminas 6 y 9 salen en naranja y en rojo; los demás, en azul.

## Decisiones tomadas en la sesión
| # | Decisión | Opciones consideradas | Quién decide | ADR / nota resultante |
|---|---|---|---|---|
| 1 | Los repartidores de una lavandería se quedan como ya funcionan: se registran en la app, EL CLIENTE los da de alta y la administración los liga a su lavandería desde el panel. Sin Orden de Cambio | A, como está; B, la lavandería registra a los suyos y EL CLIENTE autoriza; C, la lavandería da el alta | Arthur (C-307) | [[DD-152]], cerrada |
| 2 | El seguimiento lleva la barra, la frase de cada estado y hace cuánto se consultó, como la lámina 5; el lavado en seco se llama "Lavado en seco (tintorería)" | Dejarlo como estaba; agregar lo de la imagen | Arthur (C-309) | `openspec/changes/estados-del-pedido/specs/estados/spec.md`, estados-E33 y E34; `openspec/changes/perfil-de-lavanderia/specs/perfil-lavanderia/spec.md`, perfil-lavanderia-E19 |

Lo que ya existe: la liga del repartidor con su lavandería (`repartidores.id_lavanderias`, migración
`servidor/database/migrations/2026_12_15_100000_asignar_pedidos_a_repartidores.php`), que la administración pone con la
acción "Lavandería" del panel; sin lavandería, el repartidor es independiente y solo la administración le asigna pedidos
(repartidor-E13 y E41; C-260). Que la lavandería cree las cuentas de sus repartidores **está fuera del contrato**: "El
alta, validación y autorización del repartidor corresponden a EL CLIENTE" (`NSV-2026-001-v8.pdf:18:ANEXO A, Sección
A.3`, Módulo C #1), la gestión de repartidores es de la administración (`NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3`,
Módulo D #2) y las seis funciones de la lavandería (Módulo B) no incluyen repartidores.

## Preguntas abiertas que salieron de la sesión
| # | Pregunta | Bloquea | Fila en `deuda-de-decision.md` |
|---|---|---|---|
| 1 | ¿Cuál es la comisión regular y la de fundadoras, por cuánto tiempo, y qué es el distintivo de fundador? | Fijar las comisiones en el panel y repartir la presentación | [[DD-153]] |
| 2 | ¿"Planchaduría" es el lavado con planchado o un servicio de solo planchado? | El catálogo de servicios | [[DD-154]] |
| 3 | ¿Quién corrigió la presentación? | Que lo que dice suba a grado C | Este acta |

## Datos grado E que Nadir confirmó (suben a C)
| Dato | Fuente original (E) | Confirmación |
|---|---|---|
