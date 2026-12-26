<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Inventario/inventario.php';
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Confirmaciones/confirmaciones.php';

function comprobarAlmacen(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

$datos = gestaloValidarDatosAlmacen(1, '  Depósito principal  ', '  Calle Central  ');
comprobarAlmacen(
    $datos === ['nombreAlmacen' => 'Depósito principal', 'direccion' => 'Calle Central'],
    'No valida ni normaliza los datos del almacén.'
);
comprobarAlmacen(
    gestaloValidarDatosAlmacen(1, str_repeat('á', 100), str_repeat('ñ', 255))['direccion'] === str_repeat('ñ', 255),
    'No acepta las longitudes máximas definidas para el almacén.'
);
comprobarAlmacen(
    gestaloValidarDatosAlmacen(1, 'Almacén sin dirección', '')['direccion'] === '',
    'No acepta una dirección opcional vacía.'
);

foreach ([
    [0, 'Almacén', 'Calle'],
    [1, '', 'Calle'],
    [1, str_repeat('á', 101), 'Calle'],
    [1, 'Almacén', str_repeat('ñ', 256)],
] as [$empresa, $nombre, $direccion]) {
    try {
        gestaloValidarDatosAlmacen($empresa, $nombre, $direccion);
        throw new RuntimeException('Acepta datos de almacén no válidos.');
    } catch (InvalidArgumentException $e) {
    }
}

class ConexionVinculoAlmacenSimulada extends PDO
{
    public ?array $inmueble = [
        'idInmueble' => 6, 'nombreInmueble' => 'Casa', 'direccionInmueble' => 'Calle 1', 'eliminado' => 0,
    ];
    public int|false $existente = false;
    public int $referencias = 0;
    public bool $transaccion = false;
    public array $inserciones = [];
    public array $almacen = ['idAlmacen' => 2, 'idInmueble' => null, 'nombreAlmacen' => 'Depósito',
        'direccion' => '', 'habilitado' => 1];
    public function __construct() {}
    public function getAttribute(int $attribute): mixed { return 'mysql'; }
    public function beginTransaction(): bool { $this->transaccion = true; return true; }
    public function inTransaction(): bool { return $this->transaccion; }
    public function commit(): bool { $this->transaccion = false; return true; }
    public function rollBack(): bool { $this->transaccion = false; return true; }
    public function lastInsertId(?string $name = null): string|false { return '9'; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new ConsultaVinculoAlmacenSimulada($this, $query);
    }
}
class ConsultaVinculoAlmacenSimulada extends PDOStatement
{
    public function __construct(private ConexionVinculoAlmacenSimulada $pdo, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        if (str_contains($this->sql, 'INSERT INTO vw_gestalo_almacenes')) {
            $this->pdo->inserciones[] = $params;
        }
        return true;
    }
    public function closeCursor(): bool { return true; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (str_contains($this->sql, 'vw_gestalo_inmuebles')) return $this->pdo->inmueble ?? false;
        if (str_contains($this->sql, 'vw_gestalo_almacenes')) return $this->pdo->almacen;
        throw new LogicException('Consulta inesperada.');
    }
    public function fetchColumn(int $column = 0): mixed
    {
        if (str_contains($this->sql, 'SELECT EXISTS')) return $this->pdo->referencias;
        if (str_contains($this->sql, 'vw_gestalo_empresas')
            || str_contains($this->sql, 'vw_gestalo_configuracion_empresa')
            || str_contains($this->sql, 'sp_gestalo_bloquear_empresa')) return 1;
        if (str_contains($this->sql, 'vw_gestalo_almacenes')) return $this->pdo->existente;
        throw new LogicException('Consulta inesperada.');
    }
}
$conexion = new ConexionVinculoAlmacenSimulada();
$vinculo = gestaloPrepararVinculoAlmacen($conexion, 1, '6');
comprobarAlmacen($vinculo === [
    'idInmueble' => '6', 'nombreInmueble' => 'Casa', 'direccionInmueble' => 'Calle 1',
],
    'No prepara el inmueble asociado con su nombre vigente.');
$sinVinculo = ['idAlmacen' => '2', 'idInmueble' => null];
$conexion->referencias = 1;
gestaloValidarCambioVinculoAlmacen($conexion, 1, $sinVinculo, $vinculo);
$actual = ['idAlmacen' => '2', 'idInmueble' => '6'];
try {
    gestaloValidarCambioVinculoAlmacen($conexion, 1, $actual, null);
    throw new RuntimeException('Permite desvincular un almacén con historial.');
} catch (DomainException $e) {
}
$conexion->existente = 3;
try {
    gestaloPrepararVinculoAlmacen($conexion, 1, '6', $actual);
    throw new RuntimeException('Permite asociar dos almacenes al mismo inmueble.');
} catch (DomainException $e) {
}
$conexion->existente = 2;
$conexion->inmueble['eliminado'] = 1;
comprobarAlmacen(gestaloPrepararVinculoAlmacen($conexion, 1, '6', $actual) === $vinculo,
    'No conserva el vínculo existente de un inmueble eliminado.');
try {
    gestaloPrepararVinculoAlmacen($conexion, 1, '6', $sinVinculo);
    throw new RuntimeException('Permite crear un vínculo nuevo con un inmueble eliminado.');
} catch (DomainException $e) {
}
$conexion->existente = false;
$conexion->inmueble['eliminado'] = 0;
$_POST = ['esInmueble' => '1', 'nombreAlmacen' => 'Alterado', 'direccion' => 'Alterada', 'idInmueble' => '6'];
$confirmacion = gestaloDatosConfirmacion($conexion, 'almacen_crear', 1, 'Empresa');
comprobarAlmacen($confirmacion['datos'] === [
    'nombreAlmacen' => 'Casa', 'direccion' => 'Calle 1', 'idInmueble' => '6', 'esInmueble' => '1',
], 'No prepara la creación con los datos del inmueble seleccionado.');
$_POST = $confirmacion['datos'];
comprobarAlmacen(
    gestaloDatosConfirmacion($conexion, 'almacen_crear', 1, 'Empresa')['datos'] === $confirmacion['datos'],
    'No conserva el tipo de ubicación al procesar la confirmación.'
);
$_POST = ['nombreAlmacen' => 'Depósito', 'direccion' => 'Calle 2', 'idInmueble' => '6'];
$independiente = gestaloDatosConfirmacion($conexion, 'almacen_crear', 1, 'Empresa');
comprobarAlmacen($independiente['datos'] === [
    'nombreAlmacen' => 'Depósito', 'direccion' => 'Calle 2', 'idInmueble' => null,
], 'Un inmueble residual no debe vincular un almacén independiente.');
$_POST = $independiente['datos'];
comprobarAlmacen(
    gestaloDatosConfirmacion($conexion, 'almacen_crear', 1, 'Empresa')['datos'] === $independiente['datos'],
    'No conserva la ubicación independiente al procesar la confirmación.'
);
foreach ([
    ['esInmueble' => '1', 'idInmueble' => '6'],
    ['nombreAlmacen' => 'Depósito', 'direccion' => 'Calle 2'],
] as $entrada) {
    $_SESSION = ['csrf' => 'csrf-prueba'];
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = $entrada + ['csrf' => 'csrf-prueba'];
    $estado = gestaloLeerDecision('almacen_crear', 1, 'csrf-prueba');
    comprobarAlmacen(
        !gestaloConfirmarProcesamiento($estado, $conexion, 'almacen_crear', 1, 'Empresa')
        && $estado['pendiente'] !== null,
        'La creación debe preparar una confirmación.'
    );
    $_POST = [
        'csrf' => 'csrf-prueba', 'empresa' => '1',
        'gestalo_token' => $estado['pendiente']['token'], 'gestalo_decision' => 'aceptar',
    ];
    $estado = gestaloLeerDecision('almacen_crear', 1, 'csrf-prueba');
    comprobarAlmacen(
        gestaloConfirmarProcesamiento($estado, $conexion, 'almacen_crear', 1, 'Empresa'),
        'La confirmación debe conservar los datos de ubicación.'
    );
}
$_POST = ['esInmueble' => '1', 'idInmueble' => ''];
try {
    gestaloDatosConfirmacion($conexion, 'almacen_crear', 1, 'Empresa');
    throw new RuntimeException('Permite crear un almacén inmueble sin seleccionar inmueble.');
} catch (InvalidArgumentException $e) {
}
$conexion->existente = false;
$conexion->inmueble['direccionInmueble'] = 'Dirección nueva';
try {
    gestaloCrearAlmacen($conexion, 1, 'Casa', 'Calle 1', 6);
    throw new RuntimeException('Acepta una dirección del inmueble cambiada después de confirmar.');
} catch (DomainException $e) {
}
comprobarAlmacen(!$conexion->transaccion && $conexion->inserciones === [],
    'Un cambio del inmueble no debe crear el almacén.');
gestaloCrearAlmacen($conexion, 1, 'Casa', 'Dirección nueva', 6);
comprobarAlmacen($conexion->inserciones === [[1, 'Casa', 'Dirección nueva', 6]],
    'No guarda la dirección del inmueble seleccionado.');
$conexion->inmueble['direccionInmueble'] = 'Calle 1';
$_POST = ['nombreAlmacen' => '', 'direccion' => '', 'idInmueble' => '6'];
$_POST['idAlmacen'] = '2';
$confirmacion = gestaloDatosConfirmacion($conexion, 'almacen_actualizar', 1, 'Empresa');
comprobarAlmacen($confirmacion['datos']['idInmueble'] === '6'
    && $confirmacion['antes']['idInmueble'] === null && !$confirmacion['sinCambios'],
    'No prepara la primera asociación de un almacén independiente.');

$migracion = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Nucleo/util/Migraciones/Inventario/actualizar_almacenes_inmuebles.sql');
comprobarAlmacen(
    $migracion !== false
    && preg_match('/ALTER\s+EVENT\s+ev_gestalo_purgar_logs\b(.*?)END\$\$/is', $migracion, $evento) === 1
    && preg_match('/DELETE\s+FROM\s+logs_gestalo\s+WHERE\s+fecha\s*<\s*UTC_TIMESTAMP\s*\(\s*6\s*\)\s*-\s*INTERVAL\s+6\s+MONTH\s*;/i', $evento[1]) === 1,
    'La migración debe conservar la purga de registros con su periodo original.'
);
foreach ([$migracion, file_get_contents(__DIR__ . '/../Modulos/GESTALO/Nucleo/util/interfaces.sql')] as $sqlUbicaciones) {
    comprobarAlmacen(
        $sqlUbicaciones !== false
        && str_contains($sqlUbicaciones, "CONCAT(nombreAlmacen, ' (Independiente)') AS etiquetaUbicacion")
        && substr_count($sqlUbicaciones, "THEN ' (Inmueble)' ELSE ' (Independiente)' END") === 2,
        'Las vistas deben etiquetar de forma coherente las ubicaciones independientes y los inmuebles.'
    );
}

echo "Validación de almacenes de inventario: correcta.\n";
