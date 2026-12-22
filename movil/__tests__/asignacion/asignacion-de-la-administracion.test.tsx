// Spec: openspec/changes/repartidor/specs/repartidor/spec.md, repartidor-E38 a E40 y E42 (tarea 4.7). La administración
// asigna o reasigna a mano un pedido activo desde el monitoreo de la app (NSV-2026-001-v8.pdf:18:ANEXO A, Sección A.3,
// Módulo C #2, sin asignación automática; :19, Módulo D #4; C-260): bajo cada fila del horario, "Repartidor: …" y
// "Asignar repartidor" o "Reasignar"; en la asignación, los repartidores activos de la plaza del pedido, de cualquier
// lavandería o de ninguna, y la app manda POST /api/administracion/monitoreo/{id_publico}/asignacion con { repartidor }.
// Se abre la app real con la sesión de la administración, con el servidor simulado
// (__tests__/apoyo/administracion/monitoreo.ts).
import { fireEvent, screen, waitFor, within } from 'expo-router/testing-library';

import { abrirLaAppConLaAdministracion, PLATAFORMAS, usarElServidorDeLaAdministracion } from '../apoyo/administracion';
import {
  CONFIRMADO,
  EN_PROCESO,
  REPARTIDORES_DE_LA_PLAZA,
  RUTA_DEL_MONITOREO,
  usarElMonitoreo,
} from '../apoyo/administracion/monitoreo';
import { dialogosDeLosPedidos, usarLosDialogosDeLosPedidos } from '../apoyo/dialogos';
import { respuesta } from '../apoyo/lavanderia';

jest.setTimeout(60_000);

const servidor = usarElServidorDeLaAdministracion('administracion-asignacion');
const RECHAZADO = { ...CONFIRMADO, id_publico: '01jd8x6m3v2c9q4w5e7r8t0mo9', folio: 'B3V7N1QS', estado: 'rechazado' as const };
const monitoreo = usarElMonitoreo(servidor, [EN_PROCESO, RECHAZADO]);
usarLosDialogosDeLosPedidos();

const [ANA, BETO] = REPARTIDORES_DE_LA_PLAZA;
const RUTA_DE_LA_ASIGNACION = `/administracion/asignacion/${EN_PROCESO.id_publico}`;
const ASIGNAR = `${RUTA_DEL_MONITOREO}/${EN_PROCESO.id_publico}/asignacion`;

function asignacionDe(id: string) {
  return within(screen.getByTestId(`asignacion-${id}`));
}

async function abrirElMonitoreo(plataforma: (typeof PLATAFORMAS)[number]) {
  await abrirLaAppConLaAdministracion(plataforma, RUTA_DEL_MONITOREO);
  await screen.findByTestId(`asignacion-${EN_PROCESO.id_publico}`);
}

describe('repartidor-E38 y E42: la administración asigna desde el monitoreo de la app', () => {
  test.each(PLATAFORMAS)(
    'repartidor-E38 y E53 — (%s) bajo el pedido, "Sin repartidor" y "Asignar repartidor"; en la asignación elige a uno de la plaza, lo confirma, y el monitoreo lo muestra "por aceptar"',
    async (plataforma) => {
      await abrirElMonitoreo(plataforma);
      expect(asignacionDe(EN_PROCESO.id_publico).getByText('Repartidor: Sin repartidor')).toBeOnTheScreen();

      await fireEvent.press(
        asignacionDe(EN_PROCESO.id_publico).getByRole('link', { name: `Asignar repartidor al pedido ${EN_PROCESO.folio}` }),
      );
      await waitFor(() => expect(screen).toHavePathname(RUTA_DE_LA_ASIGNACION));
      await screen.findByTestId(`repartidor-${ANA.id_publico}`);
      // Los de la plaza, con su lavandería o sin ninguna.
      expect(within(screen.getByTestId(`repartidor-${ANA.id_publico}`)).getByText('Motocicleta · Lavandería de prueba Durango Norte')).toBeOnTheScreen();
      expect(within(screen.getByTestId(`repartidor-${BETO.id_publico}`)).getByText('Bicicleta · Independiente')).toBeOnTheScreen();

      await fireEvent.press(screen.getByRole('button', { name: 'Asignar a Ana de prueba' }));

      expect(dialogosDeLosPedidos()[0]?.titulo).toBe(`¿Asignar el pedido ${EN_PROCESO.folio} a Ana de prueba?`);
      await waitFor(() => expect(screen).toHavePathname(RUTA_DEL_MONITOREO));
      expect(
        servidor()
          .peticiones()
          .filter(({ metodo, ruta }) => metodo === 'POST' && ruta === ASIGNAR)
          .map(({ cuerpo }) => cuerpo),
      ).toEqual([{ repartidor: ANA.id_publico }]);
      expect(monitoreo().pedido(EN_PROCESO.id_publico)?.repartidor?.asignacion).toBe('ofrecido');
      expect(await asignacionDe(EN_PROCESO.id_publico).findByText('Repartidor: Ana de prueba · por aceptar')).toBeOnTheScreen();
      expect(
        asignacionDe(EN_PROCESO.id_publico).getByRole('link', { name: `Reasignar al pedido ${EN_PROCESO.folio}` }),
      ).toBeOnTheScreen();
    },
  );

  test('repartidor-E38 — el pedido que la lavandería rechazó no ofrece la asignación', async () => {
    await abrirElMonitoreo('android');

    expect(asignacionDe(RECHAZADO.id_publico).getByText('Repartidor: Sin repartidor')).toBeOnTheScreen();
    expect(asignacionDe(RECHAZADO.id_publico).queryByRole('link')).not.toBeOnTheScreen();
  });

  test('repartidor-E38 — si el pedido ya no se puede asignar (409), su mensaje va arriba y la app no regresa', async () => {
    await abrirElMonitoreo('ios');
    await fireEvent.press(
      asignacionDe(EN_PROCESO.id_publico).getByRole('link', { name: `Asignar repartidor al pedido ${EN_PROCESO.folio}` }),
    );
    await screen.findByTestId(`repartidor-${BETO.id_publico}`);
    servidor().interceptar = ({ metodo, ruta }) =>
      metodo === 'POST' && ruta === ASIGNAR ? respuesta(409, { message: 'El pedido ya no se puede asignar.' }) : undefined;

    await fireEvent.press(screen.getByRole('button', { name: 'Asignar a Beto de prueba' }));

    expect(await screen.findByText('El pedido ya no se puede asignar.')).toBeOnTheScreen();
    expect(screen).toHavePathname(RUTA_DE_LA_ASIGNACION);
  });

  test('repartidor-E38 — sin repartidores activos en la plaza, la asignación lo dice', async () => {
    monitoreo().repartidores = [];
    await abrirLaAppConLaAdministracion('android', RUTA_DE_LA_ASIGNACION);

    expect(await screen.findByText('No hay repartidores activos en la plaza de este pedido.')).toBeOnTheScreen();
  });
});
