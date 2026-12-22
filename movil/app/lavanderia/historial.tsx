// El historial de pedidos de la lavandería, del Módulo B (openspec/changes/historial-de-la-lavanderia,
// historial-lavanderia-E01; NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo B #4). Se abre desde la pantalla de
// pedidos. Pide al servidor, con la sesión, los pedidos completados de la lavandería, los que llegaron a Entregado, y los
// muestra como llegan, de la entrega más reciente a la más antigua: cada uno con su folio y la fecha en que se entregó,
// en la fecha de la plaza. El que sigue en proceso no llega. Sin ninguno, un mensaje neutro; si no llega, sin escenario
// propio, los mensajes generales de la app, como "Mis pedidos".
//
// La composición sigue la imagen b04-historial de la Propuesta 04, con el encabezado y "Regresar" de las demás
// pantallas, y la calificación que recibió cada pedido (historial-lavanderia-E04; C-200; M12 de la auditoría del
// 2026-12-07), y el monto de cada pedido: lo cobrado, la comisión y lo que le queda (historial-lavanderia-E03; lecturas
// provisionales de DD-020 y DD-013). Del mock no entra el selector de periodo (proposal.md, "Fuera del contrato").
// En una tableta (600 dp o más), los pedidos van en dos columnas; en un celular, uno debajo de otro
// (historial-lavanderia-E09; C-314 y C-318).
import { ActivityIndicator, StyleSheet, Text, View } from 'react-native';

import { mensajeDeLaFalla } from '../../src/cercanas/textos';
import { consultarHistorialDeLaLavanderia } from '../../src/historial-lavanderia/api';
import { TarjetaDePedidoEntregado } from '../../src/historial-lavanderia/TarjetaDePedidoEntregado';
import { TEXTOS_DEL_HISTORIAL_DE_LA_LAVANDERIA as TEXTOS } from '../../src/historial-lavanderia/textos';
import { useLecturaDeLaLavanderia } from '../../src/historial-lavanderia/useLecturaDeLaLavanderia';
import { useRegresar } from '../../src/navegacion/regresar';
import { RUTA_DE_LOS_PEDIDOS_DE_LA_LAVANDERIA } from '../../src/pedidos-lavanderia/rutas';
import { FallaConReintento } from '../../src/piezas/FallaConReintento';
import { Pantalla } from '../../src/piezas/Pantalla';
import { Parrafo } from '../../src/piezas/Parrafo';
import { Rejilla } from '../../src/piezas/Rejilla';
import { letra } from '../../src/tema/letra';
import { color, espaciado, tipografia } from '../../src/tema/theme';

export default function HistorialDeLaLavanderia() {
  const regresar = useRegresar(RUTA_DE_LOS_PEDIDOS_DE_LA_LAVANDERIA);
  const estado = useLecturaDeLaLavanderia(consultarHistorialDeLaLavanderia);

  return (
    <Pantalla desplazable encabezado={{ titulo: TEXTOS.historial, alRegresar: regresar }}>
      {estado.fase === 'cargando' ? (
        <View style={estilos.cargando}>
          <ActivityIndicator color={color.semantico.accion} />
          <Text style={[estilos.suave, letra('cuerpo', 'regular')]}>{TEXTOS.cargandoElHistorial}</Text>
        </View>
      ) : null}
      {estado.fase === 'lista' && estado.datos.length === 0 ? (
        <Parrafo alineacion="inicio">{TEXTOS.sinEntregados}</Parrafo>
      ) : null}
      <Rejilla>
        {estado.fase === 'lista'
          ? estado.datos.map((pedido) => <TarjetaDePedidoEntregado key={pedido.id_publico} pedido={pedido} />)
          : null}
      </Rejilla>
      <FallaConReintento
        texto={estado.fase === 'error' ? mensajeDeLaFalla(estado.falla) : undefined}
        alReintentar={estado.reintentar}
      />
    </Pantalla>
  );
}

const estilos = StyleSheet.create({
  cargando: {
    alignItems: 'center',
    gap: espaciado[3],
    paddingVertical: espaciado[5],
  },
  suave: {
    color: color.semantico.texto_suave,
    fontSize: tipografia.escala.cuerpo,
  },
});
