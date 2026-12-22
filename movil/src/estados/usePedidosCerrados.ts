// Los pedidos que ya no están en la lista en tiempo real sin haberse entregado, los rechazados y los cancelados, para sus
// filtros (pedidos-lavanderia-E23 y repartidor-E57). Se consultan como la lista: al ver la pantalla y cada 30 segundos
// (ADR-0007), así una cancelación del cliente aparece sola. Si una consulta no llega, se queda lo último que llegó.
import { useCallback, useState } from 'react';

import { useConsultaPeriodica } from './useConsultaPeriodica';

export interface PedidosCerrados<P, F> {
  /** null hasta la primera respuesta. */
  cerrados: P[] | null;
  /** Por qué no llegó la última consulta; null si llegó. */
  falla: F | null;
  consultarDeNuevo: () => void;
}

/** consulta debe ser estable (useMemo); null mientras se lee la sesión. */
export function usePedidosCerrados<P, F extends { ok: false }>(
  consulta: (() => Promise<{ ok: true; datos: P[] } | F>) | null,
): PedidosCerrados<P, F> {
  const [estado, setEstado] = useState<{ cerrados: P[] | null; falla: F | null }>({ cerrados: null, falla: null });
  const recibir = useCallback((resultado: { ok: true; datos: P[] } | F) => {
    setEstado((anterior) =>
      resultado.ok ? { cerrados: resultado.datos, falla: null } : { cerrados: anterior.cerrados, falla: resultado },
    );
  }, []);
  const consultarDeNuevo = useConsultaPeriodica(consulta, recibir);
  return { ...estado, consultarDeNuevo };
}
