<?php

namespace App\Exports;

use App\Exports\Support\ReportExport;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Sistema\Nits;
use App\Models\Informes\InfDocumentosGenerales;
use App\Models\Informes\InfDocumentosGeneralesDetalle;

/**
 * Export del informe DOCUMENTOS GENERALES.
 *
 * 17 columnas según blade excel/documento/documento.blade.php.
 * 5 reglas de color según nivel (99, 1, 2, 3, 4, resto).
 */
class DocumentoGeneralExport extends ReportExport
{
    protected ?InfDocumentosGenerales $cabeza = null;

    public function __construct(int $id, int $empresaId)
    {
        parent::__construct($id, $empresaId);
        $this->cabeza = InfDocumentosGenerales::find($id);
    }

    protected function title(): string
    {
        return 'Documentos generales';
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
                'width'  => 18,
                'value'  => function ($r) {
                    if ($r->nivel == '99') return 'TOTALES';
                    return $r->id_cuenta ? $r->cuenta : '';
                },
            ],
            [
                'header' => 'Nombre Cuenta',
                'width'  => 25,
                'value'  => fn($r) => $r->id_cuenta ? $r->nombre_cuenta : '',
            ],
            ['header' => 'Documento',      'width' => 25, 'key' => 'numero_documento'],
            [
                'header' => 'Nit',
                'width'  => 35,
                'value'  => fn($r) => $r->nombre_nit ?: $r->razon_social,
            ],
            ['header' => 'Ubicación',      'width' => 20, 'key' => 'apartamento_nit'],
            [
                'header' => 'Comprobante',
                'width'  => 20,
                'value'  => fn($r) => $r->codigo_comprobante
                    ? trim($r->codigo_comprobante . ' - ' . $r->nombre_comprobante)
                    : '',
            ],
            ['header' => 'Consecutivo',    'width' => 20, 'key' => 'consecutivo'],
            [
                'header' => 'Centro Costos',
                'width'  => 20,
                'value'  => fn($r) => $r->codigo_cecos
                    ? trim($r->codigo_cecos . ' - ' . $r->nombre_cecos)
                    : '',
            ],
            ['header' => 'Factura',        'width' => 20, 'key' => 'documento_referencia'],
            ['header' => 'Débito',         'width' => 18, 'key' => 'debito',           'type' => 'money'],
            ['header' => 'Crédito',        'width' => 18, 'key' => 'credito',          'type' => 'money'],
            ['header' => 'Diferencia',     'width' => 18, 'key' => 'diferencia',       'type' => 'money'],
            ['header' => 'Fecha',          'width' => 18, 'key' => 'fecha_manual',     'type' => 'date'],
            ['header' => 'Concepto',       'width' => 18, 'key' => 'concepto'],
            ['header' => 'Base',           'width' => 18, 'key' => 'base_cuenta',      'type' => 'money'],
            ['header' => 'Porcentaje',     'width' => 18, 'key' => 'porcentaje_cuenta'],
            ['header' => 'Registros',      'width' => 18, 'key' => 'total_columnas'],
        ];
    }

    protected function baseQuery(): Builder
    {
        return InfDocumentosGeneralesDetalle::where('id_documentos_generales', $this->id)->orderBy('id');
    }

    /** 5 reglas de color del blade documento.blade.php. */
    protected function rowStyle($row): ?string
    {
        return match ((int) $row->nivel) {
            99      => 'total',
            1       => 'nivel-1',
            2       => 'nivel-2',
            3       => 'nivel-3',
            4       => 'nivel-4',
            default => 'normal',
        };
    }

    protected function styles(): array
    {
        return [
            'total'    => ['fill' => '1C4587', 'color' => 'FFFFFF', 'bold' => true],
            'nivel-1'  => ['fill' => '9FD1E8', 'color' => '000000', 'bold' => true],
            'nivel-2'  => ['fill' => 'BCDFEF', 'color' => '000000', 'bold' => true],
            'nivel-3'  => ['fill' => 'D9EDF6', 'color' => '000000', 'bold' => true],
            'nivel-4'  => ['fill' => 'F5FAFD', 'color' => '000000', 'bold' => true],
            'normal'   => ['fill' => 'FFFFFF', 'color' => '000000', 'bold' => false],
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