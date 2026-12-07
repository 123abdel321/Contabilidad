<div class="modal fade" id="planCuentaFormModal" tabindex="-1" role="dialog" aria-labelledby="planCuentaModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-fullscreen-md-down modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="textPlanCuentaCreate" style="display: none;">Agregar cuenta</h5>
                <h5 class="modal-title" id="textPlanCuentaUpdate" style="display: none;">Editar cuenta</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <form id="planCuentaForm" style="margin-top: 10px;">
                    <div class="row">
                        <input type="text" class="form-control" name="id_plan_cuenta" id="id_plan_cuenta" style="display: none;">

                        {{-- 1 --}}
                        <h6 class="section-title bg-light p-2 mb-3">1. Información Básica</h6>

                        <div class="form-group col-12 col-sm-6 col-md-6">
                            <label for="id_padre">Padre</label>
                            <i class="fas fa-info icon-info" style="float: inline-end;"
                               title="<b class='titulo-popover'>Cuenta padre:</b> Cuenta agrupadora de la que depende esta cuenta. Déjalo vacío si es una cuenta de nivel superior (clase, grupo)."
                               data-toggle="popover" data-html="true"></i>
                            <select name="id_padre" id="id_padre" class="form-control form-control-sm" style="width: 100%;"></select>
                        </div>

                        <div class="form-group col-12 col-sm-6 col-md-6">
                            <label for="cuenta">Cuenta <span style="color: red">*</span></label>
                            <i class="fas fa-info icon-info" style="float: inline-end;"
                               title="<b class='titulo-popover'>Código:</b> Se concatena al código del padre. Ej: padre <b class='mensaje-blanco'>4105</b> + <b class='mensaje-blanco'>05</b> = <b class='mensaje-blanco'>410505</b>."
                               data-toggle="popover" data-html="true"></i>
                            <div class="input-group">
                                <div class="input-group-prepend" style="width: 75px;">
                                    <input id="text_cuenta_padre" class="form-control form-control-sm" type="text" style="border-radius: 10px 0px 0px 10px;" disabled>
                                </div>
                                <input name="cuenta" id="cuenta" class="form-control form-control-sm" type="text" style="padding-left: 8px;" autocomplete="off">
                            </div>
                            <small class="text-muted">Código final: <b id="codigo_final">—</b></small>
                        </div>

                        <div class="form-group col-12">
                            <label for="nombre" class="form-control-label">Nombre <span style="color: red">*</span></label>
                            <input type="text" class="form-control form-control-sm" name="nombre" id="nombre" autocomplete="off">
                        </div>

                        {{-- 2 --}}
                        <h6 class="section-title bg-light p-2 mb-3 mt-2">2. Clasificación</h6>

                        <div class="form-group col-12 col-sm-6 col-md-6">
                            <label for="id_tipo_cuenta">Tipo cuenta</label>
                            <i class="fas fa-info icon-info" style="float: inline-end;"
                               title="<b class='titulo-popover'>Tipo de cuenta:</b> Puedes elegir varios. Se usan para filtrar las cuentas disponibles en comprobantes y módulos."
                               data-toggle="popover" data-html="true"></i>
                            <select class="form-control form-control-sm" id="id_tipo_cuenta" name="id_tipo_cuenta[]" multiple="multiple" style="width: 100%;">
                                @foreach ($tipoCuenta as $cuenta)
                                    <option value="{{ $cuenta->id }}">{{ $cuenta->id.' - '.$cuenta->nombre }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="form-group col-12 col-sm-6 col-md-6">
                            <label for="id_impuesto_cuenta">Impuesto</label>
                            <i class="fas fa-info icon-info" style="float: inline-end;"
                               title="<b class='titulo-popover'>Impuesto:</b> Solo si la cuenta calcula un impuesto automáticamente (IVA, retenciones, etc.)."
                               data-toggle="popover" data-html="true"></i>
                            <select name="id_impuesto_cuenta" id="id_impuesto_cuenta" class="form-control form-control-sm" style="width: 100%;"></select>
                        </div>

                        {{-- 3 --}}
                        <h6 class="section-title bg-light p-2 mb-3 mt-2">3. Naturaleza</h6>

                        <div class="form-group col-12 col-sm-6 col-md-6">
                            <label for="naturaleza_cuenta">Naturaleza cuenta <span style="color: red">*</span></label>
                            <i class="fas fa-info icon-info" style="float: inline-end;"
                               title="<b class='titulo-popover'>Naturaleza general:</b> Saldo normal de la cuenta (Débito o Crédito). Las demás naturalezas son opcionales y sobrescriben esta según el tipo de comprobante."
                               data-toggle="popover" data-html="true"></i>
                            <select class="form-control form-control-sm" id="naturaleza_cuenta">
                                <option value="0">Débito</option>
                                <option value="1">Crédito</option>
                            </select>
                        </div>

                        <div class="form-group col-12 col-sm-6 col-md-6">
                            <label for="naturaleza_ingresos">Naturaleza ingresos</label>
                            <select class="form-control form-control-sm" id="naturaleza_ingresos">
                                <option value="">Ninguna</option>
                                <option value="0">Débito</option>
                                <option value="1">Crédito</option>
                            </select>
                        </div>

                        <div class="form-group col-12 col-sm-6 col-md-6">
                            <label for="naturaleza_egresos">Naturaleza egresos</label>
                            <select class="form-control form-control-sm" id="naturaleza_egresos">
                                <option value="">Ninguna</option>
                                <option value="0">Débito</option>
                                <option value="1">Crédito</option>
                            </select>
                        </div>

                        <div class="form-group col-12 col-sm-6 col-md-6">
                            <label for="naturaleza_compras">Naturaleza compras</label>
                            <select class="form-control form-control-sm" id="naturaleza_compras">
                                <option value="">Ninguna</option>
                                <option value="0">Débito</option>
                                <option value="1">Crédito</option>
                            </select>
                        </div>

                        <div class="form-group col-12 col-sm-6 col-md-6">
                            <label for="naturaleza_ventas">Naturaleza ventas</label>
                            <select class="form-control form-control-sm" id="naturaleza_ventas">
                                <option value="">Ninguna</option>
                                <option value="0">Débito</option>
                                <option value="1">Crédito</option>
                            </select>
                        </div>

                        {{-- 4 --}}
                        <h6 class="section-title bg-light p-2 mb-3 mt-2">4. Requisitos al contabilizar</h6>

                        <div class="form-check form-switch form-group col-12 col-sm-6 col-md-3" style="padding-left: 3.5em;">
                            <input name="exige_nit" id="exige_nit" type="checkbox" class="form-check-input" disabled checked>
                            <label class="form-check-label" for="exige_nit">Exige NIT</label>
                        </div>

                        <div class="form-check form-switch form-group col-12 col-sm-6 col-md-3" style="padding-left: 3.5em;">
                            <input name="exige_concepto" id="exige_concepto" type="checkbox" class="form-check-input" disabled checked>
                            <label class="form-check-label" for="exige_concepto">Exige concepto</label>
                        </div>

                        <div class="form-check form-switch form-group col-12 col-sm-6 col-md-3" style="padding-left: 3.5em;">
                            <input name="exige_documento_referencia" id="exige_documento_referencia" type="checkbox" class="form-check-input">
                            <label class="form-check-label" for="exige_documento_referencia">Exige Dcto refe</label>
                        </div>

                        <div class="form-check form-switch form-group col-12 col-sm-6 col-md-3" style="padding-left: 3.5em;">
                            <input name="exige_centro_costos" id="exige_centro_costos" type="checkbox" class="form-check-input">
                            <label class="form-check-label" for="exige_centro_costos">Exige centro costos</label>
                        </div>

                        {{-- 5 --}}
                        <h6 class="section-title bg-light p-2 mb-3 mt-2">5. Medios Magnéticos (Información Exógena DIAN)</h6>

                        <div class="col-12">
                            <div class="alert alert-light border py-2 px-3" style="font-size: 12px;">
                                <i class="fas fa-circle-info"></i>
                                Define en qué formato, concepto y columna reporta esta cuenta.
                                Elige primero el <b>Formato</b>; luego se habilita el <b>Concepto</b> y después la <b>Columna</b>.
                                Si la cuenta no se reporta, déjalos vacíos.
                            </div>
                        </div>

                        <div class="form-group col-12 col-sm-6 col-md-4">
                            <label for="id_exogena_formato_nit">Formato</label>
                            <i class="fas fa-info icon-info" style="float: inline-end;"
                               title="<b class='titulo-popover'>Formato:</b> Formato de la DIAN donde se reporta la cuenta. Ej: 1001 (pagos y retenciones), 1007 (ingresos), 1008 (CxC), 1009 (CxP)."
                               data-toggle="popover" data-html="true"></i>
                            <select name="id_exogena_formato_nit" id="id_exogena_formato_nit" class="form-control form-control-sm" style="width: 100%;"></select>
                        </div>

                        <div class="form-group col-12 col-sm-6 col-md-4">
                            <label for="id_exogena_formato_concepto_nit">Concepto</label>
                            <i class="fas fa-info icon-info" style="float: inline-end;"
                               title="<b class='titulo-popover'>Concepto:</b> Concepto dentro del formato elegido (ej: salarios, honorarios, comisiones). Solo se listan los del formato seleccionado."
                               data-toggle="popover" data-html="true"></i>
                            <select name="id_exogena_formato_concepto_nit" id="id_exogena_formato_concepto_nit" class="form-control form-control-sm" style="width: 100%;" disabled></select>
                        </div>

                        <div class="form-group col-12 col-sm-6 col-md-4">
                            <label for="id_exogena_formato_columna_nit">Columna</label>
                            <i class="fas fa-info icon-info" style="float: inline-end;"
                               title="<b class='titulo-popover'>Columna:</b> Columna del formato donde se acumula el valor (ej: pago o abono en cuenta deducible, IVA mayor valor del costo). Solo se listan las del concepto seleccionado."
                               data-toggle="popover" data-html="true"></i>
                            <select name="id_exogena_formato_columna_nit" id="id_exogena_formato_columna_nit" class="form-control form-control-sm" style="width: 100%;" disabled></select>
                        </div>

                        <div class="form-group col-12 col-sm-6 col-md-4">
                            <label for="orden_cuenta">Orden</label>
                            <i class="fas fa-info icon-info" style="float: inline-end;"
                               title="<b class='titulo-popover'>Orden:</b> Posición de la cuenta al ordenar el reporte. Número entero mayor o igual a 0."
                               data-toggle="popover" data-html="true"></i>
                            <input name="orden_cuenta" id="orden_cuenta" class="form-control form-control-sm text-align-right" type="number" min="0" step="1" onfocus="this.select();">
                        </div>
                    </div>
                </form>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn bg-gradient-danger btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button id="savePlanCuenta" type="button" class="btn bg-gradient-success btn-sm">Guardar</button>
                <button id="updatePlanCuenta" type="button" class="btn bg-gradient-success btn-sm">Actualizar</button>
                <button id="savePlanCuentaLoading" class="btn btn-success btn-sm ms-auto" style="display:none; float: left;" disabled>
                    Cargando <i class="fas fa-spinner fa-spin"></i>
                </button>
            </div>
        </div>
    </div>
</div>