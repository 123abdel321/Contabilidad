var novedades_generales_table = null;
var $comboNitNovedades = null;
var $comboConceptoNovedades = null;

var $comboPeriodoFilter = null;
var $comboNitNovedadesFilter = null;
var $comboConceptoNovedadesFilter = null;

// ============================================================
// UTILIDADES
// ============================================================
function pad2(n) { return String(n).padStart(2, '0'); }

function fechaHoyISO() {
    const d = new Date();
    return `${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())}`;
}

function horaAhoraHHMM() {
    const d = new Date();
    return `${pad2(d.getHours())}:${pad2(d.getMinutes())}`;
}

function sumarMinutos(hhmm, minutos) {
    if (!hhmm) return '';
    const [h, m] = hhmm.split(':').map(Number);
    const total = (h * 60 + m + minutos + 1440) % 1440;
    return `${pad2(Math.floor(total / 60))}:${pad2(total % 60)}`;
}

function diffHoras(hhmmDesde, hhmmHasta) {
    if (!hhmmDesde || !hhmmHasta) return 0;
    const [h1, m1] = hhmmDesde.split(':').map(Number);
    const [h2, m2] = hhmmHasta.split(':').map(Number);
    let diff = (h2 * 60 + m2) - (h1 * 60 + m1);
    if (diff < 0) diff += 1440;
    return diff / 60;
}

function esc(s) {
    return String(s == null ? '' : s)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

// bucketUrl es una constante global ya existente en tu app.
// Si el path viene con http(s), se respeta; si viene a medias, se le antepone bucketUrl.
function nvUrlLogo(logo) {
    if (!logo) return '/img/sin_imagen.png';
    if (/^https?:\/\//i.test(logo)) return logo;
    return bucketUrl.replace(/\/$/, '') + '/' + String(logo).replace(/^\//, '');
}

function sincronizarUnidadesConHoras() {
    const conceptoSel = $('#id_concepto_novedades_generales').select2('data')[0];
    if (!conceptoSel || conceptoSel.unidad != 0) return;

    const hd = $('#hora_desde_novedades_generales').val();
    const hh = $('#hora_hasta_novedades_generales').val();
    if (!hd || !hh) return;

    const horas = diffHoras(hd, hh);
    if (horas > 0) {
        $('#unidades_novedades_generales').val(horas.toFixed(2));
    }
}

function sincronizarHorasConUnidades() {
    const conceptoSel = $('#id_concepto_novedades_generales').select2('data')[0];
    if (!conceptoSel || conceptoSel.unidad != 0) return;

    const hd = $('#hora_desde_novedades_generales').val();
    const unidades = parseFloat($('#unidades_novedades_generales').val());
    if (!hd || isNaN(unidades) || unidades <= 0) return;

    const minutos = Math.round(unidades * 60);
    $('#hora_hasta_novedades_generales').val(sumarMinutos(hd, minutos));
}

// ============================================================
// CONSTANTES NUEVAS
// ============================================================
const NV_HORAS     = ['heds','hens','hrns','heddfs','hrddfs','hendfs','hrndfs'];
const NV_FECHAS    = ['vacaciones_comunes','vacaciones_compensadas','incapacidades',
                      'licencia_mp','licencia_r','licencia_nr','huelgas_legales'];
const NV_NOCHE     = ['hens','hrns','hendfs','hrndfs'];
const NV_DOMINICAL = ['heddfs','hrddfs','hendfs','hrndfs'];

const NV_RANGOS = {
    hrns:   [['19:00','22:00'], ['22:00','06:00'], ['19:00','23:00']],
    hens:   [['19:00','20:00'], ['19:00','21:00']],
    heds:   [['17:00','18:00'], ['17:00','19:00']],
    hrddfs: [['08:00','16:00'], ['06:00','14:00']],
    heddfs: [['16:00','17:00'], ['16:00','18:00']],
    hendfs: [['19:00','20:00'], ['19:00','21:00']],
    hrndfs: [['19:00','22:00'], ['22:00','06:00']],
};

let nvTipo = null, nvConcepto = null, nvPeticion = 0, nvConceptoIdCuenta = null, nvExtractoSeleccionado = null;

const nvEditando = () => !!$('#id_novedades_generales_up').val();
const nvISO = d => `${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())}`;

function nvLeer(clave) {
    try { return JSON.parse(localStorage.getItem(clave)); } catch (e) { return null; }
}

// ============================================================
// INIT
// ============================================================
function novedadesgeneralesInit() {
    cargarTablasNovedades();
    cargarSelect2Novedades();
    bindEventosNovedades();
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
        novedades_generales_table.on('click', '.edit-novedadesgenerales', function () {
            clearFormNovedadesGenerales();

            $("#textCreateNovedadesGenerales").hide();
            $("#textEditarNovedadesGenerales").show();
            $("#saveNovedadesGeneralesLoading").hide();
            $("#updateNovedadesGenerales").show();
            $("#saveNovedadesGenerales").hide();

            const id = this.id.split('_')[1];
            const data = getDataById(id, novedades_generales_table);

            $("#id_novedades_generales_up").val(data.id);

            if (data.empleado) {
                const opt = new Option(`${data.empleado.numero_documento} - ${data.empleado.nombre_completo}`,
                                       data.empleado.id, false, false);
                $comboNitNovedades.append(opt).val(data.empleado.id).trigger('change');
            }
            if (data.concepto) {
                const opt = new Option(`${data.concepto.codigo} - ${data.concepto.nombre}`,
                                       data.concepto.id, false, false);
                $comboConceptoNovedades.append(opt).val(data.concepto.id).trigger('change');
            }

            $("#unidades_novedades_generales").val(data.unidades);
            $("#valor_novedades_generales").val(data.valor);
            $("#porcentaje_novedades_generales").val(data.porcentaje);
            $("#fecha_desde_novedades_generales").val(data.fecha_inicio);
            $("#fecha_hasta_novedades_generales").val(data.fecha_fin);
            $("#hora_desde_novedades_generales").val(data.hora_inicio);
            $("#hora_hasta_novedades_generales").val(data.hora_fin);
            $("#observacion_novedades_generales").val(data.observacion || '');

            mostrarDatosNovedadesGenerales(data.concepto);
            actualizarResumenNovedad();

            // Preseleccionar el documento del préstamo guardado
            if (data.concepto && data.concepto.concepto_fijo == 3 && data.documento_referencia) {
                nvCargarExtractos(data.documento_referencia);
            }

            $("#novedadesGeneralesFormModal").modal('show');
        });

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
// SELECT2
// ============================================================
function cargarSelect2Novedades() {
    const commonLang = {
        noResults: () => "No hay resultado",
        searching: () => "Buscando...",
        inputTooShort: () => "Introduce 1 o más caracteres"
    };

    $comboNitNovedades = $('#id_empleado_novedades_generales').select2({
        theme: 'bootstrap-5',
        delay: 250,
        dropdownParent: $('#novedadesGeneralesFormModal'),
        language: commonLang,
        ajax: {
            url: 'api/nit/empleado-activo',
            headers: headers,
            dataType: 'json',
            data: params => ({ search: params.term }),
            processResults: data => ({ results: data.data })
        },
        templateResult: nvFormatEmpleado,
        templateSelection: nvFormatEmpleadoSeleccion
    });

    $comboConceptoNovedades = $('#id_concepto_novedades_generales').select2({
        theme: 'bootstrap-5',
        delay: 250,
        dropdownParent: $('#novedadesGeneralesFormModal'),
        language: commonLang,
        ajax: {
            url: 'api/conceptos-combo',
            headers: headers,
            dataType: 'json',
            processResults: data => ({ results: data.data })
        }
    });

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
// FORM: limpiar / mostrar
// ============================================================
function clearFormNovedadesGenerales() {
    $("#textCreateNovedadesGenerales").show();
    $("#textEditarNovedadesGenerales").hide();
    $("#saveNovedadesGenerales").show();
    $("#updateNovedadesGenerales").hide();
    $("#saveNovedadesGeneralesLoading").hide();
    $("#horasResumen").hide();
    $("#nvRangos").empty();
    nvLimpiarExtractoSelect();
    $("#nvAviso").hide();

    const hoy = fechaHoyISO();
    $("#fecha_desde_novedades_generales").val(hoy);
    $("#fecha_hasta_novedades_generales").val(hoy);

    $('#div-unidades_novedades_generales, #div-valor_novedades_generales, #div-porcentaje_novedades_generales,'
      + '#div-fecha_desde_novedades_generales, #div-fecha_hasta_novedades_generales,'
      + '#div-hora_desde_novedades_generales, #div-hora_hasta_novedades_generales,'
      + '#div-id_extracto_novedades_generales').hide();

    $("#id_empleado_novedades_generales").val(null).trigger('change');
    $("#id_concepto_novedades_generales").val(null).trigger('change');
    $("#unidades_novedades_generales").val(0);
    $("#valor_novedades_generales").val(0);
    $("#porcentaje_novedades_generales").val(0);
    $("#fecha_desde_novedades_generales").val(hoy);
    $("#fecha_hasta_novedades_generales").val(hoy);
    $("#hora_desde_novedades_generales").val('');
    $("#hora_hasta_novedades_generales").val('');
    $("#id_novedades_generales_up").val('');
    $("#observacion_novedades_generales").val('');

    ['#fecha_desde_novedades_generales', '#fecha_hasta_novedades_generales',
     '#hora_desde_novedades_generales', '#hora_hasta_novedades_generales',
     '#unidades_novedades_generales', '#valor_novedades_generales'].forEach(sel => {
        $(sel).prop('required', false);
    });

    $('#NovedadesGeneralesForm').removeClass('was-validated');

    nvTipo = null;
    nvConcepto = null;
    nvPeticion++;

    actualizarResumenNovedad();
}

function mostrarDatosNovedadesGenerales(c) {
    if (!c || c.tipo_concepto === undefined) return;

    const sel = $('#id_concepto_novedades_generales').select2('data')[0];
    if (sel) Object.assign(sel, c);

    nvTipo = c.tipo_concepto;
    nvConcepto = c.id;
    nvConceptoIdCuenta = c.id_cuenta_administrativos;

    const esHora   = NV_HORAS.includes(nvTipo);
    const conFecha = esHora || NV_FECHAS.includes(nvTipo);
    const prestamo = c.concepto_fijo == 3;
    const campo = (nombre, visible, requerido = visible) => {
        $(`#div-${nombre}_novedades_generales`).toggle(visible);
        $(`#${nombre}_novedades_generales`).prop('required', requerido);
    };

    campo('fecha_desde', conFecha);
    campo('fecha_hasta', conFecha);
    campo('hora_desde', esHora);
    campo('hora_hasta', esHora);
    campo('unidades', c.unidad == 0 || c.unidad == 1);
    campo('valor', c.unidad == 2);
    campo('porcentaje', !!c.porcentaje && !prestamo, false);

    $('#text-unidades_novedades_generales').html(
        (c.unidad == 1 ? 'Días' : 'Horas') + ' <span class="text-danger">*</span>'
    );
    if (c.porcentaje && !nvEditando()) {
        $('#porcentaje_novedades_generales').val(parseFloat(c.porcentaje));
    }

    $('#div-id_extracto_novedades_generales').toggle(prestamo);
    if (prestamo) {
        campo('fecha_desde', prestamo);
        nvCargarExtractos();
    } else {
        nvLimpiarExtractoSelect();
    }

    nvPintarRangos();
    if (esHora && !nvEditando()) {
        const guardado = nvLeer(`nv_rango_${nvConcepto}`);
        const [d, h] = guardado || NV_RANGOS[nvTipo][0];
        nvAplicarRango(d, h);
    }
    nvAvisar();
    actualizarResumenNovedad();
}

// ============================================================
// SUGERENCIA FECHA/HORA
// ============================================================
function nvPintarRangos() {
    const $c = $('#nvRangos').empty();
    if (!NV_HORAS.includes(nvTipo)) return;

    const ultimo = nvLeer(`nv_rango_${nvConcepto}`);
    const lista = ultimo
        ? [ultimo, ...NV_RANGOS[nvTipo].filter(r => r.join() !== ultimo.join())]
        : NV_RANGOS[nvTipo];

    lista.forEach(([d, h]) => $('<button type="button" class="btn btn-outline-primary btn-nv-rango"></button>')
        .text(`${d} a ${h} (${diffHoras(d, h)} h)`)
        .data({ d, h })
        .appendTo($c));
}

function nvAplicarRango(desde, hasta) {
    const dominical = NV_DOMINICAL.includes(nvTipo);
    const fecha = new Date();
    if (dominical) fecha.setDate(fecha.getDate() - fecha.getDay());

    const fin = new Date(`${nvISO(fecha)}T${hasta}`);
    if (hasta <= desde) fin.setDate(fin.getDate() + 1);
    if (fin > new Date()) fecha.setDate(fecha.getDate() - (dominical ? 7 : 1));

    $('#fecha_desde_novedades_generales').val(nvISO(fecha));
    $('#hora_desde_novedades_generales').val(desde);
    $('#hora_hasta_novedades_generales').val(hasta).trigger('change');
}

function nvAjustarFechaFin() {
    if (!NV_HORAS.includes(nvTipo)) return;
    const fd = $('#fecha_desde_novedades_generales').val();
    const hd = $('#hora_desde_novedades_generales').val();
    const hh = $('#hora_hasta_novedades_generales').val();
    if (!fd || !hd || !hh) return;

    const d = new Date(`${fd}T00:00`);
    if (hh < hd) d.setDate(d.getDate() + 1);
    $('#fecha_hasta_novedades_generales').val(nvISO(d));
}

function nvAvisar() {
    const hd = $('#hora_desde_novedades_generales').val();
    const hh = $('#hora_hasta_novedades_generales').val();
    let fuera = 0;

    if (NV_HORAS.includes(nvTipo) && hd && hh) {
        const [h, m] = hd.split(':').map(Number);
        const inicio = h * 60 + m, total = Math.round(diffHoras(hd, hh) * 60);
        for (let i = inicio; i < inicio + total; i++) {
            const hora = Math.floor((i % 1440) / 60);
            if ((hora >= 19 || hora < 6) !== NV_NOCHE.includes(nvTipo)) fuera++;
        }
    }
    const franja = NV_NOCHE.includes(nvTipo) ? 'nocturna (19:00 a 06:00)' : 'diurna (06:00 a 19:00)';
    $('#nvAviso')
        .toggle(fuera > 0)
        .text(`Hay ${(fuera / 60).toFixed(2)} h por fuera de la franja ${franja}.`);
}

// ============================================================
// EXTRACTOS (Select2 de préstamos)
// ============================================================
function nvLimpiarExtractoSelect() {
    const $el = $('#id_extracto_novedades_generales');
    if (!$el.length) return;
    $el.empty().val(null).trigger('change');
    $el.prop('disabled', true);
    nvExtractoSeleccionado = null;
    nvPintarResumenExtracto();
}

function nvCargarExtractos(documentoPreseleccionado = null) {
    const idNit = $('#id_empleado_novedades_generales').val();
    const $el = $('#id_extracto_novedades_generales');

    nvInitExtractoSelect();

    if (!idNit) {
        nvLimpiarExtractoSelect();
        return;
    }

    $el.prop('disabled', false);

    // Si venimos de edición y hay un documento guardado, lo dejamos como opción seleccionada
    // (el Select2 ajax no lo tendrá en su lista hasta que se busque, así que lo inyectamos).
    if (documentoPreseleccionado) {
        const yaExiste = $el.find(`option[value="${documentoPreseleccionado}"]`).length > 0;
        if (!yaExiste) {
            const doc = String(documentoPreseleccionado).split('%').pop();
            $el.append(new Option(`Documento ${doc}`, documentoPreseleccionado, false, false));
        }
        $el.val(documentoPreseleccionado).trigger('change');

        // Traer el objeto completo del extracto preseleccionado para mostrar su saldo
        nvTraerExtractoPorId(documentoPreseleccionado);
    } else {
        nvExtractoSeleccionado = null;
        nvPintarResumenExtracto();
    }
}

function nvTraerExtractoPorId(documentoRef) {
    const idNit = $('#id_empleado_novedades_generales').val();
    if (!idNit || !documentoRef) return;

    $.ajax({
        url: 'api/extracto',
        method: 'GET',
        headers: headers,
        dataType: 'json',
        data: {
            id_tipo_cuenta: [3, 7],
            id_cuenta: nvConceptoIdCuenta,
            id_nit: idNit,
            _type: 'query'
        }
    }).done(res => {
        const items = res.data || [];
        const match = items.find(it => `${it.id_cuenta}%${it.documento_referencia}` === documentoRef);
        if (match) {
            nvExtractoSeleccionado = {
                id: `${match.id_cuenta}%${match.documento_referencia}`,
                text: `Documento ${match.documento_referencia}`,
                documento_referencia: match.documento_referencia,
                cuenta: match.cuenta,
                nombre_cuenta: match.nombre_cuenta,
                fecha_manual: match.fecha_manual,
                saldo: Number(match.saldo || 0)
            };
            nvPintarResumenExtracto();
        }
    });
}

function nvInitExtractoSelect() {
    const $el = $('#id_extracto_novedades_generales');
    if (!$el.length || $el.data('select2')) return; // ya inicializado

    const commonLang = {
        noResults: () => "No hay resultado",
        searching: () => "Buscando...",
        inputTooShort: () => "Introduce 1 o más caracteres"
    };

    $el.select2({
        theme: 'bootstrap-5',
        width: '100%',
        dropdownParent: $('#novedadesGeneralesFormModal'),
        allowClear: false,
        placeholder: 'Selecciona el documento del préstamo',
        language: commonLang,
        ajax: {
            url: 'api/extracto',
            headers: headers,
            dataType: 'json',
            delay: 250,
            data: (params) => ({
                id_tipo_cuenta: [3, 7],
                id_cuenta: nvConceptoIdCuenta,
                id_nit: $('#id_empleado_novedades_generales').val(),
                _type: 'query',
                search: params.term
            }),
            processResults: (res) => ({
                results: (res.data || []).map(it => ({
                    id: `${it.id_cuenta}%${it.documento_referencia}`,
                    text: `Documento ${it.documento_referencia}`,
                    documento_referencia: it.documento_referencia,
                    cuenta: it.cuenta,
                    nombre_cuenta: it.nombre_cuenta,
                    fecha_manual: it.fecha_manual,
                    saldo: Number(it.saldo || 0)
                }))
            })
        },
        templateResult: nvFormatExtracto,
        templateSelection: nvFormatExtractoSeleccion
    });

    // Guardar el objeto completo al seleccionar y pintar el resumen
    $el.on('select2:select', function (e) {
        const item = e.params.data;
        nvExtractoSeleccionado = item || null;
        nvPintarResumenExtracto();
    });

    // Limpiar estado al deseleccionar
    $el.on('select2:unselect', function () {
        nvExtractoSeleccionado = null;
        nvPintarResumenExtracto();
    });
}

function nvFormatExtracto(item) {
    if (item.loading) return item.text;
    if (!item.id) return item.text;

    const saldo = Number(item.saldo || 0).toLocaleString('es-CO', {
        style: 'currency', currency: 'COP', maximumFractionDigits: 0
    });

    return $(`
        <div class="row g-0 align-items-center">
            <div class="col-8">
                <div class="fw-semibold" style="font-size:12px;">Documento ${esc(item.documento_referencia)}</div>
                <div class="small text-muted">${esc(item.cuenta || '')} ${esc(item.nombre_cuenta || '')} · ${esc(String(item.fecha_manual || '').slice(0, 10))}</div>
            </div>
            <div class="col-4 text-end">
                <div class="fw-bold" style="font-size:12px; font-variant-numeric: tabular-nums;">${esc(saldo)}</div>
            </div>
        </div>
    `);
}

function nvFormatExtractoSeleccion(item) {
    if (!item.id) return item.text || '';

    const saldo = Number(item.saldo || 0).toLocaleString('es-CO', {
        style: 'currency', currency: 'COP', maximumFractionDigits: 0
    });

    // En la selección mostramos documento + saldo (una sola línea, compacta)
    return $(`
        <span>
            <strong>Doc. ${esc(item.documento_referencia)}</strong>
            <span class="text-muted"> · ${esc(item.cuenta || '')} ${esc(item.nombre_cuenta || '')}</span>
            <span class="fw-bold" style="font-variant-numeric: tabular-nums;"> · ${esc(saldo)}</span>
        </span>
    `);
}

function nvPintarResumenExtracto() {
    const $res = $('#nvExtractoResumen');
    if (!nvExtractoSeleccionado) {
        $res.hide().empty();
        return;
    }

    const it = nvExtractoSeleccionado;
    const saldo = Number(it.saldo || 0).toLocaleString('es-CO', {
        style: 'currency', currency: 'COP', maximumFractionDigits: 0
    });

    $res
        .show()
        .html(`
            <div class="d-flex justify-content-between align-items-center gap-2">
                <div>
                    <div class="fw-semibold" style="font-size:12px;">
                        Doc. ${esc(it.documento_referencia)}
                    </div>
                    <div class="small text-muted">
                        ${esc(it.cuenta || '')} ${esc(it.nombre_cuenta || '')}
                        ${it.fecha_manual ? ' · ' + esc(String(it.fecha_manual).slice(0, 10)) : ''}
                    </div>
                </div>
                <div class="text-end">
                    <div class="small text-muted">Saldo pendiente</div>
                    <div class="fw-bold" style="font-size:14px; font-variant-numeric: tabular-nums;">${esc(saldo)}</div>
                </div>
            </div>
        `);
}

// ============================================================
// Empleados (Select2)
// ============================================================
function nvFormatEmpleado(item) {
    if (item.loading) return item.text;
    if (!item.id) return item.text;

    const urlLogo = nvUrlLogo(item.logo_nit);

    return $(`
        <div class="row g-0 align-items-center">
            <div class="col-2 d-flex justify-content-center align-items-center">
                <img src="${esc(urlLogo)}"
                     style="width:36px;height:36px;object-fit:cover;border-radius:50%;"
                     onerror="this.onerror=null;this.src='/img/sin_imagen.png';" />
            </div>
            <div class="col-10">
                <div class="fw-semibold" style="font-size:12px;">${esc(item.text)}</div>
                <div class="small text-muted">${esc(item.numero_documento || '')}</div>
            </div>
        </div>
    `);
}

function nvFormatEmpleadoSeleccion(item) {
    if (!item.id) return item.text || '';
    return item.text || item.id;
}

// ============================================================
// RESUMEN EN VIVO
// ============================================================
function actualizarResumenNovedad() {
    const empleadoData = $('#id_empleado_novedades_generales').select2('data')[0];
    $('#summaryEmpleado').text(empleadoData ? empleadoData.text : '—');

    const conceptoData = $('#id_concepto_novedades_generales').select2('data')[0];
    $('#summaryConcepto').text(conceptoData ? conceptoData.text : '—');

    const fd = $('#fecha_desde_novedades_generales').val();
    const fh = $('#fecha_hasta_novedades_generales').val();
    const hd = $('#hora_desde_novedades_generales').val();
    const hh = $('#hora_hasta_novedades_generales').val();
    let dur = '—';
    if (hd && hh) {
        const horas = diffHoras(hd, hh);
        if (horas > 0) {
            dur = `${horas.toFixed(2)} h`;
            $('#horasResumen').show();
            $('#horasResumenValor').text(horas.toFixed(2));
        } else {
            $('#horasResumen').hide();
        }
    } else {
        $('#horasResumen').hide();
    }
    if (dur === '—' && fd && fh) {
        const d1 = new Date(fd), d2 = new Date(fh);
        const dias = Math.round((d2 - d1) / 86400000) + 1;
        if (dias > 0) dur = `${dias} día(s)`;
    }
    $('#summaryDuracion').text(dur);
}

// ============================================================
// EVENTOS
// ============================================================
function bindEventosNovedades() {
    // 🔑 Limpia TODOS los handlers previos de este módulo (evita duplicados al re-montar)
    $(document).off('.nvGeneral');

    $(document).on('click.nvGeneral', '#createNovedadGeneral', function () {
        clearFormNovedadesGenerales();
        $("#novedadesGeneralesFormModal").modal('show');
    });

    $(document).on('change.nvGeneral', '#id_concepto_novedades_generales', function () {
        const novedadGeneral = $('#id_concepto_novedades_generales').select2('data')[0];
        if (!novedadGeneral) return;
        mostrarDatosNovedadesGenerales(novedadGeneral);
    });

    $(document).on('change.nvGeneral input.nvGeneral',
        '#id_empleado_novedades_generales, #id_concepto_novedades_generales, ' +
        '#fecha_desde_novedades_generales, #fecha_hasta_novedades_generales, ' +
        '#hora_desde_novedades_generales, #hora_hasta_novedades_generales',
        function () {
            sincronizarUnidadesConHoras();
            actualizarResumenNovedad();
        });

    $(document).on('change.nvGeneral', '#unidades_novedades_generales', function () {
        sincronizarHorasConUnidades();
        actualizarResumenNovedad();
    });

    $(document).on('click.nvGeneral', '.btn-set-hoy', function () {
        const t = $(this).data('target');
        $('#' + t).val(fechaHoyISO()).trigger('change');
        actualizarResumenNovedad();
    });

    $(document).on('click.nvGeneral', '.btn-set-ayer', function () {
        const t = $(this).data('target');
        const d = new Date(); d.setDate(d.getDate() - 1);
        $('#' + t).val(`${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())}`).trigger('change');
        actualizarResumenNovedad();
    });

    $(document).on('click.nvGeneral', '.btn-set-lunes', function () {
        const t = $(this).data('target');
        const d = new Date();
        const day = d.getDay();
        const diff = (day === 0 ? 6 : day - 1);
        d.setDate(d.getDate() - diff);
        $('#' + t).val(`${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())}`).trigger('change');
        actualizarResumenNovedad();
    });

    $(document).on('click.nvGeneral', '.btn-copy-fecha', function () {
        const from = $('#' + $(this).data('from')).val();
        $('#' + $(this).data('to')).val(from).trigger('change');
        actualizarResumenNovedad();
    });

    $(document).on('click.nvGeneral', '.btn-hora-now', function () {
        const t = $(this).data('target');
        $('#' + t).val(horaAhoraHHMM()).trigger('change');
        sincronizarUnidadesConHoras();
        actualizarResumenNovedad();
    });

    $(document).on('click.nvGeneral', '.btn-hora-set', function () {
        const t = $(this).data('target');
        $('#' + t).val($(this).data('hora')).trigger('change');
        sincronizarUnidadesConHoras();
        actualizarResumenNovedad();
    });

    $(document).on('click.nvGeneral', '.btn-add-hora', function () {
        const t = $(this).data('target');
        const min = parseInt($(this).data('min'));
        const hd = $('#hora_desde_novedades_generales').val();
        if (!hd) return;
        $('#' + t).val(sumarMinutos(hd, min)).trigger('change');
        sincronizarUnidadesConHoras();
        actualizarResumenNovedad();
    });

    $(document).on('click.nvGeneral', '.btn-copy-hora', function () {
        const from = $('#' + $(this).data('from')).val();
        $('#' + $(this).data('to')).val(from).trigger('change');
        sincronizarUnidadesConHoras();
        actualizarResumenNovedad();
    });

    $(document).on('keydown.nvGeneral', function (e) {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
            if ($('#novedadesGeneralesFormModal').is(':visible')) {
                e.preventDefault();
                if ($('#saveNovedadesGenerales').is(':visible')) {
                    $('#saveNovedadesGenerales').click();
                } else if ($('#updateNovedadesGenerales').is(':visible')) {
                    $('#updateNovedadesGenerales').click();
                }
            }
        }
    });

    $(document).on('click.nvGeneral', '#saveNovedadesGenerales', function () {
        const form = document.querySelector('#NovedadesGeneralesForm');

        if (!form.checkValidity()) {
            form.classList.add('was-validated');
            const firstInvalid = form.querySelector(':invalid');
            if (firstInvalid) firstInvalid.focus();
            return;
        }

        const formDataObj = Object.fromEntries(new FormData(form).entries());

        $("#saveNovedadesGenerales").hide();
        $("#updateNovedadesGenerales").hide();
        $("#saveNovedadesGeneralesLoading").show();

        $.ajax({
            url: base_url + 'novedades-generales',
            method: 'POST',
            data: JSON.stringify(formDataObj),
            headers: headers,
            dataType: 'json',
        }).done((res) => {
            if (res.success) {
                clearFormNovedadesGenerales();
                $("#saveNovedadesGenerales").show();
                $("#saveNovedadesGeneralesLoading").hide();
                $("#novedadesGeneralesFormModal").modal('hide');
                novedades_generales_table.ajax.reload();
                agregarToast('exito', 'Creación exitosa', 'Novedad general creada con éxito!', true);
            }
        }).fail((err) => {
            $('#saveNovedadesGenerales').show();
            $('#saveNovedadesGeneralesLoading').hide();
            const msg = err.responseJSON?.message || 'Error desconocido';
            agregarToast('error', 'Creación errada', arreglarMensajeError(msg));
        });
    });

    $(document).on('click.nvGeneral', '#updateNovedadesGenerales', function () {
        const form = document.querySelector('#NovedadesGeneralesForm');

        if (!form.checkValidity()) {
            form.classList.add('was-validated');
            const firstInvalid = form.querySelector(':invalid');
            if (firstInvalid) firstInvalid.focus();
            return;
        }

        const formDataObj = Object.fromEntries(new FormData(form).entries());

        $("#saveNovedadesGenerales").hide();
        $("#updateNovedadesGenerales").hide();
        $("#saveNovedadesGeneralesLoading").show();

        $.ajax({
            url: base_url + 'novedades-generales',
            method: 'PUT',
            data: JSON.stringify(formDataObj),
            headers: headers,
            dataType: 'json',
        }).done((res) => {
            if (res.success) {
                clearFormNovedadesGenerales();
                $("#saveNovedadesGenerales").show();
                $("#saveNovedadesGeneralesLoading").hide();
                $("#novedadesGeneralesFormModal").modal('hide');
                novedades_generales_table.ajax.reload();
                agregarToast('exito', 'Actualización exitosa', 'Novedad general actualizada con éxito!', true);
            }
        }).fail((err) => {
            $('#saveNovedadesGenerales').show();
            $('#saveNovedadesGeneralesLoading').hide();
            const msg = err.responseJSON?.message || 'Error desconocido';
            agregarToast('error', 'Actualización errada', arreglarMensajeError(msg));
        });
    });

    $(document).on('change.nvGeneral', '#id_empleado_novedades_generales_filter', () => novedades_generales_table.ajax.reload());
    $(document).on('change.nvGeneral', '#id_periodo_pago_novedades_generales_filter', () => novedades_generales_table.ajax.reload());
    $(document).on('change.nvGeneral', '#id_concepto_novedades_generales_filter', () => novedades_generales_table.ajax.reload());

    // Eventos de rangos / extractos / guardado de rango
    $(document).on('click.nvGeneral', '.btn-nv-rango', function () {
        nvAplicarRango($(this).data('d'), $(this).data('h'));
    });

    $(document).on('change.nvGeneral',
        '#fecha_desde_novedades_generales, #hora_desde_novedades_generales, #hora_hasta_novedades_generales, #unidades_novedades_generales',
        function () {
            setTimeout(() => { nvAjustarFechaFin(); nvAvisar(); actualizarResumenNovedad(); });
        });

    $(document).on('change.nvGeneral', '#id_empleado_novedades_generales', function () {
        if ($('#div-id_extracto_novedades_generales').is(':visible')) {
            $('#id_extracto_novedades_generales').val(null).trigger('change');
            nvCargarExtractos();
        }
    });

    $(document).on('change.nvGeneral', '#id_concepto_novedades_generales', function () {
        if ($(this).val()) return;
        nvTipo = null;
        nvPeticion++;
        $('#nvRangos').empty();
        nvLimpiarExtractoSelect();
        $('#nvAviso, #div-id_extracto_novedades_generales').hide();
    });

    $(document).on('click.nvGeneral', '#saveNovedadesGenerales, #updateNovedadesGenerales', function () {
        const d = $('#hora_desde_novedades_generales').val();
        const h = $('#hora_hasta_novedades_generales').val();
        if (!NV_HORAS.includes(nvTipo) || !d || !h) return;
        try { localStorage.setItem(`nv_rango_${nvConcepto}`, JSON.stringify([d, h])); } catch (e) {}
    });
}