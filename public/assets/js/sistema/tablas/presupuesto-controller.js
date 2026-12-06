/* =========================================================
 * Presupuesto – módulo completo
 * - Servidor como fuente de verdad
 * - Editor de celda único con delegación
 * - Copiar enero a todos los meses
 * - Pegar desde Excel (Ctrl+V)
 * ========================================================= */

const MESES = [
    'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio',
    'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre',
];
const CAMPOS = ['presupuesto', ...MESES];

const LOCALE    = 'ja-JP';
const fmt       = new Intl.NumberFormat(LOCALE, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const fmtInput  = new Intl.NumberFormat(LOCALE, { maximumFractionDigits: 2 });
const fmtEntero = new Intl.NumberFormat(LOCALE);

let presupuestoTable   = null;
let presupuestoActual  = null;
let searchValuePresupuesto = '';
let pendingFocus       = null;

const num = (v) => parseFloat(v) || 0;
const esc = (s) => $('<div>').text(s ?? '').html();
const tipoFila = (r) => (r.auxiliar == 2 ? 'total' : r.auxiliar == 1 ? 'hoja' : 'padre');

function puedeEditar(row) {
    const t = tipoFila(row);
    if (t === 'total') return false;
    return t === 'hoja' ? !row.es_grupo : !!row.es_grupo;
}

function obtenerFila(id) {
    return presupuestoTable.rows().data().toArray().find((r) => r.id == id);
}

function siguienteCampo(campo) {
    const i = CAMPOS.indexOf(campo);
    return i >= 0 && i < CAMPOS.length - 1 ? CAMPOS[i + 1] : null;
}

function claseNumero(v) {
    const n = num(v);
    return n === 0 ? 'is-zero' : n < 0 ? 'is-neg' : '';
}

/* ---------- Columnas ---------- */
function columnaMonto(campo) {
    return {
        data: campo,
        className: 'dt-body-right',
        render: (d, type, row) => {
            if (type !== 'display') return d;

            const valor = fmt.format(num(d));
            const t     = tipoFila(row);

            if (t === 'total') return valor;
            if (t === 'hoja' && row.es_grupo) return '';

            return puedeEditar(row)
                ? `<div class="cell-edit ${claseNumero(d)}" data-id="${row.id}" data-campo="${campo}" title="Clic para editar">${valor}</div>`
                : `<span class="${claseNumero(d)}">${valor}</span>`;
        },
    };
}

function columnaDiferencia() {
    return {
        data: 'diferencia',
        className: 'dt-body-right',
        render: (d, type, row) => {
            if (type !== 'display') return d;

            const t = tipoFila(row);
            if (t === 'hoja' && row.es_grupo) return '';

            const v = num(d);
            if (t === 'total') return fmt.format(v);
            if (Math.abs(v) < 0.005) return '<span class="dif dif-ok"><i class="fa fa-check"></i></span>';

            return `<span class="dif ${v < 0 ? 'dif-neg' : 'dif-pos'}">${fmt.format(v)}</span>`;
        },
    };
}

function columnaAcciones() {
    return {
        data: null,
        className: 'dt-body-center',
        orderable: false,
        searchable: false,
        defaultContent: '',
        render: (d, type, row) => {
            if (type !== 'display' || !puedeEditar(row)) return '';
            return `<button type="button" class="btn-fila btn-copiar" data-id="${row.id}"
                            title="Copiar enero a todos los meses"><i class="fa fa-files-o"></i></button>`;
        },
    };
}

/* ---------- Init ---------- */
function presupuestoInit() {
    presupuestoTable = $('#presupuestoTable').DataTable({
        pageLength: 50,
        dom: 'r<"ppto-scroll"t><"ppto-foot"ip>',
        responsive: false,
        processing: false,
        serverSide: true,
        deferLoading: 0,
        language: lenguajeDatatable,
        ordering: false,
        autoWidth: false,
        ajax: {
            type: 'GET',
            headers: headers,
            url: base_url + 'presupuesto',
            data: (d) => {
                d.periodo = $('#periodo_presupuesto').val();
                d.tipo    = $('#tipo_presupuesto').val();
                d.search  = searchValuePresupuesto;
            },
        },
        createdRow: (row, d) => {
            const t = tipoFila(d);
            $(row).addClass('r-' + t);

            if (t === 'hoja' && d.es_grupo) $(row).addClass('r-grupo');
            else if (t === 'padre' && d.es_grupo) $(row).addClass('r-grupo');
            else if (t !== 'total' && Math.abs(num(d.diferencia)) >= 0.005) $(row).addClass('r-diff');
        },
        columns: [
            {
                data: 'cuenta',
                render: (d, type, row) => {
                    if (type !== 'display' || tipoFila(row) !== 'padre') return esc(d);

                    return `<div style="display:flex;align-items:center;gap:6px;">
                        <div class="form-check form-switch m-0 p-0" title="Agrupar: el padre manda sobre sus cuentas">
                            <input class="form-check-input chk-grupo m-0" type="checkbox"
                                   data-id="${row.id}" ${row.es_grupo ? 'checked' : ''}>
                        </div>${esc(d)}</div>`;
                },
            },
            { data: 'nombre', render: (d, type) => (type === 'display' ? `<span title="${esc(d)}">${esc(d)}</span>` : d) },
            columnaMonto('presupuesto'),
            columnaDiferencia(),
            ...MESES.map(columnaMonto),
            columnaAcciones(),
        ],
    });

    $('#periodo_presupuesto, #tipo_presupuesto').on('change', () => reloadPresupuesto());

    // Tipo segmentado
    $('.ppto-segment').on('click', 'button', function () {
        $('.ppto-segment button').removeClass('active');
        $(this).addClass('active');
        $('#tipo_presupuesto').val($(this).data('tipo')).trigger('change');
    });

    // Edición con un solo clic
    $('#presupuestoTable tbody').on('click', '.cell-edit', function () {
        abrirEditor(this);
    });

    // Presupuesto general (cabecera)
    $('#valor_presupuesto')
        .on('change', actualizarValorPresupuesto)
        .on('keydown', (e) => {
            if (e.key === 'Enter') setTimeout(() => $('#searchInputInmuebles').focus(), 10);
        });

    // Buscar
    $('#searchInputInmuebles').on('keydown', searchPresupuesto);

    reloadPresupuesto();
}

/* ---------- Recarga ---------- */
function reloadPresupuesto(mantenerPagina = false) {
    $('#generarPresupuestoLoading').show();

    presupuestoTable.ajax.reload((res) => {
        presupuestoActual = res.presupuesto;
        const existe = !!res.presupuesto;

        $('#generarPresupuestoLoading').hide();
        $('#ppto-empty').toggle(!existe);
        $('#ppto-content').toggle(existe);

        if (existe) {
            actualizarCabecera(res.presupuesto.presupuesto, res.totales);
            presupuestoTable.columns.adjust();
        }

        if (pendingFocus) {
            const { id, campo } = pendingFocus;
            pendingFocus = null;

            const celda = document.querySelector(`.cell-edit[data-id="${id}"][data-campo="${campo}"]`);
            if (celda) abrirEditor(celda);
        }
    }, !mantenerPagina);
}

function setBarra(selector, pct) {
    $(selector)
        .css('width', Math.min(pct, 100) + '%')
        .toggleClass('over', pct > 100);
}

function actualizarCabecera(presupuesto, totales) {
    const objetivo = num(presupuesto);
    const asignado = num(totales?.presupuesto);
    const meses    = MESES.reduce((s, m) => s + num(totales?.[m]), 0);

    $('#valor_presupuesto').val(fmtEntero.format(objetivo));
    $('#kpi_asignado').text(fmt.format(asignado));
    $('#kpi_meses').text(fmt.format(meses));

    const pctAsignado = objetivo ? (asignado / objetivo) * 100 : 0;
    const pctMeses    = asignado ? (meses / asignado) * 100 : 0;

    setBarra('#kpi_asignado_bar', pctAsignado);
    setBarra('#kpi_meses_bar', pctMeses);
    $('#kpi_asignado_pct').text(`${pctAsignado.toFixed(0)}% del objetivo`);
    $('#kpi_meses_pct').text(`${pctMeses.toFixed(0)}% de lo asignado`);

    // Estado
    const dif = objetivo - asignado;
    const $b  = $('#kpi_estado').removeClass('ok warn bad');
    let txt   = '';

    if (Math.abs(dif) < 0.005 && Math.abs(asignado - meses) < 0.005) {
        $b.addClass('ok').text('Cuadrado');
        txt = 'Objetivo, cuentas y meses coinciden.';
    } else if (dif > 0) {
        $b.addClass('warn').text('Por asignar');
        txt = `Faltan ${fmt.format(dif)} para llegar al objetivo.`;
    } else if (dif < 0) {
        $b.addClass('bad').text('Excede el objetivo');
        txt = `Te pasas por ${fmt.format(Math.abs(dif))}.`;
    } else {
        $b.addClass('warn').text('Meses sin cuadrar');
        txt = `Hay ${fmt.format(Math.abs(asignado - meses))} de diferencia entre lo asignado y los meses.`;
    }

    $('#kpi_estado_txt').text(txt);
}

/* ---------- Editor de celda ---------- */
function abrirEditor(div) {
    if (div.querySelector('input')) return;

    const id    = $(div).data('id');
    const campo = $(div).data('campo');
    const row   = obtenerFila(id);

    if (!row || !puedeEditar(row)) return;

    const input = document.createElement('input');
    input.type      = 'text';
    input.className = 'form-control form-control-sm text-align-right';
    input.style.paddingRight = '5px';
    input.value     = fmtInput.format(num(row[campo]));

    div.innerHTML = '';
    div.appendChild(input);
    input.focus();
    input.select();

    let cerrado = false;

    const cerrar = (accion) => {
        if (cerrado) return;
        cerrado = true;

        const valor    = stringToNumberFloat(input.value);
        const original = num(row[campo]);

        div.textContent = fmt.format(original);

        const sinCambios = accion === 'cancelar' || valor === original;

        if (sinCambios) {
            if (accion === 'siguiente') abrirSiguiente(id, campo);
            return;
        }

        guardarCelda(row, campo, valor, accion === 'siguiente');
    };

    input.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            cerrar('siguiente');
        } else if (e.key === 'Escape') {
            cerrar('cancelar');
        }
    });

    input.addEventListener('keyup', () => formatCurrency($(input)));
    input.addEventListener('blur', () => cerrar('guardar'));

    // Pegado desde Excel
    input.addEventListener('paste', (e) => {
        const texto  = (e.clipboardData || window.clipboardData).getData('text');
        const limpio = texto.replace(/\r?\n$/, '');

        if (!/[\t\n]/.test(limpio)) return; // un solo valor: pegado normal

        e.preventDefault();
        cerrado = true;
        div.textContent = fmt.format(num(row[campo]));

        pegarDesdeExcel(id, campo, limpio);
    });
}

function abrirSiguiente(id, campo) {
    const next = siguienteCampo(campo);
    if (!next) return;

    const celda = document.querySelector(`.cell-edit[data-id="${id}"][data-campo="${next}"]`);
    if (celda) abrirEditor(celda);
}

/* ---------- Guardar celda ---------- */
async function guardarCelda(row, campo, valor, irSiguiente) {
    let repartir = false;

    if (campo === 'presupuesto') {
        const r = await Swal.fire({
            title: `Repartir ${fmtInput.format(valor)} en los 12 meses?`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#3085d6',
            cancelButtonColor: '#d33',
            confirmButtonText: 'Repartir',
            cancelButtonText: 'Solo cambiar total',
            reverseButtons: true,
        });

        if (r.dismiss && r.dismiss !== Swal.DismissReason.cancel) {
            return reloadPresupuesto(true);
        }

        repartir = r.value === true;
    }

    if (irSiguiente) {
        const next = siguienteCampo(campo);
        if (next) pendingFocus = { id: row.id, campo: next };
    }

    $.ajax({
        url: base_url + 'presupuesto',
        method: 'PUT',
        data: JSON.stringify({ id: row.id, campo, valor, repartir }),
        headers: headers,
        dataType: 'json',
    })
        .done(() => reloadPresupuesto(true))
        .fail((err) => {
            pendingFocus = null;
            agregarToast('error', 'Error al actualizar presupuesto', err.responseJSON?.message || '');
            reloadPresupuesto(true);
        });
}

/* ---------- Presupuesto general (cabecera) ---------- */
function actualizarValorPresupuesto() {
    if (!presupuestoActual) return;

    $('#generarPresupuestoLoading').show();

    $.ajax({
        url: base_url + 'presupuesto-valor',
        method: 'PUT',
        data: JSON.stringify({
            id_presupuesto:    presupuestoActual.id,
            valor_presupuesto: stringToNumberFloat($('#valor_presupuesto').val()),
        }),
        headers: headers,
        dataType: 'json',
    })
        .done((res) => {
            presupuestoActual = res.presupuesto;
            actualizarCabecera(res.presupuesto.presupuesto, res.totales);
        })
        .fail(() => agregarToast('error', 'Error al actualizar presupuesto', ''))
        .always(() => $('#generarPresupuestoLoading').hide());
}

/* ---------- Buscar ---------- */
function searchPresupuesto(event) {
    if (event.key !== 'Enter') return;
    searchValuePresupuesto = $('#searchInputInmuebles').val();
    reloadPresupuesto();
}

/* ---------- Agrupar / desagrupar ---------- */
$(document).on('change', '.chk-grupo', async function () {
    const chk     = this;
    const activar = chk.checked;
    const row     = obtenerFila($(chk).data('id'));

    if (!row) return;

    const r = await Swal.fire({
        title: `${activar ? 'Agrupar' : 'Desagrupar'} cuenta ${row.cuenta}?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#3085d6',
        cancelButtonColor: '#d33',
        confirmButtonText: 'Aceptar',
        reverseButtons: true,
    });

    if (r.value !== true) {
        chk.checked = !activar;
        return;
    }

    $.ajax({
        url: base_url + 'presupuesto-grupo',
        method: 'PUT',
        data: JSON.stringify({ id: row.id, es_grupo: activar }),
        headers: headers,
        dataType: 'json',
    })
        .done(() => reloadPresupuesto(true))
        .fail(() => {
            chk.checked = !activar;
            agregarToast('error', 'Error al actualizar presupuesto', '');
        });
});

/* ---------- Generar ---------- */
$(document).on('click', '#generarPresupuesto', function () {
    $('#generarPresupuesto').hide();
    $('#generarPresupuestoLoading').show();

    $.ajax({
        url: base_url + 'presupuesto',
        method: 'POST',
        data: JSON.stringify({
            periodo: $('#periodo_presupuesto').val(),
            tipo:    $('#tipo_presupuesto').val(),
        }),
        headers: headers,
        dataType: 'json',
    })
        .done(() => {
            agregarToast('exito', 'Creación exitosa', 'Presupuesto generado con exito!', true);
            reloadPresupuesto();
        })
        .fail((err) => {
            agregarToast('error', 'Creación errada', arreglarMensajeError(err.responseJSON?.message));
            $('#generarPresupuesto').show();
            $('#generarPresupuestoLoading').hide();
        });
});

/* =========================================================
 * Copiar enero a todos los meses
 * ========================================================= */
$(document).on('click', '.btn-copiar', async function () {
    const row = obtenerFila($(this).data('id'));
    if (!row || !puedeEditar(row)) return;

    const enero = num(row.enero);

    const r = await Swal.fire({
        title: 'Copiar enero a todos los meses?',
        html: `Cada mes quedará en <b>${fmt.format(enero)}</b>.<br>
               El Ppto general pasará a <b>${fmt.format(enero * 12)}</b>.`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Copiar',
        cancelButtonText: 'Cancelar',
        reverseButtons: true,
    });

    if (r.value !== true) return;

    $.ajax({
        url: base_url + 'presupuesto-copiar',
        method: 'PUT',
        data: JSON.stringify({ id: row.id }),
        headers: headers,
        dataType: 'json',
    })
        .done(() => {
            agregarToast('exito', 'Listo', 'Enero copiado a todos los meses.', true);
            reloadPresupuesto(true);
        })
        .fail((err) => agregarToast('error', 'Error al copiar', err.responseJSON?.message || ''));
});

/* =========================================================
 * Pegar desde Excel
 * ========================================================= */

/**
 * Convierte texto de Excel en número.
 * Acepta: 1,234.56 / 1.234,56 / $ 1.500.000 / (500) / "-"
 * Devuelve null si no es un número.
 */
function parseNumeroExcel(txt) {
    let s = String(txt).trim();
    if (s === '') return null;
    if (/^[-–—]$/.test(s)) return 0;

    const negativo = /^\(.*\)$/.test(s) || s.startsWith('-');
    s = s.replace(/[^\d.,]/g, '');
    if (!/\d/.test(s)) return null;

    const iPunto = s.lastIndexOf('.');
    const iComa  = s.lastIndexOf(',');
    let decimal  = null;

    if (iPunto > -1 && iComa > -1) {
        decimal = iPunto > iComa ? '.' : ',';
    } else if (iPunto > -1 || iComa > -1) {
        const sep    = iPunto > -1 ? '.' : ',';
        const partes = s.split(sep);
        if (partes.length === 2 && (partes[1].length !== 3 || partes[0] === '0')) decimal = sep;
    }

    let limpio;
    if (decimal) {
        const miles = decimal === '.' ? ',' : '.';
        limpio = s.split(miles).join('').replace(decimal, '.');
    } else {
        limpio = s.replace(/[.,]/g, '');
    }

    const n = parseFloat(limpio);
    if (isNaN(n)) return null;

    return negativo ? -n : n;
}

async function pegarDesdeExcel(idInicio, campoInicio, texto) {
    const filas     = presupuestoTable.rows({ search: 'applied' }).data().toArray();
    const filaIni   = filas.findIndex((r) => r.id == idInicio);
    const colIni    = CAMPOS.indexOf(campoInicio);
    const matriz    = texto.split(/\r?\n/).map((l) => l.split('\t'));

    const celdas   = [];
    let omitidas   = 0;
    let invalidas  = 0;

    matriz.forEach((fila, i) => {
        const destino = filas[filaIni + i];

        fila.forEach((txt, j) => {
            if (txt.trim() === '') return;

            const campo = CAMPOS[colIni + j];
            if (!destino || !campo || !puedeEditar(destino)) { omitidas++; return; }

            const valor = parseNumeroExcel(txt);
            if (valor === null || valor < 0) { invalidas++; return; }

            celdas.push({ id: destino.id, campo, valor });
        });
    });

    if (!celdas.length) {
        agregarToast('error', 'Nada que pegar', 'No hay celdas editables con valores válidos en esa posición.');
        return;
    }

    const soloTotal = celdas.every((c) => c.campo === 'presupuesto');
    const cuentas   = new Set(celdas.map((c) => c.id)).size;

    let html = `<b>${celdas.length}</b> valores en <b>${cuentas}</b> cuentas.`;
    if (omitidas)  html += `<br><small>${omitidas} celdas se omiten (filas no editables o fuera de la página).</small>`;
    if (invalidas) html += `<br><small>${invalidas} valores no son números válidos y se omiten.</small>`;

    const r = await Swal.fire({
        title: 'Pegar desde Excel?',
        html,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: soloTotal ? 'Pegar y repartir en 12 meses' : 'Pegar',
        cancelButtonText:  soloTotal ? 'Solo pegar el total' : 'Cancelar',
        reverseButtons: true,
    });

    if (r.dismiss && (!soloTotal || r.dismiss !== Swal.DismissReason.cancel)) return;

    const repartir = soloTotal && r.value === true;

    $.ajax({
        url: base_url + 'presupuesto-pegar',
        method: 'PUT',
        data: JSON.stringify({ celdas, repartir }),
        headers: headers,
        dataType: 'json',
    })
        .done((res) => {
            agregarToast('exito', 'Pegado exitoso', `${res.data.actualizadas} celdas actualizadas.`, true);
            reloadPresupuesto(true);
        })
        .fail((err) => {
            agregarToast('error', 'Error al pegar', err.responseJSON?.message || '');
            reloadPresupuesto(true);
        });
}

/* ---------- Formato moneda en inputs sueltos ---------- */
$("input[data-type='currency']").on({
    keyup: function (event) {
        if ((event.keyCode >= 96 && event.keyCode <= 105) ||
            event.keyCode == 110 ||
            event.keyCode == 8 ||
            event.keyCode == 46) {
            formatCurrency($(this));
        }
    },
    blur: function () {
        formatCurrency($(this), 'blur');
    },
});