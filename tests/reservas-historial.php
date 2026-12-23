<?php
declare(strict_types=1);

require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/consultas.php';

function comprobarHistorial(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}

class ConexionHistorialSimulada extends PDO
{
    public bool $transaccion = false;
    public bool $guardada = false;
    public array $actualizacion = [];
    public function __construct(public array $reserva) {}
    public function beginTransaction(): bool { return $this->transaccion = true; }
    public function inTransaction(): bool { return $this->transaccion; }
    public function commit(): bool { $this->transaccion = false; return $this->guardada = true; }
    public function rollBack(): bool { $this->transaccion = false; return true; }
    public function getAttribute(int $attribute): mixed { return 'mysql'; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new SentenciaHistorialSimulada($this, $query);
    }
}

class SentenciaHistorialSimulada extends PDOStatement
{
    public function __construct(private ConexionHistorialSimulada $conexion, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        if (str_starts_with($this->sql, 'UPDATE vw_gestalo_estancias')) {
            comprobarHistorial(!str_contains($this->sql, 'estado') && !str_contains($this->sql, 'Cancelacion'),
                'Modificar fechas no debe cambiar el estado ni el cargo de cancelación.');
            $this->conexion->actualizacion = $params ?? [];
        }
        return true;
    }
    public function fetchColumn(int $column = 0): mixed { return 1; }
    public function closeCursor(): bool { return true; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        comprobarHistorial(str_contains($this->sql, 'SELECT e.idEstancia'), 'Consulta inesperada.');
        return $this->conexion->reserva;
    }
}

foreach (['anulada', 'cancelada'] as $estado) {
    $reserva = [
        'idEstancia' => 10, 'idEmpresa' => 7, 'idAlojamiento' => 5, 'estado' => $estado,
        'previstoCheckIn' => '2025-01-01 15:00:00', 'previstoCheckOut' => '2025-01-03 15:00:00',
        'checkIn' => null, 'checkOut' => null, 'precioNoche' => null, 'totalReserva' => null,
    ];
    $conexion = new ConexionHistorialSimulada($reserva);
    $datos = [
        'previstoCheckIn' => $reserva['previstoCheckIn'], 'previstoCheckOut' => $reserva['previstoCheckOut'],
        'checkIn' => '2025-01-01 15:00:00', 'checkOut' => '2025-01-02 15:00:00',
    ];
    gestaloModificarReserva($conexion, 7, 10, $datos);
    comprobarHistorial($conexion->guardada && $conexion->actualizacion === [
        $datos['previstoCheckIn'], $datos['previstoCheckOut'], $datos['checkIn'], $datos['checkOut'],
        null, null, 7, 10,
    ], 'Debe guardar las fechas de la reserva seleccionada sin cambiar otros datos.');
}

$cancelada = [
    'estado' => 'cancelada', 'monedaReserva' => 'PEN', 'totalReserva' => '100.00',
    'modalidadCancelacion' => 'porcentaje', 'valorCancelacion' => '20.00',
    'montoCancelacion' => '20.00', 'estadoCobroCancelacion' => 'cobrado',
];
gestaloValidarCargoCancelacionConTotal($cancelada, '100.01');
foreach ([
    [$cancelada, '200.00'],
    [array_replace($cancelada, ['modalidadCancelacion' => 'total', 'valorCancelacion' => null, 'montoCancelacion' => '100.00']), '200.00'],
    [array_replace($cancelada, ['modalidadCancelacion' => 'monto', 'valorCancelacion' => '80.00', 'montoCancelacion' => '80.00']), '50.00'],
] as [$reserva, $total]) {
    try {
        gestaloValidarCargoCancelacionConTotal($reserva, $total);
        throw new RuntimeException('No se detectó un total incompatible con el cargo registrado.');
    } catch (DomainException $e) {
        comprobarHistorial(str_contains($e->getMessage(), 'conservar el cargo'),
            'El conflicto con el cargo debe explicarse al usuario.');
    }
}
gestaloValidarCargoCancelacionConTotal(
    array_replace($cancelada, ['modalidadCancelacion' => 'monto', 'valorCancelacion' => '80.00', 'montoCancelacion' => '80.00']),
    '200.00'
);

echo "Historial: edición de fechas en reservas cerradas correcta.\n";
