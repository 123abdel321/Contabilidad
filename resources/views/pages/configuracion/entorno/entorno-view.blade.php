<style>
    /* Entorno: todo lleva el prefijo .entorno para no afectar otras pantallas */
    .entorno {
        --ent-acento: var(--pf-primary, var(--bs-primary));
        --ent-texto: #1e293b;
        --ent-suave: #5b677a;
        --ent-borde: #e2e7f0;
        --ent-ok: #047857;
    }
    .entorno .entorno-tarjeta { background: #fff; border: 1px solid var(--ent-borde); border-radius: 1rem; padding: 0; overflow: hidden; }
    .entorno .nav-tabs { flex-wrap: nowrap; overflow-x: auto; overflow-y: hidden; scrollbar-width: none; gap: .25rem; margin: 0; padding: .5rem 1.25rem 0; border-bottom: 1px solid var(--ent-borde); }
    .entorno .nav-tabs .nav-link { border: 0; border-bottom: 3px solid transparent; border-radius: 0; background: none; color: var(--ent-suave); font-size: 14px !important; font-weight: 600; white-space: nowrap; padding: .75rem .9rem; }
    .entorno .nav-tabs .nav-link i { margin-right: .45rem; }
    .entorno .nav-tabs .nav-link:hover { color: var(--ent-texto); }
    .entorno .nav-tabs .nav-link.active { color: var(--ent-acento); border-bottom-color: var(--ent-acento); }
    .entorno .nav-link:focus-visible, .entorno .fe-paso-cabeza:focus-visible, .entorno .fe-enlace:focus-visible, .entorno summary:focus-visible { outline: 2px solid var(--ent-acento); outline-offset: -2px; }
    .entorno .tab-content { padding: 1.25rem; }
    .entorno .tab-pane > .row { margin-top: 0 !important; padding-left: 0 !important; }
    .entorno .form-control-sm, .entorno .select2-container .select2-selection { font-size: .8125rem !important; }
    .entorno .form-switch { margin-bottom: .5rem; }
    .entorno .entorno-guardar { padding: 1rem 1.25rem; border-top: 1px solid var(--ent-borde); }
    .entorno .entorno-guardar .btn { margin-bottom: 0; }

    .entorno .fe-guia { max-width: 760px; margin: .5rem auto 1rem; color: var(--ent-texto); }
    .entorno .fe-cabecera { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; }
    .entorno .fe-titulo { margin: 0; color: var(--ent-texto); }
    .entorno .fe-subtitulo { margin: .15rem 0 0; font-size: .875rem; color: var(--ent-suave); }
    .entorno .fe-ambiente { flex: none; padding: .25rem .7rem; border-radius: 99px; font-size: .75rem; font-weight: 700; background: #fef3c7; color: #92400e; }
    .entorno .fe-ambiente.produccion { background: #d1fae5; color: #065f46; }
    .entorno .fe-barra { height: 6px; margin: 1rem 0 1.25rem; border-radius: 99px; background: var(--ent-borde); overflow: hidden; }
    .entorno .fe-barra span { display: block; width: 0; height: 100%; border-radius: 99px; background: var(--ent-acento); transition: width .4s ease; }

    .entorno .fe-aviso { display: flex; align-items: center; gap: .6rem; padding: .75rem 1rem; margin-bottom: 1rem; border-radius: .75rem; font-size: .875rem; }
    .entorno .fe-aviso-error { background: #fef2f2; color: #991b1b; }
    .entorno .fe-aviso-ok { background: #ecfdf5; color: #065f46; }
    .entorno .fe-enlace { border: 0; background: none; padding: 0; font: inherit; font-weight: 600; text-decoration: underline; color: var(--ent-acento); }
    .entorno .fe-aviso .fe-enlace { color: inherit; margin-left: auto; }

    .entorno .fe-paso { border: 1px solid var(--ent-borde); border-radius: .85rem; margin-bottom: .75rem; background: #fff; }
    .entorno .fe-paso.abierto { border-color: var(--ent-acento); }
    .entorno .fe-paso-cabeza { display: flex; align-items: center; gap: .9rem; width: 100%; padding: .9rem 1rem; border: 0; border-radius: .85rem; background: none; text-align: left; color: inherit; }
    .entorno .fe-paso-cabeza:disabled { cursor: default; }
    .entorno .fe-numero { flex: none; display: grid; place-items: center; width: 2rem; height: 2rem; border-radius: 50%; font-size: .875rem; font-weight: 700; background: #eef1f7; color: var(--ent-suave); }
    .entorno .fe-paso.abierto .fe-numero { background: var(--ent-acento); color: #fff; }
    .entorno .fe-paso.hecho .fe-numero { background: #d1fae5; color: var(--ent-ok); }
    .entorno .fe-paso-textos { flex: 1; min-width: 0; }
    .entorno .fe-paso-titulo { display: block; font-size: .95rem; font-weight: 700; }
    .entorno .fe-paso-detalle { display: block; font-size: .8125rem; color: var(--ent-suave); }
    .entorno .fe-paso.hecho .fe-paso-detalle { color: var(--ent-ok); }
    .entorno .fe-paso.alerta .fe-paso-detalle { color: #b91c1c; }
    .entorno .fe-flecha { flex: none; font-size: .8rem; color: var(--ent-suave); transition: transform .2s ease; }
    .entorno .fe-paso.abierto .fe-flecha { transform: rotate(180deg); }
    .entorno .fe-paso-cabeza:disabled .fe-flecha { visibility: hidden; }
    .entorno .fe-paso-cuerpo { display: none; padding: 0 1rem 1.1rem 3.9rem; }
    .entorno .fe-paso.abierto .fe-paso-cuerpo { display: block; }
    .entorno .fe-ayuda { font-size: .875rem; line-height: 1.55; color: var(--ent-suave); }
    .entorno .fe-ayuda a { font-weight: 600; color: var(--ent-acento); text-decoration: underline; }
    .entorno .fe-corto { max-width: 320px; }

    .entorno .fe-archivo { position: relative; display: flex; align-items: center; justify-content: center; gap: .6rem; padding: 1.35rem 1rem; margin-bottom: 1rem; border: 2px dashed #c5cede; border-radius: .75rem; font-size: .875rem; color: var(--ent-suave); overflow-wrap: anywhere; }
    .entorno .fe-archivo:hover, .entorno .fe-archivo:focus-within { border-color: var(--ent-acento); color: var(--ent-acento); }
    .entorno .fe-archivo.elegido { border-style: solid; color: var(--ent-texto); font-weight: 600; }
    .entorno .fe-archivo input { position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; cursor: pointer; }
    .entorno .fe-autorizo { margin-bottom: 1rem; }
    .entorno .fe-autorizo label { margin: 0; font-size: .8125rem; font-weight: 400; color: var(--ent-texto); }
    .entorno .fe-manual { margin-top: 1.25rem; padding-top: .9rem; border-top: 1px solid var(--ent-borde); }
    .entorno .fe-manual .btn-outline-primary { color: var(--ent-acento); border-color: var(--ent-acento); }
    .entorno .fe-manual .btn-outline-primary:hover { background: var(--ent-acento); color: #fff; }
    .entorno .fe-manual summary { font-size: .8125rem; font-weight: 600; color: var(--ent-suave); cursor: pointer; }
    .entorno .fe-manual[open] summary { margin-bottom: .75rem; }

    .entorno .app-estado { flex: none; padding: .2rem .65rem; border-radius: 99px; font-size: .75rem; font-weight: 700; background: #eef1f7; color: var(--ent-suave); }
    .entorno .app-estado.ok { background: #d1fae5; color: #065f46; }
    .entorno .app-estado.aviso { background: #fef3c7; color: #92400e; }
    .entorno .app-cuerpo { padding-left: 1rem; }
    .entorno .app-cuerpo h6 { margin: .25rem 0 .5rem; font-size: .875rem; color: var(--ent-texto); }
    .entorno .app-url { display: block; margin-bottom: .5rem; padding: .5rem .75rem; border-radius: .5rem; background: #f4f6fa; font-size: .8125rem; color: var(--ent-texto); overflow-wrap: anywhere; user-select: all; }
    .entorno .app-acciones { display: flex; flex-wrap: wrap; align-items: center; gap: 1rem; }
    .entorno .app-tabla { width: 100%; font-size: .8125rem; color: var(--ent-texto); }
    .entorno .app-tabla th { background: none !important; padding: .5rem .5rem .5rem 0; font-weight: 600; color: var(--ent-suave); border-bottom: 1px solid var(--ent-borde); }
    .entorno .app-tabla td { padding: .6rem .5rem .6rem 0; border-bottom: 1px solid var(--ent-borde); vertical-align: top; }
    .entorno .app-tabla .num { text-align: right; white-space: nowrap; }
    .entorno .app-tabla small { display: block; color: #b45309; }

    @media (max-width: 575px) {
        .entorno .tab-content { padding: 1rem .75rem; }
        .entorno .fe-paso-cuerpo { padding-left: 1rem; }
        .entorno .fe-guia .btn { width: 100%; }
    }
</style>

<div class="container-fluid py-2 entorno">
    <div class="row">

        <div class="card mb-4" style="content-visibility: auto; overflow: auto; background-color: transparent; box-shadow: none;">
            <form id="entornoForm" class="card-body entorno-tarjeta">
                

                <ul class="nav nav-tabs" id="myTab" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="tab-porta-15px nav-link active" id="home-tab" data-bs-toggle="tab" data-bs-target="#home" type="button" role="tab" aria-controls="home" aria-selected="true"><i class="fas fa-calculator" aria-hidden="true"></i>Contabilidad</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="tab-porta-15px nav-link" id="facturacion-tab" data-bs-toggle="tab" data-bs-target="#facturacion" type="button" role="tab" aria-controls="facturacion" aria-selected="false"><i class="fas fa-file-invoice-dollar" aria-hidden="true"></i>Facturación</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="tab-porta-15px nav-link" id="nomina-tab" data-bs-toggle="tab" data-bs-target="#nomina" type="button" role="tab" aria-controls="nomina" aria-selected="false"><i class="fas fa-users" aria-hidden="true"></i>Nómina</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="tab-porta-15px nav-link" id="notificaciones-tab" data-bs-toggle="tab" data-bs-target="#notificaciones" type="button" role="tab" aria-controls="notificaciones" aria-selected="false"><i class="fas fa-bell" aria-hidden="true"></i>Notificaciones</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="tab-porta-15px nav-link" id="fe-habilitacion-tab" data-bs-toggle="tab" data-bs-target="#fe-habilitacion" type="button" role="tab" aria-controls="fe-habilitacion" aria-selected="false"><i class="fas fa-file-signature" aria-hidden="true"></i>Facturación electrónica</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="tab-porta-15px nav-link" id="aplicaciones-tab" data-bs-toggle="tab" data-bs-target="#aplicaciones" type="button" role="tab" aria-controls="aplicaciones" aria-selected="false"><i class="fas fa-plug" aria-hidden="true"></i>Aplicaciones</button>
                    </li>
                </ul>
                <div class="tab-content" id="myTabContent">

                    <div class="tab-pane fade show active" id="home" role="tabpanel" aria-labelledby="home-tab">

                        <div class="row" style="margin-top: 10px; padding-left: 10px;">

                            <div class="form-group col-12 col-sm-6 col-md-4" >
                                <label for="cuenta_utilidad" class="form-control-label">Cuenta utilidad </label>
                                <input type="text" class="form-control form-control-sm" name="cuenta_utilidad" id="cuenta_utilidad">
                            </div>

                            <div class="form-group col-12 col-sm-6 col-md-4" >
                                <label for="cuenta_perdida" class="form-control-label">Cuenta perdida </label>
                                <input type="text" class="form-control form-control-sm" name="cuenta_perdida" id="cuenta_perdida">
                            </div>

                            <div class="form-group col-12 col-sm-6 col-md-4" >
                                <label for="valor_uvt" class="form-control-label">Valor UVT </label>
                                <input type="number" class="form-control form-control-sm" name="valor_uvt" id="valor_uvt">
                            </div>

                            <div class="form-group col-12 col-sm-6 col-md-4" >
                                <label for="porcentaje_iva_aiu" class="form-control-label">Porcentaje Iva AIU</label>
                                <input type="number" class="form-control form-control-sm" name="porcentaje_iva_aiu" id="porcentaje_iva_aiu">
                            </div>

                            <div class="form-group col-12 col-sm-6 col-md-4" >
                                <label for="redondeo_gastos" class="form-control-label">Redondeo Gastos</label>
                                <input type="number" class="form-control form-control-sm" name="redondeo_gastos" id="redondeo_gastos">
                            </div>

                            <div class="form-group col-12 col-sm-6 col-md-4" >
                                <label for="fecha_ultimo_cierre" class="form-control-label">Fecha ultimo cierre</label>
                                <input type="date" class="form-control form-control-sm" name="fecha_ultimo_cierre" id="fecha_ultimo_cierre">
                            </div>

                            <!-- <div class="form-group col-12 col-sm-6 col-md-4" >
                                <label for="example-text-input" class="form-control-label">Observación general factura venta </label>
                                <textarea type="text" class="form-control form-control-sm" name="observacion_venta" id="observacion_venta" rows="3"></textarea>
                            </div> -->

                            <div class="col-12 col-sm-6 col-md-4">
                                <div class="form-check form-switch col-12">
                                    <input class="form-check-input" type="checkbox" name="capturar_documento_descuadrado" id="capturar_documento_descuadrado" style="height: 20px;">
                                    <label class="form-check-label" for="capturar_documento_descuadrado">
                                        Documentos descuadrados
                                    </label>
                                </div>
    
                                <div class="form-check form-switch col-12">
                                    <input class="form-check-input" type="checkbox" name="validar_salto_consecutivos" id="validar_salto_consecutivos" style="height: 20px;">
                                    <label class="form-check-label" for="validar_salto_consecutivos">
                                        Validar salto de consecutivos
                                    </label>
                                </div>
    
                                <div class="form-check form-switch col-12">
                                    <input class="form-check-input" type="checkbox" name="ubicacion_maximoph" id="ubicacion_maximoph" style="height: 20px;">
                                    <label class="form-check-label" for="ubicacion_maximoph">
                                        Ubicacion MaximoPh en informes
                                    </label>
                                </div>
                            </div>


                        </div>

                        <br/>

                    </div>

                    <div class="tab-pane fade" id="facturacion" role="tabpanel" aria-labelledby="facturacion-tab">

                        <div class="row" style="margin-top: 10px; padding-left: 10px;">

                            <div class="form-group col-12">
                                <label for="example-text-input" class="form-control-label">Encabezado ventas regimen</label>
                                <input type="text" class="form-control form-control-sm" name="encabezado_ventas_regimen" id="encabezado_ventas_regimen">
                            </div>

                            <div class="form-group col-12 col-sm-3 col-md-4" >
                                <label for="id_cliente_venta_defecto" class="form-control-label">Cliente por defecto Ventas </label>
                                <select name="id_cliente_venta_defecto" id="id_cliente_venta_defecto" class="form-control form-control-sm" style="width: 100%; font-size: 13px;" required>
                                </select>
                            </div>

                            <div class="form-group col-12 col-sm-3 col-md-4" >
                                <label for="cuenta_propina" class="form-control-label">Cuenta contable propina </label>
                                <input type="text" class="form-control form-control-sm" name="cuenta_propina" id="cuenta_propina">
                            </div>

                            <div class="form-group col-12 col-sm-3 col-md-4" >
                                <label for="porcentaje_propina" class="form-control-label">Porcentaje propina </label>
                                <input type="text" class="form-control form-control-sm" name="porcentaje_propina" id="porcentaje_propina" style="text-align: right;">
                            </div>

                            <div class="form-group col-12 col-sm-6 col-md-6">
                                <label for="editor-container" class="form-control-label">Observación general factura venta</label>
                                <div id="editor-container" style="height: 150px;"></div>
                                <textarea name="observacion_venta" id="observacion_venta" hidden></textarea>
                            </div>

                            <div class="col-12 col-sm-6 col-md-6">
                                <div class="form-check form-switch col-12">
                                    <input class="form-check-input" type="checkbox" name="iva_incluido" id="iva_incluido" style="height: 20px;">
                                    <label class="form-check-label" for="iva_incluido">
                                        Iva incluido
                                    </label>
                                </div>
    
                                <div class="form-check form-switch col-12">
                                    <input class="form-check-input" type="checkbox" name="vendedores_ventas" id="vendedores_ventas" style="height: 20px;">
                                    <label class="form-check-label" for="vendedores_ventas">
                                        Vendedores captura ventas
                                    </label>
                                </div>
    
                                <div class="form-check form-switch col-12">
                                    <input class="form-check-input" type="checkbox" name="recordar_ultimo_precio_venta" id="recordar_ultimo_precio_venta" style="height: 20px;">
                                    <label class="form-check-label" for="recordar_ultimo_precio_venta">
                                        Recorder ultimo precio ventas
                                    </label>
                                </div>
    
                                <div class="form-check form-switch col-12">
                                    <input class="form-check-input" type="checkbox" name="precio_ponderado" id="precio_ponderado" style="height: 20px;">
                                    <label class="form-check-label" for="precio_ponderado">
                                        Promediar precio en compras
                                    </label>
                                </div>

                                <div class="form-check form-switch col-12">
                                    <input class="form-check-input" type="checkbox" name="precios_multiples_venta" id="precios_multiples_venta" style="height: 20px;">
                                    <label class="form-check-label" for="precios_multiples_venta">
                                        Multiples precios venta
                                    </label>
                                </div>
                            </div>

                        </div>

                    </div>

                    <div class="tab-pane fade" id="nomina" role="tabpanel" aria-labelledby="nomina-tab">
                        <div class="row" style="margin-top: 10px; padding-left: 10px;">

                            <div class="form-group col-12 col-sm-6 col-md-4" >
                                <label for="salario_minimo" class="form-control-label">Valor Salario minimo </label>
                                <i class="fas fa-info icon-info" style="float: inline-end;" title="
                                    <b class='titulo-popover'>Salario mínimo:</b><br>
                                    Valor oficial vigente del salario mínimo mensual legal." data-toggle="popover" data-html="true"></i>
                                <input type="text" data-type="currency" class="form-control form-control-sm" name="salario_minimo" id="salario_minimo" style="text-align: right;">
                            </div>

                            <div class="form-group col-12 col-sm-6 col-md-4" >
                                <label for="subsidio_transporte" class="form-control-label">Valor Subsidio transporte </label>
                                <i class="fas fa-info icon-info" style="float: inline-end;" title="
                                    <b class='titulo-popover'>Subsidio de transporte:</b><br>
                                    Valor mensual otorgado a trabajadores que ganen hasta 2 salarios mínimos." data-toggle="popover" data-html="true"></i>
                                <input type="text" data-type="currency" class="form-control form-control-sm" name="subsidio_transporte" id="subsidio_transporte" style="text-align: right;">
                            </div>

                            <div class="form-group col-12 col-sm-6 col-md-4" >
                                <label for="cuenta_x_pagar_empleados" class="form-control-label">Cuenta por pagar empleados </label>
                                <i class="fas fa-info icon-info" style="float: inline-end;" title="
                                    <b class='titulo-popover'>Cuenta por pagar empleados:</b><br>
                                    Cuenta contable donde se registran las obligaciones laborales pendientes de pago." data-toggle="popover" data-html="true"></i>
                                <input type="text" class="form-control form-control-sm" name="cuenta_x_pagar_empleados" id="cuenta_x_pagar_empleados">
                            </div>

                            <div class="form-group col-12 col-sm-6 col-md-4" >
                                <label for="cuenta_contable_pago_nomina" class="form-control-label">Cuenta contable pago </label>
                                <i class="fas fa-info icon-info" style="float: inline-end;" title="
                                    <b class='titulo-popover'>Cuenta contable de pago:</b><br>
                                    Cuenta donde se registra el pago real de la nómina." data-toggle="popover" data-html="true"></i>
                                <input type="text" class="form-control form-control-sm" name="cuenta_contable_pago_nomina" id="cuenta_contable_pago_nomina">
                            </div>

                            <div class="form-group col-12 col-sm-6 col-md-4" >
                                <label for="cuenta_bancaria_nomina" class="form-control-label">Numero cuenta bancaria </label>
                                <i class="fas fa-info icon-info" style="float: inline-end;" title="
                                    <b class='titulo-popover'>Cuenta bancaria:</b><br>
                                    Número de cuenta bancaria desde la cual se realiza el pago de nómina." data-toggle="popover" data-html="true"></i>
                                <input type="text" class="form-control form-control-sm" name="cuenta_bancaria_nomina" id="cuenta_bancaria_nomina">
                            </div>

                            <div class="form-group col-12 col-sm-6 col-md-4" >
                                <label for="tipo_cuenta_banco" class="form-control-label">Tipo cuenta banco </label>
                                <i class="fas fa-info icon-info" style="float: inline-end;" title="
                                    <b class='titulo-popover'>Tipo de cuenta:</b><br>
                                    Selecciona si la cuenta es de ahorros o corriente." data-toggle="popover" data-html="true"></i>
                                <select name="tipo_cuenta_banco" id="tipo_cuenta_banco" class="form-control form-control-sm" style="width: 100%; font-size: 13px;" required>
                                    <option value="ahorros">Ahorros</option>
                                    <option value="corrientes">Corrientes</option>
                                </select>
                            </div>

                            <div class="form-group col-12 col-sm-6 col-md-4" >
                                <label for="redondeo_nomina" class="form-control-label">Redondeo Nomina</label>
                                <input type="number" class="form-control form-control-sm" name="redondeo_nomina" id="redondeo_nomina">
                            </div>

                            <div class="form-group col-12 col-sm-6 col-md-4" >
                                <label for="id_comprobante_nomina" class="form-control-label">Comprobante nomina </label>
                                <select name="id_comprobante_nomina" id="id_comprobante_nomina" class="form-control form-control-sm" style="width: 100%; font-size: 13px;" required>
                                </select>
                            </div>

                            <div class="form-group col-12 col-sm-6 col-md-4" >
                                <label for="id_comprobante_parafiscales" class="form-control-label">Comprobante parafiscales </label>
                                <select name="id_comprobante_parafiscales" id="id_comprobante_parafiscales" class="form-control form-control-sm" style="width: 100%; font-size: 13px;" required>
                                </select>
                            </div>

                            <div class="form-group col-12 col-sm-6 col-md-4" >
                                <label for="id_comprobante_seguridad_social" class="form-control-label">Comprobante seguridad social </label>
                                <select name="id_comprobante_seguridad_social" id="id_comprobante_seguridad_social" class="form-control form-control-sm" style="width: 100%; font-size: 13px;" required>
                                </select>
                            </div>

                            <div class="form-group col-12 col-sm-6 col-md-4" >
                                <label for="id_comprobante_prestaciones_sociales" class="form-control-label">Comprobante prestaciones sociales </label>
                                <select name="id_comprobante_prestaciones_sociales" id="id_comprobante_prestaciones_sociales" class="form-control form-control-sm" style="width: 100%; font-size: 13px;" required>
                                </select>
                            </div>

                            <div class="form-check form-switch col-12 col-sm-6 col-md-4">
                                <input class="form-check-input" type="checkbox" name="no_exonerado_parafiscales" id="no_exonerado_parafiscales" style="height: 20px;">
                                &nbsp;&nbsp;
                                <i class="fas fa-info icon-info" style="float: inline-end;" title="
                                    <b class='titulo-popover'>No exonerado:</b><br>
                                    Indica si la empresa NO está exonerada del pago de aportes parafiscales (SENA, ICBF, cajas)." data-toggle="popover" data-html="true"></i>
                                <label class="form-check-label" for="no_exonerado_parafiscales">
                                    No exonerado parafiscales
                                </label>
                            </div>

                            <br/><br/><br/>

                        </div> 
                    </div>

                    <div class="tab-pane fade" id="notificaciones" role="tabpanel" aria-labelledby="notificaciones-tab">
                        <br/>
                        <div id="div-canales-eco" class="row" style="padding: 5px;">
                            <h6 class="section-title bg-light p-2 mb-3">1. Canales de Comunicación</h6> <br/>
                            
                            <div class="row" id="contenedor-canales">
                                
                                <div class="col-12 text-center py-5">
                                    <div class="spinner-border text-primary" role="status">
                                        <span class="visually-hidden">Cargando...</span>
                                    </div>
                                    <p class="text-sm mt-2 text-secondary">Obteniendo credenciales...</p>
                                </div>

                            </div>
                            
                        </div>

                        <div id="div-token-eco" class="container-fluid py-2" style="display: none;">
                            <div class="row justify-content-center">
                                <div class="col-lg-4 col-md-6">
                                    <div class="card shadow-sm text-center p-3 border-radius-xl">
                                        
                                        <div class="icon icon-shape icon-md bg-gradient-primary shadow mx-auto mb-2 border-radius-md">
                                            <i class="fas fa-key text-white opacity-10" style="font-size: 1rem;"></i>
                                        </div>

                                        <h6 class="font-weight-bolder mb-1">Autenticación Requerida</h6>
                                        
                                        <p class="text-secondary text-xs mb-3 px-2">
                                            Genera un token de acceso para configurar WhatsApp/Email.
                                        </p>

                                        <div id="btn-container-token">
                                            <button type="button" class="btn btn-sm bg-gradient-dark mb-0 w-100" onclick="generarTokenEco()">
                                                <i class="fas fa-sync-alt me-1"></i> Generar Token
                                            </button>
                                        </div>

                                        <div id="spinner-token" style="display: none;">
                                            <div class="spinner-border spinner-border-sm text-primary mt-2" role="status"></div>
                                        </div>

                                    </div>
                                </div>
                            </div>
                        </div>
                        <br/>
                    </div>

                    <!-- FACTURACION ELECTRONICA: habilitación DIAN por medio del API Fe2 -->
                    <div class="tab-pane fade" id="fe-habilitacion" role="tabpanel" aria-labelledby="fe-habilitacion-tab">
                        <div class="fe-guia">

                            <div class="fe-cabecera">
                                <div>
                                    <h5 class="fe-titulo">Facturación electrónica</h5>
                                    <p class="fe-subtitulo" id="fe-resumen">Consultando el estado...</p>
                                </div>
                                <span class="fe-ambiente" id="fe-ambiente" style="display: none;"></span>
                            </div>
                            <div class="fe-barra" aria-hidden="true"><span id="fe-barra-avance"></span></div>

                            <div class="fe-aviso fe-aviso-error" id="fe-error-fe2" role="alert" style="display: none;">
                                <i class="fas fa-exclamation-triangle" aria-hidden="true"></i>
                                <span id="fe-error-texto"></span>
                                <button type="button" class="fe-enlace" id="fe-reintentar">Reintentar</button>
                            </div>
                            <div class="fe-aviso fe-aviso-ok" id="fe-listo" style="display: none;">
                                <i class="fas fa-check-circle" aria-hidden="true"></i>
                                <span id="fe-listo-texto"></span>
                            </div>

                            <div id="fe-pasos" style="display: none;">

                                <!-- PASO 1 -->
                                <section class="fe-paso" id="fe-paso-empresa">
                                    <button type="button" class="fe-paso-cabeza" aria-expanded="false" aria-controls="fe-cuerpo-empresa">
                                        <span class="fe-numero" data-numero="1">1</span>
                                        <span class="fe-paso-textos">
                                            <span class="fe-paso-titulo">Registra la empresa</span>
                                            <span class="fe-paso-detalle"></span>
                                        </span>
                                        <i class="fas fa-chevron-down fe-flecha" aria-hidden="true"></i>
                                    </button>
                                    <div class="fe-paso-cuerpo" id="fe-cuerpo-empresa">
                                        <p class="fe-ayuda"><b id="fe_nombre"></b> · NIT <span id="fe_nit"></span>. Revisa los datos y completa lo que falte.</p>
                                        <div class="row">
                                            <div class="form-group col-12 col-md-6">
                                                <label class="form-control-label" for="fe_email">Correo de la empresa</label>
                                                <input type="email" class="form-control form-control-sm" id="fe_email">
                                            </div>
                                            <div class="form-group col-12 col-md-6">
                                                <label class="form-control-label" for="fe_telefono">Teléfono</label>
                                                <input type="text" inputmode="numeric" class="form-control form-control-sm" id="fe_telefono" placeholder="De 7 a 10 dígitos">
                                            </div>
                                            <div class="form-group col-12 col-md-6">
                                                <label class="form-control-label" for="fe_direccion">Dirección</label>
                                                <input type="text" class="form-control form-control-sm" id="fe_direccion">
                                            </div>
                                            <div class="form-group col-12 col-md-6">
                                                <label class="form-control-label" for="fe_id_ciudad">Municipio</label>
                                                <select id="fe_id_ciudad" class="form-control form-control-sm" style="width: 100%;"></select>
                                            </div>
                                            <div class="form-group col-12 col-md-6">
                                                <label class="form-control-label" for="fe_regimen">Régimen de IVA</label>
                                                <select id="fe_regimen" class="form-control form-control-sm">
                                                    <option value="48">Responsable de IVA</option>
                                                    <option value="49">No responsable de IVA</option>
                                                </select>
                                            </div>
                                            <div class="form-group col-12 col-md-6">
                                                <label class="form-control-label" for="fe_responsabilidad">Responsabilidad fiscal</label>
                                                <select id="fe_responsabilidad" class="form-control form-control-sm">
                                                    <option value="O-13">O-13 Gran contribuyente</option>
                                                    <option value="O-15">O-15 Autorretenedor</option>
                                                    <option value="O-23">O-23 Agente de retención IVA</option>
                                                    <option value="O-47">O-47 Régimen simple de tributación</option>
                                                    <option value="R-99-PN">R-99-PN No aplica / otros</option>
                                                </select>
                                            </div>
                                            <div class="form-group col-12 col-md-6">
                                                <label class="form-control-label" for="fe_matricula">Matrícula mercantil (opcional)</label>
                                                <input type="text" class="form-control form-control-sm" id="fe_matricula">
                                            </div>
                                        </div>
                                        <button type="button" class="btn btn-primary mb-0" id="fe-crear-empresa">Registrar empresa</button>
                                    </div>
                                </section>

                                <!-- PASO 2 -->
                                <section class="fe-paso" id="fe-paso-certificado">
                                    <button type="button" class="fe-paso-cabeza" aria-expanded="false" aria-controls="fe-cuerpo-certificado">
                                        <span class="fe-numero" data-numero="2">2</span>
                                        <span class="fe-paso-textos">
                                            <span class="fe-paso-titulo">Carga tu certificado digital</span>
                                            <span class="fe-paso-detalle"></span>
                                        </span>
                                        <i class="fas fa-chevron-down fe-flecha" aria-hidden="true"></i>
                                    </button>
                                    <div class="fe-paso-cuerpo" id="fe-cuerpo-certificado">
                                        <p class="fe-ayuda">Es el archivo .p12 o .pfx que te entregó la entidad certificadora, con su contraseña.</p>
                                        <div class="fe-archivo">
                                            <input type="file" id="fe_certificado" accept=".p12,.pfx" aria-label="Archivo del certificado">
                                            <i class="fas fa-file-upload" aria-hidden="true"></i>
                                            <span id="fe-archivo-nombre">Elige el archivo o arrástralo aquí</span>
                                        </div>
                                        <div class="form-group fe-corto">
                                            <label class="form-control-label" for="fe_certificado_password">Contraseña del certificado</label>
                                            <input type="password" class="form-control form-control-sm" id="fe_certificado_password" autocomplete="new-password">
                                        </div>
                                        <button type="button" class="btn btn-primary mb-0" id="fe-subir-certificado">Cargar certificado</button>
                                    </div>
                                </section>

                                <!-- PASO 3 -->
                                <section class="fe-paso" id="fe-paso-dian">
                                    <button type="button" class="fe-paso-cabeza" aria-expanded="false" aria-controls="fe-cuerpo-dian">
                                        <span class="fe-numero" data-numero="3">3</span>
                                        <span class="fe-paso-textos">
                                            <span class="fe-paso-titulo">Conecta con la DIAN</span>
                                            <span class="fe-paso-detalle"></span>
                                        </span>
                                        <i class="fas fa-chevron-down fe-flecha" aria-hidden="true"></i>
                                    </button>
                                    <div class="fe-paso-cuerpo" id="fe-cuerpo-dian">
                                        <div id="fe-dian-formulario">
                                            <p class="fe-ayuda">
                                                <a href="https://catalogo-vpfe-hab.dian.gov.co/User/Login" target="_blank" rel="noopener noreferrer">Pide el acceso en la página de la DIAN</a>.
                                                Te llega un correo: en el botón <b>Ingrese aquí</b>, haz clic derecho, copia el enlace y pégalo abajo. Dura 60 minutos.
                                            </p>
                                            <div class="form-group">
                                                <label class="form-control-label" for="fe_enlace_texto">Enlace del correo de la DIAN</label>
                                                <textarea class="form-control form-control-sm" id="fe_enlace_texto" rows="2" placeholder="https://catalogo-vpfe-hab.dian.gov.co/User/AuthToken?..." autocomplete="off" spellcheck="false"></textarea>
                                            </div>
                                            <div class="form-check fe-autorizo">
                                                <input class="form-check-input" type="checkbox" id="fe_autorizo">
                                                <label class="form-check-label" for="fe_autorizo">Autorizo a PortafolioERP a entrar con este enlace al portal de habilitación de la DIAN y registrar el software propio a nombre de esta empresa.</label>
                                            </div>
                                            <button type="button" class="btn btn-primary mb-0" id="fe-automatica">Conectar con la DIAN</button>
                                            <p class="fe-ayuda mt-2 mb-0" id="fe-espera" role="status" style="display: none;">Estamos configurando el software en la DIAN. Puede tardar unos minutos; no cierres esta página.</p>

                                            <details class="fe-manual">
                                                <summary>¿No funcionó? Escribe los datos a mano</summary>
                                                <p class="fe-ayuda">
                                                    <button type="button" class="fe-enlace" id="fe-abrir-dian">Abre el portal con el enlace de arriba</button>,
                                                    entra a Factura electrónica → Configurar modos de operación → Software propio y copia estos tres datos.
                                                </p>
                                                <div class="row">
                                                    <div class="form-group col-12 col-md-8">
                                                        <label class="form-control-label" for="fe_software_id">ID del software</label>
                                                        <input type="text" class="form-control form-control-sm" id="fe_software_id" autocomplete="off">
                                                    </div>
                                                    <div class="form-group col-12 col-md-4">
                                                        <label class="form-control-label" for="fe_pin">PIN del software</label>
                                                        <input type="text" inputmode="numeric" class="form-control form-control-sm" id="fe_pin" autocomplete="off">
                                                    </div>
                                                    <div class="form-group col-12 col-md-8">
                                                        <label class="form-control-label" for="fe_test_set_id">ID del set de pruebas (TestSetId)</label>
                                                        <input type="text" class="form-control form-control-sm" id="fe_test_set_id" autocomplete="off">
                                                    </div>
                                                </div>
                                                <button type="button" class="btn btn-outline-primary mb-0" id="fe-guardar-dian">Guardar datos</button>
                                            </details>
                                        </div>
                                        <p class="fe-ayuda mb-0" id="fe-dian-produccion" style="display: none;">La empresa ya está en producción, así que esta conexión no se puede cambiar desde aquí.</p>
                                    </div>
                                </section>
                            </div>
                        </div>
                    </div>

                    <!-- APLICACIONES: pasarelas de pago de la empresa. Lo pinta entorno-controller.js -->
                    <div class="tab-pane fade" id="aplicaciones" role="tabpanel" aria-labelledby="aplicaciones-tab">
                        <div class="fe-guia">
                            <h5 class="fe-titulo">Pagos en línea</h5>
                            <p class="fe-subtitulo mb-3">Tus clientes abren el enlace de su factura, pagan lo que deben y el recibo se crea solo. El dinero llega a tu cuenta.</p>
                            <div id="app-lista" aria-live="polite"><p class="fe-ayuda">Cargando...</p></div>
                            <div id="app-cobros"></div>
                        </div>
                    </div>

                </div>
                <div class="entorno-guardar" id="entorno-guardar">
                    <button type="button" class="btn btn-primary btn-sm" id="updateEntorno">Actualizar datos</button>
                    <button id="updateEntornoLoading" class="btn btn-success btn-sm ms-auto" style="display:none; float: left;" disabled>
                        Cargando
                        <i class="fas fa-spinner fa-spin"></i>
                    </button>
                </div>
                <!--  -->
            </form>
        </div>

    </div>
</div>

<script>
    var variablesEntorno = JSON.parse('<?php echo $variables_entorno; ?>');
</script>