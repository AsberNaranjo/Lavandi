# Propuesta 08 · La landing más fuerte

Arthur la pidió el 2026-12-12 (C-276, `vault/meta/actas/acta-2026-12-12-landing-mas-fuerte-y-stripe.md`, en la rama
`reporte-cliente/lavandi`): "un mock más fuerte", apoyado en las mejores landings de la web, con una página "moderna y
no muy sencilla de IA". Las referencias y los patrones están en
[[referencias-de-landing-2026-12-12]] (`vault/design-system/referencias-de-landing-2026-12-12.md`), grado E.

**Es un mock.** HTML, CSS y JavaScript en un solo archivo, sin dependencias ni compilación, salvo las letras de Google
Fonts. No se conecta a nada: los formularios no envían y el mapa es ilustrativo. No es la landing de
`feat/landing-marketing` ni cuenta como evidencia de que algo esté construido.

## Cómo se abre

Doble clic en `index.html`. Las capturas de la página completa están en `capturas/computadora.png` (1440 px) y
`capturas/telefono.png` (390 px).

## Qué cambia frente a la landing actual

| Sección del A.2 | Antes | En la Propuesta 08 | Patrón de las referencias |
|---|---|---|---|
| 1. Encabezado | Lema, subtítulo, un botón y una ilustración fija | El lema del cliente con "puntualidad" resaltada; **dos puertas** ("Descarga la app" y "Tengo una lavandería"); tres promesas que sí se cumplen (ventanas de 1 hora, paso a paso, tarjeta u OXXO); la app de verdad, con un pedido que avanza de estado, y la ventana de recolección como ticket | 2, 3 y 4 |
| 2. Cómo funciona | Cuatro tarjetas | Una ruta de cuatro paradas con línea punteada; en el teléfono se desliza con el dedo. Cada parada dice qué pasa y un dato corto | 6 |
| 3. Beneficios para usuarios | Tres tarjetas iguales | Mosaico: Comodidad con las ventanas y las direcciones guardadas, Precio con el ticket del total estimado ($ —), Confianza con los cinco estados, y el bloque **"Así pagas"**: tarjeta o efectivo en OXXO | 4 y 5 |
| 4. Descarga la app | Botones de las tiendas | Franja oscura con las tiendas en "Próximamente", un espacio para el QR en computadora y la lista de lavanderías en la app | 10 |
| 5. Lavanderías partner | Texto y formulario | Titular para el dueño ("sin cambiar cómo trabaja"), **qué sigue después del formulario** en tres pasos y el mismo formulario de tres campos | 8 y 9 |
| 6. Beneficios para socios | Tres tarjetas | Los mismos tres beneficios del contrato, con "Usted lava. La app hace lo demás." y sin nombrar la pasarela | 8 |
| 7. Cobertura | "Todavía no hay zonas de servicio activas" | **Mapa interactivo** del territorio inicial (lo pide el A.2): el estado de Durango y Torreón y Matamoros; cada municipio se ilumina al tocarlo, con su estado ("Próximamente"), y "¿No ves tu municipio? Escríbenos por WhatsApp" | 7 |
| 8. Testimonios | Tres marcadores | Marcadores honestos: "Pronto, la palabra de nuestros primeros clientes" | 14 |
| 9. Preguntas frecuentes | Acordeón | Acordeón con `<details>` nativo, en dos columnas en computadora | 11 |
| 10. Prensa | Texto | "¿Escribes sobre Lavandi?" con el contacto para medios y huecos para logos, sin logos prestados | 15 |
| 11. Contacto y soporte | Datos y formulario | WhatsApp y correo como tarjetas, más el formulario | 12 |
| 12. Pie legal | Pie | Pie oscuro con la navegación y los enlaces legales | — |
| Todo el sitio, en el teléfono | Menú | **Barra fija abajo** que aparece al pasar el encabezado: "Descarga la app" y, en las secciones de lavanderías, "Quiero ser socio" | 1 |

## Decisiones del mock, por revisar

- **Tipografía:** el titular del encabezado llega a 66 px en computadora, por encima del 36 de la escala
  (`tokens.json`, `despliegue`). Es para la página de marketing; si se acepta, la escala necesita un tamaño "portada".
- **Pagos seguros** ya no nombra la pasarela ("por medio de Conekta" en la landing actual): con el cambio a Stripe
  (C-277) el nombre cambiaría, y al cliente no le aporta.
- **"¿Cómo pago?"** dice "en efectivo en una tienda OXXO", no "OXXO Pay", que es nombre de un producto de Conekta.
- **"¿Qué servicios puedo pedir?"** dice "lavado y lavado con planchado": el lavado en seco espera DD-010.
- **El mapa** es ilustrativo, con un contorno aproximado; la página usa los polígonos reales (ADR-0009). Los municipios
  de la lista son ejemplos del territorio, no zonas activas.
- **Monograma "L"** en lugar del logotipo, como los demás mocks (`mocks/LEEME.md`, regla 1).

## Lo que no inventa

Sin cifras de clientes ni calificaciones, sin precios ($ —), sin logos de prensa y sin garantías que no estén
decididas (re-lavado, seguro de prendas). Lavanderías, folio, direcciones y horarios son de ejemplo y lo dicen.

## Lo que falta para llevarlo a la landing

- Que Arthur, y Nadir para lo que vea el público, aprueben la dirección visual.
- Los textos de EL CLIENTE (DD-117), el correo y el WhatsApp de contacto (DD-119) y los requisitos para socios, que no
  están definidos y por eso el mock no los lista.
- Medir PageSpeed en el teléfono con GTM, GA4 y Meta Pixel cargados (ADR-0011): el mock no carga imágenes ni librerías,
  pero la animación del encabezado y las letras se miden con la página real.
