// Lo mínimo para atender un pedido, como llega a la lavandería que lo aceptó y al repartidor que aceptó su oferta
// (NSV-2026-001-v8.pdf:17:ANEXO A, Sección A.3, Módulo B #2; :18, Módulo C #2; :20, los datos personales solo a quien
// atiende el pedido): el nombre y el teléfono del cliente, y el punto de cada dirección para abrirla en el mapa. El
// contrato está en servidor/app/Pedidos/DatosParaAtenderElPedido.php:
//
//     "cliente": null | { "nombre": "Ana de prueba" | null, "telefono": "6181234567" | null }
//     "recogida" y "entrega": la dirección del pedido, con "latitud" y "longitud" en grados
//
// La lavandería los recibe desde que acepta el pedido y mientras lo atiende (pedidos-lavanderia-E04); el repartidor, el
// contacto desde que acepta la oferta y mientras el pedido está en curso (repartidor-E43). Antes, en null.
import { esObjeto, numero } from '../configuracion/lectura';
import { leerDireccionDelPedido, type DireccionDelPedido } from '../pedido/api';

/** El contacto del cliente, para avisarle que van por su ropa o que ya llegan. */
export interface ClienteDelPedido {
  nombre: string | null;
  telefono: string | null;
}

/** Un punto en el mapa, en grados. */
export interface Punto {
  latitud: number;
  longitud: number;
}

/** Una dirección completa del pedido, con su punto si el servidor lo dio. */
export type DireccionConPunto = DireccionDelPedido & { punto: Punto | null };

function textoOVacio(valor: unknown): valor is string | null {
  return valor === null || typeof valor === 'string';
}

/** "cliente", leído campo por campo: null si no llegó, undefined si no es del contrato. */
export function leerCliente(valor: unknown): ClienteDelPedido | null | undefined {
  if (valor === null) {
    return null;
  }
  if (!esObjeto(valor) || !textoOVacio(valor.nombre) || !textoOVacio(valor.telefono)) {
    return undefined;
  }
  return { nombre: valor.nombre, telefono: valor.telefono };
}

/** El punto de una dirección, si trae su latitud y su longitud; null si no. */
export function leerPunto(valor: unknown): Punto | null {
  if (!esObjeto(valor)) {
    return null;
  }
  const latitud = numero(valor.latitud);
  const longitud = numero(valor.longitud);
  return latitud === null || longitud === null ? null : { latitud, longitud };
}

/** Una dirección con su punto: null si no llegó, undefined si no es del contrato. */
export function leerDireccionConPunto(valor: unknown): DireccionConPunto | null | undefined {
  if (valor === null) {
    return null;
  }
  const direccion = leerDireccionDelPedido(valor);
  return direccion ? { ...direccion, punto: leerPunto(valor) } : undefined;
}
