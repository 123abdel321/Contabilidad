<div class="ppto">

    {{-- Encabezado y filtros --}}
    <div class="ppto-header">
        <div>
            <h4 class="ppto-title">Presupuesto</h4>
            <p class="ppto-sub">Define el presupuesto anual por cuenta y distribúyelo mes a mes.</p>
        </div>

        <div class="ppto-filters">
            <span id="generarPresupuestoLoading" class="ppto-spinner">
                <i class="fa fa-refresh fa-spin"></i>
            </span>

            <div class="ppto-field">
                <label for="periodo_presupuesto">Periodo</label>
                <select class="form-control form-control-sm" id="periodo_presupuesto" name="periodo_presupuesto">
                    @for ($y = now()->year - 2; $y <= now()->year + 1; $y++)
                        <option value="{{ $y }}" @selected($y === now()->year)>{{ $y }}</option>
                    @endfor
                </select>
            </div>

            <div class="ppto-segment" role="group" aria-label="Tipo de presupuesto">
                <button type="button" class="active" data-tipo="1">Ingresos</button>
                <button type="button" data-tipo="2">Gastos</button>
            </div>

            {{-- Se mantiene para que el JS y el servidor sigan leyendo el mismo valor --}}
            <select id="tipo_presupuesto" name="tipo_presupuesto" class="d-none">
                <option value="1">Ingresos</option>
                <option value="2">Gastos</option>
            </select>
        </div>
    </div>

    {{-- Estado vacío --}}
    <div id="ppto-empty" class="ppto-empty" style="display:none;">
        <div class="ppto-empty-icon"><i class="fa fa-table"></i></div>
        <h5>Aún no existe este presupuesto</h5>
        <p>Se generará con todas las cuentas del plan contable en cero, listo para que lo diligencies.</p>
        <button type="button" class="btn btn-primary btn-sm" id="generarPresupuesto">
            <i class="fa fa-plus"></i> Generar presupuesto
        </button>
    </div>

    {{-- Contenido --}}
    <div id="ppto-content" style="display:none;">

        <div class="ppto-kpis">
            <div class="kpi">
                <span class="kpi-label">Presupuesto objetivo</span>
                <input type="text" class="kpi-input" name="valor_presupuesto" id="valor_presupuesto"
                       data-type="currency" onfocus="this.select();" title="Clic para editar">
                <span class="kpi-hint"><i class="fa fa-pencil"></i> Editable</span>
            </div>

            <div class="kpi">
                <span class="kpi-label">Asignado a cuentas</span>
                <span class="kpi-value" id="kpi_asignado">0.00</span>
                <div class="kpi-bar"><span id="kpi_asignado_bar"></span></div>
                <span class="kpi-hint" id="kpi_asignado_pct">0% del objetivo</span>
            </div>

            <div class="kpi">
                <span class="kpi-label">Distribuido en meses</span>
                <span class="kpi-value" id="kpi_meses">0.00</span>
                <div class="kpi-bar"><span id="kpi_meses_bar"></span></div>
                <span class="kpi-hint" id="kpi_meses_pct">0% de lo asignado</span>
            </div>

            <div class="kpi" id="kpi_estado_card">
                <span class="kpi-label">Estado</span>
                <span class="kpi-badge" id="kpi_estado">—</span>
                <span class="kpi-hint" id="kpi_estado_txt"></span>
            </div>
        </div>

        <div class="ppto-toolbar">
            <div class="ppto-search">
                <i class="fa fa-search"></i>
                <input type="text" id="searchInputInmuebles"
                       placeholder="Buscar cuenta o nombre y presiona Enter"
                       onfocus="this.select();">
            </div>

            <div class="ppto-legend">
                <span><i class="dot dot-edit"></i> Clic para editar</span>
                <span><kbd>Enter</kbd> guarda y avanza</span>
                <span><kbd>Esc</kbd> cancela</span>
                <span><kbd>Ctrl</kbd>+<kbd>V</kbd> pega desde Excel</span>
                <span><i class="dot dot-diff"></i> Con diferencia</span>
                <span><i class="dot dot-group"></i> Agrupada</span>
            </div>
        </div>

        <div class="ppto-card">
            <table id="presupuestoTable" class="ppto-table" width="100%">
                <thead>
                    <tr>
                        <th>Cuenta</th>
                        <th>Nombre</th>
                        <th class="num">Ppto general</th>
                        <th class="num" title="Ppto general − suma de los 12 meses">Diferencia</th>
                        <th class="num">Ene</th>
                        <th class="num">Feb</th>
                        <th class="num">Mar</th>
                        <th class="num">Abr</th>
                        <th class="num">May</th>
                        <th class="num">Jun</th>
                        <th class="num">Jul</th>
                        <th class="num">Ago</th>
                        <th class="num">Sep</th>
                        <th class="num">Oct</th>
                        <th class="num">Nov</th>
                        <th class="num">Dic</th>
                        <th></th>{{-- Columna de acciones --}}
                    </tr>
                </thead>
            </table>
        </div>
    </div>
</div>