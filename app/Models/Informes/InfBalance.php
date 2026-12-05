<?php

namespace App\Models\Informes;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
//MODELS
use App\Models\Sistema\Nits;
use App\Models\Sistema\PlanCuentas;

class InfBalance extends Model
{
    use HasFactory;

    protected $connection = 'informes';

    protected $table = "inf_balances";

    protected $fillable = [
        'id',
        'id_empresa',
        'id_cuenta',
        'id_nit',
        'fecha_desde',
        'fecha_hasta',
        'cuenta_desde',
        'cuenta_hasta',
        'exporta_excel',
        'archivo_excel',
        'estado',
        'tipo',
        'nivel',
        'created_by',
        'updated_by',
        'created_at',
        'updated_at'
    ];

    public function detalle(): BelongsToMany
    {
        return $this->belongsToMany('App\Models\Informes\InfBalanceDetalle', 'id_balance');
    }

    public function nit()
    {
        return $this->belongsTo(Nits::class, 'id_nit');
	}

    public function cuenta()
    {
        return $this->belongsTo(PlanCuentas::class, 'id_cuenta');
	}

}
