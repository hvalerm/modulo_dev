<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Confirmaciones/confirmaciones.php';
require_once __DIR__ . '/mysql_prueba.php';

function comprobarPlataformas(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

$pdo = crearBaseTemporalPrueba();
$pdo->exec('INSERT INTO empresas VALUES (1), (2)');
$pdo->exec("INSERT INTO plataformas VALUES (1, 'Airbnb'), (2, 'Booking'), (3, 'Vrbo')");
$pdo->exec('INSERT INTO empresas_plataformas VALUES (1, 1, 1), (1, 2, 0), (2, 3, 1)');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SESSION = ['csrf' => str_repeat('c', 64)];
$csrf = $_SESSION['csrf'];

$_POST = ['plataformas' => ['2', '3'], 'csrf' => $csrf];
$estado = gestaloLeerDecision('plataformas_elegir', 1, $csrf);
comprobarPlataformas(!gestaloConfirmarProcesamiento($estado, $pdo, 'plataformas_elegir', 1, 'Empresa'),
    'No se solicitó confirmación.');
$original = gestaloListarPlataformas($pdo, 1);
$_POST = ['csrf' => $csrf, 'gestalo_token' => $estado['pendiente']['token'], 'gestalo_decision' => 'cancelar'];
$cancelada = gestaloLeerDecision('plataformas_elegir', 1, $csrf);
comprobarPlataformas($cancelada['cancelada'] && gestaloListarPlataformas($pdo, 1) === $original,
    'Cancelar modificó la selección.');

$_POST = ['plataformas' => ['1'], 'csrf' => $csrf];
$sinCambios = gestaloDatosConfirmacion($pdo, 'plataformas_elegir', 1, 'Empresa');
comprobarPlataformas($sinCambios['sinCambios'], 'No identifica una selección sin cambios.');

$_POST = ['plataformas' => ['2', '3'], 'csrf' => $csrf];
$estado = gestaloLeerDecision('plataformas_elegir', 1, $csrf);
gestaloConfirmarProcesamiento($estado, $pdo, 'plataformas_elegir', 1, 'Empresa');
$_POST = ['csrf' => $csrf, 'gestalo_token' => $estado['pendiente']['token'], 'gestalo_decision' => 'aceptar'];
$aceptada = gestaloLeerDecision('plataformas_elegir', 1, $csrf);
comprobarPlataformas(gestaloConfirmarProcesamiento($aceptada, $pdo, 'plataformas_elegir', 1, 'Empresa'),
    'No se aceptó la selección.');
gestaloGuardarPlataformas($pdo, 1, $_POST['plataformas'], $aceptada['antes']);
$filas = $pdo->query('SELECT idEmpresa, idPlataforma, habilitado FROM empresas_plataformas ORDER BY idEmpresa, idPlataforma')->fetchAll();
comprobarPlataformas($filas === [
    ['idEmpresa' => 1, 'idPlataforma' => 1, 'habilitado' => 0],
    ['idEmpresa' => 1, 'idPlataforma' => 2, 'habilitado' => 1],
    ['idEmpresa' => 1, 'idPlataforma' => 3, 'habilitado' => 1],
    ['idEmpresa' => 2, 'idPlataforma' => 3, 'habilitado' => 1],
], 'No se guardó la selección o se modificó otra empresa.');

$antes = gestaloListarPlataformas($pdo, 1);
$_POST = ['plataformas' => ['1'], 'csrf' => $csrf];
$obsoleta = gestaloLeerDecision('plataformas_elegir', 1, $csrf);
gestaloConfirmarProcesamiento($obsoleta, $pdo, 'plataformas_elegir', 1, 'Empresa');
$token = $obsoleta['pendiente']['token'];
$_POST = ['csrf' => 'incorrecto', 'gestalo_token' => $token, 'gestalo_decision' => 'aceptar'];
comprobarPlataformas(gestaloLeerDecision('plataformas_elegir', 1, $csrf)['error'] !== '',
    'Acepta un CSRF incorrecto.');
$_POST = ['csrf' => $csrf, 'gestalo_token' => $token, 'gestalo_decision' => 'aceptar'];
$obsoleta = gestaloLeerDecision('plataformas_elegir', 1, $csrf);
$pdo->exec('UPDATE empresas_plataformas SET habilitado = 0 WHERE idEmpresa = 1 AND idPlataforma = 2');
try {
    gestaloConfirmarProcesamiento($obsoleta, $pdo, 'plataformas_elegir', 1, 'Empresa');
    throw new RuntimeException('Se aceptó una selección cambiada antes de confirmar.');
} catch (DomainException $e) {
    comprobarPlataformas(str_contains($e->getMessage(), 'cambiaron'), 'No informa el cambio antes de confirmar.');
}
foreach ([['99'], ['2', '2'], ['x'], ['2' => '2']] as $invalida) {
    $actual = gestaloListarPlataformas($pdo, 1);
    try {
        gestaloGuardarPlataformas($pdo, 1, $invalida, $actual);
        throw new RuntimeException('Se aceptó una selección inválida.');
    } catch (InvalidArgumentException $e) {
        comprobarPlataformas(gestaloListarPlataformas($pdo, 1) === $actual && !$pdo->inTransaction(),
            'Una selección inválida modificó datos o dejó una transacción abierta.');
    }
}

try {
    gestaloGuardarPlataformas($pdo, 1, ['1'], $antes);
    throw new RuntimeException('Se aceptó una confirmación obsoleta.');
} catch (DomainException $e) {
    comprobarPlataformas(str_contains($e->getMessage(), 'cambiaron') && !$pdo->inTransaction(),
        'No se rechazó correctamente el cambio concurrente.');
}

$actual = gestaloListarPlataformas($pdo, 1);
gestaloGuardarPlataformas($pdo, 1, [], $actual);
comprobarPlataformas((int) $pdo->query('SELECT COUNT(*) FROM empresas_plataformas WHERE idEmpresa = 1 AND habilitado = 1')->fetchColumn() === 0,
    'No se pueden desmarcar todas las plataformas.');
comprobarPlataformas((int) $pdo->query('SELECT COUNT(*) FROM empresas_plataformas WHERE idEmpresa = 2 AND habilitado = 1')->fetchColumn() === 1,
    'Desmarcar todas afectó otra empresa.');

$pdo->exec("INSERT INTO plataformas VALUES (4, 'Directo')");
$pdo->exec('INSERT INTO empresas_plataformas VALUES (1, 4, 1), (2, 4, 0)');
$_POST = ['plataformas' => ['1'], 'csrf' => $csrf];
$estado = gestaloLeerDecision('plataformas_elegir', 1, $csrf);
gestaloConfirmarProcesamiento($estado, $pdo, 'plataformas_elegir', 1, 'Empresa');
comprobarPlataformas(str_contains($estado['pendiente']['detalles'][1]['nuevo'], 'Directo'),
    'La confirmación no muestra la selección conservada de Directo.');
$_POST = ['csrf' => $csrf, 'gestalo_token' => $estado['pendiente']['token'], 'gestalo_decision' => 'aceptar'];
$aceptada = gestaloLeerDecision('plataformas_elegir', 1, $csrf);
comprobarPlataformas(gestaloConfirmarProcesamiento($aceptada, $pdo, 'plataformas_elegir', 1, 'Empresa'),
    'No se confirmó la selección con Directo.');
gestaloGuardarPlataformas($pdo, 1, $_POST['plataformas'], $aceptada['antes']);
comprobarPlataformas((int) $pdo->query('SELECT habilitado FROM empresas_plataformas WHERE idEmpresa = 1 AND idPlataforma = 4')->fetchColumn() === 1,
    'Guardar otras plataformas deshabilitó Directo.');
gestaloGuardarPlataformas($pdo, 2, [], gestaloListarPlataformas($pdo, 2));
comprobarPlataformas((int) $pdo->query('SELECT habilitado FROM empresas_plataformas WHERE idEmpresa = 2 AND idPlataforma = 4')->fetchColumn() === 0,
    'Guardar modificó Directo deshabilitado.');
foreach ([1, 2] as $empresa) {
    try {
        gestaloGuardarPlataformas($pdo, $empresa, ['4'], gestaloListarPlataformas($pdo, $empresa));
        throw new RuntimeException('Acepta manipular Directo en la selección.');
    } catch (InvalidArgumentException $e) {
        comprobarPlataformas(!$pdo->inTransaction(), 'Una selección alterada dejó abierta la transacción.');
    }
}
$pdo->exec('INSERT INTO empresas VALUES (3)');
gestaloGuardarPlataformas($pdo, 3, [], gestaloListarPlataformas($pdo, 3));
comprobarPlataformas((int) $pdo->query('SELECT COUNT(*) FROM empresas_plataformas WHERE idEmpresa = 3 AND idPlataforma = 4')->fetchColumn() === 0,
    'Guardar creó un vínculo inexistente para Directo.');

$catalogoReciente = [
    ['idPlataforma' => 1, 'nombrePlataforma' => 'Airbnb', 'habilitado' => 0, 'registrada' => 1],
    ['idPlataforma' => 2, 'nombrePlataforma' => 'Booking', 'habilitado' => 0, 'registrada' => 1],
    ['idPlataforma' => 3, 'nombrePlataforma' => 'Vrbo', 'habilitado' => 1, 'registrada' => 1],
    ['idPlataforma' => 4, 'nombrePlataforma' => 'Directo', 'habilitado' => 0, 'registrada' => 1],
];
comprobarPlataformas(gestaloPlataformasRecienSeleccionadas($catalogoReciente, ['1', '2']) === [1, 2],
    'La cola de configuración no incluye solo plataformas recién seleccionadas.');

echo "Pruebas de plataformas correctas.\n";
