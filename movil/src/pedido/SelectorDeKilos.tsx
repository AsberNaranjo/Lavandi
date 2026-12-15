// Los kilos que la persona calcula que lleva, en el paso del servicio (C-296; confirmacion-E16): los kilos elegidos
// entre dos botones, "−" y "+", que van de paso en paso sin salir del mínimo ni del máximo que dio el servidor, y debajo
// el precio estimado, kilos por el precio por kilo del servicio elegido, que cambia con el servicio y con los kilos. La
// ayuda dice cómo calcularlos sin suponer cuánto pesa cada prenda.
//
// No es uno de los seis componentes del design system: se arma con los tokens (ADR-0013). Cada botón mide el área
// táctil mínima y se apaga en su extremo; el número se anuncia como un valor que se ajusta, con su texto en kilos y su
// rango contado en pasos, porque Android lo lee en enteros, y el lector de pantalla lo sube o lo baja con sus gestos.
import { Pressable, StyleSheet, Text, View } from 'react-native';

import { letra } from '../tema/letra';
import { accesibilidad, color, espaciado, grosor, radio, tipografia } from '../tema/theme';
import { kilosEnTexto, moverKilos, pesosEnTexto, type LimitesDeKilos } from './kilos';
import { TEXTOS_DE_LOS_KILOS } from './textos';

interface Propiedades {
  kilos: number;
  limites: LimitesDeKilos;
  /** El precio estimado en centavos, o null mientras no hay servicio elegido. */
  precioEstimado: number | null;
  alCambiar: (kilos: number) => void;
}

export function SelectorDeKilos({ kilos, limites, precioEstimado, alCambiar }: Propiedades) {
  const enElMinimo = kilos <= limites.minimo;
  const enElMaximo = kilos >= limites.maximo;
  const paso = kilosEnTexto(limites.paso);
  // Android lee el rango como enteros: se anuncia en pasos, y el texto dice los kilos.
  const pasos = Math.round((limites.maximo - limites.minimo) / limites.paso);
  const pasoActual = Math.round((kilos - limites.minimo) / limites.paso);

  return (
    <View style={estilos.tarjeta} testID="selector-de-kilos">
      <Text style={[estilos.pregunta, letra('cuerpo', 'semifuerte')]}>{TEXTOS_DE_LOS_KILOS.pregunta}</Text>
      <View style={estilos.fila}>
        <BotonDeKilos
          simbolo="−"
          paraLeer={TEXTOS_DE_LOS_KILOS.quitar(paso)}
          apagado={enElMinimo}
          alTocar={() => alCambiar(moverKilos(kilos, -1, limites))}
        />
        <View
          accessible
          accessibilityRole="adjustable"
          accessibilityLabel={TEXTOS_DE_LOS_KILOS.kilosQueLlevas}
          accessibilityValue={{ min: 0, max: pasos, now: pasoActual, text: kilosEnTexto(kilos) }}
          accessibilityActions={[{ name: 'increment' }, { name: 'decrement' }]}
          onAccessibilityAction={({ nativeEvent }) => {
            if (nativeEvent.actionName === 'increment' && !enElMaximo) {
              alCambiar(moverKilos(kilos, 1, limites));
            }
            if (nativeEvent.actionName === 'decrement' && !enElMinimo) {
              alCambiar(moverKilos(kilos, -1, limites));
            }
          }}
          style={estilos.valor}
          testID="kilos-elegidos"
        >
          <Text style={[estilos.numero, letra('titulares', 'fuerte')]}>{kilosEnTexto(kilos)}</Text>
        </View>
        <BotonDeKilos
          simbolo="+"
          paraLeer={TEXTOS_DE_LOS_KILOS.agregar(paso)}
          apagado={enElMaximo}
          alTocar={() => alCambiar(moverKilos(kilos, 1, limites))}
        />
      </View>
      <Text style={[estilos.limites, letra('cuerpo', 'regular')]}>
        {TEXTOS_DE_LOS_KILOS.limites(kilosEnTexto(limites.minimo), kilosEnTexto(limites.maximo))}
      </Text>
      <View style={estilos.precio} testID="precio-estimado">
        <Text style={[estilos.etiqueta, letra('cuerpo', 'regular')]}>{TEXTOS_DE_LOS_KILOS.precioEstimado}</Text>
        <Text style={[estilos.cifra, letra('cuerpo', 'fuerte')]}>
          {precioEstimado === null ? TEXTOS_DE_LOS_KILOS.eligeUnServicio : pesosEnTexto(precioEstimado)}
        </Text>
      </View>
      <Text style={[estilos.ayuda, letra('cuerpo', 'regular')]}>{TEXTOS_DE_LOS_KILOS.comoCalcular}</Text>
      <Text style={[estilos.ayuda, letra('cuerpo', 'regular')]}>{TEXTOS_DE_LOS_KILOS.sinEnvio}</Text>
    </View>
  );
}

interface PropiedadesDelBoton {
  simbolo: string;
  paraLeer: string;
  apagado: boolean;
  alTocar: () => void;
}

function BotonDeKilos({ simbolo, paraLeer, apagado, alTocar }: PropiedadesDelBoton) {
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={paraLeer}
      accessibilityState={{ disabled: apagado }}
      disabled={apagado}
      onPress={alTocar}
      style={({ pressed }) => [estilos.boton, pressed && estilos.presionado, apagado && estilos.apagado]}
    >
      <Text style={[estilos.simbolo, letra('titulares', 'fuerte'), apagado && estilos.simboloApagado]}>{simbolo}</Text>
    </Pressable>
  );
}

const estilos = StyleSheet.create({
  tarjeta: {
    gap: espaciado[3],
    padding: espaciado[4],
    borderWidth: grosor.control,
    borderColor: color.semantico.borde,
    borderRadius: radio.grande,
    backgroundColor: color.semantico.superficie,
  },
  pregunta: {
    color: color.semantico.texto,
    fontSize: tipografia.escala.cuerpo,
  },
  fila: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: espaciado[3],
  },
  valor: {
    flex: 1,
    alignItems: 'center',
  },
  numero: {
    color: color.semantico.texto,
    fontSize: tipografia.escala.titulo,
    fontVariant: ['tabular-nums'],
  },
  boton: {
    width: accesibilidad.area_tactil_minima_dp,
    height: accesibilidad.area_tactil_minima_dp,
    alignItems: 'center',
    justifyContent: 'center',
    borderWidth: grosor.control,
    borderColor: color.semantico.accion,
    borderRadius: radio.pildora,
    backgroundColor: color.semantico.superficie,
  },
  presionado: {
    backgroundColor: color.semantico.fondo,
  },
  apagado: {
    borderColor: color.semantico.borde,
  },
  simbolo: {
    color: color.semantico.accion,
    fontSize: tipografia.escala.titulo,
    lineHeight: tipografia.escala.titulo * tipografia.interlineado.apretado,
  },
  simboloApagado: {
    color: color.semantico.texto_deshabilitado,
  },
  limites: {
    color: color.semantico.texto_suave,
    fontSize: tipografia.escala.menor,
    textAlign: 'center',
  },
  precio: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: espaciado[3],
    paddingTop: espaciado[3],
    borderTopWidth: grosor.control,
    borderTopColor: color.semantico.borde,
  },
  etiqueta: {
    flex: 1,
    color: color.semantico.texto_suave,
    fontSize: tipografia.escala.cuerpo,
  },
  cifra: {
    color: color.semantico.texto,
    fontSize: tipografia.escala.cuerpo_grande,
    fontVariant: ['tabular-nums'],
  },
  ayuda: {
    color: color.semantico.texto_suave,
    fontSize: tipografia.escala.menor,
    lineHeight: tipografia.escala.menor * tipografia.interlineado.normal,
  },
});
