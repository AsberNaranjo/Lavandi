<?php

namespace App\Http\Controllers\Api\Administracion;

use App\Autorizacion\Autorizacion;
use App\Avisos\CreacionDeAvisoMasivo;
use App\Http\Controllers\Controller;
use App\Http\Resources\Administracion\AvisoMasivoDeLaAdministracionResource;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Los avisos masivos de la administración en la app: saber a cuántos le llega un aviso, mandarlo a todos los teléfonos
 * registrados o a un segmento, y ver los enviados (NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3, Módulo D #7;
 * administracion-app-E42 a E44 y E95). La regla es la del panel (administracion-E23, E24 y E51): el aviso lo crea
 * App\Avisos\CreacionDeAvisoMasivo, la misma clase que usa el panel, y la lista sale de
 * Autorizacion::avisosMasivosDelPanel() (ADR-0022, decisiones 9 y 16). Este controlador no valida ni calcula.
 *
 * El segmento es papel × plaza, la lectura provisional de DD-113 (recomendación de Claude; la DD sigue abierta;
 * App\Avisos\SegmentoDelAviso).
 *
 * Contrato para la app. Las rutas llevan sesión y pasan por el componente de autorización:
 *
 *     Authorization: Bearer <token de administración>   (auth:sanctum y autorizar:administracion)
 *
 *     401  { "message": "Unauthenticated." }              sin sesión, o con el token vencido o revocado
 *     403  { "message": "Esta cuenta no tiene acceso." }  la cuenta no es de administración, o su token no lleva la
 *                                                         habilidad de administración (administracion-app-E06 y E07)
 *
 * ---------------------------------------------------------------------------------------------------------------------
 *
 *     GET /api/administracion/avisos-masivos               Los avisos enviados (administracion-app-E43)
 *
 *     200  {
 *            "avisos": [
 *              {
 *                "titulo": "Mantenimiento",
 *                "mensaje": "La app no estará disponible el domingo.",
 *                "enviado_en": "2027-03-15T09:05:00Z",     cuándo lo mandaron, en UTC
 *                "enviado_por_esta_cuenta": true,          quién lo mandó: true si fue la cuenta de la sesión, cuyo
 *                                                          correo es el de GET /api/cuenta; false si fue otra cuenta
 *                                                          de administración, cuyo correo, nombre y llave no salen aquí
 *                "segmento": {                             a quién iba (administracion-app-E44)
 *                  "papel": "usuario" | "lavanderia" | "repartidor" | null,   null: todas las cuentas
 *                  "plaza": "Durango" | null                                  null: todas las plazas
 *                },
 *                "cuentas": 2,                             a cuántas cuentas salió; null mientras sigue en la cola
 *                "destinatarios": 3                       a cuántos teléfonos salió; null mientras sigue en la cola,
 *              }                                           y la app dice "En cola"
 *            ]
 *          }
 *          Todos los avisos enviados, los mandara la cuenta de administración que fuera, como en el panel: del más
 *          reciente al más antiguo, sin páginas. Sin ninguno, "avisos" llega vacío. Por qué "quién" es "esta cuenta u
 *          otra": openspec/changes/administracion-en-la-app/design.md, F-D07 (delta de autorizacion-E14).
 *
 *     GET /api/administracion/avisos-masivos/alcance?papel=usuario&plaza=Durango
 *                                                          A cuántos le llegaría (administracion-app-E95)
 *
 *     papel   opcional: "usuario", "lavanderia" o "repartidor"; sin él o vacío, todas las cuentas
 *     plaza   opcional: el nombre de una plaza activa, de GET /api/administracion/plazas; sin él o vacío, todas
 *
 *     200  { "cuentas": 2, "telefonos": 3 }
 *          Las cuentas y los teléfonos que lo recibirían ahora, con la misma regla que el envío; al salir puede ser otro
 *          número, si alguien registra o borra un teléfono entre tanto.
 *     422  { "message": "...", "errors": { "plaza": ["Esa plaza no está entre las activas."] } }
 *
 *     POST /api/administracion/avisos-masivos              Manda un aviso (administracion-app-E42, E44 y E96)
 *
 *     {
 *       "titulo": "Mantenimiento",                         obligatorio: texto de hasta 255 caracteres
 *       "mensaje": "La app no estará disponible el domingo.",  obligatorio: texto de hasta 1000 caracteres
 *       "papel": "usuario",                                opcional, como en alcance; sin él, todas las cuentas
 *       "plaza": "Durango",                                opcional, como en alcance; sin él, todas las plazas
 *       "clave_de_envio": "k3j9…"                          opcional, texto de hasta 100 caracteres: la que la app
 *     }                                                    genera para este aviso y repite si lo vuelve a mandar
 *                                                          El título y el texto se guardan sin los espacios de los
 *                                                          extremos, que quita CreacionDeAvisoMasivo antes de contar
 *                                                          sus caracteres, igual que en el panel; cualquier otro campo
 *                                                          se ignora
 *
 *     201  { "aviso": { ... } }
 *          El aviso guardado, con la forma de la lista, "cuentas" y "destinatarios" en null: sale en cola a las cuentas
 *          de su segmento con un teléfono registrado para avisos, salvo las bloqueadas y las de socios suspendidos o
 *          dados de baja, sin que la respuesta espere a FCM. Confirmar a cuántos sale es de la app, antes de llamar
 *          aquí (con alcance).
 *     200  { "aviso": { ... } }
 *          Con una clave de envío que esta cuenta ya usó para el mismo aviso: el que ya se había guardado, sin guardar
 *          otro ni mandarlo otra vez (administracion-app-E96).
 *     422  { "message": "...", "errors": { "titulo": ["Escribe el título."] } }
 *          Un error por campo, con los mensajes de CreacionDeAvisoMasivo:
 *            titulo   "Escribe el título."                           falta, llega null, vacío o solo con espacios
 *            titulo   "El título va en texto."                       un número, una lista
 *            titulo   "El título no puede pasar de 255 caracteres."
 *            mensaje  "Escribe el texto."                            falta, llega null, vacío o solo con espacios
 *            mensaje  "El texto va en texto."                        un número, una lista
 *            mensaje  "El texto no puede pasar de 1000 caracteres."
 *            papel    "Elige a quién le llega: …"                    un papel que no es de los tres
 *            plaza    "Esa plaza no está entre las activas."
 *            clave_de_envio  "Esta clave de envío ya se usó con otro aviso."
 *          No se guarda nada y no sale nada.
 */
class AvisosMasivosController extends Controller
{
    public function __construct(private readonly Autorizacion $autorizacion) {}

    public function lista(Request $peticion): JsonResponse
    {
        /** @var Usuario $cuenta */
        $cuenta = $peticion->user();

        $avisos = $this->autorizacion->avisosMasivosDelPanel($cuenta)
            ->with('plaza')
            ->orderByDesc('enviado_en')
            ->orderByDesc('id_avisos_masivos')
            ->get();

        return response()->json(['avisos' => AvisoMasivoDeLaAdministracionResource::collection($avisos)]);
    }

    public function alcance(Request $peticion, CreacionDeAvisoMasivo $creacion): JsonResponse
    {
        $cuenta = $this->quienManda($peticion);

        return response()->json($creacion->alcance($creacion->segmento($cuenta, $peticion->query('papel'), $peticion->query('plaza'))));
    }

    public function crear(Request $peticion, CreacionDeAvisoMasivo $creacion): JsonResponse
    {
        $cuenta = $this->quienManda($peticion);

        $aviso = $creacion->crear(
            $cuenta,
            $peticion->input('titulo'),
            $peticion->input('mensaje'),
            $peticion->input('papel'),
            $peticion->input('plaza'),
            $peticion->input('clave_de_envio'),
        );

        return response()->json(
            ['aviso' => new AvisoMasivoDeLaAdministracionResource($aviso->loadMissing('plaza'))],
            $aviso->wasRecentlyCreated ? 201 : 200,
        );
    }

    private function quienManda(Request $peticion): Usuario
    {
        /** @var Usuario $cuenta */
        $cuenta = $peticion->user();

        abort_unless($this->autorizacion->puedeMandarAvisosMasivos($cuenta), 403, 'Esta cuenta no tiene acceso.');

        return $cuenta;
    }
}
