<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Confirmaciones/confirmaciones.php';
require_once __DIR__ . '/mysql_prueba.php';

function verificarEliminacion(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

function baseEliminaciones(): PDO
{
    $pdo = crearBaseTemporalPrueba();
    $pdo->exec('ALTER TABLE inmuebles ADD UNIQUE KEY (idEmpresa, idInmueble), ADD FOREIGN KEY (idEmpresa) REFERENCES empresas (idEmpresa)');
    $pdo->exec('ALTER TABLE alojamientos ADD UNIQUE KEY (idEmpresa, idAlojamiento), ADD FOREIGN KEY (idEmpresa, idInmueble) REFERENCES inmuebles (idEmpresa, idInmueble)');
    $pdo->exec('ALTER TABLE reservas ADD FOREIGN KEY (idEmpresa, idAlojamiento) REFERENCES alojamientos (idEmpresa, idAlojamiento)');
    $pdo->exec('CREATE TABLE personal_tarea (idTarea INT PRIMARY KEY, idEmpresa INT, idAlojamiento INT, FOREIGN KEY (idEmpresa, idAlojamiento) REFERENCES alojamientos (idEmpresa, idAlojamiento))');
    $pdo->exec('INSERT INTO empresas VALUES (1), (2)');
    $pdo->exec("INSERT INTO inmuebles (idInmueble, idEmpresa, nombreInmueble, direccionInmueble, zonaHoraria, habilitado, eliminado) VALUES
        (1, 1, 'Origen', 'Calle 1', 'America/Lima', 1, 0),
        (2, 1, 'Destino deshabilitado', 'Calle 2', 'Europe/Madrid', 0, 0),
        (3, 1, 'Solo historicos', 'Calle 3', 'America/Lima', 0, 0),
        (4, 1, 'Eliminado', 'Calle 4', 'America/Lima', 1, 1),
        (5, 2, 'Otra empresa', 'Calle 5', 'America/Lima', 1, 0)");
    $pdo->exec("INSERT INTO alojamientos (idAlojamiento, idEmpresa, idInmueble, nombreAlojamiento, disponible, habilitado, eliminado) VALUES
        (1, 1, 1, 'Disponible', 1, 1, 0), (2, 1, 1, 'Deshabilitado', 0, 0, 0),
        (3, 1, 1, 'Historico', 0, 0, 1), (4, 1, 2, 'Ya en destino', 1, 1, 0),
        (5, 2, 5, 'Otra empresa', 1, 1, 0), (6, 1, 4, 'Inmueble eliminado', 1, 1, 0),
        (7, 1, 3, 'Historico sin activos', 1, 0, 1)");
    $pdo->exec('INSERT INTO reservas (idEstancia, idEmpresa, idAlojamiento) VALUES (1, 1, 1), (2, 1, 2)');
    $pdo->exec('INSERT INTO personal_tarea VALUES (1, 1, 1), (2, 1, 2)');
    return $pdo;
}

function datosEliminaciones(PDO $pdo): array
{
    return [
        'inmuebles' => $pdo->query('SELECT * FROM inmuebles ORDER BY idInmueble')->fetchAll(PDO::FETCH_ASSOC),
        'alojamientos' => $pdo->query('SELECT * FROM alojamientos ORDER BY idAlojamiento')->fetchAll(PDO::FETCH_ASSOC),
        'reservas' => $pdo->query('SELECT * FROM reservas ORDER BY idEstancia')->fetchAll(PDO::FETCH_ASSOC),
        'tareas' => $pdo->query('SELECT * FROM personal_tarea ORDER BY idTarea')->fetchAll(PDO::FETCH_ASSOC),
    ];
}

function rechazarEliminacion(PDO $pdo, callable $accion, string $clase): void
{
    $antes = datosEliminaciones($pdo);
    try {
        $accion();
        throw new RuntimeException('Una eliminacion invalida fue aceptada.');
    } catch (InvalidArgumentException | DomainException | PDOException $e) {
        verificarEliminacion($e instanceof $clase, 'El rechazo no comunica el error esperado: ' . $e->getMessage());
    }
    verificarEliminacion(datosEliminaciones($pdo) === $antes && !$pdo->inTransaction(),
        'Una eliminacion rechazada modifica datos o deja una transaccion abierta.');
}

$pdo = baseEliminaciones();
$esperados = datosEliminaciones($pdo);
$esperados['alojamientos'][1]['eliminado'] = 1;
gestaloEliminarAlojamiento($pdo, 1, 1, 2, gestaloPrepararEliminacionAlojamiento($pdo, 1, 1, 2));
verificarEliminacion(datosEliminaciones($pdo) === $esperados, 'La eliminacion individual cambia otros datos o borra fisicamente.');

foreach (['todos', 'trasladar'] as $modo) {
    $pdo = baseEliminaciones();
    $esperados = datosEliminaciones($pdo);
    $esperados['inmuebles'][0]['eliminado'] = 1;
    foreach ([0, 1] as $indice) {
        $esperados['alojamientos'][$indice][$modo === 'todos' ? 'eliminado' : 'idInmueble'] = $modo === 'todos' ? 1 : 2;
    }
    $destino = $modo === 'trasladar' ? 2 : null;
    $preparacion = gestaloPrepararEliminacionInmueble($pdo, 1, 1, $modo, $destino);
    verificarEliminacion(count($preparacion['alojamientos']) === 2, 'No incluye deshabilitados o incluye historicos.');
    gestaloEliminarInmueble($pdo, 1, 1, $modo, $destino, $preparacion);
    verificarEliminacion(datosEliminaciones($pdo) === $esperados,
        'La cascada o el traslado altera flags, historicos, destino, otras empresas o borra filas.');
}
$pdo = baseEliminaciones();
$esperados = datosEliminaciones($pdo);
$esperados['inmuebles'][2]['eliminado'] = 1;
gestaloEliminarInmueble($pdo, 1, 3, 'solo');
verificarEliminacion(datosEliminaciones($pdo) === $esperados, 'Eliminar sin alojamientos activos modifica historicos.');

$pdo = baseEliminaciones();
foreach ([null, 0, 1, 4, 5, 999] as $destino) {
    rechazarEliminacion($pdo, fn() => gestaloEliminarInmueble($pdo, 1, 1, 'trasladar', $destino),
        $destino === null || $destino === 0 || $destino === 1 ? InvalidArgumentException::class : DomainException::class);
}
foreach ([4, 5, 999] as $origen) {
    rechazarEliminacion($pdo, fn() => gestaloEliminarInmueble($pdo, 1, $origen, 'todos'), DomainException::class);
}
rechazarEliminacion($pdo, fn() => gestaloEliminarInmueble($pdo, 1, 1, 'solo'), DomainException::class);
rechazarEliminacion($pdo, fn() => gestaloEliminarInmueble($pdo, 1, 1, 'invalido'), InvalidArgumentException::class);
foreach ([3, 4, 5, 999] as $alojamiento) {
    rechazarEliminacion($pdo, fn() => gestaloEliminarAlojamiento($pdo, 1, 1, $alojamiento), DomainException::class);
}

$pdo = baseEliminaciones();
$confirmados = gestaloPrepararEliminacionInmueble($pdo, 1, 1, 'todos');
$pdo->exec("INSERT INTO alojamientos (idAlojamiento, idEmpresa, idInmueble, nombreAlojamiento, disponible, habilitado, eliminado) VALUES (8, 1, 1, 'Nuevo desde confirmacion', 1, 1, 0)");
rechazarEliminacion($pdo, fn() => gestaloEliminarInmueble($pdo, 1, 1, 'todos', null, $confirmados), DomainException::class);
$confirmados = gestaloPrepararEliminacionAlojamiento($pdo, 1, 1, 2);
$pdo->exec('UPDATE alojamientos SET idInmueble = 2 WHERE idAlojamiento = 2');
rechazarEliminacion($pdo, fn() => gestaloEliminarAlojamiento($pdo, 1, 1, 2, $confirmados), DomainException::class);

foreach (['todos', 'trasladar'] as $modo) {
    $pdo = baseEliminaciones();
    $pdo->exec("CREATE TRIGGER fallo_inmueble BEFORE UPDATE ON inmuebles FOR EACH ROW
        BEGIN IF NEW.idInmueble = 1 AND NEW.eliminado = 1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Fallo despues de actualizar alojamientos'; END IF; END");
    rechazarEliminacion($pdo, fn() => gestaloEliminarInmueble($pdo, 1, 1, $modo, $modo === 'trasladar' ? 2 : null), PDOException::class);
}

$_SESSION = ['csrf' => str_repeat('c', 64)];
$_SERVER['REQUEST_METHOD'] = 'POST';
$csrf = $_SESSION['csrf'];
foreach ([
    ['tipo' => 'inmueble', 'idInmueble' => '1', 'modo' => 'todos'],
    ['tipo' => 'inmueble', 'idInmueble' => '1', 'modo' => 'trasladar', 'idDestino' => '2'],
    ['tipo' => 'inmueble', 'idInmueble' => '3', 'modo' => 'solo'],
    ['tipo' => 'alojamiento', 'idInmueble' => '1', 'idAlojamiento' => '2'],
] as $datos) {
    $pdo = baseEliminaciones();
    $accion = $datos['tipo'] === 'alojamiento' ? 'alojamiento_eliminar' : 'inmueble_eliminar';
    $cambios = instantaneaPrueba($pdo);
    $_POST = $datos + ['csrf' => $csrf, 'empresa' => '1'];
    $estado = gestaloLeerDecision($accion, 1, $csrf);
    verificarEliminacion(!gestaloConfirmarProcesamiento($estado, $pdo, $accion, 1, 'Empresa'),
        'Seleccionar una opcion ejecuta la accion antes de confirmar.');
    $token = $estado['pendiente']['token'];
    $_POST = ['csrf' => $csrf, 'empresa' => '1', 'gestalo_token' => $token, 'gestalo_decision' => 'cancelar'];
    verificarEliminacion(gestaloLeerDecision($accion, 1, $csrf)['cancelada'], 'Cancelar no registra la decision.');
    verificarEliminacion(instantaneaPrueba($pdo) === $cambios, 'Preparar o cancelar escribe datos.');

    $_POST = $datos + ['csrf' => $csrf, 'empresa' => '1'];
    $estado = gestaloLeerDecision($accion, 1, $csrf);
    gestaloConfirmarProcesamiento($estado, $pdo, $accion, 1, 'Empresa');
    $_POST = ['csrf' => $csrf, 'empresa' => '1', 'gestalo_token' => $estado['pendiente']['token'], 'gestalo_decision' => 'aceptar'];
    $aceptada = gestaloLeerDecision($accion, 1, $csrf);
    verificarEliminacion(gestaloConfirmarProcesamiento($aceptada, $pdo, $accion, 1, 'Empresa')
        && $aceptada['datos'] === $datos, 'Aceptar no recupera la accion y el destino confirmados.');
    verificarEliminacion(instantaneaPrueba($pdo) === $cambios, 'Validar aceptacion escribe antes del servicio.');
    if ($accion === 'alojamiento_eliminar') {
        $esperados = datosEliminaciones($pdo);
        $esperados['alojamientos'][1]['eliminado'] = 1;
        gestaloEliminarAlojamiento($pdo, 1, (int) $aceptada['datos']['idInmueble'],
            (int) $aceptada['datos']['idAlojamiento'], $aceptada['antes']);
        verificarEliminacion(datosEliminaciones($pdo) === $esperados,
            'La nueva accion de eliminacion altera el inmueble u otros registros.');
    }
}
$pdo = baseEliminaciones();
$pdo->exec('UPDATE inmuebles SET esAlojamiento = 1 WHERE idInmueble = 2');
rechazarEliminacion($pdo, fn() => gestaloEliminarAlojamiento($pdo, 1, 2, 4), DomainException::class);
rechazarEliminacion($pdo, fn() => gestaloEliminarInmueble($pdo, 1, 2, 'trasladar', 3), DomainException::class);
rechazarEliminacion($pdo, fn() => gestaloEliminarInmueble($pdo, 1, 1, 'trasladar', 2), DomainException::class);
gestaloEliminarInmueble($pdo, 1, 2, 'todos');
verificarEliminacion((int) $pdo->query('SELECT eliminado FROM inmuebles WHERE idInmueble = 2')->fetchColumn() === 1
    && (int) $pdo->query('SELECT eliminado FROM alojamientos WHERE idAlojamiento = 4')->fetchColumn() === 1
    && (int) $pdo->query('SELECT eliminado FROM alojamientos WHERE idAlojamiento = 1')->fetchColumn() === 0,
    'Eliminar la unidad no elimina ambos registros o afecta otra unidad.');
echo "Pruebas de eliminacion logica, confirmacion, aislamiento y rollback: correctas.\n";
