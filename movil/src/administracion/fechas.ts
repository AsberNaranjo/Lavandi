// El mes y la hora que comparten el tablero de la administración y sus pantallas (tarea 24.5 de
// openspec/changes/administracion-en-la-app/tasks.md; design.md, sección 5, "Los textos nuevos"), con una sola función
// cada uno, para que todas digan lo mismo.
//
// - El mes, en las tres formas de la Propuesta 7: "Noviembre" ("Noviembre, hasta hoy", en las tarjetas de Pedidos y de
//   Ingresos; administracion-app-E64), "noviembre" ("6 entregas en lo que va de noviembre", en Repartidores;
//   administracion-app-E78) y "nov." (junto a su barra, en la comparación de Pedidos; administracion-app-E64). Sale de
//   la respuesta, nunca del reloj del teléfono: de una fecha AAAA-MM-DD, como rango.desde de GET ingresos y de
//   GET indicadores/socios, o de un periodo como lo escribe el servidor por mes, "noviembre 2026", como periodo y
//   periodo_anterior de GET indicadores/operaciones (servidor/app/Indicadores/Granularidad.php:102, isoFormat
//   'MMMM YYYY' en español). La abreviatura es la del servidor, las tres primeras letras con punto, también "sep."
//   (Carbon en español, months_short; la que usa Granularidad.php:100 para los días, "lun.").
// - La hora del teléfono en HH:MM, para "al día a las" y "Sin poner al día desde las" del tablero
//   (administracion-app-E72), "Al día a las" de Ingresos (administracion-app-E79) y "Ahora ·" del monitoreo
//   (administracion-app-E80). Es la del reloj del teléfono en el instante que se le da: el de ahora, o el que guardó la
//   pantalla cuando llegó su respuesta.
//
// Ninguna da una cifra: solo dan formato a una fecha o a una hora.
import { MESES } from '../perfil/textos';

/** Un mes en las tres formas de la Propuesta 7. */
export interface MesEnTexto {
  /** "Noviembre": al principio de una frase. */
  conMayuscula: string;
  /** "noviembre": dentro de una frase. */
  nombre: string;
  /** "nov.": junto a su barra. */
  abreviado: string;
}

// Un día del calendario, sin hora ni zona, como lo dan las respuestas: el mes se lee del texto, así que no pasa por la
// zona del teléfono (el día 1 a la medianoche sigue en su mes).
const FECHA = /^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/;

// El periodo de un mes como lo escribe el servidor: el nombre del mes, en minúsculas, y el año. Ningún mes lleva acento
// ni eñe.
const PERIODO_DE_UN_MES = /^([a-z]+) \d{4}$/;

/** El mes de una fecha AAAA-MM-DD de la respuesta ("2026-11-01"); null si no es una fecha así. */
export function mesDeUnaFecha(fecha: string): MesEnTexto | null {
  const partes = FECHA.exec(fecha);
  return partes ? mesEnTexto(Number(partes[1]) - 1) : null;
}

/** El mes de un periodo de la respuesta por mes ("noviembre 2026"); null si no es el periodo de un mes. */
export function mesDeUnPeriodo(periodo: string): MesEnTexto | null {
  const partes = PERIODO_DE_UN_MES.exec(periodo);
  const mes = partes ? MESES.findIndex((nombre) => nombre === partes[1]) : -1;
  return mes === -1 ? null : mesEnTexto(mes);
}

/** La hora del teléfono en HH:MM ("10:42"): la de ese instante o, sin él, la de ahora. */
export function horaDelTelefono(instante: Date = new Date()): string {
  return `${dosDigitos(instante.getHours())}:${dosDigitos(instante.getMinutes())}`;
}

// El mes, de 0 (enero) a 11 (diciembre), en sus tres formas.
function mesEnTexto(mes: number): MesEnTexto {
  const nombre = MESES[mes];
  return {
    conMayuscula: `${nombre.charAt(0).toUpperCase()}${nombre.slice(1)}`,
    nombre,
    abreviado: `${nombre.slice(0, 3)}.`,
  };
}

function dosDigitos(numero: number): string {
  return String(numero).padStart(2, '0');
}
