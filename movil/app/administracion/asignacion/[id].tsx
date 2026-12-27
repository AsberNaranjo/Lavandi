// La asignación de un pedido a un repartidor desde el monitoreo de la administración (NSV-2026-001-v8.pdf:18:ANEXO A,
// Sección A.3, Módulo C #2, "Pedidos asignados", sin asignación automática; :19, Módulo D #4; C-260; repartidor-E38 a
// E40): se abre con "Asignar repartidor" o "Reasignar" en una fila del monitoreo, por el id_publico del pedido. La
// administración elige entre los repartidores activos de la plaza del pedido, de cualquier lavandería o de ninguna. Al
// asignarlo, vuelve al monitoreo, que lo muestra "por aceptar" en su siguiente consulta.
//
// La pantalla es la misma de la lavandería (src/asignacion/PantallaDeAsignacion.tsx); aquí solo van sus rutas, con el
// cliente de la administración, que atiende el 401 (administracion-app-E05).
import { useLocalSearchParams } from 'expo-router';
import { useMemo } from 'react';

import { useApiDeLaAdministracion } from '../../../src/administracion/api';
import {
  asignarDesdeElMonitoreo,
  consultarLaAsignacionDelMonitoreo,
} from '../../../src/administracion/monitoreo/asignacion';
import { RUTAS_DE_LAS_SECCIONES } from '../../../src/administracion/rutas';
import { PantallaDeAsignacion } from '../../../src/asignacion/PantallaDeAsignacion';
import { TEXTOS_DE_LA_ASIGNACION } from '../../../src/asignacion/textos';
import { useRegresar } from '../../../src/navegacion/regresar';

export default function AsignacionDesdeElMonitoreo() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const pedir = useApiDeLaAdministracion();
  const regresar = useRegresar(RUTAS_DE_LAS_SECCIONES.monitoreo);
  // Memorizadas: la pantalla consulta de nuevo solo si cambian la sesión o el pedido.
  const fuentes = useMemo(
    () =>
      id
        ? {
            consultar: () => consultarLaAsignacionDelMonitoreo(pedir, id),
            asignar: (repartidor: string) => asignarDesdeElMonitoreo(pedir, id, repartidor),
          }
        : null,
    [pedir, id],
  );

  return (
    <PantallaDeAsignacion
      fuentes={fuentes}
      alAsignar={regresar}
      alRegresar={regresar}
      sinRepartidores={TEXTOS_DE_LA_ASIGNACION.sinRepartidoresDeLaPlaza}
    />
  );
}
