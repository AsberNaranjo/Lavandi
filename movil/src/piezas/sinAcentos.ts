// Para buscar sin distinguir mayúsculas ni acentos ("torreon" encuentra Torreón; "sueter", Suéteres). Lo usan el
// buscador del selector (src/piezas/Selector.tsx) y el de las prendas del pedido (src/pedido/prendas.ts).
//
// Las vocales con acento o diéresis y la eñe, en su letra simple. Sin String.prototype.normalize, para no depender de
// cómo lo trae el motor de JavaScript de cada plataforma.
const LETRAS_SIMPLES: Record<string, string> = { á: 'a', é: 'e', í: 'i', ó: 'o', ú: 'u', ü: 'u', ñ: 'n' };

/** El texto en minúsculas y sin acentos. */
export function sinAcentos(texto: string): string {
  return texto.toLowerCase().replace(/[áéíóúüñ]/g, (letraConAcento) => LETRAS_SIMPLES[letraConAcento]);
}
