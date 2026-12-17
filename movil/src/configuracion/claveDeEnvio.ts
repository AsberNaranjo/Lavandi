// La clave de envío de una petición que crea algo en el servidor: el aviso masivo (administracion-app-E51) y el pedido al
// aceptar el resumen (confirmacion-E21; hallazgo I4 de la auditoría del 2026-12-09). Con la misma clave, el servidor no
// crea dos veces lo mismo cuando la respuesta se pierde y la app reintenta. No es un secreto.

/** Una clave nueva: única para la cuenta en la práctica, sin depender de la criptografía del motor de JavaScript. */
export function claveDeEnvioNueva(): string {
  const azar = () => Math.random().toString(36).slice(2, 10);
  return `${Date.now().toString(36)}-${azar()}-${azar()}`;
}

/** La huella de un texto: FNV-1a de 32 bits, en hexadecimal. Para distinguir dos contenidos, no para proteger nada. */
export function huellaDelTexto(texto: string): string {
  let huella = 0x811c9dc5;
  for (let indice = 0; indice < texto.length; indice += 1) {
    huella ^= texto.charCodeAt(indice);
    huella = Math.imul(huella, 0x01000193) >>> 0;
  }
  return huella.toString(16).padStart(8, '0');
}
