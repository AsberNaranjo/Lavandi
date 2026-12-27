---
estado: vigente
grado: E
fuente: investigación en la web de un agente, consultada el 2026-12-12, con lectura de cada página y medición en Chrome DevTools a 390×844; pedida por Arthur (C-276, acta-2026-12-12-landing-mas-fuerte-y-stripe.md, en la rama reporte-cliente/lavandi). SIN VERIFICAR en lo que se marca
fecha: 2026-12-12
dueño: Arthur Naranjo
---
# Referencias para la landing (2026-12-12)

Grado E: todo esto es de sitios de terceros, consultado el 2026-12-12. Los pesos son de una sola carga, sin limitar la
red: sirven para comparar entre sitios y no son una nota de PageSpeed. Lo que no se pudo abrir o medir dice
`SIN VERIFICAR`. Sirvió para la Propuesta 08 de la landing (`mocks/Lavandi - Propuesta 08 - Landing/`).

## Qué se revisó

- **Lavandería a domicilio (8):**
  - Rinse: https://www.rinse.com/
  - Poplin: https://www.poplin.co/
  - Hampr: https://www.hampr.com/
  - Washmen: https://www.washmen.com/
  - Laundryheap México: https://www.laundryheap.com/es-mx
  - GetLavado, de Lima: https://getlavado.com/
  - Laundry.cl, de Santiago: https://www.laundry.cl/
  - Mr Jeff: https://mrjeffapp.com/ (la de México, https://mrjeff.com.mx/, no cargó: SIN VERIFICAR).
- **Marketplaces de dos lados, la parte de socios (4):**
  - Uber Eats socios MX: https://merchants.ubereats.com/mx/es/
  - DiDi Food restaurantes MX: https://web.didiglobal.com/mx/food/restaurantes/
  - Airbnb anfitriones MX: https://www.airbnb.mx/host/homes
  - Laundryheap socios MX: https://www.laundryheap.com/es-mx/partner

  La de Rappi devolvió 404: SIN VERIFICAR.
- **E-commerce (5), a pedido de Arthur:**
  - Mercado Libre MX: https://www.mercadolibre.com.mx/
  - Dollar Shave Club: https://us.dollarshaveclub.com/
  - Allbirds: https://www.allbirds.com/
  - Warby Parker: https://www.warbyparker.com/
  - Liverpool: https://www.liverpool.com.mx/tienda/home

  También se vio Glossier, sin aporte.
- **Buenas prácticas:**
  - NN/g sobre encabezados fijos: https://www.nngroup.com/articles/sticky-headers/
  - NN/g sobre acordeones en el teléfono: https://www.nngroup.com/articles/mobile-accordions/
  - Baymard, tendencias móviles 2026: https://baymard.com/blog/mobile-ux-ecommerce
  - web.dev sobre LCP: https://web.dev/articles/optimize-lcp
  - Unbounce, Conversion Benchmark Report: https://unbounce.com/conversion-benchmark-report/
  - Google sobre intersticiales: https://developers.google.com/search/docs/appearance/avoid-intrusive-interstitials (fecha SIN VERIFICAR)

## Los patrones que valen para Lavandi, por impacto

1. **Una sola acción fija abajo en el teléfono,** que aparece al pasar el encabezado: "Descarga la app"; en las
   secciones de lavanderías, "Quiero ser socio". Ref.: Airbnb, Rinse, DiDi; NN/g. Aplica a todo el sitio.
2. **El encabezado en lenguaje sencillo,** con el qué y el cómo; el dato duro es la ventana de una hora y el pago con
   tarjeta u OXXO, sin cifras. Ref.: Laundryheap MX, Hampr; Unbounce, que encontró más conversión en textos de nivel
   primaria. Sección 1.
3. **Dos puertas desde el inicio:** "Descarga la app" y "Tengo una lavandería". Ref.: Allbirds, Warby Parker. Laundryheap,
   GetLavado y Mr Jeff esconden a los socios en el pie. Sección 1.
4. **Confianza hecha de promesas que se cumplen, no de cifras.** Ref.: Mercado Libre, Dollar Shave Club. Garantías como
   re-lavado o seguro de prendas solo si Nadir y EL CLIENTE las deciden. Secciones 3 y 6.
5. **Un bloque "Así pagas"** que nombra el efectivo en OXXO. Ref.: Mercado Libre. Secciones 3 y 9.
6. **Cuatro pasos con un verbo y una frase de qué pasa.** Ref.: Washmen, Hampr, Rinse. Sección 2.
7. **La cobertura en tres capas:** el mapa de polígonos propios (ADR-0009), la lista de municipios en texto y "¿No ves
   tu municipio? Escríbenos". Ref.: Hampr ("vamos creciendo ciudad por ciudad"), GetLavado, Laundry.cl. Sección 7.
8. **Socios en tres bloques más "qué sigue después del formulario".** Ref.: Airbnb, Laundryheap socios, DiDi. Los
   requisitos y los tiempos no están definidos: no se escriben. Secciones 5 y 6.
9. **El formulario de interés corto,** con errores que dicen qué corregir y un mensaje de qué sigue. Ref.: GetLavado,
   Uber Eats; Baymard. Secciones 5 y 11.
10. **Bajar la app sin interrumpir:** las tiendas y un QR en computadora, con una razón concreta. Ref.: Liverpool,
    Washmen; Google desaconseja las ventanas emergentes. Sección 4.
11. **De 6 a 8 preguntas con `<details>` nativo,** sobre dudas reales. Ref.: Washmen, DiDi; NN/g. Sección 9.
12. **WhatsApp a la vista** para quien usa poco lo digital. Ref.: Laundry.cl. Secciones 5 y 11.
13. **El peso como regla de diseño:** sin video, mapa en SVG en línea, ningún tercero fuera de GA4, Meta y GTM. Para
    comparar: Laundryheap MX ~550 KB, DiDi 8.3 MB, Warby Parker 32 MB. Todo el sitio.
14. **Testimonios honestos al lanzar** y, después, con nombre, colonia y foto real. Ref.: Poplin. Sección 8.
15. **Prensa sin logos prestados:** si no hay notas, solo el contacto para medios. Sección 10.

## Lo que no conviene copiar

- Cifras de prueba social ("400k+ clientes", "4.9", "7,000+ reviews"): Lavandi no las tiene y no se inventan.
- Logos de prensa sin menciones reales.
- Video en el encabezado: es lo que más baja PageSpeed.
- Ventanas emergentes al cargar y varias capas fijas a la vez.
- Chat de terceros, Trustpilot, anuncios y formularios externos: pesan, y el chat en vivo no está en el contrato.
- Funciones nuevas: calculadoras de ganancias o cotizadores. No hay precios, y salen del A.2.
- Titulares abstractos, páginas de más de 15 pantallas y encabezados de temporada.
