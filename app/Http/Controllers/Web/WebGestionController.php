<?php

namespace App\Http\Controllers\Web;

use DB;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Permission;
//MODELS
use App\Models\Empresas\UsuarioPermisos;
use App\Models\Sistema\FacBodegas;
use App\Models\Sistema\FacFamilias;
use App\Models\Sistema\FacProductos;
use App\Models\Sistema\FacParqueadero;
use App\Models\Sistema\FacProductosBodegas;
use App\Models\Sistema\FacProductosVariantes;
use App\Models\Sistema\FacProductosBodegasMovimiento;

/**
 * Gestión del catálogo desde el panel de un sitio web (Portafolio Web).
 *
 * - La empresa sale del token (middleware webcatalogo), nunca de users.has_empresa.
 * - El token debe tener 'web:gestion' (middleware webgestion).
 * - Cada acción exige el permiso del usuario EN ESA EMPRESA (usuario_permisos), el mismo que pide el ERP:
 *   productos create/update/delete, familias create/update/delete.
 * - Reglas iguales a Tablas\ProductosController y Tablas\FamiliasController. Desde la web se crean productos
 *   simples (producto o servicio); variantes, combos y parqueadero se crean en el ERP. Las existencias solo se
 *   cargan al crear (con su movimiento de bodega): después se ajustan en el ERP con documentos de inventario.
 */
class WebGestionController extends Controller
{
    private const PERMISOS = ['productos create', 'productos update', 'productos delete', 'familias create', 'familias update', 'familias delete'];

    // Columnas contables de la familia: se copian de una familia existente al crear desde la web
    private const CUENTAS_FAMILIA = [
        'id_cuenta_venta', 'id_cuenta_venta_retencion', 'id_cuenta_venta_devolucion', 'id_cuenta_venta_iva',
        'id_cuenta_venta_impuestos', 'id_cuenta_venta_descuento', 'id_cuenta_venta_devolucion_iva',
        'id_cuenta_compra', 'id_cuenta_compra_retencion', 'id_cuenta_compra_retencion_nodeclarante', 'id_cuenta_compra_devolucion',
        'id_cuenta_compra_iva', 'id_cuenta_compra_impuestos', 'id_cuenta_compra_descuento', 'id_cuenta_compra_devolucion_iva',
        'id_cuenta_inventario', 'id_cuenta_costos',
    ];

    private const RUTA_IMAGEN = '/^imagen\/web\/\d+\/productos\/[\w.-]+$/';

    private $permisosCache = null;

    // ── Permisos ─────────────────────────────────────────────────────

    /** Permisos del usuario del token en la empresa del token (no en la que tenga seleccionada en el ERP). */
    private function permisosUsuario(Request $request): array
    {
        if ($this->permisosCache !== null) return $this->permisosCache;

        $empresa = $request->attributes->get('web_empresa');
        $user = $request->user();

        if ((int) $empresa->id_usuario_owner === (int) $user->id) {
            return $this->permisosCache = self::PERMISOS;
        }

        $fila = UsuarioPermisos::where('id_user', $user->id)->where('id_empresa', $empresa->id)->first();
        $ids = $fila ? array_filter(array_map('intval', explode(',', (string) $fila->ids_permission))) : [];

        return $this->permisosCache = $ids
            ? Permission::whereIn('id', $ids)->whereIn('name', self::PERMISOS)->pluck('name')->all()
            : [];
    }

    private function puede(Request $request, string $permiso): bool
    {
        return in_array($permiso, $this->permisosUsuario($request), true);
    }

    private function sinPermiso(string $permiso)
    {
        return response()->json([
            'success' => false,
            'codigo' => 'sin_permiso',
            'message' => "Tu usuario no tiene el permiso \"{$permiso}\" en esta empresa del ERP.",
        ], 403);
    }

    private function errorValidacion($validator)
    {
        return response()->json([
            'success' => false,
            'message' => $validator->errors()->first(),
            'errores' => $validator->errors(),
        ], 422);
    }

    private function fallo(Exception $e)
    {
        DB::connection('sam')->rollback();
        report($e);
        return response()->json(['success' => false, 'message' => 'No se pudo completar la operación en el ERP.'], 500);
    }

    /** GET /web/gestion/permisos: qué puede hacer el usuario (para mostrar u ocultar botones). */
    public function permisos(Request $request)
    {
        $p = $this->permisosUsuario($request);
        return response()->json([
            'success' => true,
            'data' => [
                'productos' => ['crear' => in_array('productos create', $p), 'editar' => in_array('productos update', $p), 'eliminar' => in_array('productos delete', $p)],
                'familias' => ['crear' => in_array('familias create', $p), 'editar' => in_array('familias update', $p), 'eliminar' => in_array('familias delete', $p)],
            ],
        ]);
    }

    /** GET /web/gestion/bodegas: para cargar las existencias iniciales de un producto nuevo. */
    public function bodegas(Request $request)
    {
        return response()->json([
            'success' => true,
            'data' => FacBodegas::select('id', 'codigo', 'nombre')->orderBy('codigo')->get(),
        ]);
    }

    // ── Familias ─────────────────────────────────────────────────────

    public function familias(Request $request)
    {
        $familias = FacFamilias::select('id', 'codigo', 'nombre', 'inventario', 'id_cuenta_venta')
            // FacFamilias no tiene relación productos: conteo por subconsulta (solo productos padre)
            ->selectSub(FacProductos::selectRaw('COUNT(*)')->whereColumn('fac_productos.id_familia', 'fac_familias.id')->whereNull('fac_productos.id_padre'), 'productos_count')
            ->orderBy('nombre')
            ->get()
            ->map(fn ($f) => [
                'id' => $f->id,
                'codigo' => $f->codigo,
                'nombre' => $f->nombre,
                'inventario' => (bool) $f->inventario,
                'tiene_cuentas' => $f->id_cuenta_venta !== null,
                'productos' => (int) $f->productos_count,
            ]);

        return response()->json(['success' => true, 'data' => $familias]);
    }

    public function crearFamilia(Request $request)
    {
        if (!$this->puede($request, 'familias create')) return $this->sinPermiso('familias create');

        $validator = Validator::make($request->all(), [
            'codigo' => 'required|string|min:1|max:60|unique:sam.fac_familias,codigo',
            'nombre' => 'required|string|min:1|max:200',
            'inventario' => 'boolean',
            'id_familia_cuentas' => 'nullable|integer|exists:sam.fac_familias,id',
        ], [
            'codigo.unique' => 'Ya existe una familia con el código :input.',
            'id_familia_cuentas.exists' => 'La familia de la que se copian las cuentas no existe.',
        ]);
        if ($validator->fails()) return $this->errorValidacion($validator);

        $datos = [
            'codigo' => trim($request->get('codigo')),
            'nombre' => trim($request->get('nombre')),
            'inventario' => $request->boolean('inventario'),
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ];
        // Cuentas contables: copiadas de la familia elegida (en la web no se eligen cuenta por cuenta)
        if ($request->get('id_familia_cuentas')) {
            $origen = FacFamilias::find($request->get('id_familia_cuentas'));
            foreach (self::CUENTAS_FAMILIA as $columna) $datos[$columna] = $origen->{$columna};
        }

        $familia = FacFamilias::create($datos);

        return response()->json(['success' => true, 'data' => ['id' => $familia->id], 'message' => 'Familia creada con exito!']);
    }

    /** Edita código, nombre e inventario. Las cuentas contables se manejan en el ERP. */
    public function actualizarFamilia(Request $request, $id)
    {
        if (!$this->puede($request, 'familias update')) return $this->sinPermiso('familias update');

        $familia = FacFamilias::find((int) $id);
        if (!$familia) return response()->json(['success' => false, 'message' => 'La familia no existe.'], 404);

        $validator = Validator::make($request->all(), [
            'codigo' => ['required', 'string', 'min:1', 'max:60', Rule::unique('sam.fac_familias', 'codigo')->ignore($familia->id)],
            'nombre' => 'required|string|min:1|max:200',
            'inventario' => 'boolean',
        ], ['codigo.unique' => 'Ya existe una familia con el código :input.']);
        if ($validator->fails()) return $this->errorValidacion($validator);

        $familia->update([
            'codigo' => trim($request->get('codigo')),
            'nombre' => trim($request->get('nombre')),
            'inventario' => $request->boolean('inventario'),
            'updated_by' => $request->user()->id,
        ]);

        return response()->json(['success' => true, 'message' => 'Familia actualizada con exito!']);
    }

    public function eliminarFamilia(Request $request, $id)
    {
        if (!$this->puede($request, 'familias delete')) return $this->sinPermiso('familias delete');

        $familia = FacFamilias::find((int) $id);
        if (!$familia) return response()->json(['success' => false, 'message' => 'La familia no existe.'], 404);

        if (FacProductos::where('id_familia', $familia->id)->exists()) {
            return response()->json(['success' => false, 'message' => 'No se puede eliminar una familia usada por los productos!'], 422);
        }

        $familia->delete();

        return response()->json(['success' => true, 'message' => 'Familia eliminada con exito!']);
    }

    // ── Productos ────────────────────────────────────────────────────

    /** Listado del panel: productos padre (sin parqueadero), activos e inactivos, con costo y existencias. */
    public function productos(Request $request)
    {
        $porPagina = min(max((int) $request->get('per_page', 20), 1), 100);
        $search = trim((string) $request->get('search', ''));
        $idFamilia = (int) $request->get('id_familia');

        $productos = FacProductos::query()
            ->whereNull('id_padre')
            ->where(fn ($q) => $q->where('tipo_producto', '!=', 3)->orWhereNull('tipo_producto'))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('nombre', 'like', "%{$search}%")->orWhere('codigo', 'like', "%{$search}%")))
            ->when($idFamilia > 0, fn ($q) => $q->where('id_familia', $idFamilia))
            ->with('familia:id,nombre')
            ->select('id', 'id_familia', 'tipo_producto', 'codigo', 'nombre', 'precio', 'precio_inicial', 'imagen', 'estado', 'variante')
            ->withCount('hijos')
            ->withSum('inventarios', 'cantidad')
            ->selectSub(
                FacProductosBodegas::selectRaw('COALESCE(SUM(fac_productos_bodegas.cantidad), 0)')
                    ->join('fac_productos AS h', 'h.id', '=', 'fac_productos_bodegas.id_producto')
                    ->whereColumn('h.id_padre', 'fac_productos.id'),
                'stock_variantes'
            )
            ->selectSub(FacProductos::from('fac_productos AS h')->selectRaw('MIN(h.precio)')->whereColumn('h.id_padre', 'fac_productos.id')->where('h.estado', 1), 'precio_min')
            ->selectSub(FacProductos::from('fac_productos AS h')->selectRaw('MAX(h.precio)')->whereColumn('h.id_padre', 'fac_productos.id')->where('h.estado', 1), 'precio_max')
            ->orderBy('id', 'desc')
            ->paginate($porPagina, ['*'], 'page', max((int) $request->get('page', 1), 1));

        return response()->json([
            'success' => true,
            'total' => $productos->total(),
            'page' => $productos->currentPage(),
            'last_page' => $productos->lastPage(),
            'data' => $productos->getCollection()->map(fn ($p) => [
                'id' => $p->id,
                'codigo' => $p->codigo,
                'nombre' => $p->nombre,
                'imagen' => $p->imagen,
                'familia' => optional($p->familia)->nombre,
                'tipo_producto' => (int) $p->tipo_producto,
                'precio' => (float) $p->precio,
                'precio_min' => $p->precio_min !== null ? (float) $p->precio_min : (float) $p->precio,
                'precio_max' => $p->precio_max !== null ? (float) $p->precio_max : (float) $p->precio,
                'costo' => (float) $p->precio_inicial,
                'stock' => (float) ($p->inventarios_sum_cantidad ?? 0) + (float) ($p->stock_variantes ?? 0),
                'variantes' => (int) $p->hijos_count,
                'estado' => (bool) $p->estado,
            ])->values(),
        ]);
    }

    public function producto(Request $request, $id)
    {
        $p = FacProductos::whereNull('id_padre')
            ->with([
                'familia:id,nombre,inventario',
                'inventarios:id,id_producto,id_bodega,cantidad',
                'inventarios.bodega:id,codigo,nombre',
                'hijos' => fn ($q) => $q->select('id', 'id_padre', 'codigo', 'nombre', 'precio', 'precio_inicial', 'estado')->withSum('inventarios', 'cantidad'),
                'hijos.variantes:id,id_producto,id_variante,id_variante_opcion',
                'hijos.variantes.variante:id,nombre',
                'hijos.variantes.opcion:id,nombre',
            ])
            ->find((int) $id);

        if (!$p || (int) $p->tipo_producto === 3) {
            return response()->json(['success' => false, 'message' => 'El producto no existe.'], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $p->id,
                'codigo' => $p->codigo,
                'nombre' => $p->nombre,
                'id_familia' => $p->id_familia,
                'tipo_producto' => (int) $p->tipo_producto,
                'precio' => (float) $p->precio,
                'costo' => (float) $p->precio_inicial,
                'imagen' => $p->imagen,
                'estado' => (bool) $p->estado,
                'controla_inventario' => (bool) optional($p->familia)->inventario,
                'utilizado_captura' => (bool) $p->utilizado_captura,
                'existencias' => $p->inventarios->map(fn ($i) => [
                    'bodega' => optional($i->bodega)->nombre ?? "Bodega {$i->id_bodega}",
                    'cantidad' => (float) $i->cantidad,
                ])->values(),
                'variantes' => $p->hijos->map(fn ($h) => [
                    'id' => $h->id,
                    'codigo' => $h->codigo,
                    'nombre' => $h->nombre,
                    'precio' => (float) $h->precio,
                    'costo' => (float) $h->precio_inicial,
                    'estado' => (bool) $h->estado,
                    'stock' => (float) ($h->inventarios_sum_cantidad ?? 0),
                    'opciones' => $h->variantes->map(fn ($v) => trim(optional($v->variante)->nombre . ': ' . optional($v->opcion)->nombre, ': '))->values(),
                ])->values(),
            ],
        ]);
    }

    /** Crea un producto simple (producto o servicio) con sus existencias iniciales en una bodega. */
    public function crearProducto(Request $request)
    {
        if (!$this->puede($request, 'productos create')) return $this->sinPermiso('productos create');

        $validator = Validator::make($request->all(), [
            'codigo' => 'required|string|min:1|max:200|unique:sam.fac_productos,codigo',
            'nombre' => 'required|string|min:1|max:200|unique:sam.fac_productos,nombre',
            'id_familia' => 'required|integer|exists:sam.fac_familias,id',
            'tipo_producto' => 'required|integer|in:0,1',
            'precio' => 'required|numeric|min:0',
            'precio_inicial' => 'required|numeric|min:0',
            'estado' => 'boolean',
            'imagen' => ['nullable', 'string', 'regex:' . self::RUTA_IMAGEN],
            'id_bodega' => 'nullable|integer|exists:sam.fac_bodegas,id',
            'cantidad' => 'nullable|numeric|min:0',
        ], [
            'codigo.unique' => 'Ya existe un producto con el código :input.',
            'nombre.unique' => 'Ya existe un producto con el nombre :input.',
            'imagen.regex' => 'La imagen no es válida.',
        ]);
        if ($validator->fails()) return $this->errorValidacion($validator);

        $familia = FacFamilias::find($request->get('id_familia'));
        $esProducto = (int) $request->get('tipo_producto') === 0;
        if ($esProducto && $familia->inventario && !$request->get('id_bodega')) {
            return response()->json(['success' => false, 'message' => 'Elige la bodega de las existencias iniciales: la familia controla inventario.'], 422);
        }

        try {
            DB::connection('sam')->beginTransaction();

            $precio = (float) $request->get('precio');
            $costo = (float) $request->get('precio_inicial');
            [$porcentaje, $valor] = $this->utilidad($precio, $costo);

            $producto = FacProductos::create([
                'id_familia' => $familia->id,
                'tipo_producto' => (int) $request->get('tipo_producto'),
                'codigo' => trim($request->get('codigo')),
                'nombre' => trim($request->get('nombre')),
                'precio' => $precio,
                'precio_2' => 0,
                'precio_inicial' => $costo,
                'precio_minimo' => 0,
                'porcentaje_utilidad' => $porcentaje,
                'valor_utilidad' => $valor,
                'variante' => 0,
                'estado' => $request->has('estado') ? $request->boolean('estado') : true,
                'imagen' => $request->get('imagen'),
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);

            // Igual que ProductosController::agregarBodega: existencia + movimiento inicial
            if ($esProducto && $request->get('id_bodega')) {
                $this->agregarBodega($producto, (int) $request->get('id_bodega'), (float) $request->get('cantidad', 0), $request->user()->id);
            }

            DB::connection('sam')->commit();

            return response()->json(['success' => true, 'data' => ['id' => $producto->id], 'message' => 'Producto creado con exito!']);
        } catch (Exception $e) {
            return $this->fallo($e);
        }
    }

    /**
     * Edita los datos del producto y el precio/estado de sus variantes.
     * No cambia existencias (se ajustan en el ERP) ni el tipo de combos o parqueaderos.
     */
    public function actualizarProducto(Request $request, $id)
    {
        if (!$this->puede($request, 'productos update')) return $this->sinPermiso('productos update');

        $producto = FacProductos::whereNull('id_padre')->find((int) $id);
        if (!$producto || (int) $producto->tipo_producto === 3) {
            return response()->json(['success' => false, 'message' => 'El producto no existe.'], 404);
        }

        $validator = Validator::make($request->all(), [
            'codigo' => ['required', 'string', 'min:1', 'max:200', Rule::unique('sam.fac_productos', 'codigo')->ignore($producto->id)],
            'nombre' => ['required', 'string', 'min:1', 'max:200', Rule::unique('sam.fac_productos', 'nombre')->ignore($producto->id)],
            'id_familia' => 'required|integer|exists:sam.fac_familias,id',
            'tipo_producto' => 'required|integer|in:0,1,2',
            'precio' => 'required|numeric|min:0',
            'precio_inicial' => 'required|numeric|min:0',
            'estado' => 'boolean',
            'imagen' => 'nullable|string|max:300', // se valida abajo: nueva subida web o la que ya tenía
            'variantes' => 'array|max:300',
            'variantes.*.id' => 'required|integer',
            'variantes.*.precio' => 'required|numeric|min:0',
            'variantes.*.estado' => 'boolean',
        ], [
            'codigo.unique' => 'Ya existe un producto con el código :input.',
            'nombre.unique' => 'Ya existe un producto con el nombre :input.',
        ]);
        if ($validator->fails()) return $this->errorValidacion($validator);

        // Los combos siguen siendo combos; un producto/servicio no se vuelve combo desde la web
        $tipoNuevo = (int) $request->get('tipo_producto');
        $tipoActual = (int) $producto->tipo_producto;
        if (($tipoActual === 2) !== ($tipoNuevo === 2)) {
            return response()->json(['success' => false, 'message' => 'El tipo combo solo se cambia desde el ERP.'], 422);
        }

        // La imagen: una subida nueva desde la web, la que ya tenía, o ninguna
        $imagen = $request->get('imagen');
        if ($imagen && $imagen !== $producto->imagen && !preg_match(self::RUTA_IMAGEN, $imagen)) {
            return response()->json(['success' => false, 'message' => 'La imagen no es válida.'], 422);
        }

        try {
            DB::connection('sam')->beginTransaction();

            $precio = (float) $request->get('precio');
            $costo = (float) $request->get('precio_inicial');
            [$porcentaje, $valor] = $this->utilidad($precio, $costo);

            $producto->id_familia = (int) $request->get('id_familia');
            $producto->tipo_producto = $tipoNuevo;
            $producto->codigo = trim($request->get('codigo'));
            $producto->nombre = trim($request->get('nombre'));
            $producto->precio = $precio;
            $producto->precio_inicial = $costo;
            $producto->porcentaje_utilidad = $porcentaje;
            $producto->valor_utilidad = $valor;
            if ($request->has('estado')) $producto->estado = $request->boolean('estado');
            $producto->imagen = $imagen ?: null;
            $producto->updated_by = $request->user()->id;
            $producto->save();

            // Variantes: solo las hijas de este producto. Como el ERP, heredan familia e imagen del padre.
            foreach ((array) $request->get('variantes', []) as $v) {
                $hija = FacProductos::where('id_padre', $producto->id)->find((int) $v['id']);
                if (!$hija) continue;
                $precioHija = (float) $v['precio'];
                [$porcentajeHija, $valorHija] = $this->utilidad($precioHija, (float) $hija->precio_inicial);
                $hija->precio = $precioHija;
                $hija->porcentaje_utilidad = $porcentajeHija;
                $hija->valor_utilidad = $valorHija;
                if (array_key_exists('estado', $v)) $hija->estado = (bool) $v['estado'];
                $hija->id_familia = $producto->id_familia;
                $hija->imagen = $producto->imagen;
                $hija->updated_by = $request->user()->id;
                $hija->save();
            }

            DB::connection('sam')->commit();

            return response()->json(['success' => true, 'message' => 'Producto actualizado con exito!']);
        } catch (Exception $e) {
            return $this->fallo($e);
        }
    }

    /** Mismas reglas que ProductosController::delete. */
    public function eliminarProducto(Request $request, $id)
    {
        if (!$this->puede($request, 'productos delete')) return $this->sinPermiso('productos delete');

        $producto = FacProductos::whereNull('id_padre')->find((int) $id);
        if (!$producto || (int) $producto->tipo_producto === 3) {
            return response()->json(['success' => false, 'message' => 'El producto no existe.'], 404);
        }

        if (FacProductos::where('id_padre', $producto->id)->exists()) {
            return response()->json(['success' => false, 'message' => 'No se puede eliminar un producto que tiene variantes: elimínalas primero en el ERP.'], 422);
        }
        if (FacProductosBodegasMovimiento::where('id_producto', $producto->id)->count() > 1) {
            return response()->json(['success' => false, 'message' => 'No se puede eliminar un producto con movimientos de inventario. Puedes desactivarlo para ocultarlo de la tienda.'], 422);
        }
        if (FacParqueadero::where('id_producto', $producto->id)->exists()) {
            return response()->json(['success' => false, 'message' => 'No se puede eliminar un producto usado en parqueadero.'], 422);
        }

        try {
            DB::connection('sam')->beginTransaction();
            FacProductos::where('id', $producto->id)->delete();
            FacProductosBodegas::where('id_producto', $producto->id)->delete();
            FacProductosVariantes::where('id_producto', $producto->id)->delete();
            DB::connection('sam')->commit();

            return response()->json(['success' => true, 'message' => 'Producto eliminado con exito!']);
        } catch (Exception $e) {
            return $this->fallo($e);
        }
    }

    // ── Ayudantes (mismos cálculos que ProductosController) ──────────

    /** [porcentaje_utilidad, valor_utilidad]: sin costo, la utilidad es todo el precio. */
    private function utilidad(float $precio, float $costo): array
    {
        if ($costo == 0) return [100, $precio];
        $porcentaje = (($precio - $costo) / $costo) * 100;
        return [$porcentaje, $costo * ($porcentaje / 100)];
    }

    private function agregarBodega(FacProductos $producto, int $idBodega, float $cantidad, int $idUsuario): void
    {
        FacProductosBodegas::create([
            'id_producto' => $producto->id,
            'id_bodega' => $idBodega,
            'cantidad' => $cantidad,
            'created_by' => $idUsuario,
            'updated_by' => $idUsuario,
        ]);

        $movimiento = new FacProductosBodegasMovimiento([
            'id_producto' => $producto->id,
            'id_bodega' => $idBodega,
            'cantidad_anterior' => 0,
            'cantidad' => $cantidad,
            'tipo_tranferencia' => 1,
            'created_by' => $idUsuario,
            'updated_by' => $idUsuario,
        ]);
        $movimiento->relation()->associate($producto);
        $producto->bodegas()->save($movimiento);
    }
}
