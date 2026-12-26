<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Confirmaciones/confirmaciones.php';

class ConsultaDespachoConfirmacionSimulada extends PDOStatement
{
    public function __construct(private PdoDespachoConfirmacionSimulado $pdo, private string $sql) {}
    public function execute(?array $params = null): bool { return true; }
    public function fetchColumn(int $column = 0): mixed
    {
        return str_contains($this->sql, 'vw_gestalo_empresas') && $this->pdo->empresaExiste ? 1 : false;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0): mixed { return false; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return []; }
    public function closeCursor(): bool { return true; }
}

class PdoDespachoConfirmacionSimulado extends PDO
{
    public bool $empresaExiste = true;
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new ConsultaDespachoConfirmacionSimulada($this, $query);
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        return new ConsultaDespachoConfirmacionSimulada($this, $query);
    }
}

function comprobarDespachoConfirmacion(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}

$pdo = new PdoDespachoConfirmacionSimulado();
$_POST = ['nombreCategoria' => 'Limpieza', 'tipoArticulo' => 'consumible'];
$categoria = gestaloDatosConfirmacion($pdo, 'categoria_crear', 1, 'Empresa');
comprobarDespachoConfirmacion($categoria['datos']['nombreCategoria'] === 'Limpieza'
    && $categoria['datos']['tipoArticulo'] === 'consumible'
    && $categoria['detalles'][0]['nuevo'] === 'Empresa',
    'La confirmación de inventario no conserva sus datos.');

$_POST = ['plataformas' => []];
$plataformas = gestaloDatosConfirmacion($pdo, 'plataformas_elegir', 1, 'Empresa');
comprobarDespachoConfirmacion($plataformas['datos']['plataformas'] === []
    && $plataformas['sinCambios'] === true,
    'La confirmación de plataformas no conserva la selección vacía.');

foreach ([
    ['reserva_crear', ['idAlojamiento' => '1'], 'alojamiento'],
    ['reservas_cancelar', ['idEstancia' => '1'], 'cancelar'],
    ['reservas_validar_estancia', ['idEstancia' => '1'], 'reserva no existe'],
    ['reservas_revertir_anulacion', ['idEstancia' => '1', 'estadoDestino' => 'reservada'], 'reserva no existe'],
    ['reservas_checkout', ['idEstancia' => '1'], 'salida'],
    ['reservas_modificar', ['idEstancia' => '1'], 'reserva no existe'],
    ['reservas_confirmar', ['idEstancia' => '1'], 'reserva no existe'],
    ['reservas_anular', ['idEstancia' => '1'], 'reserva no existe'],
    ['personal_restaurar', [], 'restaurar'],
] as [$accion, $entrada, $mensaje]) {
    $_POST = $entrada;
    try {
        gestaloDatosConfirmacion($pdo, $accion, 1, 'Empresa');
        throw new RuntimeException('La acción aceptó datos que debían rechazarse.');
    } catch (DomainException $e) {
        comprobarDespachoConfirmacion(str_contains($e->getMessage(), $mensaje),
            'La acción no llegó a la validación correspondiente.');
    }
}

$pdo->empresaExiste = false;
$_POST = ['nombreCategoria' => 'Limpieza', 'tipoArticulo' => 'consumible'];
try {
    gestaloDatosConfirmacion($pdo, 'categoria_crear', 1, 'Empresa');
    throw new RuntimeException('La acción aceptó una empresa no inicializada.');
} catch (DomainException $e) {
    comprobarDespachoConfirmacion(str_contains($e->getMessage(), 'empresa'),
        'La empresa debe validarse antes de despachar la acción.');
}
echo "Despacho de confirmaciones: correcto. Sin BD.\n";
