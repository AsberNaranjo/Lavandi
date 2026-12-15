// "Pagar" (pago-E02): pide el checkout del pedido al servidor, lo abre dentro de la app, donde la persona elige tarjeta u
// OXXO, y, al volver la persona, pasa a la espera de su cobro, que lo consulta (pago-E08). Volver no confirma nada
// (pago-E07). Mientras pide y mientras el checkout está abierto, no pide otro: un doble toque no abre dos.
//
// Tocar "Pagar" siempre tiene una respuesta a la vista (pago-E26): si el servidor no da el checkout (404, 409, 422,
// 503, cualquier otro error o sin conexión), si la vista no se pudo abrir, si falta la sesión o el pedido, o si algo
// falla sin esperarse, la pantalla de pago se queda con un mensaje y el botón para intentar de nuevo. Nunca termina
// callada ni con el botón ocupado para siempre.
import { useRouter } from 'expo-router';
import { useRef, useState } from 'react';

import { MENSAJES } from '../acceso/mensajes';
import { useSesion } from '../sesion/ProveedorDeSesion';
import { pedirCheckout } from './api';
import { abrirCheckout } from './checkout';
import { rutaDeLaEspera } from './rutas';
import { mensajeDelCheckout, TEXTOS_DEL_PAGO } from './textos';

/**
 * mensajeInicial: lo que la pantalla dice al abrirse, como un intento rechazado; se va al volver a intentar.
 * alVolverDelCheckout: lo que pasa cuando la persona vuelve del checkout; sin él, la app pasa a la espera de su cobro. La
 * espera misma lo usa para volver a abrir la ficha de OXXO y seguir esperando ahí (pago-E29).
 */
export function usePagoDelPedido(
  pedido: string | undefined,
  mensajeInicial?: string,
  alVolverDelCheckout?: (cobro: string) => void,
) {
  const router = useRouter();
  const { token } = useSesion();
  const enCamino = useRef(false);
  const [ocupado, setOcupado] = useState(false);
  const [mensaje, setMensaje] = useState<string | undefined>(mensajeInicial);

  function terminar(conMensaje?: string) {
    enCamino.current = false;
    setOcupado(false);
    setMensaje(conMensaje);
  }

  async function pagar(): Promise<void> {
    if (enCamino.current) {
      return;
    }
    // Sin pedido o sin sesión no hay qué pedir, pero el toque no se queda sin respuesta.
    if (!pedido) {
      setMensaje(TEXTOS_DEL_PAGO.noEncontrado);
      return;
    }
    if (!token) {
      setMensaje(TEXTOS_DEL_PAGO.sinSesion);
      return;
    }
    enCamino.current = true;
    setOcupado(true);
    setMensaje(undefined);
    try {
      const resultado = await pedirCheckout(token, pedido);
      if (!resultado.ok) {
        terminar(mensajeDelCheckout(resultado));
        return;
      }
      const { checkout, cobro } = resultado.datos;
      try {
        await abrirCheckout(checkout);
      } catch {
        // Sin escenario propio: la vista del sistema no se abrió. El cobro sigue pendiente y se puede volver a intentar.
        terminar(MENSAJES.servidor);
        return;
      }
      terminar();
      if (alVolverDelCheckout) {
        alVolverDelCheckout(cobro.id_publico);
      } else {
        router.replace(rutaDeLaEspera(cobro.id_publico));
      }
    } catch {
      // Lo que no se esperaba: se dice como una falla del servidor y el botón vuelve a servir.
      terminar(MENSAJES.servidor);
    }
  }

  return { pagar, ocupado, mensaje };
}
