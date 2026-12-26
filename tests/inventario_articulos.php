<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Inventario/inventario.php';
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Confirmaciones/confirmaciones.php';

function comprobarArticulo(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

$datos = gestaloValidarDatosArticulo(1, 7, '  Detergente  ', '  Uso general  ', '1');
comprobarArticulo($datos === [
    'idCategoria' => '7',
    'nombreArticulo' => 'Detergente',
    'descripcion' => 'Uso general',
    'requiereVencimiento' => '1',
], 'No valida ni normaliza los datos del artículo.');
comprobarArticulo(
    gestaloValidarDatosArticulo(1, 7, str_repeat('á', 150), str_repeat('ñ', 1000), '0')['descripcion'] === str_repeat('ñ', 1000),
    'No acepta los máximos de longitud definidos para el artículo.'
);

foreach ([
    [0, 7, 'Artículo', '', '0'],
    [1, 0, 'Artículo', '', '0'],
    [1, 7, '', '', '0'],
    [1, 7, str_repeat('á', 151), '', '0'],
    [1, 7, 'Artículo', str_repeat('ñ', 1001), '0'],
    [1, 7, 'Artículo', '', '2'],
] as [$empresa, $idCategoria, $nombre, $descripcion, $requiereVencimiento]) {
    try {
        gestaloValidarDatosArticulo($empresa, $idCategoria, $nombre, $descripcion, $requiereVencimiento);
        throw new RuntimeException('Acepta datos de artículo no válidos.');
    } catch (InvalidArgumentException $e) {
    }
}

$categoriasSugeridas = gestaloCatalogoCategoriasSugeridas();
$catalogo = gestaloCatalogoArticulosSugeridos();
comprobarArticulo(
    array_keys($categoriasSugeridas) === array_keys($catalogo),
    'Cada categoría sugerida debe tener su propia lista de artículos.'
);
$nombres = [];
foreach ($catalogo as $articulos) {
    comprobarArticulo(count($articulos) >= 15, 'Faltan artículos comunes en una categoría sugerida.');
    foreach ($articulos as $nombre) {
        $normalizado = mb_strtolower(trim($nombre), 'UTF-8');
        comprobarArticulo(!isset($nombres[$normalizado]), 'El catálogo repite un artículo entre categorías.');
        $nombres[$normalizado] = true;
    }
}

$pdoSimulado = new class extends PDO {
    public array $filas = [];
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new class($this->filas) extends PDOStatement {
            public function __construct(private array $filas) {}
            public function execute(?array $params = null): bool { return true; }
            public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->filas; }
        };
    }
};
$pdoSimulado->filas = [
    ['categoria' => 'limpieza', 'articulo' => '00', 'nombreArticulo' => 'Detergente para ropa',
        'idCategoria' => 10, 'nombreCategoria' => 'Productos de limpieza'],
    ['categoria' => 'textiles', 'articulo' => '00', 'nombreArticulo' => 'Sábana ajustable',
        'idCategoria' => 20, 'nombreCategoria' => 'Textiles del hogar'],
];
$preparados = gestaloPrepararArticulosSugeridos($pdoSimulado, 1, ['textiles:00:20', 'limpieza:00:10']);
comprobarArticulo(
    $preparados['claves'] === ['limpieza:00:10', 'textiles:00:20']
        && $preparados['articulos']['limpieza:00:10']['nombreArticulo'] === 'Detergente para ropa',
    'La selección sugerida no conserva sus categorías y artículos.'
);
foreach ([[], ['limpieza:00:10', 'limpieza:00:10'], ['invalida'], [['limpieza:00:10']]] as $seleccion) {
    try {
        gestaloPrepararArticulosSugeridos($pdoSimulado, 1, $seleccion);
        throw new RuntimeException('Acepta una selección sugerida no válida.');
    } catch (InvalidArgumentException $e) {
    }
}
try {
    gestaloPrepararArticulosSugeridos($pdoSimulado, 1, ['limpieza:00:99']);
    throw new RuntimeException('Acepta un artículo que ya no está disponible.');
} catch (DomainException $e) {
}
$pdoSimulado->filas = [];
comprobarArticulo(gestaloListarArticulosSugeridos($pdoSimulado, 1) === [], 'No oculta el catálogo sin sugerencias.');
$pdoSimulado->filas = [
    ['categoria' => 'textiles', 'articulo' => '00', 'nombreArticulo' => 'Sábana ajustable',
        'idCategoria' => 20, 'nombreCategoria' => 'Textiles del hogar'],
];
comprobarArticulo(
    isset(gestaloListarArticulosSugeridos($pdoSimulado, 1)['textiles:00:20']),
    'No muestra las sugerencias de una categoría disponible.'
);

$pdoNombres = new class extends PDO {
    public bool $existe = true;
    public string $consulta = '';
    public array $parametros = [];
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->consulta = $query;
        return new class($this) extends PDOStatement {
            public function __construct(private object $pdo) {}
            public function execute(?array $params = null): bool { $this->pdo->parametros = $params ?? []; return true; }
            public function fetchColumn(int $column = 0): mixed { return $this->pdo->existe ? '42' : false; }
        };
    }
};
try {
    gestaloComprobarNombreArticulo($pdoNombres, 1, 7, 'Detergente');
    throw new RuntimeException('Acepta un nombre repetido en la misma categoría.');
} catch (DomainException $e) {
}
comprobarArticulo(
    $pdoNombres->parametros === [1, 7, 'Detergente']
        && !str_contains($pdoNombres->consulta, 'habilitado'),
    'La comprobación de duplicados debe incluir artículos inhabilitados y limitarse a empresa y categoría.'
);
$pdoNombres->existe = false;
gestaloComprobarNombreArticulo($pdoNombres, 1, 7, 'Detergente', 42);
comprobarArticulo(
    $pdoNombres->parametros === [1, 7, 'Detergente', 42] && str_contains($pdoNombres->consulta, 'idArticulo <> ?'),
    'La comprobación al actualizar debe excluir el artículo actual.'
);

$pdoTransaccion = new class extends PDO {
    public array $filas = [];
    public int $inserciones = 0;
    public int $fallarEn = 0;
    public bool $activa = false;
    public bool $confirmada = false;
    public bool $revertida = false;
    public function __construct() {}
    public function beginTransaction(): bool { $this->activa = true; return true; }
    public function inTransaction(): bool { return $this->activa; }
    public function commit(): bool { $this->activa = false; $this->confirmada = true; return true; }
    public function rollBack(): bool { $this->activa = false; $this->revertida = true; return true; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new class($this, str_starts_with($query, 'INSERT')) extends PDOStatement {
            private int $afectadas = 1;
            public function __construct(private object $pdo, private bool $insercion) {}
            public function execute(?array $params = null): bool
            {
                if ($this->insercion && ++$this->pdo->inserciones === $this->pdo->fallarEn) {
                    $this->afectadas = 0;
                }
                return true;
            }
            public function fetchColumn(int $column = 0): mixed { return 1; }
            public function closeCursor(): bool { return true; }
            public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->pdo->filas; }
            public function rowCount(): int { return $this->afectadas; }
        };
    }
};
$pdoTransaccion->filas = [
    ['categoria' => 'limpieza', 'articulo' => '00', 'nombreArticulo' => 'Detergente para ropa',
        'idCategoria' => 10, 'nombreCategoria' => 'Productos de limpieza'],
    ['categoria' => 'textiles', 'articulo' => '00', 'nombreArticulo' => 'Sábana ajustable',
        'idCategoria' => 20, 'nombreCategoria' => 'Textiles del hogar'],
];
$_POST = ['articulosSugeridos' => $preparados['claves']];
$confirmacion = gestaloDatosConfirmacion($pdoTransaccion, 'articulo_crear_sugeridos', 1, 'Empresa de prueba');
comprobarArticulo(
    $confirmacion['datos']['articulosSugeridos'] === $preparados['claves']
        && $confirmacion['antes'] === $preparados['articulos']
        && count($confirmacion['detalles']) === 3,
    'La confirmación debe conservar los artículos y mostrar su categoría.'
);
$pdoTransaccion->fallarEn = 2;
try {
    gestaloCrearArticulosSugeridos($pdoTransaccion, 1, $preparados['claves'], $preparados['articulos']);
    throw new RuntimeException('No detecta un fallo al crear artículos sugeridos.');
} catch (RuntimeException $e) {
    comprobarArticulo($pdoTransaccion->revertida && !$pdoTransaccion->confirmada, 'No revierte la selección completa ante un fallo.');
}
$pdoTransaccion->inserciones = 0;
$pdoTransaccion->fallarEn = 0;
$pdoTransaccion->revertida = false;
comprobarArticulo(
    gestaloCrearArticulosSugeridos($pdoTransaccion, 1, $preparados['claves'], $preparados['articulos']) === 2
        && $pdoTransaccion->confirmada,
    'No confirma la creación completa de la selección.'
);
$pdoTransaccion->confirmada = false;
$pdoTransaccion->filas = [];
try {
    gestaloCrearArticulosSugeridos($pdoTransaccion, 1, $preparados['claves'], $preparados['articulos']);
    throw new RuntimeException('Acepta una selección que dejó de estar disponible.');
} catch (DomainException $e) {
    comprobarArticulo($pdoTransaccion->revertida && !$pdoTransaccion->confirmada, 'No revierte una selección desactualizada.');
}

echo "Validación de artículos de inventario: correcta.\n";
