// El aviso de un pedido asignado, al tocarlo con la app al fondo (repartidor-E14; avisos-E20; lectura provisional de
// DD-054, que sigue abierta). La api lo manda con data { tipo: "pedido_asignado", pedido: <id_publico> }
// (servidor/app/Avisos/MensajeDeAsignacion.php). Con la app cerrada no hace falta: el teléfono la abre desde el arranque,
// que lleva al repartidor a sus pedidos (app/index.tsx).
import { mensajeria } from './firebase';

/**
 * Llama a abrir() cuando la persona toca el aviso de un pedido asignado y el teléfono trae la app al frente. Devuelve la
 * función que deja de escuchar. Solo se usa con los avisos disponibles (src/avisos/firebase.ts). Nunca lanza.
 */
export function alTocarElAvisoDeAsignacion(abrir: () => void): () => void {
  try {
    const libreria = mensajeria();
    return libreria.onNotificationOpenedApp(libreria.getMessaging(), (mensaje) => {
      if (mensaje.data?.tipo === 'pedido_asignado') {
        abrir();
      }
    });
  } catch {
    // La librería no cargó: el aviso abre la app donde estaba.
    return () => undefined;
  }
}
