<?php

namespace App\Exports;

use App\Exports\Support\ReportExport;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Informes\InfBalance;
use App\Models\Informes\InfBalanceDetalle;

/**
 * Export del informe BALANCE.
 *
 * 6 columnas (según blade excel/balance/balance.blade.php) y 8 reglas
 * de color traducidas del mismo blade, respetando el $nivel de la cabecera.
 */
class BalanceExport extends ReportExport
{
    /** Nivel del balance (1 o 2), necesario para las reglas de color. */
    protected ?int $nivel = null;

    /** Cabecera del balance (para filtros). */
    protected ?InfBalance $cabeza = null;

    public function __construct(int $id, int $empresaId)
    {
        parent::__construct($id, $empresaId);

        // Cargamos la cabecera una sola vez (nivel + filtros).
        $this->cabeza = InfBalance::with(['nit'])->find($id);
        $this->nivel  = $this->cabeza?->nivel;
    }

    protected function title(): string
    {
        $title = 'BALANCE GENERAL';
        if ($this->cabeza->tipo == 1) $title = 'BALANCE DE PRUEBAS';
        if ($this->cabeza->tipo == 2) $title = 'BALANCE DE TERCEROS';
        return $title;
    }

    /** 4 base + 1 línea de filtros = encabezado de tabla en fila 6. */
    protected function headerOffset(): int
    {
        return 5;
    }

    protected function columns(): array
    {
        return [
            [
                'header' => 'Cuenta',
                'width'  => 20,
                'value'  => function ($r) {
                    // Legacy: si cuenta && auxiliar != 5 -> solo cuenta; si no -> "cuenta - nombre"
                    if ($r->cuenta && $r->auxiliar != 5) {
                        return $r->cuenta;
                    }
                    return trim($r->cuenta . ($r->nombre_cuenta ? ' - ' . $r->nombre_cuenta : ''));
                },
            ],
            [
                'header' => 'Nombre Cuenta',
                'width'  => 35,
                'value'  => function ($r) {
                    // Legacy: solo pinta nombre_cuenta cuando cuenta && auxiliar != 5
                    if ($r->cuenta && $r->auxiliar != 5) {
                        return $r->nombre_cuenta;
                    }
                    return '';
                },
            ],
            ['header' => 'Saldo anterior', 'width' => 20, 'key' => 'saldo_anterior', 'type' => 'money'],
            ['header' => 'Debito',         'width' => 20, 'key' => 'debito',         'type' => 'money'],
            ['header' => 'Credito',        'width' => 20, 'key' => 'credito',        'type' => 'money'],
            ['header' => 'Saldo final',    'width' => 20, 'key' => 'saldo_final',    'type' => 'money'],
        ];
    }

    protected function baseQuery(): Builder
    {
        return InfBalanceDetalle::where('id_balance', $this->id)->orderBy('id');
    }

    /**
     * Traduce los @if del blade a una clave de styles().
     * ORDEN EXACTO del blade (importa porque hay elseif en cascada).
     */
    protected function rowStyle($row): ?string
    {
        // 1) TOTALES
        if ($row->cuenta === 'TOTALES') {
            return 'total-final';
        }

        // 2) Filas con auxiliar (detalle)
        if ($row->auxiliar) {
            return 'auxiliar';
        }

        // 3) Filas con balance (subcuenta con movimiento)
        if ($row->balance) {
            return 'balance';
        }

        // 4) Por longitud de la cuenta
        $len = strlen((string) $row->cuenta);

        if ($len === 1) {
            return 'nivel-1';
        }

        if ($len === 2) {
            return $this->nivel == 1 ? 'blanco' : 'nivel-2';
        }

        if ($len === 4) {
            return $this->nivel == 2 ? 'blanco' : 'nivel-4';
        }

        if ($len === 6) {
            return 'nivel-6';
        }

        // 5) Resto sin auxiliar
        if (!$row->auxiliar) {
            return 'nivel-resto';
        }

        return null;
    }

    protected function styles(): array
    {
        return [
            'total-final'  => ['fill' => '000000', 'color' => 'FFFFFF', 'bold' => true],
            'auxiliar'     => ['fill' => 'ECF6FA', 'color' => '000000', 'bold' => false],
            'balance'      => ['fill' => 'FFFFFF', 'color' => '000000', 'bold' => false],
            'blanco'       => ['fill' => 'FFFFFF', 'color' => '000000', 'bold' => false],
            'nivel-1'      => ['fill' => '212329', 'color' => 'FFFFFF', 'bold' => true],
            'nivel-2'      => ['fill' => '37393E', 'color' => 'FFFFFF', 'bold' => true],
            'nivel-4'      => ['fill' => '33849E', 'color' => 'FFFFFF', 'bold' => true],
            'nivel-6'      => ['fill' => '9BD8E9', 'color' => '000000', 'bold' => true],
            'nivel-resto'  => ['fill' => 'E8E9E9', 'color' => '000000', 'bold' => true],
        ];
    }

    /**
     * Filtros del balance: solo Fecha, Cuenta y Nit (los 3 que tienen info
     * en la cabecera). Se muestra una sola línea compacta, igual que Auxiliar.
     */
    protected function filters(): array
    {
        if (!$this->cabeza) {
            return [];
        }

        // --- Fecha ---
        $fecha = sprintf(
            'Fecha: %s al %s',
            $this->cabeza->fecha_desde ?? 'No especificado',
            $this->cabeza->fecha_hasta ?? 'No especificado'
        );

        // --- Cuenta (rango cuenta_desde / cuenta_hasta) ---
        $cuenta = 'Cuentas: Todas';
        if ($this->cabeza->cuenta_desde || $this->cabeza->cuenta_hasta) {
            $cuenta = sprintf(
                'Cuentas: %s al %s',
                $this->cabeza->cuenta_desde ?: 'Inicio',
                $this->cabeza->cuenta_hasta ?: 'Fin'
            );
        }

        // --- Nit ---
        $nit = 'Nit: Todos';
        if ($this->cabeza->nit) {
            $num = $this->cabeza->nit->numero_documento ?? '';
            $nom = $this->cabeza->nit->nombre_completo ?? $this->cabeza->nit->nombre ?? '';
            $nit = 'Nit: ' . trim($num . ($nom ? ' - ' . $nom : ''));
        }

        return ["FILTROS APLICADOS: {$fecha} | {$cuenta} | {$nit}"];
    }
}