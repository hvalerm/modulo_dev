<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/confirmaciones.php';

function comprobarReserva(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}

class PdoReservasPrueba extends PDO
{
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($query === 'CALL sp_gestalo_bloquear_empresa(?)') {
            $query = 'SELECT idEmpresa FROM vw_gestalo_empresas WHERE idEmpresa = ?';
        }
        return parent::prepare($query, $options);
    }
}

$pdo = new PdoReservasPrueba('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE vw_gestalo_empresas (idEmpresa INTEGER PRIMARY KEY)');
$pdo->exec('INSERT INTO vw_gestalo_empresas VALUES (1), (2)');
$pdo->exec('CREATE TABLE vw_gestalo_configuracion_empresa (idEmpresa INTEGER, confirmarAcciones INTEGER)');
$pdo->exec('CREATE TABLE vw_gestalo_inmuebles (idInmueble INTEGER PRIMARY KEY, idEmpresa INTEGER, nombreInmueble TEXT, direccionInmueble TEXT, zonaHoraria TEXT, horaEntrada TEXT, horaSalida TEXT, habilitado INTEGER, esAlojamiento INTEGER, eliminado INTEGER)');
$pdo->exec('CREATE TABLE vw_gestalo_alojamientos (idAlojamiento INTEGER PRIMARY KEY, idEmpresa INTEGER, idInmueble INTEGER, nombreAlojamiento TEXT, disponible INTEGER, habilitado INTEGER, descripcion TEXT, tipoMoneda TEXT, precio TEXT, eliminado INTEGER)');
$pdo->exec('CREATE TABLE vw_gestalo_huespedes (idHuesped INTEGER PRIMARY KEY, idEmpresa INTEGER, nombres TEXT, apellidos TEXT, tipoDocumento TEXT, numeroDocumento TEXT, fechaNacimiento TEXT, nacionalidad TEXT, telefono TEXT, correo TEXT, direccion TEXT, vetado INTEGER)');
$pdo->exec('CREATE TABLE vw_gestalo_estancias (idEstancia INTEGER PRIMARY KEY, idEmpresa INTEGER, idAlojamiento INTEGER, idHuespedTitular INTEGER, previstoCheckIn TEXT, previstoCheckOut TEXT, checkIn TEXT, checkOut TEXT, estado TEXT, precioNoche TEXT, monedaReserva TEXT, totalReserva TEXT, modalidadCancelacion TEXT, valorCancelacion TEXT, montoCancelacion TEXT, estadoCobroCancelacion TEXT)');
$pdo->exec("INSERT INTO vw_gestalo_inmuebles VALUES (1,1,'Casa','Calle','America/Lima','15:00:00','11:00:00',1,0,0)");
$pdo->exec("INSERT INTO vw_gestalo_alojamientos VALUES (1,1,1,'Cuarto',1,1,'','PEN','10.00',0)");
$pdo->exec("INSERT INTO vw_gestalo_huespedes VALUES (1,1,'Ana','Prueba','DNI - Perú','123',NULL,NULL,NULL,NULL,NULL,1), (2,2,'Otra','Empresa','DNI - Perú','456',NULL,NULL,NULL,NULL,NULL,0)");

$dia = new DateTimeImmutable('+15 days', new DateTimeZone('America/Lima'));
$fecha = static fn(int $dias): string => $dia->modify('+' . $dias . ' days')->format('Y-m-d');
$formulario = [
    'fechaEntrada' => $fecha(0), 'fechaSalida' => $fecha(2),
    'tipoHuesped' => 'existente', 'idHuesped' => '1', 'estadoVetado' => '1',
];
$datos = gestaloDatosReserva($pdo, 1, 1, $formulario);
$id = gestaloGuardarReserva($pdo, 1, 1, $formulario, $datos);
$fila = $pdo->query('SELECT * FROM vw_gestalo_estancias WHERE idEstancia = ' . $id)->fetch(PDO::FETCH_ASSOC);
comprobarReserva($fila['estado'] === 'reservada' && $fila['previstoCheckIn'] === $fecha(0) . ' 20:00:00'
    && $fila['previstoCheckOut'] === $fecha(2) . ' 16:00:00'
    && $fila['checkIn'] === null && $fila['checkOut'] === null
    && $fila['precioNoche'] === '10.00' && $fila['totalReserva'] === '20.00' && $fila['monedaReserva'] === 'PEN',
    'No conserva al huésped vetado ni los horarios previstos en UTC.');

$adyacente = $formulario;
$adyacente['fechaEntrada'] = $fecha(2);
$adyacente['fechaSalida'] = $fecha(3);
gestaloDatosReserva($pdo, 1, 1, $adyacente);
$solapada = $formulario;
$solapada['fechaEntrada'] = $fecha(1);
$solapada['fechaSalida'] = $fecha(3);
try {
    gestaloDatosReserva($pdo, 1, 1, $solapada);
    throw new RuntimeException('Acepta una reserva solapada.');
} catch (DomainException $e) {
    comprobarReserva(str_contains($e->getMessage(), 'solapa'), 'Error inesperado en el solapamiento.');
}

$ajeno = $adyacente;
$ajeno['idHuesped'] = '2';
$ajeno['estadoVetado'] = '0';
try {
    gestaloDatosReserva($pdo, 1, 1, $ajeno);
    throw new RuntimeException('Acepta un huésped de otra empresa.');
} catch (DomainException $e) {
    comprobarReserva(str_contains($e->getMessage(), 'huésped'), 'Error inesperado para huésped ajeno.');
}
$datosPendientes = gestaloDatosReserva($pdo, 1, 1, $adyacente);
$pdo->exec('UPDATE vw_gestalo_huespedes SET vetado = 0 WHERE idHuesped = 1');
try {
    gestaloGuardarReserva($pdo, 1, 1, $adyacente, $datosPendientes);
    throw new RuntimeException('Acepta un cambio de estado del huésped.');
} catch (DomainException $e) {
    comprobarReserva(!$pdo->inTransaction() && str_contains($e->getMessage(), 'estado'), 'No rechaza o revierte el cambio de estado.');
}
$adyacente['estadoVetado'] = '0';
$pendiente = gestaloDatosReserva($pdo, 1, 1, $adyacente);
$stmt = $pdo->prepare("INSERT INTO vw_gestalo_estancias (idEmpresa,idAlojamiento,idHuespedTitular,previstoCheckIn,previstoCheckOut,estado) VALUES (1,1,1,?,?,'reservada')");
$stmt->execute([$pendiente['inicio'], $pendiente['fin']]);
try {
    gestaloGuardarReserva($pdo, 1, 1, $adyacente, $pendiente);
    throw new RuntimeException('Acepta una reserva ocupada después de la revisión.');
} catch (DomainException $e) {
    comprobarReserva(str_contains($e->getMessage(), 'solapa') && !$pdo->inTransaction(),
        'No detecta la nueva ocupación bajo bloqueo.');
}

$nuevo = [
    'fechaEntrada' => $fecha(5), 'fechaSalida' => $fecha(6), 'tipoHuesped' => 'nuevo',
    'nombres' => 'Nuevo', 'apellidos' => 'Huésped', 'tipoDocumento' => array_key_first(gestaloTiposDocumento()),
    'numeroDocumento' => '9988',
];
$datosNuevos = gestaloDatosReserva($pdo, 1, 1, $nuevo);
$pdo->exec("CREATE TRIGGER fallo_reserva BEFORE INSERT ON vw_gestalo_estancias BEGIN SELECT RAISE(ABORT, 'Fallo de prueba'); END");
try {
    gestaloGuardarReserva($pdo, 1, 1, $nuevo, $datosNuevos);
    throw new RuntimeException('No se provocó el fallo de reserva.');
} catch (PDOException $e) {
    comprobarReserva((int) $pdo->query('SELECT COUNT(*) FROM vw_gestalo_huespedes')->fetchColumn() === 2
        && !$pdo->inTransaction(), 'El fallo de reserva no revirtió el huésped nuevo.');
}
$pdo->exec('DROP TRIGGER fallo_reserva');
$idNueva = gestaloGuardarReserva($pdo, 1, 1, $nuevo, $datosNuevos);
$filaNueva = $pdo->query('SELECT h.nombres, h.vetado FROM vw_gestalo_estancias e
    JOIN vw_gestalo_huespedes h ON h.idHuesped=e.idHuespedTitular WHERE e.idEstancia=' . $idNueva)->fetch(PDO::FETCH_ASSOC);
comprobarReserva($filaNueva['nombres'] === 'Nuevo' && (int) $filaNueva['vetado'] === 0,
    'No guarda el huésped nuevo y la reserva en conjunto.');
try {
    gestaloModificarEstancia($pdo, 1, $idNueva, [
        'previstoCheckIn' => $fila['previstoCheckIn'], 'previstoCheckOut' => $fila['previstoCheckOut'],
        'checkIn' => null, 'checkOut' => null,
    ]);
    throw new RuntimeException('Permite modificar una estancia sobre otra reserva.');
} catch (DomainException $e) {
    comprobarReserva(str_contains($e->getMessage(), 'solapa') && !$pdo->inTransaction(),
        'Modificar no rechaza el solapamiento o deja una transacción abierta.');
}

$hoy = (new DateTimeImmutable('now', new DateTimeZone('America/Lima')))->format('Y-m-d');
$manana = (new DateTimeImmutable($hoy, new DateTimeZone('America/Lima')))->modify('+1 day')->format('Y-m-d');
$intervaloHoy = gestaloIntervaloReserva(
    ['zonaHoraria' => 'America/Lima', 'horaEntrada' => '15:00:00', 'horaSalida' => '11:00:00'],
    $hoy, $manana, new DateTimeImmutable($hoy . ' 22:00:00', new DateTimeZone('America/Lima'))
);
comprobarReserva($intervaloHoy[0] === $hoy . ' 20:00:00',
    'No permite reservar hoy después de la hora prevista de entrada.');

$pdo->exec('UPDATE vw_gestalo_huespedes SET vetado = 1 WHERE idHuesped = 1');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SESSION = ['csrf' => str_repeat('c', 64)];
$_POST = $formulario;
$_POST['fechaEntrada'] = $fecha(8);
$_POST['fechaSalida'] = $fecha(9);
$_POST['idAlojamiento'] = '1';
$_POST['csrf'] = $_SESSION['csrf'];
$estado = gestaloLeerDecision('reserva_crear', 1, $_SESSION['csrf']);
comprobarReserva(!gestaloConfirmarProcesamiento($estado, $pdo, 'reserva_crear', 1, 'Empresa')
    && count(array_filter($estado['pendiente']['detalles'], static fn(array $detalle): bool => !empty($detalle['advertencia']))) === 1,
    'La confirmación no muestra la advertencia de huésped vetado.');
$_POST = ['csrf' => $_SESSION['csrf'], 'empresa' => '1', 'gestalo_token' => $estado['pendiente']['token'], 'gestalo_decision' => 'cancelar'];
$cancelada = gestaloLeerDecision('reserva_crear', 1, $_SESSION['csrf']);
comprobarReserva($cancelada['cancelada'] && (int) $pdo->query('SELECT COUNT(*) FROM vw_gestalo_estancias')->fetchColumn() === 3,
    'Cancelar la confirmación no conserva las estancias.');
$_POST = $formulario + ['idAlojamiento' => '1', 'csrf' => $_SESSION['csrf']];
$_POST['fechaEntrada'] = $fecha(8);
$_POST['fechaSalida'] = $fecha(9);
$estado = gestaloLeerDecision('reserva_crear', 1, $_SESSION['csrf']);
comprobarReserva(!gestaloConfirmarProcesamiento($estado, $pdo, 'reserva_crear', 1, 'Empresa'),
    'No solicita confirmación para la reserva.');
$_POST = ['csrf' => $_SESSION['csrf'], 'empresa' => '1', 'gestalo_token' => $estado['pendiente']['token'], 'gestalo_decision' => 'aceptar'];
$aceptada = gestaloLeerDecision('reserva_crear', 1, $_SESSION['csrf']);
comprobarReserva(gestaloConfirmarProcesamiento($aceptada, $pdo, 'reserva_crear', 1, 'Empresa'),
    'No acepta la confirmación de reserva.');
gestaloGuardarReserva($pdo, 1, 1, $aceptada['datos'], $aceptada['antes']);
$pdo->exec('INSERT INTO vw_gestalo_configuracion_empresa VALUES (1,0)');
$_POST = $formulario + ['idAlojamiento' => '1', 'csrf' => $_SESSION['csrf']];
$_POST['fechaEntrada'] = $fecha(10);
$_POST['fechaSalida'] = $fecha(11);
$sinPopup = gestaloLeerDecision('reserva_crear', 1, $_SESSION['csrf']);
comprobarReserva(gestaloConfirmarProcesamiento($sinPopup, $pdo, 'reserva_crear', 1, 'Empresa')
    && $sinPopup['confirmacionOmitida'], 'No respeta la preferencia de confirmaciones desactivadas.');
gestaloGuardarReserva($pdo, 1, 1, $sinPopup['datos'], $sinPopup['antes']);
$idModificar = (int) $pdo->lastInsertId();
$pdo->exec("UPDATE vw_gestalo_alojamientos SET precio='200.00' WHERE idAlojamiento=1");
$datosModificar = [
    'previstoCheckIn' => $fecha(10) . ' 20:00:00', 'previstoCheckOut' => $fecha(13) . ' 16:00:00',
    'checkIn' => null, 'checkOut' => null,
];
gestaloModificarEstancia($pdo, 1, $idModificar, $datosModificar);
$modificada = gestaloBuscarEstancia($pdo, 1, $idModificar);
comprobarReserva($modificada['precioNoche'] === '10.00' && $modificada['totalReserva'] === '30.00',
    'Modificar fechas no recalcula el total con el precio congelado.');

$actual = gestaloBuscarEstancia($pdo, 1, $id);
$gratuita = gestaloCalcularCancelacion($actual, ['modalidadCancelacion' => 'gratuita']);
$total = gestaloCalcularCancelacion($actual, ['modalidadCancelacion' => 'total', 'estadoCobro' => 'pendiente']);
$porcentaje = gestaloCalcularCancelacion($actual, ['modalidadCancelacion' => 'porcentaje', 'valorCancelacion' => '12.50', 'estadoCobro' => 'cobrado']);
$monto = gestaloCalcularCancelacion($actual, ['modalidadCancelacion' => 'monto', 'valorCancelacion' => '4.30', 'estadoCobro' => 'pendiente']);
comprobarReserva($gratuita['montoCancelacion'] === '0.00' && $gratuita['estadoCobroCancelacion'] === null
    && $total['montoCancelacion'] === '20.00' && $porcentaje['montoCancelacion'] === '2.50'
    && $monto['montoCancelacion'] === '4.30', 'El cálculo de cancelaciones no respeta la modalidad.');
$centimo = ['totalReserva' => '0.01', 'monedaReserva' => 'PEN'];
$redondeado = gestaloCalcularCancelacion($centimo, [
    'modalidadCancelacion' => 'porcentaje', 'valorCancelacion' => '50.00', 'estadoCobro' => 'pendiente',
]);
comprobarReserva($redondeado['montoCancelacion'] === '0.01', 'No redondea medio centavo hacia arriba.');
$limite = gestaloCalcularCancelacion(['totalReserva' => '9999999999999.99', 'monedaReserva' => 'PEN'], [
    'modalidadCancelacion' => 'porcentaje', 'valorCancelacion' => '100', 'estadoCobro' => 'cobrado',
]);
comprobarReserva($limite['montoCancelacion'] === '9999999999999.99', 'Falla al calcular el porcentaje del máximo.');
try {
    gestaloCalcularCancelacion($centimo, [
        'modalidadCancelacion' => 'porcentaje', 'valorCancelacion' => '49', 'estadoCobro' => 'pendiente',
    ]);
    throw new RuntimeException('Acepta un cargo que redondea a cero.');
} catch (InvalidArgumentException $e) {
    comprobarReserva(str_contains($e->getMessage(), 'mayor que cero'), 'Error inesperado para cargo redondeado a cero.');
}
try {
    gestaloCalcularCancelacion($actual, ['modalidadCancelacion' => 'monto', 'valorCancelacion' => '20.01', 'estadoCobro' => 'pendiente']);
    throw new RuntimeException('Acepta cobrar más que el total.');
} catch (InvalidArgumentException $e) {
    comprobarReserva(str_contains($e->getMessage(), 'total'), 'Error inesperado para un cargo excesivo.');
}
$mismaFecha = ['estado' => 'reservada', 'previstoCheckIn' => '2026-12-17 20:00:00',
    'previstoCheckOut' => '2026-12-18 16:00:00', 'checkIn' => null];
comprobarReserva(gestaloReservaCancelable($mismaFecha, new DateTimeImmutable('2026-12-17 22:00:00', new DateTimeZone('UTC'))),
    'No permite cancelar después de la entrada prevista y antes de la salida.');
$mismaFecha['checkIn'] = '2026-12-17 21:00:00';
comprobarReserva(!gestaloReservaCancelable($mismaFecha, new DateTimeImmutable('2026-12-17 22:00:00', new DateTimeZone('UTC'))),
    'Permite cancelar después de registrar un check-in.');
$pdo->exec('UPDATE vw_gestalo_configuracion_empresa SET confirmarAcciones=1 WHERE idEmpresa=1');
$_POST = ['idEstancia' => (string) $id, 'modalidadCancelacion' => 'porcentaje',
    'valorCancelacion' => '12.50', 'estadoCobro' => 'cobrado', 'csrf' => $_SESSION['csrf']];
$decision = gestaloLeerDecision('estancias_cancelar', 1, $_SESSION['csrf']);
comprobarReserva(!gestaloConfirmarProcesamiento($decision, $pdo, 'estancias_cancelar', 1, 'Empresa'),
    'No solicita confirmar el cargo de cancelación.');
$_POST = ['empresa' => '1', 'csrf' => $_SESSION['csrf'], 'gestalo_token' => $decision['pendiente']['token'], 'gestalo_decision' => 'aceptar'];
$decision = gestaloLeerDecision('estancias_cancelar', 1, $_SESSION['csrf']);
comprobarReserva(gestaloConfirmarProcesamiento($decision, $pdo, 'estancias_cancelar', 1, 'Empresa'),
    'No acepta la confirmación de cancelación.');
gestaloCancelarReserva($pdo, 1, $id, $decision['datos'], $decision['antes']);
$canceladaGuardada = gestaloBuscarEstancia($pdo, 1, $id);
comprobarReserva($canceladaGuardada['estado'] === 'cancelada'
    && $canceladaGuardada['modalidadCancelacion'] === 'porcentaje'
    && $canceladaGuardada['montoCancelacion'] === '2.50'
    && $canceladaGuardada['estadoCobroCancelacion'] === 'cobrado', 'No conserva el cargo de cancelación.');

foreach ([['2027-03-14', '02:30:00'], ['2027-11-07', '01:30:00']] as [$fechaCambio, $horaCambio]) {
    try {
        gestaloFechaLocalReserva($fechaCambio, $horaCambio, new DateTimeZone('America/New_York'));
        throw new RuntimeException('Acepta una hora inexistente o ambigua.');
    } catch (DomainException $e) {
        comprobarReserva(str_contains($e->getMessage(), 'cambio de hora'), 'Error inesperado de zona horaria.');
    }
}

echo "Reservas SQLite: OK\n";
