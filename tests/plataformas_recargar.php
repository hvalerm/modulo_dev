<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Confirmaciones/confirmaciones.php';

function comprobarRecarga(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo->exec('CREATE TABLE vw_gestalo_empresas (idEmpresa INTEGER)');
$pdo->exec('CREATE TABLE vw_gestalo_configuracion_empresa (idEmpresa INTEGER, confirmarAcciones INTEGER)');
$pdo->exec('CREATE TABLE vw_gestalo_plataformas (idPlataforma INTEGER, nombrePlataforma TEXT)');
$pdo->exec('CREATE TABLE vw_gestalo_empresas_plataformas (idEmpresa INTEGER, idPlataforma INTEGER, habilitado INTEGER)');
$pdo->exec("INSERT INTO vw_gestalo_empresas VALUES (1), (2)");
$pdo->exec("INSERT INTO vw_gestalo_plataformas VALUES (1, 'Airbnb'), (2, 'Booking'), (3, 'Directo')");
$pdo->exec('INSERT INTO vw_gestalo_empresas_plataformas VALUES (1,1,1), (1,2,0), (1,3,1), (2,2,1)');
$original = $pdo->query('SELECT * FROM vw_gestalo_empresas_plataformas ORDER BY idEmpresa, idPlataforma')->fetchAll();

$_SERVER['REQUEST_METHOD'] = 'POST';
$_SESSION = ['csrf' => str_repeat('c', 64)];
$csrf = $_SESSION['csrf'];
$_POST = ['plataformas' => ['2'], 'filtro_plataformas' => 'Book', 'csrf' => $csrf];
$estado = gestaloLeerDecision('plataformas_recargar', 1, $csrf);
comprobarRecarga(!gestaloConfirmarProcesamiento($estado, $pdo, 'plataformas_recargar', 1, 'Empresa'),
    'Cargar la selección debe pedir confirmación.');
$detalles = $estado['pendiente']['detalles'][1];
comprobarRecarga($detalles['anterior'] === 'Booking, Directo' && $detalles['nuevo'] === 'Airbnb, Directo',
    'La confirmación debe comparar la selección actual con la guardada.');
comprobarRecarga(str_contains($estado['pendiente']['pregunta'], 'descartar'),
    'La confirmación debe avisar que se descartan los cambios.');
$token = $estado['pendiente']['token'];
$_POST = ['csrf' => $csrf, 'gestalo_token' => $token, 'gestalo_decision' => 'cancelar'];
$cancelada = gestaloLeerDecision('plataformas_recargar', 1, $csrf);
comprobarRecarga($cancelada['cancelada'] && $_POST['plataformas'] === ['2'] && $_POST['filtro_plataformas'] === 'Book',
    'Cancelar debe conservar la selección y el filtro.');
comprobarRecarga($pdo->query('SELECT * FROM vw_gestalo_empresas_plataformas ORDER BY idEmpresa, idPlataforma')->fetchAll() === $original,
    'Cancelar no debe modificar ninguna empresa.');

$_POST = ['plataformas' => ['2'], 'filtro_plataformas' => 'Book', 'csrf' => $csrf];
$estado = gestaloLeerDecision('plataformas_recargar', 1, $csrf);
gestaloConfirmarProcesamiento($estado, $pdo, 'plataformas_recargar', 1, 'Empresa');
$_POST = ['csrf' => $csrf, 'gestalo_token' => $estado['pendiente']['token'], 'gestalo_decision' => 'aceptar'];
$aceptada = gestaloLeerDecision('plataformas_recargar', 1, $csrf);
comprobarRecarga(gestaloConfirmarProcesamiento($aceptada, $pdo, 'plataformas_recargar', 1, 'Empresa'),
    'No se aceptó la recarga confirmada.');
comprobarRecarga($pdo->query('SELECT * FROM vw_gestalo_empresas_plataformas ORDER BY idEmpresa, idPlataforma')->fetchAll() === $original,
    'Confirmar la recarga no debe guardar cambios.');

$_POST = ['plataformas' => ['1'], 'filtro_plataformas' => '', 'csrf' => $csrf];
$sinCambios = gestaloDatosConfirmacion($pdo, 'plataformas_recargar', 1, 'Empresa');
comprobarRecarga($sinCambios['sinCambios'], 'La selección guardada debe reconocerse sin cambios.');

$_POST = ['plataformas' => [], 'filtro_plataformas' => '', 'csrf' => $csrf];
$estado = gestaloLeerDecision('plataformas_recargar', 1, $csrf);
gestaloConfirmarProcesamiento($estado, $pdo, 'plataformas_recargar', 1, 'Empresa');
$_POST = ['csrf' => $csrf, 'gestalo_token' => $estado['pendiente']['token'], 'gestalo_decision' => 'aceptar'];
$aceptada = gestaloLeerDecision('plataformas_recargar', 1, $csrf);
$pdo->exec('UPDATE vw_gestalo_empresas_plataformas SET habilitado = 1 WHERE idEmpresa = 1 AND idPlataforma = 2');
try {
    gestaloConfirmarProcesamiento($aceptada, $pdo, 'plataformas_recargar', 1, 'Empresa');
    throw new RuntimeException('Se aceptó una selección guardada modificada durante la confirmación.');
} catch (DomainException $e) {
    comprobarRecarga(str_contains($e->getMessage(), 'cambiaron'), 'No se notificó el cambio concurrente.');
}
echo "Pruebas de recarga de plataformas: correctas.\n";
