---
estado: vigente
grado: B
fuente: dos notas de voz de WhatsApp del 2026-12-13, 15:53 y 15:59, dirigidas a Nadir y pasadas a Arthur Naranjo el mismo día (acta-2026-12-13-cuentas-de-google-y-stripe, C-282); transcripción local con Whisper (modelo medium), revisada por Claude
fecha: 2026-12-13
dueño: Arthur Naranjo
---
# Tanda del 2026-12-13 — Dos notas de voz: a qué hora tiene listo el pedido la lavandería

Dos notas de voz de WhatsApp del 13 de diciembre, a las 15:53 y a las 15:59, mandadas a un grupo y dirigidas a Nadir
("Te encargo de eso, Nadir"). **Quién habla no consta**: habla por EL CLIENTE ("para nosotros lo que manejamos mucho es
la puntualidad") y comenta una de las presentaciones para lavanderías que mandó Nadir (C-262; actas del 2026-12-03 y
del 2026-12-04, en la rama `cliente/reunion-2026-12-03`).

**Los audios no se versionan.** El repositorio es público y son la voz de una persona. Están en
`notas-locales/cliente-recibido/2026-12-13/`, con el nombre que les puso WhatsApp. Sus sumas SHA-256 empiezan con
`0e04677eda77ce92` (15:53) y `226ea6f064c841dd` (15:59).

**Cómo se transcribió.** En local, con Whisper (modelo medium), sin mandar el audio a ningún servicio. Se quitaron
muletillas y se puntuó. Lo que no se oye claro va entre corchetes.

## Nota 1 — `WhatsApp Ptt 2026-12-13 at 3.53.46 PM.ogg` (63 s)

> Hola, ¿cómo están? Buenas tardes. Oiga, estoy checando aquí lo que mandaron, Nadir, para platicar con las
> lavanderías. Y aquí, en la hoja número 6, es cómo les llega el pedido a las lavanderías, y si lo rechazan, por qué lo
> rechazan. Nada más que falta que ellos, en el pedido, también se comprometan a qué hora lo tienen listo en las
> lavanderías. Nada más queremos saber a qué hora lo tienen listo, para que el cliente sepa a qué hora se le va a
> entregar. Ese detalle no lo pusieron y sí me gustaría que lo checaran, que lo platicaran y ponerlo. Estoy checando
> aquí unos temas de diseño y ahí vamos a mejorar un poquito las cosas. Estoy aquí con Eric. Que tengan buen día. Te
> encargo eso, Nadir, por favor. Gracias.

## Nota 2 — `WhatsApp Ptt 2026-12-13 at 3.59.49 PM.ogg` (49 s)

> Sí, grupo. Así como te comentaba, Nadir, mira: aquí en la 8 dice que [posibles] las lavanderías o las tintorerías
> deciden en qué horas reciben sus pedidos, pero no dicen a qué hora lo tienen listo. Para nosotros, lo que manejamos
> mucho es la puntualidad. Entonces, para que ya lo tengan en su casa puntualmente, o sea, ya si ellos lo marcan como
> listo para, en una ventanilla, el día siguiente, de la ventanilla que decida la lavandería o la tintorería, ya nada
> más se quedaría en proceso de entrega, pero se hacen los procesos un poco con más puntualidad.

## Qué piden y a dónde fue

- **Lo que piden:** que la lavandería, al recibir el pedido, se comprometa a la hora en que lo tendrá listo, para que
  la persona sepa cuándo se lo entregan. La nota 2 lo precisa: la entrega, al día siguiente, en una ventana que decide
  la lavandería o la tintorería.
- **La app hoy no lo hace** (grado B):
  - la lavandería acepta de un toque, sin dar hora (`servidor/app/Http/Controllers/Api/PedidosDeLaLavanderiaController.php:180`,
    rama `fix/auditoria-y-fotos`);
  - la persona elige solo la ventana de recolección. La de entrega quedó fuera (`movil/app/pedido/fecha-y-hora.tsx:13`,
    misma rama; DD-099);
  - "Listo" existe como estado, pero se marca cuando ya está, no se promete antes.
- **Ya lo habían pedido** en las notas del 2026-11-18 ("un día para lavar" y que la app diga "cuándo estará lista"):
  DD-078, todavía abierta. Esta tanda se anota ahí.
- **El contrato no programa una ventana de entrega:** pide la ventana de recolección (`NSV-2026-001-v8.pdf:16:ANEXO A,
  Sección A.3`, Módulo A #8). Por eso DD-099 la marca como posible Orden de Cambio (`CLAUDE.md` §2-bis).
