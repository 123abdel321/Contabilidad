<?php

namespace App\Http\Controllers\Capturas\Nomina;

use DB;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Validator;
use Illuminate\Pagination\LengthAwarePaginator;
//HELPER
use App\Helpers\Documento;
use App\Helpers\Printers\NominaPdf;
use App\Helpers\Eco\SendEcoWhatsApp;
use App\Helpers\Nomina\CalcularPeriodo;
//TRAITS
use App\Http\Controllers\Traits\BegConsecutiveTrait;
use App\Http\Controllers\Traits\BegDocumentHelpersTrait;
//MODELS
use App\Models\Sistema\Nits;
use App\Models\Empresas\Empresa;
use App\Models\Sistema\PlanCuentas;
use App\Models\Sistema\Comprobantes;
use App\Models\Sistema\VariablesEntorno;
use App\Models\Sistema\DocumentosGeneral;
use App\Models\Sistema\Nomina\NomConceptos;
use App\Models\Sistema\Nomina\NomContratos;
use App\Models\Sistema\Nomina\NomPeriodoPagos;
use App\Models\Sistema\Nomina\NomPeriodoPagoDetalles;

class CausarNominaController extends Controller
{
    use BegConsecutiveTrait;
	use BegDocumentHelpersTrait;
    
    protected $messages = null;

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
        return view('pages.capturas.causar_nomina.causar_nomina-view');
    }

    public function comboPeriodoPago(Request $request)
    {
        $periodoPago = NomPeriodoPagos::select(
            '*',
            DB::raw("CONCAT(fecha_inicio_periodo, ' al ', fecha_fin_periodo) as text")
        );

        if ($request->has('mes')) {
            $periodoPago->where(function($query) use ($request) {
                $query->where(DB::raw("DATE_FORMAT(fecha_inicio_periodo, '%Y-%m')"), '<=', $request->get('mes'))
                    ->where(DB::raw("DATE_FORMAT(fecha_fin_periodo, '%Y-%m')"), '>=', $request->get('mes'));
            });
        }

        return $periodoPago
            ->groupByRaw('fecha_inicio_periodo, fecha_fin_periodo')
            ->orderBy('id', 'DESC')
            ->paginate(20);
    }

    public function comboMeses(Request $request)
    {
        $endDate = CarbonImmutable::now()->startOfMonth()->addMonthsNoOverflow(3);
        $startDate = $endDate->subYearsNoOverflow(1);

        $months = collect();
        $currentDate = $startDate->copy();

        while ($currentDate <= $endDate) {
            $months->push([
                'id' => $currentDate->format('Y-m'),
                'value' => $currentDate->format('Y-m'),
                'text' => $currentDate->isoFormat('YYYY - MMMM'),
            ]);
            $currentDate = $currentDate->addMonthNoOverflow();
        }

        // Ordenar descendente
        $sortedMonths = $months->sortBy(function ($item) {
            return CarbonImmutable::createFromFormat('Y-m', $item['value']);
        })->values();
        
        // Paginación manual
        $perPage = $request->input('per_page', 20);
        $page = $request->input('page', 1);
        $paginated = new LengthAwarePaginator(
            $sortedMonths->forPage($page, $perPage),
            $sortedMonths->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return response()->json($paginated);
    }

    public function comboPeriodosMes(Request $request)
    {
        $mes = CarbonImmutable::parse($request->get('mes') ?: now());

        $periodos = NomPeriodoPagos::select(
                'fecha_inicio_periodo',
                'fecha_fin_periodo',
                DB::raw('COUNT(*) AS total'),
                DB::raw('SUM(estado = 0) AS pendientes')
            )
            ->whereBetween('fecha_fin_periodo', [
                $mes->startOfMonth()->toDateString(),
                $mes->endOfMonth()->toDateString(),
            ])
            ->groupBy('fecha_inicio_periodo', 'fecha_fin_periodo')
            ->orderBy('fecha_inicio_periodo')
            ->get()
            ->map(function ($p) {
                $inicio = Carbon::parse($p->fecha_inicio_periodo);
                $fin = Carbon::parse($p->fecha_fin_periodo);

                return [
                    'id' => $inicio->toDateString() . '|' . $fin->toDateString(),
                    'text' => $inicio->day . ' al ' . $fin->day . ' ' . $fin->locale('es')->isoFormat('MMM'),
                    'pendientes' => (int) $p->pendientes,
                ];
            });

        return response()->json(['data' => $periodos]);
    }

    public function generate (Request $request)
    {
        try {
            $draw = $request->get('draw');
            $start = $request->get("start");
            $rowperpage = $request->get("length");
    
            $columnIndex_arr = $request->get('order');
            $columnName_arr = $request->get('columns');
            $order_arr = $request->get('order');
            $search_arr = $request->get('search');

            $mes = CarbonImmutable::parse($request->get('meses'));
            
            $periodoPago = NomPeriodoPagos::with(
                    'empleado',
                    'sumDetalles'
                )
                ->select(
                    '*',
                    DB::raw("CONCAT(fecha_inicio_periodo, '-', fecha_fin_periodo) as fecha_periodo")
                )
                ->when($request->get('estado'), function ($q) use ($request) {
                    $q->where('estado', $request->get('estado'));
                })
                ->when($request->get('meses'), function ($q) use ($mes) {
                    $q->where('fecha_fin_periodo', 'LIKE', $mes->format('Y-m') . '%');
                })
                ->when($request->get('fecha_inicio_periodo'), function ($q) use ($request) {
                    $q->where('fecha_inicio_periodo', $request->get('fecha_inicio_periodo'));
                })
                ->when($request->get('fecha_fin_periodo'), function ($q) use ($request) {
                        $q->where('fecha_fin_periodo', $request->get('fecha_fin_periodo'));
                })
                ->when($request->get('periodos'), function ($q) use ($request) {
                    $q->where(function ($sub) use ($request) {
                        foreach ((array) $request->get('periodos') as $periodo) {
                            [$inicio, $fin] = explode('|', $periodo);
                            $sub->orWhere(fn ($w) => $w
                                ->where('fecha_inicio_periodo', $inicio)
                                ->where('fecha_fin_periodo', $fin));
                        }
                    });
                })
                ->orderBy('fecha_periodo');

            $totalPeriodoPago = $periodoPago->count();

            $grupos = (clone $periodoPago)
                ->without(['empleado', 'sumDetalles'])
                ->whereHas('detalles')
                ->get()
                ->groupBy('fecha_periodo')
                ->map(fn ($g) => $g->map(fn ($p) => ['id' => $p->id, 'estado' => $p->estado])->values());
            
            $periodoPagoPaginate = $periodoPago->skip($start)
                ->take($rowperpage);
    
            return response()->json([
                'success'=>	true,
                'draw' => $draw,
                'iTotalRecords' => $totalPeriodoPago,
                'iTotalDisplayRecords' => $totalPeriodoPago,
                'data' => $periodoPagoPaginate->get(),
                'grupos' => $grupos,
                'perPage' => $rowperpage,
                'message'=> 'Periodo pago generados con exito!'
            ]);

        } catch (Exception $e) {
            DB::connection('sam')->rollback();
            return response()->json([
                "success"=>false,
                'data' => [],
                "message"=>$e->getMessage()
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    public function detallePeriodo(Request $request)
    {
        try {
            $empleado = Nits::with('contrato_actual')->find($request->get('id_empleado'));

            $detallePeriodoPago = NomPeriodoPagoDetalles::select([
                    '*',
                    DB::raw('IF (valor >= 0, valor, 0) AS devengados'),
                    DB::raw('IF (valor < 0, valor, 0) AS deducciones'),
                ])
                ->with([
                    'concepto:id,codigo,nombre',
                    'periodoPago:id,id_empleado,estado,fecha_inicio_periodo,fecha_fin_periodo',
                    'periodoPago.empleado:id,razon_social,primer_nombre,otros_nombres,primer_apellido,segundo_apellido,numero_documento,digito_verificacion',
                ])
                ->when($request->has('id_periodo_pago'), function ($q) use ($request) {
                    $q->where('id_periodo_pago', $request->get('id_periodo_pago'));
                })
                ->orderBy('id_concepto')
                ->get();

            $sumDevengados = $detallePeriodoPago->sum('devengados');
            $sumDeducciones = abs($detallePeriodoPago->sum('deducciones'));
            $neto = $sumDevengados - $sumDeducciones;

            return response()->json([
                'success'=>	true,
                'empleado' => $empleado,
                'data' => $detallePeriodoPago,
                'totales' => (object)[
                    'devengados' => $sumDevengados,
                    'deducciones' => $sumDeducciones,
                    'neto' => $neto,
                ],
                'message'=> 'Periodo pago generados con exito!'
            ], Response::HTTP_OK);

        } catch (Exception $e) {
            
            return response()->json([
                "success"=>false,
                'data' => [],
                "message"=>$e->getMessage()
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    public function calcularNomina(Request $request)
    {
        $rules = [
            'mes' => 'required',
            'id' => 'nullable|exists:sam.nom_periodo_pagos,id',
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

            $fechasPeriodos = (new CalcularPeriodo())->calcularNominas(
                fechaPeriodo: $request->get('mes'),
                idsPeriodos: $request->get('id')
            );

            return response()->json([
                "success"=> true,
                'data' => $fechasPeriodos,
                "message"=> 'Calculo realizado con exito'
            ], Response::HTTP_OK);
            
        } catch (Exception $e) {
            return response()->json([
                "success"=>false,
                'data' => [],
                "message"=> $e->getMessage()
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    public function causarNomina(Request $request)
    {
        $rules = [
            'ids_periodos_pago' => 'required|array'
        ];

        $validator = Validator::make($request->all(), $rules, $this->messages);

        if ($validator->fails()) {
            return response()->json([
                "success"=>false,
                'data' => [],
                "message"=> $validator->errors()
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Validar configuración inicial
        $configCuentaXPagarEmpleado = VariablesEntorno::where('nombre', 'cuenta_x_pagar_empleados')->first();
        $cuentaXPagarEmpleado = PlanCuentas::where('cuenta', $configCuentaXPagarEmpleado ? $configCuentaXPagarEmpleado->valor : null)->first();

        if (!$cuentaXPagarEmpleado) {
            return response()->json([
                "success"=>false,
                'data' => [],
                "message"=> 'La cuenta x pagar empleados no está configurada correctamente.'
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $configComprobanteNomina = VariablesEntorno::where('nombre', "id_comprobante_nomina")
            ->pluck('valor')
            ->first();

        $comprobante = Comprobantes::where('id', $configComprobanteNomina)->first();

        if (!$comprobante) {
            return response()->json([
                "success"=>false,
                'data' => [],
                "message"=> 'El comprobante de nómina no existe o no está configurado correctamente'
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {

            DB::connection('sam')->beginTransaction();

            $periodosPago = NomPeriodoPagos::with([
                    'detalles.concepto',
                    'contrato.fondo_salud',
                    'contrato.fondo_pension',
                    'empleado'
                ])
                ->whereIn('id', $request->get('ids_periodos_pago'))
                ->get();

            $errors = [];
            $processedCount = 0;

            foreach ($periodosPago as $periodoPago) {
                // Validar estado del período
                if ($periodoPago->estado !== NomPeriodoPagos::ESTADO_PENDIENTE) {
                    $errorTitle = $periodoPago->empleado->nombre_completo;
                    $errors[$errorTitle] = ['periodo_pago' => "El periodo seleccionado $periodoPago->fecha_inicio_periodo - $periodoPago->fecha_fin_periodo ya se encuentra causado."];
                    continue;
                }

                // Procesar el período
                $processResult = $this->processSinglePeriodo(
                    $periodoPago,
                    $cuentaXPagarEmpleado,
                    $comprobante
                );
                
                if (!$processResult['success']) {
                    $errors = array_merge($errors, $processResult['errors']);
                    continue;
                }

                $processedCount++;
            }

            // Si hay errores en algún período, hacer rollback completo
            if (!empty($errors)) {
                DB::connection('sam')->rollback();
                return response()->json([
                    "success"=>false,
                    'data' => [],
                    "message"=> $errors
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            DB::connection('sam')->commit();

            return response()->json([
                "success"=> true,
                'data' => [],
                "message" => 'Causación realizada con exito'
            ], Response::HTTP_OK);

        } catch (\Exception $e) {
            DB::connection('sam')->rollback();
            return response()->json([
                "success"=>false,
                'data' => [],
                "message" => "{$e->getLine()} - {$e->getMessage()}"
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    public function descausarNomina(Request $request)
    {
        $rules = [
            'ids_periodos_pago' => 'required|array',
            'ids_periodos_pago.*' => 'exists:sam.nom_periodo_pagos,id'
        ];

        $validator = Validator::make($request->all(), $rules, $this->messages);

        if ($validator->fails()) {
            return response()->json([
                "success" => false,
                'data' => [],
                "message" => $validator->errors()
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        DB::connection('sam')->beginTransaction();

        try {
            $periodosPago = NomPeriodoPagos::with('documentos')
                ->whereIn('id', $request->get('ids_periodos_pago'))
                ->get();

            $errors = [];
            $processedCount = 0;

            foreach ($periodosPago as $periodoPago) {
                // Validar estado del período
                if ($periodoPago->estado !== NomPeriodoPagos::ESTADO_CAUSADO) {
                    $errors[] = "El período {$periodoPago->fecha_inicio_periodo} - {$periodoPago->fecha_fin_periodo} del empleado {$periodoPago->empleado->nombre_completo} no está causado.";
                    continue;
                }

                // Eliminar documentos relacionados si existen
                if ($periodoPago->documentos && $periodoPago->documentos->count() > 0) {
                    $periodoPago->documentos()->delete();
                }

                // Actualizar estado
                $periodoPago->estado = NomPeriodoPagos::ESTADO_PENDIENTE;
                $periodoPago->save();

                $processedCount++;
            }

            // Si hay errores en algún período, hacer rollback completo
            if (!empty($errors)) {
                DB::connection('sam')->rollback();
                return response()->json([
                    "success" => false,
                    'data' => [],
                    "message" => $errors
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            DB::connection('sam')->commit();

            return response()->json([
                "success" => true,
                'data' => [],
                "message" => 'Descausación realizada con éxito'
            ], Response::HTTP_OK);

        } catch (\Exception $e) {
            DB::connection('sam')->rollback();
            return response()->json([
                "success" => false,
                'data' => [],
                "message" => $e->getMessage()
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    public function notificarEmpleado(Request $request)
    {
        $empresa = Empresa::where('id', $request->user()->id_empresa)->first();

        if (!$empresa) {
            return response()->json([
                'success' => false,
                'message' => 'Empresa no encontrada.',
            ], 422);
        }

        $ecoToken = VariablesEntorno::where('nombre', 'eco_login')->first()?->valor;

        if (!$ecoToken) {
            return response()->json([
                'success' => false,
                'message' => 'No se ha configurado el token de ECO en las variables de entorno.',
            ], 422);
        }

        $idsPeriodos = $request->input('ids_periodos_pago', []);
        $canales     = $request->input('canales', []);
        $telefonoCustom  = $request->input('telefono');
        $emailCustom     = $request->input('email'); 

        $errores  = [];
        $enviados = 0;

        foreach ($idsPeriodos as $idPeriodo) {
            $periodo = NomPeriodoPagos::with([
                'empleado', 'detalles.concepto', 'contrato', 'documentos'
            ])->find($idPeriodo);

            if (!$periodo) {
                $errores[] = "Período ID {$idPeriodo} no encontrado.";
                continue;
            }

            // Documento padre del asiento de nómina
            $documentoNomina = $periodo->documentos
                ->firstWhere('concepto', 'NÓMINA GENERADA POR EL SISTEMA');

            if (!$documentoNomina) {
                $errores[] = "Empleado {$periodo->empleado->nombre_completo}: no se encontró el documento de nómina (¿está causado?).";
                continue;
            }

            // 1) Generar PDF usando el consecutivo/fecha del documento real
            $claveUrl = $this->generarClavePDF(
                $empresa->id,
                $documentoNomina->id_comprobante,
                $documentoNomina->consecutivo,
                $documentoNomina->fecha_manual
            );

            $pdfPath = (new NominaPdf($empresa, $periodo, $claveUrl))
                ->buildPdf()
                ->saveStorage();
            // 2) Enviar por cada canal
            foreach ($canales as $canal) {
                if ($canal === 'whatsapp') {
                    $resultado = $this->enviarWhatsappNomina(
                        $periodo,
                        $documentoNomina,
                        $empresa,
                        $claveUrl,
                        $ecoToken,
                        $telefonoCustom
                    );
                    $resultado['success'] ? $enviados++ : $errores[] = "Empleado {$periodo->empleado->nombre_completo}: {$resultado['message']}";
                }
                if ($canal === 'email') {
                    $resultado = $this->sendEmailNomina(
                        $empresa,
                        $periodo,
                        $documentoNomina,
                        $pdfPath,
                        $ecoToken,
                        $emailCustom
                    );
                    $resultado ? $enviados++ : $errores[] = "Empleado {$periodo->empleado->nombre_completo}: no se pudo enviar el email.";
                }
            }
        }

        if (!empty($errores)) {
            return response()->json([
                'success'  => false,
                'message'  => $errores,
                'enviados' => $enviados,
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => "Comprobantes procesados correctamente ({$enviados} enviados).",
        ]);
    }

    private function enviarWhatsappNomina(
        $periodo,
        $documentoNomina,
        $empresa,
        $claveUrl,
        $ecoToken,
        ?string $telefonoCustom = null
    ) {
        try {
            $empleado = $periodo->empleado;

            // ─── Datos de la plantilla (desde el documento real) ───
            $nombreEmpleado  = $empleado->nombre_completo ?? 'Empleado';
            $tipoDocumento   = 'Nómina';
            $numeroDocumento = $documentoNomina->consecutivo;

            $valorDocumento = number_format((float) $documentoNomina->credito, 2, ',', '.');

            $fechaDocumento = $documentoNomina->fecha_manual
                ? Carbon::parse($documentoNomina->fecha_manual)->format('Y-m-d')
                : Carbon::now()->format('Y-m-d');

            $estadoDocumento = 'APROBADO';
            $nombreEmpresa   = $empresa->razon_social ?: 'PORTAFOLIO ERP SAS';

            $linkNomina = 'documentos-generales-pdf?code=' . $claveUrl;

            $whatsappData = [
                "1" => $nombreEmpleado,
                "2" => $tipoDocumento,
                "3" => (string) $numeroDocumento,
                "4" => $valorDocumento,
                "5" => $fechaDocumento,
                "6" => $estadoDocumento,
                "7" => $nombreEmpresa,
                "8" => $linkNomina,
            ];

            // ─── Teléfono (ajusta el campo real del empleado) ───
            $telefonoRaw = $telefonoCustom ?: ($empleado->telefono_1 ?? null);
            
            if (!$telefonoRaw) {
                return ['success' => false, 'message' => 'El empleado no tiene teléfono registrado.'];
            }

            $telefono = preg_replace('/\D/', '', (string) $telefonoRaw);

            if (strlen($telefono) < 10) {
                return ['success' => false, 'message' => 'El número debe tener al menos 10 dígitos.'];
            }

            if (strlen($telefono) === 10) {
                $telefono = '57' . $telefono;
            }

            // ─── Enviar por ECO ───
            $sender = new SendEcoWhatsApp(
                $telefono,
                $whatsappData,
                [
                    'id_nit'           => $empleado->id,
                    'nombre_completo'  => $nombreEmpleado,
                    'numero_documento' => $empleado->numero_documento,
                ],
                'general_documento_portafolioerp',
                'nomina_documento_portafolioerp'
            );

            $sender->setToken($ecoToken);
            $response = $sender->send();

            \Log::info('WhatsApp nómina enviada', [
                'id_periodo'          => $periodo->id,
                'id_documento_nomina' => $documentoNomina->id,
                'consecutivo'         => $documentoNomina->consecutivo,
                'telefono'            => $telefono,
                'link'                => $linkNomina,
                'response'            => $response,
            ]);

            if (!$response || !isset($response->status)) {
                return ['success' => false, 'message' => 'Sin respuesta de ECO.'];
            }

            if ($response->status >= 400) {
                return [
                    'success' => false,
                    'message' => $response->response->message ?? 'Error al enviar WhatsApp por ECO',
                ];
            }

            return ['success' => true, 'message' => 'Enviado'];

        } catch (\Throwable $e) {
            \Log::error('Error enviando WhatsApp nómina', [
                'id_periodo' => $periodo->id ?? null,
                'error'      => $e->getMessage(),
                'line'       => $e->getLine(),
                'file'       => $e->getFile(),
            ]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    private function processSinglePeriodo($periodoPago, $cuentaXPagarEmpleado, $comprobante)
    {
        $errors = [];
        $contrato = $periodoPago->contrato;
        $fecha = $periodoPago->fecha_fin_periodo;
        $consecutivo = $this->getNextConsecutive($comprobante, $fecha);
        $empleado = $periodoPago->empleado;

        $datosConcepto =  'Periodo ' . $periodoPago->fecha_fin_periodo . ' / ' . $empleado->numero_documento_completo . ' ' . $empleado->nombre_completo;
        
        $documentoGeneral = new Documento(
            $comprobante->id,
            $periodoPago,
            $fecha,
            $consecutivo,
            false
        );

        $documentoGeneral->setConceptoDefault('NÓMINA GENERADA POR EL SISTEMA');

        // Calcular valor neto
        $valorNeto = $periodoPago->detalles->sum('valor');

        // Agregar cuenta por pagar empleado
        $rowCuentaXPagarEmpleado = new DocumentosGeneral([
            "id_cuenta" => $cuentaXPagarEmpleado->id,
            "id_nit" => $contrato->id_empleado,
            "id_centro_costos" => $contrato->id_centro_costo,
            "documento_referencia" => $fecha,
            "concepto" => '',
            "debito" => 0,
            "credito" => $valorNeto,
        ]);

        $documentoGeneral->addRow($rowCuentaXPagarEmpleado, PlanCuentas::CREDITO);
        
        // Procesar detalles
        foreach ($periodoPago->detalles as $detallePeriodoPago) {
            
            $concepto = $detallePeriodoPago->concepto;
            $relacionCuentaTipoEmpleado = 'cuenta_' . NomContratos::TIPOS_EMPLEADO[$contrato->tipo_empleado];

            $cuenta = $concepto->{$relacionCuentaTipoEmpleado};
            if (!$cuenta) {
                $tipoEmpleadoLabel = str_replace('_', ' de ', $relacionCuentaTipoEmpleado);
                $errors['Tablas <b style="color: #38ff00">→</b> Concepto de nomina'] = ['cuenta' => " <b style='color: #00ffff'>{$concepto->codigo}</b> - <b style='color: #00ffff'>{$concepto->nombre}</b> no tiene <b style='color: #00ffff'>{$tipoEmpleadoLabel}</b> asociada."];
                continue;
            }

            // Determinar NIT según el concepto
            $idNit = $this->determineNitForConcepto($concepto, $contrato, $empleado);
            if (isset($idNit['error'])) {
                $errors = array_merge($errors, $idNit['error']);
                continue;
            }

            $documentoReferencia = $fecha;
            $naturalezaCuenta = $cuenta->naturaleza_cuenta;

            if ($concepto->concepto_fijo == NomConceptos::CONCEPTO_PRESTAMO) {
                $dataDocRef = $detallePeriodoPago->documento_referencia;
                $partes = explode('%', $detallePeriodoPago->documento_referencia);
                $documentoReferencia = $partes[1] ?? null;
                $naturalezaCuenta = PlanCuentas::CREDITO;
            }            

            $row = new DocumentosGeneral([
                "id_cuenta" => $cuenta->id,
                "id_nit" => $idNit['id_nit'],
                "id_centro_costos" => $contrato->id_centro_costo,
                "documento_referencia" => $documentoReferencia,
                "concepto" => $concepto->nombre . ' / ' . $datosConcepto,
                "debito" => abs($detallePeriodoPago->valor),
                "credito" => abs($detallePeriodoPago->valor),
            ]);

            $documentoGeneral->addRow($row, $naturalezaCuenta);
        }

        // Verificar errores antes de guardar
        if (!empty($errors) || $documentoGeneral->hasErrors()) {
            $allErrors = array_merge($errors, $documentoGeneral->getErrors());
            return [
                'success' => false,
                'errors' => $allErrors
            ];
        }

        // Actualizar estado y guardar
        $periodoPago->estado = NomPeriodoPagos::ESTADO_CAUSADO;
        $periodoPago->save();
        
        if (!$documentoGeneral->save()) {
            return [
                'success' => false,
                'errors' => $documentoGeneral->getErrors()
            ];
        }

        $documentoGeneral->setShouldUpdateConsecutivo(true);

        return ['success' => true];
    }

    private function determineNitForConcepto($concepto, $contrato, $empleado)
    {
        $codigosConceptos = [
            500 => 'fondo_salud',
            501 => 'fondo_pension'
        ];

        if (isset($codigosConceptos[$concepto->codigo])) {
            $relacionAdministradoras = $codigosConceptos[$concepto->codigo];
            $administradora = $contrato->{$relacionAdministradoras};
            if (!$administradora) {
                $nombreFondo = 'Fondo salud';
                if ($relacionAdministradoras == 'fondo_pension') {
                    $nombreFondo = 'Fondo pension';
                }
                return [
                    'error' => [
                        "Tablas <b style='color: #38ff00'>→</b> Contratos <b style='color: #38ff00'>→</b> {$nombreFondo}" => [
                            'id_nit' => "No esta configurado en el contrato."
                        ]
                    ]
                ];
            }

            if (!$administradora->nit) {
                return [
                    'error' => [
                        'Tablas <b style="color: #38ff00">→</b> Administradoras' => [
                            'id_nit' => "<b style='color: #00ffff'>{$administradora->codigo}</b> - <b style='color: #00ffff'>{$administradora->descripcion}</b> no tiene nit relacionado."
                        ]
                    ]
                ];
            }

            return ['id_nit' => $administradora->id_nit];
        }

        return ['id_nit' => $empleado->id];
    }
}