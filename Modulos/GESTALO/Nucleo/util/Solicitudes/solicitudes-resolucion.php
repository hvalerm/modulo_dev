<?php
function gestaloPrepararResolucionSolicitudInventario(
    PDO $pdo,
    int $idEmpresa,
    string $nombreEmpresa,
    array $entrada
): array {
    $idSolicitud = filter_var($entrada['idSolicitud'] ?? null, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
    $decisionesEntrada = $entrada['decisiones'] ?? [];
    $ejecutar = $entrada['ejecutarMovimientos'] ?? '0';
    $aceptarTodo = $entrada['aceptarTodo'] ?? '0';
    $respuesta = $entrada['respuestaAnfitrion'] ?? '';
    if ($idEmpresa < 1 || $idSolicitud === false || !is_array($decisionesEntrada)
        || !in_array($ejecutar, ['0', '1'], true)
        || !in_array($aceptarTodo, ['0', '1'], true)
        || !is_string($respuesta) || mb_strlen(trim($respuesta), 'UTF-8') > 500) {
        throw new InvalidArgumentException('Los datos para resolver la solicitud no son válidos.');
    }
    $stmt = $pdo->prepare(
        'SELECT idSolicitud, idCuentaSolicitante, correoSolicitante, idCuentaResolutora,
                estado, motivo, respuestaAnfitrion, fechaSolicitud, fechaDecision
         FROM vw_gestalo_solicitudes_inventario
         WHERE idEmpresa = ? AND idSolicitud = ?'
    );
    $stmt->execute([$idEmpresa, $idSolicitud]);
    $solicitud = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($solicitud === false || !in_array($solicitud['estado'], ['pendiente', 'parcial', 'aceptada'], true)) {
        throw new DomainException('La solicitud no está disponible para resolver o ejecutar movimientos.');
    }
    $detalles = gestaloListarDetallesSolicitudInventario($pdo, $idEmpresa, (int) $idSolicitud);
    if (!$detalles) {
        throw new DomainException('La solicitud no contiene acciones que se puedan resolver.');
    }
    $porId = [];
    foreach ($detalles as $detalle) {
        $porId[(string) $detalle['idDetalleSolicitud']] = $detalle;
    }
    $decisiones = [];
    foreach ($decisionesEntrada as $idEntrada => $decision) {
        if (!is_string($idEntrada) && !is_int($idEntrada)) {
            throw new InvalidArgumentException('La selección de detalles no es válida.');
        }
        $idDetalle = filter_var((string) $idEntrada, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($idDetalle === false || !isset($porId[(string) $idDetalle])) {
            throw new InvalidArgumentException('Una acción seleccionada no pertenece a esta solicitud.');
        }
        if ($decision === '' || $decision === null) {
            continue;
        }
        if (!in_array($decision, ['aceptada', 'rechazada'], true)
            || $porId[(string) $idDetalle]['decision'] !== null) {
            throw new DomainException('Solo se pueden decidir acciones que todavía están pendientes.');
        }
        $decisiones[(string) $idDetalle] = $decision;
    }
    if ($aceptarTodo === '1') {
        if (array_filter($detalles, static fn(array $d): bool => $d['tipoAccion'] !== 'movimiento')) {
            throw new InvalidArgumentException('La opción de aceptar todo solo aplica a solicitudes de movimiento.');
        }
        foreach ($detalles as $detalle) {
            if ($detalle['decision'] === null) {
                $decisiones[(string) $detalle['idDetalleSolicitud']] = 'aceptada';
            }
        }
    }
    if ($solicitud['estado'] === 'aceptada' && $decisiones) {
        throw new DomainException('Una solicitud aceptada ya no admite nuevas decisiones.');
    }
    if ($solicitud['estado'] !== 'aceptada' && !$decisiones && $ejecutar !== '1') {
        throw new InvalidArgumentException('Selecciona una decisión o una acción de ejecución.');
    }
    $hayMovimientoPendiente = false;
    foreach ($detalles as $detalle) {
        $decisionFinal = $decisiones[(string) $detalle['idDetalleSolicitud']] ?? $detalle['decision'];
        if ($decisionFinal === 'aceptada' && $detalle['tipoAccion'] === 'movimiento'
            && !$detalle['movimientoRegistrado']) {
            $hayMovimientoPendiente = true;
        }
    }
    if ($ejecutar === '1' && !$hayMovimientoPendiente) {
        throw new DomainException('No hay movimientos aceptados pendientes de registrar.');
    }
    $normalizadas = [];
    foreach ($detalles as $detalle) {
        $idDetalle = (string) $detalle['idDetalleSolicitud'];
        if (isset($decisiones[$idDetalle])) {
            $normalizadas[$idDetalle] = $decisiones[$idDetalle];
        }
    }
    $antes = ['solicitud' => $solicitud, 'detalles' => $detalles];
    $conteoAceptar = count(array_filter($normalizadas, static fn(string $d): bool => $d === 'aceptada'));
    $conteoRechazar = count(array_filter($normalizadas, static fn(string $d): bool => $d === 'rechazada'));
    $resumen = 'Decisiones nuevas: ' . $conteoAceptar . ' aceptadas y ' . $conteoRechazar . ' rechazadas.';
    if ($ejecutar === '1') {
        $resumen .= ' También se registrarán los movimientos aprobados que sigan pendientes.';
    }
    return [
        'datos' => [
            'idSolicitud' => (string) $idSolicitud,
            'decisiones' => $normalizadas,
            'ejecutarMovimientos' => $ejecutar,
            'respuestaAnfitrion' => trim($respuesta),
        ],
        'antes' => $antes,
        'titulo' => 'Resolver solicitud de inventario',
        'sinCambios' => false,
        'detalles' => [
            ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
            ['etiqueta' => 'Solicitud', 'nuevo' => '#' . $idSolicitud],
            ['etiqueta' => 'Estado actual', 'nuevo' => (string) $solicitud['estado']],
            ['etiqueta' => 'Resultado de esta acción', 'nuevo' => $resumen],
            ['etiqueta' => 'Respuesta al solicitante', 'nuevo' => trim($respuesta) !== '' ? trim($respuesta) : 'Sin respuesta escrita'],
        ],
    ];
}

function gestaloProcesarResolucionSolicitudInventario(
    PDO $pdo,
    int $idEmpresa,
    int $idCuenta,
    array $confirmado,
    string $nombreEmpresa
): array {
    if ($idEmpresa < 1 || $idCuenta < 1
        || !isset($confirmado['datos']['idSolicitud'], $confirmado['antes']['solicitud'], $confirmado['antes']['detalles'])) {
        throw new InvalidArgumentException('La resolución confirmada no es válida.');
    }
    $datos = $confirmado['datos'];
    $idSolicitud = (int) $datos['idSolicitud'];
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $stmt = $pdo->prepare(
            'SELECT idSolicitud, idCuentaSolicitante, correoSolicitante, idCuentaResolutora,
                    estado, motivo, respuestaAnfitrion, fechaSolicitud, fechaDecision
             FROM vw_gestalo_solicitudes_inventario
             WHERE idEmpresa = ? AND idSolicitud = ? FOR UPDATE'
        );
        $stmt->execute([$idEmpresa, $idSolicitud]);
        $solicitud = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($solicitud === false || $solicitud !== $confirmado['antes']['solicitud']
            || !in_array($solicitud['estado'], ['pendiente', 'parcial', 'aceptada'], true)) {
            throw new DomainException('La solicitud cambió o ya no está disponible. Actualiza la página.');
        }
        $bloquearDetalles = $pdo->prepare(
            'SELECT idDetalleSolicitud FROM vw_gestalo_solicitudes_inventario_detalle
             WHERE idEmpresa = ? AND idSolicitud = ?
             ORDER BY idDetalleSolicitud FOR UPDATE'
        );
        $bloquearDetalles->execute([$idEmpresa, $idSolicitud]);
        $idsBloqueados = array_map('strval', $bloquearDetalles->fetchAll(PDO::FETCH_COLUMN));
        $actuales = gestaloListarDetallesSolicitudInventario($pdo, $idEmpresa, $idSolicitud);
        if ($actuales !== $confirmado['antes']['detalles']
            || $idsBloqueados !== array_map(
                static fn(array $d): string => (string) $d['idDetalleSolicitud'],
                $confirmado['antes']['detalles']
            )) {
            throw new DomainException('Las acciones propuestas cambiaron. Revisa la solicitud nuevamente.');
        }
        $porId = [];
        foreach ($actuales as $detalle) {
            $porId[(string) $detalle['idDetalleSolicitud']] = $detalle;
        }
        $actualizarDetalle = $pdo->prepare(
            'UPDATE vw_gestalo_solicitudes_inventario_detalle
             SET datosPropuestos = ?
             WHERE idEmpresa = ? AND idSolicitud = ? AND idDetalleSolicitud = ?'
        );
        $ahora = gmdate('Y-m-d\TH:i:s\Z');
        foreach ($datos['decisiones'] as $idDetalle => $decision) {
            if (!isset($porId[(string) $idDetalle]) || $porId[(string) $idDetalle]['decision'] !== null
                || !in_array($decision, ['aceptada', 'rechazada'], true)) {
                throw new DomainException('Una acción ya fue decidida o cambió desde que se cargó la página.');
            }
            $propuesta = $porId[(string) $idDetalle]['datosPropuestos'];
            $propuesta['_resolucion'] = [
                'decision' => $decision,
                'idCuenta' => $idCuenta,
                'fechaDecision' => $ahora,
                'movimientoRegistrado' => false,
            ];
            $actualizarDetalle->execute([
                json_encode($propuesta, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                $idEmpresa, $idSolicitud, $idDetalle,
            ]);
            if ($actualizarDetalle->rowCount() !== 1) {
                throw new DomainException('No se pudo guardar una decisión de la solicitud.');
            }
            $porId[(string) $idDetalle]['datosPropuestos'] = $propuesta;
            $porId[(string) $idDetalle]['decision'] = $decision;
        }
        $cantidadMovimientos = 0;
        if ($datos['ejecutarMovimientos'] === '1') {
            foreach ($porId as $idDetalle => &$detalle) {
                if ($detalle['tipoAccion'] !== 'movimiento' || $detalle['decision'] !== 'aceptada'
                    || $detalle['movimientoRegistrado']) {
                    continue;
                }
                gestaloRegistrarMovimientoSolicitudDetalle(
                    $pdo,
                    $idEmpresa,
                    $idCuenta,
                    $solicitud,
                    $detalle
                );
                $actualizarDetalle->execute([
                    json_encode($detalle['datosPropuestos'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    $idEmpresa, $idSolicitud, $idDetalle,
                ]);
                if ($actualizarDetalle->rowCount() !== 1) {
                    throw new DomainException('No se pudo dejar constancia del movimiento registrado.');
                }
                $cantidadMovimientos++;
            }
            unset($detalle);
        }
        $decisionesFinales = array_map(
            static fn(array $d): ?string => $d['decision'],
            array_values($porId)
        );
        $aceptadas = count(array_filter($decisionesFinales, static fn(?string $d): bool => $d === 'aceptada'));
        $rechazadas = count(array_filter($decisionesFinales, static fn(?string $d): bool => $d === 'rechazada'));
        $sinDecidir = count(array_filter($decisionesFinales, static fn(?string $d): bool => $d === null));
        $estado = $aceptadas === 0 && $rechazadas === 0 ? 'pendiente'
            : ($aceptadas === count($decisionesFinales) ? 'aceptada'
                : ($rechazadas === count($decisionesFinales) ? 'rechazada' : 'parcial'));
        if ($estado === 'pendiente' && $solicitud['estado'] !== 'pendiente') {
            throw new DomainException('No se puede reabrir una solicitud que ya tiene decisiones.');
        }
        $respuesta = trim((string) $datos['respuestaAnfitrion']);
        if ($respuesta === '') {
            $respuesta = $solicitud['respuestaAnfitrion'];
        }
        $actualizarSolicitud = $pdo->prepare(
            'UPDATE vw_gestalo_solicitudes_inventario
             SET estado = ?, idCuentaResolutora = ?, respuestaAnfitrion = ?,
                 fechaDecision = UTC_TIMESTAMP(6)
             WHERE idEmpresa = ? AND idSolicitud = ?'
        );
        $actualizarSolicitud->execute([
            $estado, $idCuenta, $respuesta, $idEmpresa, $idSolicitud,
        ]);
        if ($actualizarSolicitud->rowCount() !== 1) {
            throw new DomainException('No se pudo actualizar el estado de la solicitud.');
        }
        $pdo->commit();
        return [
            'estado' => $estado,
            'aceptadas' => $aceptadas,
            'rechazadas' => $rechazadas,
            'sinDecidir' => $sinDecidir,
            'movimientos' => $cantidadMovimientos,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloRegistrarMovimientoSolicitudDetalle(
    PDO $pdo,
    int $idEmpresa,
    int $idCuenta,
    array $solicitud,
    array &$detalle
): void {
    $propuesta = $detalle['datosPropuestos'];
    $idUnidad = (string) ($detalle['idUnidad'] ?? '');
    $tipoMovimiento = $propuesta['tipoMovimiento'] ?? null;
    if ($idUnidad === '' || !is_string($tipoMovimiento)) {
        throw new DomainException('Una propuesta de movimiento está incompleta.');
    }
    $formulario = [
        'tipoMovimiento' => $tipoMovimiento,
        'idArticulo' => (string) $detalle['idArticulo'],
        'idUnidades' => [$idUnidad],
        'motivo' => (string) $solicitud['motivo'],
    ];
    if (isset($propuesta['destino']) && is_string($propuesta['destino'])) {
        $formulario['destino'] = $propuesta['destino'];
    }
    $actual = gestaloPrepararDatosMovimiento($pdo, $idEmpresa, '', $formulario);
    $unidad = $actual['antes']['unidades'][0] ?? null;
    $transicion = $actual['antes']['transiciones'][0] ?? null;
    $origen = $propuesta['origen'] ?? null;
    if (!is_array($unidad) || !is_array($transicion) || !is_array($origen)) {
        throw new DomainException('La unidad propuesta ya no está disponible.');
    }
    gestaloBloquearUbicacionesMovimiento($pdo, $idEmpresa, $actual['antes']);
    $stmt = $pdo->prepare(
        'SELECT estado, idAlmacen, idInmueble FROM vw_gestalo_unidades_inventario
         WHERE idEmpresa = ? AND idUnidad = ? FOR UPDATE'
    );
    $stmt->execute([$idEmpresa, $idUnidad]);
    $unidadBloqueada = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($unidadBloqueada === false
        || (string) $unidadBloqueada['estado'] !== (string) $unidad['estado']
        || (string) ($unidadBloqueada['idAlmacen'] ?? '') !== (string) ($unidad['idAlmacen'] ?? '')
        || (string) ($unidadBloqueada['idInmueble'] ?? '') !== (string) ($unidad['idInmueble'] ?? '')) {
        throw new DomainException('La unidad cambió durante la resolución. Revisa nuevamente la solicitud.');
    }
    $origenActual = [
        'estado' => (string) $unidad['estado'],
        'idAlmacen' => $unidad['idAlmacen'] === null ? null : (int) $unidad['idAlmacen'],
        'idInmueble' => $unidad['idInmueble'] === null ? null : (int) $unidad['idInmueble'],
    ];
    if ($origenActual !== $origen) {
        throw new DomainException('La ubicación o el estado de una unidad cambió desde que se solicitó el movimiento.');
    }
    $actualizarUnidad = $pdo->prepare(
        'UPDATE vw_gestalo_unidades_inventario
         SET estado = ?, idAlmacen = ?, idInmueble = ?
         WHERE idEmpresa = ? AND idUnidad = ? AND estado = ?'
    );
    $actualizarUnidad->execute([
        $transicion['estadoNuevo'],
        $transicion['idAlmacenDestino'],
        $transicion['idInmuebleDestino'],
        $idEmpresa,
        $idUnidad,
        $transicion['estadoAnterior'],
    ]);
    if ($actualizarUnidad->rowCount() !== 1) {
        throw new DomainException('Una unidad cambió durante el movimiento; no se aplicaron cambios.');
    }
    $insertarMovimiento = $pdo->prepare(
        'INSERT INTO vw_gestalo_movimientos_inventario
            (idEmpresa, idUnidad, idDetalleSolicitud, idDetalleCompra,
             idCuentaConfirmadora, fechaMovimiento, fechaConfirmacion,
             tipoMovimiento, estadoAnterior, estadoNuevo, idAlmacenOrigen,
             idInmuebleOrigen, idAlmacenDestino, idInmuebleDestino, motivo)
         VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6), ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $insertarMovimiento->execute([
        $idEmpresa,
        $idUnidad,
        $detalle['idDetalleSolicitud'],
        $unidad['idDetalleCompra'],
        $idCuenta,
        $tipoMovimiento,
        $transicion['estadoAnterior'],
        $transicion['estadoNuevo'],
        $transicion['idAlmacenOrigen'],
        $transicion['idInmuebleOrigen'],
        $transicion['idAlmacenDestino'],
        $transicion['idInmuebleDestino'],
        $solicitud['motivo'] !== '' ? $solicitud['motivo'] : null,
    ]);
    $propuesta['_resolucion']['movimientoRegistrado'] = true;
    $propuesta['_resolucion']['fechaMovimiento'] = gmdate('Y-m-d\TH:i:s\Z');
    $detalle['datosPropuestos'] = $propuesta;
    $detalle['movimientoRegistrado'] = true;
}

function gestaloCancelarSolicitudPersonal(PDO $pdo, int $idEmpresa, string $correo, int $idSolicitud): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $stmt = $pdo->prepare(
            'SELECT estado FROM vw_gestalo_solicitudes_inventario
             WHERE idEmpresa = ? AND idSolicitud = ? AND correoSolicitante = ? FOR UPDATE'
        );
        $stmt->execute([$idEmpresa, $idSolicitud, $correo]);
        if ($stmt->fetchColumn() !== 'pendiente') {
            throw new DomainException('Solo puedes cancelar tus solicitudes que siguen pendientes.');
        }
        $actualizar = $pdo->prepare(
            'UPDATE vw_gestalo_solicitudes_inventario
             SET estado = \'cancelada\', fechaDecision = UTC_TIMESTAMP(6)
             WHERE idEmpresa = ? AND idSolicitud = ? AND correoSolicitante = ? AND estado = \'pendiente\''
        );
        $actualizar->execute([$idEmpresa, $idSolicitud, $correo]);
        if ($actualizar->rowCount() !== 1) {
            throw new DomainException('La solicitud cambió y no se pudo cancelar.');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloCancelarSolicitudAdministracion(PDO $pdo, int $idEmpresa, int $idCuenta, int $idSolicitud): void
{
    if ($idEmpresa < 1 || $idCuenta < 1 || $idSolicitud < 1) {
        throw new InvalidArgumentException('Los datos de cancelación no son válidos.');
    }
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $stmt = $pdo->prepare(
            'SELECT estado FROM vw_gestalo_solicitudes_inventario
             WHERE idEmpresa = ? AND idSolicitud = ? FOR UPDATE'
        );
        $stmt->execute([$idEmpresa, $idSolicitud]);
        $estado = $stmt->fetchColumn();
        if (!in_array($estado, ['pendiente', 'parcial'], true)) {
            throw new DomainException('Solo se pueden cancelar solicitudes pendientes o parciales.');
        }
        $actualizar = $pdo->prepare(
            'UPDATE vw_gestalo_solicitudes_inventario
             SET estado = \'cancelada\', idCuentaResolutora = ?, fechaDecision = UTC_TIMESTAMP(6)
             WHERE idEmpresa = ? AND idSolicitud = ? AND estado = ?'
        );
        $actualizar->execute([$idCuenta, $idEmpresa, $idSolicitud, $estado]);
        if ($actualizar->rowCount() !== 1) {
            throw new DomainException('La solicitud cambió y no se pudo cancelar.');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
