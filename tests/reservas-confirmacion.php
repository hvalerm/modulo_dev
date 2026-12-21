<?php
declare(strict_types=1);

require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/confirmaciones.php';

function comprobarConfirmacion(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}

class ConexionSimuladaReserva extends PDO
{
    public bool $transaccion = false;
    public bool $confirmada = false;
    public bool $revertida = false;
    public array $conflictos = [];

    public function __construct(public array $reserva) {}
    public function beginTransaction(): bool { return $this->transaccion = true; }
    public function inTransaction(): bool { return $this->transaccion; }
    public function commit(): bool { $this->transaccion = false; return $this->confirmada = true; }
    public function rollBack(): bool { $this->transaccion = false; return $this->revertida = true; }
    public function getAttribute(int $attribute): mixed { return 'mysql'; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new SentenciaSimuladaReserva($this, $query);
    }
}

class SentenciaSimuladaReserva extends PDOStatement
{
    public function __construct(private ConexionSimuladaReserva $conexion, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        if (str_starts_with($this->sql, 'UPDATE vw_gestalo_estancias')) {
            comprobarConfirmacion(
                preg_match('/SET\s+checkIn\s*=\s*previstoCheckIn,\s*checkOut\s*=\s*previstoCheckOut,\s*estado\s*=\s*\?/i', $this->sql) === 1,
                'La confirmación debe conservar las fechas previstas como entrada y salida.'
            );
            comprobarConfirmacion($params === ['en curso', 1, 10], 'La actualización debe conservar empresa y reserva.');
            $this->conexion->reserva['checkIn'] = $this->conexion->reserva['previstoCheckIn'];
            $this->conexion->reserva['checkOut'] = $this->conexion->reserva['previstoCheckOut'];
            $this->conexion->reserva['estado'] = $params[0];
        }
        return true;
    }
    public function fetchColumn(int $column = 0): mixed { return 1; }
    public function closeCursor(): bool { return true; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        comprobarConfirmacion(str_contains($this->sql, 'SELECT e.idEstancia'), 'Consulta inesperada en la simulación.');
        return $this->conexion->reserva;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        comprobarConfirmacion(str_contains($this->sql, 'WHERE idEmpresa = ? AND idAlojamiento = ?'), 'Consulta de disponibilidad inesperada.');
        return $this->conexion->conflictos;
    }
}

$base = [
    'idEstancia' => 10, 'idEmpresa' => 1, 'idAlojamiento' => 5, 'idHuespedTitular' => 7,
    'estado' => 'reservada', 'previstoCheckIn' => '2099-01-01 15:00:00',
    'previstoCheckOut' => '2099-01-03 11:00:00', 'checkIn' => null, 'checkOut' => null,
    'zonaHoraria' => 'America/Lima', 'nombreAlojamiento' => 'Habitación',
    'nombres' => 'Ana', 'apellidos' => 'Prueba',
];

foreach ([
    ['2001-01-01 15:00:00', '2001-01-03 11:00:00'],
    ['2099-01-01 15:00:00', '2099-01-03 11:00:00'],
] as [$entrada, $salida]) {
    $reserva = array_replace($base, ['previstoCheckIn' => $entrada, 'previstoCheckOut' => $salida]);
    comprobarConfirmacion(gestaloReservaConfirmable($reserva)
        && gestaloAccionesListadoReserva($reserva)['confirmar'], 'La fecha no debe impedir confirmar.');
    $conexion = new ConexionSimuladaReserva($reserva);
    $_POST = ['idEstancia' => '10'];
    $revision = gestaloDatosConfirmacion($conexion, 'reservas_confirmar', 1, 'Empresa');
    gestaloConfirmarReserva($conexion, 1, 10, $revision['antes']);
    comprobarConfirmacion($conexion->confirmada && !$conexion->transaccion
        && $conexion->reserva['estado'] === 'en curso'
        && $conexion->reserva['checkIn'] === $entrada && $conexion->reserva['checkOut'] === $salida,
        'La confirmación debe mantener el comportamiento de fechas y estado.');
}

foreach ([
    ['estado' => 'en curso'],
    ['previstoCheckIn' => null],
    ['previstoCheckOut' => 'fecha inválida'],
    ['previstoCheckOut' => '2099-01-01 15:00:00'],
] as $cambio) {
    comprobarConfirmacion(!gestaloReservaConfirmable(array_replace($base, $cambio)),
        'No se debe ofrecer confirmación con estado o fechas inválidas.');
}

$conexion = new ConexionSimuladaReserva($base);
$conexion->conflictos = [[
    'idEstancia' => 11, 'estado' => 'reservada',
    'previstoCheckIn' => '2099-01-02 12:00:00', 'previstoCheckOut' => '2099-01-04 12:00:00',
    'checkIn' => null, 'checkOut' => null,
]];
try {
    gestaloConfirmarReserva($conexion, 1, 10);
    throw new RuntimeException('No se rechazó una reserva solapada.');
} catch (DomainException $e) {
    comprobarConfirmacion($conexion->revertida && !$conexion->confirmada && $conexion->reserva['estado'] === 'reservada',
        'Un solapamiento debe rechazar y revertir la confirmación.');
}

$conexion = new ConexionSimuladaReserva($base);
$_POST = ['idEstancia' => '10'];
$revision = gestaloDatosConfirmacion($conexion, 'reservas_confirmar', 1, 'Empresa');
$conexion->reserva['previstoCheckIn'] = '2099-01-02 15:00:00';
try {
    gestaloConfirmarReserva($conexion, 1, 10, $revision['antes']);
    throw new RuntimeException('No se detectó una modificación posterior a la revisión.');
} catch (DomainException $e) {
    comprobarConfirmacion($conexion->revertida && !$conexion->confirmada,
        'La reserva modificada debe rechazar y revertir la confirmación.');
}

echo "Confirmación de reservas: reglas y flujo simulados correctos.\n";
