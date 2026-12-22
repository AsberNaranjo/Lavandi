// En qué va un pedido en curso, fuera de su seguimiento: la misma barra de los cinco estados y la frase del actual. Va en
// la lista "Mis pedidos" (historial-E24) y en la pantalla principal (cercanas-E28), para que la persona lo vea sin
// abrirlo (C-329). La barra no la lee el lector de pantalla: la tarjeta ya dice el estado.
import { StyleSheet, Text, View } from 'react-native';

import { pasosALaVista } from '../estados/seguimiento';
import { fraseDelEstado } from '../estados/textos';
import { BarraDeAvance } from '../piezas/BarraDeAvance';
import { letra } from '../tema/letra';
import { color, espaciado, tipografia } from '../tema/theme';
import { estaEnCurso, type PedidoDelHistorial } from './api';

export function AvanceDelPedido({ pedido }: { pedido: Pick<PedidoDelHistorial, 'estado' | 'seguimiento'> }) {
  if (!estaEnCurso(pedido) || pedido.seguimiento.length === 0) {
    return null;
  }
  const frase = fraseDelEstado(pedido.estado.codigo);
  return (
    <View style={estilos.avance} testID="avance-del-pedido">
      <BarraDeAvance pasos={pasosALaVista(pedido)} />
      {frase ? <Text style={[estilos.frase, letra('cuerpo', 'regular')]}>{frase}</Text> : null}
    </View>
  );
}

const estilos = StyleSheet.create({
  avance: {
    gap: espaciado[2],
    paddingTop: espaciado[2],
  },
  frase: {
    color: color.semantico.texto,
    fontSize: tipografia.escala.menor,
  },
});
