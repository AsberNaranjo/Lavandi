<?php

namespace App\Avisos;

use App\Autorizacion\Autorizacion;
use App\Models\AvisoMasivo;
use App\Models\Plaza;
use App\Models\Usuario;
use App\Repartidores\PlazasDelAlta;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * La creación de un aviso masivo (NSV-2026-001-v8.pdf:19:ANEXO A, Sección A.3, Módulo D #7; administracion-E23): qué se
 * guarda, que sale en cola después de guardarlo y las reglas de su título y su texto, con sus mensajes.
 *
 * - Se guarda con la cuenta que lo mandó, la hora y su segmento: papel y plaza, los dos opcionales; sin ninguno es
 *   global (App\Avisos\SegmentoDelAviso; administracion-E24, lectura provisional de DD-113, recomendación de Claude;
 *   la DD sigue abierta). El papel es uno de SegmentoDelAviso::PAPELES y la plaza, por su nombre, una de las activas
 *   (App\Repartidores\PlazasDelAlta, las mismas que ofrece la app).
 * - Antes de mandarlo se puede saber a cuántas cuentas y teléfonos le llegaría (alcance()), con la misma regla que el
 *   envío.
 * - Con clave de envío, mandarlo otra vez con la misma clave no crea otro aviso ni lo vuelve a mandar: devuelve el que
 *   ya se guardó (administracion-E51). La clave es única por cuenta; si llega con otro título, texto o segmento, se
 *   rechaza. Sin clave, cada llamada es un aviso nuevo, como antes.
 * - Su salida por FCM va en cola (App\Avisos\MandarAvisoMasivo), después de guardarlo: quien lo manda no espera a
 *   Google.
 * - El título y el texto son obligatorios y van en texto. El título llega a 255 caracteres, lo que cabe en su columna;
 *   el texto, a 1000, para que el mensaje quepa en lo que acepta FCM por mensaje (grado E, SIN VERIFICAR: 4096 bytes;
 *   openspec/changes/administracion/design.md, "El panel").
 * - Los dos se recortan antes de validarlos, con Str::trim, el mismo recorte del middleware TrimStrings de la API: así
 *   el panel, al que Livewire no le pasa ese middleware, guarda lo mismo que la API para los mismos datos, y los topes
 *   se cuentan sin los espacios de los extremos (administracion-app-E11).
 *
 * Salió del panel, donde vivía en la página que escribe el aviso (CreateAvisoMasivo) y en su formulario
 * (AvisoMasivoForm), para que el panel y la API de la administración creen el aviso con la misma clase (ADR-0022,
 * decisiones 9 y 16; openspec/changes/administracion-en-la-app/design.md, sección 3; administracion-app-E11 y E42). El
 * formulario del panel valida con estas reglas y pone sus errores bajo data.<campo>; la API, con un 422 por campo.
 *
 * Quién puede mandar un aviso lo decide el componente de autorización (Autorizacion::puedeMandarAvisosMasivos()), antes
 * de llamar aquí.
 */
final class CreacionDeAvisoMasivo
{
    /** El tope del título, en caracteres. */
    public const TOPE_DEL_TITULO = 255;

    /** El tope del texto, en caracteres. */
    public const TOPE_DEL_MENSAJE = 1000;

    /** El tope de la clave de envío, en caracteres, lo que cabe en su columna. */
    public const TOPE_DE_LA_CLAVE = 100;

    public function __construct(
        private readonly Autorizacion $autorizacion,
        private readonly PlazasDelAlta $plazas,
    ) {}

    /**
     * Las reglas del título y del texto, por campo.
     *
     * @return array{titulo: list<string>, mensaje: list<string>}
     */
    public static function reglas(): array
    {
        return [
            'titulo' => ['required', 'string', 'max:'.self::TOPE_DEL_TITULO],
            'mensaje' => ['required', 'string', 'max:'.self::TOPE_DEL_MENSAJE],
        ];
    }

    /**
     * Los mensajes de las reglas, para pasarlos al validador. El de un aviso sin título lo fija administracion-app-E42
     * ("Escribe el título.", con el estilo de CambiarPerfilRequest: "Escribe tu nombre."), y el del texto lo sigue.
     *
     * @return array<string, string>
     */
    public static function mensajes(): array
    {
        return [
            'titulo.required' => 'Escribe el título.',
            'titulo.string' => 'El título va en texto.',
            'titulo.max' => 'El título no puede pasar de '.self::TOPE_DEL_TITULO.' caracteres.',
            'mensaje.required' => 'Escribe el texto.',
            'mensaje.string' => 'El texto va en texto.',
            'mensaje.max' => 'El texto no puede pasar de '.self::TOPE_DEL_MENSAJE.' caracteres.',
        ];
    }

    /**
     * Las reglas del segmento y de la clave de envío, con sus mensajes. Que la plaza sea una de las activas se revisa
     * aparte, con la base (segmento()).
     *
     * @return array{reglas: array<string, list<mixed>>, mensajes: array<string, string>}
     */
    public static function reglasDelSegmento(): array
    {
        $papeles = 'Elige a quién le llega: '.implode(', ', array_map('mb_strtolower', SegmentoDelAviso::NOMBRES)).', o todas las cuentas.';

        return [
            'reglas' => [
                'papel' => ['nullable', Rule::in(SegmentoDelAviso::PAPELES)],
                'plaza' => ['nullable', 'string'],
                'clave_de_envio' => ['nullable', 'string', 'max:'.self::TOPE_DE_LA_CLAVE],
            ],
            'mensajes' => [
                'papel.in' => $papeles,
                'plaza.string' => 'La plaza va por su nombre.',
                'clave_de_envio.string' => 'La clave de envío va en texto.',
                'clave_de_envio.max' => 'La clave de envío no puede pasar de '.self::TOPE_DE_LA_CLAVE.' caracteres.',
            ],
        ];
    }

    /**
     * El segmento que eligió la cuenta: el papel y la plaza por su nombre, cada uno vacío para "todos".
     *
     * @throws ValidationException con el error de papel o de plaza.
     */
    public function segmento(Usuario $cuenta, mixed $papel, mixed $plaza): SegmentoDelAviso
    {
        $papel = self::vacioANulo($papel);
        $plaza = self::vacioANulo($plaza);
        $deLasReglas = self::reglasDelSegmento();

        Validator::make(
            ['papel' => $papel, 'plaza' => $plaza],
            array_intersect_key($deLasReglas['reglas'], ['papel' => true, 'plaza' => true]),
            $deLasReglas['mensajes'],
        )->validate();

        $laPlaza = $plaza === null ? null : $this->plazas->de($cuenta)->where('nombre', $plaza)->first();

        if ($plaza !== null && ! $laPlaza instanceof Plaza) {
            throw ValidationException::withMessages(['plaza' => 'Esa plaza no está entre las activas.']);
        }

        return new SegmentoDelAviso($papel, $laPlaza);
    }

    /**
     * A cuántas cuentas y a cuántos teléfonos le llegaría ahora un aviso a ese segmento, contados con la misma regla que
     * el envío (Autorizacion::telefonosQueRecibenElAvisoMasivo()). Al salir puede ser otro número, si alguien registra o
     * borra un teléfono entre tanto.
     *
     * @return array{cuentas: int, telefonos: int}
     */
    public function alcance(SegmentoDelAviso $segmento): array
    {
        $aviso = (new AvisoMasivo)->forceFill($segmento->columnas())->setRelation('plaza', $segmento->plaza);
        $telefonos = $this->autorizacion->telefonosQueRecibenElAvisoMasivo($aviso);

        return [
            'cuentas' => (clone $telefonos)->distinct()->count('dispositivos.id_usuarios'),
            'telefonos' => (clone $telefonos)->count(),
        ];
    }

    /**
     * Guarda el aviso que manda la cuenta, a su segmento, y lo pone en cola para salir a los teléfonos registrados. A
     * cuántos salió se sabe cuando corre la cola: hasta entonces, destinatarios y cuentas quedan vacíos.
     *
     * Con una clave de envío que la cuenta ya usó para el mismo aviso, devuelve ese aviso sin guardar otro ni ponerlo en
     * cola otra vez; su wasRecentlyCreated dice cuál de los dos pasó.
     *
     * @throws ValidationException con el error de cada campo; entonces no guarda nada ni pone nada en cola.
     */
    public function crear(
        Usuario $cuenta,
        mixed $titulo,
        mixed $mensaje,
        mixed $papel = null,
        mixed $plaza = null,
        mixed $claveDeEnvio = null,
    ): AvisoMasivo {
        $deLasReglas = self::reglasDelSegmento();
        $datos = Validator::make(
            [
                'titulo' => self::recortado($titulo),
                'mensaje' => self::recortado($mensaje),
                'clave_de_envio' => self::vacioANulo(self::recortado($claveDeEnvio)),
            ],
            [...self::reglas(), 'clave_de_envio' => $deLasReglas['reglas']['clave_de_envio']],
            [...self::mensajes(), ...$deLasReglas['mensajes']],
        )->validate();
        $segmento = $this->segmento($cuenta, $papel, $plaza);

        $columnas = [
            'titulo' => $datos['titulo'],
            'mensaje' => $datos['mensaje'],
            ...$segmento->columnas(),
        ];
        $clave = $datos['clave_de_envio'] ?? null;

        if ($clave !== null && ($previo = $this->yaMandado($cuenta, $clave)) !== null) {
            return $this->elMismo($previo, $columnas);
        }

        try {
            // En su propio punto de guardado: si otra petición con la misma clave ganó, la falla no tumba la transacción
            // de afuera, si la hay.
            $aviso = DB::transaction(fn (): AvisoMasivo => AvisoMasivo::create([
                ...$columnas,
                'id_usuarios' => $cuenta->getKey(),
                'enviado_en' => now(),
                'clave_de_envio' => $clave,
            ]));
        } catch (UniqueConstraintViolationException) {
            return $this->elMismo($this->yaMandado($cuenta, (string) $clave) ?? throw new \LogicException('Sin aviso para la clave.'), $columnas);
        }

        MandarAvisoMasivo::dispatch($aviso)->afterCommit();

        return $aviso;
    }

    private function yaMandado(Usuario $cuenta, string $clave): ?AvisoMasivo
    {
        return AvisoMasivo::query()
            ->where('id_usuarios', $cuenta->getKey())
            ->where('clave_de_envio', $clave)
            ->first();
    }

    /**
     * El aviso que ya se mandó con esa clave, si es el mismo aviso; si la clave llega con otro, se rechaza.
     *
     * @param  array<string, mixed>  $columnas
     *
     * @throws ValidationException en clave_de_envio.
     */
    private function elMismo(AvisoMasivo $previo, array $columnas): AvisoMasivo
    {
        $loDelPrevio = [
            'titulo' => $previo->titulo,
            'mensaje' => $previo->mensaje,
            'id_plazas' => $previo->id_plazas,
            'segmento' => $previo->segmento,
        ];

        if ($loDelPrevio != $columnas) {
            throw ValidationException::withMessages([
                'clave_de_envio' => 'Esta clave de envío ya se usó con otro aviso.',
            ]);
        }

        return $previo;
    }

    /**
     * El texto sin los espacios de los extremos; lo que no es texto pasa igual, para que lo rechace su regla.
     */
    private static function recortado(mixed $valor): mixed
    {
        return is_string($valor) ? Str::trim($valor) : $valor;
    }

    /**
     * Un texto vacío o solo con espacios es "sin elegir": null. Lo demás pasa igual, para que lo juzgue su regla.
     */
    private static function vacioANulo(mixed $valor): mixed
    {
        return is_string($valor) && Str::trim($valor) === '' ? null : $valor;
    }
}
