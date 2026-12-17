---
estado: vigente
grado: C
fuente: sesión con Arthur Naranjo del 2026-12-13
fecha: 2026-12-13
dueño: Arthur Naranjo
---
# Acta — 2026-12-13 — Las cuentas de Google y de Stripe ya existen; falta la de Apple

Participantes: Arthur Naranjo · Claude Code.
Fase(s) de la sesión: desarrollo (cimiento cerrado, C-218).

Continúa después de C-280 ([[acta-2026-12-12-landing-mas-fuerte-y-stripe]]). Antes de numerar se revisó el mayor C-NN
en todas las ramas locales, de `origin` y de `upstream`: era C-280.

## Declaraciones (grado C)

- C-281 (Arthur Naranjo). "Las cuentas ya las tengo yo, las de Google; la de Apple sí falta, y la de Stripe ya la creé
  también". Responde a la lista de cuentas de [[2026-12-03-lo-que-nos-falta]]. Se lee así: ya existen la cuenta de
  Google y la de Stripe, y falta la de Apple. No dice a nombre de quién están, si "las de Google" incluyen la consola de
  Google Play ni si esa cuenta es personal o de organización, ni si ya se compró `lavandi.mx`.
- C-282 (Arthur Naranjo). Pasó dos notas de voz del cliente del 2026-12-13, dirigidas a Nadir, y preguntó "según yo sí
  está, ¿no?". Piden que la lavandería se comprometa a la hora en que tendrá listo el pedido y que lo entregue al día
  siguiente en una ventana que ella decide ([[cliente/recibido/2026-12-13/indice|transcripción]]). La app hoy no lo
  hace (grado B, en esa nota). Se anota en DD-078.
- C-283 (Arthur Naranjo). "Estoy configurando el Stripe también, pero no sé qué debería ser", con la pantalla de Stripe
  "¿Cómo deseas aceptar pagos?": proceso de compra prediseñado, enlaces de pago, flujo de pago personalizado y, aparte,
  facturas.
- C-284 (Arthur Naranjo, 2026-12-14). "Cuentas de servidor: el de Google ya está, pero no está verificado. Las
  cuentas tienen nombre LAVANDI, tal cual", y preguntó cuál es la fecha límite. Responde en parte la pregunta 1 de
  abajo: las cuentas se llaman LAVANDI y la de Google tiene la verificación pendiente. Sigue sin decir si son de
  persona física o de organización (el nombre de la cuenta no es su titular legal), ni si "servidor" se refiere a
  Google Cloud para el backend (DD-070, abierta). La fecha se respondió con
  [[calendario-contractual]]: envío a tiendas en la semana 14 (7 al 13 de diciembre), revisión y publicación en las
  semanas 15 y 16 (14 al 27 de diciembre).
- C-285 (Arthur Naranjo, 2026-12-14). Con las seis fotos de la libreta otra vez: "Los precios que dijiste que no se
  veían bien sí se ven bien, así que debiera haber quedado ya bien actualizado este tema también". Las cifras dudosas
  de [[lista-de-precios-recibida-2026-11-14]] se releyeron ampliadas y quedan confirmadas, salvo la bata de trabajo,
  cuyo peso y precio están escritos uno encima de otro (0.100 o 0.200 kg; $4.00).
- C-286 (Arthur Naranjo, 2026-12-14). Corrige dos lecturas de C-285: "falda es 245" (Tintorería, seda o lino) y
  "cobertor queen es 192". Confirma la falda normal larga y el traje de dama bordado. Después: "Para no batallar,
  házmelos en un CSV para poner los precios yo". El CSV es un archivo de trabajo, fuera del repositorio; los precios
  que Arthur fije ahí entran al vault cuando los regrese.
- C-287 (Arthur Naranjo, 2026-12-14). Regresó el CSV (`notas-locales/PRECIOS/precios-lavandi.csv`, fuera del repositorio)
  con la columna `precio_final` llena en los cuatro renglones marcados: bata de trabajo, 0.100 kg y $4; pants de
  Tintorería, $165; almohada de Tintorería, 0; pants conjunto de Lavandería, 0. No cambió ningún otro renglón, así que
  el cobertor queen size de Tintorería queda en $192 (C-286), la sudadera normal en 0.800 kg y $32, y el pantalón de bebé
  en $26.60, como se leyeron. Qué quiere decir el 0 (que no se ofrece, o que se cobra de otra forma) no lo dijo.
- C-288 (Arthur Naranjo, 2026-12-14). Sobre el 0 de la almohada y del pants conjunto: "Es que no tienen precio, es por
  eso; igual hay que meterlo como irregularidad", y "esos son los que reportaremos al cliente". Se abre [[DD-147]].
  El reporte a EL CLIENTE lo aprueba Nadir antes de enviarse (CLAUDE.md §5).
- C-289 (Arthur Naranjo, 2026-12-14). Responde lo que faltaba de DD-016 (C-259). El reembolso: "Yo diría que por la
  misma plataforma, Stripe"; revoca la transferencia SPEI de C-259. Los 30 minutos: "cuentan desde que inicia", 30
  minutos antes de que empiece la ventana de recolección elegida, cuando el repartidor está por llegar. Sobre las
  respuestas del cliente cree que algunas ya se habían contestado; si no, pide otra lista para que las responda, y que
  lo de publicar (dominio, cuentas) quede como pendiente de implementación: lo que le importa es terminar la app.
- C-290 (Arthur Naranjo, 2026-12-14). Sobre los mapas: "Te pedí otra forma de usar los maps de manera alterna en lo
  que se resuelve lo del SDK de Google". Pide un mapa alterno en Android mientras no esté la llave de Google Maps; no
  toma la recomendación de crear la llave en su cuenta.
- C-291 (Arthur Naranjo, 2026-12-14). Al probar el APK con el mapa alterno en su teléfono: "Tenemos problemas con las
  direcciones, y cuando usamos el mapa no se coloca nada", y "en teoría el pin debería llenar todo". Pide que, al
  marcar la dirección en el mapa, el pin llene la calle, el número, la colonia, el municipio y el código postal que se
  puedan deducir del punto, y que la persona los corrija si hace falta. Cambia la decisión 4 de
  [[presupuesto-de-mapas]] y direcciones-E04, que pedían guardar el punto sin geocodificación inversa: ahora cuesta una
  consulta por dirección nueva marcada en el mapa, no una por pedido. Mientras no esté la llave de Google, la consulta
  va por la alternativa sin llave, como el mapa de C-290.
- C-292 (Arthur Naranjo, 2026-12-14). Amplía C-291: "Solo pedía que cuando el usuario quiera poner su dirección con el
  mapa se llene toda la info en automático, y al escribirla también debería haber un prellenado para que facilite el
  llenado de los datos, aunque usemos OpenStreetMap o Google Maps". Pide sugerencias mientras la persona escribe la
  dirección; al elegir una se llenan los demás datos. Funciona con Google cuando haya llave y sin ella con la
  alternativa de OpenStreetMap. Responde el pendiente "si el autocompletado de direcciones usa un servicio de pago o
  una lista propia" de [[presupuesto-de-mapas]]: usa el servicio.
- C-293 (Arthur Naranjo, 2026-12-14). Al ver en Torreón "7 lavanderías cerca de ti", con una de Durango a 212.9 km:
  "Obviamente hay que limitar: ahorita de prueba tenemos las de Durango, y si en Torreón no hay debería ser algo como
  'no hay servicios cerca de ti'; y después simulamos lavanderías ya en La Laguna, porque sí vendría a haber en Torreón,
  Matamoros y también en Gómez Palacio." Pide limitar la consulta de cercanas y sembrar lavanderías de prueba en La
  Laguna. La forma provisional del límite es la zona de servicio de la plaza, recomendación de Claude que no pone un
  radio en kilómetros: ese valor sigue abierto en DD-083, que responde EL CLIENTE vía Nadir.
- C-294 (Arthur Naranjo, 2026-12-15). Al abrir la app en su teléfono, la pantalla de arranque mostraba el ícono de la
  plantilla de Expo: "Cuando se abre hay que dejar el logo de Lavandi, porfa". La pantalla de arranque lleva el
  logotipo de la app sobre el fondo del tema (rama `feat/app-pantalla-de-arranque`).
- C-295 (Arthur Naranjo, 2026-12-15). Al probar en su teléfono la dirección nueva:
  - Sobre los avisos que quedaban fuera de la vista: "Cuando doy guardar se pone en rojo el input, pero debería
    también redirigirme a ese input que falta o faltan". Al no guardarse, la pantalla baja al primer campo que falta.
  - Sobre las sugerencias: "Ahí más bien deberían salir sugerencias, así como cuando en Uber o en el mismo Maps de
    Google salen sugerencias de las direcciones", y "¿de qué sirve el pin de mapa si no hace su función?".
  - La regla de llenado que sale de esto, como en Uber y Maps: mover el pin, pasar al mapa o elegir una sugerencia
    llena todos los campos de la dirección; lo que la persona corrige después se respeta hasta que vuelve a mover el
    pin.
- C-296 (Arthur Naranjo, 2026-12-15). Al intentar pagar en el teléfono no salía nada: el pedido se crea sin monto. "¿Cómo
  sabemos que está listo, si no veo que haya seleccionado el usuario lo que lleva o lo que quiere planchar?" Primero
  eligió que la persona agregue prendas de la libreta y que la diferencia al pesar se ajuste; después preguntó "¿qué
  dice el contrato, para no desviarnos?" y, con el texto del ANEXO A, A.3 (Módulo A #5 "precios por kilo", #6 los tres
  tipos de servicio, #9 "precio estimado"; Módulo B #3 solo cambia el estado), eligió lo que pide el contrato:
  - la persona elige el servicio y cuántos kilos calcula; el precio estimado es kilos × precio por kilo de la
    lavandería, y se cobra ese monto antes de recolectar (C-188);
  - pesar y ajustar la diferencia no se construye: queda pendiente de EL CLIENTE (DD-012);
  - no hay lista de prendas; la tintorería por pieza de la libreta choca con "precios por kilo" y se le pregunta al
    cliente;
  - el envío no entra en el estimado ni en el cobro mientras DD-022 no tenga respuesta.
- C-297 (Arthur Naranjo, 2026-12-15). Antes de dejar a Claude a cargo de terminar la app: "Asegúrate de guardar en la
  BD los datos de los usuarios de prueba, y así como direcciones, porque veo que cada que reinicias la app se pierden, y
  eso no se debería de perder. Por eso digo operativo y funcional." No se borraba nada: una dirección que no es favorita
  solo aparece en el pedido en curso, y la sesión se cerraba cuando el servidor arrancaba contra otra base. Lectura de
  Claude, para que Arthur la confirme: además de las favoritas, el paso de la dirección muestra las que la persona ya
  usó, sin cambiar direcciones-E08 (no entran a la lista de favoritas); la cuenta de cliente de prueba y sus dos
  favoritas quedan sembradas.
- C-298 (Arthur Naranjo, 2026-12-15). Revisa C-296: "Es absurdo, porque elijo el lavado estándar o con planchado; ¿no
  debería yo indicar las prendas? ¿Cómo va a saber el sistema el peso real? Más bien deberíamos basarnos en lo teórico;
  igual los pesos de ciertas prendas ya los tenemos." La persona agrega sus prendas de la lista y la app calcula los
  kilos con los pesos teóricos de la libreta (47 de las 62 prendas de lavandería y planchaduría traen peso); se sigue
  cobrando por kilo, como el contrato. Lo que no tiene peso (las 15 que la libreta cobra por pieza, como cobertores,
  chamarras y tenis, y toda la tintorería) va en un campo de kilos aproximados. El peso real sigue pendiente de EL
  CLIENTE (DD-012), y cómo cobrar en la app lo que la libreta da por pieza se le pregunta.
- C-299 (Arthur Naranjo, 2026-12-15). Amplía C-298: "Dije que te apegaras al contrato, pero si hay huecos en el mismo
  hay que resolver y ajustar cosas. De aquí yo no sé cuándo debo pagar; técnicamente solo seleccioné lo que necesito,
  mas no lo que voy a mandar a lavar, y eso ahorita es lavandería; todavía faltan las tintorerías y sería el mismo tema."
  - La persona agrega sus prendas también en el lavado en seco (tintorería), no solo en lavandería.
  - Lo que la libreta cobra por pieza (toda la tintorería y las 15 de lavandería sin peso) se cobra por pieza con el
    precio de la libreta; lo que trae peso, por kilo. Es un hueco del contrato que Arthur resuelve: el ANEXO A, A.3
    dice "precios por kilo"; la pregunta 6 para el cliente lo confirma.
  - La app dice cuándo se paga: al confirmar el resumen, el precio estimado, antes de que pasen por la ropa (C-188).
- C-300 (Arthur Naranjo, 2026-12-16). Al revisar lo que pide Nadir para el SDK de Google Maps y las demás llaves:
  "lavandidurango@gmail.com, ese es el correo que usaremos". Es la cuenta del proyecto para dar de alta los servicios de
  terceros de la lista (Google Cloud con el SDK de Maps, Firebase, Google Play y lo demás). Qué servicio queda a nombre
  de EL CLIENTE en producción sigue como lo pide el ANEXO B y DD-017.
- C-301 (Arthur Naranjo, 2026-12-16). "Empieza a hacer todo lo que necesitemos para usar ese correo y enviar mensajes
  con él y recibir ahí." Los correos de la app (confirmación del pedido, rechazo, recuperar contraseña, invitación al
  socio lavandería) salen de lavandidurango@gmail.com por el SMTP de Gmail, con una contraseña de aplicación de esa
  cuenta; ahí llegan los formularios de la landing, y es el correo de "Contacto y soporte". Responde de forma
  provisional DD-119 (a qué correo llegan los formularios). El SMTP de Gmail es para la prueba: en producción el
  proveedor y el dominio siguen como ADR-0014 y DD-070.

## Decisiones tomadas en la sesión
| # | Decisión | Opciones consideradas | Quién decide | ADR / nota resultante |
|---|---|---|---|---|
| 1 | En Stripe se elige "Proceso de compra prediseñado", sin "Facturas": el servidor abre una sesión de Checkout alojada en Stripe y la tarjeta no se escribe en la app (ADR-0024, en la rama `feat/pago-stripe`) | Proceso de compra prediseñado; enlaces de pago; flujo personalizado; facturas | Recomendación de Claude que sigue ADR-0024; la elige Arthur (C-283) | ADR-0024, en `feat/pago-stripe` |

## Preguntas abiertas que salieron de la sesión
| # | Pregunta | Bloquea | Fila en `deuda-de-decision.md` |
|---|---|---|---|
| 1 | ¿A nombre de quién están la cuenta de Google, la de Google Play y la de Stripe? EL CLIENTE contrata a su nombre los servicios de terceros (`NSV-2026-001-v8.pdf:34:ANEXO B, Sección B.11`). Una cuenta a nombre de otra persona se tiene que transferir después; la de Stripe en modo producción deposita en la cuenta bancaria de quien la abrió | Publicar en las tiendas y cobrar en producción con los datos de EL CLIENTE | DD-017 |
| 2 | ¿La cuenta de Google Play es personal o de organización? Una personal creada después del 13 de noviembre de 2023 tiene que correr una prueba cerrada con al menos 12 testers inscritos durante 14 días seguidos antes de pedir acceso a producción (R-029; grado E, support.google.com/googleplay/android-developer/answer/14151465, consultada el 2026-12-13, SIN VERIFICAR) | La publicación en Google Play | DD-017 |
| 3 | La cuenta de Apple: persona física o empresa. La de empresa pide antes el D-U-N-S | Los avisos en iPhone, la prueba en iPhone y la publicación en App Store | DD-017, DD-069 y DD-084 |
| 4 | ¿Ya se compró `lavandi.mx`? | Publicar la landing (O-11) | — |

## Datos grado E que Nadir confirmó (suben a C)
| Dato | Fuente original (E) | Confirmación |
|---|---|---|
