<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Inventario/inventario.php';
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Inventario/Compras/compras.php';

function comprobarMovimiento(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

function esperarMovimientoInvalido(callable $accion, string $mensaje): void
{
    try {
        $accion();
    } catch (InvalidArgumentException | DomainException) {
        return;
    }
    throw new RuntimeException($mensaje);
}

$formulario = gestaloValidarFormularioMovimiento([
    'tipoMovimiento' => 'traslado',
    'idArticulo' => '8',
    'idUnidades' => ['14', '15'],
    'destino' => 'almacen:3',
    'motivo' => '  Cambio de ubicación  ',
]);
comprobarMovimiento($formulario === [
    'tipoMovimiento' => 'traslado',
    'motivo' => 'Cambio de ubicación',
    'idArticulo' => '8',
    'idUnidades' => ['14', '15'],
    'destino' => 'almacen:3',
], 'No normaliza una operación válida con varias unidades.');

$operacionesConsumible = gestaloTiposOperacionDisponiblesPorTipoArticulo('consumible');
$operacionesDuradero = gestaloTiposOperacionDisponiblesPorTipoArticulo('duradero');
comprobarMovimiento(
    $operacionesConsumible === ['traslado', 'asignacion_inmueble', 'baja', 'perdida', 'consumo']
        && $operacionesDuradero === [
            'traslado', 'asignacion_inmueble', 'baja', 'perdida',
            'inicio_mantenimiento', 'fin_mantenimiento',
        ],
    'No filtra las operaciones por tipo de artículo o no conserva las operaciones comunes.'
);
esperarMovimientoInvalido(
    static fn() => gestaloTiposOperacionDisponiblesPorTipoArticulo('otro'),
    'Acepta un tipo de artículo desconocido para cargar operaciones.'
);

$recepcion = gestaloValidarFormularioMovimiento([
    'tipoMovimiento' => 'recepcion',
    'idDetalleCompra' => '20',
    'cantidad' => '4',
    'motivo' => '',
]);
comprobarMovimiento($recepcion === [
    'tipoMovimiento' => 'recepcion',
    'motivo' => '',
    'idDetalleCompra' => '20',
    'cantidad' => '4',
], 'No acepta la recepción parcial de una compra.');

$almacen = [
    'estado' => 'en_almacen',
    'idAlmacen' => '3',
    'idInmueble' => null,
    'tipoArticulo' => 'duradero',
];
$traslado = gestaloConstruirTransicionUnidadInventario(
    'traslado',
    $almacen,
    ['tipo' => 'inmueble', 'id' => 6]
);
comprobarMovimiento($traslado === [
    'estadoAnterior' => 'en_almacen',
    'estadoNuevo' => 'en_inmueble',
    'idAlmacenOrigen' => 3,
    'idInmuebleOrigen' => null,
    'idAlmacenDestino' => null,
    'idInmuebleDestino' => 6,
], 'No construye correctamente un traslado a inmueble.');

$asignacion = gestaloConstruirTransicionUnidadInventario(
    'asignacion_inmueble',
    $almacen,
    ['tipo' => 'inmueble', 'id' => 6]
);
comprobarMovimiento($asignacion['estadoNuevo'] === 'en_inmueble'
    && $asignacion['idInmuebleDestino'] === 6,
    'No asigna una unidad de almacén a un inmueble.');

$almacenVinculado = $almacen + ['idInmuebleAlmacen' => '6'];
esperarMovimientoInvalido(
    static fn() => gestaloConstruirTransicionUnidadInventario(
        'traslado', $almacenVinculado, ['tipo' => 'inmueble', 'id' => 6]
    ),
    'Acepta trasladar al inmueble que representa el almacén de origen.'
);
comprobarMovimiento(
    gestaloConstruirTransicionUnidadInventario(
        'traslado', $almacenVinculado, ['tipo' => 'inmueble', 'id' => 7]
    )['idInmuebleDestino'] === 7,
    'Impide trasladar desde un almacén vinculado a otro inmueble.'
);

class ConexionBloqueoMovimientoSimulada extends PDO
{
    public array $consultas = [];
    public int $inmuebleAlmacen = 9;
    public int $almacenHabilitado = 1;
    public ?int $inmuebleEliminado = null;
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new ConsultaBloqueoMovimientoSimulada($this, $query);
    }
}
class ConsultaBloqueoMovimientoSimulada extends PDOStatement
{
    public function __construct(private ConexionBloqueoMovimientoSimulada $pdo, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->pdo->consultas[] = [$this->sql, $params];
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return str_contains($this->sql, 'vw_gestalo_almacenes')
            ? [['idAlmacen' => 3, 'idInmueble' => $this->pdo->inmuebleAlmacen, 'habilitado' => $this->pdo->almacenHabilitado]]
            : array_map(fn(int $id): array => [
                'idInmueble' => $id, 'eliminado' => $this->pdo->inmuebleEliminado === $id ? 1 : 0,
            ], [1, 6, 9]);
    }
}
$conexionBloqueo = new ConexionBloqueoMovimientoSimulada();
gestaloBloquearUbicacionesMovimiento($conexionBloqueo, 4, [
    'unidades' => [
        ['idAlmacen' => 3, 'idInmueble' => null, 'idInmuebleAlmacen' => 9],
        ['idAlmacen' => 3, 'idInmueble' => null, 'idInmuebleAlmacen' => 9],
    ],
    'destino' => ['tipo' => 'inmueble', 'id' => 6],
]);
comprobarMovimiento(count($conexionBloqueo->consultas) === 2
    && $conexionBloqueo->consultas[0][1] === [4, 3, 6, 9]
    && $conexionBloqueo->consultas[1][1] === [4, 6, 9]
    && str_contains($conexionBloqueo->consultas[0][0], 'ORDER BY idAlmacen FOR UPDATE')
    && str_contains($conexionBloqueo->consultas[1][0], 'ORDER BY idInmueble FOR UPDATE'),
    'No bloquea las ubicaciones relacionadas en orden y sin duplicados.');
$conexionBloqueo->consultas = [];
$conexionBloqueo->inmuebleAlmacen = 1;
esperarMovimientoInvalido(
    static fn() => gestaloBloquearUbicacionesMovimiento($conexionBloqueo, 4, [
        'unidades' => [['idAlmacen' => 3, 'idInmueble' => null, 'idInmuebleAlmacen' => 9]],
        'destino' => ['tipo' => 'inmueble', 'id' => 6],
    ]),
    'No detecta un cambio de asociación antes de confirmar el movimiento.'
);
comprobarMovimiento($conexionBloqueo->consultas[1][1] === [4, 1, 6, 9],
    'No bloquea el inmueble nuevo y los inmuebles confirmados.');
$conexionBloqueo->inmuebleAlmacen = 9;
$conexionBloqueo->inmuebleEliminado = 9;
esperarMovimientoInvalido(
    static fn() => gestaloBloquearUbicacionesMovimiento($conexionBloqueo, 4,
        ['idAlmacenDestino' => '3', 'idInmuebleAlmacen' => '9']),
    'No bloquea la recepción cuando el inmueble fue eliminado antes de confirmar.'
);
$conexionBloqueo->inmuebleEliminado = null;
$conexionBloqueo->almacenHabilitado = 0;
esperarMovimientoInvalido(
    static fn() => gestaloBloquearUbicacionesMovimiento($conexionBloqueo, 4,
        ['idAlmacenDestino' => '3', 'idInmuebleAlmacen' => '9']),
    'No bloquea la recepción cuando el almacén fue inhabilitado antes de confirmar.'
);
$conexionBloqueo->inmuebleEliminado = 9;
gestaloBloquearUbicacionesMovimiento($conexionBloqueo, 4, [
    'unidades' => [['idAlmacen' => 3, 'idInmueble' => null, 'idInmuebleAlmacen' => 9]],
    'destino' => ['tipo' => 'inmueble', 'id' => 6],
]);

class ConexionRecepcionSimulada extends PDO
{
    public function __construct(public array $linea) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new ConsultaRecepcionSimulada($this->linea, $query);
    }
}
class ConsultaRecepcionSimulada extends PDOStatement
{
    public function __construct(private array $linea, private string $sql) {}
    public function execute(?array $params = null): bool { return true; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (!str_contains($this->sql, 'vw_gestalo_ubicaciones_inventario')) {
            throw new LogicException('Consulta de recepción inesperada.');
        }
        return $this->linea;
    }
    public function fetchColumn(int $column = 0): mixed { return 0; }
}
$lineaRecepcion = [
    'idCompra' => 2, 'fechaCompra' => '2026-01-01', 'estadoCompra' => 'ordenada',
    'idAlmacenDestino' => 3, 'nombreProveedor' => 'Proveedor', 'idDetalleCompra' => 20,
    'idArticulo' => 8, 'cantidadSolicitada' => 4, 'fechaVencimiento' => null,
    'nombreArticulo' => 'Artículo', 'requiereVencimiento' => 0,
    'nombreAlmacen' => 'Casa (Inmueble)', 'almacenHabilitado' => 1, 'admiteRecepcionCompra' => 1,
    'idInmuebleAlmacen' => 6,
];
$entradaRecepcion = ['tipoMovimiento' => 'recepcion', 'idDetalleCompra' => '20', 'cantidad' => '1'];
$conexionRecepcion = new ConexionRecepcionSimulada($lineaRecepcion);
comprobarMovimiento(
    gestaloPrepararDatosMovimiento($conexionRecepcion, 1, 'Empresa', $entradaRecepcion)['antes']['nombreAlmacen']
        === 'Casa (Inmueble)',
    'No prepara la recepción con la etiqueta de la ubicación.'
);
$conexionRecepcion->linea['admiteRecepcionCompra'] = 0;
esperarMovimientoInvalido(
    static fn() => gestaloPrepararDatosMovimiento($conexionRecepcion, 1, 'Empresa', $entradaRecepcion),
    'Permite recibir en un inmueble eliminado.'
);
$conexionRecepcion->linea['almacenHabilitado'] = 0;
esperarMovimientoInvalido(
    static fn() => gestaloPrepararDatosMovimiento($conexionRecepcion, 1, 'Empresa', $entradaRecepcion),
    'Permite recibir en un almacén deshabilitado.'
);

class ConexionReferenciasCompraSimulada extends PDO
{
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new ConsultaReferenciasCompraSimulada($query);
    }
}
class ConsultaReferenciasCompraSimulada extends PDOStatement
{
    private array $parametros = [];
    public function __construct(private string $sql) {}
    public function execute(?array $params = null): bool { $this->parametros = $params ?? []; return true; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (str_contains($this->sql, 'vw_gestalo_proveedores')) return ['idProveedor' => 1, 'nombreProveedor' => 'Proveedor', 'habilitado' => 1];
        if (str_contains($this->sql, 'vw_gestalo_almacenes')) return ['idAlmacen' => 3, 'idInmueble' => null, 'nombreAlmacen' => 'Depósito', 'habilitado' => 1];
        if (str_contains($this->sql, 'vw_gestalo_ubicaciones_inventario')) return ['admiteRecepcionCompra' => 1, 'etiquetaUbicacion' => 'Depósito (Independiente)'];
        if (str_contains($this->sql, 'vw_gestalo_articulos')) return [
            'idArticulo' => $this->parametros[1], 'idCategoria' => 1, 'nombreArticulo' => 'Artículo',
            'requiereVencimiento' => (int) $this->parametros[1] === 2 ? 1 : 0, 'habilitado' => 1,
        ];
        if (str_contains($this->sql, 'vw_gestalo_categorias')) return [
            'idCategoria' => 1, 'nombreCategoria' => 'Categoría', 'tipoArticulo' => 'consumible', 'habilitado' => 1,
        ];
        throw new LogicException('Consulta de compra inesperada.');
    }
    public function fetchColumn(int $column = 0): mixed { return 0; }
}
$referenciasCompra = [
    'idProveedor' => '1', 'idAlmacenDestino' => '3',
    'lineas' => [
        ['idArticulo' => '1', 'fechaVencimiento' => ''],
        ['idArticulo' => '2', 'fechaVencimiento' => ''],
    ],
];
$conexionCompra = new ConexionReferenciasCompraSimulada();
esperarMovimientoInvalido(
    static fn() => gestaloValidarReferenciasCompra($conexionCompra, 1, $referenciasCompra),
    'Acepta una segunda línea sin su vencimiento requerido.'
);
$referenciasCompra['lineas'][1]['fechaVencimiento'] = '2027-01-01';
comprobarMovimiento(
    gestaloValidarReferenciasCompra($conexionCompra, 1, $referenciasCompra)['etiquetaUbicacion'] === 'Depósito (Independiente)',
    'No valida todas las líneas o no devuelve la etiqueta del destino.'
);

$duraderoInmueble = [
    'estado' => 'en_inmueble',
    'idAlmacen' => null,
    'idInmueble' => '6',
    'tipoArticulo' => 'duradero',
];
$inicio = gestaloConstruirTransicionUnidadInventario('inicio_mantenimiento', $duraderoInmueble);
comprobarMovimiento($inicio['estadoNuevo'] === 'en_mantenimiento'
    && $inicio['idInmuebleDestino'] === 6,
    'El inicio de mantenimiento no conserva la ubicación física.');
$enMantenimiento = $duraderoInmueble;
$enMantenimiento['estado'] = 'en_mantenimiento';
$fin = gestaloConstruirTransicionUnidadInventario('fin_mantenimiento', $enMantenimiento);
comprobarMovimiento($fin['estadoNuevo'] === 'en_inmueble'
    && $fin['idInmuebleDestino'] === 6,
    'El fin de mantenimiento no restaura el estado según la ubicación.');

$consumible = [
    'estado' => 'en_almacen',
    'idAlmacen' => '3',
    'idInmueble' => null,
    'tipoArticulo' => 'consumible',
];
$consumo = gestaloConstruirTransicionUnidadInventario('consumo', $consumible);
comprobarMovimiento($consumo['estadoNuevo'] === 'consumida'
    && $consumo['idAlmacenDestino'] === null
    && $consumo['idInmuebleDestino'] === null,
    'El consumo no marca la unidad como consumida y sin ubicación.');
$baja = gestaloConstruirTransicionUnidadInventario('baja', $almacen);
$perdida = gestaloConstruirTransicionUnidadInventario('perdida', $almacen);
comprobarMovimiento($baja['estadoNuevo'] === 'retirada' && $perdida['estadoNuevo'] === 'perdida',
    'La baja o pérdida no deja la unidad en su estado terminal.');

esperarMovimientoInvalido(
    static fn() => gestaloValidarFormularioMovimiento([
        'tipoMovimiento' => 'traslado', 'idArticulo' => '8',
        'idUnidades' => ['14', '14'], 'destino' => 'almacen:3',
    ]),
    'Acepta unidades duplicadas.'
);
esperarMovimientoInvalido(
    static fn() => gestaloValidarFormularioMovimiento([
        'tipoMovimiento' => 'asignacion_inmueble', 'idArticulo' => '8',
        'idUnidades' => ['14'], 'destino' => 'almacen:3',
    ]),
    'Acepta un almacén como destino de asignación a inmueble.'
);
esperarMovimientoInvalido(
    static fn() => gestaloValidarFormularioMovimiento([
        'tipoMovimiento' => 'recepcion', 'idDetalleCompra' => '20', 'cantidad' => '0',
    ]),
    'Acepta una recepción sin unidades.'
);
esperarMovimientoInvalido(
    static fn() => gestaloConstruirTransicionUnidadInventario('consumo', $almacen),
    'Permite consumir una unidad duradera.'
);
esperarMovimientoInvalido(
    static fn() => gestaloConstruirTransicionUnidadInventario(
        'traslado',
        $almacen,
        ['tipo' => 'almacen', 'id' => 3]
    ),
    'Acepta trasladar una unidad a su misma ubicación.'
);

echo "Validación de movimientos de inventario: correcta.\n";
