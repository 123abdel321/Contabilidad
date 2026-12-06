<style>
    .ppto {
        --p-primary: #2563eb;
        --p-dark: #1e3a5f;
        --p-border: #e5e7eb;
        --p-muted: #6b7280;
        --p-text: #111827;
        --p-ok: #059669;
        --p-warn: #b45309;
        --p-bad: #dc2626;
        color: var(--p-text);
    }

    /* ---------- Encabezado ---------- */
    .ppto-header { display: flex; flex-wrap: wrap; gap: 16px; justify-content: space-between; align-items: flex-end; margin-bottom: 20px; }
    .ppto-title { margin: 0; font-weight: 700; }
    .ppto-sub { margin: 2px 0 0; color: var(--p-muted); font-size: 13px; }
    .ppto-filters { display: flex; align-items: flex-end; gap: 12px; }
    .ppto-field label { display: block; font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: var(--p-muted); margin-bottom: 4px; }
    .ppto-spinner { color: var(--p-primary); align-self: center; display: none; }

    .ppto-segment { display: inline-flex; background: #f3f4f6; border-radius: 8px; padding: 3px; }
    .ppto-segment button { border: 0; background: transparent; padding: 5px 16px; font-size: 13px; font-weight: 600; color: var(--p-muted); border-radius: 6px; cursor: pointer; transition: all .15s; }
    .ppto-segment button.active { background: #fff; color: var(--p-primary); box-shadow: 0 1px 3px rgba(0,0,0,.12); }

    /* ---------- Estado vacío ---------- */
    .ppto-empty { text-align: center; padding: 56px 16px; border: 2px dashed var(--p-border); border-radius: 14px; background: #fafafa; }
    .ppto-empty-icon { width: 56px; height: 56px; margin: 0 auto 12px; border-radius: 50%; background: #eff6ff; color: var(--p-primary); display: grid; place-items: center; font-size: 22px; }
    .ppto-empty p { color: var(--p-muted); font-size: 13px; max-width: 420px; margin: 4px auto 16px; }

    /* ---------- KPIs ---------- */
    .ppto-kpis { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; margin-bottom: 18px; }
    @media (max-width: 992px) { .ppto-kpis { grid-template-columns: repeat(2, 1fr); } }
    @media (max-width: 576px) { .ppto-kpis { grid-template-columns: 1fr; } }

    .kpi { background: #fff; border: 1px solid var(--p-border); border-radius: 12px; padding: 14px 16px; display: flex; flex-direction: column; gap: 4px; }
    .kpi-label { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: var(--p-muted); }
    .kpi-value, .kpi-input { font-size: 22px; font-weight: 700; font-variant-numeric: tabular-nums; line-height: 1.2; }
    .kpi-input { border: 1px dashed rgba(37,99,235,.35); background: rgba(37,99,235,.05); border-radius: 8px; padding: 2px 8px; margin: 0 -8px; width: calc(100% + 16px); color: var(--p-text); transition: all .15s; }
    .kpi-input:hover { border-color: var(--p-primary); }
    .kpi-input:focus { outline: 0; background: #fff; border: 1px solid var(--p-primary); box-shadow: 0 0 0 3px rgba(37,99,235,.15); }
    .kpi-hint { font-size: 12px; color: var(--p-muted); }
    .kpi-bar { height: 6px; background: #eef0f3; border-radius: 999px; overflow: hidden; margin: 4px 0 2px; }
    .kpi-bar span { display: block; height: 100%; width: 0; background: var(--p-primary); border-radius: 999px; transition: width .4s; }
    .kpi-bar span.over { background: var(--p-bad); }

    .kpi-badge { align-self: flex-start; font-size: 13px; font-weight: 700; padding: 4px 12px; border-radius: 999px; background: #f3f4f6; }
    .kpi-badge.ok   { background: #d1fae5; color: var(--p-ok); }
    .kpi-badge.warn { background: #fef3c7; color: var(--p-warn); }
    .kpi-badge.bad  { background: #fee2e2; color: var(--p-bad); }

    /* ---------- Barra de herramientas ---------- */
    .ppto-toolbar { display: flex; flex-wrap: wrap; gap: 12px; justify-content: space-between; align-items: center; margin-bottom: 10px; }
    .ppto-search { position: relative; width: 320px; max-width: 100%; }
    .ppto-search i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #9ca3af; font-size: 13px; }
    .ppto-search input { width: 100%; height: 34px; padding: 0 12px 0 34px; border: 1px solid var(--p-border); border-radius: 8px; font-size: 13px; }
    .ppto-search input:focus { outline: 0; border-color: var(--p-primary); box-shadow: 0 0 0 3px rgba(37,99,235,.12); }

    .ppto-legend { display: flex; flex-wrap: wrap; gap: 14px; font-size: 12px; color: var(--p-muted); align-items: center; }
    .ppto-legend kbd { background: #f3f4f6; border: 1px solid var(--p-border); border-bottom-width: 2px; border-radius: 4px; padding: 0 5px; font-size: 11px; color: var(--p-text); }
    .dot { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 4px; vertical-align: -1px; }
    .dot-edit  { background: rgba(37,99,235,.15); border: 1px dashed rgba(37,99,235,.6); }
    .dot-diff  { background: #fef3c7; border: 1px solid #fcd34d; }
    .dot-group { background: #eceff3; border: 1px solid #d1d5db; }

    /* ---------- Tabla ---------- */
    .ppto-card { background: #fff; border: 1px solid var(--p-border); border-radius: 12px; overflow: hidden; }
    .ppto-card .dataTables_wrapper { padding: 0; }
    .ppto-scroll { overflow: auto; max-height: calc(100vh - 380px); min-height: 320px; }

    .ppto-table { border-collapse: separate; border-spacing: 0; width: 100%; font-size: 13px; margin: 0 !important; }
    .ppto-table thead th {
        position: sticky; top: 0; z-index: 3;
        background: #f8fafc; color: var(--p-muted);
        font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em;
        padding: 10px 12px; border-bottom: 1px solid var(--p-border); white-space: nowrap;
    }
    .ppto-table th.num, .ppto-table td.num, .ppto-table td.dt-body-right { text-align: right; }
    .ppto-table tbody td {
        padding: 7px 12px; background: #fff; border-bottom: 1px solid #f1f3f5;
        vertical-align: middle; white-space: nowrap; font-variant-numeric: tabular-nums;
    }

    /* Columnas fijas: Cuenta y Nombre */
    .ppto-table th:nth-child(1), .ppto-table td:nth-child(1) {
        position: sticky; left: 0; z-index: 2; min-width: 130px; max-width: 130px;
    }
    .ppto-table th:nth-child(2), .ppto-table td:nth-child(2) {
        position: sticky; left: 130px; z-index: 2; min-width: 260px; max-width: 260px;
        overflow: hidden; text-overflow: ellipsis; box-shadow: 2px 0 0 var(--p-border);
    }
    .ppto-table thead th:nth-child(1), .ppto-table thead th:nth-child(2) { z-index: 4; }
    .ppto-table td:nth-child(n+3) { min-width: 112px; }

    /* Jerarquía de filas */
    .ppto-table tbody tr:hover td { background: #f1f5f9; }
    .ppto-table tr.r-padre td { background: #eaf3fb; font-weight: 700; }
    .ppto-table tr.r-padre td:first-child { border-left: 4px solid var(--p-primary); }
    .ppto-table tr.r-grupo td { background: #f3f4f6; color: #4b5563; }
    .ppto-table tr.r-diff td { background: #fffbeb; }
    .ppto-table tr.r-hoja td:first-child { padding-left: 28px; color: var(--p-muted); }
    .ppto-table tr.r-total td { background: var(--p-dark); color: #fff; font-weight: 700; border-bottom-color: #2c4f7c; }
    .ppto-table tr.r-total:hover td { background: var(--p-dark); }

    /* Números */
    .is-zero { color: #b6bcc7; }
    .is-neg  { color: var(--p-bad); }
    .r-total .is-zero, .r-total .is-neg { color: #fff; }

    /* Celdas editables */
    .cell-edit {
        display: flex; align-items: center; justify-content: flex-end; gap: 6px;
        padding: 3px 8px; margin: -3px -4px;
        border: 1px dashed rgba(37,99,235,.3); background: rgba(37,99,235,.05);
        border-radius: 6px; cursor: text; transition: all .12s;
    }
    .cell-edit::before {
        content: "\f040"; font-family: FontAwesome; font-size: 10px;
        color: var(--p-primary); opacity: 0; transition: opacity .12s;
    }
    .cell-edit:hover { background: #fff; border: 1px solid var(--p-primary); box-shadow: 0 0 0 3px rgba(37,99,235,.12); }
    .cell-edit:hover::before { opacity: 1; }
    .cell-edit input { width: 100%; min-width: 90px; }

    /* Etiqueta de diferencia */
    .dif { display: inline-block; min-width: 70px; text-align: center; padding: 1px 8px; border-radius: 999px; font-size: 12px; font-weight: 600; }
    .dif-ok  { background: #d1fae5; color: var(--p-ok); }
    .dif-pos { background: #fef3c7; color: var(--p-warn); }
    .dif-neg { background: #fee2e2; color: var(--p-bad); }

    /* Pie de la tabla */
    .ppto-foot { display: flex; justify-content: space-between; align-items: center; padding: 10px 14px; border-top: 1px solid var(--p-border); font-size: 12px; color: var(--p-muted); }
    .ppto-foot .dataTables_info { padding: 0; }
    .ppto-foot .dataTables_paginate { padding: 0; }

    /* ---------- Columna de acciones (fija a la derecha) ---------- */
    .ppto-table th:nth-child(17), .ppto-table td:nth-child(17) {
        position: sticky; right: 0; z-index: 2;
        min-width: 48px; width: 48px; text-align: center;
        box-shadow: -2px 0 0 var(--p-border);
    }
    .ppto-table thead th:nth-child(17) { z-index: 4; }

    .btn-fila {
        border: 0; background: transparent; color: var(--p-muted);
        width: 28px; height: 28px; border-radius: 6px; cursor: pointer;
        opacity: 0; transition: all .12s;
    }
    .ppto-table tr:hover .btn-fila { opacity: 1; }
    .btn-fila:hover { background: #dbeafe; color: var(--p-primary); }
    @media (hover: none) { .btn-fila { opacity: 1; } }
</style>

<div class="container-fluid py-2">
    <div class="row">

        <div class="card mb-4" style="content-visibility: auto; overflow: auto;">
            <div class="card-body">

                <link rel="stylesheet" href="{{ asset('assets/css/presupuesto.css') }}">

                @include('pages.tablas.presupuesto.presupuesto-table')

            </div>
        </div>

    </div>
</div>