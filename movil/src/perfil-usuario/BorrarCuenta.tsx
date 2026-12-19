// "Eliminar mi cuenta" al final de "Mi perfil" (perfil-usuario-E15; ADR-0005: "Borrar la cuenta se puede desde la app,
// como piden las dos tiendas"). Antes de borrar nada pide confirmación con el diálogo del sistema de cada teléfono, como
// la imagen a15-perfil-eliminar de la Propuesta 04: "¿Eliminar tu cuenta?", "No se puede deshacer.", "Cancelar" y
// "Eliminar". El design system no tiene un diálogo propio y el del sistema no necesita uno.
//
// Al confirmar, DELETE /api/cuenta con la sesión. Con el 204, la sesión se borra del teléfono como en "Cerrar sesión"
// (registro-E13; su pedido de revocar el token ya revocado responde 401 y no se espera) y la app abre la bienvenida como
// primera pantalla: "atrás" ya no vuelve a las pantallas de la cuenta borrada. Si el servidor no la da de baja porque
// tiene un pedido en curso, un pago en proceso o es de socio (perfil-usuario-E21 y E23), o porque la pasarela no
// respondió, la app muestra el mensaje del servidor tal cual, porque dice qué hacer; cualquier otra falla, los mensajes
// generales. En los dos casos la sesión sigue como estaba. Qué pasa con los datos de la cuenta es perfil-usuario-E16
// (C-313), en el servidor.
import { useState } from 'react';
import { Alert, StyleSheet, View } from 'react-native';

import { MENSAJES } from '../acceso/mensajes';
import type { Falla } from '../configuracion/api';
import { useAbrirComoPrimera } from '../navegacion/regresar';
import { Boton } from '../piezas/Boton';
import { MensajeDeError } from '../piezas/MensajeDeError';
import { useSesion } from '../sesion/ProveedorDeSesion';
import { espaciado } from '../tema/theme';
import { borrarCuenta } from './api';
import { TEXTOS_DEL_PERFIL_DE_USUARIO as TEXTOS } from './textos';

export function BorrarCuenta() {
  const { token, cerrar } = useSesion();
  const abrirComoPrimera = useAbrirComoPrimera();
  const [borrando, setBorrando] = useState(false);
  const [falla, setFalla] = useState<Falla | null>(null);

  function pedirConfirmacion() {
    Alert.alert(TEXTOS.confirmarEliminar, TEXTOS.noSePuedeDeshacer, [
      { text: TEXTOS.cancelar, style: 'cancel' },
      { text: TEXTOS.eliminar, style: 'destructive', onPress: () => void borrar() },
    ]);
  }

  async function borrar() {
    if (!token) {
      return;
    }
    setBorrando(true);
    setFalla(null);
    const resultado = await borrarCuenta(token);
    if (!resultado.ok) {
      setBorrando(false);
      setFalla(resultado);
      return;
    }
    try {
      await cerrar();
    } catch {
      // El teléfono no pudo borrar el token, pero la app ya quedó sin sesión y el servidor ya lo revocó: se sale igual.
    }
    abrirComoPrimera('/bienvenida');
  }

  return (
    <View style={estilos.seccion}>
      <MensajeDeError texto={falla ? mensajeDelBorrado(falla) : undefined} />
      <Boton variante="secundario" ocupado={borrando} onPress={pedirConfirmacion}>
        {TEXTOS.eliminarMiCuenta}
      </Boton>
    </View>
  );
}

// Los motivos con los que el servidor manda un mensaje para la persona
// (servidor/app/Http/Controllers/Api/BorradoDeCuentaController.php).
const MOTIVOS_CON_MENSAJE = ['baja_no_permitida', 'pasarela_no_disponible'];

function mensajeDelBorrado(falla: Falla): string {
  if (falla.motivo === 'sin-conexion') {
    return MENSAJES.sinConexion;
  }
  if (
    falla.motivo === 'servidor' &&
    falla.mensaje &&
    falla.motivoDelServidor !== undefined &&
    MOTIVOS_CON_MENSAJE.includes(falla.motivoDelServidor)
  ) {
    return falla.mensaje;
  }
  return MENSAJES.servidor;
}

const estilos = StyleSheet.create({
  seccion: {
    gap: espaciado[2],
    paddingTop: espaciado[4],
  },
});
