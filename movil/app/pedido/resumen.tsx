// El resumen del pedido nuevo, "Pedido nuevo · 4 de 4" (openspec/changes/resumen-y-confirmacion, confirmacion-E01 y
// E07; NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3, Módulo A #9). Llega desde el paso de la dirección con el pedido en
// curso completo: lavandería, servicio, ventana, recogida y entrega (direcciones-E09 y E10).
//
// - Muestra el componente 6 del design system con la lavandería, el servicio con los kilos que la persona calculó, la
//   fecha con su ventana en la hora de la plaza, la recogida y la entrega (confirmacion-E01). El precio estimado va con
//   su cifra, kilos por el precio por kilo del servicio en la lavandería, y la línea "No incluye el envío."
//   (confirmacion-E02 y E16; C-296): es lo que se cobra al pagar (pago-E14). La política de cancelación va con su texto
//   y la hora límite de la ventana elegida, 30 minutos antes de que empiece (confirmacion-E04: C-259 y C-289, que
//   cierran DD-016). El envío no lleva renglón: el contrato enumera servicio, fecha, dirección, precio estimado y
//   política de cancelación (NSV-2026-001-v8.pdf:16:ANEXO A, Sección A.3, Módulo A #9), y si el envío es un cargo
//   aparte, y cuánto, lo dicen DD-019 y DD-025 (confirmacion-E03).
// - "Confirmar y pagar" manda POST /api/pedidos solo con lo que pide CrearPedidoRequest y la clave de envío del resumen
//   (confirmacion-E21). Con 201, el pedido nació en el estado previo al pago (C-188, ADR-0021): la app guarda su
//   id_publico y abre el pago; con 200, es el que ya creó un envío anterior con la misma clave, cuya respuesta se perdió.
//   El botón no confirma nada: lo confirma el cobro (confirmacion-E07). Mientras el servidor contesta, el botón no se
//   puede volver a tocar, y si la persona regresa del pago sin cambiar nada, el botón abre el pago del mismo pedido:
//   nunca dos pedidos por un toque de más ni por un reintento.
// - La respuesta que llega tarde no se escribe sobre un resumen que ya cambió, ni abre el pago o regresa a un paso si
//   la pantalla ya no está a la vista (hallazgo I2 de la auditoría del 2026-12-09).
// - Si el servidor ya no acepta la ventana, la app regresa a fecha y hora con su motivo; si no acepta la recogida o la
//   entrega, al paso de la dirección, con el aviso bajo la que rechazó. Lo demás del pedido queda como estaba
//   (confirmacion-E08). Si la dirección quedó con la plaza de antes de un cambio de zonas, el aviso pide guardarla de
//   nuevo, y "Agregar otra dirección" lo hace (confirmacion-E15).
// - Si el servidor no puede crearlo y lo dice (404, 503), su mensaje; si rechaza los kilos (422), el suyo; sin conexión
//   o con el servidor caído, sin escenario propio, los mensajes generales de la app.
//
// La composición es la de la imagen a09-resumen de la Propuesta 04. Del mock no entran el envío de $35, el total con
// envío, la nota del precio final al pesar (DD-012 y DD-125), los íconos ni los enlaces para cambiar cada dato.
//
// Sin pedido en curso, por ejemplo con un enlace directo, lleva a la pantalla principal; si le falta algo, al paso que
// lo pide.
import { Redirect, useFocusEffect, useRouter } from 'expo-router';
import { useCallback, useRef, useState } from 'react';

import { useRegresar } from '../../src/navegacion/regresar';
import { crearPedido, type SolicitudDePedido } from '../../src/pedido/api';
import {
  claveDelEnvio,
  guardarPedidoCreado,
  rechazarDirecciones,
  rechazarVentana,
  sigueSiendoElEnviado,
  solicitudDelPedido,
  usePedidoEnCurso,
} from '../../src/pedido/pedidoEnCurso';
import { horaLimiteDeCancelacion, politicaDeCancelacion } from '../../src/pedido/cancelacion';
import { DesgloseDelPrecio } from '../../src/pedido/DesgloseDelPrecio';
import { kilosEnTexto } from '../../src/pedido/kilos';
import { estimar, nombreDeLaPrenda, type PrendaElegida } from '../../src/pedido/prendas';
import { RenglonDeTexto, ResumenDelPedido } from '../../src/pedido/ResumenDelPedido';
import { RUTA_DE_FECHA_Y_HORA, RUTA_DE_LA_DIRECCION, RUTA_DEL_SERVICIO, rutaDelPago } from '../../src/pedido/rutas';
import { mensajeAlCrear, pasoDelPedido, TEXTOS_DE_LAS_PRENDAS, TEXTOS_DEL_RESUMEN } from '../../src/pedido/textos';
import { Boton } from '../../src/piezas/Boton';
import { MensajeDeError } from '../../src/piezas/MensajeDeError';
import { Pantalla } from '../../src/piezas/Pantalla';
import { Titulo } from '../../src/piezas/Titulo';
import { useSesion } from '../../src/sesion/ProveedorDeSesion';

export default function Resumen() {
  const router = useRouter();
  const regresar = useRegresar(RUTA_DE_LA_DIRECCION);
  const { token } = useSesion();
  const pedido = usePedidoEnCurso();
  // Se marca antes de mandar, sin esperar a que se vuelva a pintar: dos toques seguidos mandan una sola petición.
  const enviando = useRef(false);
  const [ocupado, setOcupado] = useState(false);
  const [mensaje, setMensaje] = useState<string | undefined>();
  // Si la pantalla sigue a la vista: deja de estarlo al regresar o al ir a otro paso, aunque la petición siga en camino.
  const aLaVista = useRef(false);

  useFocusEffect(
    useCallback(() => {
      aLaVista.current = true;
      return () => {
        aLaVista.current = false;
      };
    }, []),
  );

  if (!pedido) {
    return <Redirect href="/inicio" />;
  }
  const servicio = pedido.lavanderia.servicios.find(({ codigo }) => codigo === pedido.servicio);
  // Los kilos de otras prendas solo cuentan en un servicio que se cobra por kilo (C-298).
  const kilos = servicio?.unidad.codigo === 'kg' ? (pedido.kilos ?? 0) : 0;
  const { prendas } = pedido;
  const estimado = servicio ? estimar(prendas, kilos, servicio.precio) : null;
  if (!servicio || !estimado || estimado.total === null || (prendas.length === 0 && kilos <= 0)) {
    return <Redirect href={RUTA_DEL_SERVICIO} />;
  }
  const { ventana, recogida, entrega } = pedido;
  if (!ventana) {
    return <Redirect href={RUTA_DE_FECHA_Y_HORA} />;
  }
  if (!recogida || !entrega) {
    return <Redirect href={RUTA_DE_LA_DIRECCION} />;
  }
  const mismaDireccion = entrega.id_publico === recogida.id_publico;
  // Con ventana, recogida y entrega, la solicitud siempre sale.
  const solicitud = solicitudDelPedido(pedido) as SolicitudDePedido;

  async function aceptar(creado: string | undefined, solicitud: SolicitudDePedido) {
    if (enviando.current || !token) {
      return;
    }
    // Ya se creó con estos datos: se paga ese, no se crea otro.
    if (creado) {
      router.push(rutaDelPago(creado));
      return;
    }
    const clave = claveDelEnvio(solicitud);
    enviando.current = true;
    setOcupado(true);
    setMensaje(undefined);
    const resultado = await crearPedido(token, solicitud, clave);
    enviando.current = false;
    setOcupado(false);
    // Mientras el servidor contestaba, la persona cambió el resumen o empezó otro pedido: esta respuesta ya no es suya
    // (hallazgo I2). El pedido que se haya creado queda por pagar en "Mis pedidos".
    if (!sigueSiendoElEnviado(clave)) {
      return;
    }
    if (resultado.ok) {
      guardarPedidoCreado(resultado.datos.id_publico, clave);
      if (aLaVista.current) {
        router.push(rutaDelPago(resultado.datos.id_publico));
      }
      return;
    }
    if (!aLaVista.current && (resultado.motivo === 'ventana' || resultado.motivo === 'rechazadas')) {
      // Fuera de la pantalla, el rechazo se guarda para que lo diga su paso, sin llevar a la persona a ningún lado.
      if (resultado.motivo === 'ventana') {
        rechazarVentana(resultado.mensaje);
      } else {
        rechazarDirecciones(resultado.rechazos);
      }
      return;
    }
    switch (resultado.motivo) {
      case 'ventana':
        rechazarVentana(resultado.mensaje);
        router.dismissTo(RUTA_DE_FECHA_Y_HORA);
        return;
      case 'rechazadas':
        rechazarDirecciones(resultado.rechazos);
        router.dismissTo(RUTA_DE_LA_DIRECCION);
        return;
      default:
        setMensaje(mensajeAlCrear(resultado));
    }
  }

  return (
    <Pantalla
      desplazable
      encabezado={{ titulo: pasoDelPedido(4), alRegresar: regresar }}
      acciones={
        <>
          <MensajeDeError texto={mensaje} />
          <Boton
            onPress={() => {
              // La petición sigue sola; mientras tanto el botón queda ocupado.
              aceptar(pedido.creado, solicitud);
            }}
            ocupado={ocupado}
          >
            {TEXTOS_DEL_RESUMEN.confirmarYPagar}
          </Boton>
        </>
      }
    >
      <Titulo alineacion="inicio">{TEXTOS_DEL_RESUMEN.titulo}</Titulo>
      <ResumenDelPedido
        lavanderia={pedido.lavanderia.nombre}
        servicio={servicio.nombre}
        loQueLleva={loQueLleva(prendas, kilos)}
        ventana={ventana}
        recogida={recogida}
        entrega={mismaDireccion ? 'misma' : entrega}
      >
        <DesgloseDelPrecio estimado={estimado} precioPorKilo={servicio.precio} />
        <RenglonDeTexto
          testID="renglon-politica-de-cancelacion"
          etiqueta={TEXTOS_DEL_RESUMEN.politicaDeCancelacion}
          texto={politicaDeCancelacion(horaLimiteDeCancelacion(ventana.hora_inicio))}
        />
      </ResumenDelPedido>
    </Pantalla>
  );
}

// Lo que lleva, en renglones: "3 × Pantalones · Mezclilla", y "Otras prendas: 2 kg" si las hay (C-298).
function loQueLleva(prendas: PrendaElegida[], kilos: number): string[] {
  const lineas = prendas.map(({ prenda, piezas }) => TEXTOS_DE_LAS_PRENDAS.lineaDePrenda(piezas, nombreDeLaPrenda(prenda)));
  return kilos > 0 ? [...lineas, TEXTOS_DE_LAS_PRENDAS.otrasPrendas(kilosEnTexto(kilos))] : lineas;
}
