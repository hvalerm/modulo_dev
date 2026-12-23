<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/confirmaciones.php';
require_once __DIR__ . '/../Modulos/GESTALO/Configuracion/util/interacciones.php';

function comprobarPersonal(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

class PdoPersonalPrueba extends PDO
{
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare($query === 'CALL sp_gestalo_bloquear_empresa(?)'
            ? 'SELECT idEmpresa FROM vw_gestalo_empresas WHERE idEmpresa = ?' : $query, $options);
    }
}

$pdo = new PdoPersonalPrueba('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE vw_gestalo_empresas (idEmpresa INTEGER PRIMARY KEY)');
$pdo->exec('INSERT INTO vw_gestalo_empresas VALUES (1)');
$pdo->exec('CREATE TABLE vw_gestalo_configuracion_empresa (idEmpresa INTEGER, confirmarAcciones INTEGER)');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SESSION = ['csrf' => str_repeat('c', 64)];
$csrf = $_SESSION['csrf'];
$datos = [
    'nombres' => 'Ana', 'apellidos' => 'Prueba',
    'tipoDocumento' => 'PAS - República Democrática del Congo', 'numeroDocumento' => '123',
    'fechaNacimiento' => '', 'nacionalidad' => 'Peruana - Perú',
    'telefono' => '', 'correo' => '', 'direccion' => '',
];
$_POST = $datos + ['csrf' => $csrf, 'empresa' => '1'];
$estado = gestaloLeerDecision('personal_crear', 1, $csrf);
comprobarPersonal(!gestaloConfirmarProcesamiento($estado, $pdo, 'personal_crear', 1, 'Empresa'),
    'Crear debe solicitar confirmación.');
comprobarPersonal($estado['pendiente']['titulo'] === 'Crear personal'
    && $estado['pendiente']['datos']['tipoDocumento'] === $datos['tipoDocumento']
    && $estado['pendiente']['datos']['nacionalidad'] === $datos['nacionalidad'],
    'La confirmación no conserva los datos completos.');
$token = $estado['pendiente']['token'];
$_POST = ['csrf' => $csrf, 'empresa' => '2', 'gestalo_token' => $token, 'gestalo_decision' => 'aceptar'];
comprobarPersonal(gestaloLeerDecision('personal_crear', 2, $csrf)['error'] !== '',
    'Una empresa distinta puede aceptar la confirmación.');
$_POST = ['csrf' => $csrf, 'empresa' => '1', 'gestalo_token' => $token, 'gestalo_decision' => 'aceptar'];
comprobarPersonal(gestaloLeerDecision('huesped_crear', 1, $csrf)['error'] !== '',
    'Otra acción puede aceptar la confirmación.');
$_POST = ['csrf' => $csrf, 'empresa' => '1', 'gestalo_token' => $token, 'gestalo_decision' => 'cancelar'];
$cancelada = gestaloLeerDecision('personal_crear', 1, $csrf);
comprobarPersonal($cancelada['cancelada'] && $_POST['nombres'] === 'Ana', 'Cancelar pierde los datos.');

$_POST = $datos + ['csrf' => $csrf, 'empresa' => '1'];
$estado = gestaloLeerDecision('personal_crear', 1, $csrf);
gestaloConfirmarProcesamiento($estado, $pdo, 'personal_crear', 1, 'Empresa');
$token = $estado['pendiente']['token'];
$_POST = ['csrf' => $csrf, 'empresa' => '1', 'gestalo_token' => $token, 'gestalo_decision' => 'aceptar'];
$aceptada = gestaloLeerDecision('personal_crear', 1, $csrf);
comprobarPersonal(gestaloConfirmarProcesamiento($aceptada, $pdo, 'personal_crear', 1, 'Empresa'),
    'No se pudo aceptar la confirmación.');
$_POST = ['csrf' => $csrf, 'empresa' => '1', 'gestalo_token' => $token, 'gestalo_decision' => 'aceptar'];
comprobarPersonal(gestaloLeerDecision('personal_crear', 1, $csrf)['error'] !== '', 'Se reutilizó el token.');

foreach (['nombres' => '', 'tipoDocumento' => 'inventado', 'correo' => ['alterado']] as $campo => $invalido) {
    $_POST = array_replace($datos, [$campo => $invalido]);
    try {
        gestaloDatosConfirmacion($pdo, 'personal_crear', 1, 'Empresa');
        throw new RuntimeException('Se aceptó un campo inválido: ' . $campo);
    } catch (InvalidArgumentException $e) {
        comprobarPersonal($e->getMessage() !== '', 'La validación no informa el error.');
    }
}
$_POST = $datos;
try {
    gestaloDatosConfirmacion($pdo, 'personal_crear', 2, 'Otra empresa');
    throw new RuntimeException('Se aceptó una empresa no inicializada.');
} catch (DomainException $e) {
    comprobarPersonal($e->getMessage() !== '', 'No se informó la empresa inexistente.');
}
echo "Personal: validación y confirmación correctas.\n";

$pdo->exec('CREATE TABLE vw_gestalo_personal (idPersonal INTEGER PRIMARY KEY, idEmpresa INTEGER,
    nombres TEXT, apellidos TEXT, tipoDocumento TEXT, numeroDocumento TEXT, habilitado INTEGER, eliminado INTEGER,
    fechaNacimiento TEXT, nacionalidad TEXT, telefono TEXT, correo TEXT, direccion TEXT)');
$pdo->exec("INSERT INTO vw_gestalo_personal (idPersonal, idEmpresa, nombres, apellidos, tipoDocumento, numeroDocumento, habilitado, eliminado) VALUES
    (1, 1, 'Ana', 'Prueba', 'DNI - Perú', '123', 1, 0),
    (2, 1, 'Luis', 'Otro', 'DNI - Perú', '456', 0, 0),
    (3, 1, 'Eliminado', 'Prueba', 'DNI - Perú', '789', 1, 1),
    (4, 2, 'Ajeno', 'Prueba', 'DNI - Perú', '000', 1, 0)");
comprobarPersonal(count(gestaloListarPersonal($pdo, 1)) === 2
    && count(gestaloListarPersonal($pdo, 1, 'Luis', '456')) === 1
    && count(gestaloListarPersonal($pdo, 1, 'Ajeno')) === 0,
    'El listado no respeta filtros, empresa o eliminación.');
comprobarPersonal(array_column(gestaloListarPersonal($pdo, 1, '', '', true, 'eliminado'), 'nombres') === ['Eliminado']
    && array_column(gestaloListarPersonal($pdo, 1, '', '', true, 'inhabilitado'), 'nombres') === ['Luis']
    && array_column(gestaloListarPersonal($pdo, 1, 'Ana', '123', true, 'habilitado'), 'nombres') === ['Ana']
    && count(gestaloListarPersonal($pdo, 1, '', '', true)) === 3,
    'El listado administrativo no respeta el estado, los filtros o la empresa.');
$personalListado = array_column(gestaloListarPersonal($pdo, 1), null, 'nombres');
comprobarPersonal(array_keys($personalListado) === ['Luis', 'Ana']
    && (int) $personalListado['Luis']['habilitado'] === 0
    && $personalListado['Luis']['numeroDocumento'] === '456',
    'Listar personal no incluye inhabilitados o incluye registros ajenos o eliminados.');
$_POST = ['idPersonal' => '1', 'habilitado' => '0', 'csrf' => $csrf, 'empresa' => '1'];
$estado = gestaloLeerDecision('personal_habilitar', 1, $csrf);
comprobarPersonal(!gestaloConfirmarProcesamiento($estado, $pdo, 'personal_habilitar', 1, 'Empresa')
    && $estado['pendiente']['titulo'] === 'Inhabilitar personal'
    && (int) $pdo->query('SELECT habilitado FROM vw_gestalo_personal WHERE idPersonal = 1')->fetchColumn() === 1,
    'Inhabilitar debe pedir confirmación sin escribir.');
$token = $estado['pendiente']['token'];
$_POST = ['csrf' => $csrf, 'empresa' => '1', 'gestalo_token' => $token, 'gestalo_decision' => 'cancelar'];
$cancelada = gestaloLeerDecision('personal_habilitar', 1, $csrf);
comprobarPersonal($cancelada['cancelada']
    && (int) $pdo->query('SELECT habilitado FROM vw_gestalo_personal WHERE idPersonal = 1')->fetchColumn() === 1,
    'Cancelar modificó el estado.');
$_POST = ['idPersonal' => '2', 'habilitado' => '1'];
$habilitar = gestaloDatosConfirmacion($pdo, 'personal_habilitar', 1, 'Empresa');
comprobarPersonal($habilitar['titulo'] === 'Habilitar personal' && !$habilitar['sinCambios']
    && $habilitar['antes']['habilitado'] === '0', 'No se prepara la habilitación de personal inhabilitado.');
$_POST = ['idPersonal' => '1', 'habilitado' => '2'];
try {
    gestaloDatosConfirmacion($pdo, 'personal_habilitar', 1, 'Empresa');
    throw new RuntimeException('Se aceptó un estado inválido.');
} catch (InvalidArgumentException $e) {
    comprobarPersonal($e->getMessage() !== '', 'No se informó el estado inválido.');
}
foreach ([['idPersonal' => '3', 'habilitado' => '0'], ['idPersonal' => '4', 'habilitado' => '0']] as $invalido) {
    $_POST = $invalido;
    try {
        gestaloDatosConfirmacion($pdo, 'personal_habilitar', 1, 'Empresa');
        throw new RuntimeException('Se aceptó personal eliminado o de otra empresa.');
    } catch (DomainException $e) {
        comprobarPersonal($e->getMessage() !== '', 'No se informó el rechazo.');
    }
}
$_POST = ['idPersonal' => '1', 'habilitado' => '0', 'csrf' => $csrf, 'empresa' => '1'];
$estado = gestaloLeerDecision('personal_habilitar', 1, $csrf);
gestaloConfirmarProcesamiento($estado, $pdo, 'personal_habilitar', 1, 'Empresa');
$token = $estado['pendiente']['token'];
$_POST = ['csrf' => $csrf, 'empresa' => '1', 'gestalo_token' => $token, 'gestalo_decision' => 'aceptar'];
$aceptada = gestaloLeerDecision('personal_habilitar', 1, $csrf);
$pdo->exec("UPDATE vw_gestalo_personal SET nombres = 'Cambio' WHERE idPersonal = 1");
try {
    gestaloConfirmarProcesamiento($aceptada, $pdo, 'personal_habilitar', 1, 'Empresa');
    throw new RuntimeException('Se aceptó una confirmación obsoleta.');
} catch (DomainException $e) {
    comprobarPersonal(str_contains($e->getMessage(), 'cambiaron'), 'No se informó el cambio concurrente.');
}
echo "Personal: listado y confirmación de estado correctos.\n";

$_POST = ['idPersonal' => '1', 'nombres' => 'Ana', 'apellidos' => 'Prueba',
    'tipoDocumento' => 'DNI - Perú', 'numeroDocumento' => '123', 'fechaNacimiento' => '',
    'nacionalidad' => '', 'telefono' => '', 'correo' => '', 'direccion' => ''] + ['csrf' => $csrf, 'empresa' => '1'];
$estado = gestaloLeerDecision('personal_actualizar', 1, $csrf);
comprobarPersonal(!gestaloConfirmarProcesamiento($estado, $pdo, 'personal_actualizar', 1, 'Empresa')
    && $estado['pendiente']['antes']['nombres'] === 'Cambio'
    && $estado['pendiente']['datos']['nombres'] === 'Ana',
    'Actualizar debe mostrar los datos anteriores y nuevos sin escribir.');
$token = $estado['pendiente']['token'];
$_POST = ['csrf' => $csrf, 'empresa' => '1', 'gestalo_token' => $token, 'gestalo_decision' => 'cancelar'];
$cancelada = gestaloLeerDecision('personal_actualizar', 1, $csrf);
comprobarPersonal($cancelada['cancelada'] && $_POST['nombres'] === 'Ana'
    && $pdo->query('SELECT nombres FROM vw_gestalo_personal WHERE idPersonal = 1')->fetchColumn() === 'Cambio',
    'Cancelar actualización no conserva los datos o modifica el registro.');
$_POST = $cancelada['datos'] + ['csrf' => $csrf, 'empresa' => '1'];
$estado = gestaloLeerDecision('personal_actualizar', 1, $csrf);
gestaloConfirmarProcesamiento($estado, $pdo, 'personal_actualizar', 1, 'Empresa');
$token = $estado['pendiente']['token'];
$_POST = ['csrf' => $csrf, 'empresa' => '1', 'gestalo_token' => $token, 'gestalo_decision' => 'aceptar'];
$aceptada = gestaloLeerDecision('personal_actualizar', 1, $csrf);
$pdo->exec("UPDATE vw_gestalo_personal SET telefono = '987' WHERE idPersonal = 1");
try {
    gestaloConfirmarProcesamiento($aceptada, $pdo, 'personal_actualizar', 1, 'Empresa');
    throw new RuntimeException('Se aceptó una edición obsoleta.');
} catch (DomainException $e) {
    comprobarPersonal(str_contains($e->getMessage(), 'cambiaron'), 'No se informó la edición concurrente.');
}
$_POST = $cancelada['datos'];
$_POST['idPersonal'] = '4';
try {
    gestaloDatosConfirmacion($pdo, 'personal_actualizar', 1, 'Empresa');
    throw new RuntimeException('Se permitió editar personal de otra empresa.');
} catch (DomainException $e) {
    comprobarPersonal($e->getMessage() !== '', 'No se informó el rechazo por empresa.');
}
$pdo->exec("UPDATE vw_gestalo_personal SET tipoDocumento = 'ANTIGUO', nacionalidad = 'PE' WHERE idPersonal = 1");
$_POST = $cancelada['datos'];
$_POST['tipoDocumento'] = 'ANTIGUO';
$_POST['nacionalidad'] = 'PE';
$anterior = gestaloDatosConfirmacion($pdo, 'personal_actualizar', 1, 'Empresa');
comprobarPersonal($anterior['datos']['tipoDocumento'] === 'ANTIGUO' && $anterior['datos']['nacionalidad'] === 'PE',
    'No se conservaron los valores antiguos del mismo registro.');
$_POST['idPersonal'] = '2';
try {
    gestaloDatosConfirmacion($pdo, 'personal_actualizar', 1, 'Empresa');
    throw new RuntimeException('Se asignaron valores antiguos de otra persona.');
} catch (InvalidArgumentException $e) {
    comprobarPersonal($e->getMessage() !== '', 'No se informó el rechazo de valores antiguos.');
}
echo "Personal: confirmación y aislamiento de actualización correctos.\n";

$pdo->exec('CREATE TABLE vw_gestalo_personal_tarea (idTarea INTEGER PRIMARY KEY AUTOINCREMENT, idEmpresa INTEGER,
    idPersonal INTEGER, idEstancia INTEGER, fechaYHora TEXT, titulo TEXT, descripcion TEXT, prioridad INTEGER,
    tipoDestino TEXT, idDestino INTEGER, estado TEXT, eliminado INTEGER)');
$pdo->exec("INSERT INTO vw_gestalo_personal_tarea
    (idTarea, idEmpresa, idPersonal, idEstancia, fechaYHora, titulo, descripcion, prioridad, tipoDestino, idDestino, estado, eliminado) VALUES
    (1, 1, 1, 10, '2026-12-10 10:00:00', NULL, 'Limpiar', 1, 'reserva', 10, 'pendiente', 0),
    (2, 1, 1, 11, '2026-12-11 10:00:00', NULL, 'Revisar', 1, 'reserva', 11, 'en proceso', 0),
    (3, 1, 1, 12, '2026-12-12 10:00:00', NULL, 'Terminada', 1, 'reserva', 12, 'completada', 0),
    (4, 1, 1, 13, '2026-12-13 10:00:00', NULL, 'Eliminada', 1, 'reserva', 13, 'pendiente', 1)");
$pdo->exec('CREATE TABLE vw_gestalo_personal_vacaciones (
    idVacacion INTEGER PRIMARY KEY, idEmpresa INTEGER, idPersonal INTEGER,
    fechaInicio TEXT, fechaFin TEXT, motivo TEXT, estado TEXT DEFAULT \'pendiente\',
    comentarioRevision TEXT, fechaRevision TEXT, eliminado INTEGER DEFAULT 0, fechaEliminacion TEXT)');
$pdo->exec('CREATE TABLE vw_gestalo_personal_turnos (
    idTurno INTEGER PRIMARY KEY, idEmpresa INTEGER, idPersonal INTEGER,
    idAlojamiento INTEGER, inicio TEXT, fin TEXT, descripcion TEXT,
    estado TEXT DEFAULT \'pendiente\', eliminado INTEGER DEFAULT 0, fechaEliminacion TEXT)');
$pdo->exec('CREATE TABLE vw_gestalo_personal_faltas (
    idFalta INTEGER PRIMARY KEY, idEmpresa INTEGER, idPersonal INTEGER,
    fechaInicio TEXT, fechaFin TEXT, motivo TEXT, eliminado INTEGER DEFAULT 0, fechaEliminacion TEXT)');
$pdo->exec('CREATE TABLE vw_gestalo_alojamientos (
    idAlojamiento INTEGER PRIMARY KEY, idEmpresa INTEGER, nombreAlojamiento TEXT, eliminado INTEGER DEFAULT 0)');
$pdo->exec('CREATE TABLE logs_gestalo (
    idLog INTEGER PRIMARY KEY, idEmpresa INTEGER, entidad TEXT, operacion TEXT,
    fecha TEXT, datosAnteriores TEXT, datosNuevos TEXT)');
$pdo->exec("INSERT INTO logs_gestalo VALUES
    (1, 1, 'personal', 'UPDATE', '2026-12-18 10:00:00.000000',
     '{\"nombres\":\"Ana\",\"habilitado\":\"1\"}', '{\"nombres\":\"Ana\",\"habilitado\":\"0\"}'),
    (2, 1, 'personal_tarea', 'UPDATE', '2026-12-18 11:00:00.000000',
     '{\"idTarea\":\"1\",\"idPersonal\":\"1\"}', '{\"idTarea\":\"1\",\"idPersonal\":\"2\"}'),
    (3, 1, 'personal_vacaciones', 'INSERT', '2026-12-18 12:00:00.000000',
     NULL, '{\"idVacacion\":\"1\",\"estado\":\"pendiente\"}')");
$historialPersonal = gestaloListarHistorialPersonal($pdo, 1, 'personal', 'Ana');
$historialTareas = gestaloListarHistorialPersonal($pdo, 1, 'tareas', 'Tarea');
$historialVacaciones = gestaloListarHistorialPersonal($pdo, 1, 'vacaciones', '', '2026-12-18', '2026-12-18');
comprobarPersonal(count($historialPersonal) === 1
    && count($historialTareas) === 1
    && count($historialVacaciones) === 1,
    'El historial no separa ni filtra correctamente las categorías.');
$situacionPorId = array_column(gestaloListarSituacionPersonal($pdo, 1), null, 'idPersonal');
comprobarPersonal((int) $situacionPorId['1']['tareasActivas'] === 2
    && $situacionPorId['1']['situacion'] === 'ocupado',
    'Situación actual no cuenta las tareas activas.');
$idTurno = gestaloCrearTurnoPersonal($pdo, 1, 1, null,
    '2026-12-20T08:00', '2026-12-20T12:00', 'Recepción');
comprobarPersonal($idTurno >= 1
    && count(gestaloListarTurnosPersonal($pdo, 1, 'Recepción')) === 1,
    'No se crea o lista el turno general.');
try {
    gestaloCrearTurnoPersonal($pdo, 1, 1, null,
        '2026-12-20T11:00', '2026-12-20T13:00', 'Solapado');
    throw new RuntimeException('Se aceptó un turno solapado.');
} catch (DomainException $e) {
    comprobarPersonal(str_contains($e->getMessage(), 'solapa'), 'No se informó el solapamiento de turnos.');
}
$turno = gestaloBuscarTurnoPersonal($pdo, 1, $idTurno);
gestaloActualizarTurnoPersonal($pdo, 1, $idTurno, 1, null,
    '2026-12-20T08:30', '2026-12-20T12:30', 'Recepción actualizada', $turno);
comprobarPersonal(str_contains((string) gestaloBuscarTurnoPersonal($pdo, 1, $idTurno)['descripcion'], 'actualizada'),
    'No se actualizó el turno.');
$turno = gestaloBuscarTurnoPersonal($pdo, 1, $idTurno);
gestaloAnularTurnoPersonal($pdo, 1, $idTurno, $turno);
comprobarPersonal((int) $pdo->query('SELECT eliminado FROM vw_gestalo_personal_turnos WHERE idTurno = ' . $idTurno)->fetchColumn() === 1,
    'No se anuló lógicamente el turno.');
$idVacacion = gestaloCrearVacacionPersonal($pdo, 1, 2, '2026-12-20', '2026-12-25', 'Descanso');
comprobarPersonal((int) $idVacacion >= 1
    && count(gestaloListarVacacionesPersonal($pdo, 1, '', 'aprobada')) === 1,
    'No se crean o listan las vacaciones registradas.');
$vacacion = gestaloBuscarVacacionPersonal($pdo, 1, $idVacacion);
comprobarPersonal($vacacion['estado'] === 'aprobada' && $vacacion['fechaRevision'] !== null,
    'Las vacaciones registradas no quedan autorizadas con fecha de revisión.');
$pdo->exec('UPDATE vw_gestalo_personal_vacaciones SET estado = \'pendiente\', fechaRevision = NULL
    WHERE idVacacion = ' . (int) $idVacacion);
$vacacion = gestaloBuscarVacacionPersonal($pdo, 1, $idVacacion);
gestaloRevisarVacacionPersonal($pdo, 1, $idVacacion, 'aprobada', 'Periodo autorizado', $vacacion);
$vacacionAprobada = gestaloBuscarVacacionPersonal($pdo, 1, $idVacacion);
comprobarPersonal($vacacionAprobada['estado'] === 'aprobada',
    'No se aprobó la solicitud de vacaciones.');
try {
    gestaloCrearVacacionPersonal($pdo, 1, 2, '2026-12-23', '2026-12-24', 'Solapada');
    throw new RuntimeException('Se aceptó una solicitud de vacaciones solapada.');
} catch (DomainException $e) {
    comprobarPersonal(str_contains($e->getMessage(), 'solapa'), 'No se informó el solapamiento.');
}
gestaloAnularVacacionPersonal($pdo, 1, $idVacacion, $vacacionAprobada);
comprobarPersonal((int) $pdo->query('SELECT eliminado FROM vw_gestalo_personal_vacaciones WHERE idVacacion = ' . $idVacacion)->fetchColumn() === 1,
    'No se anuló lógicamente la solicitud de vacaciones.');
$tareasListado = gestaloListarTareasPersonal($pdo, 1, '', 'pendiente');
comprobarPersonal(count($tareasListado) === 1 && $tareasListado[0]['idTarea'] === '1',
    'El listado de tareas no filtra correctamente.');
comprobarPersonal(count(gestaloListarTareasPersonal($pdo, 1, '', '', '2026-12-11', '2026-12-11')) === 1,
    'El listado de tareas no filtra correctamente por fechas.');
$datosNuevaTarea = gestaloValidarDatosCrearTareaPersonal(
    'Revisión preventiva',
    'Revisar ventilación',
    'reserva',
    10,
    '2026-12-10'
);
comprobarPersonal(
    $datosNuevaTarea['fecha'] === '2026-12-10'
    && $datosNuevaTarea['tipoDestino'] === 'reserva',
    'No se validan correctamente la fecha y el vínculo de la tarea.'
);
comprobarPersonal($datosNuevaTarea['titulo'] === 'Revisión preventiva',
    'No se conserva el título separado de la descripción.');
foreach (['', str_repeat('x', 151)] as $tituloInvalido) {
    try {
        gestaloValidarDatosCrearTareaPersonal($tituloInvalido, 'Descripción', 'reserva', 10, '2026-12-10');
        throw new RuntimeException('Se aceptó un título vacío o demasiado largo.');
    } catch (InvalidArgumentException $e) {
        comprobarPersonal(str_contains($e->getMessage(), 'título'), 'No se informó el error del título.');
    }
}
$idNuevaTarea = gestaloCrearTareaPersonal($pdo, 1, 1, $datosNuevaTarea);
$filaNuevaTarea = $pdo->query('SELECT * FROM vw_gestalo_personal_tarea WHERE idTarea = ' . $idNuevaTarea)->fetch(PDO::FETCH_ASSOC);
comprobarPersonal(
    is_array($filaNuevaTarea)
    && $filaNuevaTarea['titulo'] === 'Revisión preventiva'
    && $filaNuevaTarea['descripcion'] === 'Revisar ventilación'
    && (int) $filaNuevaTarea['prioridad'] === 2
    && $filaNuevaTarea['fechaYHora'] === '2026-12-10 00:00:00'
    && $filaNuevaTarea['tipoDestino'] === 'reserva',
    'Asignar tarea no guarda la fecha, prioridad secuencial y vínculo.'
);
$pdo->exec('UPDATE vw_gestalo_personal_tarea SET eliminado = 1 WHERE idTarea = ' . $idNuevaTarea);
$idSiguienteTarea = gestaloCrearTareaPersonal($pdo, 1, 1, $datosNuevaTarea);
$filaSiguienteTarea = $pdo->query('SELECT prioridad FROM vw_gestalo_personal_tarea WHERE idTarea = ' . $idSiguienteTarea)->fetchColumn();
comprobarPersonal((int) $filaSiguienteTarea === 3,
    'La prioridad debe continuar aumentando aunque una tarea anterior haya sido anulada.');
$pdo->exec('UPDATE vw_gestalo_personal_tarea SET eliminado = 1 WHERE idTarea = ' . $idSiguienteTarea);
$datosOtraFecha = gestaloValidarDatosCrearTareaPersonal('Inspección', 'Otra tarea', 'reserva', 10, '2026-12-11');
$idOtraFecha = gestaloCrearTareaPersonal($pdo, 1, 1, $datosOtraFecha);
$prioridadOtraFecha = $pdo->query('SELECT prioridad FROM vw_gestalo_personal_tarea WHERE idTarea = ' . $idOtraFecha)->fetchColumn();
comprobarPersonal((int) $prioridadOtraFecha === 2,
    'La prioridad debe iniciar en 1 y aumentar por separado para cada fecha.');
$pdo->exec('UPDATE vw_gestalo_personal_tarea SET eliminado = 1 WHERE idTarea = ' . $idOtraFecha);
$datosFechaNueva = gestaloValidarDatosCrearTareaPersonal('Limpieza', 'Tarea de nueva fecha', 'reserva', 10, '2026-12-20');
$idFechaNueva = gestaloCrearTareaPersonal($pdo, 1, 1, $datosFechaNueva);
$prioridadInicial = $pdo->query('SELECT prioridad FROM vw_gestalo_personal_tarea WHERE idTarea = ' . $idFechaNueva)->fetchColumn();
comprobarPersonal((int) $prioridadInicial === 1,
    'La primera tarea de una fecha debe comenzar con prioridad 1.');
$pdo->exec('UPDATE vw_gestalo_personal_tarea SET eliminado = 1 WHERE idTarea = ' . $idFechaNueva);
try {
    gestaloValidarDatosCrearTareaPersonal('Título', 'Otra tarea', 'reserva', 10, '2026-12-21T09:30');
    throw new RuntimeException('Se aceptó una hora en la fecha de la tarea.');
} catch (InvalidArgumentException $e) {
    comprobarPersonal($e->getMessage() !== '', 'No se informó que la fecha debe ser válida y sin hora.');
}
comprobarPersonal(count(gestaloListarVacacionesPersonal($pdo, 1, '', '', '2026-12-22', '2026-12-30')) === 1,
    'El listado de vacaciones no filtra correctamente por solapamiento de fechas.');
$_POST = ['idTarea' => '1', 'idPersonal' => '2', 'csrf' => $csrf, 'empresa' => '1'];
$asignacion = gestaloDatosConfirmacion($pdo, 'personal_tarea_asignar', 1, 'Empresa');
comprobarPersonal($asignacion['titulo'] === 'Asignar tarea'
    && $asignacion['datos']['idPersonal'] === '2',
    'No se prepara correctamente la asignación de tareas.');
gestaloCambiarAsignacionTareaPersonal($pdo, 1, 1, 2, $asignacion['antes']);
comprobarPersonal((int) $pdo->query('SELECT idPersonal FROM vw_gestalo_personal_tarea WHERE idTarea = 1')->fetchColumn() === 2,
    'No se cambió la asignación de la tarea.');
$asignacionActual = gestaloBuscarTareaPersonal($pdo, 1, 1);
gestaloCambiarAsignacionTareaPersonal($pdo, 1, 1, 1, $asignacionActual);
$_POST = ['idTarea' => '2', 'csrf' => $csrf, 'empresa' => '1'];
$anulacion = gestaloDatosConfirmacion($pdo, 'personal_tarea_anular', 1, 'Empresa');
gestaloAnularTareaPersonal($pdo, 1, 2, $anulacion['antes']);
comprobarPersonal((int) $pdo->query('SELECT eliminado FROM vw_gestalo_personal_tarea WHERE idTarea = 2')->fetchColumn() === 1,
    'No se anuló lógicamente la tarea.');
$pdo->exec('UPDATE vw_gestalo_personal_tarea SET eliminado = 0 WHERE idTarea = 2');
$situacion = gestaloListarSituacionPersonal($pdo, 1);
$situacionPorId = array_column($situacion, null, 'idPersonal');
comprobarPersonal((int) $situacionPorId['1']['tareasActivas'] === 2
    && $situacionPorId['1']['situacion'] === 'ocupado'
    && $situacionPorId['2']['situacion'] === 'inhabilitado'
    && count(gestaloListarSituacionPersonal($pdo, 1, 'Luis', 'inhabilitado')) === 1
    && count(gestaloListarSituacionPersonal($pdo, 1, '', 'sin_asignar')) === 0,
    'Situación actual no calcula estados o aislamiento correctamente.');
$asignaciones = ['1' => '2', '2' => ''];
$preparacion = gestaloPrepararEliminacionPersonal($pdo, 1, 1, $asignaciones);
comprobarPersonal(count($preparacion['tareas']) === 2 && $preparacion['destinos'][2]['habilitado'] === '0',
    'No se seleccionaron únicamente tareas activas y el destino inhabilitado.');
comprobarPersonal(gestaloPrepararEliminacionPersonal($pdo, 1, 2, [])['tareas'] === [],
    'No se permite confirmar una eliminación sin tareas activas.');
foreach ([['1' => '2'], ['1' => '1', '2' => ''], ['1' => '4', '2' => ''], ['1' => '3', '2' => '']] as $invalida) {
    try {
        gestaloPrepararEliminacionPersonal($pdo, 1, 1, $invalida);
        throw new RuntimeException('Se aceptó una asignación incompleta o un destino inválido.');
    } catch (DomainException | InvalidArgumentException $e) {
        comprobarPersonal($e->getMessage() !== '', 'No se informó la asignación inválida.');
    }
}
$_POST = ['idPersonal' => '1', 'asignaciones' => $asignaciones, 'csrf' => $csrf, 'empresa' => '1'];
$estado = gestaloLeerDecision('personal_eliminar', 1, $csrf);
comprobarPersonal(!gestaloConfirmarProcesamiento($estado, $pdo, 'personal_eliminar', 1, 'Empresa'),
    'Eliminar no pidió confirmación.');
$detalles = json_encode($estado['pendiente']['detalles'], JSON_UNESCAPED_UNICODE);
comprobarPersonal(str_contains($detalles, 'INHABILITADO') && str_contains($detalles, 'se habilitará')
    && str_contains($detalles, 'Sin asignar') && str_contains($detalles, 'Limpiar') && str_contains($detalles, 'Revisar'),
    'La confirmación omite la advertencia o los destinos por tarea.');
$token = $estado['pendiente']['token'];
$_POST = ['csrf' => $csrf, 'empresa' => '1', 'gestalo_token' => $token, 'gestalo_decision' => 'cancelar'];
$cancelada = gestaloLeerDecision('personal_eliminar', 1, $csrf);
comprobarPersonal($cancelada['cancelada'] && (int) $pdo->query('SELECT eliminado FROM vw_gestalo_personal WHERE idPersonal = 1')->fetchColumn() === 0
    && (int) $pdo->query('SELECT habilitado FROM vw_gestalo_personal WHERE idPersonal = 2')->fetchColumn() === 0,
    'Cancelar eliminación modificó personal o destino.');
$_POST = ['idPersonal' => '1', 'asignaciones' => $asignaciones, 'csrf' => $csrf, 'empresa' => '1'];
$estado = gestaloLeerDecision('personal_eliminar', 1, $csrf);
gestaloConfirmarProcesamiento($estado, $pdo, 'personal_eliminar', 1, 'Empresa');
$token = $estado['pendiente']['token'];
$_POST = ['csrf' => $csrf, 'empresa' => '1', 'gestalo_token' => $token, 'gestalo_decision' => 'aceptar'];
$aceptada = gestaloLeerDecision('personal_eliminar', 1, $csrf);
$pdo->exec("UPDATE vw_gestalo_personal_tarea SET estado = 'completada' WHERE idTarea = 1");
try {
    gestaloConfirmarProcesamiento($aceptada, $pdo, 'personal_eliminar', 1, 'Empresa');
    throw new RuntimeException('Se aceptó una selección de tareas obsoleta.');
} catch (DomainException $e) {
    comprobarPersonal($e->getMessage() !== '', 'No se informó el cambio concurrente.');
}
$pdo->exec("UPDATE vw_gestalo_personal_tarea SET estado = 'pendiente' WHERE idTarea = 1");
$_POST = ['idPersonal' => '1', 'asignaciones' => $asignaciones, 'csrf' => $csrf, 'empresa' => '1'];
$estado = gestaloLeerDecision('personal_eliminar', 1, $csrf);
gestaloConfirmarProcesamiento($estado, $pdo, 'personal_eliminar', 1, 'Empresa');
$token = $estado['pendiente']['token'];
$_POST = ['csrf' => $csrf, 'empresa' => '1', 'gestalo_token' => $token, 'gestalo_decision' => 'aceptar'];
$aceptada = gestaloLeerDecision('personal_eliminar', 1, $csrf);
$pdo->exec('UPDATE vw_gestalo_personal SET habilitado = 1 WHERE idPersonal = 2');
try {
    gestaloConfirmarProcesamiento($aceptada, $pdo, 'personal_eliminar', 1, 'Empresa');
    throw new RuntimeException('Se aceptó un estado de destino obsoleto.');
} catch (DomainException $e) {
    comprobarPersonal(str_contains($e->getMessage(), 'cambiaron'), 'No se informó el estado de destino alterado.');
}
$pdo->exec('UPDATE vw_gestalo_personal SET habilitado = 0 WHERE idPersonal = 2');
ob_start();
gestaloMostrarInteracciones(null, '', null, [
    'empresa' => 1, 'idPersonal' => 1, 'nombre' => '<Ana>', 'token' => str_repeat('a', 64),
    'tareas' => $preparacion['tareas'], 'destinos' => gestaloListarPersonal($pdo, 1),
]);
$html = ob_get_clean();
comprobarPersonal(str_contains($html, 'Asignar a todas las tareas') && str_contains($html, 'Personalizado')
    && str_contains($html, 'asignaciones[1]') && str_contains($html, 'asignaciones[2]')
    && str_contains($html, 'INHABILITADO') && str_contains($html, 'HABILITADO')
    && str_contains($html, '&lt;Ana&gt;'), 'El popup omite controles, estados o escape de datos.');
echo "Personal: preparación y confirmación de eliminación correctas.\n";

$pdo->exec('UPDATE vw_gestalo_personal SET habilitado = 0 WHERE idPersonal = 3');
$tareasAntes = $pdo->query('SELECT * FROM vw_gestalo_personal_tarea ORDER BY idTarea')->fetchAll(PDO::FETCH_ASSOC);
$_POST = ['idPersonal' => '3', 'csrf' => $csrf, 'empresa' => '1'];
$estado = gestaloLeerDecision('personal_restaurar', 1, $csrf);
comprobarPersonal(!gestaloConfirmarProcesamiento($estado, $pdo, 'personal_restaurar', 1, 'Empresa')
    && str_contains(json_encode($estado['pendiente']['detalles'], JSON_UNESCAPED_UNICODE), 'no se reasignan tareas'),
    'Restaurar debe pedir confirmación y explicar que conserva las asignaciones.');
$_POST = ['csrf' => $csrf, 'empresa' => '1', 'gestalo_token' => $estado['pendiente']['token'], 'gestalo_decision' => 'cancelar'];
comprobarPersonal(gestaloLeerDecision('personal_restaurar', 1, $csrf)['cancelada']
    && (int) $pdo->query('SELECT eliminado FROM vw_gestalo_personal WHERE idPersonal = 3')->fetchColumn() === 1,
    'Cancelar no debe restaurar a la persona.');
foreach ([1, 4, 999] as $invalido) {
    try {
        gestaloPrepararRestauracionPersonal($pdo, 1, $invalido);
        throw new RuntimeException('Se permitió restaurar personal activo, ajeno o inexistente.');
    } catch (DomainException $e) {
        comprobarPersonal($e->getMessage() !== '', 'No se informó el rechazo de restauración.');
    }
}
$confirmado = gestaloPrepararRestauracionPersonal($pdo, 1, 3);
$pdo->exec("UPDATE vw_gestalo_personal SET nombres = 'Cambio' WHERE idPersonal = 3");
try {
    gestaloRestaurarPersonal($pdo, 1, 3, $confirmado);
    throw new RuntimeException('Se aceptó una restauración obsoleta.');
} catch (DomainException $e) {
    comprobarPersonal(!$pdo->inTransaction()
        && (int) $pdo->query('SELECT eliminado FROM vw_gestalo_personal WHERE idPersonal = 3')->fetchColumn() === 1,
        'La restauración obsoleta debe revertirse.');
}
$confirmado = gestaloPrepararRestauracionPersonal($pdo, 1, 3);
$pdo->exec("CREATE TRIGGER prueba_fallo_restaurar_personal BEFORE UPDATE OF eliminado ON vw_gestalo_personal
    BEGIN SELECT RAISE(ABORT, 'fallo de prueba'); END");
try {
    gestaloRestaurarPersonal($pdo, 1, 3, $confirmado);
    throw new RuntimeException('No se provocó el fallo de restauración.');
} catch (PDOException $e) {
    comprobarPersonal(!$pdo->inTransaction()
        && (int) $pdo->query('SELECT eliminado FROM vw_gestalo_personal WHERE idPersonal = 3')->fetchColumn() === 1,
        'El fallo de restauración debe revertirse.');
}
$pdo->exec('DROP TRIGGER prueba_fallo_restaurar_personal');
$_POST = ['idPersonal' => '3', 'csrf' => $csrf, 'empresa' => '1'];
$estado = gestaloLeerDecision('personal_restaurar', 1, $csrf);
gestaloConfirmarProcesamiento($estado, $pdo, 'personal_restaurar', 1, 'Empresa');
$_POST = ['csrf' => $csrf, 'empresa' => '1', 'gestalo_token' => $estado['pendiente']['token'], 'gestalo_decision' => 'aceptar'];
$estado = gestaloLeerDecision('personal_restaurar', 1, $csrf);
comprobarPersonal(gestaloConfirmarProcesamiento($estado, $pdo, 'personal_restaurar', 1, 'Empresa'),
    'No se aceptó la restauración confirmada.');
gestaloRestaurarPersonal($pdo, 1, 3, $estado['antes']);
comprobarPersonal((int) $pdo->query('SELECT eliminado FROM vw_gestalo_personal WHERE idPersonal = 3')->fetchColumn() === 0,
    'No se restauró la persona tras confirmar.');
$pdo->exec('UPDATE vw_gestalo_personal SET eliminado = 1 WHERE idPersonal = 3');
$pdo->exec('INSERT INTO vw_gestalo_configuracion_empresa VALUES (1, 0)');
$_POST = ['idPersonal' => '3', 'csrf' => $csrf, 'empresa' => '1'];
$estado = gestaloLeerDecision('personal_restaurar', 1, $csrf);
comprobarPersonal(gestaloConfirmarProcesamiento($estado, $pdo, 'personal_restaurar', 1, 'Empresa')
    && $estado['pendiente'] === null, 'No se omite la confirmación desactivada.');
gestaloRestaurarPersonal($pdo, 1, 3, $estado['antes']);
comprobarPersonal((int) $pdo->query('SELECT eliminado FROM vw_gestalo_personal WHERE idPersonal = 3')->fetchColumn() === 0
    && (int) $pdo->query('SELECT habilitado FROM vw_gestalo_personal WHERE idPersonal = 3')->fetchColumn() === 0
    && $pdo->query('SELECT * FROM vw_gestalo_personal_tarea ORDER BY idTarea')->fetchAll(PDO::FETCH_ASSOC) === $tareasAntes,
    'La restauración debe conservar la habilitación y las asignaciones actuales.');
echo "Personal: restauración y asignaciones correctas.\n";

$vistaCrearTarea = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Personal/Tareas/tareas.php');
$popupCrearTarea = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Configuracion/util/tarea_personal.php');
comprobarPersonal(
    is_string($vistaCrearTarea)
    && str_contains($vistaCrearTarea, '$crear = ($_GET')
    && str_contains($vistaCrearTarea, 'abrir-tarea-personal')
    && str_contains($vistaCrearTarea, 'tabindex="0"')
    && str_contains($vistaCrearTarea, 'class="acceso-personal')
    && str_contains($vistaCrearTarea, 'gestaloMostrarCrearTareaPersonal(')
    && is_string($popupCrearTarea)
    && str_contains($popupCrearTarea, 'crearNombrePersonal')
    && str_contains($popupCrearTarea, 'type="date" name="fecha"')
    && str_contains($popupCrearTarea, 'name="titulo" maxlength="150" required')
    && str_contains($popupCrearTarea, 'name="descripcion" maxlength="500" required')
    && strpos($popupCrearTarea, 'name="titulo"') < strpos($popupCrearTarea, 'name="descripcion"')
    && !str_contains($popupCrearTarea, 'name="tipoTarea"')
    && !str_contains($popupCrearTarea, 'name="prioridad"')
    && str_contains($vistaCrearTarea, '<th>Prioridad</th>')
    && str_contains($popupCrearTarea, 'value="reserva" checked')
    && str_contains($popupCrearTarea, '¿Dónde se realizará?')
    && str_contains($popupCrearTarea, '¿Qué debe hacer exactamente?'),
    'Asignar tarea no ofrece la vista por personal ni los valores predeterminados solicitados.'
);

$vistaPersonal = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Configuracion/MiPersonal/Listar/listar.php');
comprobarPersonal(
    is_string($vistaPersonal)
    && str_contains($vistaPersonal, 'Personal encontrado')
    && str_contains($vistaPersonal, 'Limpiar')
    && str_contains($vistaPersonal, 'Gestionar')
    && str_contains($vistaPersonal, 'evento.key === \'Enter\'')
    && str_contains($vistaPersonal, 'No se encontró personal')
    && str_contains($vistaPersonal, '@media (max-width: 760px)')
    && str_contains($vistaPersonal, 'data-etiqueta'),
    'Mi personal no ofrece los resúmenes filtrables ni la navegación responsive añadida.'
);

if (getenv('GESTALO_TEST_DB_PORT') === false && getenv('GESTALO_TEST_DB_USER') === false
    && getenv('GESTALO_TEST_DB_PASS') === false) {
    echo "MySQL: prueba de escritura omitida; configura GESTALO_TEST_DB_* para ejecutarla.\n";
    exit;
}
require_once __DIR__ . '/mysql_prueba.php';
$pdo = crearBaseTemporalPrueba();
$pdo->exec('INSERT INTO empresas VALUES (1), (2)');
$pdo->exec('CREATE TABLE personal (idPersonal INT AUTO_INCREMENT PRIMARY KEY, idEmpresa INT NOT NULL,
    nombres VARCHAR(100) NOT NULL, apellidos VARCHAR(100) NOT NULL, tipoDocumento VARCHAR(60) NOT NULL,
    numeroDocumento VARCHAR(30) NOT NULL, fechaNacimiento DATE NULL, nacionalidad VARCHAR(50) NULL,
    telefono VARCHAR(30) NULL, correo VARCHAR(254) NULL, direccion VARCHAR(255) NULL,
    pwd VARCHAR(255) NULL, debeCambiarPwd BOOLEAN NOT NULL DEFAULT 0,
    habilitado BOOLEAN NOT NULL DEFAULT 1, eliminado BOOLEAN NOT NULL DEFAULT 0, fechaEliminacion DATETIME(6) NULL,
    FOREIGN KEY (idEmpresa) REFERENCES empresas (idEmpresa))');
$sql = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Nucleo/util/interfaces.sql');
if ($sql === false || !preg_match('/CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_personal AS\\s+.*?FROM personal;/s', $sql, $vista)) {
    throw new RuntimeException('No se encontró la vista de personal.');
}
$pdo->exec($vista[0]);
$ifVistaAcceso = $sql;
if (!preg_match('/CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_personal_acceso AS\s+.*?FROM personal;/s', $ifVistaAcceso, $vistaAcceso)) {
    throw new RuntimeException('No se encontró la vista de acceso del personal.');
}
$pdo->exec($vistaAcceso[0]);
$validados = gestaloValidarDatosHuesped(1, $datos['nombres'], $datos['apellidos'], $datos['tipoDocumento'],
    $datos['numeroDocumento'], $datos['fechaNacimiento'], $datos['nacionalidad'],
    $datos['telefono'], $datos['correo'], $datos['direccion'], null, null, 'personal');
$accesoCreado = null;
$id = gestaloCrearPersonal($pdo, 1, $validados, $accesoCreado);
$accesoFila = $pdo->query('SELECT pwd, debeCambiarPwd FROM vw_gestalo_personal_acceso WHERE idPersonal = ' . $id)->fetch(PDO::FETCH_ASSOC);
comprobarPersonal(
    is_array($accesoCreado)
    && strlen($accesoCreado['clave']) >= 12
    && is_array($accesoFila)
    && (int) $accesoFila['debeCambiarPwd'] === 1
    && is_string($accesoFila['pwd'])
    && password_verify($accesoCreado['clave'], $accesoFila['pwd']),
    'Crear personal no generó una contraseña temporal automática.'
);
$fila = $pdo->query('SELECT * FROM vw_gestalo_personal WHERE idPersonal = ' . $id)->fetch(PDO::FETCH_ASSOC);
comprobarPersonal($fila !== false && (int) $fila['idEmpresa'] === 1 && $fila['tipoDocumento'] === $datos['tipoDocumento']
    && $fila['nacionalidad'] === $datos['nacionalidad'] && $fila['telefono'] === null
    && (int) $fila['habilitado'] === 1 && (int) $fila['eliminado'] === 0,
    'La vista no guardó correctamente los datos.');
$confirmado = gestaloBuscarPersonal($pdo, 1, $id);
comprobarPersonal(gestaloCambiarHabilitadoPersonal($pdo, 1, $id, false, $confirmado),
    'No se inhabilitó el personal.');
try {
    gestaloCambiarHabilitadoPersonal($pdo, 1, $id, true, $confirmado);
    throw new RuntimeException('Se aceptó un estado confirmado obsoleto.');
} catch (DomainException $e) {
    comprobarPersonal(!$pdo->inTransaction(), 'No se revirtió la operación obsoleta.');
}
$confirmado = gestaloBuscarPersonal($pdo, 1, $id);
comprobarPersonal(gestaloCambiarHabilitadoPersonal($pdo, 1, $id, true, $confirmado),
    'No se habilitó el personal.');
$confirmado = gestaloBuscarPersonal($pdo, 1, $id);
comprobarPersonal(!gestaloCambiarHabilitadoPersonal($pdo, 1, $id, true, $confirmado),
    'Una operación sin cambios se informó como modificación.');
try {
    gestaloCambiarHabilitadoPersonal($pdo, 2, $id, false, $confirmado);
    throw new RuntimeException('Se modificó personal de otra empresa.');
} catch (DomainException $e) {
    comprobarPersonal(!$pdo->inTransaction(), 'No se revirtió el intento entre empresas.');
}
$anterior = gestaloBuscarDatosPersonal($pdo, 1, $id);
$editado = $anterior;
$editado['nombres'] = 'Ana editada';
$editado['correo'] = 'ana@example.com';
comprobarPersonal(gestaloActualizarPersonal($pdo, 1, $id, $editado, $anterior),
    'No se guardó la actualización del personal.');
$actual = gestaloBuscarDatosPersonal($pdo, 1, $id);
comprobarPersonal($actual['nombres'] === 'Ana editada' && $actual['correo'] === 'ana@example.com'
    && gestaloBuscarPersonal($pdo, 1, $id)['habilitado'] === '1',
    'La edición no conserva los datos o modificó el estado.');
try {
    gestaloActualizarPersonal($pdo, 1, $id, $editado, $anterior);
    throw new RuntimeException('Se guardó una edición con datos anteriores obsoletos.');
} catch (DomainException $e) {
    comprobarPersonal(!$pdo->inTransaction(), 'No se revirtió la edición obsoleta.');
}
comprobarPersonal(!gestaloActualizarPersonal($pdo, 1, $id, $actual, $actual),
    'La edición sin cambios se informó como modificación.');
try {
    gestaloActualizarPersonal($pdo, 2, $id, $editado, $actual);
    throw new RuntimeException('Se editó personal de otra empresa.');
} catch (DomainException $e) {
    comprobarPersonal(!$pdo->inTransaction(), 'No se revirtió la edición entre empresas.');
}
try {
    gestaloCrearPersonal($pdo, 99, $validados);
    throw new RuntimeException('Se guardó personal para una empresa inexistente.');
} catch (DomainException $e) {
    comprobarPersonal(!$pdo->inTransaction() && (int) $pdo->query('SELECT COUNT(*) FROM vw_gestalo_personal')->fetchColumn() === 1,
        'La operación fallida no se revirtió.');
}
$idDestino = gestaloCrearPersonal($pdo, 1, $validados);
$pdo->exec('UPDATE vw_gestalo_personal SET habilitado = 0 WHERE idPersonal = ' . $idDestino);
$pdo->exec('CREATE TABLE personal_tarea (idTarea INT PRIMARY KEY, idEmpresa INT NOT NULL, idPersonal INT NULL,
    idEstancia INT NULL, fechaYHora DATETIME NOT NULL, titulo VARCHAR(150) NULL, descripcion VARCHAR(255) NOT NULL,
    prioridad INT NOT NULL, tipoDestino VARCHAR(20) NOT NULL, idDestino INT NOT NULL,
    estado VARCHAR(20) NOT NULL, eliminado BOOLEAN NOT NULL DEFAULT 0, fechaEliminacion DATETIME(6) NULL,
    FOREIGN KEY (idPersonal) REFERENCES personal (idPersonal))');
if (!preg_match('/CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_personal_tarea AS\\s+.*?FROM personal_tarea;/s', $sql, $vista)) {
    throw new RuntimeException('No se encontró la vista de tareas.');
}
comprobarPersonal(str_contains($vista[0], 'titulo'), 'La vista de tareas no expone el título.');
$pdo->exec($vista[0]);
$pdo->exec("INSERT INTO personal_tarea
    (idTarea, idEmpresa, idPersonal, idEstancia, fechaYHora, titulo, descripcion, prioridad,
     tipoDestino, idDestino, estado, eliminado, fechaEliminacion) VALUES
    (1, 1, $id, 1, '2026-12-10 10:00:00', 'Revisión', 'Limpiar', 1, 'reserva', 1, 'pendiente', 0, NULL),
    (2, 1, $id, 2, '2026-12-11 10:00:00', 'Inspección', 'Revisar', 1, 'reserva', 2, 'en proceso', 0, NULL),
    (3, 1, $id, 3, '2026-12-12 10:00:00', NULL, 'Terminada', 1, 'reserva', 3, 'completada', 0, NULL),
    (4, 1, $id, 4, '2026-12-13 10:00:00', NULL, 'Eliminada', 1, 'reserva', 4, 'pendiente', 1, NULL)");
$asignaciones = ['1' => (string) $idDestino, '2' => ''];
$confirmados = gestaloPrepararEliminacionPersonal($pdo, 1, $id, $asignaciones);
$pdo->exec("UPDATE personal_tarea SET descripcion = 'Cambio' WHERE idTarea = 1");
try {
    gestaloEliminarPersonal($pdo, 1, $id, $asignaciones, $confirmados);
    throw new RuntimeException('Se aceptaron tareas obsoletas.');
} catch (DomainException $e) {
    comprobarPersonal(!$pdo->inTransaction() && (int) $pdo->query('SELECT habilitado FROM personal WHERE idPersonal = ' . $idDestino)->fetchColumn() === 0,
        'La operación obsoleta no se revirtió.');
}
$confirmados = gestaloPrepararEliminacionPersonal($pdo, 1, $id, $asignaciones);
$pdo->exec("CREATE TRIGGER prueba_fallo_tarea BEFORE UPDATE ON personal_tarea FOR EACH ROW
    BEGIN IF NEW.idTarea = 2 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fallo de prueba'; END IF; END");
try {
    gestaloEliminarPersonal($pdo, 1, $id, $asignaciones, $confirmados);
    throw new RuntimeException('La eliminación no revirtió el fallo de una tarea.');
} catch (PDOException $e) {
    $sinCambios = $pdo->query('SELECT idTarea, idPersonal FROM personal_tarea ORDER BY idTarea')->fetchAll(PDO::FETCH_KEY_PAIR);
    comprobarPersonal(str_contains($e->getMessage(), 'fallo de prueba') && !$pdo->inTransaction()
        && (int) $pdo->query('SELECT habilitado FROM personal WHERE idPersonal = ' . $idDestino)->fetchColumn() === 0
        && (int) $pdo->query('SELECT eliminado FROM personal WHERE idPersonal = ' . $id)->fetchColumn() === 0
        && (int) $sinCambios[1] === $id && (int) $sinCambios[2] === $id,
        'El fallo parcial no revirtió habilitación, asignaciones y eliminación.');
}
$pdo->exec('DROP TRIGGER prueba_fallo_tarea');
gestaloEliminarPersonal($pdo, 1, $id, $asignaciones, $confirmados);
$tareas = $pdo->query('SELECT idTarea, idPersonal FROM personal_tarea ORDER BY idTarea')->fetchAll(PDO::FETCH_KEY_PAIR);
comprobarPersonal((int) $pdo->query('SELECT eliminado FROM personal WHERE idPersonal = ' . $id)->fetchColumn() === 1
    && (int) $pdo->query('SELECT habilitado FROM personal WHERE idPersonal = ' . $idDestino)->fetchColumn() === 1
    && (int) $tareas[1] === $idDestino && $tareas[2] === null && (int) $tareas[3] === $id && (int) $tareas[4] === $id,
    'La eliminación no conservó la historia o asignó incorrectamente las tareas.');
echo "Personal: escritura MySQL y rollback correctos.\n";
