<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Confirmaciones/confirmaciones.php';
require_once __DIR__ . '/mysql_prueba.php';

function comprobarConfiguracion(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}

$pdo = crearBaseTemporalPrueba();
$pdo->exec('INSERT INTO empresas VALUES (1), (2)');
$pdo->exec('CREATE TABLE cambios_configuracion (cantidad INT NOT NULL)');
$pdo->exec('INSERT INTO cambios_configuracion VALUES (0)');
$pdo->exec('CREATE TRIGGER contar_cambios_configuracion AFTER UPDATE ON empresas_plataformas_configuracion FOR EACH ROW UPDATE cambios_configuracion SET cantidad = cantidad + 1');
$pdo->exec("INSERT INTO plataformas VALUES (1, 'Airbnb'), (2, 'Booking'), (3, 'Directo')");
$pdo->exec('INSERT INTO empresas_plataformas VALUES (1, 1, 1), (1, 2, 0), (2, 1, 1), (1, 3, 1)');
$pdo->exec("INSERT INTO empresas_plataformas_configuracion (idEmpresa,idPlataforma,modalidadCobro,condiciones) VALUES (1,3,'gratuito','Datos existentes')");
$directo = gestaloDatosConfiguracionPlataforma($pdo, 1, 3);
comprobarConfiguracion($directo['configuracion']['condiciones'] === 'Datos existentes',
    'No carga la configuración existente de Directo.');
foreach (['Directo', ' directo ', 'DIRECTO'] as $nombre) {
    comprobarConfiguracion(gestaloEsPlataformaDirecta($nombre), 'No reconoce la plataforma Directo.');
}
comprobarConfiguracion(!gestaloEsPlataformaDirecta('Directo Plus'), 'Protege otras plataformas por coincidencia parcial.');
$_POST = ['idPlataforma' => '3', 'modalidadCobro' => 'gratuito', 'condiciones' => 'Alteradas'];
try {
    gestaloDatosConfirmacion($pdo, 'plataforma_configurar', 1, 'Empresa');
    throw new RuntimeException('Permite confirmar cambios de Directo.');
} catch (DomainException $e) {
    comprobarConfiguracion(str_contains($e->getMessage(), 'solo lectura'), 'No informa que Directo es de solo lectura.');
}
try {
    gestaloGuardarConfiguracionPlataforma($pdo, 1, 3, $_POST, $directo);
    throw new RuntimeException('Permite guardar cambios de Directo.');
} catch (DomainException $e) {
    comprobarConfiguracion(!$pdo->inTransaction() && gestaloDatosConfiguracionPlataforma($pdo, 1, 3) === $directo,
        'La modificación rechazada de Directo cambió datos o no revirtió.');
}
$antesRenombre = gestaloDatosConfiguracionPlataforma($pdo, 1, 1);
$pdo->exec("UPDATE plataformas SET nombrePlataforma = 'Directo' WHERE idPlataforma = 1");
try {
    gestaloGuardarConfiguracionPlataforma($pdo, 1, 1, ['modalidadCobro' => 'gratuito'], $antesRenombre);
    throw new RuntimeException('Permite guardar una plataforma renombrada a Directo tras la confirmación.');
} catch (DomainException $e) {
    comprobarConfiguracion(str_contains($e->getMessage(), 'solo lectura') && !$pdo->inTransaction(),
        'No revalida la protección de Directo bajo bloqueo.');
}
$pdo->exec("UPDATE plataformas SET nombrePlataforma = 'Airbnb' WHERE idPlataforma = 1");
$casos = [
    ['modalidadCobro' => 'porcentaje', 'porcentaje' => '12.125', 'frecuenciaCobro' => 'por_reserva', 'metodoPagoCargo' => 'descuento_liquidacion', 'referenciaPagoExterna' => str_repeat('á', 120)],
    ['modalidadCobro' => 'suscripcion', 'monto' => '20.25', 'moneda' => 'PEN', 'frecuenciaCobro' => 'mensual', 'metodoPagoCargo' => 'cargo_automatico_tarjeta', 'referenciaPagoExterna' => 'ref-externa', 'vigenteDesde' => '2026-01-01'],
    ['modalidadCobro' => 'suscripcion', 'monto' => '20', 'moneda' => 'PEN', 'frecuenciaCobro' => 'anual', 'vigenteDesde' => '2026-01-01'],
    ['modalidadCobro' => 'monto_fijo', 'monto' => '0.01', 'moneda' => 'USD', 'frecuenciaCobro' => 'por_reserva'],
    ['modalidadCobro' => 'suscripcion', 'monto' => '10', 'moneda' => 'PEN', 'frecuenciaCobro' => 'mensual'],
    ['modalidadCobro' => 'gratuito'],
];
foreach ($casos as $caso) {
    $antes = gestaloDatosConfiguracionPlataforma($pdo, 1, 1);
    gestaloGuardarConfiguracionPlataforma($pdo, 1, 1, $caso, $antes);
    $despues = gestaloDatosConfiguracionPlataforma($pdo, 1, 1)['configuracion'];
    comprobarConfiguracion(array_intersect_key($despues, gestaloValidarConfiguracionPlataforma($caso)) === gestaloValidarConfiguracionPlataforma($caso),
        'La configuración no se guardó correctamente.');
}
comprobarConfiguracion((int) $pdo->query('SELECT COUNT(*) FROM empresas_plataformas_configuracion WHERE idEmpresa=1 AND idPlataforma=1')->fetchColumn() === 1,
    'Editar creó otra configuración.');
$_POST = ['idPlataforma' => '1', 'modalidadCobro' => 'gratuito'];
comprobarConfiguracion(gestaloDatosConfirmacion($pdo, 'plataforma_configurar', 1, 'Empresa')['sinCambios'],
    'No reconoce una configuración sin cambios.');
$conteo = (int) $pdo->query('SELECT cantidad FROM cambios_configuracion')->fetchColumn();
gestaloGuardarConfiguracionPlataforma($pdo, 1, 1, $_POST, gestaloDatosConfiguracionPlataforma($pdo, 1, 1));
comprobarConfiguracion((int) $pdo->query('SELECT cantidad FROM cambios_configuracion')->fetchColumn() === $conteo,
    'Guardar sin cambios generó una actualización.');
$invalidados = [
    ['modalidadCobro' => 'suscripcion', 'monto' => '2', 'moneda' => 'PEN', 'frecuenciaCobro' => 'por_reserva', 'vigenteDesde' => '2026-01-01'],
    ['modalidadCobro' => 'porcentaje', 'porcentaje' => '100.0001', 'frecuenciaCobro' => 'por_reserva'],
    ['modalidadCobro' => 'porcentaje', 'porcentaje' => '0', 'frecuenciaCobro' => 'por_reserva'],
    ['modalidadCobro' => 'monto_fijo', 'monto' => '0', 'moneda' => 'PEN', 'frecuenciaCobro' => 'por_reserva'],
    ['modalidadCobro' => 'gratuito', 'frecuenciaCobro' => 'mensual'],
    ['modalidadCobro' => 'gratuito', 'monto' => '10'],
    ['modalidadCobro' => 'gratuito', 'metodoPagoCargo' => 'otro'],
    ['modalidadCobro' => 'gratuito', 'referenciaPagoExterna' => 'ref'],
    ['modalidadCobro' => 'porcentaje', 'porcentaje' => '1', 'frecuenciaCobro' => 'por_reserva', 'metodoPagoCargo' => 'invalido'],
    ['modalidadCobro' => 'porcentaje', 'porcentaje' => '1', 'frecuenciaCobro' => 'por_reserva', 'referenciaPagoExterna' => str_repeat('á', 121)],
    ['modalidadCobro' => 'gratuito', 'vigenteDesde' => '2026-02-30'],
    ['modalidadCobro' => 'gratuito', 'vigenteDesde' => '2026-02-01', 'vigenteHasta' => '2026-01-01'],
    ['modalidadCobro' => 'gratuito', 'condiciones' => str_repeat('a', 501)],
];
foreach ($invalidados as $caso) {
    try {
        gestaloValidarConfiguracionPlataforma($caso);
        throw new RuntimeException('Se aceptó una configuración inválida.');
    } catch (InvalidArgumentException $e) {}
}
foreach ([[1, 2], [2, 2]] as [$empresa, $plataforma]) {
    try {
        gestaloDatosConfiguracionPlataforma($pdo, $empresa, $plataforma);
        throw new RuntimeException('Se aceptó una plataforma no habilitada o ajena.');
    } catch (DomainException $e) {}
}

$_SESSION = ['csrf' => str_repeat('c', 64)];
$_SERVER['REQUEST_METHOD'] = 'POST';
$csrf = $_SESSION['csrf'];
$_POST = $casos[1] + ['idPlataforma' => '1', 'csrf' => $csrf];
$estado = gestaloLeerDecision('plataforma_configurar', 1, $csrf);
comprobarConfiguracion(!gestaloConfirmarProcesamiento($estado, $pdo, 'plataforma_configurar', 1, 'Empresa'), 'No pide confirmación.');
$detallesPago = array_column($estado['pendiente']['detalles'], 'nuevo', 'etiqueta');
comprobarConfiguracion($detallesPago['Método de pago del cargo'] === 'Cargo automático a tarjeta'
    && $detallesPago['Referencia de pago externa'] === 'ref-externa', 'La confirmación no incluye los datos de pago.');
$token = $estado['pendiente']['token'];
$_POST = ['csrf' => $csrf, 'gestalo_token' => $token, 'gestalo_decision' => 'cancelar'];
comprobarConfiguracion(gestaloLeerDecision('plataforma_configurar', 1, $csrf)['cancelada'], 'No cancela.');
comprobarConfiguracion(gestaloDatosConfiguracionPlataforma($pdo, 1, 1)['configuracion']['modalidadCobro'] === 'gratuito', 'Cancelar modificó los datos.');

$_POST = $casos[1] + ['idPlataforma' => '1', 'csrf' => $csrf];
$estado = gestaloLeerDecision('plataforma_configurar', 1, $csrf);
gestaloConfirmarProcesamiento($estado, $pdo, 'plataforma_configurar', 1, 'Empresa');
$_POST = ['csrf' => $csrf, 'gestalo_token' => $estado['pendiente']['token'], 'gestalo_decision' => 'aceptar'];
$aceptada = gestaloLeerDecision('plataforma_configurar', 1, $csrf);
comprobarConfiguracion(gestaloConfirmarProcesamiento($aceptada, $pdo, 'plataforma_configurar', 1, 'Empresa'), 'No acepta la confirmación.');
gestaloGuardarConfiguracionPlataforma($pdo, 1, 1, $_POST, $aceptada['antes']);
$guardado = gestaloDatosConfiguracionPlataforma($pdo, 1, 1)['configuracion'];
comprobarConfiguracion($guardado['metodoPagoCargo'] === 'cargo_automatico_tarjeta' && $guardado['referenciaPagoExterna'] === 'ref-externa',
    'No se guardaron los datos de pago confirmados.');
gestaloGuardarConfiguracionPlataforma($pdo, 1, 1, ['modalidadCobro' => 'gratuito'], gestaloDatosConfiguracionPlataforma($pdo, 1, 1));
$guardado = gestaloDatosConfiguracionPlataforma($pdo, 1, 1)['configuracion'];
comprobarConfiguracion($guardado['metodoPagoCargo'] === null && $guardado['referenciaPagoExterna'] === null,
    'Gratuito no limpió los datos de pago.');

$_POST = $casos[1] + ['idPlataforma' => '1', 'csrf' => $csrf];
$estado = gestaloLeerDecision('plataforma_configurar', 1, $csrf);
gestaloConfirmarProcesamiento($estado, $pdo, 'plataforma_configurar', 1, 'Empresa');
$_POST = ['csrf' => $csrf, 'gestalo_token' => $estado['pendiente']['token'], 'gestalo_decision' => 'aceptar'];
$aceptada = gestaloLeerDecision('plataforma_configurar', 1, $csrf);
comprobarConfiguracion(gestaloConfirmarProcesamiento($aceptada, $pdo, 'plataforma_configurar', 1, 'Empresa'), 'No valida la confirmación.');
$pdo->exec('UPDATE empresas_plataformas SET habilitado = 0 WHERE idEmpresa = 1 AND idPlataforma = 1');
try {
    gestaloGuardarConfiguracionPlataforma($pdo, 1, 1, $_POST, $aceptada['antes']);
    throw new RuntimeException('Acepta una plataforma deshabilitada después de confirmar.');
} catch (DomainException $e) {
    comprobarConfiguracion(!$pdo->inTransaction(), 'No revierte el cambio concurrente.');
}
$pdo->exec('UPDATE empresas_plataformas SET habilitado = 1 WHERE idEmpresa = 1 AND idPlataforma = 1');
$antes = gestaloDatosConfiguracionPlataforma($pdo, 1, 1);
$pdo->exec("UPDATE empresas_plataformas_configuracion SET modalidadCobro = 'porcentaje', porcentaje = 1, frecuenciaCobro = 'por_reserva', referenciaPagoExterna = 'Cambio concurrente' WHERE idEmpresa = 1 AND idPlataforma = 1");
try {
    gestaloGuardarConfiguracionPlataforma($pdo, 1, 1, ['modalidadCobro' => 'gratuito'], $antes);
    throw new RuntimeException('Acepta datos de configuración modificados después de confirmar.');
} catch (DomainException $e) {
    comprobarConfiguracion(str_contains($e->getMessage(), 'cambió') && !$pdo->inTransaction(),
        'No rechaza o no revierte la configuración obsoleta.');
}
$pdo->exec("INSERT INTO empresas_plataformas_configuracion (idEmpresa,idPlataforma,modalidadCobro) VALUES (1,1,'gratuito')");
try {
    gestaloDatosConfiguracionPlataforma($pdo, 1, 1);
    throw new RuntimeException('Acepta varias configuraciones existentes.');
} catch (DomainException $e) {
    comprobarConfiguracion(str_contains($e->getMessage(), 'varias configuraciones'), 'No identifica configuraciones múltiples.');
}
echo "Pruebas de configuración de plataformas: correctas.\n";
