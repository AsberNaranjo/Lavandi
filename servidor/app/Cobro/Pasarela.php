<?php

namespace App\Cobro;

use App\Models\Pago;
use App\Models\Reembolso;
use App\Models\Usuario;
use Carbon\CarbonImmutable;

/**
 * La pasarela de pago, detrás de la frontera del componente cobro (vault/arquitectura/c3-api.md, "Habla con la
 * pasarela"; openspec/changes/pago/design.md, decisión 2). La llamada a la pasarela vive solo detrás de esta interfaz:
 * ni la base ni la API nombran al proveedor (C-192; ADR-0016, regla 10).
 *
 * La implementan la de Stripe (App\Cobro\PasarelaStripe; ADR-0024), que reemplaza a Conekta por la Orden de Cambio que
 * Arthur declara autorizada (C-254, C-277), y la simulada de local y las pruebas (App\Cobro\PasarelaSimulada). Cuál
 * cobra en cada entorno lo dice App\Cobro\Pasarelas.
 *
 * Ninguna implementación recibe ni devuelve datos de tarjeta: la tarjeta la captura y la resguarda la pasarela
 * (NSV-2026-001-v8.pdf:20:ANEXO A, Sección A.3). De una tarjeta guardada solo devuelven su referencia, su marca, sus
 * últimos cuatro dígitos y su vencimiento, para el perfil (App\Cobro\TarjetaGuardada; adenda del 2026-12-15 de ADR-0024,
 * la de los métodos de pago).
 */
interface Pasarela
{
    /**
     * El código de la pasarela, el que se guarda en pagos.pasarela y en eventos_pasarela.pasarela.
     */
    public function codigo(): string;

    /**
     * Crea en la pasarela la orden del cobro, por el monto del cobro, con su checkout, autenticada con la llave de la
     * configuración del entorno (pago-E01 y pago-E17). La orden es del cliente de la pasarela de la cuenta que paga: su
     * checkout le muestra las tarjetas que ya guardó y le ofrece guardar la que escriba (pago-E06 y perfil-usuario-E07).
     *
     * @throws PasarelaNoDisponible si falta la llave o la pasarela no responde
     */
    public function crearOrden(Pago $cobro, string $idCliente): OrdenDePasarela;

    /**
     * Crea en la pasarela el cliente de la cuenta, con su correo, y devuelve su referencia (perfil-usuario-E07). Pedirlo
     * otra vez para la misma cuenta devuelve el mismo cliente, no otro: la petición lleva una llave de idempotencia de la
     * cuenta. No guarda nada: quien llama (App\Cobro\ClienteDeLaCuenta) guarda la referencia.
     *
     * @throws PasarelaNoDisponible si falta la llave o la pasarela no responde
     */
    public function crearCliente(Usuario $cuenta): string;

    /**
     * Crea en la pasarela un checkout sin cobro donde la persona escribe una tarjeta para guardarla en su cliente, y
     * devuelve su URL (perfil-usuario-E19). La tarjeta se escribe en la página de la pasarela, nunca en la app. Al
     * terminar o al cancelar, regresa a la app por la página de regreso del servidor (App\Cobro\DireccionDeRegreso).
     *
     * @throws PasarelaNoDisponible si falta la llave o la pasarela no responde
     */
    public function checkoutParaGuardarTarjeta(string $idCliente): string;

    /**
     * Las tarjetas que el cliente tiene guardadas en la pasarela, como las da su API (perfil-usuario-E07). Un cliente que
     * la pasarela ya no tiene no tiene ninguna.
     *
     * @return list<TarjetaGuardada>
     *
     * @throws PasarelaNoDisponible si falta la llave o la pasarela no responde
     */
    public function tarjetasGuardadas(string $idCliente): array;

    /**
     * Quita la tarjeta de su cliente en la pasarela: ya no se puede usar (perfil-usuario-E18). Qué tarjeta puede quitar
     * cada cuenta lo decide antes App\Cobro\TarjetasDeLaCuenta.
     *
     * @throws PasarelaNoDisponible si falta la llave o la pasarela no responde
     */
    public function quitarTarjeta(string $idTarjeta): void;

    /**
     * Borra el cliente en la pasarela, con todas sus tarjetas guardadas (perfil-usuario-E16; C-313). Un cliente que la
     * pasarela ya no tiene cuenta como borrado. Quién y cuándo lo decide App\Identidad\BorradoDeCuenta.
     *
     * @throws PasarelaNoDisponible si falta la llave o la pasarela no responde
     */
    public function borrarCliente(string $idCliente): void;

    /**
     * La URL que la persona puede volver a abrir para pagar esa orden, o null si ya no se puede pagar en ella y hace falta
     * otra (pago-E01: un solo checkout vigente por cobro). Es la del checkout mientras siga abierto o, si la persona ya
     * eligió pagar en efectivo y su ficha espera el pago, la de su ficha (pago-E12): otra orden dejaría pagar dos veces.
     *
     * Lo primero que revisa es si la orden ya se pagó: una orden pagada cuyo aviso no ha llegado no se reemplaza aunque
     * su checkout haya vencido, porque la otra cobraría dos veces el mismo pedido (auditoria-ub-mode-2026-12-09.md,
     * hallazgo I1).
     *
     * @throws CobroQueNoSePaga si la pasarela ya cobró la orden, aunque su aviso no haya llegado
     * @throws PasarelaNoDisponible si falta la llave o la pasarela no responde
     */
    public function checkoutVigente(string $idOrden): ?string;

    /**
     * En qué va la orden, para la espera del pago de la app (pago-E33): ya se cobró o se está cobrando aunque su aviso no
     * haya llegado, la persona eligió pagar en efectivo y su ficha espera el pago, o la persona no completó el pago (los
     * valores de App\Cobro\EstadoDeLaOrden). Solo lee: no cambia ningún cobro, y solo el aviso auténtico lo da por pagado
     * (pago-E07).
     *
     * @throws PasarelaNoDisponible si falta la llave o la pasarela no responde
     */
    public function estadoDeLaOrden(string $idOrden): string;

    /**
     * Si el aviso (webhook) viene de verdad de la pasarela: su prueba de autenticidad, como una firma, sobre el cuerpo
     * exacto que llegó (pago-E07 y pago-E09; ADR-0024). Solo un aviso auténtico se guarda y cambia algo.
     *
     * @param  array<string, string>  $cabeceras  por nombre en minúsculas
     *
     * @throws PasarelaNoDisponible si falta la llave con que se comprueba
     */
    public function esAutentico(string $cuerpo, array $cabeceras): bool;

    /**
     * Traduce el cuerpo de un aviso (webhook) de la pasarela a un evento sin proveedor: aprobado, rechazado, vencido u
     * otro, con la orden a la que se refiere y, si los trae, el cobro de su metadata, el monto y el método
     * (openspec/changes/pago/design.md, decisión 2; App\Cobro\AvisoDePasarela).
     *
     * @throws AvisoNoReconocido si el cuerpo no es un aviso de esta pasarela
     */
    public function traducir(string $cuerpo): AvisoDePasarela;

    /**
     * Los pagos que la pasarela acreditó entre esos dos instantes, los dos incluidos, como los da su propia API: uno por
     * orden pagada, con el id de la orden, el monto, la comisión si la trae y la fecha del pago (segunda adenda del
     * 2026-11-22 de ADR-0010, decisión 6, que sigue en ADR-0024). Los lee la conciliación del Módulo D cuando la
     * administración concilia un periodo (administracion-E20), autenticada con la llave de la configuración del entorno
     * (pago-E17).
     *
     * @return list<MovimientoDePasarela>
     *
     * @throws PasarelaNoDisponible si falta la llave o la pasarela no responde
     */
    public function pagosDelPeriodo(CarbonImmutable $desde, CarbonImmutable $hasta): array;

    /**
     * Le pide a la pasarela que reembolse ese reembolso de su cobro pagado, por su monto, al mismo medio con que se pagó
     * (C-289; pago-E16), autenticada con la llave de la configuración del entorno (pago-E17). La llamada lleva una llave
     * de idempotencia del reembolso: pedirlo otra vez no reembolsa dos veces. No guarda nada: quien llama
     * (App\Cobro\ReembolsoDelCobro) pone en la fila lo que respondió la pasarela.
     *
     * @throws ReembolsoNoAdmitido si la pasarela no reembolsa ese medio de pago, como el efectivo en OXXO (pago-E24)
     * @throws PasarelaNoDisponible si falta la llave, la pasarela no responde o rechaza la petición
     */
    public function reembolsar(Reembolso $reembolso): ReembolsoDePasarela;
}
