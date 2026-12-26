<?php
require_once __DIR__ . '/../util/Seguridad/verificar.php';
require_once __DIR__ . '/../util/Seguridad/modulos.php';
require_once __DIR__ . '/../util/menuEmpresas.php';
require_once __DIR__ . '/../../Modulos/GESTALO/Nucleo/util/Confirmaciones/confirmaciones.php';

$renderOriginal = getenv('RENDER');
$servidorOriginal = $_SERVER;
try {
    foreach ([
        [false, ['HTTPS' => 'on'], true],
        [false, ['HTTPS' => 'off'], false],
        [false, ['HTTP_X_FORWARDED_PROTO' => 'https'], false],
        ['true', ['HTTP_X_FORWARDED_PROTO' => 'https'], true],
        ['true', ['HTTP_X_FORWARDED_PROTO' => 'http'], false],
        ['true', [], false],
    ] as [$render, $servidor, $esperado]) {
        putenv($render === false ? 'RENDER' : 'RENDER=' . $render);
        $_SERVER = $servidor;
        if (esHttps() !== $esperado) {
            throw new RuntimeException('Detección HTTPS incorrecta.');
        }
    }
} finally {
    putenv($renderOriginal === false ? 'RENDER' : 'RENDER=' . $renderOriginal);
    $_SERVER = $servidorOriginal;
}

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE cuentas (idCuenta INTEGER, habilitado INTEGER)');
$pdo->exec('CREATE TABLE empresas (idEmpresa INTEGER, nombreEmpresa TEXT, habilitado INTEGER)');
$pdo->exec('CREATE TABLE cargos (idCargo INTEGER, nombreCargo TEXT, estado INTEGER)');
$pdo->exec('CREATE TABLE empresas_cuentas (idCuenta INTEGER, idEmpresa INTEGER, idCargo INTEGER, habilitado INTEGER)');
$pdo->exec('CREATE VIEW v_emp_empresas_cuentas AS SELECT * FROM empresas_cuentas');
$pdo->exec('CREATE VIEW v_emp_cargos AS SELECT * FROM cargos');
$pdo->exec("INSERT INTO cuentas VALUES (1, 1), (2, 0), (3, 1), (4, 1), (7, 1)");
$pdo->exec("INSERT INTO empresas VALUES (1, 'Empresa', 1), (2, 'Otra', 1), (3, 'Deshabilitada', 0)");
$pdo->exec("INSERT INTO cargos VALUES (1, 'Administrador', 1), (2, 'Anfitrion', 1), (3, 'Personal', 1), (4, 'Administrador', 0), (5, 'administrador', 1)");
$pdo->exec('INSERT INTO empresas_cuentas VALUES (1, 1, 1, 1), (2, 1, 3, 1), (3, 1, 2, 1), (3, 2, 2, 1), (4, 3, 1, 1), (8, 1, 3, 1), (6, 1, 4, 1), (7, 1, 1, 0), (9, 1, 5, 1)');

if (!cuentaPuedeAdministrarConfirmacionesGestalo($pdo, 1, 1)
    || !cuentaPuedeAdministrarConfirmacionesGestalo($pdo, 3, 2)
    || cuentaPuedeAdministrarConfirmacionesGestalo($pdo, 8, 1)
    || cuentaPuedeAdministrarConfirmacionesGestalo($pdo, 6, 1)
    || cuentaPuedeAdministrarConfirmacionesGestalo($pdo, 7, 1)
    || cuentaPuedeAdministrarConfirmacionesGestalo($pdo, 9, 1)
    || cuentaPuedeAdministrarConfirmacionesGestalo($pdo, 1, 2)) {
    throw new RuntimeException('No aplica correctamente los cargos y el vínculo habilitado para la preferencia.');
}
echo "Pruebas de permisos de preferencia: correctas.\n";

if ((int) empresaUnicaCuenta($pdo, 1)['id_empresa'] !== 1) {
    throw new RuntimeException('No reconoce la empresa habilitada.');
}
foreach ([2, 3, 4, 5] as $cuenta) {
    try {
        empresaUnicaCuenta($pdo, $cuenta);
        throw new RuntimeException('Acepta una cuenta sin una única empresa habilitada.');
    } catch (DomainException $e) {
        // El rechazo es el resultado esperado.
    }
}
echo "Pruebas de sesión y empresa: correctas.\n";

if (count(empresasHabilitadasCuenta($pdo, 3)) !== 2
    || (int) empresaVinculadaCuenta($pdo, 3, 2)['id_empresa'] !== 2
    || (int) empresaVinculadaCuenta($pdo, 3, 1)['id_empresa'] !== 1
    || (int) empresaVinculadaCuenta($pdo, 3, 2)['id_empresa'] !== 2
    || count(empresasHabilitadasCuenta($pdo, 1)) !== 1) {
    throw new RuntimeException('No se reconocen correctamente las empresas vinculadas y habilitadas.');
}
foreach ([[1, 2], [2, 1], [4, 3], [5, 1]] as [$cuenta, $empresa]) {
    try {
        empresaVinculadaCuenta($pdo, $cuenta, $empresa);
        throw new RuntimeException('Acepta una empresa no autorizada.');
    } catch (DomainException $e) {
        // El rechazo es el resultado esperado.
    }
}
echo "Pruebas de cuentas multiempresa: correctas.\n";

$definicion = [
    'principal' => ['GESTALO', 'icono', [['Reservas', [], 'reservas.php?embed=1', 'reservas']], null, 'modulo-1'],
    'configuracion' => ['GESTALO', [['Preferencias', null, 'preferencias.php', 'preferencias']], null, 'config-gestalo'],
];
$opciones = paginasEmpresa($definicion['principal'][2], 1);
$opciones[] = ['Configuración', paginasEmpresa($definicion['configuracion'][1], 1)];
$grupos = [['Empresa uno', $opciones, null, 'empresa-1']];
$asignacion = ['idEmpresa' => 1, 'nombreEmpresa' => 'Empresa uno', 'vigente' => 1];
$directo = menuSegunEmpresas($definicion, $grupos, [$asignacion], true, 'GESTALO');
if ($directo['principal'][2][0] !== ['tituloEmpresa' => 'Empresa uno']
    || array_slice($directo['principal'][2], 1) !== $opciones
    || $directo['principal'][2][1][2] !== 'estancias.php?embed=1&empresa=1'
    || $directo['principal'][2][2][1][0][2] !== 'preferencias.php?empresa=1') {
    throw new RuntimeException('Una única empresa de GESTALO no muestra sus opciones con la empresa indicada.');
}
$dosGrupos = [...$grupos, ['Empresa dos', [], null, 'empresa-2']];
$dosAsignaciones = [$asignacion, ['idEmpresa' => 2, 'vigente' => 1]];
if (menuSegunEmpresas($definicion, $dosGrupos, $dosAsignaciones, true, 'GESTALO')['principal'][2] !== $dosGrupos
    || menuSegunEmpresas($definicion, $grupos, [$asignacion], true, 'OTRO')['principal'][2] !== $grupos) {
    throw new RuntimeException('No conserva los grupos para varias empresas u otros módulos.');
}
$vencida = [['Empresa uno', [], null, 'empresa-1', null, 'La licencia del módulo expiró.']];
if (menuSegunEmpresas($definicion, $vencida, [['idEmpresa' => 1, 'vigente' => 0]], true, 'GESTALO')['principal'][2] !== $vencida) {
    throw new RuntimeException('Una licencia vencida no conserva su aviso.');
}
$unica = menuSegunEmpresas($definicion, $grupos, [$asignacion], false, 'GESTALO');
if ($unica['principal'][2][0] !== ['tituloEmpresa' => 'Empresa uno']
    || $unica['principal'][2][1] !== $definicion['principal'][2][0]
    || $unica['principal'][2][2][1][0][2] !== 'preferencias.php?empresa=1') {
    throw new RuntimeException('Cambió el menú de una cuenta con una sola empresa.');
}
echo "Pruebas de selección de empresa en el menú: correctas.\n";
