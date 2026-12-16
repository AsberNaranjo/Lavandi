// El desglose del precio estimado del pedido (C-298 y C-299; confirmacion-E02 y E16), en el paso del servicio y en el
// resumen: los kilos del servicio por su precio por kilo, las prendas por pieza, y el precio estimado, con cuándo se
// paga y que no incluye el envío. Usa el renglón del monto del resumen (src/pedido/ResumenDelPedido.tsx).
import { StyleSheet, Text, View } from 'react-native';

import { letra } from '../tema/letra';
import { color, espaciado, tipografia } from '../tema/theme';
import { kilosEnTexto, pesosEnTexto } from './kilos';
import type { Estimado } from './prendas';
import { RenglonDeMonto } from './ResumenDelPedido';
import { TEXTOS_DE_LAS_PRENDAS } from './textos';

interface Propiedades {
  estimado: Estimado;
  /** El precio por kilo del servicio en la lavandería, como lo da el perfil ("18.00"). */
  precioPorKilo: string;
}

export function DesgloseDelPrecio({ estimado, precioPorKilo }: Propiedades) {
  const { kilos, porKilo, porPieza, total } = estimado;
  return (
    <View style={estilos.desglose} testID="desglose-del-precio">
      {kilos > 0 && porKilo !== null ? (
        <RenglonDeMonto
          testID="desglose-por-kilo"
          etiqueta={TEXTOS_DE_LAS_PRENDAS.porLosKilos(kilosEnTexto(kilos), `$${precioPorKilo}`)}
          cifra={pesosEnTexto(porKilo)}
        />
      ) : null}
      {porPieza > 0 ? (
        <RenglonDeMonto testID="desglose-por-pieza" etiqueta={TEXTOS_DE_LAS_PRENDAS.porLasPiezas} cifra={pesosEnTexto(porPieza)} />
      ) : null}
      {/* Sin nada todavía, no hay precio que estimar. */}
      {total !== null && total > 0 ? (
        <RenglonDeMonto
          testID="renglon-precio-estimado"
          etiqueta={TEXTOS_DE_LAS_PRENDAS.precioEstimado}
          cifra={pesosEnTexto(total)}
        />
      ) : null}
      <Text style={[estilos.cuando, letra('cuerpo', 'regular')]} testID="cuando-pagas">
        {TEXTOS_DE_LAS_PRENDAS.cuandoPagas}
      </Text>
    </View>
  );
}

const estilos = StyleSheet.create({
  desglose: {
    gap: espaciado[2],
  },
  cuando: {
    color: color.semantico.texto_suave,
    fontSize: tipografia.escala.menor,
    lineHeight: tipografia.escala.menor * tipografia.interlineado.normal,
  },
});
