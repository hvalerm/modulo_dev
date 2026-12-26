<?php
declare(strict_types=1);

require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Confirmaciones/confirmaciones.php';
require_once __DIR__ . '/../Modulos/GESTALO/Configuracion/util/interacciones.php';

function comprobarReversion(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}

class ConexionSimuladaReversion extends PDO
{
    public bool $transaccion = false;
    public bool $confirmada = false;
    public bool $revertida = false;
    public bool $alojamientoExiste = true;
    public array $conflictos = [];
    public array|false $historial = false;

    public function __construct(public array $reserva) {}
    public function beginTransaction(): bool { return $this->transaccion = true; }
    public function inTransaction(): bool { return $this->transaccion; }
    public function commit(): bool { $this->transaccion = false; return $this->confirmada = true; }
    public function rollBack(): bool { $this->transaccion = false; return $this->revertida = true; }
    public function getAttribute(int $attribute): mixed { return 'mysql'; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new SentenciaSimuladaReversion($this, $query);
    }
}

class SentenciaSimuladaReversion extends PDOStatement
{
    public function __construct(private ConexionSimuladaReversion $conexion, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        if (str_contains($this->sql, 'vw_gestalo_estancias_cambios_estado')) {
            comprobarReversion($params === [7, 10], 'El historial debe filtrarse por empresa y reserva.');
        } elseif (str_starts_with($this->sql, 'UPDATE vw_gestalo_estancias')) {
            comprobarReversion($params === [$params[0], 7, 10], 'La actualización debe preservar empresa y reserva.');
            $this->conexion->reserva['estado'] = $params[0];
        }
        return true;
    }
    public function fetchColumn(int $column = 0): mixed { return 7; }
    public function closeCursor(): bool { return true; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (str_contains($this->sql, 'vw_gestalo_estancias_cambios_estado')) return $this->conexion->historial;
        if (str_contains($this->sql, 'SELECT e.idEstancia')) return $this->conexion->reserva;
        if (str_contains($this->sql, 'SELECT a.idAlojamiento')) return $this->conexion->alojamientoExiste ? ['idAlojamiento' => 5] : false;
        throw new RuntimeException('Consulta inesperada en la simulación.');
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        comprobarReversion(str_contains($this->sql, 'WHERE idEmpresa = ? AND idAlojamiento = ?'), 'Consulta de disponibilidad inesperada.');
        return $this->conexion->conflictos;
    }
}

$base = [
    'idEstancia' => 10, 'idEmpresa' => 7, 'idAlojamiento' => 5, 'idHuespedTitular' => 8,
    'estado' => 'anulada', 'checkIn' => '2025-01-01 15:00:00', 'checkOut' => '2025-01-03 11:00:00',
    'zonaHoraria' => 'America/Lima', 'nombreAlojamiento' => 'Habitación',
    'nombres' => 'Ana', 'apellidos' => 'Prueba',
];
$conexion = new ConexionSimuladaReversion($base);
$conexion->historial = ['idLog' => 51, 'estadoAnterior' => 'en curso', 'estadoNuevo' => 'anulada'];
comprobarReversion(gestaloHistorialAnulacion($conexion, 7, 10) === ['idLog' => '51', 'estado' => 'en curso'],
    'No se recuperó el estado anterior del historial.');
try {
    gestaloDatosReversionReserva($conexion, 7, $base, 'finalizada');
    throw new RuntimeException('Se aceptó un estado distinto del historial.');
} catch (DomainException $e) {
    comprobarReversion(str_contains($e->getMessage(), 'estado anterior'), 'No se informó la discrepancia.');
}

$_SESSION = ['csrf' => 'token-prueba'];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['idEstancia' => '10', 'estadoDestino' => 'en curso'];
$decision = gestaloLeerDecision('reservas_revertir_anulacion', 7, $_SESSION['csrf']);
comprobarReversion(!gestaloConfirmarProcesamiento($decision, $conexion, 'reservas_revertir_anulacion', 7, 'Empresa', null, true)
    && $decision['pendiente'] !== null, 'La reversión debe solicitar revisión.');
ob_start();
gestaloMostrarInteracciones($decision);
$dialogo = ob_get_clean();
comprobarReversion(str_contains($dialogo, 'Revertir anulación') && str_contains($dialogo, 'en curso'),
    'La revisión debe mostrar el estado de destino.');
$_POST = ['empresa' => '7', 'csrf' => $_SESSION['csrf'], 'gestalo_token' => $decision['pendiente']['token'], 'gestalo_decision' => 'aceptar'];
$decision = gestaloLeerDecision('reservas_revertir_anulacion', 7, $_SESSION['csrf']);
comprobarReversion(gestaloConfirmarProcesamiento($decision, $conexion, 'reservas_revertir_anulacion', 7, 'Empresa', null, true),
    'La revisión aceptada no se pudo procesar.');
gestaloRevertirAnulacionReserva($conexion, 7, 10, 'en curso', $decision['antes']);
comprobarReversion($conexion->confirmada && $conexion->reserva['estado'] === 'en curso'
    && $conexion->reserva['checkIn'] === $base['checkIn'] && $conexion->reserva['checkOut'] === $base['checkOut'],
    'No se restauró el estado sin alterar las fechas.');

$conexion = new ConexionSimuladaReversion($base);
comprobarReversion(gestaloHistorialAnulacion($conexion, 7, 10) === null, 'Un historial ausente no debe inventar el estado.');
$antes = gestaloDatosReversionReserva($conexion, 7, $base, 'finalizada');
gestaloRevertirAnulacionReserva($conexion, 7, 10, 'finalizada', $antes);
comprobarReversion($conexion->confirmada && $conexion->reserva['estado'] === 'finalizada',
    'No se restauró el estado elegido sin historial.');

$conexion = new ConexionSimuladaReversion($base);
$conexion->historial = ['idLog' => 51, 'estadoAnterior' => 'finalizada', 'estadoNuevo' => 'anulada'];
$antes = gestaloDatosReversionReserva($conexion, 7, $base, 'finalizada');
gestaloRevertirAnulacionReserva($conexion, 7, 10, 'finalizada', $antes);
comprobarReversion($conexion->confirmada && $conexion->reserva['estado'] === 'finalizada',
    'No se restauró el estado finalizado registrado en el historial.');

$conexion = new ConexionSimuladaReversion($base);
$conexion->historial = ['idLog' => 52, 'estadoAnterior' => 'anulada', 'estadoNuevo' => 'en curso'];
comprobarReversion(gestaloHistorialAnulacion($conexion, 7, 10) === null,
    'No se debe usar una anulación anterior si el último cambio de estado fue otro.');

foreach (['solapamiento', 'eliminado', 'fecha', 'cambio', 'historial'] as $caso) {
    $conexion = new ConexionSimuladaReversion($base);
    $conexion->historial = ['idLog' => 51, 'estadoAnterior' => 'en curso', 'estadoNuevo' => 'anulada'];
    $antes = gestaloDatosReversionReserva($conexion, 7, $base, 'en curso');
    if ($caso === 'solapamiento') $conexion->conflictos = [[
        'idEstancia' => 11, 'estado' => 'reservada', 'previstoCheckIn' => '2025-01-02 12:00:00',
        'previstoCheckOut' => '2025-01-04 12:00:00', 'checkIn' => null, 'checkOut' => null,
    ]];
    if ($caso === 'eliminado') $conexion->alojamientoExiste = false;
    if ($caso === 'fecha') {
        $conexion->reserva['checkOut'] = null;
        $antes['checkOut'] = null;
    }
    if ($caso === 'cambio') $conexion->reserva['checkIn'] = '2025-01-02 15:00:00';
    if ($caso === 'historial') $conexion->historial['idLog'] = 53;
    try {
        gestaloRevertirAnulacionReserva($conexion, 7, 10, 'en curso', $antes);
        throw new RuntimeException("No se rechazó $caso.");
    } catch (DomainException $e) {
        comprobarReversion($conexion->revertida && !$conexion->confirmada && $conexion->reserva['estado'] === 'anulada',
            "La condición $caso debe rechazar y revertir la operación.");
    }
}

$fuente = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Configuracion/Reservas/Revertir/revertir.php');
comprobarReversion($fuente !== false && preg_match('/<!DOCTYPE html>[\s\S]*$/', $fuente, $plantilla) === 1,
    'No se pudo leer la presentación de reversión.');
foreach ([null, ['idLog' => '51', 'estado' => 'en curso']] as $historial) {
    $reserva = $base;
    $idEmpresa = 7;
    $id = 10;
    $nombreEmpresa = 'Empresa';
    $csrf = 'token-prueba';
    $parametrosRegreso = ['empresa' => 7, 'embed' => '1', 'estado' => 'anulada'];
    $confirmacion = ['pendiente' => null];
    $error = '';
    $destino = '';
    $h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    ob_start();
    eval('?>' . $plantilla[0]);
    $html = ob_get_clean();
    comprobarReversion(str_contains($html, 'Check-in') && str_contains($html, 'Check-out'),
        'La pantalla debe mostrar las fechas de la reserva.');
    comprobarReversion($historial === null ? str_contains($html, 'name="estadoDestino" required')
        : str_contains($html, 'name="estadoDestino" value="en curso"'),
        'La pantalla no presenta el estado anterior o la selección manual.');
}

$interfaces = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Nucleo/util/interfaces.sql');
$instalacion = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Nucleo/util/Migraciones/Reservas/instalar_vista_cambios_estado_reservas.sql');
$patronVista = '/CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_estancias_cambios_estado AS[\s\S]*?;/';
comprobarReversion($interfaces !== false && $instalacion !== false
    && preg_match($patronVista, $interfaces, $vistaInterfaces) === 1
    && preg_match($patronVista, $instalacion, $vistaInstalacion) === 1
    && $vistaInterfaces[0] === $vistaInstalacion[0], 'La instalación y las interfaces deben definir la misma vista.');

echo "Reversión de anulaciones: flujo simulado y presentación correctos.\n";
