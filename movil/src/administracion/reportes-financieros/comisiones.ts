// Las comisiones del periodo, por socio lavandería y en total (NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3, Módulo D #6;
// NSV-2026-001-v8.pdf:22:ANEXO A, Sección A.5, F-I10; administracion-app-E40 y E54). Las dan con la misma forma y las
// mismas cifras GET /api/administracion/ingresos ("comisiones") y la pestaña Financiero de los indicadores
// ("indicadores.comisiones"), del comentario de servidor/app/Http/Resources/ComisionesDelPeriodo.php:
//
//     { total: { pedidos, lavado, lavado_texto, comisiones, comisiones_texto, neto, neto_texto },
//       lavanderias: [ { id_publico, lavanderia, plaza, pedidos, lavado, lavado_texto, comisiones, comisiones_texto,
//                        neto, neto_texto } ] }
//
// El lavado es lo cobrado sin el envío; la comisión, el porcentaje que le aplicaba a cada lavandería al confirmarse el
// pago, congelado en el pedido; el neto, lo que le queda a la lavandería. No cuentan los cancelados ni los rechazados.
// Son lecturas provisionales de DD-020 (servidor/app/Comisiones/ComisionesDeLosPedidos.php). La app no calcula ninguna
// cifra: las escribe como las da el servidor.
import { esObjeto } from '../../configuracion/lectura';
import type { FilaDeLaTabla } from '../../piezas/TablaComparativa';

/** Los pedidos que causan comisión y sus tres montos, en pesos con dos decimales y como los lee el panel. */
export interface CifrasDeLasComisiones {
  pedidos: number;
  lavado: string;
  lavado_texto: string;
  comisiones: string;
  comisiones_texto: string;
  neto: string;
  neto_texto: string;
}

/** Las de una lavandería, con su nombre y su plaza. */
export interface ComisionesDeLaLavanderia extends CifrasDeLasComisiones {
  id_publico: string;
  lavanderia: string;
  plaza: string;
}

export interface ComisionesDelPeriodo {
  total: CifrasDeLasComisiones;
  /** De la que más comisión dejó a la que menos; vacía sin pedidos pagados en el periodo. */
  lavanderias: ComisionesDeLaLavanderia[];
}

/** Las columnas de la tabla, con su título, en el orden del panel. */
export const COLUMNAS_DE_LAS_COMISIONES = [
  { clave: 'pedidos', titulo: 'Pedidos' },
  { clave: 'lavado', titulo: 'Lavado' },
  { clave: 'comisiones', titulo: 'Comisión' },
  { clave: 'neto', titulo: 'Para la lavandería' },
] as const;

export const TEXTOS_DE_LAS_COMISIONES = {
  titulo: 'Comisiones por socio',
  lavanderia: 'Lavandería',
  total: 'Total',
  sinPedidos: 'Sin pedidos pagados en el periodo.',
  // Cómo se calcula, en una línea, sin el número de la DD (design.md de administracion-en-la-app, sección 5).
  comoSeCalcula:
    'La comisión de cada pedido pagado es el porcentaje que le aplicaba a su lavandería al pagarse, sobre el lavado sin el envío. No cuentan los cancelados ni los rechazados.',
} as const;

/** Las filas de la tabla comparativa: una por lavandería, con su plaza debajo, y el total al final. */
export function filasDeLasComisiones({ total, lavanderias }: ComisionesDelPeriodo): FilaDeLaTabla[] {
  const cifras = (fila: CifrasDeLasComisiones) => ({
    pedidos: String(fila.pedidos),
    lavado: fila.lavado_texto,
    comisiones: fila.comisiones_texto,
    neto: fila.neto_texto,
  });
  return [
    ...lavanderias.map((fila) => ({
      clave: fila.id_publico,
      nombre: fila.lavanderia,
      detalle: fila.plaza,
      cifras: cifras(fila),
    })),
    {
      clave: 'total',
      nombre: TEXTOS_DE_LAS_COMISIONES.total,
      cifras: cifras(total),
    },
  ];
}

/** Las comisiones leídas campo por campo; null si no son del contrato. */
export function leerComisionesDelPeriodo(valor: unknown): ComisionesDelPeriodo | null {
  if (!esObjeto(valor) || !Array.isArray(valor.lavanderias)) {
    return null;
  }
  const total = leerCifras(valor.total);
  const lavanderias = valor.lavanderias.map(leerDeLaLavanderia);
  if (!total || !lavanderias.every((fila): fila is ComisionesDeLaLavanderia => fila !== null)) {
    return null;
  }
  return { total, lavanderias };
}

function leerDeLaLavanderia(valor: unknown): ComisionesDeLaLavanderia | null {
  const cifras = leerCifras(valor);
  if (
    !cifras ||
    !esObjeto(valor) ||
    !esTexto(valor.id_publico) ||
    !esTexto(valor.lavanderia) ||
    !esTexto(valor.plaza)
  ) {
    return null;
  }
  return {
    id_publico: valor.id_publico,
    lavanderia: valor.lavanderia,
    plaza: valor.plaza,
    ...cifras,
  };
}

function leerCifras(valor: unknown): CifrasDeLasComisiones | null {
  if (
    !esObjeto(valor) ||
    typeof valor.pedidos !== 'number' ||
    !Number.isInteger(valor.pedidos) ||
    valor.pedidos < 0 ||
    !esMonto(valor.lavado) ||
    !esTexto(valor.lavado_texto) ||
    !esMonto(valor.comisiones) ||
    !esTexto(valor.comisiones_texto) ||
    !esMonto(valor.neto) ||
    !esTexto(valor.neto_texto)
  ) {
    return null;
  }
  return {
    pedidos: valor.pedidos,
    lavado: valor.lavado,
    lavado_texto: valor.lavado_texto,
    comisiones: valor.comisiones,
    comisiones_texto: valor.comisiones_texto,
    neto: valor.neto,
    neto_texto: valor.neto_texto,
  };
}

function esTexto(valor: unknown): valor is string {
  return typeof valor === 'string';
}

// Un monto del servidor: pesos con dos decimales, en texto ("19.80").
function esMonto(valor: unknown): valor is string {
  return typeof valor === 'string' && /^-?\d+\.\d{2}$/.test(valor);
}
