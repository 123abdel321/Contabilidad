<?php

namespace App\Exports;

use App\Exports\Support\ReportExport;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Sistema\Nits;
use App\Models\Informes\InfResumenComprobante;
use App\Models\Informes\InfResumenComprobanteDetalle;

/**
 * Export del informe RESUMEN COMPROBANTE.
 *
 * 12 columnas según blade excel/comprobante/comprobante.blade.php.
 * 5 reglas de color según nivel (4, 3, 2, 1, resto).
 */
class ResumenComprobanteExport extends ReportExport
{
    protected ?InfResumenComprobante $cabeza = null;

    public function __construct(int $id, int $empresaId)
    {
        parent::__construct($id, $empresaId);
        $this->cabeza = InfResumenComprobante::find($id);
    }

    protected function title(): string
    {
        return 'Resumen comprobante';
    }

    /** 4 base + 1 línea de filtros = encabezado de tabla en fila 6. */
    protected function headerOffset(): int
    {
        return 5;
    }

    protected function columns(): array
    {
        return [
            ['header' => 'Cuenta',         'width' => 18, 'key' => 'cuenta'],
            ['header' => 'Nombre Cuenta',  'width' => 25, 'key' => 'nombre_cuenta'],
            ['header' => 'Documento',      'width' => 25, 'key' => 'numero_documento'],
            [
                'header' => 'Nit',
                'width'  => 35,
                'value'  => fn($r) => $r->nombre_nit ?: $r->razon_social,
            ],
            ['header' => 'Ubicación',      'width' => 20, 'key' => 'apartamento_nit'],
            ['header' => 'Documento',      'width' => 20, 'key' => 'consecutivo'],
            ['header' => 'Fecha',          'width' => 20, 'key' => 'fecha_manual',   'type' => 'date'],
            ['header' => 'Débito',         'width' => 18, 'key' => 'debito',         'type' => 'money'],
            ['header' => 'Crédito',        'width' => 18, 'key' => 'credito',        'type' => 'money'],
            ['header' => 'Diferencia',     'width' => 18, 'key' => 'diferencia',     'type' => 'money'],
            ['header' => 'Concepto',       'width' => 25, 'key' => 'concepto'],
            ['header' => 'Registros',      'width' => 18, 'key' => 'registros'],
        ];
    }

    protected function baseQuery(): Builder
    {
        return InfResumenComprobanteDetalle::where('id_resumen_comprobante', $this->id)->orderBy('id');
    }

    /** 5 reglas de color del blade comprobante.blade.php. */
    protected function rowStyle($row): ?string
    {
        return match ((int) $row->nivel) {
            4       => 'nivel-4',
            3       => 'nivel-3',
            2       => 'nivel-2',
            1       => 'nivel-1',
            default => 'normal',
        };
    }

    protected function styles(): array
    {
        return [
            'nivel-4' => ['fill' => '1C4587', 'color' => 'FFFFFF', 'bold' => true],
            'nivel-3' => ['fill' => '79BFDF', 'color' => '000000', 'bold' => true],
            'nivel-2' => ['fill' => 'B3DBED', 'color' => '000000', 'bold' => true],
            'nivel-1' => ['fill' => 'D9EDF6', 'color' => '000000', 'bold' => true],
            'normal'  => ['fill' => 'FFFFFF', 'color' => '000000', 'bold' => false],
        ];
    }

    /** Filtros: Fecha + Nit (los que el legacy mostraba). */
    protected function filters(): array
    {
        if (!$this->cabeza) {
            return [];
        }

        $fecha = null;
        if ($this->cabeza->fecha_desde || $this->cabeza->fecha_hasta) {
            $fecha = sprintf(
                'Fecha: %s al %s',
                $this->cabeza->fecha_desde ?? 'No especificado',
                $this->cabeza->fecha_hasta ?? 'No especificado'
            );
        }

        $nit = null;
        if ($this->cabeza->id_nit) {
            $n = Nits::find($this->cabeza->id_nit);
            if ($n) {
                $num = $n->numero_documento ?? '';
                $nom = $n->nombre_completo ?? $n->nombre ?? '';
                $nit = 'Nit: ' . trim($num . ($nom ? ' - ' . $nom : ''));
            }
        }

        $partes = array_filter([$fecha, $nit]);
        if (empty($partes)) {
            return [];
        }

        return ['FILTROS APLICADOS: ' . implode(' | ', $partes)];
    }
}