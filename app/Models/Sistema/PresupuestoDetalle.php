<?php

namespace App\Models\Sistema;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PresupuestoDetalle extends Model
{
    use HasFactory;

    protected $connection = 'sam';

    protected $table = "presupuesto_detalles";

    protected $fillable = [
        'id',
        'id_presupuesto',
        'id_padre',
        'es_grupo',
        'cuenta',
        'nombre',
        'presupuesto',
        'diferencia',
        'enero',
        'febrero',
        'marzo',
        'abril',
        'mayo',
        'junio',
        'julio',
        'agosto',
        'septiembre',
        'octubre',
        'noviembre',
        'diciembre',
        'auxiliar',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'id_presupuesto' => 'integer',
        'id_padre'       => 'integer',
        'es_grupo'       => 'boolean',
        'auxiliar'       => 'integer',
        'presupuesto'    => 'float',
        'diferencia'     => 'float',
        'enero'          => 'float',
        'febrero'        => 'float',
        'marzo'          => 'float',
        'abril'          => 'float',
        'mayo'           => 'float',
        'junio'          => 'float',
        'julio'          => 'float',
        'agosto'         => 'float',
        'septiembre'     => 'float',
        'octubre'        => 'float',
        'noviembre'      => 'float',
        'diciembre'      => 'float',
    ];
}