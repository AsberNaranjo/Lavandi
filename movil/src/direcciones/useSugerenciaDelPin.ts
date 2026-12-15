// Las señas del pin (C-291; direcciones-E25 y E27): cuando el pin se asienta, al abrir el mapa y al soltarlo, la app
// espera un segundo sin que se mueva y pide al servidor las señas de ese punto. Así no consulta mientras la persona
// arrastra el mapa. Si el pin ya está en otro punto cuando llega la respuesta, esa respuesta no llena nada.
//
// Cada punto se pide una sola vez por pantalla, redondeado a cuatro decimales (unos 11 m), como lo guarda el servidor:
// volver a un punto ya pedido, o volver al mapa desde "Escribirla", vuelve a llenar con su respuesta, sin otra consulta
// (ADR-0009, adenda del 2026-12-14 sobre la dirección del pin). Una falla o un 429 no llenan nada y no se reintentan
// solos: la persona escribe.
import { useEffect, useRef, useState } from 'react';

import type { Punto } from '../cercanas/api';
import { useSesion } from '../sesion/ProveedorDeSesion';
import { consultarSugerenciaDelPunto, type SugerenciaDeDireccion } from './api';

/** Cuánto espera la app con el pin quieto antes de pedir sus señas. */
export const ESPERA_DEL_PIN_EN_MS = 1000;

/** El punto redondeado a cuatro decimales, como la caché del servidor. */
export function claveDelPunto({ latitud, longitud }: Punto): string {
  return `${latitud.toFixed(4)},${longitud.toFixed(4)}`;
}

/**
 * Pide las señas del punto cuando lleva un segundo quieto y se las da a alLlegar, que debe ser la misma función en cada
 * dibujo (useCallback). Sin punto, no pide nada. Dice si está buscando las del punto de ahora.
 */
export function useSugerenciaDelPin(
  punto: Punto | null,
  alLlegar: (sugerencia: SugerenciaDeDireccion) => void,
): { buscando: boolean } {
  const { token } = useSesion();
  const clave = punto ? claveDelPunto(punto) : null;
  // La clave que se está buscando, para decir "buscando" solo con la del punto de ahora.
  const [buscando, setBuscando] = useState<string | null>(null);
  // El punto de ahora, la petición en camino, la última respuesta aplicada y las respuestas de esta pantalla.
  const actual = useRef<string | null>(null);
  const enCamino = useRef<string | null>(null);
  const aplicada = useRef<string | null>(null);
  const sabidas = useRef(new Map<string, SugerenciaDeDireccion>());

  useEffect(() => {
    actual.current = clave;
    if (clave === null) {
      // Fuera del mapa: al volver, la sugerencia del pin se vuelve a aplicar, de lo que ya se sabía.
      aplicada.current = null;
      return;
    }
    if (!token || !punto || clave === aplicada.current || clave === enCamino.current) {
      return;
    }
    const espera = setTimeout(() => {
      const sabida = sabidas.current.get(clave);
      if (sabida) {
        aplicada.current = clave;
        alLlegar(sabida);
        return;
      }
      enCamino.current = clave;
      setBuscando(clave);
      consultarSugerenciaDelPunto(token, punto).then((resultado) => {
        enCamino.current = null;
        setBuscando((anterior) => (anterior === clave ? null : anterior));
        if (resultado.ok) {
          sabidas.current.set(clave, resultado.datos);
        }
        if (actual.current !== clave) {
          return;
        }
        aplicada.current = clave;
        if (resultado.ok) {
          alLlegar(resultado.datos);
        }
      });
    }, ESPERA_DEL_PIN_EN_MS);
    return () => clearTimeout(espera);
  }, [token, punto, clave, alLlegar]);

  // Al salir de la pantalla, una respuesta que llega tarde ya no llena nada.
  useEffect(
    () => () => {
      actual.current = null;
    },
    [],
  );

  return { buscando: buscando !== null && buscando === clave };
}
