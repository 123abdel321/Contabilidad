<?php

namespace App\Exports;

use App\Exports\Support\ReportExport;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Informes\InfAuxiliar;
use App\Models\Informes\InfAuxiliarDetalle;

class AuxiliarExport extends ReportExport
{
    protected InfAuxiliar $cabeza;

    public function __construct(int $id, int $empresaId)
    {
        parent::__construct($id, $empresaId);
        $this->cabeza = InfAuxiliar::with(['nit', 'cuenta'])->findOrFail($id);
    }

    protected function title(): string { return 'AUXILIAR'; }

    /** Mantiene el encabezado de tabla en fila 7 (legacy). */
    protected function headerOffset(): int { return 6; }

    protected function columns(): array
    {
        return [
            ['header' => 'Cuenta',         'width' => 35, 'value' => function ($r) {
                $t = $r->cuenta;
                if ($r->nombre_cuenta && $r->cuenta !== 'TOTALES') $t .= ' - ' . $r->nombre_cuenta;
                return $t;
            }],
            ['header' => 'Nit',            'width' => 35, 'value' => function ($r) {
                if (!$r->numero_documento) return '';
                $n = $r->razon_social ?: $r->nombre_nit;
                return trim($r->numero_documento . ($n ? ' - ' . $n : ''));
            }],
            ['header' => 'Centro Costos',  'width' => 25, 'key' => 'codigo_cecos'],
            ['header' => 'Doc. Ref.',      'width' => 18, 'key' => 'documento_referencia'],
            ['header' => 'Saldo Anterior', 'width' => 20, 'key' => 'saldo_anterior', 'type' => 'money'],
            ['header' => 'Débito',         'width' => 20, 'key' => 'debito',         'type' => 'money'],
            ['header' => 'Crédito',        'width' => 20, 'key' => 'credito',        'type' => 'money'],
            ['header' => 'Saldo Final',    'width' => 20, 'key' => 'saldo_final',    'type' => 'money'],
            ['header' => 'Comprobante',    'width' => 25, 'key' => 'codigo_comprobante'],
            ['header' => 'Consecutivo',    'width' => 18, 'key' => 'consecutivo'],
            ['header' => 'Fecha',          'width' => 18, 'key' => 'fecha_manual',   'type' => 'date'],
            ['header' => 'Concepto',       'width' => 35, 'key' => 'concepto'],
        ];
    }

    protected function baseQuery(): Builder
    {
        return InfAuxiliarDetalle::where('id_auxiliar', $this->id)->orderBy('id');
    }

    protected function rowStyle($row): ?string
    {
        // --- Override de alerta PRIMERO (igual que el rowCallback) ---
        if ($row->detalle_group === 'nits') {
            $dos = substr((string) $row->cuenta, 0, 2);
            if ($dos !== '11') {
                $s = (int) $row->saldo_final;
                if ($row->naturaleza_cuenta == 0 && $s < 0) return 'saldo-alerta-natur-0';
                if ($row->naturaleza_cuenta == 1 && $s > 0) return 'saldo-alerta-natur-1';
            }
        }

        // --- Si es auxiliar, sin color (igual que el rowCallback) ---
        if ($row->auxiliar) {
            return null;
        }

        // --- Grupos de nits ---
        if ($row->detalle_group === 'nits-totales') return 'grupo-totales';
        if ($row->detalle_group === 'nits')         return 'grupo-nits';

        // --- TOTALES ---
        if ($row->cuenta === 'TOTALES') return 'total-final';

        // --- Por longitud de la cuenta ---
        $len = strlen((string) $row->cuenta);
        $key = match ($len) {
            1       => 'nivel-0',
            2       => 'nivel-1',
            4       => 'nivel-4',
            6       => 'nivel-6',
            default => $len > 6 ? 'nivel-8' : null,
        };

        return $key ?? 'saldo-normal';
    }

    protected function styles(): array
    {
        return [
            // Alertas (rojo con alpha → aproximado a sólido)
            'saldo-alerta-natur-0' => ['fill' => 'FF4D4D', 'color' => 'FFFFFF', 'bold' => true],
            'saldo-alerta-natur-1' => ['fill' => 'FF6363', 'color' => 'FFFFFF', 'bold' => true],

            // Grupos de nits
            'grupo-totales' => ['fill' => 'C4E9F2', 'color' => '000000', 'bold' => true],  // #9bd8e98a
            'grupo-nits'    => ['fill' => 'D9D9D9', 'color' => '000000', 'bold' => false], // #8080803b, font-weight 500

            // TOTALES
            'total-final'   => ['fill' => '000000', 'color' => 'FFFFFF', 'bold' => true],

            // Niveles por longitud de cuenta
            'nivel-0'       => ['fill' => '212329', 'color' => 'FFFFFF', 'bold' => true],   // #212329
            'nivel-1'       => ['fill' => '4D4F54', 'color' => 'FFFFFF', 'bold' => true],   // #212329cc
            'nivel-4'       => ['fill' => '33849E', 'color' => 'FFFFFF', 'bold' => false],  // #33849e, font-weight 600
            'nivel-6'       => ['fill' => '8DC3D6', 'color' => '000000', 'bold' => false],  // #1797c16e
            'nivel-8'       => ['fill' => '9BD8E9', 'color' => '000000', 'bold' => false],  // #9bd8e9ff

            // Default
            'saldo-normal'  => ['fill' => 'FFFFFF', 'color' => '000000', 'bold' => false],
        ];
    }

    protected function filters(): array
    {
        $fecha = sprintf('Fecha: %s al %s',
            $this->cabeza->fecha_desde ?? 'No especificado',
            $this->cabeza->fecha_hasta ?? 'No especificado');

        $nit = 'Nit: Todos';
        if ($this->cabeza->nit) {
            $num = $this->cabeza->nit->numero_documento ?? '';
            $nom = $this->cabeza->nit->nombre_completo ?? $this->cabeza->nit->nombre ?? '';
            $nit = 'Nit: ' . trim($num . ($nom ? ' - ' . $nom : ''));
        }

        $cuenta = 'Cuenta: Todas';
        if ($this->cabeza->cuenta) {
            $cod = $this->cabeza->cuenta->cuenta ?? '';
            $nom = $this->cabeza->cuenta->nombre ?? $this->cabeza->cuenta->nombre_cuenta ?? '';
            $cuenta = 'Cuenta: ' . trim($cod . ($nom ? ' - ' . $nom : ''));
        }

        return ["FILTROS APLICADOS: {$fecha} | {$nit} | {$cuenta}"];
    }
}