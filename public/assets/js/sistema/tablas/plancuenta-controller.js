/* =========================================================
 * Plan de cuentas – módulo completo
 * - Combos de exógena con cascada (formato -> concepto -> columna)
 * - Editor de cuenta con setSelect2 (evita duplicados)
 * - Guardar / Actualizar con manejo de errores unificado
 * ========================================================= */

var $comboPadreCuenta    = null;
var $comboImpuesto       = null;
var $comboFormatoCuenta  = null;
var $comboConceptoCuenta = null;
var $comboColumnaCuenta  = null;
var plan_cuentas_table   = null;
var cargandoCuenta       = false; // evita que la cascada borre valores al cargar el form

/* ---------- Init ---------- */
function plancuentaInit() {
    plan_cuentas_table = $('#planCuentaTable').DataTable({
        pageLength: 50,
        dom: 'Brtip',
        paging: true,
        responsive: false,
        processing: true,
        serverSide: true,
        fixedHeader: true,
        deferLoading: 0,
        initialLoad: false,
        language: lenguajeDatatable,
        sScrollX: "100%",
        scroller: {
            displayBuffer: 20,
            rowHeight: 50,
            loadingIndicator: true
        },
        deferRender: true,
        fixedHeader: {
            header: true,
            footer: true,
            headerOffset: 45
        },
        fixedColumns: {
            left: 0,
            right: 1,
        },
        rowCallback: function (row, data) {
            if (data.auxiliar == 1) return;
            if (data.cuenta.length == 1) {
                $('td', row).css('background-color', 'rgb(64 164 209 / 60%)');
                $('td', row).css('font-weight', 'bold');
                return;
            }
            if (data.cuenta.length == 2) {
                $('td', row).css('background-color', 'rgb(64 164 209 / 45%)');
                $('td', row).css('font-weight', 'bold');
                return;
            }
            if (data.cuenta.length >= 4) {
                $('td', row).css('background-color', 'rgb(64 164 209 / 20%)');
                $('td', row).css('font-weight', 'bold');
                return;
            }
        },
        ajax: {
            type: "GET",
            headers: headers,
            url: base_url + 'plan-cuenta'
        },
        columns: [
            { data: 'cuenta' },
            { data: 'nombre' },
            {
                data: function (row) {
                    if (row.tipos_cuenta && row.tipos_cuenta.length) {
                        if (row.tipos_cuenta[0].tipo) return row.tipos_cuenta[0].tipo.nombre;
                        return '';
                    }
                    return '';
                }
            },
            {
                data: function (row) {
                    return row.naturaleza_cuenta ? 'Credito' : 'Dedito';
                }
            },
            {
                data: function (row) {
                    if (row.naturaleza_ingresos == 1) return 'Credito';
                    if (row.naturaleza_ingresos == 0) return 'Dedito';
                    return '';
                }
            },
            {
                data: function (row) {
                    if (row.naturaleza_egresos == 1) return 'Credito';
                    if (row.naturaleza_egresos == 0) return 'Dedito';
                    return '';
                }
            },
            {
                data: function (row) {
                    if (row.naturaleza_compras == 1) return 'Credito';
                    if (row.naturaleza_compras == 0) return 'Dedito';
                    return '';
                }
            },
            {
                data: function (row) {
                    if (row.naturaleza_ventas == 1) return 'Credito';
                    if (row.naturaleza_ventas == 0) return 'Dedito';
                    return '';
                }
            },
            { data: function (row) { return row.exige_nit ? 'Si' : 'No'; } },
            { data: function (row) { return row.exige_documento_referencia ? 'Si' : 'No'; } },
            { data: function (row) { return row.exige_concepto ? 'Si' : 'No'; } },
            { data: function (row) { return row.exige_centro_costos ? 'Si' : 'No'; } },
            {
                data: function (row) {
                    if (row.impuesto) {
                        return row.impuesto.nombre + ' - $' + row.impuesto.base + ' - ' + row.impuesto.porcentaje + '%';
                    }
                    return '';
                }
            },
            {
                data: function (row) {
                    return row.exogena_formato ? row.exogena_formato.formato : '';
                }
            },
            {
                data: function (row) {
                    return row.exogena_concepto ? row.exogena_concepto.concepto : '';
                }
            },
            {
                data: function (row) {
                    return row.exogena_columna ? row.exogena_columna.nombre : '';
                }
            },
            { data: function (row) { return row.orden; } },
            {
                data: function (row) {
                    var html = '<div class="button-user" onclick="showUser(' + row.created_by + ',`' + row.fecha_creacion + '`,0)"><i class="fas fa-user icon-user"></i>&nbsp;' + row.fecha_creacion + '</div>';
                    if (!row.created_by && !row.fecha_creacion) return '';
                    if (!row.created_by) html = '<div class=""><i class="fas fa-user-times icon-user-none"></i>' + row.fecha_creacion + '</div>';
                    return html;
                }
            },
            {
                data: function (row) {
                    var html = '<div class="button-user" onclick="showUser(' + row.updated_by + ',`' + row.fecha_edicion + '`,0)"><i class="fas fa-user icon-user"></i>&nbsp;' + row.fecha_edicion + '</div>';
                    if (!row.updated_by && !row.fecha_edicion) return '';
                    if (!row.updated_by) html = '<div class=""><i class="fas fa-user-times icon-user-none"></i>' + row.fecha_edicion + '</div>';
                    return html;
                }
            },
            {
                data: function (row) {
                    var html = '';
                    if (editarPlanCuenta)  html += '<span id="editplancuentas_'   + row.id + '" href="javascript:void(0)" class="btn badge bg-gradient-success edit-plan-cuentas" style="margin-bottom: 0rem !important">Editar</span>&nbsp;';
                    if (eliminarPlanCuenta) html += '<span id="deleteplancuentas_' + row.id + '" href="javascript:void(0)" class="btn badge bg-gradient-danger drop-plan-cuentas" style="margin-bottom: 0rem !important">Eliminar</span>';
                    return html;
                }
            }
        ]
    });

    if (plan_cuentas_table) {
        plan_cuentas_table.on('click', '.edit-plan-cuentas', function () {
            editarPlanCuentaHandler(this);
        });

        plan_cuentas_table.on('dblclick', 'tr', function () {
            var data = plan_cuentas_table.row(this).data();
            if (data) document.getElementById("editplancuentas_" + data.id).click();
        });

        plan_cuentas_table.on('click', '.drop-plan-cuentas', function () {
            var trPlanCuenta = $(this).closest('tr');
            var id = this.id.split('_')[1];
            var data = getDataById(id, plan_cuentas_table);

            Swal.fire({
                title: 'Eliminar cuenta: ' + data.nombre + '?',
                text: "No se podrá revertir!",
                type: 'warning',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Borrar!',
                reverseButtons: true,
            }).then((result) => {
                if (result.value) {
                    $.ajax({
                        url: base_url + 'plan-cuenta',
                        method: 'DELETE',
                        data: JSON.stringify({ id: id }),
                        headers: headers,
                        dataType: 'json',
                    }).done((res) => {
                        if (res.success) {
                            plan_cuentas_table.row(trPlanCuenta).remove().draw();
                            agregarToast('exito', 'Eliminación exitosa', 'Plan cuenta eliminado con exito!', true);
                        } else {
                            agregarToast('error', 'Eliminación errada', res.message);
                        }
                    }).fail((res) => {
                        agregarToast('error', 'Eliminación errada', res.responseJSON?.message || '');
                    });
                }
            });
        });
    }

    /* ---------- Combos ---------- */

    $comboPadreCuenta = $('#id_padre').select2({
        theme: 'bootstrap-5',
        dropdownParent: $('#planCuentaFormModal'),
        delay: 250,
        allowClear: true,
        placeholder: 'Seleccionar',
        ajax: {
            url: 'api/plan-cuenta/combo-cuenta',
            headers: headers,
            dataType: 'json',
            data: (params) => ({ search: params.term, q: params.term }),
            processResults: (data) => ({ results: data.data })
        }
    });

    $comboImpuesto = $('#id_impuesto_cuenta').select2({
        theme: 'bootstrap-5',
        dropdownParent: $('#planCuentaFormModal'),
        delay: 250,
        allowClear: true,
        placeholder: 'Seleccionar',
        ajax: {
            url: 'api/impuesto/combo-impuesto',
            headers: headers,
            dataType: 'json',
            data: (params) => ({ search: params.term, q: params.term }),
            processResults: (data) => ({ results: data.data })
        }
    });

    $comboFormatoCuenta = comboExogena('#id_exogena_formato_nit', 'api/exogena/formato');
    $comboConceptoCuenta = comboExogena('#id_exogena_formato_concepto_nit', 'api/exogena/concepto',
        () => ({ id_exogena_formato: $('#id_exogena_formato_nit').val() }));
    $comboColumnaCuenta = comboExogena('#id_exogena_formato_columna_nit', 'api/exogena/columna',
        () => ({ id_exogena_formato_concepto: $('#id_exogena_formato_concepto_nit').val() }));

    $('#id_tipo_cuenta').select2({
        theme: 'bootstrap-5',
        dropdownParent: $('#planCuentaFormModal'),
    });

    /* ---------- Buscador ---------- */
    $("#searchInputCuenta").on("input", function () {
        if (plan_cuentas_table.context[0].jqXHR) plan_cuentas_table.context[0].jqXHR.abort();
        plan_cuentas_table.search($(this).val()).draw();
    });

    /* ---------- Mostrar columna de acciones ---------- */
    let column = plan_cuentas_table.column(18);
    if (!editarPlanCuenta && !eliminarPlanCuenta) column.visible(false);
    else column.visible(true);

    $('.water').hide();
    plan_cuentas_table.ajax.reload();
}

/* ---------- Helpers de exógena ---------- */
function comboExogena(selector, url, extraParams = () => ({})) {
    return $(selector).select2({
        theme: 'bootstrap-5',
        delay: 250,
        dropdownParent: $('#planCuentaFormModal'),
        allowClear: true,
        placeholder: 'Seleccionar',
        language: {
            noResults:     () => 'No hay resultado',
            searching:     () => 'Buscando..',
            inputTooShort: () => 'Debes ingresar más caracteres...',
        },
        ajax: {
            url: url,
            headers: headers,
            dataType: 'json',
            data: (params) => ({ search: params.term, q: params.term, ...extraParams() }),
            processResults: (data) => ({ results: data.data }),
        },
    });
}

function toggleExogena() {
    const formato  = $('#id_exogena_formato_nit').val();
    const concepto = $('#id_exogena_formato_concepto_nit').val();

    $('#id_exogena_formato_concepto_nit').prop('disabled', !formato);
    $('#id_exogena_formato_columna_nit').prop('disabled', !concepto);
}

$('#id_exogena_formato_nit').on('change', function () {
    if (!cargandoCuenta) {
        $comboConceptoCuenta.empty().val(null).trigger('change');
        $comboColumnaCuenta.empty().val(null).trigger('change');
    }
    toggleExogena();
});

$('#id_exogena_formato_concepto_nit').on('change', function () {
    if (!cargandoCuenta) $comboColumnaCuenta.empty().val(null).trigger('change');
    toggleExogena();
});

/* ---------- Helpers de form ---------- */
function setSelect2($el, id, text) {
    $el.empty();
    if (id) $el.append(new Option(text, id, true, true));
    $el.trigger('change');
}

function actualizarCodigoFinal() {
    const codigo = ($('#text_cuenta_padre').val() || '') + ($('#cuenta').val() || '');
    $('#codigo_final').text(codigo || '—');
}

function datosFormPlanCuenta() {
    const vacioNull = (v) => (v === '' || v === undefined ? null : v);

    return {
        id:                          $('#id_plan_cuenta').val() || undefined,
        id_padre:                    $('#id_padre').val() || null,
        cuenta:                      $('#cuenta').val(),
        nombre:                      $('#nombre').val(),
        id_tipo_cuenta:              $('#id_tipo_cuenta').val() || [],
        id_impuesto:                 vacioNull($('#id_impuesto_cuenta').val()),
        id_exogena_formato:          vacioNull($('#id_exogena_formato_nit').val()),
        id_exogena_formato_concepto: vacioNull($('#id_exogena_formato_concepto_nit').val()),
        id_exogena_formato_columna:  vacioNull($('#id_exogena_formato_columna_nit').val()),
        naturaleza_cuenta:           $('#naturaleza_cuenta').val(),
        naturaleza_ingresos:         vacioNull($('#naturaleza_ingresos').val()),
        naturaleza_egresos:          vacioNull($('#naturaleza_egresos').val()),
        naturaleza_compras:          vacioNull($('#naturaleza_compras').val()),
        naturaleza_ventas:           vacioNull($('#naturaleza_ventas').val()),
        exige_nit:                   $('#exige_nit').is(':checked') ? 1 : 0,
        exige_documento_referencia:  $('#exige_documento_referencia').is(':checked') ? 1 : 0,
        exige_concepto:              $('#exige_concepto').is(':checked') ? 1 : 0,
        exige_centro_costos:         $('#exige_centro_costos').is(':checked') ? 1 : 0,
        order:                       vacioNull($('#orden_cuenta').val()),
    };
}

function manejarErrorPlanCuenta(err, titulo) {
    $('#savePlanCuentaLoading').hide();
    const mensaje = err.responseJSON?.message ?? 'Error inesperado';
    agregarToast('error', titulo, arreglarMensajeError(mensaje));
}

/* ---------- Crear ---------- */
$(document).on('click', '#createPlanCuenta', function () {
    clearFormPlanCuenta();
    $("#exige_nit").prop("checked", true);
    $("#exige_concepto").prop("checked", true);
    $("#updatePlanCuenta").hide();
    $("#savePlanCuenta").show();
    $("#planCuentaFormModal").modal('show');
});

$(document).on('click', '#savePlanCuenta', function () {
    $('#savePlanCuentaLoading').show();
    $('#updatePlanCuenta, #savePlanCuenta').hide();

    $.ajax({
        url: base_url + 'plan-cuenta',
        method: 'POST',
        data: JSON.stringify(datosFormPlanCuenta()),
        headers: headers,
        dataType: 'json',
    }).done((res) => {
        if (!res.success) return;
        clearFormPlanCuenta();
        $('#savePlanCuenta').show();
        $('#savePlanCuentaLoading').hide();
        $('#planCuentaFormModal').modal('hide');
        plan_cuentas_table.ajax.reload(null, false);
        agregarToast('exito', 'Creación exitosa', 'Cuenta creada con exito!', true);
    }).fail((err) => {
        $('#savePlanCuenta').show();
        manejarErrorPlanCuenta(err, 'Creación errada');
    });
});

/* ---------- Editar ---------- */
$(document).on('click', '#updatePlanCuenta', function () {
    $('#savePlanCuentaLoading').show();
    $('#updatePlanCuenta, #savePlanCuenta').hide();

    $.ajax({
        url: base_url + 'plan-cuenta',
        method: 'PUT',
        data: JSON.stringify(datosFormPlanCuenta()),
        headers: headers,
        dataType: 'json',
    }).done((res) => {
        if (!res.success) return;
        clearFormPlanCuenta();
        $('#updatePlanCuenta').show();
        $('#savePlanCuentaLoading').hide();
        $('#planCuentaFormModal').modal('hide');
        plan_cuentas_table.ajax.reload(null, false);
        agregarToast('exito', 'Actualización exitosa', 'Cuenta actualizada con exito!', true);
    }).fail((err) => {
        $('#updatePlanCuenta').show();
        manejarErrorPlanCuenta(err, 'Error al actualizar cuenta');
    });
});

function editarPlanCuentaHandler(el) {
    const id   = el.id.split('_')[1];
    const data = getDataById(id, plan_cuentas_table);

    clearFormPlanCuenta();
    cargandoCuenta = true;

    $('#textPlanCuentaCreate').hide();
    $('#textPlanCuentaUpdate').show();
    $('#savePlanCuentaLoading').hide();
    $('#updatePlanCuenta').show();
    $('#savePlanCuenta').hide();

    if (data.padre) {
        setSelect2($comboPadreCuenta, data.padre.id, data.padre.cuenta + ' - ' + data.padre.nombre);
        $('#text_cuenta_padre').val(data.padre.cuenta);
        $('#cuenta').val(data.cuenta.slice(data.padre.cuenta.length));
    } else {
        $('#cuenta').val(data.cuenta);
    }

    if (data.impuesto) {
        setSelect2($comboImpuesto, data.impuesto.id, data.impuesto.nombre + ' %' + data.impuesto.porcentaje);
    }

    if (data.exogena_formato)  setSelect2($comboFormatoCuenta,  data.exogena_formato.id,  data.exogena_formato.formato);
    if (data.exogena_concepto) setSelect2($comboConceptoCuenta, data.exogena_concepto.id, data.exogena_concepto.concepto);
    if (data.exogena_columna)  setSelect2($comboColumnaCuenta,  data.exogena_columna.id,  data.exogena_columna.nombre);

    $('#id_plan_cuenta').val(data.id);
    $('#id_tipo_cuenta').val((data.tipos_cuenta || []).map((t) => t.id_tipo_cuenta)).change();
    $('#nombre').val(data.nombre);
    $('#naturaleza_cuenta').val(data.naturaleza_cuenta).change();
    $('#naturaleza_ingresos').val(data.naturaleza_ingresos).change();
    $('#naturaleza_egresos').val(data.naturaleza_egresos).change();
    $('#naturaleza_compras').val(data.naturaleza_compras).change();
    $('#naturaleza_ventas').val(data.naturaleza_ventas).change();
    $('#orden_cuenta').val(data.orden);

    $('#exige_nit').prop('checked', data.exige_nit == 1);
    $('#exige_documento_referencia').prop('checked', data.exige_documento_referencia == 1);
    $('#exige_concepto').prop('checked', data.exige_concepto == 1);
    $('#exige_centro_costos').prop('checked', data.exige_centro_costos == 1);

    cargandoCuenta = false;
    toggleExogena();
    actualizarCodigoFinal();

    $('#planCuentaFormModal').modal('show');
}

/* ---------- Limpiar ---------- */
function clearFormPlanCuenta() {
    cargandoCuenta = true;

    $('#textPlanCuentaCreate').show();
    $('#textPlanCuentaUpdate').hide();
    $('#savePlanCuentaLoading').hide();

    $('#text_cuenta_padre, #id_plan_cuenta, #cuenta, #nombre, #orden_cuenta').val('');

    ['#id_padre', '#id_impuesto_cuenta',
     '#id_exogena_formato_nit', '#id_exogena_formato_concepto_nit', '#id_exogena_formato_columna_nit']
        .forEach((s) => $(s).empty().val(null).trigger('change'));

    $('#naturaleza_cuenta').val('0').change();
    ['#naturaleza_ingresos', '#naturaleza_egresos', '#naturaleza_compras', '#naturaleza_ventas']
        .forEach((s) => $(s).val('').change());
    $('#id_tipo_cuenta').val(null).change();

    $('#exige_documento_referencia, #exige_centro_costos').prop('checked', false);
    $('#exige_nit, #exige_concepto').prop('checked', true);

    cargandoCuenta = false;
    toggleExogena();
    actualizarCodigoFinal();
}

/* ---------- Vista previa del código ---------- */
$('#id_padre').on('change', function () {
    if (cargandoCuenta) return;
    const d = $(this).select2('data')[0];
    $('#text_cuenta_padre').val(d && d.cuenta !== undefined ? d.cuenta : '');
    validarInicioCuenta();
    actualizarCodigoFinal();
});

$('#cuenta').on('keyup input', function () {
    validarInicioCuenta();
    actualizarCodigoFinal();
});

function selectItem(idItem) { $('#' + idItem).select(); }

function validarInicioCuenta() {
    const cuentaPadre = $("#text_cuenta_padre").val() + '';
    const cuentaHijo  = $("#cuenta").val() + '';

    const cuenta = cuentaPadre + cuentaHijo.charAt(0);

    if (['5', '6', '7'].includes(cuenta)) {
        $("#id_tipo_cuenta").val([1]).change();
    }

    if (['4', '5', '6', '7'].includes(cuenta)) {
        $("#exige_centro_costos").prop("checked", true);
    }
}

/* ---------- Upper case global (lo que ya tenías) ---------- */
$('.form-control').keyup(function () {
    $(this).val($(this).val().toUpperCase());
});