// La asignación de un pedido de la lavandería a uno de sus repartidores (C-260: "lavanderia asigna" a sus repartidores
// directos; NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3, Módulo C #2, "Pedidos asignados", sin asignación automática;
// repartidor-E38 a E41): se abre con "Asignar repartidor" o "Reasignar" en la tarjeta del pedido, por su id_publico. La
// lavandería elige entre sus repartidores, los que la administración ligó a ella, activos en su plaza. Al asignarlo, la
// tarjeta se pone al día con el pedido que devolvió el servidor y la app vuelve a la lista.
//
// La pantalla es la misma de la administración (src/asignacion/PantallaDeAsignacion.tsx); aquí solo van sus rutas, con
// la sesión de la cuenta de socio lavandería, y la columna de lectura para la tableta (pedidos-lavanderia-E20).
import { useLocalSearchParams } from 'expo-router';
import { useMemo } from 'react';

import { PantallaDeAsignacion } from '../../../../src/asignacion/PantallaDeAsignacion';
import { TEXTOS_DE_LA_ASIGNACION } from '../../../../src/asignacion/textos';
import { useRegresar } from '../../../../src/navegacion/regresar';
import { fuentesDeLaAsignacion, type PedidoDeLaLavanderia } from '../../../../src/pedidos-lavanderia/api';
import { usePedidosCompartidos } from '../../../../src/pedidos-lavanderia/ProveedorDePedidos';
import { RUTA_DE_LOS_PEDIDOS_DE_LA_LAVANDERIA } from '../../../../src/pedidos-lavanderia/rutas';
import { useSesion } from '../../../../src/sesion/ProveedorDeSesion';

export default function AsignacionDeLaLavanderia() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { token } = useSesion();
  const { reemplazar } = usePedidosCompartidos();
  const regresar = useRegresar(RUTA_DE_LOS_PEDIDOS_DE_LA_LAVANDERIA);
  // Memorizadas: la pantalla consulta de nuevo solo si cambian la sesión o el pedido.
  const fuentes = useMemo(() => (token && id ? fuentesDeLaAsignacion(token, id) : null), [token, id]);

  function alAsignar(pedido: PedidoDeLaLavanderia) {
    reemplazar(pedido);
    regresar();
  }

  return (
    <PantallaDeAsignacion
      fuentes={fuentes}
      alAsignar={alAsignar}
      alRegresar={regresar}
      sinRepartidores={TEXTOS_DE_LA_ASIGNACION.sinRepartidoresDeLaLavanderia}
      propios
      columnaDeLectura
    />
  );
}
