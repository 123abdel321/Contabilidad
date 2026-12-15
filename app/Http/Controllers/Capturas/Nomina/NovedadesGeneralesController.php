<?php

namespace App\Http\Controllers\Capturas\Nomina;

use DB;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use App\Helpers\Nomina\CalcularPeriodo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
//MODELS
use App\Models\Sistema\Nits;
use App\Models\Sistema\Nomina\NomPeriodos;
use App\Models\Sistema\Nomina\NomContratos;
use App\Models\Sistema\Nomina\NomConceptos;
use App\Models\Sistema\Nomina\NomPeriodoPagos;
use App\Models\Sistema\Nomina\NomNovedadesGenerales;

class NovedadesGeneralesController extends Controller
{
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
        return view('pages.capturas.novedades_generales.novedades_generales-view');
    }

    public function generate (Request $request)
    {
        $draw = $request->get('draw');
        $start = $request->get("start");
        $rowperpage = 20;

        $columnIndex_arr = $request->get('order');
        $columnName_arr = $request->get('columns');
        $order_arr = $request->get('order');
        $searchValue = $request->get('search');
        $searchValue = isset($searchValue) ? $searchValue["value"] : null;

        $columnIndex = $columnIndex_arr[0]['column']; // Column index
        $columnName = $columnName_arr[$columnIndex]['data']; // Column name
        $columnSortOrder = $order_arr[0]['dir']; // asc or desc

        $nomNovedadesGenerales = NomNovedadesGenerales::with(
                'empleado',
                'periodo_pago',
                'concepto',
            )
            ->select(
                '*',
                DB::raw("DATE_FORMAT(nom_novedades_generales.created_at, '%Y-%m-%d %T') AS fecha_creacion"),
                DB::raw("DATE_FORMAT(nom_novedades_generales.updated_at, '%Y-%m-%d %T') AS fecha_edicion"),
                'nom_novedades_generales.created_by',
                'nom_novedades_generales.updated_by'
            )
        ->orderBy('id', 'desc');

        if ($request->get('id_empleado')) {
            $nomNovedadesGenerales->where('id_empleado', $request->get('id_empleado'));
        }

        if ($request->get('id_periodo_pago')) {
            $nomNovedadesGenerales->where('id_periodo_pago', $request->get('id_periodo_pago'));
        }

        if ($request->get('id_concepto')) {
            $nomNovedadesGenerales->where('id_concepto', $request->get('id_concepto'));
        }

        $totalNomNovedadesGenerales = $nomNovedadesGenerales->count();
        $nomNovedadesGenerales = $nomNovedadesGenerales->skip($start)
            ->take($rowperpage);

        return response()->json([
            'success'=>	true,
            'draw' => $draw,
            'iTotalRecords' => $totalNomNovedadesGenerales,
            'iTotalDisplayRecords' => $totalNomNovedadesGenerales,
            'data' => $nomNovedadesGenerales->get(),
            'perPage' => $rowperpage,
            'message'=> 'Novedades generales cargados con exito!'
        ]);
    }

    public function create (Request $request)
    {
        $rules = [
            'id_empleado' => 'required|exists:sam.nits,id',
            'id_concepto' => 'required|exists:sam.nom_conceptos,id',
            "fecha_desde" => "required|date_format:Y-m-d",
            "fecha_hasta" => "nullable|date_format:Y-m-d",
            'documento_referencia' => 'nullable|string|max:50',
        ];

        $validator = Validator::make($request->all(), $rules, $this->messages);

        if ($validator->fails()) {
            return response()->json([
                "success" => false,
                'data' => [],
                "message" => $validator->errors()
            ], 422);
        }

        try {
            DB::connection('sam')->beginTransaction();

            $contrato = NomContratos::where('id_empleado', $request->get('id_empleado'))
                ->with('periodo')
                ->where('estado', 1)
                ->first();

            if (!$contrato) {
                $validator->errors()->add('id_empleado', 'El empleado no tiene un contrato activo.');

                return response()->json([
                    "success" => false,
                    'data' => [],
                    "message" => $validator->errors()
                ], 422);
            }

            // ===== 1) PRIMERO: calcular el periodo de pago =====
            $periodoPago = $this->resolverPeriodoPago($request->get("fecha_desde"), $contrato);

            if (!$periodoPago) {
                $validator->errors()->add('fecha_desde', 'No se pudo determinar un periodo de pago para la fecha indicada.');

                return response()->json([
                    "success" => false,
                    'data' => [],
                    "message" => $validator->errors()
                ], 422);
            }

            // Si el periodo ya está causado/pagado, no se puede crear la novedad
            if ($periodoPago->estado !== NomPeriodoPagos::ESTADO_PENDIENTE) {
                DB::connection('sam')->rollback();
                return response()->json([
                    "success" => false,
                    'data' => [],
                    "message" => ['periodo_pago' => [$this->mensajePeriodosBloqueados([[
                        'id'       => $periodoPago->id,
                        'empleado' => optional($periodoPago->empleado)->nombre_completo ?? 'Empleado',
                        'estado'   => $periodoPago->estado,
                        'fechas'   => "{$periodoPago->fecha_inicio_periodo} - {$periodoPago->fecha_fin_periodo}",
                    ]])]]
                ], 422);
            }

            // ===== 2) DESPUÉS: armar la novedad con el periodo ya resuelto =====
            $concepto = NomConceptos::where('id', $request->get('id_concepto'))->first();

            $fechaInicio = $request->get("fecha_desde");
            $fechaFin    = $request->get("fecha_hasta");
            $horaInicio  = $request->get("hora_desde");
            $horaFin     = $request->get("hora_hasta");

            if ($concepto->concepto_fijo == NomConceptos::CONCEPTO_PRESTAMO) {
                $fechaFin   = null;
                $horaInicio = null;
                $horaFin    = null;
            }

            // Si la observación viene vacía/null, usar el nombre del concepto
            $observacion = trim((string) $request->get("observacion"));
            if ($observacion === '') {
                $observacion = $concepto->nombre;
            }

            $dataNovedades = [
                'id_empleado'          => $request->get("id_empleado"),
                'id_periodo_pago'      => $periodoPago->id,
                'id_concepto'          => $request->get("id_concepto"),
                'tipo_unidad'          => $concepto->unidad,
                'unidades'             => $request->get("unidades"),
                'valor'                => $request->get("valor"),
                'porcentaje'           => $request->get("porcentaje"),
                'base'                 => 0,
                'documento_referencia' => $request->get("documento_referencia"),
                'observacion'          => $observacion,
                'fecha_inicio'         => $fechaInicio,
                'fecha_fin'            => $fechaFin,
                'hora_inicio'          => $horaInicio,
                'hora_fin'             => $horaFin,
                'created_by'           => $request->user()->id,
                'updated_by'           => $request->user()->id,
            ];

            $novedadesGenerales = NomNovedadesGenerales::create($dataNovedades);

            // ===== 3) Recalcular la nómina del periodo afectado =====
            $result = $this->recalcularNominaPeriodo($periodoPago, $fechaInicio);

            if (!empty($result['bloqueados'])) {
                DB::connection('sam')->rollback();
                return response()->json([
                    "success" => false,
                    'data' => [],
                    "message" => ['periodo_pago' => [$this->mensajePeriodosBloqueados($result['bloqueados'])]]
                ], 422);
            }

            DB::connection('sam')->commit();

            return response()->json([
                'success' => true,
                'data' => $novedadesGenerales,
                'message' => 'Novedad general creada con exito!'
            ]);

        } catch (Exception $e) {
            DB::connection('sam')->rollback();
            return response()->json([
                "success" => false,
                'data' => [],
                "message" => $e->getMessage()
            ], 422);
        }
    }

    public function update (Request $request)
    {
        $rules = [
            'id' => 'required|exists:sam.nom_novedades_generales,id',
            'id_empleado' => 'required|exists:sam.nits,id',
            'id_concepto' => 'required|exists:sam.nom_conceptos,id',
            "fecha_desde" => "required|date_format:Y-m-d",
            "fecha_hasta" => "nullable|date_format:Y-m-d",
            'documento_referencia' => 'nullable|string|max:50',
        ];

        $validator = Validator::make($request->all(), $rules, $this->messages);

        if ($validator->fails()) {
            return response()->json([
                "success" => false,
                'data' => [],
                "message" => $validator->errors()
            ], 422);
        }

        try {
            DB::connection('sam')->beginTransaction();

            $nodedadGeneral = NomNovedadesGenerales::with(['periodo_pago.empleado'])
                ->where('id', $request->get('id'))
                ->first();

            if (!$nodedadGeneral) {
                DB::connection('sam')->rollback();
                return response()->json([
                    "success" => false,
                    'data' => [],
                    "message" => 'La novedad general no existe.'
                ], 422);
            }

            // Si el periodo anterior ya está pagado, no se puede editar
            if ($nodedadGeneral->periodo_pago?->estado == 2) {
                DB::connection('sam')->rollback();
                return response()->json([
                    "success" => false,
                    'data' => [],
                    "message" => ['periodo_pago' => ['El periodo pago ya se encuentra pagado.']]
                ], 422);
            }

            $contrato = NomContratos::where('id_empleado', $request->get('id_empleado'))
                ->with('periodo')
                ->where('estado', 1)
                ->first();

            if (!$contrato) {
                $validator->errors()->add('id_empleado', 'El empleado no tiene un contrato activo.');

                return response()->json([
                    "success" => false,
                    'data' => [],
                    "message" => $validator->errors()
                ], 422);
            }

            // ===== 1) PRIMERO: calcular el periodo de pago (nuevo) =====
            $periodoPago = $this->resolverPeriodoPago($request->get("fecha_desde"), $contrato);

            if (!$periodoPago) {
                $validator->errors()->add('fecha_desde', 'No se pudo determinar un periodo de pago para la fecha indicada.');

                return response()->json([
                    "success" => false,
                    'data' => [],
                    "message" => $validator->errors()
                ], 422);
            }

            // Si el periodo nuevo está causado/pagado, no se puede editar
            if ($periodoPago->estado !== NomPeriodoPagos::ESTADO_PENDIENTE) {
                DB::connection('sam')->rollback();
                return response()->json([
                    "success" => false,
                    'data' => [],
                    "message" => ['periodo_pago' => [$this->mensajePeriodosBloqueados([[
                        'id'       => $periodoPago->id,
                        'empleado' => optional($periodoPago->empleado)->nombre_completo ?? 'Empleado',
                        'estado'   => $periodoPago->estado,
                        'fechas'   => "{$periodoPago->fecha_inicio_periodo} - {$periodoPago->fecha_fin_periodo}",
                    ]])]]
                ], 422);
            }

            // ===== 2) DESPUÉS: actualizar la novedad con el periodo ya resuelto =====
            $concepto = NomConceptos::where('id', $request->get('id_concepto'))->first();

            $fechaInicio = $request->get("fecha_desde");
            $fechaFin    = $request->get("fecha_hasta");
            $horaInicio  = $request->get("hora_desde");
            $horaFin     = $request->get("hora_hasta");

            if ($concepto->concepto_fijo == NomConceptos::CONCEPTO_PRESTAMO) {
                $fechaFin   = null;
                $horaInicio = null;
                $horaFin    = null;
            }

            // Si la observación viene vacía/null, usar el nombre del concepto
            $observacion = trim((string) $request->get("observacion"));
            if ($observacion === '') {
                $observacion = $concepto->nombre;
            }

            // Guardar el periodo anterior ANTES de actualizar
            $periodoAnterior = $nodedadGeneral->periodo_pago;

            $novedadesGenerales = NomNovedadesGenerales::where('id', $request->get("id"))
                ->update([
                    'id_empleado'          => $request->get("id_empleado"),
                    'id_periodo_pago'      => $periodoPago->id,
                    'id_concepto'          => $request->get("id_concepto"),
                    'tipo_unidad'          => $concepto->unidad,
                    'unidades'             => $request->get("unidades"),
                    'valor'                => $request->get("valor"),
                    'porcentaje'           => $request->get("porcentaje"),
                    'base'                 => 0,
                    'documento_referencia' => $request->get("documento_referencia"),
                    'observacion'          => $observacion,
                    'fecha_inicio'         => $fechaInicio,
                    'fecha_fin'            => $fechaFin,
                    'hora_inicio'          => $horaInicio,
                    'hora_fin'             => $horaFin,
                    'created_by'           => $nodedadGeneral->created_by,
                    'updated_by'           => $request->user()->id,
                ]);

            // ===== 3) Recalcular los periodos afectados =====
            // - Si cambió de periodo: recalcular el anterior (para quitar la novedad) y el nuevo (para agregarla)
            // - Si es el mismo periodo: recalcular una sola vez
            $periodosARecalcular = [];

            if ($periodoAnterior && $periodoAnterior->id !== $periodoPago->id) {
                $periodosARecalcular[] = $periodoAnterior;
            }
            $periodosARecalcular[] = $periodoPago;

            $result = $this->recalcularNominaPeriodo($periodosARecalcular, $fechaInicio);

            if (!empty($result['bloqueados'])) {
                DB::connection('sam')->rollback();
                return response()->json([
                    "success" => false,
                    'data' => [],
                    "message" => ['periodo_pago' => [$this->mensajePeriodosBloqueados($result['bloqueados'])]]
                ], 422);
            }

            DB::connection('sam')->commit();

            return response()->json([
                'success' => true,
                'data' => $novedadesGenerales,
                'message' => 'Novedad general actualizada con exito!'
            ]);

        } catch (Exception $e) {
            DB::connection('sam')->rollback();
            return response()->json([
                "success" => false,
                'data' => [],
                "message" => $e->getMessage()
            ], 422);
        }
    }

    public function delete (Request $request)
    {
        try {
            DB::connection('sam')->beginTransaction();

            $nodedadGeneral = NomNovedadesGenerales::with(['periodo_pago.empleado'])
                ->where('id', $request->get('id'))
                ->first();

            if (!$nodedadGeneral) {
                DB::connection('sam')->rollback();
                return response()->json([
                    "success" => false,
                    'data' => [],
                    "message" => 'La novedad general no existe.'
                ], 422);
            }

            $periodoPago = $nodedadGeneral->periodo_pago;

            // Si el periodo está causado/pagado, no se puede eliminar
            if ($periodoPago && $periodoPago->estado !== NomPeriodoPagos::ESTADO_PENDIENTE) {
                DB::connection('sam')->rollback();
                return response()->json([
                    "success" => false,
                    'data' => [],
                    "message" => ['periodo_pago' => [$this->mensajePeriodosBloqueados([[
                        'id'       => $periodoPago->id,
                        'empleado' => optional($periodoPago->empleado)->nombre_completo ?? 'Empleado',
                        'estado'   => $periodoPago->estado,
                        'fechas'   => "{$periodoPago->fecha_inicio_periodo} - {$periodoPago->fecha_fin_periodo}",
                    ]])]]
                ], 422);
            }

            $fechaReferencia = $nodedadGeneral->fecha_inicio;

            $nodedadGeneral->delete();

            // ===== Recalcular la nómina del periodo afectado =====
            $result = $this->recalcularNominaPeriodo($periodoPago, $fechaReferencia);

            if (!empty($result['bloqueados'])) {
                DB::connection('sam')->rollback();
                return response()->json([
                    "success" => false,
                    'data' => [],
                    "message" => ['periodo_pago' => [$this->mensajePeriodosBloqueados($result['bloqueados'])]]
                ], 422);
            }

            DB::connection('sam')->commit();

            return response()->json([
                'success' => true,
                'data' => '',
                'message' => 'Novedad general eliminada con exito!'
            ]);

        } catch (Exception $e) {
            DB::connection('sam')->rollback();
            return response()->json([
                "success" => false,
                'data' => [],
                "message" => $e->getMessage()
            ], 422);
        }
    }

    /**
     * Dada una fecha y un contrato, devuelve el NomPeriodoPagos correspondiente
     * (lo crea si no existe). Devuelve null si no hay periodo válido o el
     * contrato no estaba vigente en ese rango.
     */
    protected function resolverPeriodoPago($fechaDesde, $contrato)
    {
        $fechasPeriodos = $this->periodoPago($fechaDesde, $contrato);
        $fechaInicio = Carbon::createFromFormat('Y-m-d', $fechaDesde);

        foreach ($fechasPeriodos as $fechaPeriodo) {
            $fechaFin = Carbon::createFromFormat('Y-m-d', $fechaPeriodo['fecha_fin']);

            if (!$fechaFin->greaterThanOrEqualTo($fechaInicio)) {
                continue;
            }

            // Validar vigencia del contrato (misma lógica que CalcularPeriodo::calcularNominas)
            $inicioPeriodo  = Carbon::parse($fechaPeriodo['fecha_inicio']);
            $finPeriodo     = Carbon::parse($fechaPeriodo['fecha_fin']);
            $inicioContrato = Carbon::parse($contrato->fecha_inicio_contrato);
            $finContrato    = $contrato->fecha_fin_contrato
                ? Carbon::parse($contrato->fecha_fin_contrato)
                : null;

            $vigente = $inicioContrato->between($inicioPeriodo, $finPeriodo, true)
                || ($finContrato && $finContrato->between($inicioPeriodo, $finPeriodo, true))
                || ($inicioContrato <= $inicioPeriodo && (!$finContrato || $finContrato >= $finPeriodo));

            if (!$vigente) {
                continue;
            }

            return NomPeriodoPagos::firstOrCreate(
                [
                    "id_empleado"          => $contrato->id_empleado,
                    "id_contrato"          => $contrato->id,
                    "fecha_inicio_periodo" => $fechaPeriodo['fecha_inicio'],
                    "fecha_fin_periodo"    => $fechaPeriodo['fecha_fin'],
                ],
                [
                    "estado" => NomPeriodoPagos::ESTADO_PENDIENTE,
                ]
            );
        }

        return null;
    }

    /**
     * Recalcula la nómina de uno o varios periodos.
     * Devuelve un array con los periodos que NO se pudieron recalcular
     * (porque están CAUSADOS o PAGADOS). Si el array está vacío, todo se recalculó OK.
     *
     * @param  NomPeriodoPagos|array  $periodos
     * @param  string|null            $fechaReferencia
     * @return array  ['bloqueados' => [ ['id'=>.., 'empleado'=>.., 'estado'=>.., 'fechas'=>..], ... ]]
     */
    protected function recalcularNominaPeriodo($periodos, $fechaReferencia = null)
    {
        $periodos = is_array($periodos) ? $periodos : [$periodos];
        $bloqueados = [];

        foreach ($periodos as $periodoPago) {
            if (!$periodoPago) continue;

            // Si ya está causado o pagado, no se recalcula y se reporta como bloqueado
            if ($periodoPago->estado !== NomPeriodoPagos::ESTADO_PENDIENTE) {
                $bloqueados[] = [
                    'id'       => $periodoPago->id,
                    'empleado' => optional($periodoPago->empleado)->nombre_completo ?? 'Empleado',
                    'estado'   => $periodoPago->estado,
                    'fechas'   => "{$periodoPago->fecha_inicio_periodo} - {$periodoPago->fecha_fin_periodo}",
                ];
                continue;
            }

            $mes = $fechaReferencia
                ? Carbon::parse($fechaReferencia)->format('Y-m')
                : Carbon::parse($periodoPago->fecha_inicio_periodo)->format('Y-m');

            (new CalcularPeriodo())->calcularNominas(
                fechaPeriodo: $mes,
                idsPeriodos: [$periodoPago->id]
            );
        }

        return ['bloqueados' => $bloqueados];
    }

    /**
     * Formatea los periodos bloqueados en un mensaje legible para el usuario.
     */
    protected function mensajePeriodosBloqueados(array $bloqueados)
    {
        $estados = [
            NomPeriodoPagos::ESTADO_PENDIENTE => 'Pendiente',
            NomPeriodoPagos::ESTADO_CAUSADO   => 'Causado',
            NomPeriodoPagos::ESTADO_PAGADO    => 'Pagado',
        ];

        $partes = [];
        foreach ($bloqueados as $b) {
            $estado = $estados[$b['estado']] ?? 'Desconocido';
            $partes[] = "{$b['empleado']} ({$b['fechas']}): {$estado}";
        }

        return 'No se puede modificar la novedad porque los siguientes periodos ya están causados/pagados: ' . implode('; ', $partes);
    }

    protected function periodoPago ($fecha, $contrato)
    {
        $periodo = $contrato->periodo;
        $fechasPeriodos = [];

        if ($periodo->tipo_dia_pago == NomPeriodos::TIPO_DIA_PAGO_ORDINAL) {
            $periodoDiasOrdinales = str_replace(' ', '', $periodo->periodo_dias_ordinales);
            $periodoDiasOrdinales = explode(',', $periodo->periodo_dias_ordinales);
            $fechasPeriodos = (new CalcularPeriodo())->getPeriodosOrdinales($fecha, $periodoDiasOrdinales);
        }

        if ($periodo->tipo_dia_pago == NomPeriodos::TIPO_DIA_PAGO_CALENDARIO) {
            $fechasPeriodos = (new CalcularPeriodo())->getPeriodosCalendario($fecha, $contrato);
        }

        return $fechasPeriodos;
    }
}