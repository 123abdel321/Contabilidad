<?php

namespace App\Models\Empresas;

use Illuminate\Database\Eloquent\Model;

/** Un intento de pago en línea de un cliente de la empresa. */
class CobroEnLinea extends Model
{
    protected $connection = 'clientes';

    protected $table = 'cobros_en_linea';

    protected $guarded = ['id'];

    protected $casts = [
        'detalle' => 'array',
        'valor' => 'float',
        'vence' => 'datetime',
        'pagado_en' => 'datetime',
    ];

    public function empresa()
    {
        return $this->belongsTo(Empresa::class, 'id_empresa');
    }

    public function cuenta(): ?PasarelaEmpresa
    {
        return PasarelaEmpresa::where('id_empresa', $this->id_empresa)->where('pasarela', $this->pasarela)->first();
    }
}
