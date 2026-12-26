<?php
require_once __DIR__ . '/../Compartidos/consultas.php';
require_once __DIR__ . '/../Compartidos/eliminaciones.php';
require_once __DIR__ . '/../Plataformas/plataformas.php';
require_once __DIR__ . '/../Reservas/reservas.php';
require_once __DIR__ . '/../Inventario/inventario.php';
require_once __DIR__ . '/../Inventario/Compras/compras.php';
require_once __DIR__ . '/../Solicitudes/solicitudes.php';
require_once __DIR__ . '/Reservas/confirmaciones-reservas.php';
require_once __DIR__ . '/confirmaciones-plataformas.php';
require_once __DIR__ . '/Personal/confirmaciones-personal.php';
require_once __DIR__ . '/Inventario/confirmaciones-inventario.php';
require_once __DIR__ . '/confirmaciones-datos.php';

function cuentaPuedeAdministrarConfirmacionesGestalo(PDO $pdo, int $idCuenta, int $idEmpresa): bool
{
    $stmt = $pdo->prepare(
        'SELECT c.nombreCargo FROM v_emp_empresas_cuentas ec
         INNER JOIN v_emp_cargos c ON c.idCargo = ec.idCargo
         WHERE ec.idCuenta = ? AND ec.idEmpresa = ?
           AND ec.habilitado = 1 AND c.estado = 1'
    );
    $stmt->execute([$idCuenta, $idEmpresa]);
    $cargos = $stmt->fetchAll(PDO::FETCH_COLUMN);
    return in_array('Administrador', $cargos, true) || in_array('Anfitrion', $cargos, true);
}

function gestaloEntradaCobrosConfirmacion(PDO $pdo, int $empresa, array $reserva): array
{
    if (isset($_POST['entradaCobros'])) {
        if (!is_array($_POST['entradaCobros'])) {
            throw new InvalidArgumentException('La selección financiera de la reserva no es válida.');
        }
        return $_POST['entradaCobros'];
    }
    $checkInLocal = $_POST['checkInConfirmado'] ?? null;
    $checkOutLocal = $_POST['checkOutConfirmado'] ?? null;
    if (!is_string($checkInLocal) || !is_string($checkOutLocal)) {
        throw new InvalidArgumentException('Completa las fechas confirmadas de entrada y salida.');
    }
    $baseCobro = is_string($_POST['baseCobro'] ?? null) ? $_POST['baseCobro'] : '';
    $checkIn = gestaloParsearFechaReserva(
        $checkInLocal, 'check-in confirmado', $reserva['zonaHoraria'], $reserva['previstoCheckIn']
    );
    $checkOut = gestaloParsearFechaReserva(
        $checkOutLocal, 'check-out confirmado', $reserva['zonaHoraria'], $reserva['previstoCheckOut']
    );
    if (isset($_POST['nochesBase']) && !is_array($_POST['nochesBase'])) {
        throw new InvalidArgumentException('La selección de noches base no es válida.');
    }
    $nochesBase = $_POST['nochesBase'] ?? [];
    foreach ($nochesBase as $fecha) {
        if (!is_string($fecha)) throw new InvalidArgumentException('La selección de noches base no es válida.');
    }
    if (($_POST['accionFormulario'] ?? null) === 'actualizarNoches') {
        $fechasElegibles = $baseCobro === 'previstas'
            ? gestaloFechasNochesReserva($reserva['previstoCheckIn'], $reserva['previstoCheckOut'], $reserva['zonaHoraria'])
            : gestaloFechasNochesReserva($checkIn, $checkOut, $reserva['zonaHoraria']);
        $nochesBase = array_values(array_intersect($nochesBase, $fechasElegibles));
    }
    $cargosNuevos = $_POST['cargosNuevos'] ?? [];
    if (!is_array($cargosNuevos)) {
        throw new InvalidArgumentException('La cantidad de cargos nuevos no es válida.');
    }
    foreach ($cargosNuevos as $cargo) {
        if (!is_array($cargo)
            || !is_string($cargo['descripcion'] ?? null)
            || !is_string($cargo['importe'] ?? null)
            || (isset($cargo['noches']) && !is_array($cargo['noches']))) {
            throw new InvalidArgumentException('Completa los datos de cada cargo nuevo.');
        }
        foreach ($cargo['noches'] ?? [] as $fecha) {
            if (!is_string($fecha)) throw new InvalidArgumentException('Las noches de un cargo nuevo no son válidas.');
        }
    }
    $cargosNuevos = array_values(array_filter($cargosNuevos, static function ($cargo): bool {
        if (!is_array($cargo)) return true;
        $sinDescripcion = trim((string) ($cargo['descripcion'] ?? '')) === '';
        $sinImporte = trim((string) ($cargo['importe'] ?? '')) === '';
        $sinNoches = !is_array($cargo['noches'] ?? null) || $cargo['noches'] === [];
        return !($sinDescripcion && $sinImporte && $sinNoches);
    }));
    if (count($cargosNuevos) > 25) {
        throw new InvalidArgumentException('La cantidad de cargos nuevos no es válida.');
    }
    $entrada = [
        'baseCobro' => $baseCobro,
        'checkIn' => $checkIn,
        'checkOut' => $checkOut,
        'tarifaNochesNuevas' => is_string($_POST['tarifaNochesNuevas'] ?? null) ? $_POST['tarifaNochesNuevas'] : '',
        'precioManual' => is_string($_POST['precioManual'] ?? null) ? trim($_POST['precioManual']) : null,
        'nochesBase' => $nochesBase,
        'cargosNoches' => [],
        'cargosNuevos' => $cargosNuevos,
    ];
    $seleccionesCargos = $_POST['cargosNoches'] ?? [];
    if (!is_array($seleccionesCargos)) {
        throw new InvalidArgumentException('La selección de cargos extra no es válida.');
    }
    foreach (gestaloCargosExtraReserva($pdo, $empresa, (int) $reserva['idEstancia']) as $cargo) {
        $seleccion = $seleccionesCargos[(string) $cargo['id']] ?? [];
        if (!is_array($seleccion)) {
            throw new InvalidArgumentException('La selección de noches de un cargo extra no es válida.');
        }
        $entrada['cargosNoches'][(string) $cargo['id']] = $seleccion;
    }
    return $entrada;
}

function gestaloLeerDecision(string $accion, int $idEmpresa, string $csrf): array
{
    $estado = ['aceptada' => false, 'cancelada' => false, 'confirmacionOmitida' => false,
        'pendiente' => null, 'error' => '', 'sinCambios' => false];
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST'
        || (!isset($_POST['gestalo_decision']) && !isset($_POST['gestalo_token']))) {
        return $estado;
    }
    $rechazar = static function (int $codigo, string $mensaje) use ($estado): array {
        http_response_code($codigo);
        error_log('GESTALO: confirmación rechazada: ' . $mensaje);
        return array_replace($estado, ['error' => $mensaje]);
    };
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
        return $rechazar(403, 'Solicitud no válida. Recarga la página e inténtalo de nuevo.');
    }
    if (array_diff(array_keys($_POST), ['empresa', 'csrf', 'gestalo_token', 'gestalo_decision', 'accion'])
        || !in_array($_POST['gestalo_decision'] ?? null, ['aceptar', 'cancelar'], true)
        || !is_string($_POST['gestalo_token'] ?? null)
        || !preg_match('/\A[a-f0-9]{64}\z/', $_POST['gestalo_token'])) {
        return $rechazar(400, 'La decisión o los datos de confirmación fueron alterados.');
    }
    $token = $_POST['gestalo_token'];
    $registro = $_SESSION['gestalo_confirmaciones'][$token] ?? null;
    if (!is_array($registro) || $registro['accion'] !== $accion || $registro['empresa'] !== $idEmpresa) {
        return $rechazar(409, 'Esta confirmación no corresponde a la acción o ya fue utilizada.');
    }
    unset($_SESSION['gestalo_confirmaciones'][$token]);
    if ($registro['expira'] < time()) {
        return $rechazar(410, 'La confirmación expiró. Solicita nuevamente la acción.');
    }
    $decision = $_POST['gestalo_decision'];
    $_POST = $registro['datos'] + ['empresa' => (string) $idEmpresa, 'csrf' => $csrf];
    $estado['aceptada'] = $decision === 'aceptar';
    $estado['cancelada'] = $decision === 'cancelar';
    $estado['datos'] = $registro['datos'];
    $estado['antes'] = $registro['antes'];
    $estado['detalles'] = $registro['detalles'];
    return $estado;
}

function gestaloConfirmacionesHabilitadas(PDO $pdo, int $idEmpresa): bool
{
    $stmt = $pdo->prepare(
        'SELECT confirmarAcciones FROM vw_gestalo_configuracion_empresa WHERE idEmpresa = ?'
    );
    $stmt->execute([$idEmpresa]);
    $valor = $stmt->fetchColumn();
    return $valor === false || (bool) $valor;
}

function gestaloGuardarPreferenciaConfirmaciones(PDO $pdo, int $idEmpresa, bool $habilitada): void
{
    $stmt = $pdo->prepare('CALL sp_gestalo_guardar_confirmaciones_empresa(?, ?)');
    $stmt->execute([$idEmpresa, $habilitada ? 1 : 0]);
    $stmt->closeCursor();
}

function gestaloDatosConfirmacionEliminacion(PDO $pdo, int $idEmpresa, string $nombreEmpresa): array
{
    $idInmueble = filter_var($_POST['idInmueble'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $tipo = $_POST['tipo'] ?? null;
    if ($idInmueble === false || !in_array($tipo, ['inmueble', 'alojamiento'], true)) {
        throw new InvalidArgumentException('La solicitud de eliminación no es válida.');
    }
    $datos = ['tipo' => $tipo, 'idInmueble' => (string) $idInmueble];
    if ($tipo === 'alojamiento') {
        $idAlojamiento = filter_var($_POST['idAlojamiento'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($idAlojamiento === false) {
            throw new InvalidArgumentException('El alojamiento indicado no es válido.');
        }
        $antes = gestaloPrepararEliminacionAlojamiento($pdo, $idEmpresa, $idInmueble, $idAlojamiento);
        $datos['idAlojamiento'] = (string) $idAlojamiento;
        $titulo = 'Eliminar alojamiento';
        $detallesAccion = [
            ['etiqueta' => 'Alojamiento', 'nuevo' => $antes['alojamiento']['nombreAlojamiento'] . ' (ID ' . $idAlojamiento . ')'],
            ['etiqueta' => 'Acción', 'nuevo' => 'Eliminar lógicamente este alojamiento. El inmueble y los demás alojamientos se conservarán.'],
        ];
    } else {
        $modo = $_POST['modo'] ?? null;
        if (!in_array($modo, ['solo', 'todos', 'trasladar'], true)) {
            throw new InvalidArgumentException('Selecciona una opción de eliminación válida.');
        }
        $datos['modo'] = $modo;
        $idDestino = null;
        if ($modo === 'trasladar') {
            $idDestino = filter_var($_POST['idDestino'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($idDestino === false) {
                throw new InvalidArgumentException('Selecciona un inmueble destino válido.');
            }
            $datos['idDestino'] = (string) $idDestino;
        }
        $antes = gestaloPrepararEliminacionInmueble($pdo, $idEmpresa, $idInmueble, $modo, $idDestino);
        $titulo = $modo === 'trasladar' ? 'Trasladar alojamientos y eliminar inmueble' : 'Eliminar inmueble';
        $detallesAccion = [
            ['etiqueta' => 'Alojamientos afectados', 'nuevo' => (string) count($antes['alojamientos'])],
            ['etiqueta' => 'Acción', 'nuevo' => $modo === 'trasladar'
                ? 'Trasladar los alojamientos no eliminados y eliminar lógicamente el inmueble de origen.'
                : 'Eliminar lógicamente el inmueble y sus alojamientos no eliminados.'],
        ];
        if ($antes['destino'] !== null) {
            $detallesAccion[] = ['etiqueta' => 'Inmueble destino', 'nuevo' => $antes['destino']['nombreInmueble'] . ' (ID ' . $idDestino . ')'];
        }
        foreach ($antes['alojamientos'] as $alojamiento) {
            $detallesAccion[] = ['etiqueta' => 'Alojamiento', 'nuevo' => $alojamiento['nombreAlojamiento'] . ' (ID ' . $alojamiento['idAlojamiento'] . ')'];
        }
    }
    return [
        'datos' => $datos, 'antes' => $antes, 'titulo' => $titulo, 'sinCambios' => false,
        'detalles' => [
            ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
            ['etiqueta' => 'Inmueble de origen', 'nuevo' => $antes['inmueble']['nombreInmueble'] . ' (ID ' . $idInmueble . ')'],
            ...$detallesAccion,
        ],
    ];
}

function gestaloConfirmarProcesamiento(array &$estado, PDO $pdo, string $accion, int $idEmpresa, string $nombreEmpresa, ?array $plataformaActual = null, bool $confirmacionObligatoria = false): bool
{
    if ($estado['cancelada'] || $estado['error'] !== '') {
        throw new InvalidArgumentException('No se puede procesar una decisión cancelada o inválida.');
    }
    $preparada = gestaloDatosConfirmacion($pdo, $accion, $idEmpresa, $nombreEmpresa, $plataformaActual);
    $eliminacion = in_array($accion, ['inmueble_eliminar', 'alojamiento_eliminar', 'personal_eliminar',
        'personal_falta_anular', 'personal_tarea_anular', 'personal_vacaciones_anular', 'personal_turno_anular'], true);
    $gastoEliminado = $accion === 'gasto_mensual' && ($preparada['datos']['accionGasto'] ?? '') === 'eliminar_personalizado';
    if ($accion === 'inmueble_actualizar') {
        foreach ($preparada['antes']['gastosLote'] ?? [] as $gasto) {
            if (($gasto['datos']['accionGasto'] ?? '') === 'eliminar_personalizado' && !$gasto['sinCambios']) {
                $gastoEliminado = true;
                break;
            }
        }
    }
    if ($eliminacion || $gastoEliminado) {
        $conDeshabilitacion = in_array($accion, ['inmueble_eliminar', 'alojamiento_eliminar', 'personal_eliminar', 'gasto_mensual'], true)
            || $gastoEliminado;
        $preparada['detalles'][] = [
            'etiqueta' => 'Acción irreversible',
            'nuevo' => 'Los registros eliminados no podrán recuperarse desde GESTALO.'
                . ($conDeshabilitacion ? ' Si deseas conservarlos para usarlos después, deshabilítalos en lugar de eliminarlos.' : ''),
            'advertencia' => true,
        ];
        $preparada['confirmacionObligatoria'] = true;
    }
    if ($estado['aceptada']) {
        if ($estado['datos'] !== $preparada['datos'] || $estado['antes'] !== $preparada['antes']
            || $estado['detalles'] !== $preparada['detalles']) {
            throw new DomainException('Los datos cambiaron desde la confirmación. Revisa y solicita nuevamente la acción.');
        }
        $estado['sinCambios'] = $preparada['sinCambios'];
        return true;
    }
    if (!$confirmacionObligatoria && empty($preparada['confirmacionObligatoria'])
        && !gestaloConfirmacionesHabilitadas($pdo, $idEmpresa)) {
        $estado['datos'] = $preparada['datos'];
        $estado['antes'] = $preparada['antes'];
        $estado['detalles'] = $preparada['detalles'];
        $estado['sinCambios'] = $preparada['sinCambios'];
        $estado['confirmacionOmitida'] = true;
        return true;
    }
    foreach ($_SESSION['gestalo_confirmaciones'] ?? [] as $token => $registro) {
        if ($registro['expira'] < time()) {
            unset($_SESSION['gestalo_confirmaciones'][$token]);
        }
    }
    if (count($_SESSION['gestalo_confirmaciones'] ?? []) >= 20) {
        throw new DomainException('Hay demasiadas confirmaciones pendientes. Cancela alguna o espera unos minutos.');
    }
    $token = bin2hex(random_bytes(32));
    $_SESSION['gestalo_confirmaciones'][$token] = [
        'accion' => $accion, 'empresa' => $idEmpresa, 'datos' => $preparada['datos'],
        'antes' => $preparada['antes'], 'detalles' => $preparada['detalles'], 'expira' => time() + 600,
    ];
    $estado['pendiente'] = $preparada + ['token' => $token, 'empresa' => $idEmpresa];
    return false;
}
