// La entrega de un pedido en la app del repartidor, con sus fotos de evidencia (openspec/changes/repartidor,
// repartidor-E23 y E45; NSV-2026-001-v8.pdf:20:ANEXO A, Sección A.3, Almacenamiento de imágenes: "las evidencias de
// entrega"; ADR-0006). Se abre con "Marcar como entregado" en la tarjeta del pedido En tránsito, por su id_publico, y el
// paso de las fotos es su confirmación. Muestra el pedido con la tarjeta del componente 5, sin sus botones, y debajo la
// pieza de varias fotos de la recolección (src/piezas/RecoleccionConFotos.tsx) con los textos de la entrega: las fotos,
// solo con la cámara, nunca de la galería ni de los archivos, de una al máximo que da el servidor (tres por omisión,
// C-305); "Tomar otra foto" agrega, no reemplaza. La app las comprime con los parámetros de configuración y "Marcar
// entregado" manda Entregado y las fotos juntos (src/repartidor/api.ts). Al marcarlo, el pedido sale de su lista y la app
// vuelve a ella. Lo que el servidor no acepta de las fotos va junto a ellas.
//
// Una foto es obligatoria (C-263, que con C-257 cierra DD-110; repartidor-E24): sin ella, el botón no se puede tocar y
// dice qué falta, como el rechazo sin motivo, y el servidor tampoco marca Entregado. "Regresar" vuelve a la lista sin
// marcar nada. No tiene mock ni componente en el design system: se arma con las piezas y los tokens (ADR-0013).
import { useLocalSearchParams } from 'expo-router';

import { useRegresar } from '../../../../src/navegacion/regresar';
import { Pantalla } from '../../../../src/piezas/Pantalla';
import { RecoleccionConFotos } from '../../../../src/piezas/RecoleccionConFotos';
import { TarjetaDePedidoDeRepartidor } from '../../../../src/piezas/TarjetaDePedidoDeRepartidor';
import { RUTA_DE_LOS_PEDIDOS_DEL_REPARTIDOR } from '../../../../src/repartidor/rutas';
import { TEXTOS_DEL_PASO_DE_ENTREGA, TEXTOS_DEL_REPARTIDOR as TEXTOS } from '../../../../src/repartidor/textos';
import { useEntregaDelRepartidor } from '../../../../src/repartidor/useEntregaDelRepartidor';

export default function EntregaDelPedido() {
  const regresar = useRegresar(RUTA_DE_LOS_PEDIDOS_DEL_REPARTIDOR);
  const { id } = useLocalSearchParams<{ id: string }>();
  const { pedido, ...entrega } = useEntregaDelRepartidor(id);

  return (
    <Pantalla desplazable encabezado={{ titulo: TEXTOS.tituloDeLaEntrega, alRegresar: regresar }}>
      {pedido ? <TarjetaDePedidoDeRepartidor pedido={pedido} /> : null}
      <RecoleccionConFotos {...entrega} textos={TEXTOS_DEL_PASO_DE_ENTREGA} alTerminar={regresar} />
    </Pantalla>
  );
}
