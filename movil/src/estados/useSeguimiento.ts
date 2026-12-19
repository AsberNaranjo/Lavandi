// El pedido para su seguimiento (estados-E02 y E24), puesto al día cada 30 segundos (estados-E15 y E16; ADR-0007): así
// un cambio de la lavandería se ve en la app del usuario en 60 segundos o menos (NSV-2026-001-v8.pdf:21:ANEXO A,
// Sección A.4.3). La consulta corre solo mientras la pantalla está visible y la app al frente, y al volver a ella o al
// traer la app al frente consulta de inmediato (src/estados/useConsultaPeriodica.ts).
//
// Si una consulta no llega, se conserva el último pedido que llegó, con el motivo para que la pantalla lo diga; la
// siguiente que llega lo quita. Sin escenario propio: los mensajes generales de la app. También se conserva cuándo llegó
// la última que sí llegó, para decir hace cuánto (estados-E34).
//
// Con la app al frente, el mensaje de Firebase del cambio de estado de este pedido hace la consulta de inmediato y vuelve
// a contar los 30 segundos desde ahí (avisos-E15; src/avisos/cambiosDeEstado.ts). Sin avisos, la consulta sigue igual.
import { useCallback, useEffect, useMemo, useState } from 'react';

import { alCambiarElEstado, mismoPedido } from '../avisos/cambiosDeEstado';
import type { Falla, Resultado } from '../configuracion/api';
import { useSesion } from '../sesion/ProveedorDeSesion';
import { consultarPedido, type PedidoEnSeguimiento } from './api';
import { useConsultaPeriodica } from './useConsultaPeriodica';

export interface EstadoDelSeguimiento {
  /** El último pedido que llegó; null hasta la primera respuesta. */
  pedido: PedidoEnSeguimiento | null;
  /** Por qué no llegó la última consulta; null si llegó. */
  falla: Falla | null;
  /** Cuándo llegó la última consulta, en milisegundos del reloj; null hasta la primera (estados-E34). */
  actualizadoEn: number | null;
}

export interface Seguimiento extends EstadoDelSeguimiento {
  /** Pone el pedido que devolvió otra ruta, como la cancelación (estados-E31), sin esperar a la siguiente consulta. */
  ponerAlDia: (pedido: PedidoEnSeguimiento) => void;
  /** Consulta el pedido de inmediato y vuelve a contar los 30 segundos. */
  consultarDeNuevo: () => void;
}

export function useSeguimiento(idPublico: string | undefined): Seguimiento {
  const { token } = useSesion();
  const [estado, setEstado] = useState<EstadoDelSeguimiento>({ pedido: null, falla: null, actualizadoEn: null });

  // La pantalla solo se ve con sesión (app/_layout.tsx); mientras se lee, se espera.
  const consulta = useMemo(
    () => (token && idPublico ? () => consultarPedido(token, idPublico) : null),
    [token, idPublico],
  );
  const alLlegar = useCallback((resultado: Resultado<PedidoEnSeguimiento>) => {
    setEstado((anterior) =>
      resultado.ok
        ? { pedido: resultado.datos, falla: null, actualizadoEn: Date.now() }
        : { ...anterior, falla: resultado },
    );
  }, []);

  const consultarDeNuevo = useConsultaPeriodica(consulta, alLlegar);

  useEffect(() => {
    if (!idPublico) {
      return;
    }
    return alCambiarElEstado((pedido) => {
      if (mismoPedido(pedido, idPublico)) {
        consultarDeNuevo();
      }
    });
  }, [idPublico, consultarDeNuevo]);

  const ponerAlDia = useCallback(
    (pedido: PedidoEnSeguimiento) => setEstado({ pedido, falla: null, actualizadoEn: Date.now() }),
    [],
  );

  return { ...estado, ponerAlDia, consultarDeNuevo };
}
