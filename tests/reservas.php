<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Confirmaciones/confirmaciones.php';
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Compartidos/consultas.php';

function comprobarReserva(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}

function formularioLocalReserva(array $datos): array
{
    foreach (['previstoCheckIn', 'previstoCheckOut', 'checkIn', 'checkOut'] as $campo) {
        $datos[$campo] = gestaloFechaReservaLocal($datos[$campo] ?? null, 'America/Lima', 'Y-m-d\TH:i') ?? '';
    }
    return $datos;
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
$pdo->exec('CREATE TABLE vw_gestalo_estancias_noches (idEmpresa INTEGER, idEstancia INTEGER, fecha TEXT, precioNoche TEXT, PRIMARY KEY (idEmpresa, idEstancia, fecha))');
$pdo->exec('CREATE TABLE vw_gestalo_estancias_acompanantes (idEmpresa INTEGER, idEstancia INTEGER, idHuesped INTEGER, PRIMARY KEY (idEmpresa, idEstancia, idHuesped))');
$pdo->exec('CREATE TABLE vw_gestalo_estancias_cargos_extra (idCargoExtra INTEGER PRIMARY KEY, idEmpresa INTEGER, idEstancia INTEGER, importeNoche TEXT, descripcion TEXT)');
$pdo->exec('CREATE TABLE vw_gestalo_estancias_cargos_extra_noches (idEmpresa INTEGER, idEstancia INTEGER, idCargoExtra INTEGER, fecha TEXT, PRIMARY KEY (idEmpresa, idEstancia, idCargoExtra, fecha))');
$pdo->exec("INSERT INTO vw_gestalo_inmuebles VALUES (1,1,'Casa','Calle','America/Lima','15:00:00','11:00:00',1,0,0)");
$pdo->exec("INSERT INTO vw_gestalo_alojamientos VALUES (1,1,1,'Cuarto',1,1,'','PEN','10.00',0)");
$pdo->exec("INSERT INTO vw_gestalo_huespedes VALUES (1,1,'Ana','Prueba','DNI - Perú','123',NULL,NULL,NULL,NULL,NULL,1), (2,2,'Otra','Empresa','DNI - Perú','456',NULL,NULL,NULL,NULL,NULL,0)");
$pdo->exec("INSERT INTO vw_gestalo_huespedes (idHuesped,idEmpresa,nombres,apellidos,tipoDocumento,numeroDocumento,vetado)
    VALUES (3,1,'Luis','Prueba','DNI - Perú','789',0)");
$listadoHuespedes = gestaloListarHuespedes($pdo, 1);
comprobarReserva(array_column($listadoHuespedes, 'nombres') === ['Ana', 'Luis']
    && array_map('intval', array_column($listadoHuespedes, 'vetado')) === [1, 0],
    'El listado de huéspedes omite vetados o permitidos, o incluye otra empresa.');
comprobarReserva(array_column(gestaloListarHuespedes($pdo, 1, '', '', 'vetado'), 'nombres') === ['Ana']
    && array_column(gestaloListarHuespedes($pdo, 1, 'Luis', '789', 'permitido'), 'nombres') === ['Luis']
    && gestaloListarHuespedes($pdo, 1, '', '456', 'permitido') === [],
    'Los filtros de huéspedes no respetan estado, nombre, documento o empresa.');
try {
    gestaloListarHuespedes($pdo, 1, '', '', 'eliminado');
    throw new RuntimeException('Se aceptó un estado de huésped inválido.');
} catch (InvalidArgumentException $e) {
    comprobarReserva($e->getMessage() !== '', 'No se informó el estado inválido.');
}
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SESSION = ['csrf' => str_repeat('c', 64)];
$_POST = ['empresa' => '1', 'csrf' => $_SESSION['csrf'], 'idHuesped' => '3', 'vetado' => '1'];
$decisionHuesped = gestaloLeerDecision('huesped_vetar', 1, $_SESSION['csrf']);
comprobarReserva(!gestaloConfirmarProcesamiento($decisionHuesped, $pdo, 'huesped_vetar', 1, 'Empresa'),
    'Vetar no solicitó confirmación.');
$_POST = ['empresa' => '1', 'csrf' => $_SESSION['csrf'], 'gestalo_token' => $decisionHuesped['pendiente']['token'], 'gestalo_decision' => 'cancelar'];
comprobarReserva(gestaloLeerDecision('huesped_vetar', 1, $_SESSION['csrf'])['cancelada']
    && (int) $pdo->query('SELECT vetado FROM vw_gestalo_huespedes WHERE idHuesped = 3')->fetchColumn() === 0,
    'Cancelar vetado cambió el huésped.');
$_POST = ['empresa' => '1', 'csrf' => $_SESSION['csrf'], 'idHuesped' => '3', 'vetado' => '1'];
$decisionHuesped = gestaloLeerDecision('huesped_vetar', 1, $_SESSION['csrf']);
gestaloConfirmarProcesamiento($decisionHuesped, $pdo, 'huesped_vetar', 1, 'Empresa');
$_POST = ['empresa' => '1', 'csrf' => $_SESSION['csrf'], 'gestalo_token' => $decisionHuesped['pendiente']['token'], 'gestalo_decision' => 'aceptar'];
$decisionHuesped = gestaloLeerDecision('huesped_vetar', 1, $_SESSION['csrf']);
comprobarReserva(gestaloConfirmarProcesamiento($decisionHuesped, $pdo, 'huesped_vetar', 1, 'Empresa')
    && gestaloCambiarVetadoHuesped($pdo, 1, 3, true, $decisionHuesped['antes']),
    'No se aplicó el vetado confirmado.');
try {
    gestaloCambiarVetadoHuesped($pdo, 1, 3, false, ['vetado' => '0']);
    throw new RuntimeException('Se aceptó un estado de huésped obsoleto.');
} catch (DomainException $e) {
    comprobarReserva(!$pdo->inTransaction()
        && (int) $pdo->query('SELECT vetado FROM vw_gestalo_huespedes WHERE idHuesped = 3')->fetchColumn() === 1,
        'El cambio obsoleto no se rechazó bajo bloqueo.');
}
try {
    gestaloCambiarVetadoHuesped($pdo, 1, 2, true, ['vetado' => '0']);
    throw new RuntimeException('Se modificó un huésped de otra empresa.');
} catch (DomainException $e) {
    comprobarReserva(!$pdo->inTransaction(), 'No se revirtió la acción sobre huésped ajeno.');
}
$pdo->exec('INSERT INTO vw_gestalo_configuracion_empresa VALUES (1, 0)');
$_POST = ['empresa' => '1', 'csrf' => $_SESSION['csrf'], 'idHuesped' => '3', 'vetado' => '0'];
$decisionHuesped = gestaloLeerDecision('huesped_vetar', 1, $_SESSION['csrf']);
comprobarReserva(gestaloConfirmarProcesamiento($decisionHuesped, $pdo, 'huesped_vetar', 1, 'Empresa')
    && $decisionHuesped['confirmacionOmitida']
    && gestaloCambiarVetadoHuesped($pdo, 1, 3, false, $decisionHuesped['antes']),
    'No se permitió al huésped con la confirmación desactivada.');
$pdo->exec('DELETE FROM vw_gestalo_configuracion_empresa');
$pdo->exec('DELETE FROM vw_gestalo_huespedes WHERE idHuesped = 3');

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
$nochesCreadas = $pdo->query('SELECT fecha, precioNoche FROM vw_gestalo_estancias_noches WHERE idEstancia=' . $id . ' ORDER BY fecha')->fetchAll(PDO::FETCH_ASSOC);
comprobarReserva($nochesCreadas === [
    ['fecha' => $fecha(0), 'precioNoche' => '10.00'], ['fecha' => $fecha(1), 'precioNoche' => '10.00'],
], 'No guarda el precio de cada noche al reservar.');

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
    gestaloModificarReserva($pdo, 1, $idNueva, [
        'previstoCheckIn' => $fila['previstoCheckIn'], 'previstoCheckOut' => $fila['previstoCheckOut'],
        'checkIn' => null, 'checkOut' => null,
    ]);
    throw new RuntimeException('Permite modificar una reserva sobre otra reserva.');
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
    'Cancelar la confirmación no conserva las reservas.');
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
$idModificar = gestaloGuardarReserva($pdo, 1, 1, $sinPopup['datos'], $sinPopup['antes']);
$pdo->exec("UPDATE vw_gestalo_alojamientos SET precio='200.00' WHERE idAlojamiento=1");
$datosModificar = [
    'previstoCheckIn' => $fecha(10) . ' 20:00:00', 'previstoCheckOut' => $fecha(13) . ' 16:00:00',
    'checkIn' => null, 'checkOut' => null, 'opcionTarifa' => 'reservada',
];
gestaloModificarReserva($pdo, 1, $idModificar, $datosModificar);
$modificada = gestaloBuscarReserva($pdo, 1, $idModificar);
comprobarReserva($modificada['precioNoche'] === '10.00' && $modificada['totalReserva'] === '30.00',
    'Modificar fechas no recalcula el total con el precio congelado.');
$ampliacion = [
    'previstoCheckIn' => $fecha(10) . ' 20:00:00', 'previstoCheckOut' => $fecha(15) . ' 16:00:00',
    'checkIn' => null, 'checkOut' => null,
];
try {
    gestaloModificarReserva($pdo, 1, $idModificar, $ampliacion);
    throw new RuntimeException('Acepta agregar noches con tarifas distintas sin elegir una.');
} catch (InvalidArgumentException $e) {
    comprobarReserva(str_contains($e->getMessage(), 'Elige la tarifa') && !$pdo->inTransaction(),
        'No solicita elegir una tarifa para las noches nuevas.');
}
$ampliacion['opcionTarifa'] = 'actual';
gestaloModificarReserva($pdo, 1, $idModificar, $ampliacion);
$modificada = gestaloBuscarReserva($pdo, 1, $idModificar);
comprobarReserva($modificada['precioNoche'] === '200.00' && $modificada['totalReserva'] === '430.00',
    'La tarifa actual alteró noches anteriores o no se aplicó a las noches nuevas.');
$pdo->exec("UPDATE vw_gestalo_alojamientos SET precio='220.00' WHERE idAlojamiento=1");
$reduccion = [
    'previstoCheckIn' => $fecha(11) . ' 20:00:00', 'previstoCheckOut' => $fecha(14) . ' 16:00:00',
    'checkIn' => null, 'checkOut' => null,
];
gestaloModificarReserva($pdo, 1, $idModificar, $reduccion);
comprobarReserva(gestaloBuscarReserva($pdo, 1, $idModificar)['totalReserva'] === '220.00',
    'Reducir fechas no conserva las tarifas de las noches restantes.');
$pdo->exec("UPDATE vw_gestalo_alojamientos SET tipoMoneda='USD', precio='15.00' WHERE idAlojamiento=1");
$desplazamiento = [
    'previstoCheckIn' => $fecha(12) . ' 20:00:00', 'previstoCheckOut' => $fecha(15) . ' 16:00:00',
    'checkIn' => null, 'checkOut' => null, 'opcionTarifa' => 'manual', 'precioManual' => '30.00',
];
gestaloModificarReserva($pdo, 1, $idModificar, $desplazamiento);
$modificada = gestaloBuscarReserva($pdo, 1, $idModificar);
comprobarReserva($modificada['monedaReserva'] === 'PEN' && $modificada['precioNoche'] === '30.00'
    && $modificada['totalReserva'] === '240.00',
    'El desplazamiento no conserva fechas y moneda o no aplica la tarifa manual.');
$sinCambiar = $modificada;
$desplazamiento['previstoCheckOut'] = $fecha(16) . ' 16:00:00';
$desplazamiento['opcionTarifa'] = 'actual';
try {
    gestaloModificarReserva($pdo, 1, $idModificar, $desplazamiento);
    throw new RuntimeException('Acepta aplicar una tarifa en otra moneda sin conversión.');
} catch (InvalidArgumentException $e) {
    comprobarReserva(gestaloBuscarReserva($pdo, 1, $idModificar) === $sinCambiar && !$pdo->inTransaction(),
        'El rechazo de la moneda modificó la reserva.');
}
$desplazamiento['opcionTarifa'] = 'manual';
$desplazamiento['precioManual'] = '45.00';
$_POST = formularioLocalReserva($desplazamiento) + ['idEstancia' => (string) $idModificar];
$preparada = gestaloDatosConfirmacion($pdo, 'reservas_modificar', 1, 'Empresa');
$pdo->exec("UPDATE vw_gestalo_alojamientos SET precio='16.00' WHERE idAlojamiento=1");
try {
    gestaloModificarReserva($pdo, 1, $idModificar, $desplazamiento, $preparada['antes']);
    throw new RuntimeException('Acepta una tarifa cambiada tras la confirmación.');
} catch (DomainException $e) {
    comprobarReserva(str_contains($e->getMessage(), 'tarifas cambiaron')
        && gestaloBuscarReserva($pdo, 1, $idModificar) === $sinCambiar && !$pdo->inTransaction(),
        'No rechaza o no revierte el cambio concurrente de tarifa.');
}
$nochesAntes = $pdo->query('SELECT fecha, precioNoche FROM vw_gestalo_estancias_noches WHERE idEstancia=' . $idModificar . ' ORDER BY fecha')->fetchAll(PDO::FETCH_ASSOC);
$pdo->exec("CREATE TRIGGER fallo_noche BEFORE INSERT ON vw_gestalo_estancias_noches BEGIN SELECT RAISE(ABORT, 'Fallo de prueba'); END");
try {
    gestaloModificarReserva($pdo, 1, $idModificar, $desplazamiento);
    throw new RuntimeException('No se provocó el fallo de las noches.');
} catch (PDOException $e) {
    $nochesDespues = $pdo->query('SELECT fecha, precioNoche FROM vw_gestalo_estancias_noches WHERE idEstancia=' . $idModificar . ' ORDER BY fecha')->fetchAll(PDO::FETCH_ASSOC);
    comprobarReserva($nochesAntes === $nochesDespues && gestaloBuscarReserva($pdo, 1, $idModificar) === $sinCambiar
        && !$pdo->inTransaction(), 'Un fallo del detalle dejó cambios parciales.');
}
$pdo->exec('DROP TRIGGER fallo_noche');
$pdo->exec('DELETE FROM vw_gestalo_estancias_noches WHERE idEstancia=' . $idNueva);
$antigua = [
    'previstoCheckIn' => $fecha(5) . ' 20:00:00', 'previstoCheckOut' => $fecha(7) . ' 16:00:00',
    'checkIn' => null, 'checkOut' => null, 'opcionTarifa' => 'reservada',
];
$pdo->exec("UPDATE vw_gestalo_estancias SET totalReserva='50.00' WHERE idEstancia=" . $idNueva);
try {
    gestaloModificarReserva($pdo, 1, $idNueva, $antigua);
    throw new RuntimeException('Reconstruye una reserva antigua con importe inconsistente.');
} catch (DomainException $e) {
    comprobarReserva(str_contains($e->getMessage(), 'total de la reserva') && !$pdo->inTransaction()
        && (int) $pdo->query('SELECT COUNT(*) FROM vw_gestalo_estancias_noches WHERE idEstancia=' . $idNueva)->fetchColumn() === 0,
        'La reconstrucción inconsistente no se rechazó sin cambios.');
}
$pdo->exec("UPDATE vw_gestalo_estancias SET totalReserva='10.00' WHERE idEstancia=" . $idNueva);
gestaloModificarReserva($pdo, 1, $idNueva, $antigua);
comprobarReserva(gestaloBuscarReserva($pdo, 1, $idNueva)['totalReserva'] === '20.00'
    && (int) $pdo->query('SELECT COUNT(*) FROM vw_gestalo_estancias_noches WHERE idEstancia=' . $idNueva)->fetchColumn() === 2,
    'No reconstruye el detalle de una reserva anterior con total coherente.');
$pdo->exec('UPDATE vw_gestalo_configuracion_empresa SET confirmarAcciones=1 WHERE idEmpresa=1');
$_POST = formularioLocalReserva($desplazamiento) + ['idEstancia' => (string) $idModificar, 'csrf' => $_SESSION['csrf']];
$decision = gestaloLeerDecision('reservas_modificar', 1, $_SESSION['csrf']);
comprobarReserva(!gestaloConfirmarProcesamiento($decision, $pdo, 'reservas_modificar', 1, 'Empresa')
    && in_array('285.00', array_column($decision['pendiente']['detalles'], 'nuevo'), true),
    'No muestra el total de la ampliación antes de confirmarla.');
$_POST = ['empresa' => '1', 'csrf' => $_SESSION['csrf'], 'gestalo_token' => $decision['pendiente']['token'], 'gestalo_decision' => 'aceptar'];
$decision = gestaloLeerDecision('reservas_modificar', 1, $_SESSION['csrf']);
comprobarReserva(gestaloConfirmarProcesamiento($decision, $pdo, 'reservas_modificar', 1, 'Empresa'),
    'No acepta la confirmación de la tarifa elegida.');
gestaloModificarReserva($pdo, 1, $idModificar,
    gestaloFechasUtcModificacion($decision['datos'], gestaloBuscarReserva($pdo, 1, $idModificar)) + $decision['datos'], $decision['antes']);
comprobarReserva(gestaloBuscarReserva($pdo, 1, $idModificar)['totalReserva'] === '285.00',
    'No conserva el total confirmado.');
$pdo->exec('UPDATE vw_gestalo_configuracion_empresa SET confirmarAcciones=0 WHERE idEmpresa=1');
$desplazamiento['previstoCheckOut'] = $fecha(17) . ' 16:00:00';
$desplazamiento['opcionTarifa'] = 'reservada';
$_POST = formularioLocalReserva($desplazamiento) + ['idEstancia' => (string) $idModificar, 'csrf' => $_SESSION['csrf']];
$decision = gestaloLeerDecision('reservas_modificar', 1, $_SESSION['csrf']);
comprobarReserva(gestaloConfirmarProcesamiento($decision, $pdo, 'reservas_modificar', 1, 'Empresa')
    && $decision['confirmacionOmitida'], 'No respeta la preferencia de confirmación al cambiar fechas.');
gestaloModificarReserva($pdo, 1, $idModificar,
    gestaloFechasUtcModificacion($decision['datos'], gestaloBuscarReserva($pdo, 1, $idModificar)) + $decision['datos'], $decision['antes']);
comprobarReserva(gestaloBuscarReserva($pdo, 1, $idModificar)['totalReserva'] === '330.00',
    'No guarda la ampliación sin confirmación.');
$cargoMixto = gestaloCalcularCancelacion(gestaloBuscarReserva($pdo, 1, $idModificar), [
    'modalidadCancelacion' => 'porcentaje', 'valorCancelacion' => '10', 'estadoCobro' => 'pendiente',
]);
comprobarReserva($cargoMixto['montoCancelacion'] === '33.00',
    'La cancelación no calcula el porcentaje sobre el total de todas las noches.');

$actual = gestaloBuscarReserva($pdo, 1, $id);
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
$decision = gestaloLeerDecision('reservas_cancelar', 1, $_SESSION['csrf']);
comprobarReserva(!gestaloConfirmarProcesamiento($decision, $pdo, 'reservas_cancelar', 1, 'Empresa'),
    'No solicita confirmar el cargo de cancelación.');
$_POST = ['empresa' => '1', 'csrf' => $_SESSION['csrf'], 'gestalo_token' => $decision['pendiente']['token'], 'gestalo_decision' => 'aceptar'];
$decision = gestaloLeerDecision('reservas_cancelar', 1, $_SESSION['csrf']);
comprobarReserva(gestaloConfirmarProcesamiento($decision, $pdo, 'reservas_cancelar', 1, 'Empresa'),
    'No acepta la confirmación de cancelación.');
gestaloCancelarReserva($pdo, 1, $id, $decision['datos'], $decision['antes']);
$canceladaGuardada = gestaloBuscarReserva($pdo, 1, $id);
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

comprobarReserva(
    gestaloMostrarFechaReserva('2027-01-02 02:30:00', 'America/Lima') === '01/01/2027 21:30 (America/Lima)'
    && gestaloMostrarFechaReserva('2027-01-01 12:00:00', 'Pacific/Kiritimati') === '02/01/2027 02:00 (Pacific/Kiritimati)'
    && gestaloMostrarFechaReserva(null, 'America/Lima', 'Pendiente') === 'Pendiente',
    'No muestra las fechas en la zona del inmueble o no respeta fechas ausentes.'
);
comprobarReserva(
    gestaloParsearFechaReserva('2027-01-01T21:30', 'entrada', 'America/Lima') === '2027-01-02 02:30:00'
    && gestaloParsearFechaReserva('2027-01-02T02:00', 'entrada', 'Pacific/Kiritimati') === '2027-01-01 12:00:00',
    'No convierte correctamente la entrada local a UTC.'
);
foreach (['2027-03-14T02:30', '2027-11-07T01:30'] as $fechaAmbigua) {
    try {
        gestaloParsearFechaReserva($fechaAmbigua, 'entrada', 'America/New_York');
        throw new RuntimeException('Acepta modificar a una hora inexistente o ambigua.');
    } catch (DomainException $e) {
        comprobarReserva(str_contains($e->getMessage(), 'cambio de hora'), 'No explica el cambio de horario.');
    }
}
comprobarReserva(
    gestaloParsearFechaReserva('2027-11-07T01:30', 'entrada', 'America/New_York', '2027-11-07 06:30:45') === '2027-11-07 06:30:45',
    'Cambiar otros datos altera una hora ambigua previamente guardada.'
);
$sinCambio = gestaloBuscarReserva($pdo, 1, $idModificar);
$_POST = formularioLocalReserva($sinCambio) + ['idEstancia' => (string) $idModificar];
$revision = gestaloDatosConfirmacion($pdo, 'reservas_modificar', 1, 'Empresa');
comprobarReserva($revision['sinCambios']
    && gestaloFechasUtcModificacion($revision['datos'], $sinCambio)['previstoCheckIn'] === $sinCambio['previstoCheckIn']
    && str_contains($revision['detalles'][1]['nuevo'], '(America/Lima)'),
    'Una edición sin cambios altera las horas UTC o no muestra la zona en la confirmación.');
$_POST['previstoCheckIn'] = $fecha(12) . 'T23:30';
$revision = gestaloDatosConfirmacion($pdo, 'reservas_modificar', 1, 'Empresa');
$cambioLocal = gestaloFechasUtcModificacion($revision['datos'], $sinCambio);
comprobarReserva($cambioLocal['previstoCheckIn'] === $fecha(13) . ' 04:30:00'
    && $revision['antes']['planTarifas']['total'] === $sinCambio['totalReserva'],
    'No conserva el día local y las tarifas al editar una hora que cruza la medianoche UTC.');
gestaloModificarReserva($pdo, 1, $idModificar, $cambioLocal + $revision['datos'], $revision['antes']);
comprobarReserva(gestaloBuscarReserva($pdo, 1, $idModificar)['previstoCheckIn'] === $fecha(13) . ' 04:30:00',
    'No guarda en UTC la hora local confirmada.');

$ahoraMenu = new DateTimeImmutable('2024-01-31 12:00:00', new DateTimeZone('UTC'));
$casosMenu = [
    ['reservada', '2024-01-30', 'pendiente', 'anteriores'],
    ['reservada', '2024-01-31', 'pendiente', 'hoy'],
    ['reservada', '2024-02-01', 'pendiente', 'manana'],
    ['reservada', '2024-02-07', 'pendiente', 'semana'],
    ['reservada', '2024-02-08', 'pendiente', 'mes'],
    ['reservada', '2024-02-29', 'pendiente', 'mes'],
    ['reservada', '2024-03-01', 'pendiente', 'anio'],
    ['reservada', '2025-01-31', 'pendiente', 'anio'],
    ['reservada', '2025-02-01', 'pendiente', 'futuro'],
    ['en curso', '2024-02-01', 'confirmada', 'futuras'],
    ['en curso', '2024-01-31', 'confirmada', 'hoy'],
    ['en curso', '2024-01-30', 'confirmada', 'ayer'],
    ['en curso', '2024-01-24', 'confirmada', 'semana'],
    ['en curso', '2024-01-23', 'confirmada', 'mes'],
    ['en curso', '2023-12-31', 'confirmada', 'mes'],
    ['en curso', '2023-12-30', 'confirmada', 'anio'],
    ['en curso', '2023-01-31', 'confirmada', 'anio'],
    ['en curso', '2023-01-30', 'confirmada', 'pasado'],
];
$filasMenu = [];
foreach ($casosMenu as $indice => [$estadoCaso, $diaCaso]) {
    $filasMenu[] = [
        'idEstancia' => $indice + 1, 'idAlojamiento' => 1, 'idInmueble' => 1,
        'nombreAlojamiento' => 'Cuarto', 'nombreInmueble' => 'Casa',
        'nombres' => 'Ana', 'apellidos' => 'Prueba', 'estado' => $estadoCaso,
        'zonaHoraria' => 'UTC', 'previstoCheckIn' => $diaCaso . ' 12:00:00',
        'checkIn' => $diaCaso . ' 12:00:00',
    ];
}
$filasMenu[] = array_replace($filasMenu[0], ['idEstancia' => 100, 'estado' => 'cancelada']);
$filasMenu[] = array_replace($filasMenu[0], ['idEstancia' => 101, 'inmuebleEliminado' => 1]);
$filasMenu[] = array_replace($filasMenu[0], ['idEstancia' => 102, 'alojamientoEliminado' => 1]);
$menu = gestaloMenuReservas($filasMenu, 1, $ahoraMenu);
$encontradas = [];
foreach ($menu as $categoria) {
    foreach ($categoria[1] as $periodoMenu) {
        foreach ($periodoMenu[1] as $grupo) {
            foreach ($grupo[1] as $acceso) {
                $idMenu = (int) substr($acceso[3], strrpos($acceso[3], '-') + 1);
                $encontradas[$idMenu] = [$categoria[3], $periodoMenu[3], $acceso];
            }
        }
    }
}
comprobarReserva(count($encontradas) === count($casosMenu), 'El menú omite reservas o incluye estados o inmuebles eliminados indebidamente.');
foreach ($casosMenu as $indice => [$estadoCaso, $diaCaso, $tipoEsperado, $periodoEsperado]) {
    [$tipo, $periodo, $acceso] = $encontradas[$indice + 1];
    $accion = $estadoCaso === 'reservada' ? 'Confirmar/confirmar.php' : 'Modificar/modificar.php';
    comprobarReserva($tipo === $tipoEsperado && $periodo === $periodoEsperado
        && str_contains($acceso[2], $accion . '?idEstancia=' . ($indice + 1) . '&empresa=1')
        && str_contains($acceso[0], $estadoCaso === 'reservada' ? '(Por confirmar)' : '(Confirmada)'),
        'Agrupación, etiqueta o acceso incorrecto para ' . $estadoCaso . ' ' . $diaCaso);
}
$mesesPendientes = array_values(array_filter($menu[0][1], static fn(array $periodo): bool => $periodo[3] === 'mes'));
comprobarReserva(count($mesesPendientes[0][1][0][1]) === 2, 'No agrupa varias reservas del mismo alojamiento.');
$soloHoy = gestaloMenuReservas([$filasMenu[1]], 1, $ahoraMenu);
comprobarReserva(count($soloHoy) === 1 && $soloHoy[0][3] === 'pendiente'
    && count($soloHoy[0][1]) === 1 && $soloHoy[0][1][0][3] === 'hoy'
    && $soloHoy[0][5] === '' && $soloHoy[0][1][0][5] === ''
    && $soloHoy[0][1][0][1][0][5] === '',
    'Muestra estados o periodos vacíos, o el mensaje de que no hay reservas.');
$sinReservas = gestaloMenuReservas([
    array_replace($filasMenu[0], ['estado' => 'cancelada']),
], 1, $ahoraMenu);
comprobarReserva($sinReservas === [], 'Muestra grupos vacíos cuando no hay reservas activas.');
comprobarReserva(
    gestaloDesplazarMesesCalendario(new DateTimeImmutable('2024-02-29'), 12)->format('Y-m-d') === '2025-02-28',
    'No ajusta el fin de mes del año bisiesto.'
);
$cruce = array_replace($filasMenu[0], ['previstoCheckIn' => '2024-01-31 02:00:00', 'zonaHoraria' => 'America/Lima']);
$menuCruce = gestaloMenuReservas([$cruce], null, new DateTimeImmutable('2024-01-31 06:00:00 UTC'));
comprobarReserva(count($menuCruce[0][1][0][1]) === 1, 'No clasifica por el día local del inmueble.');
$cruce = array_replace($cruce, ['previstoCheckIn' => '2024-01-31 12:00:00', 'zonaHoraria' => 'Pacific/Kiritimati']);
$menuCruce = gestaloMenuReservas([$cruce], null, new DateTimeImmutable('2024-01-31 09:00:00 UTC'));
comprobarReserva(count($menuCruce[0][1][0][1]) === 1 && $menuCruce[0][1][0][3] === 'manana'
    && !str_contains($menuCruce[0][1][0][1][0][1][0][2], 'empresa='),
    'No clasifica por el día local adelantado o altera la ruta multiempresa.');

$ahoraDisponibles = new DateTimeImmutable('2024-01-31 06:00:00 UTC');
$baseIngreso = [
    'idAlojamiento' => 1, 'estado' => 'reservada', 'zonaHoraria' => 'America/Lima',
    'previstoCheckIn' => '2024-01-31 05:00:00', 'checkIn' => null,
    'previstoCheckOut' => '2024-02-02 16:00:00', 'checkOut' => null,
];
$ingresos = [
    $baseIngreso,
    array_replace($baseIngreso, ['idAlojamiento' => 2, 'estado' => 'en curso', 'previstoCheckIn' => '2024-01-30 05:00:00', 'checkIn' => '2024-01-31 05:00:00']),
    array_replace($baseIngreso, ['idAlojamiento' => 3, 'estado' => 'finalizada', 'checkIn' => '2024-01-31 05:00:00', 'checkOut' => '2024-01-31 06:00:00']),
    array_replace($baseIngreso, ['idAlojamiento' => 4, 'estado' => 'en curso', 'checkIn' => '2024-01-31 04:59:59', 'checkOut' => '2024-01-31 16:00:00']),
    array_replace($baseIngreso, ['idAlojamiento' => 5, 'estado' => 'cancelada']),
    array_replace($baseIngreso, ['idAlojamiento' => 6, 'estado' => 'anulada']),
    array_replace($baseIngreso, ['idAlojamiento' => 7, 'previstoCheckIn' => '2024-02-01 05:00:00']),
    array_replace($baseIngreso, ['idAlojamiento' => 8, 'zonaHoraria' => 'Pacific/Kiritimati', 'previstoCheckIn' => '2024-01-30 10:00:00']),
    array_replace($baseIngreso, ['idAlojamiento' => 9, 'alojamientoEliminado' => 1]),
];
$ingresosHoy = gestaloAlojamientosConIngresoHoy($ingresos, $ahoraDisponibles);
comprobarReserva(array_keys($ingresosHoy) === [1, 2, 3, 8],
    'Disponibles no filtra por check-in local, estado o eliminación, o depende del checkout.');
$alojamientosDisponibles = [];
foreach (range(1, 9) as $numero) {
    $alojamientosDisponibles[] = [
        'idInmueble' => $numero === 1 ? 1 : 2,
        'nombreInmueble' => $numero === 1 ? 'Casa' : 'Edificio',
        'esAlojamiento' => $numero === 1 ? 1 : 0,
        'idAlojamiento' => $numero, 'nombreAlojamiento' => 'Cuarto ' . $numero,
        'disponible' => $numero === 9 ? 0 : 1,
    ];
}
$disponiblesHoy = gestaloListasMenu($alojamientosDisponibles, 1, $ingresosHoy)['disponibles'];
comprobarReserva(count($disponiblesHoy) === 1 && $disponiblesHoy[0][0] === 'Edificio'
    && array_column($disponiblesHoy[0][1], 0) === ['Cuarto 4', 'Cuarto 5', 'Cuarto 6', 'Cuarto 7'],
    'Disponibles no conserva la agrupación o incluye ingresos de hoy y alojamientos no disponibles.');
comprobarReserva(gestaloListasMenu([$alojamientosDisponibles[0]], 1, [])['disponibles'][0][1] === null,
    'El inmueble-alojamiento disponible no conserva el acceso directo.');
$paraPanel = array_map(static fn(array $a): array => $a + [
    'zonaHoraria' => 'America/Lima', 'precio' => '10.00', 'tipoMoneda' => 'PEN',
], $alojamientosDisponibles);
$panel = gestaloDisponibilidadPorAlojamiento($paraPanel, $ingresos, $ahoraDisponibles);
comprobarReserva(array_column($panel[2], 'idAlojamiento') === [4, 5, 6, 7]
    && $panel[2][3]['proximoIngreso'] === '2024-02-01'
    && $panel[2][3]['diasHastaIngreso'] === 1
    && $panel[2][0]['proximoIngreso'] === null,
    'La disponibilidad no conserva el filtro de ingresos o calcula incorrectamente el próximo ingreso.');
$panelSinIngreso = gestaloDisponibilidadPorAlojamiento([$paraPanel[0]], [], $ahoraDisponibles);
comprobarReserva($panelSinIngreso[1][0]['diasHastaIngreso'] === null,
    'Una unidad sin próximo ingreso debe informar que no hay fecha registrada.');
foreach ([
    array_replace($baseIngreso, ['previstoCheckIn' => null]),
    array_replace($baseIngreso, ['zonaHoraria' => 'Zona/Invalida']),
    array_replace($baseIngreso, ['previstoCheckIn' => '2024-02-30 05:00:00']),
] as $ingresoInvalido) {
    try {
        gestaloAlojamientosConIngresoHoy([$ingresoInvalido], $ahoraDisponibles);
        throw new RuntimeException('Acepta datos de ingreso inválidos.');
    } catch (DomainException $e) {
        comprobarReserva($e->getMessage() !== '', 'No informa el error de ingreso.');
    }
}

$pdo->exec("INSERT INTO vw_gestalo_estancias
    (idEstancia,idEmpresa,idAlojamiento,idHuespedTitular,estado,previstoCheckIn,previstoCheckOut)
    VALUES (990,1,1,1,'reservada','2024-01-31 05:00:00','2024-02-02 16:00:00'),
           (991,2,1,2,'reservada','2024-01-31 05:00:00','2024-02-02 16:00:00')");
$filasIntegracion = array_values(array_filter(
    gestaloListarReservas($pdo, 1),
    static fn(array $reserva): bool => in_array((int) $reserva['idEstancia'], [990, 991], true)
));
comprobarReserva(count($filasIntegracion) === 1 && (int) $filasIntegracion[0]['idEstancia'] === 990
    && isset(gestaloAlojamientosConIngresoHoy($filasIntegracion, $ahoraDisponibles)[1]),
    'La consulta de reservas no alimenta Disponibles con la empresa y la zona correctas.');
$pdo->exec('DELETE FROM vw_gestalo_estancias WHERE idEstancia IN (990, 991)');

$pdo->exec("INSERT INTO vw_gestalo_estancias (idEstancia,idEmpresa,idAlojamiento,idHuespedTitular,estado)
    VALUES (999,2,1,2,'reservada')");
comprobarReserva(!in_array(999, array_column(gestaloListarReservas($pdo, 1), 'idEstancia'))
    && in_array(999, array_column(gestaloListarReservas($pdo, 2), 'idEstancia')),
    'El listado de reservas no respeta la empresa solicitada.');

$historial = gestaloReservasAnteriores([
    ['idEstancia' => 1, 'checkOut' => '2024-01-31 11:59:59', 'previstoCheckOut' => '2024-02-01 00:00:00'],
    ['idEstancia' => 2, 'checkOut' => null, 'previstoCheckOut' => '2024-01-30 00:00:00'],
    ['idEstancia' => 3, 'checkOut' => '2024-01-31 12:00:00', 'previstoCheckOut' => '2024-01-01 00:00:00'],
    ['idEstancia' => 4, 'checkOut' => null, 'previstoCheckOut' => null],
], $ahoraMenu);
comprobarReserva(array_column($historial['reservas'], 'idEstancia') === [1, 2] && $historial['sinSalida'] === 1,
    'El historial no prioriza la salida real o clasifica mal el instante límite y las salidas ausentes.');
try {
    gestaloReservasAnteriores([['checkOut' => 'fecha inválida', 'previstoCheckOut' => null]], $ahoraMenu);
    throw new RuntimeException('El historial acepta una salida inválida.');
} catch (DomainException $e) {
    comprobarReserva(str_contains($e->getMessage(), 'salida inválida'), 'No informa la salida inválida.');
}
$baseActual = [
    'idEstancia' => 1, 'estado' => 'en curso',
    'checkIn' => '2024-01-31 12:00:00', 'checkOut' => '2024-02-01 12:00:00',
];
$actuales = gestaloReservasActuales([
    $baseActual,
    array_replace($baseActual, ['idEstancia' => 2, 'checkIn' => '2024-01-31 12:00:01']),
    array_replace($baseActual, ['idEstancia' => 3, 'checkIn' => '2024-01-30 12:00:00', 'checkOut' => '2024-01-31 12:00:00']),
    array_replace($baseActual, ['idEstancia' => 4, 'estado' => 'reservada']),
    array_replace($baseActual, ['idEstancia' => 5, 'estado' => 'finalizada']),
], $ahoraMenu);
comprobarReserva(array_column($actuales, 'idEstancia') === [1, 3],
    'Actuales debe incluir reservas en curso desde la entrada hasta registrar el check-out.');
foreach ([
    ['checkIn' => null],
] as $cambioInvalido) {
    try {
        gestaloReservasActuales([array_replace($baseActual, $cambioInvalido)], $ahoraMenu);
        throw new RuntimeException('Actuales acepta fechas inválidas.');
    } catch (DomainException $e) {
        comprobarReserva(str_contains($e->getMessage(), 'fechas inválidas'), 'No informa el error de fechas actuales.');
    }
}
$reservaListado = ['estado' => 'reservada', 'previstoCheckIn' => '2024-01-30 12:00:00',
    'previstoCheckOut' => '2024-02-01 12:00:00', 'checkIn' => null, 'zonaHoraria' => 'UTC'];
comprobarReserva(gestaloFechaReservaLocal('2024-01-31 01:00:00', 'America/Lima', 'Y-m-d') === '2024-01-30'
    && gestaloFechaReservaLocal('2024-01-31 23:00:00', 'Asia/Tokyo', 'Y-m-d') === '2024-02-01',
    'El ingreso para filtrar no corresponde al día local del inmueble.');
comprobarReserva(gestaloAccionesListadoReserva($reservaListado, $ahoraMenu)
    === ['modificar' => true, 'confirmar' => true, 'anular' => false, 'cancelar' => true, 'revertir' => false],
    'El listado no permite confirmar una reserva anterior o no ofrece cancelar.');
comprobarReserva(gestaloAccionesListadoReserva(array_replace($reservaListado, ['previstoCheckOut' => '2024-01-31 12:00:00']), $ahoraMenu)
    === ['modificar' => true, 'confirmar' => true, 'anular' => false, 'cancelar' => false, 'revertir' => false],
    'El listado permite cancelar una reserva cuya salida ya pasó.');
comprobarReserva(gestaloAccionesListadoReserva(array_replace($reservaListado, ['previstoCheckIn' => null]), $ahoraMenu)
    === ['modificar' => true, 'confirmar' => false, 'anular' => false, 'cancelar' => false, 'revertir' => false],
    'El listado no permite corregir fechas incompletas o ofrece acciones indebidas.');
comprobarReserva(gestaloReservaConfirmable(array_replace($reservaListado, [
    'previstoCheckIn' => '2024-01-31 06:00:00', 'zonaHoraria' => 'America/Lima',
])), 'No permite confirmar el ingreso de hoy en la zona local.');
comprobarReserva(gestaloReservaConfirmable(array_replace($reservaListado, [
    'previstoCheckIn' => '2024-02-01 06:00:00', 'previstoCheckOut' => '2024-02-02 06:00:00',
    'zonaHoraria' => 'America/Lima',
])), 'No permite confirmar un ingreso futuro.');
foreach (['en curso', 'finalizada', 'cancelada', 'anulada'] as $estadoListado) {
    $acciones = gestaloAccionesListadoReserva(array_replace($reservaListado, ['estado' => $estadoListado]), $ahoraMenu);
    comprobarReserva($acciones === ['modificar' => in_array($estadoListado, ['en curso', 'finalizada'], true),
        'confirmar' => false, 'anular' => in_array($estadoListado, ['en curso', 'finalizada'], true), 'cancelar' => false,
        'revertir' => $estadoListado === 'anulada'],
        'El listado ofrece acciones incorrectas para el estado ' . $estadoListado . '.');
}

$precioOriginal = $pdo->query('SELECT precio FROM vw_gestalo_alojamientos WHERE idAlojamiento = 1')->fetchColumn();
$tarifaReserva = [
    'fechaEntrada' => $fecha(200), 'fechaSalida' => $fecha(202), 'tipoHuesped' => 'existente',
    'idHuesped' => '1', 'estadoVetado' => '1', 'alcanceTarifa' => 'reserva', 'precioTarifa' => '27,35',
];
$revisionTarifa = gestaloDatosReserva($pdo, 1, 1, $tarifaReserva);
comprobarReserva($revisionTarifa['importe']['precio'] === '27.35' && $revisionTarifa['importe']['total'] === '54.70',
    'No calcula la tarifa especial y su total.');
$idTarifa = gestaloGuardarReserva($pdo, 1, 1, $tarifaReserva, $revisionTarifa);
comprobarReserva($pdo->query('SELECT precio FROM vw_gestalo_alojamientos WHERE idAlojamiento = 1')->fetchColumn() === $precioOriginal
    && $pdo->query('SELECT precioNoche FROM vw_gestalo_estancias WHERE idEstancia=' . $idTarifa)->fetchColumn() === '27.35'
    && $pdo->query('SELECT COUNT(*) FROM vw_gestalo_estancias_noches WHERE idEstancia=' . $idTarifa . " AND precioNoche='27.35'")->fetchColumn() === 2,
    'La tarifa de una reserva modificó el alojamiento o no se guardó para cada noche.');

$tarifaGeneral = array_replace($tarifaReserva, [
    'fechaEntrada' => $fecha(205), 'fechaSalida' => $fecha(207), 'alcanceTarifa' => 'alojamiento', 'precioTarifa' => '45.50',
]);
$_POST = $tarifaGeneral + ['idAlojamiento' => '1', 'csrf' => $_SESSION['csrf']];
$estadoTarifa = gestaloLeerDecision('reserva_crear', 1, $_SESSION['csrf']);
comprobarReserva(!gestaloConfirmarProcesamiento($estadoTarifa, $pdo, 'reserva_crear', 1, 'Empresa')
    && $pdo->query('SELECT precio FROM vw_gestalo_alojamientos WHERE idAlojamiento=1')->fetchColumn() === $precioOriginal,
    'El precio general se cambió antes de guardar o no se solicitó confirmación.');
$detallePrecio = array_values(array_filter($estadoTarifa['pendiente']['detalles'],
    static fn(array $detalle): bool => $detalle['etiqueta'] === 'Precio del alojamiento'));
comprobarReserva(count($detallePrecio) === 1 && str_ends_with($detallePrecio[0]['anterior'], $precioOriginal)
    && str_ends_with($detallePrecio[0]['nuevo'], '45.50'),
    'La confirmación no muestra el cambio de precio del alojamiento.');
$_POST = ['csrf' => $_SESSION['csrf'], 'empresa' => '1', 'gestalo_token' => $estadoTarifa['pendiente']['token'], 'gestalo_decision' => 'cancelar'];
$cancelarTarifa = gestaloLeerDecision('reserva_crear', 1, $_SESSION['csrf']);
comprobarReserva($cancelarTarifa['cancelada'] && $_POST['precioTarifa'] === '45.50'
    && $_POST['alcanceTarifa'] === 'alojamiento'
    && $pdo->query('SELECT precio FROM vw_gestalo_alojamientos WHERE idAlojamiento=1')->fetchColumn() === $precioOriginal,
    'Cancelar debe conservar los datos sin actualizar el alojamiento.');
$revisionGeneral = gestaloDatosReserva($pdo, 1, 1, $tarifaGeneral);
$conteoAntes = (int) $pdo->query('SELECT COUNT(*) FROM vw_gestalo_estancias')->fetchColumn();
$pdo->exec("CREATE TRIGGER fallo_precio_reserva BEFORE UPDATE ON vw_gestalo_alojamientos BEGIN SELECT RAISE(ABORT, 'Fallo de prueba'); END");
try {
    gestaloGuardarReserva($pdo, 1, 1, $tarifaGeneral, $revisionGeneral);
    throw new RuntimeException('No se provocó el fallo de precio.');
} catch (PDOException $e) {
    comprobarReserva(!$pdo->inTransaction()
        && (int) $pdo->query('SELECT COUNT(*) FROM vw_gestalo_estancias')->fetchColumn() === $conteoAntes
        && $pdo->query('SELECT precio FROM vw_gestalo_alojamientos WHERE idAlojamiento=1')->fetchColumn() === $precioOriginal,
        'El fallo de precio no revirtió la reserva y el alojamiento.');
}
$pdo->exec('DROP TRIGGER fallo_precio_reserva');
$pdo->exec("UPDATE vw_gestalo_alojamientos SET precio='17.00' WHERE idAlojamiento=1");
try {
    gestaloGuardarReserva($pdo, 1, 1, $tarifaGeneral, $revisionGeneral);
    throw new RuntimeException('Acepta un precio cambiado tras la revisión.');
} catch (DomainException $e) {
    comprobarReserva(!$pdo->inTransaction() && str_contains($e->getMessage(), 'cambiaron'),
        'No rechaza el cambio concurrente de precio.');
}
$pdo->exec("UPDATE vw_gestalo_alojamientos SET precio='$precioOriginal' WHERE idAlojamiento=1");
$_POST = $tarifaGeneral + ['idAlojamiento' => '1', 'csrf' => $_SESSION['csrf']];
$pendienteGeneral = gestaloLeerDecision('reserva_crear', 1, $_SESSION['csrf']);
comprobarReserva(!gestaloConfirmarProcesamiento($pendienteGeneral, $pdo, 'reserva_crear', 1, 'Empresa'),
    'No se solicitó la confirmación del precio general.');
$_POST = ['csrf' => $_SESSION['csrf'], 'empresa' => '1', 'gestalo_token' => $pendienteGeneral['pendiente']['token'], 'gestalo_decision' => 'aceptar'];
$aceptadaGeneral = gestaloLeerDecision('reserva_crear', 1, $_SESSION['csrf']);
comprobarReserva(gestaloConfirmarProcesamiento($aceptadaGeneral, $pdo, 'reserva_crear', 1, 'Empresa'),
    'No se aceptó la confirmación del precio general.');
$idGeneral = gestaloGuardarReserva($pdo, 1, 1, $aceptadaGeneral['datos'], $aceptadaGeneral['antes']);
comprobarReserva($pdo->query('SELECT precio FROM vw_gestalo_alojamientos WHERE idAlojamiento=1')->fetchColumn() === '45.50'
    && $pdo->query('SELECT precioNoche FROM vw_gestalo_estancias WHERE idEstancia=' . $idGeneral)->fetchColumn() === '45.50'
    && $pdo->query('SELECT precioNoche FROM vw_gestalo_estancias WHERE idEstancia=' . $idTarifa)->fetchColumn() === '27.35',
    'La actualización general no conservó la tarifa de la reserva anterior.');
$sinTarifa = array_replace($tarifaReserva, [
    'fechaEntrada' => $fecha(210), 'fechaSalida' => $fecha(211), 'alcanceTarifa' => 'actual', 'precioTarifa' => '',
]);
comprobarReserva(gestaloDatosReserva($pdo, 1, 1, $sinTarifa)['importe']['precio'] === '45.50',
    'Una nueva reserva no utiliza el precio actualizado del alojamiento.');
$pdo->exec('UPDATE vw_gestalo_configuracion_empresa SET confirmarAcciones=0 WHERE idEmpresa=1');
$tarifaSinConfirmacion = array_replace($tarifaGeneral, [
    'fechaEntrada' => $fecha(215), 'fechaSalida' => $fecha(216), 'precioTarifa' => '60.00',
]);
$_POST = $tarifaSinConfirmacion + ['idAlojamiento' => '1', 'csrf' => $_SESSION['csrf']];
$estadoSinConfirmacion = gestaloLeerDecision('reserva_crear', 1, $_SESSION['csrf']);
comprobarReserva(gestaloConfirmarProcesamiento($estadoSinConfirmacion, $pdo, 'reserva_crear', 1, 'Empresa')
    && $estadoSinConfirmacion['confirmacionOmitida'], 'No respeta la preferencia al cambiar la tarifa general.');
gestaloGuardarReserva($pdo, 1, 1, $estadoSinConfirmacion['datos'], $estadoSinConfirmacion['antes']);
comprobarReserva($pdo->query('SELECT precio FROM vw_gestalo_alojamientos WHERE idAlojamiento=1')->fetchColumn() === '60.00',
    'No actualiza el precio general al guardar sin confirmación.');
$pdo->exec('UPDATE vw_gestalo_configuracion_empresa SET confirmarAcciones=1 WHERE idEmpresa=1');
foreach ([
    ['alcanceTarifa' => 'todos', 'precioTarifa' => '10'],
    ['alcanceTarifa' => 'actual', 'precioTarifa' => '10'],
    ['alcanceTarifa' => 'reserva', 'precioTarifa' => '-1'],
    ['alcanceTarifa' => 'alojamiento', 'precioTarifa' => '100000000000.00'],
] as $tarifaInvalida) {
    try {
        gestaloDatosReserva($pdo, 1, 1, array_replace($sinTarifa, $tarifaInvalida));
        throw new RuntimeException('Acepta una tarifa o alcance inválido.');
    } catch (InvalidArgumentException $e) {
        comprobarReserva($e->getMessage() !== '', 'No informa el error de tarifa.');
    }
}

$pdo->exec("INSERT INTO vw_gestalo_alojamientos VALUES (3000,1,1,'Extras',1,1,'','PEN','100.00',0)");
$pdo->exec("INSERT INTO vw_gestalo_huespedes VALUES (9999,1,'Luisa','Ejemplo','DNI - Perú','9999',NULL,NULL,NULL,NULL,NULL,0)");
$estadoTitular = (string) $pdo->query('SELECT vetado FROM vw_gestalo_huespedes WHERE idHuesped=1')->fetchColumn();
$conExtras = [
    'fechaEntrada' => $fecha(600), 'fechaSalida' => $fecha(603),
    'tipoHuesped' => 'existente', 'idHuesped' => '1', 'estadoVetado' => $estadoTitular,
    'acompanantes' => [
        ['tipo' => 'existente', 'idHuesped' => '9999', 'estadoVetado' => '0'],
        ['tipo' => 'nuevo', 'nombres' => 'Rosa', 'apellidos' => 'Ejemplo', 'tipoDocumento' => 'DNI - Perú',
            'numeroDocumento' => '9998', 'fechaNacimiento' => '', 'nacionalidad' => '',
            'telefono' => '', 'correo' => '', 'direccion' => ''],
    ],
    'cargosExtra' => [
        ['importe' => '10', 'descripcion' => 'Cochera', 'noches' => [$fecha(600), $fecha(602)]],
        ['importe' => '3.25', 'descripcion' => '', 'noches' => [$fecha(601)]],
    ],
];
$_POST = $conExtras + ['idAlojamiento' => '3000', 'csrf' => $_SESSION['csrf']];
$decisionExtras = gestaloLeerDecision('reserva_crear', 1, $_SESSION['csrf']);
comprobarReserva(!gestaloConfirmarProcesamiento($decisionExtras, $pdo, 'reserva_crear', 1, 'Empresa'),
    'No se revisaron los acompañantes y cargos antes de guardar.');
$_POST = ['csrf' => $_SESSION['csrf'], 'empresa' => '1', 'gestalo_token' => $decisionExtras['pendiente']['token'], 'gestalo_decision' => 'aceptar'];
$decisionExtras = gestaloLeerDecision('reserva_crear', 1, $_SESSION['csrf']);
comprobarReserva(gestaloConfirmarProcesamiento($decisionExtras, $pdo, 'reserva_crear', 1, 'Empresa'),
    'La confirmación de acompañantes y cargos no se pudo aceptar.');
$idExtras = gestaloGuardarReserva($pdo, 1, 3000, $decisionExtras['datos'], $decisionExtras['antes']);
$reservaExtras = gestaloBuscarReserva($pdo, 1, $idExtras);
comprobarReserva($reservaExtras['totalReserva'] === '323.25'
    && count(gestaloAcompanantesReserva($pdo, 1, $idExtras)) === 2
    && count(gestaloCargosExtraReserva($pdo, 1, $idExtras)) === 2,
    'No se guardaron correctamente acompañantes, cargos y total.');
$falloExtras = array_replace($conExtras, [
    'fechaEntrada' => $fecha(620), 'fechaSalida' => $fecha(623),
    'cargosExtra' => [['importe' => '10', 'descripcion' => 'Cochera', 'noches' => [$fecha(620)]]],
]);
$antesFallo = gestaloDatosReserva($pdo, 1, 3000, $falloExtras);
$conteoReservas = (int) $pdo->query('SELECT COUNT(*) FROM vw_gestalo_estancias')->fetchColumn();
$conteoHuespedes = (int) $pdo->query('SELECT COUNT(*) FROM vw_gestalo_huespedes')->fetchColumn();
$pdo->exec("CREATE TRIGGER fallo_extra BEFORE INSERT ON vw_gestalo_estancias_cargos_extra
    BEGIN SELECT RAISE(ABORT, 'fallo de prueba'); END");
try {
    gestaloGuardarReserva($pdo, 1, 3000, $falloExtras, $antesFallo);
    throw new RuntimeException('No detectó el fallo al guardar el cargo.');
} catch (PDOException $e) {
    comprobarReserva(!$pdo->inTransaction()
        && (int) $pdo->query('SELECT COUNT(*) FROM vw_gestalo_estancias')->fetchColumn() === $conteoReservas
        && (int) $pdo->query('SELECT COUNT(*) FROM vw_gestalo_huespedes')->fetchColumn() === $conteoHuespedes,
        'Un fallo de cargo no revirtió la reserva y el acompañante nuevo.');
}
$pdo->exec('DROP TRIGGER fallo_extra');
try {
    $invalida = $conExtras;
    $invalida['acompanantes'][0]['idHuesped'] = '1';
    $invalida['acompanantes'][0]['estadoVetado'] = $estadoTitular;
    gestaloDatosReserva($pdo, 1, 3000, array_replace($invalida, [
        'fechaEntrada' => $fecha(610), 'fechaSalida' => $fecha(613), 'cargosExtra' => [],
    ]));
    throw new RuntimeException('Acepta al titular como acompañante.');
} catch (DomainException $e) {
    comprobarReserva($e->getMessage() !== '', 'No informó el acompañante duplicado.');
}
try {
    gestaloValidarExtrasReserva(['cargosExtra' => [
        ['importe' => '10', 'descripcion' => '', 'noches' => [$fecha(603)]],
    ]], [$fecha(600), $fecha(601), $fecha(602)], 30000);
    throw new RuntimeException('Acepta un cargo fuera de las noches reservadas.');
} catch (InvalidArgumentException $e) {
    comprobarReserva($e->getMessage() !== '', 'No informó la noche inválida.');
}
$modificarExtras = formularioLocalReserva([
    'previstoCheckIn' => $reservaExtras['previstoCheckIn'],
    'previstoCheckOut' => (new DateTimeImmutable($reservaExtras['previstoCheckOut'], new DateTimeZone('UTC')))
        ->modify('-1 day')->format('Y-m-d H:i:s'),
    'checkIn' => null, 'checkOut' => null,
]);
$_POST = $modificarExtras + ['idEstancia' => (string) $idExtras, 'csrf' => $_SESSION['csrf']];
$pdo->exec('UPDATE vw_gestalo_configuracion_empresa SET confirmarAcciones=0 WHERE idEmpresa=1');
$decisionRecorte = gestaloLeerDecision('reservas_modificar', 1, $_SESSION['csrf']);
comprobarReserva(!gestaloConfirmarProcesamiento($decisionRecorte, $pdo, 'reservas_modificar', 1, 'Empresa')
    && $decisionRecorte['pendiente'] !== null, 'No exigió confirmación al retirar una noche con cargo.');
$_POST = ['csrf' => $_SESSION['csrf'], 'empresa' => '1', 'gestalo_token' => $decisionRecorte['pendiente']['token'], 'gestalo_decision' => 'aceptar'];
$decisionRecorte = gestaloLeerDecision('reservas_modificar', 1, $_SESSION['csrf']);
comprobarReserva(gestaloConfirmarProcesamiento($decisionRecorte, $pdo, 'reservas_modificar', 1, 'Empresa'),
    'No aceptó la confirmación de cargos retirados.');
$cambios = gestaloFechasUtcModificacion($decisionRecorte['datos'], $reservaExtras) + [
    'opcionTarifa' => $decisionRecorte['datos']['opcionTarifa'], 'precioManual' => $decisionRecorte['datos']['precioManual'],
];
gestaloModificarReserva($pdo, 1, $idExtras, $cambios, $decisionRecorte['antes']);
comprobarReserva(gestaloBuscarReserva($pdo, 1, $idExtras)['totalReserva'] === '213.25'
    && gestaloCargosExtraReserva($pdo, 1, $idExtras)[0]['noches'] === [$fecha(600)],
    'No conservó correctamente los cargos de las noches restantes.');
$reservaDespuesRecorte = gestaloBuscarReserva($pdo, 1, $idExtras);
$nochesReserva = gestaloFechasNochesReserva(
    $reservaDespuesRecorte['previstoCheckIn'],
    $reservaDespuesRecorte['previstoCheckOut'],
    $reservaDespuesRecorte['zonaHoraria']
);
$cargosNuevos = [['importe' => '2.50', 'descripcion' => 'Cama supletoria', 'noches' => [$nochesReserva[1]]]];
$datosAgregarCargo = [
    'previstoCheckIn' => $reservaDespuesRecorte['previstoCheckIn'],
    'previstoCheckOut' => $reservaDespuesRecorte['previstoCheckOut'],
    'checkIn' => null, 'checkOut' => null,
];
$_POST = formularioLocalReserva($datosAgregarCargo) + [
    'idEstancia' => (string) $idExtras,
    'csrf' => $_SESSION['csrf'],
    'cargosExtraNuevos' => json_encode($cargosNuevos, JSON_THROW_ON_ERROR),
];
$decisionCargoNuevo = gestaloLeerDecision('reservas_modificar', 1, $_SESSION['csrf']);
comprobarReserva(!gestaloConfirmarProcesamiento($decisionCargoNuevo, $pdo, 'reservas_modificar', 1, 'Empresa')
    && $decisionCargoNuevo['pendiente'] !== null
    && in_array('PEN 2.50 — Cama supletoria · ' . $nochesReserva[1],
        array_column($decisionCargoNuevo['pendiente']['detalles'], 'nuevo'), true),
    'Agregar un cargo debe exigir confirmación y mostrar su importe y noches, aunque las confirmaciones estén desactivadas.');
$datosCargoSinRevision = gestaloFechasUtcModificacion($decisionCargoNuevo['pendiente']['datos'], $reservaDespuesRecorte)
    + $decisionCargoNuevo['pendiente']['datos'];
try {
    gestaloModificarReserva($pdo, 1, $idExtras, $datosCargoSinRevision);
    throw new RuntimeException('Se guardó un cargo nuevo sin revisión.');
} catch (DomainException $e) {
    comprobarReserva(str_contains($e->getMessage(), 'Confirma los cargos extra')
        && gestaloBuscarReserva($pdo, 1, $idExtras)['totalReserva'] === '213.25',
        'El servicio debe impedir guardar cargos nuevos sin confirmación.');
}
$_POST = [
    'csrf' => $_SESSION['csrf'], 'empresa' => '1',
    'gestalo_token' => $decisionCargoNuevo['pendiente']['token'],
    'gestalo_decision' => 'aceptar',
];
$decisionCargoNuevo = gestaloLeerDecision('reservas_modificar', 1, $_SESSION['csrf']);
comprobarReserva(gestaloConfirmarProcesamiento($decisionCargoNuevo, $pdo, 'reservas_modificar', 1, 'Empresa'),
    'No se pudo aceptar la confirmación del cargo nuevo.');
$datosCargoConfirmado = gestaloFechasUtcModificacion($decisionCargoNuevo['datos'], $reservaDespuesRecorte)
    + $decisionCargoNuevo['datos'];
gestaloModificarReserva($pdo, 1, $idExtras, $datosCargoConfirmado, $decisionCargoNuevo['antes']);
$cargosDespuesAgregar = gestaloCargosExtraReserva($pdo, 1, $idExtras);
$cargoGuardado = array_values(array_filter($cargosDespuesAgregar,
    static fn(array $cargo): bool => $cargo['descripcion'] === 'Cama supletoria'));
comprobarReserva(gestaloBuscarReserva($pdo, 1, $idExtras)['totalReserva'] === '215.75'
    && count($cargosDespuesAgregar) === 3
    && count($cargoGuardado) === 1
    && $cargoGuardado[0]['noches'] === [$nochesReserva[1]],
    'La modificación debe guardar el cargo nuevo en las noches elegidas y actualizar el total.');

echo "Reservas SQLite: OK\n";
