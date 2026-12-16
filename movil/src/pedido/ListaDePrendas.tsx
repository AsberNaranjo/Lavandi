// Las prendas de la libreta que se ofrecen con el servicio elegido, en el paso del servicio (C-298 y C-299;
// confirmacion-E16): cada una con su nombre y su variante, cómo se cobra (su peso por kilo o su precio por pieza) y
// cuántas piezas lleva, que se cambian con "−" y "+", de 0 a 99. No es uno de los seis componentes del design system: se
// arma con los tokens (ADR-0013) y los botones del selector de kilos. Las piezas se anuncian como un valor que se ajusta.
import { StyleSheet, Text, View } from 'react-native';

import { letra } from '../tema/letra';
import { color, espaciado, grosor, radio, tipografia } from '../tema/theme';
import { montoEnTexto } from './kilos';
import { nombreDeLaPrenda, PIEZAS_MAXIMAS, type PrendaDelCatalogo } from './prendas';
import { BotonDeKilos } from './SelectorDeKilos';
import { TEXTOS_DE_LAS_PRENDAS } from './textos';

interface Propiedades {
  prendas: PrendaDelCatalogo[];
  /** Las piezas de cada prenda, por su id_publico. */
  piezas: Record<string, number>;
  alCambiar: (prenda: PrendaDelCatalogo, piezas: number) => void;
}

export function ListaDePrendas({ prendas, piezas, alCambiar }: Propiedades) {
  return (
    <View style={estilos.lista} testID="lista-de-prendas">
      {prendas.map((prenda) => (
        <RenglonDePrenda
          key={prenda.id_publico}
          prenda={prenda}
          piezas={piezas[prenda.id_publico] ?? 0}
          alCambiar={(nuevas) => alCambiar(prenda, nuevas)}
        />
      ))}
    </View>
  );
}

interface PropiedadesDelRenglon {
  prenda: PrendaDelCatalogo;
  piezas: number;
  alCambiar: (piezas: number) => void;
}

function RenglonDePrenda({ prenda, piezas, alCambiar }: PropiedadesDelRenglon) {
  const nombre = nombreDeLaPrenda(prenda);
  const detalle =
    prenda.forma_cobro === 'kilo'
      ? TEXTOS_DE_LAS_PRENDAS.porKilo(String(Number(prenda.peso_kg)))
      : TEXTOS_DE_LAS_PRENDAS.porPieza(montoEnTexto(prenda.precio_pieza) ?? '');
  const cambiar = (direccion: 1 | -1) => alCambiar(Math.min(PIEZAS_MAXIMAS, Math.max(0, piezas + direccion)));
  return (
    <View style={[estilos.renglon, piezas > 0 && estilos.elegido]} testID={`prenda-${prenda.id_publico}`}>
      <View style={estilos.textos}>
        <Text style={[estilos.nombre, letra('cuerpo', 'semifuerte')]}>{nombre}</Text>
        <Text style={[estilos.detalle, letra('cuerpo', 'regular')]}>{detalle}</Text>
      </View>
      <View style={estilos.contador}>
        <BotonDeKilos
          simbolo="−"
          paraLeer={TEXTOS_DE_LAS_PRENDAS.quitar(nombre)}
          apagado={piezas <= 0}
          alTocar={() => cambiar(-1)}
        />
        <View
          accessible
          accessibilityRole="adjustable"
          accessibilityLabel={TEXTOS_DE_LAS_PRENDAS.piezas(nombre)}
          accessibilityValue={{ min: 0, max: PIEZAS_MAXIMAS, now: piezas, text: String(piezas) }}
          accessibilityActions={[{ name: 'increment' }, { name: 'decrement' }]}
          onAccessibilityAction={({ nativeEvent }) => cambiar(nativeEvent.actionName === 'increment' ? 1 : -1)}
          style={estilos.cuantas}
        >
          <Text style={[estilos.numero, letra('titulares', 'fuerte')]}>{piezas}</Text>
        </View>
        <BotonDeKilos
          simbolo="+"
          paraLeer={TEXTOS_DE_LAS_PRENDAS.agregar(nombre)}
          apagado={piezas >= PIEZAS_MAXIMAS}
          alTocar={() => cambiar(1)}
        />
      </View>
    </View>
  );
}

const estilos = StyleSheet.create({
  lista: {
    gap: espaciado[2],
  },
  renglon: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: espaciado[3],
    paddingHorizontal: espaciado[3],
    paddingVertical: espaciado[2],
    borderWidth: grosor.control,
    borderColor: color.semantico.borde,
    borderRadius: radio.grande,
    backgroundColor: color.semantico.superficie,
  },
  elegido: {
    borderColor: color.semantico.foco,
  },
  textos: {
    flex: 1,
    gap: espaciado[1],
  },
  nombre: {
    color: color.semantico.texto,
    fontSize: tipografia.escala.cuerpo,
  },
  detalle: {
    color: color.semantico.texto_suave,
    fontSize: tipografia.escala.menor,
    fontVariant: ['tabular-nums'],
  },
  contador: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: espaciado[2],
  },
  cuantas: {
    minWidth: espaciado[6],
    alignItems: 'center',
  },
  numero: {
    color: color.semantico.texto,
    fontSize: tipografia.escala.cuerpo_grande,
    fontVariant: ['tabular-nums'],
  },
});
