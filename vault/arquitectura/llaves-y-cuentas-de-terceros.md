---
estado: borrador
grado: mixto
fuente: servidor/.env.example y movil/.env.example de la rama entrega/app-lavandi (B); acta-2026-12-13-cuentas-de-google-y-stripe.md, C-284 y C-300 (C); huella SHA-1 de movil/android/app/debug.keystore (B); costos y reglas de Google Play y de las API de Google (E, SIN VERIFICAR)
fecha: 2026-12-16
dueño: Arthur Naranjo
---
# Lavandi: lo que hace falta para el SDK de Google Maps y las demás llaves

Para Nadir · 16 de diciembre de 2026

**El correo de la cuenta del proyecto es `lavandidurango@gmail.com`**: con él se dan de alta Google Cloud (el SDK de
Maps y las demás API), Firebase, Google Play y los demás servicios de esta lista.

Todo va a nombre de EL CLIENTE en producción (ANEXO B). Para probar se puede usar la cuenta LAVANDI de Arthur (C-284). Sin
estas llaves la app ya funciona con alternativas gratuitas; con ellas cumple lo que pide el contrato.

## 1. Google Cloud: un proyecto con cuenta de facturación activa

**Maps SDK for Android**, el mapa del contrato en Android (RN-29).
- Llave de tipo "Apps de Android", restringida al nombre de paquete y a la huella SHA-1 de la firma.
- **Para pruebas:**
  - paquete `mx.ejemplo.desarrollo`;
  - SHA-1 `5E:8F:16:06:2E:A3:CD:2C:4A:0D:54:78:76:BA:A6:F3:8C:AB:F6:25` (la llave de depuración).
- **Para producción:**
  - el paquete definitivo (DD-088);
  - la SHA-1 de la firma de Google Play, que sale en Play Console → Integridad de la app;
  - también la SHA-1 de la llave de subida.
- Va en la app como `GOOGLE_MAPS_ANDROID_API_KEY`. Sin ella, Android usa el mapa de OpenStreetMap (C-290).
- iPhone usa el mapa de Apple: no necesita llave de Google.

**Geocoding API.**
- Llave de servidor, restringida a esa API y a la IP del servidor.
- Sirve para ubicar una dirección escrita y para llenar la dirección desde el pin (C-291).
- Variable: `GOOGLE_GEOCODIFICACION_LLAVE`. Sin ella, se usa OpenStreetMap.

**Places API (New).** Opcional.
- Sirve para las sugerencias mientras se escribe la dirección (C-292).
- Variables: `GOOGLE_PLACES_LLAVE` y `GOOGLE_PLACES_ACTIVO`.
- Es gasto del cliente (DD-137). Sin ella, las sugerencias salen de Photon, que usa los datos de OpenStreetMap.

**Maps JavaScript API.**
- Llave de navegador, restringida a la dirección del panel web.
- Sirve para el mapa de calor de los indicadores.
- Variable: `GOOGLE_MAPS_PANEL_LLAVE`. Sin ella, el panel muestra la tabla.

**Inicio de sesión con Google (OAuth).**
- Requiere la pantalla de consentimiento.
- Requiere tres IDs de cliente:
  - web;
  - Android, con el paquete y la SHA-1;
  - iOS.
- Variables: `EXPO_PUBLIC_GOOGLE_WEB_CLIENT_ID` y `EXPO_PUBLIC_GOOGLE_IOS_CLIENT_ID` en la app, y `GOOGLE_CLIENTES_OAUTH` en el servidor.

**El costo** de cada API depende del uso, con cuotas gratuitas por API. No está verificado (grado E): hay que revisarlo en la consola al crear el proyecto.

## 2. Firebase, en el mismo proyecto de Google, para los avisos al celular

- La app de Android registrada con el paquete. Da el archivo `google-services.json` (`GOOGLE_SERVICES_JSON`).
- Una cuenta de servicio para el servidor (`FCM_CREDENCIALES`).
- Para iPhone, la llave APNs, que sale de la cuenta de Apple.

## 3. Cuentas de tiendas

- **Apple Developer**, a nombre de una persona o de la empresa (DD-017). Es necesaria para el iPhone, sus avisos y la App Store.
- **Google Play Console.** Si es personal, Google pide una prueba cerrada con 12 testers durante 14 días antes de publicar (grado E).

## 4. Lo demás para cobrar y operar

- **Stripe en producción**, a nombre del cliente y con OXXO activado: la llave secreta y la de avisos (`PASARELA_STRIPE_LLAVE`, `PASARELA_STRIPE_LLAVE_AVISOS`). Falta la Orden de Cambio firmada (DD-079).
- **Correo:** un proveedor como Resend, con el dominio verificado (`MAIL_*`).
- **Fotos:** un almacén compatible con S3 (`AWS_*`).
- **Servidor y dominio:** el hosting (DD-070) y el dominio `lavandi.mx`.
- **WhatsApp Business:** el número para el chat de soporte (`SOPORTE_WHATSAPP`).
