// La selección del tipo de servicio, primer paso del pedido nuevo (openspec/changes/perfil-de-lavanderia,
// perfil-lavanderia-E11, E12 y E13), con los kilos que la persona calcula que lleva y su precio estimado
// (openspec/changes/resumen-y-confirmacion, confirmacion-E16; C-296). La abre "Pedir aquí" en el perfil de la lavandería,
// que deja la lavandería en el pedido en curso. Solo se eligen los tipos que esa lavandería ofrece, que son los que
// entrega el servidor; uno solo mientras DD-098 siga abierta. Debajo, el selector de kilos, entre el mínimo y el máximo
// y en el paso que dio el servidor, con el precio estimado, kilos por el precio por kilo del servicio elegido, que cambia
// con el servicio y con los kilos. "Continuar" guarda el tipo y los kilos en el pedido en curso y pasa al paso de fecha
// y hora; sin tipo no avanza y lo dice.
//
// La composición es la de la imagen a06-servicio de la Propuesta 04 y el tablero "Servicio" de la Propuesta 5
// corregida (C-233). Del mock no entran elegir varios tipos (DD-098), los tipos que no ofrece, la descripción de cada
// tipo ni la nota del precio al pesar: lo que pasa si al pesar sale otra cantidad no está decidido (DD-012). No hay
// lista de prendas: el contrato cobra por kilo (C-296).
//
// Sin lavandería en el pedido en curso, por ejemplo con un enlace directo, no hay qué elegir: lleva a la pantalla
// principal, donde se elige la lavandería (cercanas-E15).
import { Redirect, useRouter } from 'expo-router';
import { useState } from 'react';
import { StyleSheet, View } from 'react-native';

import { useRegresar } from '../../src/navegacion/regresar';
import { ajustarKilos, precioEstimadoEnCentavos } from '../../src/pedido/kilos';
import { OpcionDeServicio } from '../../src/pedido/OpcionDeServicio';
import { elegirServicio, limitesDeKilos, usePedidoEnCurso } from '../../src/pedido/pedidoEnCurso';
import { RUTA_DE_FECHA_Y_HORA } from '../../src/pedido/rutas';
import { SelectorDeKilos } from '../../src/pedido/SelectorDeKilos';
import { pasoDelPedido, TEXTOS_DEL_PEDIDO } from '../../src/pedido/textos';
import type { CodigoDeServicio } from '../../src/perfil/api';
import { Boton } from '../../src/piezas/Boton';
import { MensajeDeError } from '../../src/piezas/MensajeDeError';
import { Pantalla } from '../../src/piezas/Pantalla';
import { Presentacion } from '../../src/piezas/Presentacion';
import { espaciado } from '../../src/tema/theme';

export default function SeleccionDeServicio() {
  const router = useRouter();
  const regresar = useRegresar('/inicio');
  const pedido = usePedidoEnCurso();
  const [elegido, setElegido] = useState<CodigoDeServicio | null>(pedido?.servicio ?? null);
  // Los que ya había elegido, o el mínimo: el selector siempre muestra unos que se pueden pedir.
  const limites = pedido ? limitesDeKilos(pedido.lavanderia) : null;
  const [kilos, setKilos] = useState<number>(() =>
    limites ? ajustarKilos(pedido?.kilos ?? limites.minimo, limites) : 0,
  );
  // Si la persona intentó continuar sin elegir (perfil-lavanderia-E13).
  const [intento, setIntento] = useState(false);

  if (!pedido || !limites) {
    return <Redirect href="/inicio" />;
  }

  const servicio = pedido.lavanderia.servicios.find(({ codigo }) => codigo === elegido);
  const precioEstimado = servicio ? precioEstimadoEnCentavos(kilos, servicio.precio) : null;

  function continuar() {
    if (elegido === null) {
      setIntento(true);
      return;
    }
    elegirServicio(elegido, kilos);
    router.push(RUTA_DE_FECHA_Y_HORA);
  }

  return (
    <Pantalla
      desplazable
      encabezado={{ titulo: pasoDelPedido(1), alRegresar: regresar }}
      acciones={<Boton onPress={continuar}>{TEXTOS_DEL_PEDIDO.continuar}</Boton>}
    >
      <Presentacion titulo={TEXTOS_DEL_PEDIDO.tituloDelServicio} texto={pedido.lavanderia.nombre} alineacion="inicio" />
      <View style={estilos.opciones} testID="opciones-de-servicio">
        {pedido.lavanderia.servicios.map((opcion) => (
          <OpcionDeServicio
            key={opcion.codigo}
            servicio={opcion}
            elegida={opcion.codigo === elegido}
            alElegir={() => setElegido(opcion.codigo)}
          />
        ))}
      </View>
      <MensajeDeError texto={intento && elegido === null ? TEXTOS_DEL_PEDIDO.faltaElServicio : undefined} />
      <SelectorDeKilos kilos={kilos} limites={limites} precioEstimado={precioEstimado} alCambiar={setKilos} />
    </Pantalla>
  );
}

const estilos = StyleSheet.create({
  opciones: {
    gap: espaciado[3],
  },
});
