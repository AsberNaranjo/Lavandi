// La lista de "Mis pedidos" para su pantalla (historial-E01, E03 y E04): la pide al servidor con la sesión, con el rango
// del filtro si lo hay, al abrirse, al cambiar el filtro, cada vez que la pantalla vuelve a verse, por ejemplo al
// regresar del seguimiento de un pedido, y cada 30 segundos mientras se ve (historial-E24; ADR-0007), para que el estado
// de cada uno esté al día.
//
// La respuesta se guarda con el rango que la pidió: al volver a la pantalla con el mismo rango, se queda la lista que
// había mientras llega la nueva; con un rango nuevo, o sin él, la pantalla espera la suya y no muestra la de otro filtro.
// Si llegara la respuesta de un filtro que ya cambió, no se pinta. Si no llega, reintentar la vuelve a pedir (UX-02).
import { useCallback, useMemo, useState } from 'react';

import type { Falla, Resultado } from '../configuracion/api';
import { useReintento, type ConReintento } from '../configuracion/reintento';
import { useConsultaPeriodica } from '../estados/useConsultaPeriodica';
import { useSesion } from '../sesion/ProveedorDeSesion';
import { consultarHistorial, type PedidoDelHistorial, type RangoDeFechas } from './api';

/** cargando: se pide al servidor; lista: llegaron los pedidos; error: no llegaron. */
export type EstadoDelHistorial =
  | { fase: 'cargando' }
  | { fase: 'lista'; pedidos: PedidoDelHistorial[] }
  | { fase: 'error'; falla: Falla };

interface Respuesta {
  /** El rango con que se pidió: el mismo objeto que dio la pantalla, o null sin filtro. */
  rango: RangoDeFechas | null;
  /** El intento con que se pidió: con "Intentar de nuevo", la falla anterior no se pinta mientras llega la nueva. */
  intento: number;
  resultado: Resultado<PedidoDelHistorial[]>;
}

export function useHistorial(rango: RangoDeFechas | null): ConReintento<EstadoDelHistorial> {
  const { token } = useSesion();
  const [respuesta, setRespuesta] = useState<Respuesta | null>(null);
  const { intento, reintentar } = useReintento();

  // La pantalla solo se ve con sesión (app/_layout.tsx); mientras se lee, se espera.
  const consulta = useMemo(
    () =>
      token
        ? async (): Promise<Respuesta> => ({ rango, intento, resultado: await consultarHistorial(token, rango) })
        : null,
    [token, rango, intento],
  );
  const recibir = useCallback((nueva: Respuesta) => {
    setRespuesta((anterior) =>
      // Una consulta de rutina que no llega no borra la lista que ya se ve.
      !nueva.resultado.ok &&
      anterior?.resultado.ok &&
      anterior.rango === nueva.rango &&
      anterior.intento === nueva.intento
        ? anterior
        : nueva,
    );
  }, []);
  useConsultaPeriodica(consulta, recibir);

  if (respuesta === null || respuesta.rango !== rango || respuesta.intento !== intento) {
    return { fase: 'cargando', reintentar };
  }
  const { resultado } = respuesta;
  return resultado.ok
    ? { fase: 'lista', pedidos: resultado.datos, reintentar }
    : { fase: 'error', falla: resultado, reintentar };
}
