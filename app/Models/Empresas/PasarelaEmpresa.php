<?php

namespace App\Models\Empresas;

use Illuminate\Database\Eloquent\Model;
use App\Helpers\Pasarelas\Pasarela;
use App\Helpers\Pasarelas\WompiPasarela;
use App\Helpers\Pasarelas\MercadoPagoPasarela;

/** Cuenta de Wompi o Mercado Pago de una empresa. Las credenciales nunca salen del servidor. */
class PasarelaEmpresa extends Model
{
    public const NOMBRES = ['wompi' => 'Wompi', 'mercadopago' => 'Mercado Pago'];

    protected $connection = 'clientes';

    protected $table = 'pasarelas_empresas';

    protected $fillable = [
        'id_empresa', 'pasarela', 'activo', 'modo', 'comercio', 'credenciales',
        'id_comprobante', 'id_forma_pago', 'id_cuenta_anticipo', 'created_by', 'updated_by',
    ];

    protected $hidden = ['credenciales'];

    protected $casts = ['activo' => 'boolean', 'credenciales' => 'encrypted:array'];

    public function getNombreAttribute(): string
    {
        return self::NOMBRES[$this->pasarela] ?? $this->pasarela;
    }

    public function esPrueba(): bool
    {
        return $this->modo !== 'produccion';
    }

    public function cliente(): Pasarela
    {
        return match ($this->pasarela) {
            'wompi' => new WompiPasarela($this->modo, $this->credenciales),
            'mercadopago' => new MercadoPagoPasarela($this->modo, $this->credenciales),
        };
    }
}
