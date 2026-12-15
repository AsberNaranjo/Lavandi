## Context

- Es F-A01, en el sprint 03, del 7 al 13 de diciembre de 2026, con 2 h en el plan
  (`vault/formas-de-trabajo/sprints/plan-de-sprints.md`).
- Parte de `base` (la app y el nombre desde configuración) y de `registro` (las pantallas a las que lleva).
- Los textos y las imágenes son de EL CLIENTE (DD-081, límite sugerido el 7 de diciembre). Los mocks
  `mocks/usuario/a01-bienvenida.html` y `a01-informativas.html` traen relleno: orientan, no son el contenido.

## Goals / Non-Goals

**Goals:**

- La bienvenida y las tres informativas, con su contenido en un archivo aparte, listas para recibir el de EL CLIENTE
  sin tocar las pantallas.

**Non-Goals:**

- Redactar los textos o elegir las imágenes: son de EL CLIENTE.
- El ícono y la pantalla de arranque nativa.
- Decidir cuándo se vuelve a mostrar la bienvenida (bienvenida-E02).

## Decisions

Lo sostienen ADR-0002 (la app), ADR-0013 (los tokens del design system) y ADR-0017 (la navegación con expo-router). El
nombre del producto sale de la configuración que deja `base`. Ninguno de los seis componentes del design system cubre
estas pantallas (`vault/contrato/inventario-funcional.md`, sección 8): se arman con los tokens.

Dos decisiones del 2026-12-15, grado D, por el paquete P11 de la auditoría de esa noche y la prueba como cliente nuevo
(hallazgos E15 y D1). Las tomó Claude por encargo; las revisa Arthur:

1. **El saludo del inicio de sesión depende de si en el teléfono ya hubo una sesión (bienvenida-E04).** La app guarda
   una marca en el almacén cifrado al abrir una sesión (`sesion.hubo`, `movil/src/sesion/almacen.ts`); cerrarla no la
   borra y reinstalar sí (registro-E32). Sin la marca, el arranque y la tercera informativa abren el inicio de sesión
   con `?nueva=si`: "Te damos la bienvenida", "Crear cuenta" con el botón principal y la entrada con su cuenta debajo,
   con el secundario. Con la marca, el de siempre, "Hola de nuevo". Sigue siendo la misma pantalla del mock, sin la
   entrada aparte que retiró C-237. Alternativa descartada: un parámetro solo al terminar las informativas, que volvía a
   decir "Hola de nuevo" a quien cerraba la app sin registrarse.
2. **El contenido provisional deja de parecer sin terminar (bienvenida-E07).** El lema es la línea de la marca que dio
   EL CLIENTE para el manual de identidad (C-77, con "puntualidad" de C-99): no es el texto de la bienvenida que pide
   DD-081, pero es suyo y ya está aceptado. Las informativas llevan un dibujo distinto cada una (el teléfono con el pin,
   la lavadora de carga frontal y los pasos del pedido; `movil/src/bienvenida/Dibujo.tsx`), hecho con vistas y tres
   tokens nuevos de la capa semántica, `ilustracion_fondo`, `ilustracion_trazo` e `ilustracion_acento` (Cielo, Agua y
   Limón, los colores que la paleta reserva para ilustración; `vault/design-system/tokens.json` 0.3.0). No hay imagen
   de terceros ni archivo que licenciar. El archivo de contenido acepta una imagen o un dibujo, así que las imágenes de
   EL CLIENTE entran sin tocar las pantallas (bienvenida-E05).

## Tablas y migración

No crea ni usa tablas: todo vive en `movil/` y el servidor no cambia. No hay migración, ni prueba de esquema de
`modelo-de-datos` que correr. Las pantallas a las que lleva (registrarse o iniciar sesión) usan las tablas de
`registro-e-inicio-de-sesion`, no esta.

## Risks / Trade-offs

- [El contenido de EL CLIENTE no llega para el 7 de diciembre] → Las pantallas se construyen con contenido
  provisional y F-A01 no se acredita (DD-081). No detiene otra tarea.
- [El contenido vive en la app y cambiarlo pide una versión nueva] → Es lo mínimo que cumple. Un ajuste de texto o de
  imagen es un "ajuste menor de contenido" del soporte (`NSV-2026-001-v8.pdf:23:ANEXO A, Sección A.7`). Servirlo
  desde el servidor sería construir de más.

## Open Questions

**Resueltas el 2026-11-20 (C-225, "apegado al contrato"):**

- 1: solo la primera vez; con la sesión abierta, se entra directo (DD-092 cerrada). Es bienvenida-E02.
- 2: "Saltar" y "Ya tengo cuenta" no entran: no tienen cita.
- 3: la estructura del mock: lema e ilustración en la bienvenida; título, texto e ilustración en cada informativa.
- 4: una pantalla propia, no la de arranque nativa.

Las preguntas, como se plantearon:

1. **Cuándo se muestran la bienvenida y las informativas:** solo la primera vez, en cada apertura sin sesión o también
   con la sesión abierta. Bloquea bienvenida-E02. Pregunta de pantalla para Arthur (DD-092).
2. **Los atajos del mock:** "Saltar" en las informativas y "Ya tengo cuenta" desde la primera pantalla. El contrato no
   los nombra y el mock los marca "sin fila". ¿Se ponen? Pregunta de pantalla para Arthur.
3. **Qué lleva cada pantalla:** el mock pone un lema y una ilustración en la bienvenida, y título, texto e ilustración
   en cada informativa. Es estructura de pantalla, no contenido; la confirma Arthur y la llena EL CLIENTE.
4. **La "pantalla de bienvenida" del contrato** ("Splash & Onboarding") puede leerse como la pantalla de arranque
   nativa o como una pantalla propia, que es lo que dibuja el mock. Esta spec sigue al mock; si Arthur la lee como la
   nativa, cambia el requisito 1.
