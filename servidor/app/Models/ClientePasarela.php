<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * El cliente que la pasarela tiene de una cuenta: solo su referencia, el id que da la pasarela (C-198; DD-055, lectura
 * provisional; adenda del 2026-12-15 de ADR-0024, la de los métodos de pago). Las tarjetas guardadas viven en la
 * pasarela, no aquí (NSV-2026-001-v8.pdf:20:ANEXO A, Sección A.3). Lo crea App\Cobro\ClienteDeLaCuenta.
 */
class ClientePasarela extends Modelo
{
    protected $table = 'clientes_pasarela';

    protected $primaryKey = 'id_clientes_pasarela';

    protected $fillable = ['id_usuarios', 'pasarela', 'id_pasarela_cliente'];

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuarios');
    }
}
