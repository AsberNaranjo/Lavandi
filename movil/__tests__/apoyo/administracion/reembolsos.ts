// Apoyo de las pruebas de "Reembolsos por atender" en la app de la administración (pago-E27; tarea 6.4 de
// openspec/changes/pago/tasks.md). No es una prueba: Jest no lo corre como tal (testPathIgnorePatterns en package.json).
// Es el manejador que la prueba registra en el servidor simulado de la administración (__tests__/apoyo/administracion.ts)
// para las tres rutas de los reembolsos, con el contrato del comentario de
// servidor/app/Http/Controllers/Api/Administracion/ReembolsosController.php:
//
// - GET /administracion/reembolsos: los que esperan, en el orden en que se guardaron;
// - POST /administracion/reembolsos/{id}/resolucion: con nota, lo deja reembolsado, con la hora y la nota; sin nota, 422;
//   si ya no espera, 409;
// - POST /administracion/reembolsos/{id}/reintento: el sin_respuesta queda reembolsado, o igual si la prueba dice que la
//   pasarela sigue sin responder; los demás, 409.
// - Uno que no existe, 404.
//
// Los datos son de prueba, no del negocio.
import {
  copia,
  respuesta,
  type Peticion,
  type ServidorDeLaAdministracion,
} from "../administracion";

/** Un reembolso como lo da la API. */
export interface ReembolsoComoSale {
  id_publico: string;
  estado: "pendiente" | "reembolsado" | "fallido";
  razon: "efectivo" | "sin_respuesta" | "fallido" | null;
  monto: string;
  metodo: "tarjeta" | "efectivo";
  motivo: string | null;
  creado_en: string;
  resuelto_en: string | null;
  nota: string | null;
  pedido: { id_publico: string; folio: string | null };
  plaza: { nombre: string };
}

/** Un reembolso de prueba que espera, con lo que se le ponga encima. */
export function reembolsoComoSale(
  datos: Partial<ReembolsoComoSale> & Pick<ReembolsoComoSale, "id_publico">,
): ReembolsoComoSale {
  return {
    estado: "pendiente",
    razon: "efectivo",
    monto: "180.00",
    metodo: "efectivo",
    motivo: "La lavandería rechazó el pedido.",
    creado_en: "2026-12-03T15:30:00Z",
    resuelto_en: null,
    nota: null,
    pedido: { id_publico: `pedido-de-${datos.id_publico}`, folio: "FOLIO001" },
    plaza: { nombre: "Plaza de prueba Durango" },
    ...datos,
  };
}

/** Los tres de prueba: uno del efectivo de OXXO, uno que se quedó sin respuesta y uno que la pasarela rechazó. */
export const TRES_REEMBOLSOS: readonly ReembolsoComoSale[] = [
  reembolsoComoSale({
    id_publico: "reembolso-efectivo",
    pedido: { id_publico: "pedido-1", folio: "B3V7N1QS" },
  }),
  reembolsoComoSale({
    id_publico: "reembolso-sin-respuesta",
    razon: "sin_respuesta",
    metodo: "tarjeta",
    pedido: { id_publico: "pedido-2", folio: "K8M2Q4ZT" },
    plaza: { nombre: "Plaza de prueba Torreón" },
  }),
  reembolsoComoSale({
    id_publico: "reembolso-fallido",
    estado: "fallido",
    razon: "fallido",
    metodo: "tarjeta",
    motivo: "Su dueño canceló el pedido antes del límite.",
    pedido: { id_publico: "pedido-3", folio: "P5R7T9WX" },
  }),
];

const RUTA = "/administracion/reembolsos";
const HORA_DE_LA_RESOLUCION = "2026-12-03T16:00:00Z";

/** Las rutas de los reembolsos en el servidor simulado. */
export class ReembolsosDelServidor {
  reembolsos: ReembolsoComoSale[];
  /** Si la pasarela sigue sin responder al reintento. */
  pasarelaSinResponder = false;

  constructor(
    private readonly servidor: ServidorDeLaAdministracion,
    reembolsos: readonly ReembolsoComoSale[] = TRES_REEMBOLSOS,
  ) {
    this.reembolsos = copia(reembolsos) as ReembolsoComoSale[];
  }

  /** Lo que la app mandó a esas rutas, en orden: "MÉTODO ruta". */
  pedidas(): string[] {
    return this.servidor
      .peticiones()
      .filter(({ ruta }) => ruta === RUTA || ruta.startsWith(`${RUTA}/`))
      .map(({ metodo, ruta }) => `${metodo} ${ruta}`);
  }

  readonly manejador = ({ metodo, ruta, cuerpo }: Peticion): unknown => {
    if (metodo === "GET" && ruta === RUTA) {
      return respuesta(200, {
        reembolsos: this.reembolsos.filter(({ razon }) => razon !== null),
      });
    }
    const partes =
      /^\/administracion\/reembolsos\/([^/]+)\/(resolucion|reintento)$/.exec(
        ruta,
      );
    if (metodo !== "POST" || !partes) {
      return undefined;
    }
    const [, id, accion] = partes;
    const reembolso = this.reembolsos.find(
      (fila) => fila.id_publico === decodeURIComponent(id),
    );
    if (!reembolso) {
      return respuesta(404, { message: "No existe el reembolso." });
    }
    return accion === "resolucion"
      ? this.resolver(reembolso, cuerpo)
      : this.reintentar(reembolso);
  };

  private resolver(reembolso: ReembolsoComoSale, cuerpo: unknown) {
    const nota =
      typeof cuerpo === "object" && cuerpo !== null
        ? (cuerpo as { nota?: unknown }).nota
        : undefined;
    if (typeof nota !== "string" || nota.trim() === "") {
      const mensaje = "Escribe cómo se devolvió el dinero.";
      return respuesta(422, { message: mensaje, errors: { nota: [mensaje] } });
    }
    if (reembolso.razon === null) {
      return respuesta(409, {
        message: "Este reembolso ya no está por atender.",
      });
    }
    Object.assign(reembolso, {
      estado: "reembolsado",
      razon: null,
      resuelto_en: HORA_DE_LA_RESOLUCION,
      nota: nota.trim(),
    });
    return respuesta(200, { reembolso: copia(reembolso) });
  }

  private reintentar(reembolso: ReembolsoComoSale) {
    if (reembolso.razon !== "sin_respuesta") {
      return respuesta(409, {
        message: "Este reembolso no se puede reintentar en la pasarela.",
      });
    }
    if (!this.pasarelaSinResponder) {
      Object.assign(reembolso, { estado: "reembolsado", razon: null });
    }
    return respuesta(200, { reembolso: copia(reembolso) });
  }
}
