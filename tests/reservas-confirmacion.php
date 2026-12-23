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
    public array $versiones = [];
    public array $noches = [];
    public array $cargos = [];
    public array $cargosNoches = [];
    public array $cerradas = [];

    public function __construct(public array $reserva) {}
    public function beginTransaction(): bool { return $this->transaccion = true; }
    public function inTransaction(): bool { return $this->transaccion; }
    public function commit(): bool { $this->transaccion = false; return $this->confirmada = true; }
    public function rollBack(): bool { $this->transaccion = false; return $this->revertida = true; }
    public function getAttribute(int $attribute): mixed { return 'mysql'; }
    public function exec(string $statement): int|false { return 0; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new SentenciaSimuladaReserva($this, $query);
    }

    public function ejecutar(string $sql, ?array $params): array
    {
        if (preg_match('/\AINSERT INTO vw_gestalo_cobro_versiones\s/', $sql)) {
            $this->versiones[$params[2]] = [
                'idEmpresa' => $params[0], 'idEstancia' => $params[1], 'version' => $params[2],
                'clase' => $params[3], 'estado' => $params[4], 'detalleCompleto' => $params[5],
                'idAlojamiento' => $params[6], 'nombreAlojamiento' => $params[7],
                'zonaHoraria' => $params[8], 'previstoCheckIn' => $params[9],
                'previstoCheckOut' => $params[10], 'checkIn' => $params[11], 'checkOut' => $params[12],
                'moneda' => $params[13], 'precioReservado' => $params[14], 'totalReservado' => $params[15],
                'baseCobro' => $params[16], 'tarifaNochesNuevas' => $params[17],
            ];
        } elseif (preg_match('/\AINSERT INTO vw_gestalo_cobro_noches\s/', $sql)) {
            $this->noches[$params[2]][$params[3]] = [
                'numeroNoche' => $params[3], 'fecha' => $params[4], 'zonaHoraria' => $params[5],
                'decisionZona' => $params[6], 'precioBase' => $params[7], 'cobrarBase' => $params[8],
                'versionOrigen' => $params[9], 'numeroNocheOrigen' => $params[10],
            ];
        } elseif (preg_match('/\AINSERT INTO vw_gestalo_cobro_cargos\s/', $sql)) {
            $this->cargos[$params[2]][$params[3]] = [
                'numeroCargo' => $params[3], 'idCargoExtraOriginal' => $params[4],
                'descripcion' => $params[5], 'importeNoche' => $params[6],
            ];
        } elseif (preg_match('/\AINSERT INTO vw_gestalo_cobro_cargos_noches\s/', $sql)) {
            $this->cargosNoches[$params[2]][$params[3]][$params[4]] = [
                'numeroCargo' => $params[3], 'numeroNoche' => $params[4], 'cobrar' => $params[5],
            ];
        } elseif (str_starts_with($sql, 'INSERT INTO vw_gestalo_cobro_versiones_cerradas ')) {
            $this->cerradas[$params[2]] = true;
        } elseif (str_starts_with($sql, 'UPDATE vw_gestalo_estancias SET checkIn = ?')) {
            comprobarConfirmacion(
                is_string($params[0] ?? null) && is_string($params[1] ?? null)
                    && ($params[2] ?? null) === 'en curso'
                    && ($params[3] ?? null) === 1 && ($params[4] ?? null) === 10,
                'La actualización debe guardar las fechas y estado confirmados.'
            );
            $this->reserva['checkIn'] = $params[0];
            $this->reserva['checkOut'] = $params[1];
            $this->reserva['estado'] = $params[2];
        }
        return match (true) {
            str_starts_with($sql, 'CALL sp_gestalo_bloquear_empresa') => [['existe' => 1]],
            str_starts_with($sql, 'SELECT idEmpresa FROM vw_gestalo_empresas') => [['idEmpresa' => 1]],
            str_starts_with($sql, 'SELECT idAlojamiento FROM vw_gestalo_estancias') => [['idAlojamiento' => 5]],
            str_starts_with($sql, 'SELECT a.idAlojamiento, a.idEmpresa') => [[
                'idAlojamiento' => 5, 'idEmpresa' => 1, 'idInmueble' => 2,
                'nombreAlojamiento' => 'Habitación', 'tipoMoneda' => 'USD', 'precio' => '120.00',
            ]],
            str_starts_with($sql, 'SELECT idAlojamiento, idEmpresa') => [[
                'idAlojamiento' => 5, 'idEmpresa' => 1, 'idInmueble' => 2, 'nombreAlojamiento' => 'Habitación',
            ]],
            str_starts_with($sql, 'SELECT e.idEstancia') => [$this->reserva],
            str_starts_with($sql, 'SELECT fecha, precioNoche FROM vw_gestalo_estancias_noches') => array_map(
                static fn(string $fecha): array => ['fecha' => $fecha, 'precioNoche' => '100.00'],
                gestaloFechasNochesReserva(
                    $this->reserva['previstoCheckIn'], $this->reserva['previstoCheckOut'], $this->reserva['zonaHoraria']
                )
            ),
            str_starts_with($sql, 'SELECT c.idCargoExtra') => [],
            str_starts_with($sql, 'SELECT COALESCE(MAX(version), -1)') => [[
                'valor' => $this->versiones === [] ? -1 : max(array_keys($this->versiones)),
            ]],
            str_starts_with($sql, 'SELECT v.* FROM vw_gestalo_cobro_versiones') => array_values(array_filter(
                $this->versiones, fn(array $version): bool => isset($this->cerradas[$version['version']])
            )),
            str_starts_with($sql, 'SELECT numeroNoche, fecha, zonaHoraria') => array_values($this->noches[$params[2]] ?? []),
            str_starts_with($sql, 'SELECT numeroCargo, idCargoExtraOriginal') => array_values($this->cargos[$params[2]] ?? []),
            str_starts_with($sql, 'SELECT numeroCargo, numeroNoche, cobrar') => array_merge(
                ...array_values($this->cargosNoches[$params[2]] ?? [[]])
            ),
            str_starts_with($sql, 'SELECT idEstancia FROM vw_gestalo_estancias') => [],
            str_starts_with($sql, 'SELECT idEstancia, estado, previstoCheckIn') => $this->conflictos,
            default => [],
        };
    }
}

class SentenciaSimuladaReserva extends PDOStatement
{
    private array $filas = [];
    private int $indice = 0;

    public function __construct(private ConexionSimuladaReserva $conexion, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->filas = $this->conexion->ejecutar($this->sql, $params);
        return true;
    }
    public function fetchColumn(int $column = 0): mixed
    {
        $fila = $this->filas[$this->indice++] ?? false;
        return is_array($fila) ? array_values($fila)[$column] ?? false : false;
    }
    public function closeCursor(): bool { return true; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->filas[$this->indice++] ?? false;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $filas = array_slice($this->filas, $this->indice);
        $this->indice = count($this->filas);
        return $filas;
    }
}

$base = [
    'idEstancia' => 10, 'idEmpresa' => 1, 'idAlojamiento' => 5, 'idHuespedTitular' => 7,
    'estado' => 'reservada', 'previstoCheckIn' => '2099-01-01 15:00:00',
    'previstoCheckOut' => '2099-01-03 11:00:00', 'checkIn' => null, 'checkOut' => null,
    'zonaHoraria' => 'America/Lima', 'nombreAlojamiento' => 'Habitación',
    'nombres' => 'Ana', 'apellidos' => 'Prueba',
    'precioNoche' => '100.00', 'monedaReserva' => 'USD', 'totalReserva' => '200.00',
];

$_SESSION['usuario_id'] = 1;
function prepararFormularioConfirmacion(
    array $reserva,
    ?string $checkIn = null,
    ?string $checkOut = null,
    string $baseCobro = 'previstas',
    string $tarifaNuevasNoches = 'reservada'
): void
{
    $checkIn ??= $reserva['previstoCheckIn'];
    $checkOut ??= $reserva['previstoCheckOut'];
    $noches = gestaloFechasNochesReserva(
        $baseCobro === 'previstas' ? $reserva['previstoCheckIn'] : $checkIn,
        $baseCobro === 'previstas' ? $reserva['previstoCheckOut'] : $checkOut,
        $reserva['zonaHoraria']
    );
    $_POST = [
        'idEstancia' => '10',
        'checkInConfirmado' => gestaloFechaReservaLocal($checkIn, $reserva['zonaHoraria'], 'Y-m-d\TH:i'),
        'checkOutConfirmado' => gestaloFechaReservaLocal($checkOut, $reserva['zonaHoraria'], 'Y-m-d\TH:i'),
        'baseCobro' => $baseCobro, 'tarifaNochesNuevas' => $tarifaNuevasNoches,
        'nochesBase' => $noches, 'cargosNuevos' => [['descripcion' => '', 'importe' => '']],
    ];
}

$conexion = new ConexionSimuladaReserva($base);
$checkOutExtendido = '2099-01-04 11:00:00';
prepararFormularioConfirmacion($base, $base['previstoCheckIn'], $checkOutExtendido, 'confirmadas', 'actual');
$revision = gestaloDatosConfirmacion($conexion, 'reservas_confirmar', 1, 'Empresa');
comprobarConfirmacion($revision['datos']['planCobros']['totalSeleccionado'] === '320.00',
    'Las noches confirmadas nuevas deben usar la tarifa actual verificada.');
gestaloConfirmarReserva(
    $conexion, 1, 10, $revision['antes'],
    $revision['datos']['entradaCobros'], $revision['datos']['planCobros']
);
comprobarConfirmacion(
    $conexion->confirmada && $conexion->reserva['checkOut'] === $checkOutExtendido
        && $conexion->noches[1][3]['precioBase'] === '120.00'
        && $conexion->versiones[1]['baseCobro'] === 'confirmadas'
        && $conexion->versiones[1]['tarifaNochesNuevas'] === 'actual',
    'Las fechas extendidas y su tarifa deben quedar versionadas y confirmadas en una transacción.'
);

foreach ([
    ['2001-01-01 15:00:00', '2001-01-03 11:00:00'],
    ['2099-01-01 15:00:00', '2099-01-03 11:00:00'],
] as [$entrada, $salida]) {
    $reserva = array_replace($base, ['previstoCheckIn' => $entrada, 'previstoCheckOut' => $salida]);
    comprobarConfirmacion(gestaloReservaConfirmable($reserva)
        && gestaloAccionesListadoReserva($reserva)['confirmar'], 'La fecha no debe impedir confirmar.');
    $conexion = new ConexionSimuladaReserva($reserva);
    prepararFormularioConfirmacion($reserva);
    $revision = gestaloDatosConfirmacion($conexion, 'reservas_confirmar', 1, 'Empresa');
    gestaloConfirmarReserva(
        $conexion, 1, 10, $revision['antes'],
        $revision['datos']['entradaCobros'], $revision['datos']['planCobros']
    );
    comprobarConfirmacion($conexion->confirmada && !$conexion->transaccion
        && $conexion->reserva['estado'] === 'en curso'
        && $conexion->reserva['checkIn'] === $entrada && $conexion->reserva['checkOut'] === $salida,
        'La confirmación debe mantener el comportamiento de fechas y estado.');
    comprobarConfirmacion(
        count($conexion->versiones) === 2
            && $conexion->versiones[0]['clase'] === 'original'
            && $conexion->versiones[1]['clase'] === 'seleccion'
            && $conexion->versiones[1]['totalReservado'] === '200.00'
            && $conexion->noches[1][1]['cobrarBase'] === 1
            && count($conexion->noches[1]) === count($conexion->noches[0]),
        'La confirmación debe guardar original y selección completos antes de cambiar el estado.'
    );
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
prepararFormularioConfirmacion($base);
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
