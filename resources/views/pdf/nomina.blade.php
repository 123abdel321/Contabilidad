<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 26px 30px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 9.5px; color: #1f2937; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: middle; }
    .r { text-align: right; } .c { text-align: center; }
    .muted { color: #6b7280; }

    /* ===== CABECERA ===== */
    .top td { padding: 0 0 12px; }
    .top-emp { font-size: 13px; font-weight: bold; color: #14213d; }
    .top-nit { font-size: 8.5px; color: #6b7280; line-height: 1.5; margin-top: 2px; }
    .top-title { font-size: 17px; font-weight: bold; color: #14213d; }
    .top-per { font-size: 9px; color: #6b7280; margin-top: 3px; }
    .rule { height: 2px; background: #14213d; }

    /* ===== EMPLEADO Y PERIODO ===== */
    .info td { vertical-align: top; }
    .avatar-img { width: 50px; height: 50px; border: 1px solid #d1d5db; border-radius: 4px; }
    .avatar-ini { width: 50px; height: 50px; line-height: 50px; background: #f3f4f6; border: 1px solid #d1d5db;
                  border-radius: 4px; color: #14213d; font-size: 17px; font-weight: bold; text-align: center; }
    .label { font-size: 8px; color: #6b7280; }
    .emp-name { font-size: 13px; font-weight: bold; color: #111827; margin: 2px 0 3px; }
    .emp-meta { font-size: 8.5px; color: #6b7280; line-height: 1.5; }
    .rows td { padding: 4px 0; border-bottom: 1px solid #e5e7eb; }
    .rows .l { color: #6b7280; }
    .rows .v { font-weight: bold; text-align: right; }

    /* ===== RESUMEN ===== */
    .kpis { border: 1px solid #d1d5db; }
    .kpis td { width: 33.33%; padding: 9px 12px; border-right: 1px solid #d1d5db; vertical-align: top; }
    .kpis td.neto { background: #14213d; border-right: 0; }
    .kpi-v { font-size: 14px; font-weight: bold; color: #111827; margin-top: 3px; }
    .kpi-s { font-size: 8px; color: #6b7280; margin-top: 1px; }
    .neto .label { color: #cbd5e1; }
    .neto .kpi-v { color: #ffffff; }

    /* ===== DETALLE ===== */
    .detalle th { font-size: 8.5px; color: #14213d; font-weight: bold; padding: 6px 8px; border-bottom: 1.5px solid #14213d; }
    .detalle td { padding: 6px 8px; border-bottom: 1px solid #e5e7eb; }
    .sec td { background: #f3f4f6; font-weight: bold; color: #14213d; padding: 5px 8px; }
    .sub td { font-weight: bold; border-bottom: 1px solid #9ca3af; }
    .obs { font-size: 8px; color: #6b7280; margin-top: 2px; }

    /* ===== NOTAS Y TOTALES ===== */
    .nota { border: 1px solid #e5e7eb; padding: 9px 11px; font-size: 8.5px; line-height: 1.6; color: #4b5563; }
    .nota b { color: #14213d; }
    .sum td { padding: 5px 8px; border-bottom: 1px solid #e5e7eb; }
    .sum tr.neto td { border-top: 1.5px solid #14213d; border-bottom: 1.5px solid #14213d;
                      color: #14213d; font-size: 12px; font-weight: bold; padding: 8px; }

    .firma { border-top: 1px solid #9ca3af; text-align: center; padding-top: 5px; font-size: 8.5px; color: #4b5563; }
    .foot { border-top: 1px solid #e5e7eb; padding-top: 7px; font-size: 7.5px; color: #9ca3af; text-align: center; }

    /* ===== INTERMEDIO: color con sobriedad ===== */
    .top { background: #1e2a5e; border-radius: 12px 12px 0 0; }
    .top td { padding: 15px 16px; }
    .logo-box { background: #ffffff; border-radius: 8px; padding: 6px; text-align: center; }
    .top-emp { color: #ffffff; }
    .top-nit, .top-per { color: #c7d2fe; }
    .top-title { color: #ffffff; font-size: 18px; }
    .rule { height: 4px; background: #4f5fd6; }

    .emp-card { background: #f4f6fc; border-left: 4px solid #4f5fd6; }
    .emp-card td { padding: 10px; vertical-align: top; }
    .avatar-img { border: 2px solid #c7d2fe; border-radius: 9px; }
    .avatar-ini { background: #e0e5fb; border: 0; border-radius: 9px; color: #1e2a5e; }
    .emp-name { color: #1e2a5e; font-size: 14px; }
    .pill { display: inline-block; padding: 3px 11px; border-radius: 10px; font-size: 8.5px; font-weight: bold; }
    .pill-pend { background: #fef3c7; color: #92400e; }
    .pill-caus { background: #e0e5fb; color: #3342a8; }
    .pill-pag  { background: #dcfce7; color: #166534; }

    .kpis { border: 0; border-collapse: separate; border-spacing: 6px 0; }
    .kpis td { border: 1px solid #c7d2fe; border-radius: 9px; background: #f4f6fc; }
    .kpis td.in  { border-top: 3px solid #2f855a; }
    .kpis td.out { border-top: 3px solid #b4534b; }
    .kpis td.neto { background: #1e2a5e; border: 1px solid #1e2a5e; }
    .in .kpi-v { color: #276749; }
    .out .kpi-v { color: #9b3d36; }
    .kpis td.neto .kpi-v { color: #ffffff; font-size: 16px; }

    .detalle th { background: #3b4cb8; color: #ffffff; border-bottom: 0; }
    .sec td { background: #e8ebfa; color: #1e2a5e; border-left: 2px solid #4f5fd6; }
    .sub td { background: #f4f6fc; border-bottom: 1px solid #a5b4e8; }

    .nota { background: #f4f6fc; border: 0; border-left: 4px solid #4f5fd6; }
    .sum { border: 1px solid #c7d2fe; }
    .sum tr.neto td { background: #1e2a5e; color: #ffffff; border: 0; }
</style>
</head>
@php
    $m = fn ($v) => number_format((float) $v, 2, ',', '.');

    // Solo muestra la observación si aporta algo distinto al nombre del concepto
    $obs = function ($f) {
        $concepto = preg_replace('/^\s*\d+\s*-\s*/', '', (string) $f['concepto']);
        $texto    = trim((string) $f['observacion']);

        return mb_strtoupper($texto) === mb_strtoupper(trim($concepto)) ? '' : $texto;
    };
@endphp
<body>

{{-- ============ CABECERA ============ --}}
<table class="top">
    <tr>
        @if ($empresa->logo)
            <td style="width:110px;">
                <div class="logo-box"><img src="{{ $bucket . ltrim($empresa->logo, '/') }}" style="max-height:46px; max-width:100px;"></div>
            </td>
        @endif
        <td>
            <div class="top-emp">{{ $empresa->razon_social }}</div>
            <div class="top-nit">
                NIT {{ $empresa->nit }}{{ $empresa->dv ? '-' . $empresa->dv : '' }}
                @if($empresa->telefono)<br>Tel: {{ $empresa->telefono }}@endif
                @if($empresa->email)<br>{{ $empresa->email }}@endif
            </div>
        </td>
        <td class="r" style="width:230px;">
            <div class="top-title">Comprobante de nómina</div>
            <div class="top-per">{{ $periodo['inicio'] }} al {{ $periodo['fin'] }}</div>
        </td>
    </tr>
</table>
<div class="rule"></div>

{{-- ============ EMPLEADO Y PERIODO ============ --}}
<table class="info" style="margin-top:12px;">
    <tr>
        <td style="width:58%; padding-right:12px;">
            <table class="emp-card">
                <tr>

        <td style="width:54px;">
            @if ($empleado['foto'])
                <img src="{{ $empleado['foto'] }}" class="avatar-img">
            @else
                <div class="avatar-ini">{{ $empleado['iniciales'] }}</div>
            @endif
        </td>
        <td>
            <div class="label">Empleado</div>
            <div class="emp-name">{{ $empleado['nombre'] }}</div>
            <div class="emp-meta">
                {{ $empleado['documento'] }}
                @if($empleado['email'])<br>{{ $empleado['email'] }}@endif
                @if($empleado['telefono'])<br>{{ $empleado['telefono'] }}@endif
            </div>
        </td>
                </tr>
            </table>
        </td>
        <td style="width:42%;">
            <table class="rows">
                @if($periodo['estado'])
                    <tr>
                        <td class="l">Estado</td>
                        <td class="v">
                            <span class="pill {{ ['Pagado' => 'pill-pag', 'Causado' => 'pill-caus'][$periodo['estado']] ?? 'pill-pend' }}">{{ $periodo['estado'] }}</span>
                        </td>
                    </tr>
                @endif
                <tr>
                    <td class="l">Salario base</td>
                    <td class="v">{{ $contrato['salario'] ? '$' . $m($contrato['salario']) : '—' }}</td>
                </tr>
                <tr>
                    <td class="l">Inicio de contrato</td>
                    <td class="v">{{ $contrato['inicio'] ?: '—' }}</td>
                </tr>
            </table>
        </td>
    </tr>
</table>

{{-- ============ RESUMEN ============ --}}
<table class="kpis" style="margin:14px 0;">
    <tr>
        <td class="in">
            <div class="label">Devengado</div>
            <div class="kpi-v">${{ $m($totales['devengado']) }}</div>
        </td>
        <td class="out">
            <div class="label">Deducciones</div>
            <div class="kpi-v">${{ $m($totales['deduccion']) }}</div>
            <div class="kpi-s">{{ $totales['pct_ded'] }}% del devengado</div>
        </td>
        <td class="neto">
            <div class="label">Neto a pagar</div>
            <div class="kpi-v">${{ $m($totales['neto']) }}</div>
        </td>
    </tr>
</table>

{{-- ============ DETALLE ============ --}}
<table class="detalle">
    <thead>
        <tr>
            <th style="width:58%; text-align:left;">Concepto</th>
            <th style="width:12%;" class="c">Cantidad</th>
            <th style="width:8%;" class="c">%</th>
            <th style="width:22%;" class="r">Valor</th>
        </tr>
    </thead>
    <tbody>
        @if(count($devengados))
            <tr class="sec"><td colspan="4">Devengados</td></tr>
            @foreach($devengados as $f)
                <tr>
                    <td>
                        {{ $f['concepto'] }}
                        @if($obs($f))<div class="obs">{{ $obs($f) }}</div>@endif
                    </td>
                    <td class="c">{{ $f['cantidad'] }}</td>
                    <td class="c">{{ $f['porcentaje'] }}</td>
                    <td class="r">${{ $m($f['valor']) }}</td>
                </tr>
            @endforeach
            <tr class="sub">
                <td colspan="3" class="r">Subtotal devengados</td>
                <td class="r">${{ $m($totales['devengado']) }}</td>
            </tr>
        @endif

        @if(count($deducciones))
            <tr class="sec"><td colspan="4">Deducciones</td></tr>
            @foreach($deducciones as $f)
                <tr>
                    <td>
                        {{ $f['concepto'] }}
                        @if($obs($f))<div class="obs">{{ $obs($f) }}</div>@endif
                    </td>
                    <td class="c">{{ $f['cantidad'] }}</td>
                    <td class="c">{{ $f['porcentaje'] }}</td>
                    <td class="r">-${{ $m($f['valor']) }}</td>
                </tr>
            @endforeach
            <tr class="sub">
                <td colspan="3" class="r">Subtotal deducciones</td>
                <td class="r">-${{ $m($totales['deduccion']) }}</td>
            </tr>
        @endif
    </tbody>
</table>

{{-- ============ NOTAS Y TOTALES ============ --}}
<table style="margin-top:14px;">
    <tr>
        <td style="width:55%; vertical-align:top; padding-right:14px;">
            <div class="nota">
                <b>Notas</b><br>
                {!! nl2br(e($observacion)) !!}
            </div>
        </td>
        <td style="width:45%; vertical-align:top;">
            <table class="sum">
                <tr><td>Total devengado</td><td class="r">${{ $m($totales['devengado']) }}</td></tr>
                <tr><td>Total deducciones</td><td class="r">-${{ $m($totales['deduccion']) }}</td></tr>
                <tr class="neto"><td>Neto a pagar</td><td class="r">${{ $m($totales['neto']) }}</td></tr>
            </table>
        </td>
    </tr>
</table>

{{-- ============ FIRMAS ============ --}}
<table style="margin-top:44px;">
    <tr>
        <td style="width:6%;"></td>
        <td class="firma" style="width:39%;">Firma del empleado</td>
        <td style="width:10%;"></td>
        <td class="firma" style="width:39%;">Firma del empleador</td>
        <td style="width:6%;"></td>
    </tr>
</table>

{{-- ============ QR ============ --}}
@if(!empty($qr_erp))
    <table style="margin-top:16px;">
        <tr>
            <td style="width:76px;">
                <img src="{{ $qr_erp }}" style="width:66px; height:66px;">
            </td>
            <td class="muted" style="font-size:8px;">
                Escanea el código para validar este comprobante en Portafolio ERP.
            </td>
        </tr>
    </table>
@endif

{{-- ============ PIE ============ --}}
<div class="foot" style="margin-top:12px;">
    {{ $empresa->razon_social }} · NIT {{ $empresa->nit }} · Generado {{ $fecha_pdf }}
</div>

</body>
</html>