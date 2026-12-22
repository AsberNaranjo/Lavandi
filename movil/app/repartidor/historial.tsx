// El historial de entregas del repartidor, del Módulo C (openspec/changes/repartidor, repartidor-E25;
// NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3, Módulo C #4). Se abre desde sus pedidos asignados. Pide al servidor, con
// la sesión, sus entregas completadas, las que él marcó Entregado, y las muestra como llegan, de la más reciente a la más
// antigua: cada una con su folio, la fecha en que la entregó, en la fecha de la plaza, y el monto de la entrega, la
// tarifa de su plaza que regía cuando aceptó el pedido (repartidor-E26); sin monto, ninguna cifra (E46). Debajo, que el
// monto es informativo y, si es repartidor de una lavandería, que su pago lo acuerda con ella (E48). La que sigue en
// curso y la de otro repartidor no llegan. Sin ninguna, un mensaje neutro; si no llega, sin escenario propio, los
// mensajes generales de la app; si ya no opera (403), el módulo lo lleva a la espera.
//
// La composición sigue la imagen c04-historial de la Propuesta 04, con el encabezado y "Regresar" de las demás
// pantallas, y la calificación que recibió él por cada entrega (repartidor-E27; C-200; M12 de la auditoría del
// 2026-12-07). Del mock no entra el selector de periodo (proposal.md, "Fuera del contrato"). El monto es la
// implementación provisional de C-318 (decisión 5 del acta del 2026-12-19); DD-019 sigue abierta.
import { ActivityIndicator, StyleSheet, Text, View } from 'react-native';

import { useRegresar } from '../../src/navegacion/regresar';
import { FallaConReintento } from '../../src/piezas/FallaConReintento';
import { Pantalla } from '../../src/piezas/Pantalla';
import { Parrafo } from '../../src/piezas/Parrafo';
import { consultarHistorialDelRepartidor } from '../../src/repartidor/api';
import { ElMontoInforma } from '../../src/repartidor/ElMontoInforma';
import { RUTA_DE_LOS_PEDIDOS_DEL_REPARTIDOR } from '../../src/repartidor/rutas';
import { TarjetaDeEntrega } from '../../src/repartidor/TarjetaDeEntrega';
import { mensajeDelRepartidor, TEXTOS_DEL_REPARTIDOR as TEXTOS } from '../../src/repartidor/textos';
import { useLecturaDelRepartidor } from '../../src/repartidor/useLecturaDelRepartidor';
import { letra } from '../../src/tema/letra';
import { color, espaciado, tipografia } from '../../src/tema/theme';

export default function HistorialDelRepartidor() {
  const regresar = useRegresar(RUTA_DE_LOS_PEDIDOS_DEL_REPARTIDOR);
  const estado = useLecturaDelRepartidor(consultarHistorialDelRepartidor);

  return (
    <Pantalla desplazable encabezado={{ titulo: TEXTOS.historialDeEntregas, alRegresar: regresar }}>
      {estado.fase === 'cargando' ? (
        <View style={estilos.cargando}>
          <ActivityIndicator color={color.semantico.accion} />
          <Text style={[estilos.suave, letra('cuerpo', 'regular')]}>{TEXTOS.cargandoElHistorial}</Text>
        </View>
      ) : null}
      {estado.fase === 'lista' && estado.datos.entregas.length === 0 ? (
        <Parrafo alineacion="inicio">{TEXTOS.sinEntregas}</Parrafo>
      ) : null}
      {estado.fase === 'lista'
        ? estado.datos.entregas.map((entrega) => <TarjetaDeEntrega key={entrega.id_publico} entrega={entrega} />)
        : null}
      {estado.fase === 'lista' ? <ElMontoInforma deUnaLavanderia={estado.datos.de_una_lavanderia} /> : null}
      <FallaConReintento
        texto={estado.fase === 'error' ? mensajeDelRepartidor(estado.falla) : undefined}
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
