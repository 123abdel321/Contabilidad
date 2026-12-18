// ============================================================
// NOVEDADES GENERALES - TABLA (lista)
// La lógica del formulario vive en novedades_generales.js (global)
// Este archivo solo maneja: DataTable, filtros, y abrir el modal.
// ============================================================

var novedades_generales_table = null;
var $comboPeriodoFilter = null;
var $comboNitNovedadesFilter = null;
var $comboConceptoNovedadesFilter = null;

// ============================================================
// INIT
// ============================================================
function novedadesgeneralesInit() {
    cargarTablasNovedades();
    cargarSelect2FiltrosNovedades();
    bindEventosTablaNovedades();
}

// ============================================================
// DATATABLE
// ============================================================
function cargarTablasNovedades() {
    novedades_generales_table = $('#novedadesGeneralesTable').DataTable({
        pageLength: 30,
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
        fixedColumns: { left: 0, right: 1 },
        ajax: {
            type: "GET",
            headers: headers,
            url: base_url + 'novedades-generales',
            data: function (d) {
                d.id_empleado = $('#id_empleado_novedades_generales_filter').val();
                d.id_periodo_pago = $('#id_periodo_pago_novedades_generales_filter').val();
                d.id_concepto = $('#id_concepto_novedades_generales_filter').val();
            }
        },
        columns: [
            { "data": row => row.periodo_pago
                ? `${row.periodo_pago.fecha_inicio_periodo} al ${row.periodo_pago.fecha_fin_periodo}`
                : 'SIN PERIODO' },
            { "data": row => row.empleado
                ? `${row.empleado.numero_documento} - ${row.empleado.nombre_completo}`
                : 'SIN EMPLEADO' },
            { "data": row => row.concepto
                ? `${row.concepto.codigo} - ${row.concepto.nombre}`
                : 'SIN CONCEPTO' },
            { "data": row => {
                if (row.tipo_unidad == 0) return 'HORAS';
                if (row.tipo_unidad == 1) return 'DÍAS';
                if (row.tipo_unidad == 3) return 'VALOR FIJO';
                return '';
            }},
            { "data": 'unidades' },
            { "data": 'valor', render: $.fn.dataTable.render.number(',', '.', 2, ''), className: 'dt-body-right' },
            { "data": row => parseFloat(row.porcentaje) },
            { "data": 'base', render: $.fn.dataTable.render.number(',', '.', 2, ''), className: 'dt-body-right' },
            { "data": 'observacion' },
            { "data": 'fecha_inicio' },
            { "data": 'fecha_fin' },
            { "data": 'hora_inicio' },
            { "data": 'hora_fin' },
            { "data": row => {
                if (!row.created_by && !row.fecha_creacion) return '';
                const icon = row.created_by ? 'fa-user icon-user' : 'fa-user-times icon-user-none';
                const cls = row.created_by ? 'button-user' : '';
                const onclick = row.created_by ? `onclick="showUser(${row.created_by},\`${row.fecha_creacion}\`,0)"` : '';
                return `<div class="${cls}" ${onclick}><i class="fas ${icon}"></i>&nbsp;${row.fecha_creacion || ''}</div>`;
            }},
            { "data": row => {
                if (!row.updated_by && !row.fecha_edicion) return '';
                const icon = row.updated_by ? 'fa-user icon-user' : 'fa-user-times icon-user-none';
                const cls = row.updated_by ? 'button-user' : '';
                const onclick = row.updated_by ? `onclick="showUser(${row.updated_by},\`${row.fecha_edicion}\`,0)"` : '';
                return `<div class="${cls}" ${onclick}><i class="fas ${icon}"></i>&nbsp;${row.fecha_edicion || ''}</div>`;
            }},
            {
                "data": row => {
                    let html = '';
                    if (editarNovedadesGenerales) {
                        html += `<span id="editnovedadesgenerales_${row.id}" class="btn badge bg-gradient-success edit-novedadesgenerales"
                                       style="min-width:50px; cursor:pointer;margin-bottom: 0px !important;">Editar</span>&nbsp;`;
                    }
                    if (eliminarNovedadesGenerales) {
                        html += `<span id="deletenovedadesgenerales_${row.id}" class="btn badge bg-gradient-danger drop-novedadesgenerales"
                                       style="min-width:50px; cursor:pointer;margin-bottom: 0px !important;">Eliminar</span>`;
                    }
                    return html;
                }
            },
        ]
    });

    if (novedades_generales_table) {
        // Editar → abre el modal global en modo edit
        novedades_generales_table.on('click', '.edit-novedadesgenerales', function () {
            const id = this.id.split('_')[1];

            abrirNovedadGeneral({
                modo: 'edit',
                id: id,
                onUpdate: () => novedades_generales_table.ajax.reload(),
            });
        });

        // Eliminar → confirmación + DELETE + recargar
        novedades_generales_table.on('click', '.drop-novedadesgenerales', function () {
            const id = this.id.split('_')[1];
            const data = getDataById(id, novedades_generales_table);

            Swal.fire({
                title: `Eliminar novedad: ${data.concepto.nombre} <br> Empleado: ${data.empleado.nombre_completo}?`,
                text: "No se podrá revertir!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Borrar!',
                reverseButtons: true,
            }).then((result) => {
                if (result.value) {
                    $.ajax({
                        url: base_url + 'novedades-generales',
                        method: 'DELETE',
                        data: JSON.stringify({ id: id }),
                        headers: headers,
                        dataType: 'json',
                    }).done((res) => {
                        if (res.success) {
                            novedades_generales_table.ajax.reload();
                            agregarToast('exito', 'Eliminación exitosa', 'Novedad eliminada con éxito!', true);
                        } else {
                            agregarToast('error', 'Eliminación errada', res.message);
                        }
                    }).fail((res) => {
                        agregarToast('error', 'Eliminación errada', res.responseJSON?.message || 'Error');
                    });
                }
            });
        });
    }

    novedades_generales_table.ajax.reload();
}

// ============================================================
// SELECT2 DE FILTROS
// ============================================================
function cargarSelect2FiltrosNovedades() {
    const commonLang = {
        noResults: () => "No hay resultado",
        searching: () => "Buscando...",
        inputTooShort: () => "Introduce 1 o más caracteres"
    };

    $comboNitNovedadesFilter = $('#id_empleado_novedades_generales_filter').select2({
        theme: 'bootstrap-5', delay: 250, allowClear: true,
        placeholder: "Seleccione un empleado a filtrar",
        language: commonLang,
        ajax: {
            url: 'api/nit/empleado-activo', headers: headers, dataType: 'json',
            data: params => ({ search: params.term }),
            processResults: data => ({ results: data.data })
        }
    });

    $comboPeriodoFilter = $('#id_periodo_pago_novedades_generales_filter').select2({
        theme: 'bootstrap-5', delay: 250, allowClear: true,
        placeholder: "Seleccione un periodo a filtrar",
        language: commonLang,
        ajax: {
            url: 'api/periodos-pagos-combo', headers: headers, dataType: 'json',
            processResults: data => ({ results: data.data })
        }
    });

    $comboConceptoNovedadesFilter = $('#id_concepto_novedades_generales_filter').select2({
        theme: 'bootstrap-5', delay: 250, allowClear: true,
        placeholder: "Seleccione un concepto a filtrar",
        language: commonLang,
        ajax: {
            url: 'api/conceptos-combo', headers: headers, dataType: 'json',
            processResults: data => ({ results: data.data })
        }
    });
}

// ============================================================
// EVENTOS DE LA TABLA (filtros + botón crear)
// ============================================================
function bindEventosTablaNovedades() {
    $(document).off('.nvTabla');

    // Botón "Crear novedad" → abre el modal global en modo create
    $(document).on('click.nvTabla', '#createNovedadGeneral', function () {
        abrirNovedadGeneral({
            modo: 'create',
            onSave: () => {
                if (novedades_generales_table) novedades_generales_table.ajax.reload();
            },
        });
    });

    // Filtros → recargar tabla
    $(document).on('change.nvTabla', '#id_empleado_novedades_generales_filter', () => {
        if (novedades_generales_table) novedades_generales_table.ajax.reload();
    });
    $(document).on('change.nvTabla', '#id_periodo_pago_novedades_generales_filter', () => {
        if (novedades_generales_table) novedades_generales_table.ajax.reload();
    });
    $(document).on('change.nvTabla', '#id_concepto_novedades_generales_filter', () => {
        if (novedades_generales_table) novedades_generales_table.ajax.reload();
    });
}