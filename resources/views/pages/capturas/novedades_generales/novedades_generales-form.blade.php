<style>
    #novedadesGeneralesFormModal { --h: 38px; }

    /* Una sola altura para inputs, selects, select2 y addons */
    #novedadesGeneralesFormModal .form-control,
    #novedadesGeneralesFormModal .form-select,
    #novedadesGeneralesFormModal .input-group-text,
    #novedadesGeneralesFormModal .select2-selection {
        height: var(--h) !important;
        min-height: var(--h) !important;
        padding-top: 0 !important;
        padding-bottom: 0 !important;
        font-size: .875rem !important;
        line-height: calc(var(--h) - 2px) !important;
    }
    #novedadesGeneralesFormModal .select2-container { width: 100% !important; }
    #novedadesGeneralesFormModal .form-label { font-size: .8rem; margin-bottom: 4px; }

    /* Los campos visibles se reparten el ancho: no quedan huecos */
    #novedadesGeneralesFormModal .nv-fields { display: flex; flex-wrap: wrap; gap: 12px; }
    #novedadesGeneralesFormModal .nv-fields > div { flex: 1 1 180px; min-width: 0; }
    #novedadesGeneralesFormModal .nv-tiempo > div { flex: 1 1 calc(50% - 6px); }
    @media (max-width: 575px) {
        #novedadesGeneralesFormModal .nv-tiempo > div { flex-basis: 100%; }
    }

    #novedadesGeneralesFormModal .nv-chips { display: flex; flex-wrap: wrap; gap: 6px; }
    #novedadesGeneralesFormModal .nv-chips .btn {
        width: auto !important; min-width: 0 !important;
        height: 24px !important; min-height: 0 !important;
        margin: 0 !important; padding: 0 10px !important;
        font-size: 11px !important; line-height: 1 !important;
        text-transform: none !important; letter-spacing: 0 !important;
        box-shadow: none !important; transform: none !important;
        border-radius: 999px !important;
    }

    /* Documentos del préstamo */
    #novedadesGeneralesFormModal .nv-doc { display: block; position: relative; margin: 0 0 8px; cursor: pointer; }
    #novedadesGeneralesFormModal .nv-doc input { position: absolute; opacity: 0; }
    #novedadesGeneralesFormModal .nv-doc-box {
        display: flex; justify-content: space-between; align-items: center; gap: 12px;
        padding: 10px 14px; border: 1px solid #dee2e6; border-radius: 8px;
    }
    #novedadesGeneralesFormModal .nv-doc input:checked + .nv-doc-box {
        border-color: var(--bs-primary); box-shadow: 0 0 0 1px var(--bs-primary);
        background: rgba(var(--bs-primary-rgb), .06);
    }
    #novedadesGeneralesFormModal .nv-doc input:focus-visible + .nv-doc-box { outline: 2px solid var(--bs-primary); outline-offset: 2px; }
    #novedadesGeneralesFormModal .was-validated .nv-doc input:invalid + .nv-doc-box { border-color: #dc3545; }
    #novedadesGeneralesFormModal .nv-saldo { font-weight: 700; font-variant-numeric: tabular-nums; white-space: nowrap; }

    #novedadesGeneralesFormModal .pf-empty { display: none; }
    #novedadesGeneralesFormModal .novedad-detalle:not(:has([id^="div-"]:not([style*="display: none"]))) .pf-empty { display: block; }

    /* Observación */
    #novedadesGeneralesFormModal .nv-obs { margin-top: 12px; }
    #novedadesGeneralesFormModal .nv-obs textarea {
        min-height: 72px;
        padding: 8px 12px !important;
        line-height: 1.4 !important;
        height: auto !important;
    }
</style>

<div class="modal fade" id="novedadesGeneralesFormModal" tabindex="-1" role="dialog"
     aria-labelledby="textCreateNovedadesGenerales" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-fullscreen-md-down modal-dialog-scrollable" role="document">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title" id="textCreateNovedadesGenerales">Agregar novedad general</h5>
                <h5 class="modal-title" id="textEditarNovedadesGenerales" style="display:none;">Editar novedad general</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body">
                <form id="NovedadesGeneralesForm" class="novedades-form needs-invalidation" novalidate>
                    <input type="hidden" name="id" id="id_novedades_generales_up">

                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <label for="id_empleado_novedades_generales" class="form-label fw-semibold">Empleado <span class="text-danger">*</span></label>
                            <select name="id_empleado" id="id_empleado_novedades_generales" class="form-select" required></select>
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="id_concepto_novedades_generales" class="form-label fw-semibold">Concepto <span class="text-danger">*</span></label>
                            <select name="id_concepto" id="id_concepto_novedades_generales" class="form-select" required></select>
                        </div>
                    </div>

                    <hr class="my-3 opacity-25">

                    <div class="novedad-detalle">
                        <div class="pf-empty text-center text-muted small py-4">
                            Selecciona un concepto para ver los campos a diligenciar.
                        </div>

                        <div id="nvRangos" class="nv-chips mb-3"></div>

                        <div class="nv-fields nv-tiempo mb-3">
                            <div id="div-fecha_desde_novedades_generales" style="display:none;">
                                <label for="fecha_desde_novedades_generales" class="form-label fw-semibold">Fecha desde <span class="text-danger">*</span></label>
                                <input name="fecha_desde" id="fecha_desde_novedades_generales" class="form-control" type="date">
                                <div class="nv-chips mt-2">
                                    <button type="button" class="btn btn-outline-primary btn-set-hoy" data-target="fecha_desde_novedades_generales">Hoy</button>
                                    <button type="button" class="btn btn-outline-primary btn-set-ayer" data-target="fecha_desde_novedades_generales">Ayer</button>
                                    <button type="button" class="btn btn-outline-primary btn-set-lunes" data-target="fecha_desde_novedades_generales">Lunes</button>
                                </div>
                            </div>
                            <div id="div-hora_desde_novedades_generales" style="display:none;">
                                <label for="hora_desde_novedades_generales" class="form-label fw-semibold">Hora desde <span class="text-danger">*</span></label>
                                <input name="hora_desde" id="hora_desde_novedades_generales" class="form-control" type="time">
                            </div>
                            <div id="div-fecha_hasta_novedades_generales" style="display:none;">
                                <label for="fecha_hasta_novedades_generales" class="form-label fw-semibold">Fecha hasta <span class="text-danger">*</span></label>
                                <input name="fecha_hasta" id="fecha_hasta_novedades_generales" class="form-control" type="date">
                                <div class="nv-chips mt-2">
                                    <button type="button" class="btn btn-outline-primary btn-copy-fecha" data-from="fecha_desde_novedades_generales" data-to="fecha_hasta_novedades_generales">Igual a desde</button>
                                </div>
                            </div>
                            <div id="div-hora_hasta_novedades_generales" style="display:none;">
                                <label for="hora_hasta_novedades_generales" class="form-label fw-semibold">Hora hasta <span class="text-danger">*</span></label>
                                <input name="hora_hasta" id="hora_hasta_novedades_generales" class="form-control" type="time">
                                <div class="nv-chips mt-2">
                                    <button type="button" class="btn btn-outline-primary btn-add-hora" data-target="hora_hasta_novedades_generales" data-min="60">+1h</button>
                                    <button type="button" class="btn btn-outline-primary btn-add-hora" data-target="hora_hasta_novedades_generales" data-min="120">+2h</button>
                                </div>
                            </div>
                        </div>

                        <div id="horasResumen" class="small fw-semibold text-success mb-2" style="display:none;">
                            Duración: <span id="horasResumenValor">0.00</span> h
                        </div>
                        <div id="nvAviso" class="alert alert-warning py-2 px-3 small text-dark" style="display:none;"></div>

                        <div class="nv-fields">
                            <div id="div-unidades_novedades_generales" style="display:none;">
                                <label id="text-unidades_novedades_generales" for="unidades_novedades_generales" class="form-label fw-semibold">Unidades</label>
                                <input type="number" step="0.01" min="0" class="form-control" name="unidades" id="unidades_novedades_generales" value="0">
                            </div>
                            <div id="div-valor_novedades_generales" style="display:none;">
                                <label for="valor_novedades_generales" class="form-label fw-semibold">Valor</label>
                                <div class="input-group">
                                    <span class="input-group-text">$</span>
                                    <input type="number" step="0.01" min="0" class="form-control" name="valor" id="valor_novedades_generales" value="0">
                                </div>
                            </div>
                            <div id="div-porcentaje_novedades_generales" style="display:none;">
                                <label for="porcentaje_novedades_generales" class="form-label fw-semibold">Porcentaje</label>
                                <div class="input-group">
                                    <input type="number" step="0.01" min="0" class="form-control" name="porcentaje" id="porcentaje_novedades_generales" value="0">
                                    <span class="input-group-text">%</span>
                                </div>
                            </div>
                        </div>

                        <div id="div-id_extracto_novedades_generales" class="mt-3" style="display:none;">
                            <div class="form-label fw-semibold">Documento del préstamo <span class="text-danger">*</span></div>
                            <div id="nvExtractos"></div>
                        </div>

                        <!-- Observación -->
                        <div class="nv-obs">
                            <label for="observacion_novedades_generales" class="form-label fw-semibold">Observación</label>
                            <textarea name="observacion" id="observacion_novedades_generales"
                                      class="form-control" rows="2" maxlength="500"
                                      placeholder="Opcional: detalle o justificación de la novedad"></textarea>
                        </div>
                    </div>
                </form>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn bg-gradient-danger btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button id="saveNovedadesGenerales" type="button" class="btn bg-gradient-success btn-sm">Guardar <span class="kbd-hint"><kbd>Ctrl</kbd>+<kbd>S</kbd></span></button>
                <button id="updateNovedadesGenerales" type="button" class="btn bg-gradient-success btn-sm" style="display:none;">Actualizar <span class="kbd-hint"><kbd>Ctrl</kbd>+<kbd>S</kbd></span></button>
                <button id="saveNovedadesGeneralesLoading" class="btn btn-success btn-sm ms-auto" style="display:none;" disabled>
                    <span class="spinner-border spinner-border-sm"></span> Cargando...
                </button>
            </div>
        </div>
    </div>
</div>