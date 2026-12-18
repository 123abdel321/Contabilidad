<?php

namespace App\Http\Controllers\Web;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
//MODELS
use App\Models\Sistema\FacFamilias;
use App\Models\Sistema\FacProductos;

/**
 * Catálogo público para el constructor de sitios web (Portafolio Web).
 * Devuelve solo datos que se pueden mostrar al público:
 * nunca precio_inicial (costo), precio_minimo, utilidad ni cuentas contables.
 */
class WebCatalogoController extends Controller
{
    // 0:Producto, 1:Servicio, 2:Combo. El 3 (Parqueadero) no se vende en la web.
    private const TIPOS_PUBLICOS = [0, 1, 2];

    private const ORDENES = [
        'recientes' => ['id', 'desc'],
        'precio_asc' => ['precio', 'asc'],
        'precio_desc' => ['precio', 'desc'],
        'nombre' => ['nombre', 'asc'],
    ];

    public function productos(Request $request)
    {
        $porPagina = min(max((int) $request->get('per_page', 12), 1), 48);
        $pagina = max((int) $request->get('page', 1), 1);
        $search = trim((string) $request->get('search', ''));
        $idFamilia = $request->get('id_familia');
        // ids=1,2,3: productos puntuales (estante de destacados del centro comercial). Máx. 48.
        $ids = collect(explode(',', (string) $request->get('ids', '')))
            ->map(fn ($id) => (int) trim($id))
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->take(48)
            ->values()
            ->all();
        $precioMin = is_numeric($request->get('precio_min')) ? (float) $request->get('precio_min') : null;
        $precioMax = is_numeric($request->get('precio_max')) ? (float) $request->get('precio_max') : null;
        [$columnaOrden, $direccion] = self::ORDENES[$request->get('orden')] ?? self::ORDENES['recientes'];

        $base = $this->queryPublica()
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('nombre', 'like', "%{$search}%")
                        ->orWhere('codigo', 'like', "%{$search}%");
                });
            })
            ->when($idFamilia, function ($query) use ($idFamilia) {
                $query->where('id_familia', $idFamilia);
            })
            ->when($ids, function ($query) use ($ids) {
                $query->whereIn('id', $ids);
            });

        // Rango de precios del resultado sin aplicar el filtro de precio (para el control de filtro)
        $rango = (clone $base)->selectRaw('MIN(precio) AS minimo, MAX(precio) AS maximo')->first();

        $productos = $this->conDetalle($base)
            ->when($precioMin !== null || $precioMax !== null, function ($query) use ($precioMin, $precioMax) {
                // Cuenta el precio del producto o el de cualquiera de sus variantes activas
                $enRango = function ($q) use ($precioMin, $precioMax) {
                    if ($precioMin !== null) $q->where('precio', '>=', $precioMin);
                    if ($precioMax !== null) $q->where('precio', '<=', $precioMax);
                };
                $query->where(function ($q) use ($enRango) {
                    $q->where($enRango)
                        ->orWhereHas('hijos', function ($h) use ($enRango) {
                            $h->where('estado', 1)->where($enRango);
                        });
                });
            })
            ->orderBy($columnaOrden, $direccion)
            ->orderBy('id', 'desc')
            ->paginate($porPagina, ['*'], 'page', $pagina);

        return response()->json([
            'success' => true,
            'total' => $productos->total(),
            'page' => $productos->currentPage(),
            'per_page' => $productos->perPage(),
            'last_page' => $productos->lastPage(),
            'rango_precio' => [
                'minimo' => (float) ($rango->minimo ?? 0),
                'maximo' => (float) ($rango->maximo ?? 0),
            ],
            'data' => $productos->getCollection()->map(fn ($p) => $this->aPublico($p))->values(),
            'message' => 'Productos cargados con exito!'
        ]);
    }

    /**
     * GET /web/indice: catálogo completo en versión liviana para el buscador global del centro
     * comercial (Portafolio Web guarda una copia y busca en todas las tiendas a la vez).
     * Páginas de hasta 1000 productos, ordenados por id. Sin variantes en detalle: solo el precio
     * más bajo y si queda existencia.
     */
    public function indice(Request $request)
    {
        $porPagina = min(max((int) $request->get('per_page', 500), 1), 1000);
        $pagina = max((int) $request->get('page', 1), 1);

        $productos = $this->queryPublica()
            ->with('familia:id,nombre,inventario')
            ->select('id', 'id_familia', 'codigo', 'nombre', 'precio', 'imagen')
            // Existencia de las variantes activas (suma de todas las bodegas de los hijos)
            ->selectSub(function ($q) {
                $q->from('fac_productos_bodegas as b')
                    ->join('fac_productos as h', 'h.id', '=', 'b.id_producto')
                    ->whereColumn('h.id_padre', 'fac_productos.id')
                    ->where('h.estado', 1)
                    ->selectRaw('COALESCE(SUM(b.cantidad), 0)');
            }, 'stock_variantes')
            ->withSum('inventarios', 'cantidad')
            ->withCount(['hijos as variantes_activas' => fn ($q) => $q->where('estado', 1)])
            ->withMin(['hijos as precio_variantes' => fn ($q) => $q->where('estado', 1)], 'precio')
            ->orderBy('id')
            ->paginate($porPagina, ['*'], 'page', $pagina);

        return response()->json([
            'success' => true,
            'total' => $productos->total(),
            'page' => $productos->currentPage(),
            'per_page' => $productos->perPage(),
            'last_page' => $productos->lastPage(),
            'data' => $productos->getCollection()->map(function ($p) {
                $conVariantes = (int) $p->variantes_activas > 0;
                $stock = $conVariantes ? (float) $p->stock_variantes : (float) ($p->inventarios_sum_cantidad ?? 0);
                return [
                    'id' => $p->id,
                    'codigo' => $p->codigo,
                    'nombre' => $p->nombre,
                    'precio' => (float) ($conVariantes && $p->precio_variantes !== null ? $p->precio_variantes : $p->precio),
                    'desde' => $conVariantes,
                    'imagen' => $p->imagen,
                    'familia' => $p->familia ? $p->familia->nombre : null,
                    'agotado' => (bool) optional($p->familia)->inventario && $stock <= 0,
                ];
            })->values(),
            'message' => 'Índice cargado con exito!'
        ]);
    }

    /**
     * GET /web/productos/{id}: un producto visible en la tienda (con sus variantes activas).
     * Responde 404 con codigo=producto_no_encontrado para distinguirlo de una ruta inexistente.
     */
    public function producto(Request $request, $id)
    {
        $producto = $this->conDetalle($this->queryPublica())->where('id', (int) $id)->first();

        if (!$producto) {
            return response()->json([
                'success' => false,
                'codigo' => 'producto_no_encontrado',
                'message' => 'El producto no existe o no está disponible.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $this->aPublico($producto),
            'message' => 'Producto cargado con exito!'
        ]);
    }

    public function familias(Request $request)
    {
        // Solo familias con al menos un producto visible en la tienda
        $familias = FacFamilias::select('id', 'codigo', 'nombre')
            ->whereIn('id', $this->queryPublica()->whereNotNull('id_familia')->select('id_familia'))
            ->orderBy('nombre')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $familias,
            'message' => 'Familias cargadas con exito!'
        ]);
    }

    private function queryPublica()
    {
        return FacProductos::query()
            ->whereNull('id_padre')
            ->where('estado', 1)
            ->where(function ($query) {
                $query->whereIn('tipo_producto', self::TIPOS_PUBLICOS)
                    ->orWhereNull('tipo_producto');
            });
    }

    /** Relaciones y columnas públicas comunes al listado y al detalle. */
    private function conDetalle($query)
    {
        return $query
            ->with([
                'familia:id,nombre,inventario',
                'hijos' => function ($query) {
                    $query->select('id', 'id_padre', 'codigo', 'nombre', 'precio', 'imagen')
                        ->where('estado', 1)
                        ->withSum('inventarios', 'cantidad');
                },
                'hijos.variantes:id,id_producto,id_variante,id_variante_opcion',
                'hijos.variantes.variante:id,nombre',
                'hijos.variantes.opcion:id,nombre',
            ])
            // select antes de withSum: un select posterior borraría la columna de la suma
            ->select('id', 'id_familia', 'tipo_producto', 'codigo', 'nombre', 'precio', 'imagen', 'variante')
            ->withSum('inventarios', 'cantidad');
    }

    private function aPublico($producto)
    {
        return [
            'id' => $producto->id,
            'codigo' => $producto->codigo,
            'nombre' => $producto->nombre,
            'precio' => (float) $producto->precio,
            'imagen' => $producto->imagen,
            'tipo_producto' => (int) $producto->tipo_producto,
            'id_familia' => $producto->id_familia,
            'familia' => $producto->familia ? $producto->familia->nombre : null,
            'controla_inventario' => (bool) optional($producto->familia)->inventario,
            'stock' => (float) ($producto->inventarios_sum_cantidad ?? 0),
            'variantes' => $producto->hijos->map(fn ($hijo) => [
                'id' => $hijo->id,
                'codigo' => $hijo->codigo,
                'nombre' => $hijo->nombre,
                'precio' => (float) $hijo->precio,
                'imagen' => $hijo->imagen,
                'stock' => (float) ($hijo->inventarios_sum_cantidad ?? 0),
                'opciones' => $hijo->variantes->map(fn ($v) => [
                    'variante' => optional($v->variante)->nombre,
                    'opcion' => optional($v->opcion)->nombre,
                ])->values(),
            ])->values(),
        ];
    }
}
