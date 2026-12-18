// La entrega de un pedido con sus fotos de evidencia, de una a tres (C-263 y C-305; repartidor-E23, E24 y E45), con la
// misma recolección de toda la app (src/estados/useRecoleccionConFotos.ts) pero con el paso Entregado: manda Entregado y
// las fotos juntos; si el servidor lo marca, quita el pedido de la lista compartida, porque ya no está en curso (va a su
// historial, repartidor-E25). Mientras manda, no manda otra vez: un doble toque no entrega dos veces. Lo que el servidor
// no acepta de las fotos (422) va junto a ellas; el 409, Entregado ya no es su paso siguiente, y sin conexión, los
// mensajes generales de la app, arriba del botón. En todos, las fotos se quedan. El 403 del repartidor que ya no opera lo
// lleva a la espera (repartidor-E03).
import { MENSAJES } from '../acceso/mensajes';
import { useRecoleccionConFotos } from '../estados/useRecoleccionConFotos';
import { useSesion } from '../sesion/ProveedorDeSesion';
import { entregarPedidoDelRepartidor, ESTADO_ENTREGADO, type FallaDelRepartidor } from './api';
import { usePedidosDelRepartidorCompartidos } from './ProveedorDePedidos';
import { useRepartidorDeLaCuenta } from './ProveedorDelRepartidor';
import { mensajeDelRepartidor } from './textos';

export function useEntregaDelRepartidor(idPublico: string | undefined) {
  const { token } = useSesion();
  const { leerDeNuevo } = useRepartidorDeLaCuenta();
  const { pedidos, quitar } = usePedidosDelRepartidorCompartidos();
  const pedido = pedidos?.find((uno) => uno.id_publico === idPublico) ?? null;

  const entrega = useRecoleccionConFotos({
    estado: ESTADO_ENTREGADO,
    pedido,
    mandar: token && idPublico ? (fotos) => entregarPedidoDelRepartidor(token, idPublico, fotos) : null,
    alRecolectar: (entregado) => quitar(entregado.id_publico),
    alFallar: (falla) => {
      if (falla.motivo === 'sin-acceso') {
        leerDeNuevo();
      }
    },
    mensajeDe: mensajeGeneral,
  });

  return {
    /** El pedido que se entrega, como está en la lista; null si la lista no lo tiene. */
    pedido,
    ...entrega,
  };
}

function mensajeGeneral(falla: FallaDelRepartidor): string {
  if (falla.motivo === 'invalido') {
    return falla.mensaje || MENSAJES.servidor;
  }
  return mensajeDelRepartidor(falla);
}
