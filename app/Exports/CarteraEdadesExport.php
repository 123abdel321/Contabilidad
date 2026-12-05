<?php

namespace App\Exports;

use App\Exports\Support\ReportExport;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Informes\InfCartera;
use App\Models\Informes\InfCarteraDetalle;
use App\Models\Sistema\Nits;
use App\Models\Sistema\PlanCuentas;

/**
 * Export del informe CARTERA POR EDADES.
 *
 * 9 columnas según blade excel/cartera/edades.blade.php.
 * Mapeo de buckets LITERAL del blade (0-30 -> mora, etc.).
 * 3 reglas de color según nivel (1, 2, resto).
 */
class CarteraEdadesExport extends ReportExport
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
        $base = 'CARTERA POR EDADES';
        return $tipo ? "{$base} - {$tipo}" : $base;
    }

    /** Misma detección cobrar/pagar que CarteraExport. */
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
            ['header' => 'Documento',   'width' => 20, 'key' => 'numero_documento'],
            ['header' => 'Nombre',      'width' => 35, 'key' => 'nombre_nit'],
            ['header' => 'Ubicación',   'width' => 20, 'key' => 'apartamento_nit'],
            ['header' => 'Detalle',     'width' => 25, 'key' => 'nombre_cuenta'],
            // Mapeo LITERAL del blade celdas_edades:
            ['header' => 'De 0 a 30',   'width' => 20, 'key' => 'mora',           'type' => 'money'],
            ['header' => 'De 30 a 60',  'width' => 20, 'key' => 'saldo_anterior', 'type' => 'money'],
            ['header' => 'De 60 a 90',  'width' => 20, 'key' => 'total_abono',    'type' => 'money'],
            ['header' => 'Más de 90',   'width' => 20, 'key' => 'total_facturas', 'type' => 'money'],
            ['header' => 'Saldo final', 'width' => 20, 'key' => 'saldo',          'type' => 'money'],
        ];
    }

    protected function baseQuery(): Builder
    {
        return InfCarteraDetalle::where('id_cartera', $this->id)->orderBy('id');
    }

    /** 3 reglas de color del blade edades.blade.php. */
    protected function rowStyle($row): ?string
    {
        if ($row->nivel == 1) return 'nivel-1';
        if ($row->nivel == 2) return 'nivel-2';
        return 'normal';
    }

    protected function styles(): array
    {
        return [
            'nivel-1' => ['fill' => '33849E', 'color' => 'FFFFFF', 'bold' => true],
            'nivel-2' => ['fill' => '212329', 'color' => 'FFFFFF', 'bold' => true],
            'normal'  => ['fill' => 'FFFFFF', 'color' => '000000', 'bold' => false],
        ];
    }

    /** Mismos filtros que CarteraExport. */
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