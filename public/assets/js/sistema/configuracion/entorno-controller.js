
var tokenEco = "";
var $comboClienteVentas = null;
var $comboComprobanteNomina = null;
var $comboComprobanteParafiscales = null;
var $comboComprobanteSeguridadSocial = null;
var $comboComprobantePrestacionesSociales = null;
var quill = null; 

function entornoInit() {
    initQuillEntorno();
    cargarPopoverGeneral();
    cargarVariablesDeEntorno();
    cargarSelect2VariablesDeEntorno();
}

function initQuillEntorno() {
    var cont = document.getElementById('editor-container');
    if (!cont) {
        console.warn('[entorno] #editor-container no existe todavía');
        return;
    }

    if (window.__quillEntorno && window.__quillEntorno.root === cont) {
        quill = window.__quillEntorno;
        return;
    }

    quill = new Quill(cont, {
        theme: 'snow',
        placeholder: 'Escribe algo aquí...',
        modules: {
            toolbar: [['bold', 'italic', 'underline'],
                      [{ 'list': 'ordered' }, { 'list': 'bullet' }],
                      ['link']]
        }
    });
    window.__quillEntorno = quill;
}

// ✅ AÑADIR ESTA FUNCIÓN
function entornoDestroy() {
    if (quill) {
        try { quill.root.innerHTML = ''; } catch (e) {}
    }
    quill = null;
    window.__quillEntorno = null;
    $comboCiudadFe = null;
}

function cargarVariablesDeEntorno() {
    for (let index = 0; index < variablesEntorno.length; index++) {
        const variable = variablesEntorno[index];

        const checksEntorno = [
            'iva_incluido',
            'capturar_documento_descuadrado',
            'validar_salto_consecutivos',
            'vendedores_ventas',
            'ubicacion_maximoph',
            'fecha_ultimo_cierre',
            'no_exonerado_parafiscales',
            'recordar_ultimo_precio_venta',
            'precio_ponderado',
            'precios_multiples_venta',
        ];

        const select2Comprobantes = [
            'id_comprobante_nomina',
            'id_comprobante_parafiscales',
            'id_comprobante_seguridad_social',
            'id_comprobante_prestaciones_sociales',
        ];

        checksEntorno.forEach(entorno => {
            if (variable.nombre == entorno) {
                if (variable.valor == '1') $('#'+entorno).prop('checked', true);
                else $('#'+entorno).prop('checked', false);
            }
        });

        select2Comprobantes.forEach(entorno => {
            if (variable.nombre == entorno) {
                if (variable.comprobante) {
                    const dataComprobante = {
                        id: variable.comprobante.id,
                        text: variable.comprobante.codigo + ' - ' + variable.comprobante.nombre
                    };
                    const newOption = new Option(dataComprobante.text, dataComprobante.id, false, false);
                    $('#'+entorno).append(newOption).val(dataComprobante.id).trigger('change');
                }
            }
        });

        if (variable.nombre == 'id_cliente_venta_defecto') {
            if (variable.nit) {
                const dataCliente = {
                    id: variable.nit.id,
                    text: variable.nit.numero_documento + ' - ' + variable.nit.nombre_completo
                };
                const newOption = new Option(dataCliente.text, dataCliente.id, false, false);
                $('#id_cliente_venta_defecto').append(newOption).val(dataCliente.id).trigger('change');
            }
        }

        if (variable.nombre == 'eco_login') {
            tokenEco = variable.valor
        }

        if (variable.nombre == 'valor_uvt') {
            $('#valor_uvt').val(variable.valor);
            continue;
        }

        if (variable.nombre == 'porcentaje_iva_aiu') {
            $('#porcentaje_iva_aiu').val(variable.valor);
            continue;
        }

        if (variable.nombre == 'fecha_ultimo_cierre') {
            $('#fecha_ultimo_cierre').val(variable.valor);
            continue;
        }

        if (variable.nombre == 'redondeo_gastos') {
            $('#redondeo_gastos').val(variable.valor);
            continue;
        }

        if (variable.nombre == 'redondeo_nomina') {
            $('#redondeo_nomina').val(variable.valor);
            continue;
        }

        if (variable.nombre == 'cuenta_utilidad') {
            $('#cuenta_utilidad').val(variable.valor);
            continue;
        }

        if (variable.nombre == 'cuenta_perdida') {
            $('#cuenta_perdida').val(variable.valor);
            continue;
        }

        if (variable.nombre == 'observacion_venta') {
            if (quill && quill.root) {
                quill.root.innerHTML = variable.valor || '';
            } else {
                console.warn('[entorno] Quill no disponible, se omite observacion_venta');
            }
            continue;
        }

        if (variable.nombre == 'salario_minimo') {
            $('#salario_minimo').val(new Intl.NumberFormat('ja-JP').format(variable.valor));
            continue;
        }

        if (variable.nombre == 'subsidio_transporte') {
            $('#subsidio_transporte').val(new Intl.NumberFormat('ja-JP').format(variable.valor));
            continue;
        }

        if (variable.nombre == 'cuenta_x_pagar_empleados') {
            $('#cuenta_x_pagar_empleados').val(variable.valor);
            continue;
        }

        if (variable.nombre == 'cuenta_contable_pago_nomina') {
            $('#cuenta_contable_pago_nomina').val(variable.valor);
            continue;
        }

        if (variable.nombre == 'cuenta_bancaria_nomina') {
            $('#cuenta_bancaria_nomina').val(variable.valor);
            continue;
        }

        if (variable.nombre == 'tipo_cuenta_banco') {
            $('#tipo_cuenta_banco').val(variable.valor).trigger('change');
            continue;
        }

        if (variable.nombre == 'porcentaje_propina') {
            $('#porcentaje_propina').val(variable.valor);
            continue;
        }

        if (variable.nombre == 'cuenta_propina') {
            $('#cuenta_propina').val(variable.valor);
            continue;
        }

        
    }
}

function cargarSelect2VariablesDeEntorno() {
    $comboClienteVentas = $('#id_cliente_venta_defecto').select2({
        theme: 'bootstrap-5',
        delay: 250,
        dropdownCssClass: 'custom-id_cliente_venta_defecto',
        placeholder: "Seleccione un cliente para venta por defecto",
        allowClear: true,
        language: {
            noResults: function() {
                createNewNit = true;
                return "No hay resultado";        
            },
            searching: function() {
                createNewNit = false;
                return "Buscando..";
            },
            inputTooShort: function () {
                return "Por favor introduce 1 o más caracteres";
            }
        },
        ajax: {
            url: 'api/nit/combo-nit',
            headers: headers,
            dataType: 'json',
            processResults: function (data) {
                return {
                    results: data.data
                };
            }
        }
    });

    $comboComprobanteNomina = $('#id_comprobante_nomina').select2({
        theme: 'bootstrap-5',
        delay: 250,
        placeholder: "Seleccione un comprobante para nomina",
        allowClear: true,
        ajax: {
            url: 'api/comprobantes/combo-comprobante',
            headers: headers,
            data: function (params) {
                var query = {
                    q: params.term,
                    tipo_comprobante: 4,
                    _type: 'query'
                }
                return query;
            },
            dataType: 'json',
            processResults: function (data) {
                return {
                    results: data.data
                };
            }
        }
    });

    $comboComprobanteParafiscales= $('#id_comprobante_parafiscales').select2({
        theme: 'bootstrap-5',
        delay: 250,
        placeholder: "Seleccione un comprobante para nomina",
        allowClear: true,
        ajax: {
            url: 'api/comprobantes/combo-comprobante',
            headers: headers,
            data: function (params) {
                var query = {
                    q: params.term,
                    tipo_comprobante: 4,
                    _type: 'query'
                }
                return query;
            },
            dataType: 'json',
            processResults: function (data) {
                return {
                    results: data.data
                };
            }
        }
    });

    $comboComprobanteSeguridadSocial= $('#id_comprobante_seguridad_social').select2({
        theme: 'bootstrap-5',
        delay: 250,
        placeholder: "Seleccione un comprobante para nomina",
        allowClear: true,
        ajax: {
            url: 'api/comprobantes/combo-comprobante',
            headers: headers,
            data: function (params) {
                var query = {
                    q: params.term,
                    tipo_comprobante: 4,
                    _type: 'query'
                }
                return query;
            },
            dataType: 'json',
            processResults: function (data) {
                return {
                    results: data.data
                };
            }
        }
    });

    $comboComprobantePrestacionesSociales= $('#id_comprobante_prestaciones_sociales').select2({
        theme: 'bootstrap-5',
        delay: 250,
        placeholder: "Seleccione un comprobante para nomina",
        allowClear: true,
        ajax: {
            url: 'api/comprobantes/combo-comprobante',
            headers: headers,
            data: function (params) {
                var query = {
                    q: params.term,
                    tipo_comprobante: 4,
                    _type: 'query'
                }
                return query;
            },
            dataType: 'json',
            processResults: function (data) {
                return {
                    results: data.data
                };
            }
        }
    });
}

function validarNotificaciones() {
    $.ajax({
        url: base_url_eco + 'credenciales',
        method: 'GET',
        headers: {
            "Authorization": tokenEco,
            "Content-Type": "application/json",
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        },
        dataType: 'json',
    }).done((res) => {
        if(res.success){
            let htmlContent = '';

            // Recorremos los datos
            res.data.forEach(item => {
                // Lógica visual según el tipo de canal
                let icono = '';
                let colorIcono = '';
                let titulo = '';

                // Definir iconos y colores según el tipo
                if(item.tipo === 'whatsapp'){
                    icono = 'fab fa-whatsapp';
                    titulo = 'WhatsApp';
                    // Si está activo verde, si no gris
                    colorIcono = item.activo ? 'text-success' : 'text-secondary'; 
                } else if(item.tipo === 'email'){
                    icono = 'fas fa-envelope';
                    titulo = 'Correo Electrónico';
                    // Si está activo warning (típico de email en argon) o info, si no gris
                    colorIcono = item.activo ? 'text-warning' : 'text-secondary';
                } else {
                    icono = 'fab fa-bell';
                    titulo = item.tipo.charAt(0).toUpperCase() + item.tipo.slice(1);
                    colorIcono = 'text-info';
                }

                // Lógica para el estado (Badge)
                let badgeClass = item.activo ? 'bg-gradient-success' : 'bg-gradient-secondary';
                let textoEstado = item.activo ? 'Activo' : 'Inactivo';
                
                // Lógica para el estado de verificación
                let verificacionHtml = '';
                if(item.estado_verificacion === 'verificado'){
                    verificacionHtml = `<span class="text-xs text-success font-weight-bold"><i class="fas fa-check-circle me-1"></i>Verificado</span>`;
                } else {
                    verificacionHtml = `<span class="text-xs text-danger font-weight-bold"><i class="fas fa-exclamation-circle me-1"></i>No verificado</span>`;
                }

                // Construcción de la tarjeta (Card de Argon)
                htmlContent += `
                <div class="col-xl-4 col-md-6 mb-4">
                    <div class="card card-frame shadow-sm h-100">
                        <div class="card-body p-3">
                            <div class="d-flex align-items-center">
                                <div class="icon icon-lg icon-shape bg-white shadow text-center border-radius-xl me-3">
                                    <i class="${icono} ${colorIcono} opacity-10" aria-hidden="true" style="font-size: 1.5rem; line-height: 1.5;"></i>
                                </div>
                                
                                <div class="w-100">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <h6 class="mb-0 text-sm font-weight-bolder">${titulo}</h6>
                                        <span class="badge badge-sm ${badgeClass}">${textoEstado}</span>
                                    </div>
                                    <p class="text-xs text-secondary mb-0">
                                        Proveedor: <span class="text-dark font-weight-bold text-capitalize">${item.proveedor}</span>
                                    </p>
                                    <div class="d-flex justify-content-between align-items-center mt-2">
                                        ${verificacionHtml}
                                        <small class="text-xxs text-secondary">${new Date(item.ultima_verificacion).toLocaleDateString()}</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                `;
            });

            // Si no hay datos
            if(res.data.length === 0){
                htmlContent = `
                    <div class="col-12 text-center text-muted">
                        <p>No se encontraron canales configurados.</p>
                    </div>`;
            }

            // Inyectar el HTML
            $('#contenedor-canales').html(htmlContent);
        }
    }).fail((err) => {
        // Manejo de error visual en el contenedor
        $('#contenedor-canales').html(`
            <div class="col-12 text-center text-danger py-3">
                <i class="fas fa-exclamation-triangle fa-2x mb-2"></i>
                <p class="text-sm">Error al cargar las notificaciones.</p>
            </div>
        `);

        $('#updateCecos').show();
        $('#saveCecosLoading').hide();
        
        var mensaje = err.responseJSON?.message || "Error desconocido";
        // Tu función existente de manejo de errores
        if(typeof arreglarMensajeError === 'function') {
            var errorsMsg = arreglarMensajeError(mensaje);
            agregarToast('error', 'Creación errada', errorsMsg);
        }
    });
}

function generarTokenEco() {
    
    // Cambio visual: Ocultar botón, mostrar cargando
    $('#btn-container-token').hide();
    $('#spinner-token').show();

    $.ajax({
        url: base_url + 'eco-register',
        method: 'POST',
        headers: headers,
        dataType: 'json',
    }).done((res) => {

        $('#btn-container-token').show();
        $('#spinner-token').hide();
        
        if(res.success){
            // 1. Asignar el token a la variable global
            tokenEco = res.token; 
            // 2. Feedback visual rápido (Opcional, un toast de éxito)
            agregarToast('exito', 'Conexión Exitosa', 'Notificaciones configuradas correctamente!', true);
            // 3. Cambiar vistas automáticamente
            $("#div-token-eco").fadeOut(300, function() {
                $("#div-canales-eco").fadeIn(300);
                validarNotificaciones();
            });

        }

    }).fail((err) => {
        // Restaurar estado visual
        $('#btn-container-token').show();
        $('#spinner-token').hide();

        var mensaje = err.responseJSON?.message || "Error de conexión";
        if(typeof arreglarMensajeError === 'function') {
            var errorsMsg = arreglarMensajeError(mensaje);
            agregarToast('error', 'Error', errorsMsg);
        }
    });
}

$(document).on('click', '#updateEntorno', function () {
    $("#updateEntornoLoading").show();
    $("#updateEntorno").hide();

    let data = {
        valor_uvt: $('#valor_uvt').val(),
        porcentaje_iva_aiu: $('#porcentaje_iva_aiu').val(),
        redondeo_gastos: $('#redondeo_gastos').val(),
        redondeo_nomina: $('#redondeo_nomina').val(),
        cuenta_utilidad: $('#cuenta_utilidad').val(),
        cuenta_perdida: $('#cuenta_perdida').val(),
        fecha_ultimo_cierre: $('#fecha_ultimo_cierre').val(),
        observacion_venta: quill.root.innerHTML,
        iva_incluido: $("input[type='checkbox']#iva_incluido").is(':checked') ? '1' : '',
        capturar_documento_descuadrado: $("input[type='checkbox']#capturar_documento_descuadrado").is(':checked') ? '1' : '0',
        validar_salto_consecutivos: $("input[type='checkbox']#validar_salto_consecutivos").is(':checked') ? '1' : '0',
        vendedores_ventas: $("input[type='checkbox']#vendedores_ventas").is(':checked') ? '1' : '',
        recordar_ultimo_precio_venta: $("input[type='checkbox']#recordar_ultimo_precio_venta").is(':checked') ? '1' : '',
        precio_ponderado: $("input[type='checkbox']#precio_ponderado").is(':checked') ? '1' : '',
        precios_multiples_venta: $("input[type='checkbox']#precios_multiples_venta").is(':checked') ? '1' : '',
        ubicacion_maximoph: $("input[type='checkbox']#ubicacion_maximoph").is(':checked') ? '1' : '',
        salario_minimo: stringToNumberFloat($("#salario_minimo").val()),
        subsidio_transporte: stringToNumberFloat($("#subsidio_transporte").val()),
        cuenta_x_pagar_empleados: $("#cuenta_x_pagar_empleados").val(),
        no_exonerado_parafiscales: $("input[type='checkbox']#no_exonerado_parafiscales").is(':checked') ? '1' : '',
        cuenta_contable_pago_nomina: $("#cuenta_contable_pago_nomina").val(),
        cuenta_bancaria_nomina: $("#cuenta_bancaria_nomina").val(),
        tipo_cuenta_banco: $("#tipo_cuenta_banco").val(),
        id_comprobante_nomina: $("#id_comprobante_nomina").val(),
        id_cliente_venta_defecto: $("#id_cliente_venta_defecto").val(),
        id_comprobante_parafiscales: $("#id_comprobante_parafiscales").val(),
        id_comprobante_seguridad_social: $("#id_comprobante_seguridad_social").val(),
        id_comprobante_prestaciones_sociales: $("#id_comprobante_prestaciones_sociales").val(),
        encabezado_ventas_regimen: $('#encabezado_ventas_regimen').val(),
        cuenta_propina: $('#cuenta_propina').val(),
        porcentaje_propina: $('#porcentaje_propina').val(),
    };

    $.ajax({
        url: base_url + 'entorno',
        method: 'PUT',
        data: JSON.stringify(data),
        headers: headers,
        dataType: 'json',
    }).done((res) => {
        if(res.success){
            $("#updateEntornoLoading").hide();
            $("#updateEntorno").show();

            agregarToast('exito', 'Actualización exitosa', 'Datos de entorno actualizados con exito!', true);
        }
    }).fail((err) => {
        $("#updateEntornoLoading").hide();
        $("#updateEntorno").show();

        var mensaje = err.responseJSON.message;
        var errorsMsg = arreglarMensajeError(mensaje);
        agregarToast('error', 'Actualización errada', errorsMsg);
    });
});

$(document).on('click', '#notificaciones-tab', function () {
    if (tokenEco) {
        $("#div-canales-eco").show();
        $("#div-token-eco").hide();
        validarNotificaciones();
    } else {
        $("#div-canales-eco").hide();
        $("#div-token-eco").show();
    }
});

$("input[data-type='currency']").on({
    keyup: function(event) {
        if (event.keyCode >= 96 && event.keyCode <= 105 || event.keyCode == 110 || event.keyCode == 8 || event.keyCode == 46) {
            formatCurrency($(this));
        }
    },
    blur: function() {
        formatCurrency($(this), "blur");
    }
});

/* ============================================================
   FACTURACION ELECTRONICA - HABILITACION DIAN (API Fe2)
   ============================================================ */
var $comboCiudadFe = null;

function feMostrarError(err, titulo) {
    var json = err.responseJSON || {};
    var mensaje = json.errors || json.message || 'Error de conexión';
    agregarToast('error', titulo, arreglarMensajeError(mensaje));
}

function feBoton(selector, cargando) {
    var $btn = $(selector);
    if (cargando) {
        $btn.data('texto', $btn.html()).prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Procesando');
    } else {
        $btn.prop('disabled', false).html($btn.data('texto') || $btn.html());
    }
}

function feCargarEstado() {
    $('#fe-resumen').html('<i class="fas fa-spinner fa-spin"></i> Consultando el estado...');

    $.ajax({
        url: base_url + 'fe-habilitacion/estado',
        method: 'GET',
        headers: headers,
        dataType: 'json',
    }).done((res) => {
        fePintarEstado(res);
    }).fail((err) => {
        var json = err.responseJSON || {};
        $('#fe-resumen').text('No se pudo consultar el estado.');
        $('#fe-error-texto').text(json.message || 'Error de conexión.');
        $('#fe-error-fe2').show();
    });
}

function fePintarEstado(res) {
    var fe2 = res.fe2 || {};
    var pasos = fe2.pasos || {};
    var produccion = fe2.ambiente === 'produccion';
    var sinRespuesta = !!(res.conectada && !res.fe2);

    var hoy = new Date();
    hoy = hoy.getFullYear() + '-' + ('0' + (hoy.getMonth() + 1)).slice(-2) + '-' + ('0' + hoy.getDate()).slice(-2);
    var vence = fe2.certificado_vence;
    var vencido = !!(vence && vence < hoy);
    var fechaVence = vence ? vence.split('-').reverse().join('/') : '';

    var empresa = !!res.conectada;
    var certificado = !!pasos.certificado && !vencido;
    var dian = produccion ? !!pasos.software : !!(pasos.software && pasos.test_set_id && pasos.resoluciones);

    // La empresa se registra una sola vez: ya hecha, no hay nada que abrir.
    fePintarPaso('empresa', empresa, empresa, empresa ? 'Empresa registrada' : 'Con los datos que ya tienes en el sistema');
    fePintarPaso('certificado', certificado, !empresa, sinRespuesta ? 'Sin verificar'
        : vencido ? 'Venció el ' + fechaVence + '. Carga uno nuevo'
        : certificado ? 'Cargado' + (fechaVence ? ', vence el ' + fechaVence : '')
        : 'Archivo .p12 o .pfx y su contraseña', vencido);
    fePintarPaso('dian', dian, !empresa, sinRespuesta ? 'Sin verificar'
        : dian ? (produccion ? 'Software configurado' : 'Software y set de pruebas configurados')
        : 'Con el enlace que te llega al correo');

    var hechos = [empresa, certificado, dian].filter(Boolean).length;
    $('#fe-barra-avance').css('width', Math.round(hechos * 100 / 3) + '%');
    $('#fe-resumen').text(sinRespuesta ? 'No se pudo verificar el avance.'
        : hechos === 3 ? 'Los 3 pasos están completos.'
        : hechos === 0 ? 'Son 3 pasos. Empieza por registrar la empresa.'
        : 'Llevas ' + hechos + ' de 3 pasos.');

    $('#fe-ambiente').toggle(!!fe2.ambiente).toggleClass('produccion', produccion).text(produccion ? 'Producción' : 'Pruebas');
    $('#fe-error-texto').text(res.fe2_error || '');
    $('#fe-error-fe2').toggle(!!res.fe2_error);
    $('#fe-listo-texto').text(produccion
        ? 'Tu empresa está configurada en producción.'
        : 'Configuración lista. Por ahora las facturas van al ambiente de pruebas de la DIAN, sin validez fiscal.');
    $('#fe-listo').toggle(hechos === 3);
    $('#fe-dian-formulario').toggle(!produccion);
    $('#fe-dian-produccion').toggle(produccion);

    if (!empresa) feLlenarPaso1(res.empresa || {});

    if (fe2.software_id) $('#fe_software_id').val(fe2.software_id);
    if (fe2.test_set_id) $('#fe_test_set_id').val(fe2.test_set_id);

    $('#fe-pasos').show();
    feAbrirPaso(sinRespuesta ? null : !empresa ? 'empresa' : !certificado ? 'certificado' : !dian ? 'dian' : null);
}

function fePintarPaso(paso, hecho, bloqueado, detalle, alerta) {
    var $paso = $('#fe-paso-' + paso).toggleClass('hecho', hecho).toggleClass('alerta', !!alerta);
    var $numero = $paso.find('.fe-numero');
    $paso.find('.fe-paso-cabeza').prop('disabled', bloqueado);
    $paso.find('.fe-paso-detalle').text(detalle);
    $numero.html(hecho ? '<i class="fas fa-check" aria-hidden="true"></i><span class="visually-hidden">Listo</span>' : String($numero.data('numero')));
}

/** Abre un solo paso a la vez. Sin paso, los cierra todos. */
function feAbrirPaso(paso) {
    $('.fe-paso').removeClass('abierto').find('.fe-paso-cabeza').attr('aria-expanded', 'false');
    if (paso) $('#fe-paso-' + paso).addClass('abierto').find('.fe-paso-cabeza').attr('aria-expanded', 'true');
}

$(document).on('click', '#fe-pasos .fe-paso-cabeza', function () {
    var $paso = $(this).closest('.fe-paso');
    feAbrirPaso($paso.hasClass('abierto') ? null : $paso.attr('id').replace('fe-paso-', ''));
});

$(document).on('click', '#fe-reintentar', () => feCargarEstado());

$(document).on('change', '#fe_certificado', function () {
    var archivo = this.files[0];
    $('.fe-archivo').toggleClass('elegido', !!archivo);
    $('#fe-archivo-nombre').text(archivo ? archivo.name : 'Elige el archivo o arrástralo aquí');
});

function feLlenarPaso1(empresa) {
    $('#fe_nit').text((empresa.nit || '') + (empresa.dv !== null && empresa.dv !== undefined ? '-' + empresa.dv : ''));
    $('#fe_nombre').text(empresa.nombre || '');
    if (!$('#fe_email').val()) $('#fe_email').val(empresa.email || '');
    if (!$('#fe_telefono').val()) $('#fe_telefono').val(empresa.telefono || '');
    if (!$('#fe_direccion').val()) $('#fe_direccion').val(empresa.direccion || '');
    if (empresa.regimen) $('#fe_regimen').val(empresa.regimen);
    if (empresa.responsabilidad) $('#fe_responsabilidad').val(empresa.responsabilidad);

    if (!$comboCiudadFe) {
        $comboCiudadFe = $('#fe_id_ciudad').select2({
            theme: 'bootstrap-5',
            delay: 250,
            placeholder: 'Busca el municipio',
            language: { noResults: function () { return 'No hay resultados'; } },
            ajax: {
                url: 'api/ciudades',
                headers: headers,
                dataType: 'json',
                processResults: function (data) {
                    return { results: data.data };
                }
            }
        });
    }
}

$(document).on('click', '#myTab button', function () {
    // El botón "Actualizar datos" no aplica a estas pestañas: se guardan solas.
    $('#entorno-guardar').toggle(!['fe-habilitacion-tab', 'aplicaciones-tab'].includes(this.id));
    this.scrollIntoView({ block: 'nearest', inline: 'center' });
    if (this.id === 'fe-habilitacion-tab') feCargarEstado();
    if (this.id === 'aplicaciones-tab') appCargar();
});

$(document).on('click', '#fe-crear-empresa', function () {
    feBoton('#fe-crear-empresa', true);

    $.ajax({
        url: base_url + 'fe-habilitacion/empresa',
        method: 'POST',
        headers: headers,
        dataType: 'json',
        data: JSON.stringify({
            email: $('#fe_email').val(),
            telefono: $('#fe_telefono').val(),
            direccion: $('#fe_direccion').val(),
            matricula_mercantil: $('#fe_matricula').val(),
            id_ciudad: $('#fe_id_ciudad').val(),
            regimen: $('#fe_regimen').val(),
            responsabilidad: $('#fe_responsabilidad').val(),
        }),
    }).done((res) => {
        agregarToast('exito', 'Facturación electrónica', res.message, true);
        feCargarEstado();
    }).fail((err) => {
        feMostrarError(err, 'No se pudo crear la empresa');
    }).always(() => feBoton('#fe-crear-empresa', false));
});

$(document).on('click', '#fe-subir-certificado', function () {
    var archivo = $('#fe_certificado')[0].files[0];
    if (!archivo || !$('#fe_certificado_password').val()) {
        agregarToast('error', 'Certificado', 'Selecciona el archivo .p12 y escribe su contraseña.');
        return;
    }

    var formData = new FormData();
    formData.append('certificado', archivo);
    formData.append('password', $('#fe_certificado_password').val());

    feBoton('#fe-subir-certificado', true);

    // Con fetch y no $.ajax: el $.ajaxSetup de sistema.js fuerza "Content-Type: application/json"
    // y el archivo llegaría vacío. El navegador pone solo el multipart/form-data.
    fetch(base_url + 'fe-habilitacion/certificado', {
        method: 'POST',
        headers: {
            'Authorization': headers['Authorization'],
            'X-CSRF-TOKEN': headers['X-CSRF-TOKEN'],
            'Accept': 'application/json',
        },
        body: formData,
    }).then(async (respuesta) => {
        var json = await respuesta.json().catch(() => ({}));
        if (!respuesta.ok || !json.success) {
            feMostrarError({ responseJSON: json }, 'Certificado');
            return;
        }
        $('#fe_certificado').val('').trigger('change');
        $('#fe_certificado_password').val('');
        agregarToast('exito', 'Certificado', json.message, true);
        feCargarEstado();
    }).catch(() => {
        feMostrarError({}, 'Certificado');
    }).finally(() => feBoton('#fe-subir-certificado', false));
});

$(document).on('click', '#fe-automatica', function () {
    var texto = $.trim($('#fe_enlace_texto').val());
    if (!texto) {
        agregarToast('error', 'DIAN', 'Pega el enlace o el correo de la DIAN.');
        return;
    }
    if (!$('#fe_autorizo').is(':checked')) {
        agregarToast('error', 'DIAN', 'Marca la autorización para registrar el software en la DIAN.');
        return;
    }

    feBoton('#fe-automatica', true);
    $('#fe-espera').show();

    $.ajax({
        url: base_url + 'fe-habilitacion/automatica',
        method: 'POST',
        headers: headers,
        dataType: 'json',
        timeout: 300000,
        data: JSON.stringify({ texto: texto, autorizo: true }),
    }).done((res) => {
        $('#fe_enlace_texto').val('');
        $('#fe_autorizo').prop('checked', false);
        agregarToast('exito', 'DIAN', res.message, true);
        feCargarEstado();
    }).fail((err) => {
        feMostrarError(err, 'DIAN');
    }).always(() => {
        $('#fe-espera').hide();
        feBoton('#fe-automatica', false);
    });
});

$(document).on('click', '#fe-abrir-dian', function () {
    var texto = $('#fe_enlace_texto').val();
    if (!texto) {
        agregarToast('error', 'DIAN', 'Pega el enlace o el correo de la DIAN.');
        return;
    }

    // Se abre la pestaña antes de la petición para que el navegador no la bloquee.
    var ventana = window.open('', '_blank');
    feBoton('#fe-abrir-dian', true);

    $.ajax({
        url: base_url + 'fe-habilitacion/enlace',
        method: 'POST',
        headers: headers,
        dataType: 'json',
        data: JSON.stringify({ texto: texto }),
    }).done((res) => {
        $('#fe_enlace_texto').val('');
        if (ventana) {
            ventana.opener = null;
            ventana.location.href = res.enlace;
        } else {
            window.open(res.enlace, '_blank', 'noopener');
        }
        agregarToast('exito', 'DIAN', 'Portal de ' + (res.ambiente === 'produccion' ? 'producción' : 'habilitación') + ' abierto en otra pestaña.', true);
    }).fail((err) => {
        if (ventana) ventana.close();
        feMostrarError(err, 'DIAN');
    }).always(() => feBoton('#fe-abrir-dian', false));
});

$(document).on('click', '#fe-guardar-dian', function () {
    feBoton('#fe-guardar-dian', true);

    $.ajax({
        url: base_url + 'fe-habilitacion/dian',
        method: 'PUT',
        headers: headers,
        dataType: 'json',
        data: JSON.stringify({
            software_id: $.trim($('#fe_software_id').val()),
            pin: $.trim($('#fe_pin').val()),
            test_set_id: $.trim($('#fe_test_set_id').val()),
        }),
    }).done((res) => {
        $('#fe_pin').val('');
        agregarToast('exito', 'DIAN', res.message, true);
        feCargarEstado();
    }).fail((err) => {
        feMostrarError(err, 'Datos de la DIAN');
    }).always(() => feBoton('#fe-guardar-dian', false));
});


/* ============================================================
   APLICACIONES - PASARELAS DE PAGO DE LA EMPRESA
   ============================================================ */
var APP_AYUDA = {
    wompi: {
        donde: 'En <a href="https://comercios.wompi.co" target="_blank" rel="noopener noreferrer">comercios.wompi.co</a>, entra a Desarrolladores y copia las tres llaves. Empieza con las de prueba.',
        campos: [['publica', 'Llave pública', 'pub_prod_...'], ['privada', 'Llave privada', 'prv_prod_...'], ['integridad', 'Secreto de integridad', 'prod_integrity_...']],
    },
    mercadopago: {
        donde: 'En <a href="https://www.mercadopago.com.co/developers/panel/app" target="_blank" rel="noopener noreferrer">Tus integraciones</a>, abre tu aplicación, entra a Credenciales y copia el Access Token. No copies la Public Key.',
        campos: [['token', 'Access Token', 'APP_USR-...']],
    },
};

function appTexto(valor) {
    return $('<i>').text(valor === null || valor === undefined ? '' : valor).html();
}

function appCargar(abrir) {
    return $.ajax({ url: base_url + 'aplicaciones', method: 'GET', headers: headers, dataType: 'json' }).done((res) => {
        $('#app-lista').html(res.apps.map((app) => appTarjeta(app, res)).join(''));
        $('#app-cobros').html(appCobros(res.cobros));
        if (abrir) appAbrir(abrir);
    }).fail((err) => {
        $('#app-lista').html('<p class="fe-aviso fe-aviso-error" role="alert">' + appTexto((err.responseJSON || {}).message || 'Error de conexión.') + '</p>');
    });
}

function appOpciones(lista, elegido, texto) {
    // Con una sola opción no hay nada que preguntar
    if (!elegido && lista.length === 1) elegido = lista[0].id;
    return '<option value="">Elige una opción</option>' + lista.map((o) => `<option value="${o.id}" ${o.id == elegido ? 'selected' : ''}>${appTexto(texto(o))}</option>`).join('');
}

function appTarjeta(app, res) {
    var ayuda = APP_AYUDA[app.id];
    var estado = !app.conectada ? ['', 'Sin conectar'] : !app.activo ? ['aviso', 'Apagada'] : app.prueba ? ['aviso', 'Modo de prueba'] : ['ok', 'Activa'];
    var id = (campo) => `app-${app.id}-${campo}`;
    var campo = (nombre, titulo, control, clase) => `<div class="form-group ${clase || 'col-12 col-md-4'}"><label class="form-control-label" for="${id(nombre)}">${titulo}</label>${control}</div>`;
    var entrada = (nombre, ejemplo) => `<input type="${nombre === 'publica' ? 'text' : 'password'}" class="form-control form-control-sm" id="${id(nombre)}" data-credencial="${nombre}" placeholder="${ejemplo}" autocomplete="new-password" spellcheck="false">`;
    var lista = (nombre, opciones) => `<select class="form-control form-control-sm" id="${id(nombre)}" data-campo="${nombre}">${opciones}</select>`;

    var llaves = `<p class="fe-ayuda">${ayuda.donde} Se guardan cifradas y no se vuelven a mostrar.</p><div class="row">
        ${app.id === 'mercadopago' ? campo('modo', 'Tipo de credencial', lista('modo', `<option value="pruebas">Prueba (no cobra de verdad)</option><option value="produccion" ${app.conectada ? 'selected' : ''}>Producción (pagos reales)</option>`)) : ''}
        ${ayuda.campos.map((c) => campo(c[0], c[1], entrada(c[0], c[2]), ayuda.campos.length === 1 ? 'col-12 col-md-8' : '')).join('')}</div>`;

    return `<section class="fe-paso" id="app-${app.id}" data-app="${app.id}">
        <button type="button" class="fe-paso-cabeza app-cabeza" aria-expanded="false" aria-controls="${id('cuerpo')}">
            <span class="fe-paso-textos">
                <span class="fe-paso-titulo">${app.nombre}</span>
                <span class="fe-paso-detalle">${app.conectada ? appTexto((app.comercio || 'Cuenta conectada') + ' · termina en ' + app.final) : 'Recibe pagos con tu cuenta de ' + app.nombre}</span>
            </span>
            <span class="app-estado ${estado[0]}">${estado[1]}</span>
            <i class="fas fa-chevron-down fe-flecha" aria-hidden="true"></i>
        </button>
        <div class="fe-paso-cuerpo app-cuerpo" id="${id('cuerpo')}">
            ${app.conectada ? `<div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="${id('activo')}" data-campo="activo" ${app.activo ? 'checked' : ''}><label class="form-check-label" for="${id('activo')}">Recibir pagos con ${app.nombre}</label></div>` : ''}
            ${app.conectada && app.prueba ? '<p class="fe-ayuda">Estás en modo de prueba: tus clientes siguen viendo solo el PDF. Para probar, abre el enlace de una factura y agrégale <b>&amp;prueba=1</b> al final.</p>' : ''}
            ${app.conectada ? `<details class="fe-manual mt-0 pt-0 mb-3" style="border-top: 0;"><summary>Cambiar las credenciales</summary>${llaves}</details>` : '<h6>1. Tu cuenta</h6>' + llaves}

            <h6>${app.conectada ? '' : '2. '}Cómo se hace el recibo</h6>
            <div class="row">
                ${campo('id_comprobante', 'Comprobante', lista('id_comprobante', appOpciones(res.comprobantes, app.id_comprobante, (o) => o.codigo + ' - ' + o.nombre)))}
                ${campo('id_forma_pago', 'Forma de pago', lista('id_forma_pago', appOpciones(res.formas_pago, app.id_forma_pago, (o) => o.nombre)))}
                ${campo('id_cuenta_anticipo', 'Anticipos, si sobra dinero', lista('id_cuenta_anticipo', appOpciones(res.anticipos, app.id_cuenta_anticipo, (o) => o.cuenta + ' - ' + o.nombre)))}
            </div>
            <p class="fe-ayuda">${app.nombre} te deposita el valor menos su comisión. Para cuadrar con el banco, usa una forma de pago propia de ${app.nombre}.</p>

            ${app.eventos_compartidos ? '<p class="fe-ayuda mb-3">Es la misma cuenta de Wompi que cobra la suscripción. Los avisos de pago ya llegan: no cambies la URL de eventos en Wompi.</p>' : ''}
            ${app.url_eventos ? `<details class="fe-manual mb-3"><summary>Aviso inmediato de pagos (opcional)${app.con_eventos ? ' · configurado' : ''}</summary>
                <p class="fe-ayuda">Sin esto, los pagos se confirman cuando el cliente vuelve o cada 5 minutos. Wompi acepta una sola URL de eventos por cuenta: si ya la usas en tu tienda web, no la cambies.</p>
                <span class="form-control-label">URL de eventos para pegar en Wompi</span><code class="app-url">${appTexto(app.url_eventos)}</code>
                <div class="row">${campo('eventos', 'Secreto de eventos', entrada('eventos', app.con_eventos ? 'Guardado. Pega otro para cambiarlo' : 'prod_events_...'), 'col-12 col-md-8')}</div></details>` : ''}

            <div class="app-acciones">
                <button type="button" class="btn btn-primary mb-0 app-guardar" id="${id('guardar')}">${app.conectada ? 'Guardar cambios' : 'Conectar ' + app.nombre}</button>
                ${app.conectada ? '<button type="button" class="fe-enlace app-quitar">Desconectar</button>' : ''}
            </div>
        </div>
    </section>`;
}

function appCobros(cobros) {
    if (!cobros.length) return '';

    return '<h6 class="mt-4">Últimos pagos</h6><div class="table-responsive"><table class="app-tabla"><thead><tr><th>Fecha</th><th>Cliente</th><th class="num">Valor</th><th>Recibo</th></tr></thead><tbody>' + cobros.map((c) => {
        var recibo = c.contable === 'pendiente' ? `<button type="button" class="fe-enlace app-contabilizar" data-id="${c.id}">Crear recibo</button><small>${appTexto(c.error || 'Pendiente')}</small>`
            : c.contable === 'prueba' ? 'No aplica (prueba)'
            : c.estado === 'anulado' ? 'Pago anulado' + (c.con_recibo ? '<small>Anula también el recibo</small>' : '')
            : 'Creado';
        return `<tr><td>${appTexto(c.fecha)}</td><td>${appTexto(c.cliente)}</td><td class="num">$ ${Number(c.valor).toLocaleString('es-CO')}<br>${appTexto(c.pasarela)}</td><td>${recibo}</td></tr>`;
    }).join('') + '</tbody></table></div>';
}

function appAbrir(app) {
    var $app = $('#app-' + app);
    var abrir = !$app.hasClass('abierto');
    $('#app-lista .fe-paso').removeClass('abierto').find('.app-cabeza').attr('aria-expanded', 'false');
    $app.toggleClass('abierto', abrir).find('.app-cabeza').attr('aria-expanded', String(abrir));
}

$(document).on('click', '.app-cabeza', function () {
    appAbrir($(this).closest('[data-app]').data('app'));
});

$(document).on('click', '.app-guardar', function () {
    var $app = $(this).closest('[data-app]');
    var app = $app.data('app');
    var boton = '#' + this.id;
    var data = { activo: true, credenciales: {} };

    $app.find('[data-campo]').each(function () { data[$(this).data('campo')] = this.type === 'checkbox' ? this.checked : this.value; });
    $app.find('[data-credencial]').each(function () { if (this.value.trim()) data.credenciales[$(this).data('credencial')] = this.value.trim(); });

    feBoton(boton, true);
    $.ajax({ url: base_url + 'aplicaciones/' + app, method: 'PUT', data: JSON.stringify(data), headers: headers, dataType: 'json' }).done((res) => {
        agregarToast('exito', 'Aplicaciones', res.message, true);
        appCargar(app);
    }).fail((err) => {
        feBoton(boton, false);
        feMostrarError(err, 'No se pudo guardar');
    });
});

$(document).on('click', '.app-quitar', function () {
    var app = $(this).closest('[data-app]').data('app');
    if (!confirm('¿Desconectar esta cuenta? Se borran sus credenciales y los pagos que estén en curso ya no se confirmarán solos. Si solo quieres dejar de cobrar, apágala.')) return;

    $.ajax({ url: base_url + 'aplicaciones/' + app, method: 'DELETE', headers: headers, dataType: 'json' })
        .done((res) => { agregarToast('exito', 'Aplicaciones', res.message, true); appCargar(); })
        .fail((err) => feMostrarError(err, 'No se pudo desconectar'));
});

$(document).on('click', '.app-contabilizar', function () {
    var $btn = $(this).prop('disabled', true);
    $.ajax({ url: base_url + 'aplicaciones/cobros/' + $btn.data('id') + '/contabilizar', method: 'POST', headers: headers, dataType: 'json' })
        .done((res) => agregarToast('exito', 'Aplicaciones', res.message, true))
        .fail((err) => feMostrarError(err, 'No se pudo crear el recibo'))
        .always(() => appCargar());
});
