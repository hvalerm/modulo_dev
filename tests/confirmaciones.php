<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Confirmaciones/confirmaciones.php';
require_once __DIR__ . '/../Modulos/GESTALO/Configuracion/util/interacciones.php';
require_once __DIR__ . '/mysql_prueba.php';

function verificarConfirmacion(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

$pdo = crearBaseTemporalPrueba();
$pdo->exec('INSERT INTO empresas VALUES (1), (2)');
$pdo->exec("INSERT INTO inmuebles (idInmueble, idEmpresa, nombreInmueble, direccionInmueble, zonaHoraria, habilitado, eliminado) VALUES (1, 1, 'Casa', 'Calle 1', 'America/Lima', 1, 0), (2, 1, 'Edificio', 'Calle 2', 'America/Lima', 1, 0), (3, 2, 'Otra empresa', 'Calle 3', 'America/Lima', 1, 0)");
$pdo->exec("INSERT INTO alojamientos (idAlojamiento, idEmpresa, idInmueble, nombreAlojamiento, disponible, habilitado, eliminado) VALUES (1, 1, 1, 'Habitación', 1, 1, 0)");
$pdo->exec("CREATE PROCEDURE sp_gestalo_gastos_mensuales_listar(IN p_empresa INT, IN p_actor INT, IN p_inmueble INT) SELECT 0 AS configurado WHERE 1 = 0");
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SESSION = ['csrf' => str_repeat('c', 64), 'usuario_id' => 1];
$csrf = $_SESSION['csrf'];
verificarConfirmacion(gestaloConfirmacionesHabilitadas($pdo, 1),
    'La confirmacion debe estar activada si la empresa no tiene preferencia guardada.');
gestaloGuardarPreferenciaConfirmaciones($pdo, 1, false);
verificarConfirmacion(!gestaloConfirmacionesHabilitadas($pdo, 1),
    'No guarda la preferencia que desactiva confirmaciones.');
$_POST = ['nombreInmueble' => 'Casa sin popup', 'direccionInmueble' => 'Calle', 'zonaHoraria' => 'America/Lima', 'horaEntrada' => '15:00', 'horaSalida' => '11:00'];
$sinPopup = gestaloLeerDecision('inmueble_crear', 1, $csrf);
verificarConfirmacion(gestaloConfirmarProcesamiento($sinPopup, $pdo, 'inmueble_crear', 1, 'Empresa')
    && $sinPopup['confirmacionOmitida'] && $sinPopup['pendiente'] === null
    && $sinPopup['datos']['nombreInmueble'] === 'Casa sin popup',
    'Con confirmaciones desactivadas no omite el popup conservando los datos validados.');
gestaloGuardarPreferenciaConfirmaciones($pdo, 1, true);
verificarConfirmacion(gestaloConfirmacionesHabilitadas($pdo, 1),
    'No guarda la preferencia que activa confirmaciones.');

$casos = [
    'inmueble_crear' => ['nombreInmueble' => 'Casa nueva', 'direccionInmueble' => 'Calle nueva', 'zonaHoraria' => 'America/Lima', 'horaEntrada' => '15:00', 'horaSalida' => '11:00', 'habilitado' => '1'],
    'alojamiento_crear' => ['idInmueble' => '1', 'nombreAlojamiento' => 'Habitación nueva', 'disponible' => '1', 'tipoMoneda' => 'PEN', 'precio' => '120.00'],
    'inmueble_habilitar' => ['idInmueble' => '1', 'habilitado' => '0'],
    'alojamiento_habilitar' => ['idAlojamiento' => '1', 'habilitado' => '0'],
    'inmueble_actualizar' => ['idInmueble' => '1', 'nombreInmueble' => 'Casa editada', 'direccionInmueble' => 'Calle editada', 'zonaHoraria' => 'Europe/Madrid', 'horaEntrada' => '15:00', 'horaSalida' => '11:00'],
    'alojamiento_actualizar' => ['idAlojamiento' => '1', 'idInmueble' => '2', 'nombreAlojamiento' => 'Habitación editada', 'habilitado' => '1', 'tipoMoneda' => 'PEN', 'precio' => '120.00'],
    'inmueble_eliminar' => ['tipo' => 'inmueble', 'idInmueble' => '1', 'modo' => 'trasladar', 'idDestino' => '2'],
    'alojamiento_eliminar' => ['tipo' => 'alojamiento', 'idInmueble' => '1', 'idAlojamiento' => '1'],
];
foreach ($casos as $accion => $datos) {
    $antes = instantaneaPrueba($pdo);
    $_POST = $datos + ['csrf' => $csrf, 'empresa' => '1'];
    $estado = gestaloLeerDecision($accion, 1, $csrf);
    verificarConfirmacion(!gestaloConfirmarProcesamiento($estado, $pdo, $accion, 1, 'Empresa'),
        'La primera solicitud permite ejecutar la acción.');
    verificarConfirmacion(instantaneaPrueba($pdo) === $antes,
        'Preparar la confirmación escribe en la base de datos.');
    $token = $estado['pendiente']['token'];
    $_POST = ['csrf' => $csrf, 'empresa' => '1', 'gestalo_token' => $token, 'gestalo_decision' => 'cancelar'];
    $cancelada = gestaloLeerDecision($accion, 1, $csrf);
    verificarConfirmacion($cancelada['cancelada'] && !$cancelada['aceptada']
        && instantaneaPrueba($pdo) === $antes,
        'Cancelar no conserva la decisión o modifica la base.');
    try {
        gestaloConfirmarProcesamiento($cancelada, $pdo, $accion, 1, 'Empresa');
        throw new RuntimeException('Una cancelación vuelve a abrir la confirmación.');
    } catch (InvalidArgumentException $e) {
        verificarConfirmacion($cancelada['pendiente'] === null, 'Cancelar crea otro diálogo.');
    }
    ob_start();
    gestaloMostrarInteracciones($cancelada);
    $html = ob_get_clean();
    verificarConfirmacion(str_contains($html, 'gestalo-notificacion cancelada') && str_contains($html, 'role="status"'),
        'La cancelación no muestra la notificación accesible roja.');

    $_POST = $datos + ['csrf' => $csrf, 'empresa' => '1'];
    $estado = gestaloLeerDecision($accion, 1, $csrf);
    gestaloConfirmarProcesamiento($estado, $pdo, $accion, 1, 'Empresa');
    $token = $estado['pendiente']['token'];
    $_POST = ['csrf' => $csrf, 'empresa' => '1', 'gestalo_token' => $token, 'gestalo_decision' => 'aceptar'];
    $aceptada = gestaloLeerDecision($accion, 1, $csrf);
    verificarConfirmacion($aceptada['aceptada']
        && gestaloConfirmarProcesamiento($aceptada, $pdo, $accion, 1, 'Empresa'),
        'Aceptar no recupera y vuelve a validar los datos originales.');
    verificarConfirmacion(instantaneaPrueba($pdo) === $antes,
        'Validar la aceptación ejecuta escrituras antes del servicio de la acción.');
    $_POST = ['csrf' => $csrf, 'empresa' => '1', 'gestalo_token' => $token, 'gestalo_decision' => 'aceptar'];
    $repetida = gestaloLeerDecision($accion, 1, $csrf);
    verificarConfirmacion($repetida['error'] !== '' && !$repetida['aceptada'],
        'Permite reutilizar una confirmación consumida.');
}

$_POST = $casos['inmueble_actualizar'] + ['csrf' => $csrf];
$estado = gestaloLeerDecision('inmueble_actualizar', 1, $csrf);
gestaloConfirmarProcesamiento($estado, $pdo, 'inmueble_actualizar', 1, 'Empresa');
$token = $estado['pendiente']['token'];
foreach ([
    ['accion' => 'alojamiento_actualizar', 'empresa' => 1, 'csrf' => $csrf],
    ['accion' => 'inmueble_actualizar', 'empresa' => 2, 'csrf' => $csrf],
    ['accion' => 'inmueble_actualizar', 'empresa' => 1, 'csrf' => 'incorrecto'],
] as $intento) {
    $_POST = ['csrf' => $intento['csrf'], 'empresa' => (string) $intento['empresa'], 'gestalo_token' => $token, 'gestalo_decision' => 'aceptar'];
    $rechazada = gestaloLeerDecision($intento['accion'], $intento['empresa'], $csrf);
    verificarConfirmacion($rechazada['error'] !== '' && !$rechazada['aceptada'],
        'La confirmación no valida acción, empresa o CSRF.');
}
$_POST = ['csrf' => $csrf, 'empresa' => '1', 'gestalo_token' => $token, 'gestalo_decision' => 'aceptar', 'nombreInmueble' => 'Alterado'];
verificarConfirmacion(gestaloLeerDecision('inmueble_actualizar', 1, $csrf)['error'] !== '',
    'Permite alterar los datos enviados al aceptar.');
$_POST = ['csrf' => $csrf, 'empresa' => '1', 'gestalo_token' => $token, 'gestalo_decision' => 'aceptar'];
$estado = gestaloLeerDecision('inmueble_actualizar', 1, $csrf);
$pdo->exec("UPDATE inmuebles SET direccionInmueble = 'Cambio concurrente' WHERE idInmueble = 1");
try {
    gestaloConfirmarProcesamiento($estado, $pdo, 'inmueble_actualizar', 1, 'Empresa');
    throw new RuntimeException('Permite aceptar datos distintos de los presentados.');
} catch (DomainException $e) {
    verificarConfirmacion(str_contains($e->getMessage(), 'cambiaron'), 'No informa la modificación concurrente.');
}

$_POST = ['idInmueble' => '1', 'nombreInmueble' => 'Casa', 'direccionInmueble' => 'Cambio concurrente', 'zonaHoraria' => 'America/Lima', 'horaEntrada' => '15:00', 'horaSalida' => '11:00', 'csrf' => $csrf];
$estado = gestaloLeerDecision('inmueble_actualizar', 1, $csrf);
gestaloConfirmarProcesamiento($estado, $pdo, 'inmueble_actualizar', 1, 'Empresa');
verificarConfirmacion($estado['pendiente']['sinCambios'], 'No identifica los datos sin cambios.');
$token = $estado['pendiente']['token'];
$_SESSION['gestalo_confirmaciones'][$token]['expira'] = time() - 1;
$_POST = ['csrf' => $csrf, 'empresa' => '1', 'gestalo_token' => $token, 'gestalo_decision' => 'aceptar'];
verificarConfirmacion(gestaloLeerDecision('inmueble_actualizar', 1, $csrf)['error'] !== '',
    'Permite aceptar una confirmación expirada.');

$_POST = ['nombreInmueble' => 'CASA', 'direccionInmueble' => 'Calle', 'zonaHoraria' => 'America/Lima', 'horaEntrada' => '15:00', 'horaSalida' => '11:00'];
try {
    gestaloDatosConfirmacion($pdo, 'inmueble_crear', 1, 'Empresa');
    throw new RuntimeException('Muestra confirmación para un nombre duplicado.');
} catch (DomainException $e) {
    verificarConfirmacion(str_contains($e->getMessage(), 'ya está en uso'), 'No valida el duplicado antes de confirmar.');
}
$_POST = ['idInmueble' => '3', 'nombreAlojamiento' => 'Ajeno'];
try {
    gestaloDatosConfirmacion($pdo, 'alojamiento_crear', 1, 'Empresa');
    throw new RuntimeException('Muestra confirmación para un inmueble de otra empresa.');
} catch (DomainException $e) {
}
$_POST = ['tipo' => 'inmueble', 'idInmueble' => '2', 'modo' => 'solo'];
try {
    gestaloDatosConfirmacion($pdo, 'alojamiento_eliminar', 1, 'Empresa');
    throw new RuntimeException('El acceso Eliminar alojamiento permite eliminar un inmueble.');
} catch (InvalidArgumentException $e) {
    verificarConfirmacion(str_contains($e->getMessage(), 'alojamiento'), 'El rechazo de otra acción no es claro.');
}
$_POST = ['nombreInmueble' => '<script>alert(1)</script>', 'direccionInmueble' => 'Calle', 'zonaHoraria' => 'America/Lima', 'horaEntrada' => '15:00', 'horaSalida' => '11:00'];
$estado = gestaloLeerDecision('inmueble_crear', 1, $csrf);
gestaloConfirmarProcesamiento($estado, $pdo, 'inmueble_crear', 1, 'Empresa');
ob_start();
gestaloMostrarInteracciones($estado);
$html = ob_get_clean();
verificarConfirmacion(str_contains($html, '&lt;script&gt;alert(1)&lt;/script&gt;')
    && !str_contains($html, '<script>alert(1)</script>'), 'El diálogo interpreta los datos como HTML.');
$datosUnidad = ['nombreInmueble' => 'Unidad', 'direccionInmueble' => 'Calle', 'zonaHoraria' => 'America/Lima', 'horaEntrada' => '15:00', 'horaSalida' => '11:00',
    'tipoMonedaAlojamiento' => 'PEN', 'precioAlojamiento' => '120.00',
    'esAlojamiento' => '1', 'descripcionAlojamiento' => '<script>prueba</script>',
    'disponibleAlojamiento' => '1', 'empresa' => '1', 'csrf' => $csrf];
$_POST = $datosUnidad;
$antes = instantaneaPrueba($pdo);
$estado = gestaloLeerDecision('inmueble_crear', 1, $csrf);
gestaloConfirmarProcesamiento($estado, $pdo, 'inmueble_crear', 1, 'Empresa');
ob_start();
gestaloMostrarInteracciones($estado);
$html = ob_get_clean();
verificarConfirmacion(str_contains($html, 'Es también un alojamiento')
    && str_contains($html, '&lt;script&gt;prueba&lt;/script&gt;')
    && $estado['pendiente']['datos']['nombreAlojamiento'] === 'Unidad'
    && !str_contains($html, '<script>prueba</script>')
    && instantaneaPrueba($pdo) === $antes,
    'La confirmacion de la unidad omite sus datos, interpreta HTML o escribe antes de aceptar.');
$_POST = ['empresa' => '1', 'csrf' => $csrf, 'gestalo_token' => $estado['pendiente']['token'], 'gestalo_decision' => 'cancelar'];
$cancelada = gestaloLeerDecision('inmueble_crear', 1, $csrf);
verificarConfirmacion($cancelada['cancelada'] && $_POST['esAlojamiento'] === '1'
    && $_POST['descripcionAlojamiento'] === '<script>prueba</script>',
    'Cancelar pierde los datos del alojamiento unico.');
$_POST = $datosUnidad;
$estado = gestaloLeerDecision('inmueble_crear', 1, $csrf);
gestaloConfirmarProcesamiento($estado, $pdo, 'inmueble_crear', 1, 'Empresa');
$_POST = ['empresa' => '1', 'csrf' => $csrf, 'gestalo_token' => $estado['pendiente']['token'], 'gestalo_decision' => 'aceptar'];
$aceptada = gestaloLeerDecision('inmueble_crear', 1, $csrf);
verificarConfirmacion(gestaloConfirmarProcesamiento($aceptada, $pdo, 'inmueble_crear', 1, 'Empresa')
    && $_POST['disponibleAlojamiento'] === '1' && !isset($_POST['habilitadoAlojamiento']),
    'Aceptar no recupera o revalida los estados independientes del alojamiento.');
$idUnidad = gestaloCrearInmueble($pdo, 1, 'Unidad editable', 'Calle', 'America/Lima', '15:00', '11:00', true, [
    'nombre' => 'Alojamiento unico', 'tipoMoneda' => 'PEN', 'precio' => '120.00', 'descripcion' => 'Descripcion', 'disponible' => false, 'habilitado' => true,
]);
$datosEditar = ['empresa' => '1', 'csrf' => $csrf, 'idInmueble' => (string) $idUnidad,
    'tipoMonedaAlojamiento' => 'PEN', 'precioAlojamiento' => '120.00',
    'nombreInmueble' => 'Unidad editable', 'direccionInmueble' => 'Calle', 'zonaHoraria' => 'America/Lima', 'horaEntrada' => '15:00', 'horaSalida' => '11:00',
    'descripcionAlojamiento' => 'Descripcion', 'habilitadoAlojamiento' => '1'];
$_POST = $datosEditar;
$estado = gestaloLeerDecision('inmueble_actualizar', 1, $csrf);
gestaloConfirmarProcesamiento($estado, $pdo, 'inmueble_actualizar', 1, 'Empresa');
verificarConfirmacion($estado['pendiente']['sinCambios'], 'No detecta una unidad sin cambios con Disponible desmarcado.');
$_POST = $datosEditar + ['esAlojamiento' => '0'];
try {
    gestaloDatosConfirmacion($pdo, 'inmueble_actualizar', 1, 'Empresa');
    throw new RuntimeException('Acepta modificar el tipo al editar.');
} catch (InvalidArgumentException $e) {
    verificarConfirmacion(str_contains($e->getMessage(), 'tipo'), 'El rechazo del cambio de tipo no es claro.');
}
$_POST = array_replace($datosEditar, ['descripcionAlojamiento' => 'Descripcion nueva']);
$estado = gestaloLeerDecision('inmueble_actualizar', 1, $csrf);
gestaloConfirmarProcesamiento($estado, $pdo, 'inmueble_actualizar', 1, 'Empresa');
$idUnico = (int) $estado['pendiente']['antes']['alojamiento']['idAlojamiento'];
$pdo->exec("UPDATE alojamientos SET descripcion = 'Cambio posterior' WHERE idAlojamiento = $idUnico");
$_POST = ['empresa' => '1', 'csrf' => $csrf, 'gestalo_token' => $estado['pendiente']['token'], 'gestalo_decision' => 'aceptar'];
$aceptada = gestaloLeerDecision('inmueble_actualizar', 1, $csrf);
try {
    gestaloConfirmarProcesamiento($aceptada, $pdo, 'inmueble_actualizar', 1, 'Empresa');
    throw new RuntimeException('Confirma con datos del alojamiento que ya cambiaron.');
} catch (DomainException $e) {
    verificarConfirmacion(str_contains($e->getMessage(), 'cambiaron'), 'No informa del cambio concurrente.');
}
$pdo->exec("UPDATE alojamientos SET descripcion = 'Descripcion original' WHERE idAlojamiento = 1");
$datosEditarAlojamiento = ['idAlojamiento' => '1', 'idInmueble' => '1', 'nombreAlojamiento' => 'Habitación',
    'tipoMoneda' => 'PEN', 'precio' => '0.00',
    'descripcionAlojamiento' => 'Descripcion original', 'disponible' => '1', 'habilitado' => '1'];
$_POST = $datosEditarAlojamiento;
verificarConfirmacion(gestaloDatosConfirmacion($pdo, 'alojamiento_actualizar', 1, 'Empresa')['sinCambios'],
    'No detecta un alojamiento sin cambios con descripcion.');
$_POST['descripcionAlojamiento'] = 'Descripcion <editada>';
$estado = gestaloLeerDecision('alojamiento_actualizar', 1, $csrf);
gestaloConfirmarProcesamiento($estado, $pdo, 'alojamiento_actualizar', 1, 'Empresa');
$detalles = array_column($estado['pendiente']['detalles'], null, 'etiqueta');
verificarConfirmacion(!$estado['pendiente']['sinCambios']
    && $detalles['Descripción del alojamiento']['anterior'] === 'Descripcion original'
    && $detalles['Descripción del alojamiento']['nuevo'] === 'Descripcion <editada>',
    'El popup omite el cambio de descripcion o los valores anteriores y nuevos.');
$pdo->exec("UPDATE alojamientos SET descripcion = 'Cambio concurrente' WHERE idAlojamiento = 1");
$_POST = ['empresa' => '1', 'csrf' => $csrf, 'gestalo_token' => $estado['pendiente']['token'], 'gestalo_decision' => 'aceptar'];
$aceptada = gestaloLeerDecision('alojamiento_actualizar', 1, $csrf);
try {
    gestaloConfirmarProcesamiento($aceptada, $pdo, 'alojamiento_actualizar', 1, 'Empresa');
    throw new RuntimeException('Acepta editar una descripcion que cambio desde la confirmacion.');
} catch (DomainException $e) {
    verificarConfirmacion(str_contains($e->getMessage(), 'cambiaron'), 'No informa del cambio concurrente de descripcion.');
}
$_POST = array_replace($datosEditarAlojamiento, ['descripcionAlojamiento' => 'Cambio concurrente', 'precio' => '0']);
verificarConfirmacion(gestaloDatosConfirmacion($pdo, 'alojamiento_actualizar', 1, 'Empresa')['sinCambios'],
    'El precio cero no se compara con su representacion decimal canonica.');
$_POST['tipoMoneda'] = 'EUR';
$_POST['precio'] = '15.75';
$estado = gestaloLeerDecision('alojamiento_actualizar', 1, $csrf);
gestaloConfirmarProcesamiento($estado, $pdo, 'alojamiento_actualizar', 1, 'Empresa');
$detalles = array_column($estado['pendiente']['detalles'], null, 'etiqueta');
verificarConfirmacion(!$estado['pendiente']['sinCambios']
    && $detalles['Tipo de moneda']['anterior'] === 'PEN' && $detalles['Tipo de moneda']['nuevo'] === 'EUR'
    && $detalles['Precio']['anterior'] === '0.00' && $detalles['Precio']['nuevo'] === '15.75',
    'La confirmacion no compara moneda y precio anteriores y nuevos.');
$pdo->exec("UPDATE alojamientos SET precio = '1.00' WHERE idAlojamiento = 1");
$_POST = ['empresa' => '1', 'csrf' => $csrf, 'gestalo_token' => $estado['pendiente']['token'], 'gestalo_decision' => 'aceptar'];
$aceptada = gestaloLeerDecision('alojamiento_actualizar', 1, $csrf);
try {
    gestaloConfirmarProcesamiento($aceptada, $pdo, 'alojamiento_actualizar', 1, 'Empresa');
    throw new RuntimeException('Acepta un precio que cambio desde la confirmacion.');
} catch (DomainException $e) {
    verificarConfirmacion(str_contains($e->getMessage(), 'cambiaron'), 'No informa del cambio concurrente de precio.');
}
echo "Pruebas de confirmaciones: correctas.\n";
