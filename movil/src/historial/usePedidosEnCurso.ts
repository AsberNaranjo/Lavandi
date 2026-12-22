// Los pedidos en curso del usuario para la pantalla principal (cercanas-E28), del más reciente al más antiguo: se
// consultan al verla y cada 30 segundos (ADR-0007). Si una consulta no llega se queda lo último, y si nunca llegó no se
// muestra nada: la pantalla es para buscar lavandería, y "Pedidos" dice la falla.
import { useCallback, useMemo, useState } from 'react';

import type { Resultado } from '../configuracion/api';
import { useConsultaPeriodica } from '../estados/useConsultaPeriodica';
import { useSesion } from '../sesion/ProveedorDeSesion';
import { consultarHistorial, estaEnCurso, type PedidoDelHistorial } from './api';

export function usePedidosEnCurso(): PedidoDelHistorial[] {
  const { token } = useSesion();
  const [enCurso, setEnCurso] = useState<PedidoDelHistorial[]>([]);
  const consulta = useMemo(() => (token ? () => consultarHistorial(token) : null), [token]);
  const recibir = useCallback((resultado: Resultado<PedidoDelHistorial[]>) => {
    if (resultado.ok) {
      setEnCurso(resultado.datos.filter(estaEnCurso));
    }
  }, []);
  useConsultaPeriodica(consulta, recibir);
  return enCurso;
}
