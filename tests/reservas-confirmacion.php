<?php
declare(strict_types=1);

require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Confirmaciones/confirmaciones.php';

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
    public array $acumulados = [];
    public array $extras = [];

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
        } elseif (str_starts_with($sql, 'INSERT INTO vw_gestalo_cobro_acumulados')) {
            $this->acumulados[$params[2]] = [
                'revision' => $params[2], 'importe' => $params[3], 'moneda' => $params[4],
                'idCuenta' => $params[5], 'motivo' => $params[6],
            ];
        } elseif (str_starts_with($sql, 'UPDATE vw_gestalo_estancias SET checkIn = ?, checkOut = ?')) {
            comprobarConfirmacion(($params[2] ?? null) === 1 && ($params[3] ?? null) === 10,
                'La validacion debe conservar el aislamiento por empresa y reserva.');
            $this->reserva['checkIn'] = $params[0];
            $this->reserva['checkOut'] = $params[1];
            $this->reserva['estado'] = 'finalizada';
        } elseif (str_starts_with($sql, 'UPDATE vw_gestalo_estancias SET checkIn = ?')) {
            comprobarConfirmacion(
                is_string($params[0] ?? null) && ($params[1] ?? null) === 'en curso'
                    && ($params[2] ?? null) === 1 && ($params[3] ?? null) === 10,
                'La actualización debe guardar solo el ingreso y el estado.'
            );
            $this->reserva['checkIn'] = $params[0];
            $this->reserva['checkOut'] = null;
            $this->reserva['estado'] = $params[1];
        } elseif (str_starts_with($sql, 'UPDATE vw_gestalo_estancias SET checkOut = ?')) {
            $this->reserva['checkOut'] = $params[0];
            $this->reserva['estado'] = 'finalizada';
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
            str_starts_with($sql, 'SELECT c.idCargoExtra') => $this->extras,
            str_starts_with($sql, 'SELECT COALESCE(MAX(revision), 0) + 1 FROM vw_gestalo_cobro_acumulados') => [[
                'valor' => $this->acumulados === [] ? 1 : max(array_keys($this->acumulados)) + 1,
            ]],
            str_starts_with($sql, 'SELECT revision, importe, moneda FROM vw_gestalo_cobro_acumulados') => array_map(
                static fn(array $fila): array => array_intersect_key($fila, array_flip(['revision', 'importe', 'moneda'])),
                array_reverse(array_values($this->acumulados))
            ),
            str_starts_with($sql, 'SELECT version FROM vw_gestalo_cobro_versiones') => array_values(array_map(
                static fn(array $fila): array => ['version' => $fila['version']],
                array_filter($this->versiones, static fn(array $fila): bool => $fila['clase'] === 'original')
            )),
            str_starts_with($sql, 'SELECT COALESCE(MAX(version), -1)') => [[
                'valor' => $this->versiones === [] ? -1 : max(array_keys($this->versiones)),
            ]],
            str_starts_with($sql, 'SELECT v.* FROM vw_gestalo_cobro_versiones') => array_reverse(array_values(array_filter(
                $this->versiones, fn(array $version): bool => isset($this->cerradas[$version['version']])
            ))),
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
    public function rowCount(): int { return 1; }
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
$_SESSION['csrf'] = str_repeat('c', 64);
$_SERVER['REQUEST_METHOD'] = 'POST';
function prepararFormularioConfirmacion(
    array $reserva,
    ?string $checkIn = null
): void
{
    $checkIn ??= $reserva['previstoCheckIn'];
    $_POST = [
        'idEstancia' => '10',
        'checkInConfirmado' => gestaloFechaReservaLocal($checkIn, $reserva['zonaHoraria'], 'Y-m-d\TH:i'),
    ];
}

$conexion = new ConexionSimuladaReserva($base);
prepararFormularioConfirmacion($base);
$decision = gestaloLeerDecision('reservas_confirmar', 1, $_SESSION['csrf']);
comprobarConfirmacion(!gestaloConfirmarProcesamiento($decision, $conexion, 'reservas_confirmar', 1, 'Empresa', null, true)
    && $decision['pendiente'] !== null, 'Check-in debe requerir una revisión obligatoria.');
$revision = gestaloDatosConfirmacion($conexion, 'reservas_confirmar', 1, 'Empresa');
gestaloConfirmarReserva($conexion, 1, 10, $revision['antes']);
comprobarConfirmacion($conexion->confirmada && $conexion->reserva['checkOut'] === null
    && $conexion->reserva['checkIn'] === $base['previstoCheckIn']
    && $conexion->reserva['estado'] === 'en curso'
    && count($conexion->versiones) === 1 && $conexion->versiones[0]['clase'] === 'original',
    'Check-in debe guardar solo la entrada y el detalle reservado original.');
comprobarConfirmacion(gestaloCobrosResumen($conexion, 1, $conexion->reserva)['totalAplicable'] === '200.00',
    'El importe reservado debe permanecer visible durante la estancia.');

$_POST = ['idEstancia' => '10', 'checkOutReal' => '2099-01-03T06:00',
    'baseCobro' => 'previstas', 'cargoTardio' => '', 'importeTardio' => ''];
$revision = gestaloDatosConfirmacion($conexion, 'reservas_checkout', 1, 'Empresa');
comprobarConfirmacion($revision['antes']['plan']['totalSeleccionado'] === '200.00',
    'La salida a tiempo debe conservar el total previsto.');
gestaloRegistrarCheckout($conexion, 1, 10, $revision['antes']);
comprobarConfirmacion($conexion->reserva['estado'] === 'finalizada'
    && $conexion->reserva['checkOut'] === '2099-01-03 11:00:00'
    && $conexion->versiones[1]['clase'] === 'seleccion',
    'Check-out debe guardar la salida real y finalizar la reserva.');

foreach ([
    ['2099-01-02T06:00', 'confirmadas', '', '', '100.00'],
    ['2099-01-02T06:00', 'previstas', '', '', '200.00'],
    ['2099-01-03T05:30', 'confirmadas', '', '', '200.00'],
    ['2099-01-03T06:01', 'previstas', 'si', '25.00', '225.00'],
    ['2099-01-04T06:00', 'confirmadas', 'no', '', '300.00'],
] as [$salida, $baseCobro, $cargo, $importe, $esperado]) {
    $conexion = new ConexionSimuladaReserva($base);
    prepararFormularioConfirmacion($base);
    $ingreso = gestaloDatosConfirmacion($conexion, 'reservas_confirmar', 1, 'Empresa');
    gestaloConfirmarReserva($conexion, 1, 10, $ingreso['antes']);
    $_POST = ['idEstancia' => '10', 'checkOutReal' => $salida, 'baseCobro' => $baseCobro,
        'cargoTardio' => $cargo, 'importeTardio' => $importe];
    $salidaRevision = gestaloDatosConfirmacion($conexion, 'reservas_checkout', 1, 'Empresa');
    comprobarConfirmacion($salidaRevision['antes']['plan']['totalSeleccionado'] === $esperado,
        'El total de salida no respeta la selección o el cargo.');
    gestaloRegistrarCheckout($conexion, 1, 10, $salidaRevision['antes']);
    comprobarConfirmacion($conexion->reserva['estado'] === 'finalizada'
        && $conexion->versiones[1]['checkOut'] === $conexion->reserva['checkOut'],
        'La salida y la selección financiera deben guardarse juntas.');
}

$conexion = new ConexionSimuladaReserva($base);
prepararFormularioConfirmacion($base);
$ingreso = gestaloDatosConfirmacion($conexion, 'reservas_confirmar', 1, 'Empresa');
gestaloConfirmarReserva($conexion, 1, 10, $ingreso['antes']);
$seleccionAnterior = gestaloCobrosPrepararSeleccionConfirmacion($conexion, 1, $conexion->reserva, [
    'checkIn' => $base['previstoCheckIn'], 'checkOut' => $base['previstoCheckOut'], 'baseCobro' => 'previstas',
    'nochesBase' => ['2099-01-01'],
    'cargosNuevos' => [['descripcion' => 'Desayuno', 'importe' => '10.00', 'noches' => ['2099-01-01']]],
]);
gestaloCobrosGuardarSeleccion($conexion, 1, 10, $seleccionAnterior);
$conexion->reserva['checkOut'] = $base['previstoCheckOut'];
$_POST = ['idEstancia' => '10', 'checkOutReal' => '2099-01-03T06:00',
    'baseCobro' => 'previstas', 'cargoTardio' => '', 'importeTardio' => ''];
$revisionLegada = gestaloDatosConfirmacion($conexion, 'reservas_checkout', 1, 'Empresa');
comprobarConfirmacion($revisionLegada['antes']['plan']['totalSeleccionado'] === '110.00',
    'La salida de una reserva anterior debe conservar sus decisiones y cargos existentes.');
gestaloRegistrarCheckout($conexion, 1, 10, $revisionLegada['antes']);
comprobarConfirmacion($conexion->reserva['estado'] === 'finalizada' && count($conexion->versiones) === 3,
    'La reserva anterior debe finalizar conservando su historial financiero.');

$conexion = new ConexionSimuladaReserva($base);
prepararFormularioConfirmacion($base);
$ingreso = gestaloDatosConfirmacion($conexion, 'reservas_confirmar', 1, 'Empresa');
gestaloConfirmarReserva($conexion, 1, 10, $ingreso['antes']);
$conexion->reserva['previstoCheckOut'] = '2099-01-04 11:00:00';
$conexion->reserva['totalReserva'] = '300.00';
$_POST = ['idEstancia' => '10', 'checkOutReal' => '2099-01-04T06:00',
    'baseCobro' => 'previstas', 'cargoTardio' => '', 'importeTardio' => ''];
$revisionModificada = gestaloDatosConfirmacion($conexion, 'reservas_checkout', 1, 'Empresa');
$nocheAgregada = $revisionModificada['antes']['plan']['noches'][2];
comprobarConfirmacion($nocheAgregada['decisionZona'] === 'nueva' && $nocheAgregada['versionOrigen'] === null,
    'Una noche añadida después del check-in no debe vincularse a una noche original inexistente.');
gestaloRegistrarCheckout($conexion, 1, 10, $revisionModificada['antes']);
comprobarConfirmacion($conexion->reserva['estado'] === 'finalizada',
    'Debe poder finalizar una reserva con noches previstas modificadas.');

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
    gestaloConfirmarReserva($conexion, 1, 10, $revision['antes']);
    comprobarConfirmacion($conexion->confirmada && !$conexion->transaccion
        && $conexion->reserva['estado'] === 'en curso'
        && $conexion->reserva['checkIn'] === $entrada && $conexion->reserva['checkOut'] === null,
        'Check-in no debe registrar la salida real.');
    comprobarConfirmacion(
        count($conexion->versiones) === 1
            && $conexion->versiones[0]['clase'] === 'original'
            && $conexion->versiones[0]['totalReservado'] === '200.00',
        'Check-in debe conservar el detalle original de la reserva.'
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
    prepararFormularioConfirmacion($base);
    $revision = gestaloDatosConfirmacion($conexion, 'reservas_confirmar', 1, 'Empresa');
    gestaloConfirmarReserva($conexion, 1, 10, $revision['antes']);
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

$anterior = array_replace($base, [
    'previstoCheckIn' => '2001-01-01 15:00:00', 'previstoCheckOut' => '2001-01-03 11:00:00',
    'totalReserva' => '220.00',
]);
$ahora = new DateTimeImmutable('2001-01-03 11:00:00', new DateTimeZone('UTC'));
comprobarConfirmacion(!gestaloReservaAnteriorSinConfirmar($anterior, $ahora)
    && gestaloReservaAnteriorSinConfirmar($anterior, $ahora->modify('+1 second')),
    'Solo se deben incluir reservas cuya salida prevista ya paso.');
foreach ([
    ['estado' => 'cancelada'], ['estado' => 'anulada'], ['estado' => 'finalizada'],
    ['estado' => 'en curso'], ['checkIn' => '2001-01-01 15:00:00'],
    ['checkOut' => '2001-01-03 11:00:00'], ['previstoCheckOut' => null],
    ['previstoCheckOut' => 'invalida'], ['previstoCheckOut' => '2099-01-03 11:00:00'],
] as $cambio) {
    comprobarConfirmacion(!gestaloReservaAnteriorSinConfirmar(array_replace($anterior, $cambio)),
        'El acceso debe excluir reservas que no cumplen sus condiciones.');
}
$conexion = new ConexionSimuladaReserva($anterior);
$conexion->extras = [
    ['idCargoExtra' => 1, 'importeNoche' => '10.00', 'descripcion' => 'Desayuno', 'fecha' => '2001-01-01'],
    ['idCargoExtra' => 1, 'importeNoche' => '10.00', 'descripcion' => 'Desayuno', 'fecha' => '2001-01-02'],
];
$conexion->acumulados[1] = ['revision' => 1, 'importe' => '50.00', 'moneda' => 'USD'];
$_POST = ['idEstancia' => '10'];
$decision = gestaloLeerDecision('reservas_validar_estancia', 1, $_SESSION['csrf']);
comprobarConfirmacion(!gestaloConfirmarProcesamiento($decision, $conexion, 'reservas_validar_estancia', 1, 'Empresa')
    && $decision['pendiente']['confirmacionObligatoria']
    && $decision['pendiente']['antes']['plan']['totalSeleccionado'] === '220.00'
    && !$conexion->confirmada && $conexion->reserva['checkIn'] === null,
    'Validar exige revisar los cargos y el importe pagado sin guardar antes de aceptar.');
$_POST = [
    'empresa' => '1', 'csrf' => $_SESSION['csrf'],
    'gestalo_token' => $decision['pendiente']['token'], 'gestalo_decision' => 'aceptar',
];
$decision = gestaloLeerDecision('reservas_validar_estancia', 1, $_SESSION['csrf']);
comprobarConfirmacion(gestaloConfirmarProcesamiento($decision, $conexion, 'reservas_validar_estancia', 1, 'Empresa'),
    'Aceptar debe recuperar y revalidar la estancia seleccionada.');
gestaloValidarEstanciaAnterior($conexion, 1, 10, $decision['antes']);
comprobarConfirmacion($conexion->confirmada && $conexion->reserva['estado'] === 'finalizada'
    && $conexion->reserva['checkIn'] === $anterior['previstoCheckIn']
    && $conexion->reserva['checkOut'] === $anterior['previstoCheckOut']
    && $conexion->versiones[1]['estado'] === 'finalizada'
    && gestaloCobrosTotalVersionSeleccion(gestaloCobrosDetalleVersion($conexion, 1, 10, 1)) === '220.00'
    && $conexion->acumulados[1]['importe'] === '50.00'
    && $conexion->acumulados[2]['importe'] === '220.00'
    && $conexion->acumulados[2]['idCuenta'] === 1
    && !gestaloReservaAnteriorSinConfirmar($conexion->reserva),
    'Validar debe guardar las fechas previstas, los cargos y el total pagado sin sumar dos veces pagos anteriores.');
$cantidad = count($conexion->acumulados);
try {
    gestaloValidarEstanciaAnterior($conexion, 1, 10, $decision['antes']);
    throw new RuntimeException('Se repitio la validacion de una estancia finalizada.');
} catch (DomainException $e) {
    comprobarConfirmacion(count($conexion->acumulados) === $cantidad,
        'Repetir la accion no debe duplicar cobros.');
}
$conexion = new ConexionSimuladaReserva(array_replace($anterior, ['totalReserva' => '200.00']));
$revision = gestaloPrepararValidacionEstancia($conexion, 1, $conexion->reserva);
$conexion->acumulados[1] = ['revision' => 1, 'importe' => '20.00', 'moneda' => 'USD'];
try {
    gestaloValidarEstanciaAnterior($conexion, 1, 10, $revision);
    throw new RuntimeException('No se detecto un pago cambiado desde la revision.');
} catch (DomainException $e) {
    comprobarConfirmacion($conexion->revertida && !$conexion->confirmada && $conexion->versiones === []
        && $conexion->reserva['estado'] === 'reservada',
        'Los cambios financieros deben rechazar toda la validacion.');
}
foreach ([['importe' => '250.00', 'moneda' => 'USD'], ['importe' => '50.00', 'moneda' => 'PEN']] as $pago) {
    $conexion = new ConexionSimuladaReserva(array_replace($anterior, ['totalReserva' => '200.00']));
    $conexion->acumulados[1] = ['revision' => 1] + $pago;
    try {
        gestaloPrepararValidacionEstancia($conexion, 1, $conexion->reserva);
        throw new RuntimeException('Se admitio un pago incompatible.');
    } catch (DomainException $e) {
        comprobarConfirmacion(!$conexion->confirmada, 'No se deben reemplazar pagos incompatibles.');
    }
}

echo "Confirmación de reservas: reglas y flujo simulados correctos.\n";
