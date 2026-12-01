<?php

namespace App\Http\Controllers\Capturas;

use DB;
use Carbon\Carbon;
use App\Helpers\Extracto;
use App\Helpers\Documento;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use App\Helpers\Printers\GastosPdf;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Traits\BegConsecutiveTrait;
use App\Http\Controllers\Traits\BegDocumentHelpersTrait;
//MODELS
use App\Models\Sistema\Nits;
use App\Models\Empresas\Empresa;
use App\Models\Sistema\ConGastos;
use App\Models\Sistema\PlanCuentas;
use App\Models\Sistema\Comprobantes;
use App\Models\Sistema\CentroCostos;
use App\Models\Sistema\FacFormasPago;
use App\Models\Sistema\ConGastoPagos;
use App\Models\Sistema\ArchivosCache;
use App\Models\Sistema\FacResoluciones;
use App\Models\Sistema\ConGastoDetalles;
use App\Models\Sistema\VariablesEntorno;
use App\Models\Sistema\ConConceptoGastos;
use App\Models\Sistema\DocumentosGeneral;
use App\Models\Sistema\ArchivosGenerales;

class GastosController extends Controller
{
    use BegConsecutiveTrait;
    use BegDocumentHelpersTrait;

    protected $tipoRetencion = 'cuenta_retencion';
    protected $retenciones = [];
    protected $messages = null;
    protected $proveedor = null;
    protected $cuentasContables = [
        "cuenta_gasto" => ["valor" => "subtotal"],
        // "cuenta_descento" => ["valor" => "descuento_valor"],
        "cuenta_iva" => ["valor" => "iva_valor"],
        "cuenta_reteica" => ["valor" => "rete_ica_valor"],
    ];
    protected $totalesFactura = [
        'base_retencion' => 0,
        'porcentaje_rete_fuente' => 0,
        'porcentaje_rete_ica' => 0,
        'id_cuenta_rete_fuente' => null,
        'subtotal' => 0,
        'total_iva' => 0,
        'total_no_iva' => 0,
        'total_rete_fuente' => 0,
        'total_rete_ica' => 0,
        'total_descuento' => 0,
        'total_gasto' => 0,
        'total_pagado' => 0
    ];

    public function __construct()
	{
		$this->messages = [
            'required' => 'El campo :attribute es requerido.',
            'exists' => 'El :attribute es inválido.',
            'numeric' => 'El campo :attribute debe ser un valor numérico.',
            'string' => 'El campo :attribute debe ser texto',
            'array' => 'El campo :attribute debe ser un arreglo.',
            'date' => 'El campo :attribute debe ser una fecha válida.',
        ];
	}

    public function index ()
    {
        $porcentaje_iva_aiu = VariablesEntorno::where('nombre', 'porcentaje_iva_aiu')->first();
        $redondeo_gastos = VariablesEntorno::where('nombre', 'redondeo_gastos')->first();
        $valor_uvt = VariablesEntorno::where('nombre', 'valor_uvt')->first();

        $data = [
            'comprobantes' => Comprobantes::where('tipo_comprobante', Comprobantes::TIPO_GASTOS)->get(),
            'porcentaje_iva_aiu' => $porcentaje_iva_aiu ? $porcentaje_iva_aiu->valor : 0,
            'redondeo_gastos' => $redondeo_gastos ? $redondeo_gastos->valor : NULL,
            'valor_uvt' => $valor_uvt ? $valor_uvt->valor : 0,
            'centro_costos' => CentroCostos::get(),
        ];

        return view('pages.capturas.gasto.gasto-view', $data);
    }

    public function create (Request $request)
    {
        $rules = [
            'id_proveedor' => 'required|exists:sam.nits,id',
            'fecha_manual' => 'required|date',
            'id_comprobante' => 'required|exists:sam.comprobantes,id',
            'id_centro_costos' => 'required|exists:sam.centro_costos,id',
            'consecutivo' => 'required',
            'gastos' => 'array|required',
            'gastos.*.id_concepto' => 'required|exists:sam.con_concepto_gastos,id',
            'gastos.*.valor_gasto' => 'required',
            'gastos.*.descuento_gasto' => 'nullable',
            'gastos.*.porcentaje_descuento_gasto' => 'nullable',
            'gastos.*.total_valor_gasto' => 'required',
            'gastos.*.observacion' => 'nullable',
            'pagos' => 'array|required',
            'pagos.*.id' => 'required|exists:sam.fac_formas_pagos,id',
            'pagos.*.valor' => 'required',

        ];

        $validator = Validator::make($request->all(), $rules, $this->messages);

		if ($validator->fails()){
            return response()->json([
                "success"=> false,
                'data' => [],
                "message" => $validator->errors()
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $actualizarConsecutivo = true;

        // Verificar que exista el comprobante
        $comprobanteGasto = Comprobantes::find($request->get('id_comprobante'));
        if(!$comprobanteGasto) {
            return response()->json([
                "success"=> false,
                'data' => [],
                "message"=> ['Comprobante recibo' => ['El Comprobante del recibo es incorrecto!']]
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Verificar fecha manual
        if (!$request->get('fecha_manual')) {
            return response()->json([
                "success"=> false,
                'data' => [],
                "message" => ['fecha_manual' => ['mensaje' => 'La fecha es incorrecta']]
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Verificar si se encuentra en una fecha cerrada
        $isFechaCierreLimit = $this->isFechaCierreLimit($request->get('fecha_manual'));
        if ($isFechaCierreLimit) {
			return response()->json([
                "success" => false,
                'data' => [],
                "message" => ['fecha_manual' => ['mensaje' => 'No permite digitar documentos con fecha inferior al '. $request->get('fecha_manual')]]
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
		}

        // Verificar si el consecutivo está en uso (con o sin recibo)
        $gasto = $request->get('id_gasto') ? ConGastos::find($request->get('id_gasto')) : null;
        $consecutivoUsado = $this->consecutivoUsado(
            $comprobanteGasto,
            $request->get('consecutivo'),
            $request->get('fecha_manual'),
            $gasto
        );

        if ($consecutivoUsado) {
            return response()->json([
                "success" => false,
                'data' => [],
                "message" => "El consecutivo {$request->get('consecutivo')} ya está en uso."
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            DB::connection('sam')->beginTransaction();
            
            $porcentaje_iva_aiu = VariablesEntorno::where('nombre', 'porcentaje_iva_aiu')->first();
            $porcentaje_iva_aiu = $porcentaje_iva_aiu ? $porcentaje_iva_aiu->valor : 0;
            
            $this->proveedor = $this->findProveedor($request->get('id_proveedor'), $request->get('calcula_retencion'));
            $responsabilidades = $this->getResponsabilidades($this->proveedor->id_responsabilidades);
            $consecutivo = $this->getNextConsecutive($request->get('id_comprobante'), $request->get('fecha_manual'));

            if (!auth()->user()->can("gasto update")) {
                $request->request->add(['consecutivo' => $consecutivo]);
            } else if ($consecutivo != $request->get('consecutivo')) {
                $actualizarConsecutivo = false;
            }

            // Eliminar datos del gasto anterior
            if ($gasto) {
                $actualizarConsecutivo = false;
                $gasto->documentos()->delete();
                $gasto->archivos()->delete();
                $gasto->detalles()->delete();
                $gasto->pagos()->delete();
                $gasto->delete();
            }

            if (!in_array('5', $responsabilidades)) {
                $this->tipoRetencion = 'cuenta_retencion_declarante';
            }
            
            //CREAR FACTURA GASTO
            $gasto = $this->createFacturaGasto($request);

            //GUARDAR DETALLE & MOVIMIENTO CONTABLE GASTOS
            $documentoGeneral = new Documento(
                $request->get('id_comprobante'),
                $gasto,
                $request->get('fecha_manual'),
                $request->get('consecutivo'),
                false
            );

            $porcentaje_iva_aiu = VariablesEntorno::where('nombre', 'porcentaje_iva_aiu')->first();
            $porcentaje_iva_aiu = $porcentaje_iva_aiu ? $porcentaje_iva_aiu->valor : 0;

            $redondeo_gastos = VariablesEntorno::where('nombre', 'redondeo_gastos')->first();
            $redondeo_gastos = $redondeo_gastos && isset($redondeo_gastos->valor) ? floatval($redondeo_gastos->valor) : null;

            //AGREGAR MOVIMIENTO DE CUENTAS POR GASTO
            foreach ($request->get('gastos') as $movimiento) {
                $movimiento = (object)$movimiento;

                $conceptoGasto = ConConceptoGastos::with(
                    'cuenta_gasto.tipos_cuenta',
                    'cuenta_reteica.tipos_cuenta',
                    'cuenta_descento.tipos_cuenta',
                    'cuenta_iva.impuesto',
                    'cuenta_retencion.impuesto',
                    'cuenta_retencion_declarante.impuesto',
                    'cuenta_iva.tipos_cuenta',
                    'cuenta_retencion.tipos_cuenta',
                    'cuenta_retencion_declarante.tipos_cuenta',
                )->find($movimiento->id_concepto);

                $porcentajeRetencion = $this->totalesFactura['porcentaje_rete_fuente'];
                $porcentajeReteIca = $this->totalesFactura['porcentaje_rete_ica'];
                $porcentajeIva = 0;

                if ($conceptoGasto->cuenta_iva && floatval($conceptoGasto->cuenta_iva->impuesto->porcentaje)) {
                    $porcentajeIva = floatval($conceptoGasto->cuenta_iva->impuesto->porcentaje);
                } else if (!$conceptoGasto->cuenta_iva && $this->proveedor->porcentaje_aiu && $porcentaje_iva_aiu) {
                    $porcentajeIva = $porcentaje_iva_aiu;
                }

                $baseAIU = 0;
                $calcularRetencion = intval($this->totalesFactura['total_rete_fuente']) ? true : false;
                $subtotalGasto = $this->redondearGasto($movimiento->valor_gasto - $movimiento->descuento_gasto, $redondeo_gastos);

                if (floatval($this->proveedor->porcentaje_aiu)) {

                    $ivaGasto = 0;
                    $baseAIU = $this->redondearGasto($subtotalGasto * ($this->proveedor->porcentaje_aiu / 100), $redondeo_gastos);

                    if ($porcentajeIva) {
                        $ivaGasto = $porcentajeIva ? $baseAIU * ($porcentajeIva / 100) : 0;
                    } else if ($porcentaje_iva_aiu) {
                        $ivaGasto = $baseAIU * ($porcentaje_iva_aiu / 100);
                    }
                    
                    $ivaGasto = $this->redondearGasto($ivaGasto, $redondeo_gastos);
                    $retencionGasto =  $calcularRetencion ? $this->redondearGasto($porcentajeRetencion ? ($subtotalGasto - $movimiento->no_valor_iva) * ($porcentajeRetencion / 100) : 0, $redondeo_gastos) : 0;
                    $reteIcaGasto = $this->redondearGasto($porcentajeReteIca ? $baseAIU * ($porcentajeReteIca / 1000) : 0, $redondeo_gastos);
                    $totalGasto = $this->redondearGasto(($subtotalGasto) - ($retencionGasto + $reteIcaGasto), $redondeo_gastos);
                    
                    $subtotalGasto+= $ivaGasto;
                } else {
                    
                    $ivaGasto = $this->redondearGasto(($movimiento->no_valor_iva + $movimiento->valor_iva), $redondeo_gastos);
                    $retencionGasto = $calcularRetencion ? $this->redondearGasto($porcentajeRetencion ? ($subtotalGasto) * ($porcentajeRetencion / 100) : 0, $redondeo_gastos) : 0;
                    $reteIcaGasto = $this->redondearGasto($porcentajeReteIca ? ($subtotalGasto) * ($porcentajeReteIca / 1000) : 0, $redondeo_gastos);
                    $totalGasto = $this->redondearGasto(($subtotalGasto + $ivaGasto) - ($retencionGasto + $reteIcaGasto), $redondeo_gastos);
                }

                if ($this->proveedor->sumar_aiu) {
                    $totalGasto+= $baseAIU;
                    $subtotalGasto+= $baseAIU;
                }

                $detalleGasto = ConGastoDetalles::create([
                    'id_gasto' => $gasto->id,
                    'id_concepto_gastos' => $movimiento->id_concepto,
                    'id_cuenta_gasto' => $conceptoGasto->id_cuenta_gasto,
                    'id_cuenta_iva' => $conceptoGasto->id_cuenta_iva,
                    'id_cuenta_retencion' => $conceptoGasto->id_cuenta_retencion,
                    'id_cuenta_reteica' => $conceptoGasto->id_cuenta_reteica,
                    'id_cuenta_retencion_declarante' => $conceptoGasto->id_cuenta_retencion_declarante,
                    'observacion' => $movimiento->observacion,
                    'subtotal' => $subtotalGasto,
                    'aiu_porcentaje' => $this->proveedor->porcentaje_aiu,
                    'aiu_valor' => $baseAIU,
                    'descuento_porcentaje' => $movimiento->porcentaje_descuento_gasto,
                    'rete_fuente_porcentaje' => $porcentajeRetencion,
                    'rete_ica_porcentaje' => $porcentajeReteIca,
                    'descuento_valor' => $movimiento->descuento_gasto,
                    'rete_fuente_valor' => $retencionGasto,
                    'rete_ica_valor' => $reteIcaGasto,
                    'iva_porcentaje' => $porcentajeIva,
                    'iva_valor' => $ivaGasto,
                    'total' => $totalGasto,
                    'created_by' => request()->user()->id,
                    'updated_by' => request()->user()->id
                ]);

                if ($movimiento->no_valor_iva) {
                    $detalleGasto->subtotal+= $movimiento->no_valor_iva;
                }

                foreach ($this->cuentasContables as $cuentaKey => $cuenta) {

                    $cuentaRecord = $conceptoGasto->{$cuentaKey};
                    if (!$cuentaRecord) continue;
                    
                    $naturalezaCuenta = $cuentaRecord->naturaleza_compras;

                    if (count($cuentaRecord->tipos_cuenta)) {
                        foreach ($cuentaRecord->tipos_cuenta as $tipoCuenta) {
                            if ($tipoCuenta->id_tipo_cuenta == 7) {
                                $naturalezaCuenta = $cuentaRecord->naturaleza_cuenta;
                                break;
                            }
                        }
                    }

                    $keyValorItem = $cuenta["valor"];
                    $valorTotal = $detalleGasto->{$keyValorItem};

                    $doc = new DocumentosGeneral([
                        "id_cuenta" => $cuentaRecord->id,
                        "id_nit" => $cuentaRecord->exige_nit ? $gasto->id_proveedor : null,
                        "id_centro_costos" => $cuentaRecord->exige_centro_costos ? $request->get('id_centro_costos') : null,
                        "concepto" => $cuentaRecord->exige_concepto ? 'GASTO: '.$movimiento->observacion : null,
                        "documento_referencia" => $cuentaRecord->exige_documento_referencia ? $gasto->documento_referencia : null,
                        "debito" => $valorTotal,
                        "credito" => $valorTotal,
                        "created_by" => request()->user()->id,
                        "updated_by" => request()->user()->id
                    ]);
                    $documentoGeneral->addRow($doc, $naturalezaCuenta);
                }
            }
            
            //AGREGAR RETE FUENTE
            if ($this->totalesFactura['total_rete_fuente']) {
                $cuentaRetencion = PlanCuentas::whereId($this->totalesFactura['id_cuenta_rete_fuente'])->first();
                
                if ($cuentaRetencion->naturaleza_compras == PlanCuentas::DEBITO || $cuentaRetencion->naturaleza_compras == PlanCuentas::CREDITO) {
                    $doc = new DocumentosGeneral([
                        "id_cuenta" => $cuentaRetencion->id,
                        "id_nit" => $cuentaRetencion->exige_nit ? $gasto->id_proveedor : null,
                        "id_centro_costos" => $cuentaRetencion->exige_centro_costos ? $request->get('id_centro_costos') : null,
                        "concepto" => $cuentaRetencion->exige_concepto ? 'GASTO: RETENCIÓN' : null,
                        "documento_referencia" => $cuentaRetencion->exige_documento_referencia ? $gasto->documento_referencia : null,
                        "debito" => $this->totalesFactura['total_rete_fuente'],
                        "credito" => $this->totalesFactura['total_rete_fuente'],
                        "created_by" => request()->user()->id,
                        "updated_by" => request()->user()->id
                    ]);
                    $documentoGeneral->addRow($doc, $cuentaRetencion->naturaleza_compras);
                } else {
                    DB::connection('sam')->rollback();
                    return response()->json([
                        "success"=>false,
                        'data' => [],
                        "message"=> ['Cuenta retención' => ['La cuenta '.$cuentaRetencion->cuenta. ' - ' .$cuentaRetencion->nombre. ' no tiene naturaleza en compras']]
                    ], Response::HTTP_UNPROCESSABLE_ENTITY);
                }
            }

            //AGREGAR FORMAS DE PAGO
            $totalGasto = $this->totalesFactura['total_pagado'];
            foreach ($request->get('pagos') as $pagoItem) {
                
                $pagoItem = (object)$pagoItem;
                $totalGasto-= $pagoItem->valor;
                $formaPago = $this->findFormaPago($pagoItem->id);
                $documentoReferenciaAnticipos = $this->isAnticiposDocumentoRefe($formaPago, $this->proveedor->id);

                //CRUSAR ANTICIPOS
                if (count($documentoReferenciaAnticipos)) {

                    $pagoAnticipos = $pagoItem->valor;

                    foreach ($documentoReferenciaAnticipos as $anticipos) {

                        $naturaleza = $formaPago->cuenta->naturaleza_egresos;

                        if ($formaPago->cuenta?->tipos_cuenta) {
                            foreach ($formaPago->cuenta->tipos_cuenta as $tipos_cuenta) {
                                if ($tipos_cuenta->id_tipo_cuenta == 7) {
                                    $naturaleza = $formaPago->cuenta->naturaleza_compras;
                                }
                            }
                        }

                        if (!$pagoAnticipos) {
                            break;
                        }

                        $anticipoUsado = 0;
                        $anticipoDisponible = floatval($anticipos->saldo);

                        if ($anticipoDisponible >= $pagoAnticipos) {
                            $anticipoUsado = $pagoAnticipos;
                        } else {
                            $anticipoUsado = $anticipoDisponible;
                        }

                        $pagoAnticipos-= $anticipoUsado;

                        $doc = $this->addFormaPago(
                            $anticipos->documento_referencia,
                            $formaPago,
                            $this->proveedor,
                            $pagoItem,
                            $gasto,
                            $anticipoUsado,
                            $totalGasto
                        );
                        $documentoGeneral->addRow($doc, $naturaleza);
                    }
                } else {
                    $naturaleza = $formaPago->cuenta->naturaleza_egresos;
                    
                    if ($formaPago->cuenta?->tipos_cuenta) {
                        foreach ($formaPago->cuenta->tipos_cuenta as $tipos_cuenta) {
                            if ($tipos_cuenta->id_tipo_cuenta == 4) {
                                $naturaleza = $formaPago->cuenta->naturaleza_compras;
                            }
                        }
                    }

                    $doc = $this->addFormaPago(
                        $request->get('documento_referencia'),
                        $formaPago,
                        $this->proveedor,
                        $pagoItem,
                        $gasto,
                        $pagoItem->valor,
                        $totalGasto
                    );
                    $documentoGeneral->addRow($doc, $naturaleza);
                }
            }

            // PROCESAR ARCHIVOS
            $archivos = $request->get('archivos');
            if (count($archivos)) {
                foreach ($archivos as $archivo) {
                    $archivoCache = ArchivosCache::where('id', $archivo['id'])->first();
                    if ($archivoCache && Storage::exists($archivoCache->relative_path)) {
                        $finalPath = 'portafolio/empresas/'.request()->user()->id_empresa.'/gastos/'.$archivoCache->name_file;
                        Storage::move($archivoCache->relative_path, $finalPath);
                        
                        $archivo = new ArchivosGenerales([
                            'tipo_archivo' => $archivoCache->tipo_archivo,
                            'url_archivo' => $finalPath,
                            'estado' => 1,
                            'created_by' => request()->user()->id,
                            'updated_by' => request()->user()->id
                        ]);
                        $archivo->relation()->associate($gasto);
                        $gasto->archivos()->save($archivo);
                        $archivoCache->delete();
                    } else {
                        $archivo = ArchivosGenerales::where('id', $archivo['id'])->first();
                        if ($archivo) {
                            $archivo->relation()->associate($gasto);
                            $gasto->archivos()->save($archivo);
                        }
                    }
                }
            }

            if ($actualizarConsecutivo) {
                $this->updateConsecutivo($request->get('id_comprobante'), $request->get('consecutivo'));
            }
            
            if (!$documentoGeneral->save()) {

				DB::connection('sam')->rollback();
				return response()->json([
					'success'=>	false,
					'data' => [],
					'message'=> $documentoGeneral->getErrors()
				], Response::HTTP_UNPROCESSABLE_ENTITY);
			}

            DB::connection('sam')->commit();

            return response()->json([
				'success'=>	true,
				'data' => $documentoGeneral->getRows(),
				'impresion' => $comprobanteGasto->imprimir_en_capturas ? $gasto->id : '',
				'message'=> 'Gasto creada con exito!'
			], Response::HTTP_OK);

        } catch (Exception $e) {

			DB::connection('sam')->rollback();
            return response()->json([
                "success"=>false,
                'data' => [],
                "message"=>$e->getMessage()
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    public function find (Request $request) 
    {
        $rules = [
            'id_comprobante' => 'required|exists:sam.comprobantes,id',
			'fecha_manual' => 'required|date',
			'consecutivo' => 'required',
        ];

        $validator = Validator::make($request->all(), $rules, $this->messages);

		if ($validator->fails()){
            return response()->json([
                "success"=>false,
                'data' => [],
                "message"=>$validator->errors()
            ], 400);
        }

        $comprobante = Comprobantes::where('id', $request->get('id_comprobante'))->first();

        $gasto = ConGastos::with(
                'nit',
                'pagos',
                'archivos',
                'documentos',
                'detalles.concepto',
                'detalles.cuenta_retencion.impuesto',
                'detalles.cuenta_retencion_declarante.impuesto'
            )
            ->where('id_comprobante', $request->get('id_comprobante'))
            ->where('consecutivo', $request->get('consecutivo'));

        if ($comprobante->tipo_consecutivo == Comprobantes::CONSECUTIVO_MENSUAL) {
            $this->filterCapturaMensual($gasto, $request->get('fecha_manual'));
        }

        return response()->json([
			'success'=>	true,
			'data' => $gasto->first(),
			'message'=> 'Gasto cargado con exito!'
		]);
    }

    public function showPdf(Request $request, $id)
    {
        $gasto = ConGastos::whereId($id)
            ->with('comprobante')
            ->first();

        if(!$gasto) {
            return response()->json([
                'success'=>	false,
                'data' => [],
                'message'=> 'El gasto no existe'
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $empresa = Empresa::where('token_db', $request->user()['has_empresa'])->first();
        $claveUrl = $this->generarClavePDF($empresa->id, $gasto->id_comprobante, $gasto->consecutivo, $gasto->fecha_manual);

        // $data = (new GastosPdf($empresa, $gasto, $claveUrl))->buildPdf()->getData();
        // return view('pdf.facturacion.gastos', $data);
 
        return (new GastosPdf($empresa, $gasto, $claveUrl))
            ->buildPdf()
            ->showPdf();
    }

    public function movimientoContable(Request $request)
    {
        $rules = [
            'movimiento' => '',
            'pagos' => 'required',
        ];
        
        $validator = Validator::make($request->all(), $rules, $this->messages);

		if ($validator->fails()){
            return response()->json([
                "success"=>false,
                'data' => [],
                "message"=>$validator->errors()
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {

            if (!$request->get('id_nit')) {
                return response()->json([
                    'success'=>	true,
                    'data' => [],
                    'message'=> 'Movimiento contable generado con exito!'
                ], Response::HTTP_OK);       
            }

            $movimientos = json_decode($request->get('movimiento'));
            $pagos = json_decode($request->get('pagos'));
            $this->proveedor = $this->findProveedor($request->get('id_nit'), $request->get('calcula_retencion'));
            
            $porcentaje_iva_aiu = VariablesEntorno::where('nombre', 'porcentaje_iva_aiu')->first();
            $porcentaje_iva_aiu = $porcentaje_iva_aiu ? $porcentaje_iva_aiu->valor : 0;

            $redondeo_gastos = VariablesEntorno::where('nombre', 'redondeo_gastos')->first();
            $redondeo_gastos = $redondeo_gastos ? floatval($redondeo_gastos->valor) : null;
            
            $this->calcularTotales($movimientos, $request->get('id_nit'), $request->get('calcula_retencion'));
            $this->calcularFormasPago($pagos);

            $documentoGeneral = new Documento();
            
            //AGREGAR MOVIMIENTO DE CUENTAS POR GASTO
            foreach ($movimientos as $movimiento) {
                
                $conceptoGasto = ConConceptoGastos::with(
                    'cuenta_gasto.tipos_cuenta',
                    'cuenta_reteica.tipos_cuenta',
                    'cuenta_descento.tipos_cuenta',
                    'cuenta_iva.impuesto',
                    'cuenta_retencion.impuesto',
                    'cuenta_retencion_declarante.impuesto',
                    'cuenta_iva.tipos_cuenta',
                    'cuenta_retencion.tipos_cuenta',
                    'cuenta_retencion_declarante.tipos_cuenta',
                )->find($movimiento->id_concepto);

                $porcentajeRetencion = $this->totalesFactura['porcentaje_rete_fuente'];
                $porcentajeReteIca = $this->totalesFactura['porcentaje_rete_ica'];
                $porcentajeIva = 0;

                if ($conceptoGasto->cuenta_iva && floatval($conceptoGasto->cuenta_iva->impuesto->porcentaje)) {
                    $porcentajeIva = floatval($conceptoGasto->cuenta_iva->impuesto->porcentaje);
                } else if (!$conceptoGasto->cuenta_iva && $this->proveedor->porcentaje_aiu && $porcentaje_iva_aiu) {
                    $porcentajeIva = $porcentaje_iva_aiu;
                }

                $subtotalGasto = $this->redondearGasto($movimiento->valor_gasto - $movimiento->descuento_gasto, $redondeo_gastos);
                $baseAIU = 0;
                if (floatval($this->proveedor->porcentaje_aiu)) {

                    $ivaGasto = 0;
                    $baseAIU = $this->redondearGasto($subtotalGasto * ($this->proveedor->porcentaje_aiu / 100), $redondeo_gastos);

                    if ($porcentajeIva) {
                        $ivaGasto = $porcentajeIva ? $baseAIU * ($porcentajeIva / 100) : 0;
                    } else if ($porcentaje_iva_aiu) {
                        $ivaGasto = $baseAIU * ($porcentaje_iva_aiu / 100);
                    }
                    $ivaGasto = $this->redondearGasto($ivaGasto, $redondeo_gastos);
                    $retencionGasto = $this->redondearGasto($porcentajeRetencion ? ($baseAIU - $movimiento->no_valor_iva) * ($porcentajeRetencion / 100) : 0, $redondeo_gastos);
                    $reteIcaGasto = $this->redondearGasto($porcentajeReteIca ? $baseAIU * ($porcentajeReteIca / 1000) : 0, $redondeo_gastos);
                    $totalGasto = $this->redondearGasto(($subtotalGasto + $ivaGasto) - ($retencionGasto + $reteIcaGasto), $redondeo_gastos);
                    
                    $subtotalGasto+= $ivaGasto;
                } else {
                    $ivaGasto = $this->redondearGasto($porcentajeIva ? $subtotalGasto * ($porcentajeIva / 100) : 0, $redondeo_gastos);
                    $retencionGasto = $this->redondearGasto($porcentajeRetencion ? ($subtotalGasto - $movimiento->no_valor_iva) * ($porcentajeRetencion / 100) : 0, $redondeo_gastos);
                    $reteIcaGasto = $this->redondearGasto($porcentajeReteIca ? ($subtotalGasto) * ($porcentajeReteIca / 1000) : 0, $redondeo_gastos);
                    $totalGasto = $this->redondearGasto(($subtotalGasto + $ivaGasto) - ($retencionGasto + $reteIcaGasto), $redondeo_gastos);
                }

                if ($this->proveedor->sumar_aiu) {
                    $totalGasto+= $baseAIU;
                    $subtotalGasto+= $baseAIU;
                }

                foreach ($this->cuentasContables as $cuentaKey => $cuenta) {

                    $cuentaRecord = $conceptoGasto->{$cuentaKey};
                    if (!$cuentaRecord) continue;

                    $naturalezaCuenta = $cuentaRecord->naturaleza_compras;

                    if (count($cuentaRecord->tipos_cuenta)) {
                        foreach ($cuentaRecord->tipos_cuenta as $tipoCuenta) {
                            if ($tipoCuenta->id_tipo_cuenta == 7) {
                                $naturalezaCuenta = $cuentaRecord->naturaleza_cuenta;
                                break;
                            }
                        }
                    }

                    $detalleGasto = (object)[
                        'observacion' => $movimiento->observacion,
                        'subtotal' => $subtotalGasto + $movimiento->no_valor_iva,
                        'aiu_porcentaje' => $this->proveedor->porcentaje_aiu,
                        'aiu_valor' => $baseAIU,
                        'descuento_porcentaje' => $movimiento->porcentaje_descuento_gasto,
                        'rete_fuente_porcentaje' => $porcentajeRetencion,
                        'rete_ica_porcentaje' => $porcentajeReteIca,
                        'descuento_valor' => $movimiento->descuento_gasto,
                        'rete_fuente_valor' => $retencionGasto,
                        'rete_ica_valor' => $reteIcaGasto,
                        'iva_porcentaje' => $porcentajeIva,
                        'iva_valor' => $ivaGasto + $movimiento->no_valor_iva,
                        'total' => $totalGasto,
                    ];

                    $keyValorItem = $cuenta["valor"];
                    $valorTotal = $detalleGasto->{$keyValorItem};

                    $doc = new DocumentosGeneral([
                        "id_cuenta" => $cuentaRecord->id,
                        "id_nit" => null,
                        "id_centro_costos" => null,
                        "concepto" => $cuentaRecord->exige_concepto ? 'GASTO: '.$movimiento->observacion : null,
                        "documento_referencia" => null,
                        "debito" => $valorTotal,
                        "credito" => $valorTotal
                    ]);
                    $documentoGeneral->addRow($doc, $naturalezaCuenta);
                }
            }
            //AGREGAR RETE FUENTE
            if ($this->totalesFactura['total_rete_fuente']) {
                $cuentaRetencion = PlanCuentas::whereId($this->totalesFactura['id_cuenta_rete_fuente'])->first();
                
                if ($cuentaRetencion->naturaleza_compras == PlanCuentas::DEBITO || $cuentaRetencion->naturaleza_compras == PlanCuentas::CREDITO) {
                    $doc = new DocumentosGeneral([
                        "id_cuenta" => $cuentaRetencion->id,
                        "id_nit" => null,
                        "id_centro_costos" => null,
                        "concepto" => $cuentaRetencion->exige_concepto ? 'GASTO: RETENCIÓN' : null,
                        "documento_referencia" => null,
                        "debito" => $this->totalesFactura['total_rete_fuente'],
                        "credito" => $this->totalesFactura['total_rete_fuente'],
                    ]);
                    $documentoGeneral->addRow($doc, $cuentaRetencion->naturaleza_compras);
                }
            }
            //AGREGAR FORMAS DE PAGO
            $totalGasto = $this->totalesFactura['total_pagado'];
            foreach ($pagos as $pagoItem) {
                
                $pagoItem = (object)$pagoItem;
                $totalGasto-= $pagoItem->valor;
                $formaPago = $this->findFormaPago($pagoItem->id);
                $documentoReferenciaAnticipos = $this->isAnticiposDocumentoRefe($formaPago, $this->proveedor->id);

                //CRUSAR ANTICIPOS
                if (count($documentoReferenciaAnticipos)) {

                    $pagoAnticipos = $pagoItem->valor;

                    foreach ($documentoReferenciaAnticipos as $anticipos) {

                        $naturaleza = $formaPago->cuenta->naturaleza_egresos;

                        if ($formaPago->cuenta?->tipos_cuenta) {
                            foreach ($formaPago->cuenta->tipos_cuenta as $tipos_cuenta) {
                                if ($tipos_cuenta->id_tipo_cuenta == 7) {
                                    $naturaleza = $formaPago->cuenta->naturaleza_compras;
                                }
                            }
                        }

                        if (!$pagoAnticipos) {
                            break;
                        }

                        $anticipoUsado = 0;
                        $anticipoDisponible = floatval($anticipos->saldo);

                        if ($anticipoDisponible >= $pagoAnticipos) {
                            $anticipoUsado = $pagoAnticipos;
                        } else {
                            $anticipoUsado = $anticipoDisponible;
                        }

                        $pagoAnticipos-= $anticipoUsado;

                        $doc = new DocumentosGeneral([
                            'id_cuenta' => $formaPago->cuenta->id,
                            'id_nit' => null,
                            'id_centro_costos' => null,
                            'concepto' => $formaPago->cuenta->exige_concepto ? 'TOTAL PAGO: '.$nit->nombre_nit : null,
                            'documento_referencia' => $anticipos->documento_referencia,
                            'debito' => $anticipoUsado,
                            'credito' => $anticipoUsado,
                        ]);

                        $documentoGeneral->addRow($doc, $naturaleza);
                    }
                } else {
                    $naturaleza = $formaPago->cuenta->naturaleza_egresos;
                    
                    if ($formaPago->cuenta?->tipos_cuenta) {
                        foreach ($formaPago->cuenta->tipos_cuenta as $tipos_cuenta) {
                            if ($tipos_cuenta->id_tipo_cuenta == 4) {
                                $naturaleza = $formaPago->cuenta->naturaleza_compras;
                            }
                        }
                    }

                    $doc = new DocumentosGeneral([
                        'id_cuenta' => $formaPago->cuenta->id,
                        'id_nit' => null,
                        'id_centro_costos' => null,
                        'concepto' => $formaPago->cuenta->exige_concepto ? 'TOTAL PAGO: '.$this->proveedor->nombre_nit : null,
                        'documento_referencia' => null,
                        'debito' => $pagoItem->valor,
                        'credito' => $pagoItem->valor,
                    ]);

                    $documentoGeneral->addRow($doc, $naturaleza);
                }
            }

            $movimientoGeneral = $documentoGeneral->getRows();
            $totales = $documentoGeneral->getTotals();

            $movimientoGeneral[] = [
                'id_cuenta' => 'TOTALES',
                'id_nit' => null,
                'id_centro_costos' => null,
                'concepto' => $totales->diferencia,
                'documento_referencia' => null,
                'debito' => $totales->debito,
                'credito' => $totales->credito
            ];

            return response()->json([
                'success'=>	true,
                'data' => $movimientoGeneral,
                'message'=> 'Movimiento contable generado con exito!'
            ], Response::HTTP_OK);

        } catch (Exception $e) {
            return response()->json([
                "success"=>false,
                'data' => [],
                "message"=>$e->getMessage()
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    private function createFacturaGasto($request)
    {
        
        $this->calcularTotales($request->get('gastos'), $request->get('id_proveedor'), $request->get('calcula_retencion'));

        $this->calcularFormasPago($request->get('pagos'));
        $gasto = ConGastos::create([
            'id_concepto' => $request->get('id_concepto'),
            'id_proveedor' => $request->get('id_proveedor'),
            'id_comprobante' => $request->get('id_comprobante'),
            'id_centro_costos' => $request->get('id_centro_costos'),
            'fecha_manual' => $request->get('fecha_manual'),
            'consecutivo' => $request->get('consecutivo'),
            'documento_referencia' => $request->get('documento_referencia'),
            'subtotal' => $this->totalesFactura['subtotal'],
            'total_iva' => $this->totalesFactura['total_iva'] + $this->totalesFactura['total_no_iva'],
            'total_descuento' => $this->totalesFactura['total_descuento'],
            'total_rete_fuente' => $this->totalesFactura['total_rete_fuente'],
            'total_rete_ica' => $this->totalesFactura['total_rete_ica'],
            'id_cuenta_rete_fuente' => $this->totalesFactura['id_cuenta_rete_fuente'],
            'porcentaje_rete_fuente' => $this->totalesFactura['porcentaje_rete_fuente'],
            'total_gasto' => $this->totalesFactura['total_gasto'],
            'created_by' => request()->user()->id,
            'updated_by' => request()->user()->id
        ]);

        return $gasto;
    }

    private function calcularTotales($gastos, $idNit, $calcula_retencion)
    {
        $nit = Nits::find($idNit);

        // Contexto de cálculo (invariantes fuera del loop)
        $ctx = (object)[
            'redondeo'              => $this->obtenerVariableEntorno('redondeo_gastos'),
            'calculaRetencion'      => (bool)$calcula_retencion,
            'porcentajeReteIcaNit'  => floatval($nit->porcentaje_reteica),
            'porcentajeAiu'         => floatval($this->proveedor->porcentaje_aiu),
            'porcentajeIvaAiu'      => $this->obtenerVariableEntorno('porcentaje_iva_aiu'),
            'sumarAiu'              => (bool)$nit->sumar_aiu,
            'porcentajeRetencion'   => 0,
        ];

        // Una sola carga para todos los conceptos (antes: 2 queries por gasto)
        $conceptos = $this->cargarConceptosGastos($gastos);

        // PASO 1: subtotal general + mapa de retenciones disponibles
        $subtotalGeneral = 0;
        foreach ($gastos as $gasto) {
            $gasto = (object)$gasto;
            $subtotalGeneral += $gasto->valor_gasto - $gasto->descuento_gasto;
            $this->registrarRetencionDisponible(
                $this->extraerRetencion($conceptos[$gasto->id_concepto])
            );
        }

        // PASO 2: elegir la retención de mayor porcentaje aplicable
        $this->seleccionarRetencionAplicable($subtotalGeneral);
        $ctx->porcentajeRetencion = $this->totalesFactura['porcentaje_rete_fuente'];
        
        // PASO 3: calcular y acumular por gasto
        foreach ($gastos as $gasto) {
            $gasto = (object)$gasto;
            $calculo = $this->calcularGasto($gasto, $conceptos[$gasto->id_concepto], $ctx);
            $this->acumularTotales($calculo);
        }
    }

    private function obtenerVariableEntorno(string $nombre, $default = 0)
    {
        $var = VariablesEntorno::where('nombre', $nombre)->first();
        return $var ? floatval($var->valor) : $default;
    }

    private function cargarConceptosGastos($gastos)
    {
        $ids = [];
        foreach ($gastos as $g) {
            $ids[] = ((object)$g)->id_concepto;
        }

        return ConConceptoGastos::with([
            'cuenta_gasto',
            'cuenta_descento',
            'cuenta_iva.impuesto',
            'cuenta_reteica.impuesto',
            'cuenta_retencion.impuesto',
            'cuenta_retencion_declarante.impuesto',
        ])->whereIn('id', array_unique($ids))->get()->keyBy('id');
    }

    private function extraerRetencion($conceptoGasto): object
    {
        $id = null;
        $base = null;
        $porcentaje = null;

        $relacion = $conceptoGasto->{$this->tipoRetencion};
        if ($relacion) {
            $id = $relacion->id;
            if ($relacion->impuesto && $relacion->impuesto->base >= 0) {
                $base = $relacion->impuesto->base;
                $porcentaje = $relacion->impuesto->porcentaje;
            }
        }

        return (object)[
            'id_retencion' => $id,
            'porcentaje'   => $porcentaje,
            'base'         => $base,
        ];
    }

    private function registrarRetencionDisponible(object $retencion): void
    {
        if (!array_key_exists($retencion->id_retencion, $this->retenciones)) {
            $this->retenciones[$retencion->id_retencion] = $retencion;
        }
    }

    private function seleccionarRetencionAplicable(float $subtotalGeneral): void
    {
        foreach ($this->retenciones as $retencion) {
            $retencion = (object)$retencion;
            if ($subtotalGeneral >= $retencion->base
                && $retencion->porcentaje > $this->totalesFactura['porcentaje_rete_fuente']) {
                $this->totalesFactura['porcentaje_rete_fuente'] = floatval($retencion->porcentaje);
                $this->totalesFactura['base_retencion']          = floatval($retencion->base);
                $this->totalesFactura['id_cuenta_rete_fuente']   = floatval($retencion->id_retencion);
            }
        }
    }

    private function calcularGasto($gasto, $conceptoGasto, $ctx): object
    {
        $subtotalGasto = $this->redondearGasto(
            ($gasto->valor_gasto) - $gasto->descuento_gasto,
            $ctx->redondeo
        );

        $baseAIU = 0;
        if ($ctx->porcentajeAiu) {
            $baseAIU = $this->redondearGasto($subtotalGasto * ($ctx->porcentajeAiu / 100), $ctx->redondeo);
        }

        $porcentajeReteIca = $conceptoGasto->cuenta_reteica ? $ctx->porcentajeReteIcaNit : 0;
        $porcentajeIva = $conceptoGasto->cuenta_iva
            ? floatval($conceptoGasto->cuenta_iva->impuesto->porcentaje)
            : 0;

        [$baseRetencion, $baseReteIca, $baseIva, $porcentajeIva] =
            $this->determinarBases($baseAIU, $subtotalGasto, $gasto->no_valor_iva, $porcentajeIva, $ctx);

        $valorRetencion = ($ctx->calculaRetencion && $ctx->porcentajeRetencion)
            ? $baseRetencion * ($ctx->porcentajeRetencion / 100) : 0;

        $valorReteIca = $porcentajeReteIca ? $baseReteIca * ($porcentajeReteIca / 1000) : 0;
        $ivaGasto     = $porcentajeIva     ? $baseIva     * ($porcentajeIva / 100)         : 0;

        $valorRetencion = $this->redondearGasto($valorRetencion, $ctx->redondeo);
        $valorReteIca   = $this->redondearGasto($valorReteIca,   $ctx->redondeo);
        $ivaGasto       = $this->redondearGasto($ivaGasto,       $ctx->redondeo);

        if ($ctx->sumarAiu) {
            $subtotalGasto += $baseAIU;
        }
        
        $valorTotal = $this->redondearGasto(
            ($subtotalGasto + $ivaGasto + $gasto->no_valor_iva) - ($valorRetencion + $valorReteIca),
            $ctx->redondeo
        );

        return (object)[
            'subtotal'           => $subtotalGasto,
            'iva'                => $ivaGasto,
            'no_iva'             => $gasto->no_valor_iva,
            'descuento'          => $gasto->descuento_gasto,
            'retencion'          => $valorRetencion,
            'reteica'            => $valorReteIca,
            'porcentaje_reteica' => $porcentajeReteIca,
            'total'              => round($valorTotal, 2),
        ];
    }

    private function determinarBases($baseAIU, $subtotalGasto, $noValorIva, $porcentajeIva, $ctx): array
    {
        if ($baseAIU) {
            $porcentajeIva = $ctx->porcentajeIvaAiu;
            $baseRetencion = $ctx->sumarAiu
                ? ($baseAIU + $subtotalGasto) - $noValorIva
                : $subtotalGasto - $noValorIva;
            return [$baseRetencion, $baseAIU, $baseAIU, $porcentajeIva];
        }

        $baseSinIva = $subtotalGasto - $noValorIva;
        return [$subtotalGasto, $baseSinIva, $subtotalGasto, $porcentajeIva];
    }

    private function acumularTotales(object $calculo): void
    {
        $this->totalesFactura['subtotal']           += $calculo->subtotal;
        $this->totalesFactura['total_iva']          += $calculo->iva;
        $this->totalesFactura['total_no_iva']       += $calculo->no_iva;
        $this->totalesFactura['total_descuento']    += $calculo->descuento;
        $this->totalesFactura['total_rete_fuente']  += $calculo->retencion;
        $this->totalesFactura['total_rete_ica']     += $calculo->reteica;
        $this->totalesFactura['porcentaje_rete_ica']+= $calculo->porcentaje_reteica;
        $this->totalesFactura['total_gasto']        += $calculo->total;
    }

    private function getResponsabilidades($id_responsabilidades)
    {
        if ($id_responsabilidades) {
            return explode(",", $id_responsabilidades);
        }
        return [];
    }

    private function findProveedor ($id_proveedor, $calcula_retencion)
    {
        $nit = Nits::whereId($id_proveedor)
            ->select(
                '*',
                DB::raw("CASE
                    WHEN id IS NOT NULL AND razon_social IS NOT NULL AND razon_social != '' THEN razon_social
                    WHEN id IS NOT NULL AND (razon_social IS NULL OR razon_social = '') THEN CONCAT_WS(' ', primer_nombre, otros_nombres, primer_apellido, segundo_apellido)
                    ELSE NULL
                END AS nombre_nit")
            )
            ->first();

        if ($calcula_retencion != $nit->retencion) {
            $nit->retencion = $calcula_retencion;
            $nit->save();
        }

        return $nit;
    }

    private function addFormaPago($documentoReferencia, $formaPago, $nit, $pagoItem, $gasto, $valor, $saldo)
    {
        ConGastoPagos::create([
            'id_gasto' => $gasto->id,
            'id_forma_pago' => $pagoItem->id,
            'valor' => abs($valor),
            'saldo' => $saldo,
            'created_by' => request()->user()->id,
            'updated_by' => request()->user()->id
        ]);

        $doc = new DocumentosGeneral([
            'id_cuenta' => $formaPago->cuenta->id,
            'id_nit' => $formaPago->cuenta->exige_nit ? $nit->id : null,
            'id_centro_costos' => null,
            'concepto' => $formaPago->cuenta->exige_concepto ? 'TOTAL PAGO: '.$nit->nombre_nit.' - '.$gasto->consecutivo : null,
            'documento_referencia' => $formaPago->cuenta->exige_documento_referencia ? $documentoReferencia : null,
            'debito' => abs($valor),
            'credito' => abs($valor),
            'created_by' => request()->user()->id,
            'updated_by' => request()->user()->id
        ]);

        return $doc;
    }

    private function findFormaPago ($id_forma_pago)
    {
        return FacFormasPago::where('id', $id_forma_pago)
            ->with(
                'cuenta.tipos_cuenta',
            )
            ->first();
    }

    private function calcularFormasPago($pagos)
    {
        foreach ($pagos as $pago) {
            $pago = (object)$pago;
            $this->totalesFactura['total_pagado']+= floatval($pago->valor);
        }
    }

    private function redondearGasto($valor, $redondeo_valor = null)
    {
        if ($redondeo_valor === null && $redondeo_valor !== 0) return $valor;
        $redondeo_valor = floatval($redondeo_valor);
        if (!$valor) return $valor; // Sin valor a redondear
        if ($redondeo_valor === null) return $valor; // No redondear
        if ($redondeo_valor == 0) return floor($valor); // Quitar decimales (redondear hacia abajo)
        return round($valor / $redondeo_valor) * $redondeo_valor; // Redondear al múltiplo más cercano
    }


    private function isAnticiposDocumentoRefe($formaPago, $idNit)
    {
        $tiposCuenta = $formaPago->cuenta->tipos_cuenta;
        foreach ($tiposCuenta as $tipoCuenta) {
            if ($tipoCuenta->id_tipo_cuenta == 7) {
                $anticipoCuenta = (new Extracto(
                    $idNit,
                    null,
                    null,
                    Carbon::now()->format('Y-m-d H:i:s'),
                    $formaPago->cuenta->id
                ))->anticiposDiscriminados()->get();

                return $anticipoCuenta;
            }
        }

        return [];
    }

}