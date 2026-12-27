// Las sugerencias mientras se escribe la calle, como en las apps de viajes y de mapas (C-292; direcciones-E21 a E23):
// con tres letras o más, la app espera a que la persona deje de escribir un momento y pide al servidor las sugerencias
// del territorio, que se ven en una lista bajo la calle. Si llega una respuesta de un texto que ya cambió, no cuenta.
//
// - Una sesión por dirección: un token, un UUID v4, en cada petición hasta elegir. Elegir una sugerencia cierra la
//   sesión con Google (su detalle), así que lo que siga usa otro token (ADR-0009, adenda del 2026-12-14 sobre las
//   sugerencias al escribir).
// - Si el servidor dice que no hay servicio (activo en false), la app deja de pedir para esa dirección
//   (direcciones-E23). Una falla o un 429 solo dejan la lista vacía: la persona sigue escribiendo.
import { useCallback, useEffect, useRef, useState } from 'react';

import { useSesion } from '../sesion/ProveedorDeSesion';
import {
  consultarSugerenciaElegida,
  consultarSugerencias,
  type FuenteDeLaSugerencia,
  type LugarElegido,
  type LugarSugerido,
  type SugerenciaDeDireccion,
} from './api';

/** Cuánto espera la app sin que la persona escriba antes de pedir sugerencias. */
export const ESPERA_AL_ESCRIBIR_EN_MS = 450;

/** Las letras que hacen falta para pedir sugerencias. */
export const LETRAS_MINIMAS = 3;

/**
 * Un UUID v4 para la sesión de sugerencias. No protege nada: agrupa las peticiones de una dirección para el cobro de
 * Google. Usa los números aleatorios del teléfono si los hay.
 */
export function nuevaSesion(): string {
  const bytes = new Uint8Array(16);
  const aleatorio = globalThis.crypto?.getRandomValues?.bind(globalThis.crypto);
  if (aleatorio) {
    aleatorio(bytes);
  } else {
    for (let i = 0; i < bytes.length; i++) {
      bytes[i] = Math.floor(Math.random() * 256);
    }
  }
  bytes[6] = (bytes[6] & 0x0f) | 0x40;
  bytes[8] = (bytes[8] & 0x3f) | 0x80;
  const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
  return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

export interface SugerenciasDeCalle {
  /** Las sugerencias para lo escrito; vacía mientras no hay. */
  lugares: LugarSugerido[];
  fuente: FuenteDeLaSugerencia | null;
  /** Pide las señas de la sugerencia elegida; null si no llegaron. */
  elegir: (lugar: LugarSugerido) => Promise<{ sugerencia: SugerenciaDeDireccion; lugar: LugarElegido } | null>;
}

/**
 * Las sugerencias para el texto de la calle, si activas. La lavandería del pedido ordena primero lo cercano.
 */
export function useSugerenciasDeCalle(texto: string, activas: boolean, lavanderia?: string): SugerenciasDeCalle {
  const { token } = useSesion();
  const sesion = useRef<string | null>(null);
  // Sin servicio en el entorno, no se vuelve a pedir en esta pantalla.
  const [apagado, setApagado] = useState(false);
  const [respuesta, setRespuesta] = useState<{
    texto: string;
    lugares: LugarSugerido[];
    fuente: FuenteDeLaSugerencia | null;
  } | null>(null);
  const buscado = texto.trim();
  const pide = activas && !apagado && buscado.length >= LETRAS_MINIMAS;

  useEffect(() => {
    if (!token || !pide) {
      return;
    }
    let vigente = true;
    const espera = setTimeout(() => {
      sesion.current ??= nuevaSesion();
      consultarSugerencias(token, { texto: buscado, sesion: sesion.current, lavanderia }).then((resultado) => {
        if (!vigente) {
          return;
        }
        if (resultado.ok && !resultado.datos.activo) {
          setApagado(true);
          return;
        }
        setRespuesta({
          texto: buscado,
          lugares: resultado.ok ? resultado.datos.sugerencias : [],
          fuente: resultado.ok ? resultado.datos.fuente : null,
        });
      });
    }, ESPERA_AL_ESCRIBIR_EN_MS);
    return () => {
      vigente = false;
      clearTimeout(espera);
    };
  }, [token, pide, buscado, lavanderia]);

  const elegir = useCallback(
    async (lugar: LugarSugerido) => {
      const elegido: LugarElegido = { id_lugar: lugar.id_lugar, sesion: sesion.current ?? nuevaSesion() };
      // La sesión termina al elegir: lo que siga, con otro token.
      sesion.current = null;
      setRespuesta(null);
      if (!token) {
        return null;
      }
      const resultado = await consultarSugerenciaElegida(token, elegido);
      return resultado.ok ? { sugerencia: resultado.datos, lugar: elegido } : null;
    },
    [token],
  );

  const vigente = pide && respuesta?.texto === buscado;
  return { lugares: vigente ? respuesta.lugares : [], fuente: vigente ? respuesta.fuente : null, elegir };
}
