<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Confirmaciones/confirmaciones.php';
require_once __DIR__ . '/../Modulos/GESTALO/Configuracion/util/pestanas_plataformas.php';

function comprobarPendientes(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}

ob_start();
gestaloMostrarPestanasPlataformas(17, true, 'seleccionar');
$pestanas = ob_get_clean();
comprobarPendientes(str_contains($pestanas, '<span aria-current="page">Seleccionar</span>')
    && str_contains($pestanas, '../Configurar/configurar.php?empresa=17&amp;embed=1'),
    'Las pestañas no conservan la empresa, embed o la pestaña seleccionada.');
ob_start();
gestaloMostrarPestanasPlataformas(17, false, 'configurar', true);
$pestanasFlujo = ob_get_clean();
comprobarPendientes(str_contains($pestanasFlujo, '<span aria-disabled="true">Seleccionar</span>')
    && str_contains($pestanasFlujo, 'Omitir por ahora')
    && str_contains($pestanasFlujo, '<span aria-current="page">Configurar</span>'),
    'El recorrido debe mantener Configurar activo y evitar abandonar la cola.');

class PDOPendientes extends PDO
{
    public int $consultasPreparadas = 0;

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->consultasPreparadas++;
        return parent::prepare($query, $options);
    }
}

function cabeceraConfiguracion(array $pendientes, bool $flujoActivo): string
{
    $pagina = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Configuracion/Plataformas/Configurar/configurar.php');
    $inicio = strpos($pagina, '    <div class="gestalo-flujo-superior">');
    if ($inicio === false) throw new RuntimeException('No se encontró la cabecera de configuración.');
    $fin = strpos($pagina, '    <?php if ($flujoActivo): ?>', $inicio);
    if ($fin === false) throw new RuntimeException('No se encontró el final de la cabecera de configuración.');
    $idEmpresa = 1;
    $idPlataforma = $flujoActivo ? 1 : null;
    $csrf = 'prueba';
    $h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    ob_start();
    eval('?>' . substr($pagina, $inicio, $fin - $inicio));
    return ob_get_clean();
}

$pdo = new PDOPendientes('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo->exec('CREATE TABLE vw_gestalo_plataformas (idPlataforma INTEGER, nombrePlataforma TEXT)');
$pdo->exec('CREATE TABLE vw_gestalo_empresas (idEmpresa INTEGER)');
$pdo->exec('CREATE TABLE vw_gestalo_configuracion_empresa (idEmpresa INTEGER, confirmarAcciones INTEGER)');
$pdo->exec('INSERT INTO vw_gestalo_empresas VALUES (1)');
$pdo->exec('CREATE TABLE vw_gestalo_empresas_plataformas (idEmpresa INTEGER, idPlataforma INTEGER, habilitado INTEGER)');
$pdo->exec('CREATE TABLE vw_gestalo_empresas_plataformas_configuracion (
    idConfiguracion INTEGER, idEmpresa INTEGER, idPlataforma INTEGER, modalidadCobro TEXT,
    porcentaje TEXT, monto TEXT, moneda TEXT, frecuenciaCobro TEXT, metodoPagoCargo TEXT,
    referenciaPagoExterna TEXT, vigenteDesde TEXT, vigenteHasta TEXT, condiciones TEXT
)');
$pdo->exec("INSERT INTO vw_gestalo_plataformas VALUES
    (1, 'Airbnb'), (2, 'Booking'), (3, 'Directo'), (4, 'Otra'), (5, 'Suscripcion'), (6, 'Ajena')");
$pdo->exec('INSERT INTO vw_gestalo_empresas_plataformas VALUES
    (1,1,1), (1,2,1), (1,3,1), (1,4,0), (1,5,1), (2,6,1)');
$pdo->exec("INSERT INTO vw_gestalo_empresas_plataformas_configuracion
    (idConfiguracion, idEmpresa, idPlataforma, modalidadCobro, monto, moneda, frecuenciaCobro)
    VALUES (1,1,2,'gratuito',NULL,NULL,NULL), (2,1,5,'suscripcion','20.00',NULL,'mensual')");

$opciones = gestaloPlataformasHabilitadas($pdo, 1);
comprobarPendientes(gestaloPlataformasConfiguracionPendiente($pdo, 1, $opciones) === [1, 5],
    'Debe incluir solo plataformas habilitadas sin configuración o con datos obligatorios incompletos.');
comprobarPendientes(str_contains(cabeceraConfiguracion([1, 5], false), 'value="pendientes"')
    && !str_contains(cabeceraConfiguracion([], false), 'value="pendientes"')
    && !str_contains(cabeceraConfiguracion([1], true), 'value="pendientes"')
    && str_contains(cabeceraConfiguracion([1], true), 'value="omitir"'),
    'El botón de pendientes solo debe aparecer fuera del recorrido cuando hay plataformas pendientes.');
$pdo->exec("INSERT INTO vw_gestalo_empresas_plataformas_configuracion
    (idConfiguracion, idEmpresa, idPlataforma, modalidadCobro) VALUES (10,2,1,'gratuito'), (11,1,3,'gratuito'), (12,1,3,'gratuito')");
comprobarPendientes(gestaloPlataformasConfiguracionPendiente($pdo, 1, $opciones) === [1, 5],
    'No deben influir configuraciones de otra empresa ni duplicados de Directo.');
$pdo->exec('UPDATE vw_gestalo_empresas_plataformas SET habilitado = 0 WHERE idEmpresa = 1 AND idPlataforma = 1');
try {
    gestaloPlataformasConfiguracionPendiente($pdo, 1, $opciones);
    throw new RuntimeException('No se informó que la plataforma dejó de estar habilitada.');
} catch (DomainException $e) {
    comprobarPendientes(str_contains($e->getMessage(), 'Airbnb') && str_contains($e->getMessage(), 'no está habilitada'),
        'Debe notificarse si una plataforma se deshabilita después de listar las opciones.');
}
$pdo->exec('UPDATE vw_gestalo_empresas_plataformas SET habilitado = 1 WHERE idEmpresa = 1 AND idPlataforma = 1');
$pdo->exec("INSERT INTO vw_gestalo_empresas_plataformas_configuracion
    (idConfiguracion, idEmpresa, idPlataforma, modalidadCobro) VALUES (3,1,1,'gratuito')");
$pdo->exec("UPDATE vw_gestalo_empresas_plataformas_configuracion SET moneda = 'PEN' WHERE idConfiguracion = 2");
comprobarPendientes(gestaloPlataformasConfiguracionPendiente($pdo, 1, $opciones) === [],
    'Las configuraciones válidas no deben quedar pendientes por campos opcionales vacíos.');
$suscripcion = ['modalidadCobro' => 'suscripcion', 'monto' => '20.00', 'moneda' => 'PEN', 'frecuenciaCobro' => 'mensual'];
$_POST = $suscripcion + ['idPlataforma' => '5'];
$actual = gestaloDatosConfiguracionPlataforma($pdo, 1, 5);
$consultasPrevias = $pdo->consultasPreparadas;
$sinReutilizar = gestaloDatosConfirmacion($pdo, 'plataforma_configurar', 1, 'Empresa');
$consultasSinReutilizar = $pdo->consultasPreparadas - $consultasPrevias;
$consultasPrevias = $pdo->consultasPreparadas;
$reutilizada = gestaloDatosConfirmacion($pdo, 'plataforma_configurar', 1, 'Empresa', $actual);
comprobarPendientes($sinReutilizar === $reutilizada
    && $consultasSinReutilizar - ($pdo->consultasPreparadas - $consultasPrevias) === 2,
    'Reutilizar la plataforma consultada debe conservar la confirmación y evitar dos consultas.');
try {
    gestaloDatosConfirmacion($pdo, 'plataforma_configurar', 1, 'Empresa', gestaloDatosConfiguracionPlataforma($pdo, 1, 1));
    throw new RuntimeException('Se aceptaron datos de otra plataforma.');
} catch (InvalidArgumentException $e) {
    comprobarPendientes(str_contains($e->getMessage(), 'no coincide'), 'Debe rechazarse una plataforma distinta.');
}
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SESSION = ['csrf' => str_repeat('c', 64)];
$_POST['csrf'] = $_SESSION['csrf'];
$estado = gestaloLeerDecision('plataforma_configurar', 1, $_SESSION['csrf']);
comprobarPendientes(!gestaloConfirmarProcesamiento($estado, $pdo, 'plataforma_configurar', 1, 'Empresa', $actual),
    'Debe solicitar confirmación antes de guardar.');
$pdo->exec("UPDATE vw_gestalo_empresas_plataformas_configuracion SET condiciones = 'Cambio externo' WHERE idConfiguracion = 2");
$_POST = ['csrf' => $_SESSION['csrf'], 'gestalo_token' => $estado['pendiente']['token'], 'gestalo_decision' => 'aceptar'];
$aceptada = gestaloLeerDecision('plataforma_configurar', 1, $_SESSION['csrf']);
try {
    gestaloConfirmarProcesamiento($aceptada, $pdo, 'plataforma_configurar', 1, 'Empresa', gestaloDatosConfiguracionPlataforma($pdo, 1, 5));
    throw new RuntimeException('Se aceptó una configuración cambiada durante la confirmación.');
} catch (DomainException $e) {
    comprobarPendientes(str_contains($e->getMessage(), 'cambiaron'), 'Debe detectarse el cambio concurrente.');
}
$pdo->exec("UPDATE vw_gestalo_empresas_plataformas_configuracion SET condiciones = NULL WHERE idConfiguracion = 2");
$sinFechas = gestaloValidarConfiguracionPlataforma($suscripcion);
comprobarPendientes($sinFechas['vigenteDesde'] === null && $sinFechas['vigenteHasta'] === null,
    'Las fechas de suscripción deben poder omitirse.');
$soloHasta = gestaloValidarConfiguracionPlataforma($suscripcion + ['vigenteHasta' => '2026-12-31']);
comprobarPendientes($soloHasta['vigenteDesde'] === null && $soloHasta['vigenteHasta'] === '2026-12-31',
    'La fecha final debe poder indicarse sin fecha inicial.');
try {
    gestaloValidarConfiguracionPlataforma($suscripcion + ['vigenteDesde' => '2026-12-31', 'vigenteHasta' => '2026-01-01']);
    throw new RuntimeException('Se aceptó una fecha final anterior al inicio.');
} catch (InvalidArgumentException $e) {
    comprobarPendientes(str_contains($e->getMessage(), 'anterior'), 'No se validó el orden de las fechas.');
}
$_POST = $suscripcion + ['idPlataforma' => '5'];
$detalles = array_column(gestaloDatosConfirmacion($pdo, 'plataforma_configurar', 1, 'Empresa')['detalles'], 'etiqueta');
comprobarPendientes(in_array('Vigente desde', $detalles, true) && in_array('Vigente hasta', $detalles, true),
    'La confirmación de suscripción debe mostrar las fechas.');
$_POST = ['idPlataforma' => '1', 'modalidadCobro' => 'gratuito', 'vigenteDesde' => '2026-01-01'];
$confirmacion = gestaloDatosConfirmacion($pdo, 'plataforma_configurar', 1, 'Empresa');
$detalles = array_column($confirmacion['detalles'], 'etiqueta');
comprobarPendientes(!in_array('Vigente desde', $detalles, true) && !in_array('Vigente hasta', $detalles, true)
    && $confirmacion['datos']['vigenteDesde'] === '2026-01-01',
    'Las fechas ocultas deben conservarse sin mostrarse para otras modalidades.');
$casosModalidad = [
    [['modalidadCobro' => 'gratuito'], ['Empresa', 'Plataforma', 'Modalidad de cobro', 'Condiciones']],
    [['modalidadCobro' => 'porcentaje', 'porcentaje' => '10', 'frecuenciaCobro' => 'por_reserva'],
        ['Empresa', 'Plataforma', 'Modalidad de cobro', 'Porcentaje', 'Frecuencia de cobro', 'Método de pago del cargo', 'Referencia de pago externa', 'Condiciones']],
    [['modalidadCobro' => 'monto_fijo', 'monto' => '20', 'moneda' => 'PEN', 'frecuenciaCobro' => 'por_reserva'],
        ['Empresa', 'Plataforma', 'Modalidad de cobro', 'Monto', 'Moneda', 'Frecuencia de cobro', 'Método de pago del cargo', 'Referencia de pago externa', 'Condiciones']],
    [$suscripcion,
        ['Empresa', 'Plataforma', 'Modalidad de cobro', 'Monto', 'Moneda', 'Frecuencia de cobro', 'Método de pago del cargo', 'Referencia de pago externa', 'Vigente desde', 'Vigente hasta', 'Condiciones']],
];
foreach ($casosModalidad as [$entrada, $etiquetasEsperadas]) {
    $_POST = $entrada + ['idPlataforma' => '1'];
    $detalles = gestaloDatosConfirmacion($pdo, 'plataforma_configurar', 1, 'Empresa')['detalles'];
    comprobarPendientes(array_column($detalles, 'etiqueta') === $etiquetasEsperadas,
        'La confirmación incluye campos que no corresponden a la modalidad elegida.');
    foreach ($detalles as $detalle) {
        comprobarPendientes(($detalle['nuevo'] ?? '') !== 'No aplica' && ($detalle['anterior'] ?? '') !== 'No aplica',
            'Un campo aplicable vacío no debe mostrarse como No aplica.');
    }
}
$pdo->exec("UPDATE vw_gestalo_empresas_plataformas_configuracion SET modalidadCobro = 'porcentaje', porcentaje = '10', frecuenciaCobro = 'por_reserva', referenciaPagoExterna = 'AUT-ANTERIOR' WHERE idConfiguracion = 3");
$_POST = ['idPlataforma' => '1', 'modalidadCobro' => 'porcentaje', 'porcentaje' => '10', 'frecuenciaCobro' => 'por_reserva'];
$detalles = array_column(gestaloDatosConfirmacion($pdo, 'plataforma_configurar', 1, 'Empresa')['detalles'], null, 'etiqueta');
comprobarPendientes($detalles['Referencia de pago externa']['anterior'] === 'AUT-ANTERIOR'
    && $detalles['Referencia de pago externa']['nuevo'] === 'No especificado',
    'La confirmación debe mostrar cuando se elimina un dato opcional aplicable.');
$pdo->exec("INSERT INTO vw_gestalo_empresas_plataformas_configuracion
    (idConfiguracion, idEmpresa, idPlataforma, modalidadCobro) VALUES (4,1,2,'gratuito')");
try {
    gestaloPlataformasConfiguracionPendiente($pdo, 1, $opciones);
    throw new RuntimeException('No se informó la configuración duplicada.');
} catch (DomainException $e) {
    comprobarPendientes(str_contains($e->getMessage(), 'Booking') && str_contains($e->getMessage(), 'varias configuraciones'),
        'La configuración duplicada debe requerir intervención administrativa.');
}
echo "Pruebas de plataformas pendientes: correctas.\n";
