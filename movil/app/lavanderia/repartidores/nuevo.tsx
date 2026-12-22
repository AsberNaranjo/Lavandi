// La lavandería registra a uno de sus repartidores (repartidor-E50 y E52; C-320, opción B de DD-152, fuera del
// contrato), con los mismos datos del registro del repartidor. Queda ligado a ella y pendiente: "El alta, validación y
// autorización del repartidor corresponden a EL CLIENTE" (NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3, Módulo C #1).
// Guardado, vuelve a la lista, que ya lo trae. La sesión sigue siendo la de la lavandería. Sin conexión, lo escrito se
// queda y se puede intentar de nuevo.
import { useRef, useState } from 'react';

import { errorDeCampo, mensajeGeneral } from '../../../src/acceso/mensajes';
import { useLavanderiaDeLaCuenta } from '../../../src/alta-lavanderias/ProveedorDeLaLavanderia';
import type { Falla } from '../../../src/configuracion/api';
import { useRegresar } from '../../../src/navegacion/regresar';
import { Boton } from '../../../src/piezas/Boton';
import { FallaConReintento } from '../../../src/piezas/FallaConReintento';
import { Pantalla } from '../../../src/piezas/Pantalla';
import { Parrafo } from '../../../src/piezas/Parrafo';
import { TituloDeSeccion } from '../../../src/piezas/TituloDeSeccion';
import { CAMPOS_DEL_REGISTRO } from '../../../src/repartidor/api';
import { FormularioDelRepartidor, useDatosDelRepartidor } from '../../../src/repartidor/FormularioDelRepartidor';
import { registrarMiRepartidor } from '../../../src/repartidores-lavanderia/api';
import { RUTA_DE_MIS_REPARTIDORES, TEXTOS_DE_LOS_REPARTIDORES as TEXTOS } from '../../../src/repartidores-lavanderia/textos';
import { useSesion } from '../../../src/sesion/ProveedorDeSesion';

export default function RepartidorNuevo() {
  const regresar = useRegresar(RUTA_DE_MIS_REPARTIDORES);
  const { token } = useSesion();
  const { estado } = useLavanderiaDeLaCuenta();
  const idPublico = estado.fase === 'lista' ? estado.lavanderia?.id_publico : undefined;
  const [datos, setDatos] = useDatosDelRepartidor();
  const [falla, setFalla] = useState<Falla>();
  const [enviando, setEnviando] = useState(false);
  // Ataja el segundo toque antes de que el botón se bloquee.
  const enCamino = useRef(false);

  async function enviar() {
    if (!token || !idPublico || enCamino.current) {
      return;
    }
    enCamino.current = true;
    setFalla(undefined);
    setEnviando(true);
    const resultado = await registrarMiRepartidor(token, idPublico, datos);
    enCamino.current = false;
    setEnviando(false);
    if (resultado.ok) {
      regresar();
    } else {
      setFalla(resultado);
    }
  }

  return (
    <Pantalla desplazable columnaDeLectura encabezado={{ titulo: TEXTOS.registrarRepartidor, alRegresar: regresar }}>
      <Parrafo alineacion="inicio">{TEXTOS.queSigue}</Parrafo>
      <TituloDeSeccion>{TEXTOS.susDatos}</TituloDeSeccion>
      <FormularioDelRepartidor
        datos={datos}
        alCambiar={setDatos}
        errorDe={(campo) => errorDeCampo(falla, campo)}
        enviando={enviando}
        laFoto={TEXTOS.suFotoDePerfil}
      />
      <FallaConReintento
        texto={falla ? mensajeGeneral(falla, CAMPOS_DEL_REGISTRO) : undefined}
        alReintentar={falla?.motivo === 'sin-conexion' ? () => void enviar() : undefined}
      />
      <Boton ocupado={enviando} onPress={() => void enviar()}>
        {TEXTOS.registrarRepartidor}
      </Boton>
    </Pantalla>
  );
}
