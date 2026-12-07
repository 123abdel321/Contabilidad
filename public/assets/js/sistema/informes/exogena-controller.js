let exogenaTable = null;
let exogenaId = null;
let exogenaPolling = null;

const ESTADO_GENERANDO = 1;
const fmtMonto = new Intl.NumberFormat('ja-JP', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

const esc = (s) => $('<div>').text(s ?? '').html();

function comboExogenaFiltro(selector, url, extra = () => ({})) {
    return $(selector).select2({
        theme: 'bootstrap-5',
        allowClear: true,
        placeholder: 'Seleccionar',
        language: { noResults: () => 'No hay resultado', searching: () => 'Buscando..' },
        ajax: {
            url: url,
            headers: headers,
            dataType: 'json',
            delay: 250,
            data: (p) => ({ q: p.term, ...extra() }),
            processResults: (d) => ({ results: d.data }),
        },
    });
}

function exogenaInit() {
    // Años: del actual hacia atrás
    const actual = new Date().getFullYear();
    for (let y = actual; y >= actual - 6; y--) {
        $('#id_year_exogena').append(new Option(y, y, false, y === actual - 1));
    }

    comboExogenaFiltro('#id_formato_exogena', 'api/exogena/formato');
    comboExogenaFiltro('#id_concepto_exogena', 'api/exogena/concepto',
        () => ({ id_exogena_formato: $('#id_formato_exogena').val() }));
    comboExogenaFiltro('#id_nit_exogena', 'api/nit/combo-nit'); // <- usa tu endpoint real de NITs

    $('#id_concepto_exogena').prop('disabled', true);

    // El concepto depende del formato
    $('#id_formato_exogena').on('change', function () {
        $('#id_concepto_exogena').empty().val(null).trigger('change').prop('disabled', !$(this).val());
    });

    $('#generarExogena').on('click', generarExogena);
}

/* ---------- Generar ---------- */
function setBuscando(buscando) {
    $('#generarExogena').toggle(!buscando);
    $('#generarExogenaLoading').toggle(buscando);
}

function generarExogena() {
    const form = document.getElementById('exogenaFilterForm');
    if (!$('#id_year_exogena').val() || !$('#id_formato_exogena').val()) {
        form.classList.add('was-validated');
        agregarToast('error', 'Faltan datos', 'El año y el formato son obligatorios.');
        return;
    }

    setBuscando(true);
    detenerPolling();

    $.ajax({
        url: base_url + 'exogena',
        method: 'GET',
        headers: headers,
        data: {
            year:        $('#id_year_exogena').val(),
            id_formato:  $('#id_formato_exogena').val(),
            id_concepto: $('#id_concepto_exogena').val() || null,
            id_nit:      $('#id_nit_exogena').val() || null,
        },
        dataType: 'json',
    })
        .done((res) => {
            exogenaId = res.id;
            $('#exogena-estado').text(res.time ? `Generando desde ${res.time}` : 'Generando informe...');
            iniciarPolling();
        })
        .fail((err) => {
            setBuscando(false);
            agregarToast('error', 'No se pudo generar', arreglarMensajeError(err.responseJSON?.message));
        });
}

/* ---------- Consultar mientras se genera ---------- */
function iniciarPolling() {
    const consultar = () => {
        $.ajax({ url: base_url + 'exogena/estado', headers: headers, data: { id: exogenaId }, dataType: 'json' })
            .done((res) => {
                if (res.estado === ESTADO_GENERANDO) return; // sigue generando

                detenerPolling();
                setBuscando(false);

                if (res.estado === 0) {
                    $('#exogena-estado').text('El informe terminó con error.');
                    agregarToast('error', 'Informe con error', 'Revisa el log del servidor o vuelve a generar.');
                    return;
                }
                cargarInforme();
            })
            .fail(() => { detenerPolling(); setBuscando(false); });
    };

    consultar();
    exogenaPolling = setInterval(consultar, 4000);
}

function detenerPolling() {
    if (exogenaPolling) clearInterval(exogenaPolling);
    exogenaPolling = null;
}

/* ---------- Cargar informe (tabla dinámica) ---------- */
function cargarInforme() {
    // Primera llamada pequeña: trae el formato para saber qué columnas mostrar
    $.ajax({
        url: base_url + 'exogena-show',
        headers: headers,
        data: { id: exogenaId, start: 0, length: 1, draw: 0 },
        dataType: 'json',
    })
        .done((res) => {
            if (!res.formato_data) {
                agregarToast('error', 'Sin formato', 'El informe no tiene un formato asociado.');
                return;
            }
            construirTabla(res.formato_data);
            $('#exogena-titulo').text(`Formato ${res.formato_data.formato}`);
            $('#exogena-estado').text(`${res.iTotalRecords} registros`);
        })
        .fail((err) => agregarToast('error', 'Error', arreglarMensajeError(err.responseJSON?.message)));
}

function columnaTexto(titulo, data, visible = true) {
    return { title: titulo, data: data, visible: visible, render: (d, t) => (t === 'display' ? esc(d) : d) };
}

function construirTabla(f) {
    if (exogenaTable) {
        exogenaTable.destroy();
        $('#ExogenaInformeTable').empty();
    }

    const columns = [
        columnaTexto('Concepto', 'concepto'),
        columnaTexto('Cuenta', 'cuenta'),
    ];

    if (f.tipo_documento)       columns.push(columnaTexto('Tipo documento', 'tipo_documento'));
    if (f.numero_documento)     columns.push(columnaTexto('Número documento', 'numero_documento'));
    if (f.digito_verificacion)  columns.push(columnaTexto('D.V.', 'digito_verificacion'));
    columns.push(columnaTexto('Nombre / Razón social', 'nombre_completo'));
    if (f.direccion)            columns.push(columnaTexto('Dirección', 'direccion'));
    if (f.departamento)         columns.push(columnaTexto('Departamento', 'departamento'));
    if (f.municipio)            columns.push(columnaTexto('Municipio', 'municipio'));
    if (f.pais)                 columns.push(columnaTexto('País', 'pais'));

    // Columnas de valores del formato
    f.columnas.forEach((c) => {
        columns.push({
            title: c.nombre,
            data: c.columna,                       // nombre del campo en inf_exogena_detalles
            className: 'text-end',
            defaultContent: '0',
            render: (d, t) => {
                if (t !== 'display') return d;
                const n = parseFloat(d);
                return isNaN(n) ? '' : `<span class="${n === 0 ? 'text-muted' : ''}">${fmtMonto.format(n)}</span>`;
            },
        });
    });

    exogenaTable = $('#ExogenaInformeTable').DataTable({
        pageLength: 50,
        dom: 'Brtip',
        serverSide: true,
        processing: true,
        responsive: false,
        ordering: false,
        scrollX: true,
        language: lenguajeDatatable,
        columns: columns,
        ajax: {
            type: 'GET',
            headers: headers,
            url: base_url + 'exogena-show',
            data: (d) => { d.id = exogenaId; },
        },
    });
}