<?php

namespace App\Exports;

use App\Exports\Support\ReportExport;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Informes\InfCartera;
use App\Models\Informes\InfCarteraDetalle;
use App\Models\Sistema\Nits;
use App\Models\Sistema\PlanCuentas;

/**
 * Export del informe CARTERA (modo normal, NO por edades).
 *
 * 8 columnas según blade excel/cartera/cartera.blade.php.
 * 3 reglas de color según nivel (1, 0, resto).
 */
class CarteraExport extends ReportExport
{
    protected ?InfCartera $cabeza = null;

    public function __construct(int $id, int $empresaId)
    {
        parent::__construct($id, $empresaId);
        $this->cabeza = InfCartera::find($id);
    }

    protected function title(): string
    {
        $tipo = $this->carteraTipoLabel();
        return $tipo ? "CARTERA - {$tipo}" : 'CARTERA';
    }

    /**
     * Detecta "CUENTAS POR COBRAR" vs "CUENTAS POR PAGAR".
     * Regla: por prefijo de la cuenta (13 = cobrar, 22 = pagar).
     * Si mañana tienes un campo tipo_cartera, cambias SOLO este método.
     */
    protected function carteraTipoLabel(): ?string
    {
        $idCuenta = $this->cabeza->id_cuenta ?? null;
        if (!$idCuenta) return null;

        $pc = PlanCuentas::find($idCuenta);
        if (!$pc) return null;

        $cuenta = (string) ($pc->cuenta ?? '');
        if (str_starts_with($cuenta, '13')) return 'CUENTAS POR COBRAR';
        if (str_starts_with($cuenta, '22')) return 'CUENTAS POR PAGAR';

        return null;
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
                    $agrupaPorCuenta = ($this->cabeza->agrupar_cartera ?? null) === 'id_cuenta';
                    if ($agrupaPorCuenta) {
                        return $r->nivel == 1 ? $r->cuenta : $r->numero_documento;
                    }
                    return $r->nivel == 2 ? $r->cuenta : $r->numero_documento;
                },
            ],
            [
                'header' => 'Nit',
                'width'  => 35,
                'value'  => function ($r) {
                    $agrupaPorCuenta = ($this->cabeza->agrupar_cartera ?? null) === 'id_cuenta';
                    if ($agrupaPorCuenta) {
                        return $r->nivel == 1 ? $r->nombre_cuenta : $r->nombre_nit;
                    }
                    return $r->nivel == 2 ? $r->nombre_cuenta : $r->nombre_nit;
                },
            ],
            [
                'header' => 'Zona',
                'width'  => 17,
                'value'  => function ($r) {
                    $partes = explode('-', (string) $r->apartamento_nit);
                    return $partes[1] ?? '';
                },
            ],
            [
                'header' => 'Ubicación',
                'width'  => 17,
                'value'  => function ($r) {
                    $partes = explode('-', (string) $r->apartamento_nit);
                    return $partes[0] ?? '';
                },
            ],
            ['header' => 'Saldo anterior', 'width' => 20, 'key' => 'saldo_anterior', 'type' => 'money'],
            ['header' => 'Total factura',  'width' => 20, 'key' => 'total_facturas',  'type' => 'money'],
            ['header' => 'Total abono',    'width' => 20, 'key' => 'total_abono',     'type' => 'money'],
            ['header' => 'Saldo final',    'width' => 20, 'key' => 'saldo',           'type' => 'money'],
        ];
    }

    protected function baseQuery(): Builder
    {
        return InfCarteraDetalle::where('id_cartera', $this->id)->orderBy('id');
    }

    /** 3 reglas de color del blade cartera.blade.php. */
    protected function rowStyle($row): ?string
    {
        if ($row->nivel == 1) return 'nivel-1';
        if ($row->nivel == 0) return 'nivel-0';
        return 'normal';
    }

    protected function styles(): array
    {
        return [
            'nivel-1' => ['fill' => 'B3DBED', 'color' => '000000', 'bold' => true],
            'nivel-0' => ['fill' => '1C4587', 'color' => 'FFFFFF', 'bold' => true],
            'normal'  => ['fill' => 'FFFFFF', 'color' => '000000', 'bold' => false],
        ];
    }

    /** Filtros: Fecha + Cuenta + Nit (igual que Balance). */
    protected function filters(): array
    {
        if (!$this->cabeza) return [];

        $fecha = sprintf(
            'Fecha: %s al %s',
            $this->cabeza->fecha_desde ?? 'No especificado',
            $this->cabeza->fecha_hasta ?? 'No especificado'
        );

        $cuenta = 'Cuenta: Todas';
        if ($this->cabeza->id_cuenta) {
            $pc = PlanCuentas::find($this->cabeza->id_cuenta);
            if ($pc) {
                $nom = $pc->nombre ?? $pc->nombre_cuenta ?? '';
                $cuenta = 'Cuenta: ' . trim($pc->cuenta . ($nom ? ' - ' . $nom : ''));
            }
        }

        $nit = 'Nit: Todos';
        if ($this->cabeza->id_nit) {
            $n = Nits::find($this->cabeza->id_nit);
            if ($n) {
                $num = $n->numero_documento ?? '';
                $nom = $n->nombre_completo ?? $n->nombre ?? '';
                $nit = 'Nit: ' . trim($num . ($nom ? ' - ' . $nom : ''));
            }
        }

        return ["FILTROS APLICADOS: {$fecha} | {$cuenta} | {$nit}"];
    }
}