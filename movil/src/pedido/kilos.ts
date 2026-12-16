// Los kilos que la persona calcula que lleva y el precio estimado del pedido (C-296; confirmacion-E16 y E17). El
// contrato cobra por kilo ("precios por kilo", NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3, Módulo A #5) y pide un
// "precio estimado" en el resumen (Módulo A #9): es kilos por el precio por kilo del servicio en esa lavandería. No
// incluye el envío, que sigue sin precio (DD-019, DD-025), y es el monto que se cobra antes de recolectar (pago-E14).
//
// El mínimo, el máximo y el paso del selector los da el servidor en el perfil de la lavandería ("kilos"), los mismos
// con que valida el pedido (servidor/config/pedidos.php). Si no llegan, la app usa KILOS_POR_OMISION, los valores por
// omisión de allá: son provisionales, límites técnicos, no datos del negocio (DD-012, DD-025). Si cambian allá, cambian
// aquí (__tests__/confirmacion/kilos.test.ts lo comprueba contra el archivo del servidor).
//
// El dinero no pasa por números con decimales: el precio llega como texto ("18.00") y la cuenta se hace en centavos,
// redondeando como la base (pedido_servicios.monto_estimado, una columna generada en numeric con dos decimales).

/** Cómo se eligen los kilos: desde el mínimo hasta el máximo, de paso en paso. */
export interface LimitesDeKilos {
  minimo: number;
  maximo: number;
  paso: number;
}

/** Los de servidor/config/pedidos.php cuando el entorno no los cambia. Provisionales: no son datos del negocio. */
export const KILOS_POR_OMISION: LimitesDeKilos = { minimo: 1, maximo: 50, paso: 0.5 };

/** Los kilos van con hasta dos decimales, como pedido_servicios.cantidad_estimada. */
const CENTESIMOS = 100;

/**
 * Los límites como los manda el servidor, en texto con dos decimales; null si no sirven: alguno no es un número positivo,
 * el mínimo pasa del máximo, o el mínimo o el máximo no caen en el paso.
 */
export function leerLimitesDeKilos(valor: unknown): LimitesDeKilos | null {
  if (typeof valor !== 'object' || valor === null) {
    return null;
  }
  const { minimo, maximo, paso } = valor as Record<string, unknown>;
  const [min, max, cada] = [minimo, maximo, paso].map(centesimos);
  if (min === null || max === null || cada === null || min > max || min % cada !== 0 || max % cada !== 0) {
    return null;
  }
  return { minimo: min / CENTESIMOS, maximo: max / CENTESIMOS, paso: cada / CENTESIMOS };
}

/** Un número positivo, en número o en texto, con hasta dos decimales, contado en centésimos; null si no lo es. */
function centesimos(valor: unknown): number | null {
  const numero = typeof valor === 'string' && valor.trim() !== '' ? Number(valor) : valor;
  if (typeof numero !== 'number' || !Number.isFinite(numero) || numero <= 0) {
    return null;
  }
  const enCentesimos = Math.round(numero * CENTESIMOS);
  return Math.abs(enCentesimos - numero * CENTESIMOS) < 1e-6 ? enCentesimos : null;
}

/** Los kilos dentro de los límites y en el paso: el más cercano que se puede elegir. */
export function ajustarKilos(kilos: number, { minimo, maximo, paso }: LimitesDeKilos): number {
  const pasos = Math.round((Math.min(Math.max(kilos, minimo), maximo) - minimo) / paso);
  return redondear(minimo + pasos * paso);
}

/** Un paso más o un paso menos, sin salir de los límites. */
export function moverKilos(kilos: number, direccion: 1 | -1, limites: LimitesDeKilos): number {
  return ajustarKilos(kilos + direccion * limites.paso, limites);
}

/**
 * Como moverKilos(), con el cero antes del mínimo: los kilos de otras prendas, que pueden no ser ninguno (C-298). De 0
 * se sube al mínimo, y del mínimo se baja a 0.
 */
export function moverKilosDesdeCero(kilos: number, direccion: 1 | -1, limites: LimitesDeKilos): number {
  if (kilos <= 0) {
    return direccion === 1 ? limites.minimo : 0;
  }
  if (direccion === -1 && kilos <= limites.minimo) {
    return 0;
  }
  return moverKilos(kilos, direccion, limites);
}

// Sin el ruido de la suma con decimales: 0.1 + 0.2 da 0.3.
function redondear(kilos: number): number {
  return Math.round(kilos * CENTESIMOS) / CENTESIMOS;
}

/** "5 kg", "5.5 kg", "2.25 kg": sin ceros de más. */
export function kilosEnTexto(kilos: number): string {
  return `${redondear(kilos)} kg`;
}

/**
 * El precio estimado en centavos: kilos por precio por kilo. Con dos decimales en cada uno, el producto exacto va en
 * diezmilésimos de peso y se redondea a centavos, la mitad hacia arriba, como la base. null si el precio no es del
 * contrato ("18.00").
 */
export function precioEstimadoEnCentavos(kilos: number, precioPorKilo: string): number | null {
  if (!/^\d+(\.\d{1,2})?$/.test(precioPorKilo)) {
    return null;
  }
  const [enteros, decimales = ''] = precioPorKilo.split('.');
  const precioEnCentavos = Number(enteros) * CENTESIMOS + Number(decimales.padEnd(2, '0'));
  const kilosEnCentesimos = Math.round(kilos * CENTESIMOS);
  return Math.round((kilosEnCentesimos * precioEnCentavos) / CENTESIMOS);
}

/** Un monto del servidor en texto con dos decimales ("99.00") en centavos; null si no es de esa forma. */
export function centavosDeTexto(monto: string): number | null {
  if (!/^\d+\.\d{2}$/.test(monto)) {
    return null;
  }
  const [enteros, decimales] = monto.split('.');
  return Number(enteros) * CENTESIMOS + Number(decimales);
}

/** "99.00" del servidor como "$99.00"; null si no es un monto de esa forma. */
export function montoEnTexto(monto: string | null): string | null {
  const centavos = monto === null ? null : centavosDeTexto(monto);
  return centavos === null ? null : pesosEnTexto(centavos);
}

/** Los kilos del servidor en texto ("5.50") como "5.5 kg"; null si no vienen. */
export function kilosDelServidorEnTexto(kilos: string | null): string | null {
  const numero = kilos === null ? Number.NaN : Number(kilos);
  return Number.isFinite(numero) && numero > 0 ? kilosEnTexto(numero) : null;
}

/** "$99.00", "$1,234.50": en pesos, con dos decimales. */
export function pesosEnTexto(centavos: number): string {
  const enteros = Math.floor(centavos / CENTESIMOS);
  const resto = String(centavos % CENTESIMOS).padStart(2, '0');
  return `$${enteros.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',')}.${resto}`;
}
