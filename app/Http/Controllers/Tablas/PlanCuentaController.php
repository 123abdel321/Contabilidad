<?php

namespace App\Http\Controllers\Tablas;

use Throwable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Validator;
use App\Services\PresupuestoService;
use App\Models\Sistema\TipoCuenta;
use App\Models\Sistema\PlanCuentas;
use App\Models\Sistema\Comprobantes;
use App\Models\Sistema\PlanCuentasTipo;
use App\Models\Sistema\DocumentosGeneral;

class PlanCuentaController extends Controller
{
    protected $messages = null;
    protected $presupuestoService;

    public function __construct(PresupuestoService $presupuestoService)
    {
        $this->presupuestoService = $presupuestoService;

        $this->messages = [
            'id.exists'     => 'El id debe existir en la tabla de centro de costos.',
            'required'      => 'El campo :attribute es requerido.',
            'numeric'       => 'El campo :attribute debe ser un numero',
            'string'        => 'El campo :attribute debe ser texto',
            'unique'        => 'El :attribute :input ya existe en la tabla de familias',
            'max'           => 'El :attribute no debe tener más de :max caracteres',
            'integer'       => 'El campo :attribute debe ser un entero.',
            'min'           => 'El campo :attribute debe ser mayor o igual a :min.',
            'required_with' => 'El campo :attribute es requerido cuando se elige :values.',
            'boolean'       => 'El campo :attribute debe ser verdadero o falso.',
            'exists'        => 'El :attribute es inválido.',
        ];
    }

    public function index()
    {
        $tipoCuenta = TipoCuenta::get();

        return view('pages.tablas.plan_cuentas.plan_cuentas-view', [
            'tipoCuenta' => $tipoCuenta,
        ]);
    }

    public function generate(Request $request)
    {
        try {
            if ($request->get("length")) {
                $draw = $request->get('draw');
                $start = $request->get("start");
                $rowperpage = $request->get("length");

                $columnIndex_arr = $request->get('order');
                $columnName_arr  = $request->get('columns');
                $order_arr       = $request->get('order');
                $search_arr      = $request->get('search');

                $columnIndex     = $columnIndex_arr[0]['column'];
                $columnName      = $columnName_arr[$columnIndex]['data'];
                $columnSortOrder = $order_arr[0]['dir'];
                $searchValue     = $search_arr['value'];

                $cuentas = PlanCuentas::with(
                        'tipos_cuenta.tipo',
                        'padre',
                        'impuesto',
                        'exogena_formato',
                        'exogena_concepto',
                        'exogena_columna'
                    )
                    ->where('nombre', 'like', '%' . $searchValue . '%')
                    ->orWhere('cuenta', 'like', $searchValue . '%')
                    ->select(
                        '*',
                        DB::raw("DATE_FORMAT(created_at, '%Y-%m-%d %T') AS fecha_creacion"),
                        DB::raw("DATE_FORMAT(updated_at, '%Y-%m-%d %T') AS fecha_edicion"),
                        'created_by',
                        'updated_by'
                    );

                if ($columnIndex == '2')       $cuentas->orderBy('naturaleza_cuenta', $columnSortOrder);
                else if ($columnIndex == '3')  $cuentas->orderBy('naturaleza_ingresos', $columnSortOrder);
                else if ($columnIndex == '4')  $cuentas->orderBy('naturaleza_egresos', $columnSortOrder);
                else if ($columnIndex == '5')  $cuentas->orderBy('naturaleza_compras', $columnSortOrder);
                else if ($columnIndex == '6')  $cuentas->orderBy('naturaleza_ventas', $columnSortOrder);
                else if ($columnIndex == '7')  $cuentas->orderBy('exige_nit', $columnSortOrder);
                else if ($columnIndex == '8')  $cuentas->orderBy('exige_documento_referencia', $columnSortOrder);
                else if ($columnIndex == '9')  $cuentas->orderBy('exige_concepto', $columnSortOrder);
                else if ($columnIndex == '10') $cuentas->orderBy('exige_centro_costos', $columnSortOrder);
                else if ($columnIndex == '14') $cuentas->orderBy('created_at', $columnSortOrder);
                else if ($columnIndex == '15') $cuentas->orderBy('updated_at', $columnSortOrder);
                else if ($columnIndex == '16') $cuentas->orderBy('orden', $columnSortOrder);
                else if ($columnName)          $cuentas->orderBy($columnName, $columnSortOrder);

                $totalCuentas = $cuentas->count();

                $cuentasPaginate = $cuentas->skip($start)->take($rowperpage);

                return response()->json([
                    'success'              => true,
                    'draw'                 => $draw,
                    'iTotalRecords'        => $totalCuentas,
                    'iTotalDisplayRecords' => $totalCuentas,
                    'data'                 => $cuentasPaginate->get(),
                    'perPage'              => $rowperpage,
                    'message'              => 'Plan de cuentas generadas con exito!',
                ]);
            }

            $planCuentas = PlanCuentas::whereNotNull('id');

            if ($request->get("auxiliar")) {
                $planCuentas->where('auxiliar', $request->get("auxiliar"));
            }

            return response()->json([
                'success' => true,
                'data'    => $planCuentas->get(),
                'message' => 'Plan de cuentas generadas con exito!',
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'success' => false,
                'data'    => [],
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function create(Request $request)
    {
        $rules = [
            'id_padre'    => 'nullable|exists:sam.plan_cuentas,id',
            'id_impuesto' => 'nullable|exists:sam.impuestos,id',

            'id_exogena_formato' => [
                'nullable',
                'integer',
                'exists:sam.exogena_formatos,id',
                'required_with:id_exogena_formato_concepto,id_exogena_formato_columna',
            ],
            'id_exogena_formato_concepto' => [
                'nullable',
                'integer',
                Rule::exists('sam.exogena_formato_conceptos', 'id')
                    ->where('id_exogena_formato', $request->get('id_exogena_formato')),
            ],
            'id_exogena_formato_columna' => [
                'nullable',
                'integer',
                Rule::exists('sam.exogena_formato_columnas', 'id')
                    ->where('id_exogena_formato', $request->get('id_exogena_formato')),
            ],

            'order' => 'nullable|integer|min:0',

            'cuenta' => [
                'required',
                function ($attribute, $value, $fail) use ($request) {
                    $cuentaPadre = PlanCuentas::find($request->get('id_padre'));
                    $cuentaNueva = ($cuentaPadre->cuenta ?? '') . $value;

                    if (PlanCuentas::whereCuenta($cuentaNueva)->exists()) {
                        $fail("La cuenta " . $cuentaNueva . " ya existe.");
                    }
                },
            ],
            'nombre'                     => 'required',
            'exige_nit'                  => 'required|boolean',
            'exige_documento_referencia' => 'required|boolean',
            'exige_concepto'             => 'required|boolean',
            'exige_centro_costos'        => 'required|boolean',
            'naturaleza_ingresos'        => 'nullable|boolean',
            'naturaleza_egresos'         => 'nullable|boolean',
            'naturaleza_compras'         => 'nullable|boolean',
            'naturaleza_ventas'          => 'nullable|boolean',
        ];

        $validator = Validator::make($request->all(), $rules, $this->messages);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'data'    => [],
                'message' => $validator->errors(),
            ], 422);
        }

        DB::connection('sam')->beginTransaction();

        try {
            // Formato -> Concepto -> Columna en cascada:
            // si no hay formato, concepto y columna se guardan en null.
            $idFormato  = $request->get('id_exogena_formato');
            $idConcepto = $idFormato ? $request->get('id_exogena_formato_concepto') : null;
            $idColumna  = $idFormato ? $request->get('id_exogena_formato_columna') : null;

            $cuentaPadre = '';

            if ($request->get('id_padre')) {
                $padre = PlanCuentas::where('id', $request->get('id_padre'))->first();
                $padre->auxiliar = 0;
                $padre->save();
                $cuentaPadre = $padre->cuenta;
            }

            $cuenta = PlanCuentas::create([
                'id_padre'                     => $request->get('id_padre'),
                'cuenta'                       => $cuentaPadre . $request->get('cuenta'),
                'nombre'                       => $request->get('nombre'),
                'auxiliar'                     => 1,
                'id_impuesto'                  => $request->get('id_impuesto'),
                'id_exogena_formato'           => $idFormato,
                'id_exogena_formato_concepto'  => $idConcepto,
                'id_exogena_formato_columna'   => $idColumna,
                'exige_nit'                    => $request->get('exige_nit'),
                'exige_documento_referencia'   => $request->get('exige_documento_referencia'),
                'exige_concepto'               => $request->get('exige_concepto'),
                'exige_centro_costos'          => $request->get('exige_centro_costos'),
                'naturaleza_cuenta'            => $request->get('naturaleza_cuenta'),
                'naturaleza_ingresos'          => $request->get('naturaleza_ingresos'),
                'naturaleza_egresos'           => $request->get('naturaleza_egresos'),
                'naturaleza_compras'           => $request->get('naturaleza_compras'),
                'naturaleza_ventas'            => $request->get('naturaleza_ventas'),
                'orden'                        => $request->get('order'),
                'created_by'                   => request()->user()->id,
                'updated_by'                   => request()->user()->id,
            ]);

            $tiposCuenta = $request->get('id_tipo_cuenta', []);

            if (count($tiposCuenta) > 0) {
                foreach ($tiposCuenta as $tipoCuenta) {
                    PlanCuentasTipo::create([
                        'id_cuenta'      => $cuenta->id,
                        'id_tipo_cuenta' => $tipoCuenta,
                    ]);
                }
            }

            $this->presupuestoService->syncAccountWithBudgets(
                $cuenta->id,
                request()->user()->id
            );

            DB::connection('sam')->commit();

            return response()->json([
                'success' => true,
                'data'    => $cuenta,
                'message' => 'Cuenta creada con exito!',
            ]);
        } catch (Throwable $e) {
            DB::connection('sam')->rollback();
            return response()->json([
                'success' => false,
                'data'    => [],
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function update(Request $request)
    {
        $rules = [
            'id'          => 'required|exists:sam.plan_cuentas,id',
            'id_padre'    => 'nullable|exists:sam.plan_cuentas,id',
            'id_impuesto' => 'nullable|exists:sam.impuestos,id',

            'id_exogena_formato' => [
                'nullable',
                'integer',
                'exists:sam.exogena_formatos,id',
                'required_with:id_exogena_formato_concepto,id_exogena_formato_columna',
            ],
            'id_exogena_formato_concepto' => [
                'nullable',
                'integer',
                Rule::exists('sam.exogena_formato_conceptos', 'id')
                    ->where('id_exogena_formato', $request->get('id_exogena_formato')),
            ],
            'id_exogena_formato_columna' => [
                'nullable',
                'integer',
                Rule::exists('sam.exogena_formato_columnas', 'id')
                    ->where('id_exogena_formato', $request->get('id_exogena_formato')),
            ],

            'order' => 'nullable|integer|min:0',

            'cuenta' => [
                'required',
                function ($attribute, $value, $fail) use ($request) {
                    $cuentaPadre = PlanCuentas::find($request->get('id_padre'));
                    $cuentaNueva = ($cuentaPadre->cuenta ?? '') . $value;

                    $existe = PlanCuentas::where('cuenta', $cuentaNueva)
                        ->where('id', '!=', $request->get('id'))
                        ->exists();

                    if ($existe) {
                        $fail("La cuenta " . $cuentaNueva . " ya existe.");
                    }
                },
            ],

            'nombre'                     => 'required',
            'exige_nit'                  => 'required|boolean',
            'exige_documento_referencia' => 'required|boolean',
            'exige_concepto'             => 'required|boolean',
            'exige_centro_costos'        => 'required|boolean',
            'naturaleza_ingresos'        => 'nullable|boolean',
            'naturaleza_egresos'         => 'nullable|boolean',
            'naturaleza_compras'         => 'nullable|boolean',
            'naturaleza_ventas'          => 'nullable|boolean',
        ];

        $validator = Validator::make($request->all(), $rules, $this->messages);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'data'    => [],
                'message' => $validator->errors(),
            ], 422);
        }

        DB::connection('sam')->beginTransaction();

        try {
            $cuentaVieja = PlanCuentas::find($request->get('id'));
            $oldCuenta   = $cuentaVieja->cuenta;
            $oldPadreId  = $cuentaVieja->id_padre;

            // Cascada: sin formato, concepto y columna quedan null.
            $idFormato  = $request->get('id_exogena_formato');
            $idConcepto = $idFormato ? $request->get('id_exogena_formato_concepto') : null;
            $idColumna  = $idFormato ? $request->get('id_exogena_formato_columna') : null;

            $cuentaPadre = '';

            if ($request->get('id_padre')) {
                $padre = PlanCuentas::find($request->get('id_padre'));
                $cuentaPadre = $padre->cuenta;
            }

            $auxiliar = 1;
            if (PlanCuentas::where('id_padre', $request->get('id'))->count()) {
                $auxiliar = 0;
            }

            // Regla de negocio: un padre (auxiliar = 0) no lleva exógena.
            if ($auxiliar === 0) {
                $idFormato = $idConcepto = $idColumna = null;
            }

            PlanCuentas::where('id', $request->get('id'))->update([
                'id_padre'                    => $request->get('id_padre'),
                'cuenta'                      => $cuentaPadre . $request->get('cuenta'),
                'nombre'                      => $request->get('nombre'),
                'auxiliar'                    => $auxiliar,
                'id_impuesto'                 => $request->get('id_impuesto'),
                'exige_nit'                   => $request->get('exige_nit'),
                'exige_documento_referencia'  => $request->get('exige_documento_referencia'),
                'exige_concepto'              => $request->get('exige_concepto'),
                'exige_centro_costos'         => $request->get('exige_centro_costos'),
                'id_exogena_formato'          => $idFormato,
                'id_exogena_formato_concepto' => $idConcepto,
                'id_exogena_formato_columna'  => $idColumna,
                'naturaleza_cuenta'           => $request->get('naturaleza_cuenta'),
                'naturaleza_ingresos'         => $request->get('naturaleza_ingresos'),
                'naturaleza_egresos'          => $request->get('naturaleza_egresos'),
                'naturaleza_compras'          => $request->get('naturaleza_compras'),
                'naturaleza_ventas'           => $request->get('naturaleza_ventas'),
                'orden'                       => $request->get('order'),
                'updated_by'                  => request()->user()->id,
            ]);

            // Padre nuevo: ahora tiene hijos
            if ($request->get('id_padre')) {
                PlanCuentas::where('id', $request->get('id_padre'))->update(['auxiliar' => 0]);
            }

            // Padre anterior: si se quedó sin hijos, vuelve a ser auxiliar
            if ($oldPadreId && $oldPadreId != $request->get('id_padre')
                && !PlanCuentas::where('id_padre', $oldPadreId)->exists()) {
                PlanCuentas::where('id', $oldPadreId)->update(['auxiliar' => 1]);
            }

            $tiposCuenta = $request->get('id_tipo_cuenta', []);

            PlanCuentasTipo::where('id_cuenta', $request->get('id'))->delete();

            if (count($tiposCuenta) > 0) {
                foreach ($tiposCuenta as $tipoCuenta) {
                    PlanCuentasTipo::create([
                        'id_cuenta'      => $request->get('id'),
                        'id_tipo_cuenta' => $tipoCuenta,
                    ]);
                }
            }

            $this->presupuestoService->syncAccountWithBudgets(
                $request->get('id'),
                request()->user()->id,
                $oldCuenta,
                $oldPadreId
            );

            DB::connection('sam')->commit();

            $planCuenta = PlanCuentas::where('id', $request->get('id'))
                ->with('tipos_cuenta', 'padre')
                ->first();

            return response()->json([
                'success' => true,
                'data'    => $planCuenta,
                'message' => 'Cuenta actualizada con exito!',
            ]);
        } catch (Throwable $e) {
            DB::connection('sam')->rollback();
            return response()->json([
                'success' => false,
                'data'    => [],
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function delete(Request $request)
    {
        try {
            $cuenta = PlanCuentas::find($request->get('id'));

            if (!$cuenta) {
                return response()->json([
                    'success' => false,
                    'data'    => '',
                    'message' => 'La cuenta no existe.',
                ]);
            }

            if (DocumentosGeneral::where('id_cuenta', $cuenta->id)->exists()) {
                return response()->json([
                    'success' => false,
                    'data'    => '',
                    'message' => 'No se puede eliminar una cuenta usado por los documentos!',
                ]);
            }

            if (PlanCuentas::where('id_padre', $cuenta->id)->exists()) {
                return response()->json([
                    'success' => false,
                    'data'    => '',
                    'message' => 'No se puede eliminar una cuenta padre!',
                ]);
            }

            DB::connection('sam')->beginTransaction();

            $codigo  = $cuenta->cuenta;
            $idPadre = $cuenta->id_padre;

            $cuenta->delete();

            if ($idPadre && !PlanCuentas::where('id_padre', $idPadre)->exists()) {
                PlanCuentas::where('id', $idPadre)->update(['auxiliar' => 1]);
            }

            $this->presupuestoService->syncDeletedAccount($codigo, $idPadre, request()->user()->id);

            DB::connection('sam')->commit();

            return response()->json([
                'success' => true,
                'data'    => '',
                'message' => 'Cuenta eliminada con exito!',
            ]);
        } catch (Throwable $e) {
            DB::connection('sam')->rollback();
            return response()->json([
                'success' => false,
                'data'    => [],
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function comboCuenta(Request $request)
    {
        $totalRows   = min(max((int) $request->input('totalRows', 40), 1), 100);
        $comprobante = null;
        $naturaleza  = 'naturaleza_cuenta';

        if ($request->filled('id_comprobante')) {
            $comprobante = Comprobantes::find($request->input('id_comprobante'));

            if ($comprobante) {
                switch ((int) $comprobante->tipo_comprobante) {
                    case 0: $naturaleza = 'naturaleza_ingresos'; break;
                    case 1: $naturaleza = 'naturaleza_egresos';  break;
                    case 2:
                    case 5: $naturaleza = 'naturaleza_compras';  break;
                    case 3: $naturaleza = 'naturaleza_ventas';   break;
                }
            }
        }

        $select = [
            'id',
            'cuenta',
            'exige_nit',
            'exige_documento_referencia',
            'exige_concepto',
            'exige_centro_costos',
            'nombre',
            'auxiliar',
            DB::raw("$naturaleza AS naturaleza_cuenta"),
            DB::raw("CONCAT(cuenta, ' - ', nombre) AS text"),
        ];

        if ($comprobante) {
            $select[] = DB::raw('naturaleza_cuenta AS naturaleza_origen');
        }

        $planCuenta = PlanCuentas::select($select)->with('tipos_cuenta');

        if ($comprobante) {
            $planCuenta->whereNotNull($naturaleza);
        }

        $idTiposCuenta = $request->input('id_tipo_cuenta', []);

        if (!empty($idTiposCuenta)) {
            if (!$request->has('total_cuentas')) {
                $planCuenta->where('auxiliar', 1);
            }

            $planCuenta->whereHas('tipos_cuenta', function ($query) use ($idTiposCuenta) {
                $query->whereIn('id_tipo_cuenta', $idTiposCuenta);
            });
        }

        $search = trim((string) $request->input('search', $request->input('q', '')));

        if ($search !== '') {
            $planCuenta->where(function ($query) use ($search) {
                $query->where('cuenta', 'LIKE', $search . '%')
                      ->orWhere('nombre', 'LIKE', '%' . $search . '%');
            });
        }

        return $planCuenta->orderBy('cuenta')->paginate($totalRows);
    }
}