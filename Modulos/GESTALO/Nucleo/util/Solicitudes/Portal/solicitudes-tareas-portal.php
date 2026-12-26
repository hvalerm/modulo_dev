<?php
function gestaloConsultarTareasPortal(
    PDO $pdo,
    int $idEmpresa,
    int $idPersonal,
    ?int $idTarea = null,
    bool $bloquear = false,
    ?DateTimeImmutable $ahora = null
): array
{
    if ($idEmpresa < 1 || $idPersonal < 1 || ($idTarea !== null && $idTarea < 1)) {
        throw new InvalidArgumentException('La identidad del personal no es válida.');
    }
    $ahora = ($ahora ?? new DateTimeImmutable('now', new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone('UTC'));
    $inicio = $ahora->setTime(0, 0)->modify('-1 day')->format('Y-m-d H:i:s');
    $fin = $ahora->setTime(0, 0)->modify('+2 days')->format('Y-m-d H:i:s');
    $sql = 'SELECT t.idTarea, t.idEstancia, t.fechaYHora, t.titulo, t.descripcion, t.prioridad,
                   t.tipoDestino, t.idDestino, t.estado,
                   a.idAlojamiento, a.nombreAlojamiento, i.idInmueble, i.nombreInmueble, i.esAlojamiento, i.zonaHoraria
            FROM vw_gestalo_personal_tarea t
            LEFT JOIN vw_gestalo_estancias r
              ON r.idEmpresa = t.idEmpresa AND t.tipoDestino = \'reserva\' AND r.idEstancia = t.idEstancia
            LEFT JOIN vw_gestalo_alojamientos a
              ON a.idEmpresa = t.idEmpresa AND a.idAlojamiento =
                 CASE WHEN t.tipoDestino = \'reserva\' THEN r.idAlojamiento
                      WHEN t.tipoDestino = \'alojamiento\' THEN t.idDestino ELSE NULL END
            LEFT JOIN vw_gestalo_inmuebles i
              ON i.idEmpresa = t.idEmpresa AND i.idInmueble =
                 CASE WHEN t.tipoDestino = \'inmueble\' THEN t.idDestino ELSE a.idInmueble END
            WHERE t.idEmpresa = ? AND t.idPersonal = ? AND t.eliminado = 0
              AND t.fechaYHora >= ? AND t.fechaYHora < ?';
    $parametros = [$idEmpresa, $idPersonal, $inicio, $fin];
    if ($idTarea !== null) {
        $sql .= ' AND t.idTarea = ?';
        $parametros[] = $idTarea;
    }
    $sql .= ' ORDER BY t.prioridad ASC, t.idTarea ASC';
    if ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    $tareas = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $tarea) {
        $zona = $tarea['zonaHoraria'] ?? null;
        if (!is_string($zona) || !in_array($zona, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            throw new DomainException('No se pudo determinar la zona horaria de una tarea. Contacta al responsable.');
        }
        if (substr((string) $tarea['fechaYHora'], 0, 10) === $ahora->setTimezone(new DateTimeZone($zona))->format('Y-m-d')) {
            $tareas[] = $tarea;
        }
    }
    return $tareas;
}

function gestaloHuespedesTareaPersonal(
    PDO $pdo,
    int $idEmpresa,
    int $idPersonal,
    int $idTarea,
    DateTimeImmutable $ahora
): array {
    $relacion = ' FROM vw_gestalo_personal_tarea t
        INNER JOIN vw_gestalo_estancias e ON e.idEmpresa = t.idEmpresa AND (
            (t.tipoDestino = \'reserva\' AND e.idEstancia = t.idEstancia)
            OR (((t.tipoDestino = \'alojamiento\' AND e.idAlojamiento = t.idDestino)
                 OR (t.tipoDestino = \'inmueble\' AND EXISTS (
                     SELECT 1 FROM vw_gestalo_alojamientos a
                     INNER JOIN vw_gestalo_inmuebles i ON i.idEmpresa = a.idEmpresa
                         AND i.idInmueble = a.idInmueble AND i.esAlojamiento = 1
                     WHERE a.idEmpresa = t.idEmpresa AND a.idInmueble = t.idDestino
                         AND a.idAlojamiento = e.idAlojamiento
                 )))
                AND e.estado = \'en curso\' AND e.checkIn <= ?)
        )';
    $filtro = ' WHERE t.idEmpresa = ? AND t.idPersonal = ? AND t.idTarea = ? AND t.eliminado = 0';
    $sql = 'SELECT e.idEstancia, \'Titular\' AS rol, h.nombres, h.apellidos, h.telefono'
        . $relacion
        . ' INNER JOIN vw_gestalo_huespedes h ON h.idEmpresa = e.idEmpresa AND h.idHuesped = e.idHuespedTitular'
        . $filtro
        . ' UNION ALL SELECT e.idEstancia, \'Acompañante\' AS rol, h.nombres, h.apellidos, h.telefono'
        . $relacion
        . ' INNER JOIN vw_gestalo_estancias_acompanantes c ON c.idEmpresa = e.idEmpresa AND c.idEstancia = e.idEstancia'
        . ' INNER JOIN vw_gestalo_huespedes h ON h.idEmpresa = c.idEmpresa AND h.idHuesped = c.idHuesped'
        . $filtro . ' ORDER BY idEstancia, rol DESC, apellidos, nombres';
    $instante = $ahora->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    $parametros = [$instante, $idEmpresa, $idPersonal, $idTarea];
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_merge($parametros, $parametros));
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloListarTareasAsignadasPersonal(
    PDO $pdo,
    int $idEmpresa,
    int $idPersonal,
    ?DateTimeImmutable $ahora = null
): array {
    $ahora ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $tareas = gestaloAdjuntarInstruccionesTareas(
        $pdo, $idEmpresa, gestaloConsultarTareasPortal($pdo, $idEmpresa, $idPersonal, null, false, $ahora)
    );
    foreach ($tareas as &$tarea) {
        $tarea['huespedes'] = gestaloHuespedesTareaPersonal($pdo, $idEmpresa, $idPersonal, (int) $tarea['idTarea'], $ahora);
    }
    unset($tarea);
    return $tareas;
}

function gestaloCambiarEstadoTareaPortal(
    PDO $pdo, int $idEmpresa, int $idPersonal, array $confirmada, string $nuevo, ?DateTimeImmutable $ahora = null
): void {
    $idTarea = filter_var($confirmada['idTarea'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $estadoAnterior = $confirmada['estado'] ?? null;
    if ($idTarea === false || !in_array($nuevo, ['pendiente', 'completada'], true)
        || !in_array($estadoAnterior, ['pendiente', 'en proceso', 'completada'], true)
        || ($nuevo === 'pendiente' && $estadoAnterior !== 'completada')
        || ($nuevo === 'completada' && $estadoAnterior === 'completada')) {
        throw new InvalidArgumentException('La acción sobre la tarea no es válida.');
    }
    $pdo->beginTransaction();
    try {
        $actuales = gestaloConsultarTareasPortal($pdo, $idEmpresa, $idPersonal, $idTarea, true, $ahora);
        $actual = $actuales[0] ?? null;
        if ($actual === null || $actual !== $confirmada) {
            throw new DomainException('La tarea cambió, ya no está asignada o no corresponde a hoy. Revísala nuevamente.');
        }
        $stmt = $pdo->prepare(
            'SELECT idInstruccion FROM vw_gestalo_personal_tarea_instrucciones
             WHERE idEmpresa = ? AND idTarea = ? LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([$idEmpresa, $idTarea]);
        if ($stmt->fetchColumn() !== false) {
            throw new DomainException('Actualiza las instrucciones desde el acceso del alojamiento o inmueble.');
        }
        $stmt = $pdo->prepare(
            'UPDATE vw_gestalo_personal_tarea SET estado = ?
             WHERE idEmpresa = ? AND idPersonal = ? AND idTarea = ? AND eliminado = 0 AND estado = ?'
        );
        $stmt->execute([$nuevo, $idEmpresa, $idPersonal, $idTarea, $estadoAnterior]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('No se pudo actualizar la tarea porque cambió. Revísala nuevamente.');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloGuardarProgresoTareasPortal(PDO $pdo, int $idEmpresa, int $idPersonal, array $cambios): void
{
    if ($idEmpresa < 1 || $idPersonal < 1 || !$cambios || !array_is_list($cambios)) {
        throw new InvalidArgumentException('Los cambios de tareas no son válidos.');
    }
    $tareasVistas = [];
    foreach ($cambios as $cambio) {
        if (!is_array($cambio) || !is_int($cambio['id'] ?? null) || $cambio['id'] < 1
            || isset($tareasVistas[$cambio['id']])
            || !is_int($cambio['inmueble'] ?? null) || $cambio['inmueble'] < 1
            || !is_int($cambio['alojamiento'] ?? null) || $cambio['alojamiento'] < 0
            || !in_array($cambio['estado'] ?? null, ['pendiente', 'en proceso', 'completada'], true)
            || !is_array($cambio['instrucciones'] ?? null) || !array_is_list($cambio['instrucciones'])
            || !array_key_exists('manual', $cambio) || !in_array($cambio['manual'], [0, 1, null], true)) {
            throw new InvalidArgumentException('Los cambios de tareas no son válidos.');
        }
        $tareasVistas[$cambio['id']] = true;
        $instruccionesVistas = [];
        foreach ($cambio['instrucciones'] as $instruccion) {
            if (!is_array($instruccion) || !is_int($instruccion['id'] ?? null) || $instruccion['id'] < 1
                || isset($instruccionesVistas[$instruccion['id']])
                || !in_array($instruccion['antes'] ?? null, [0, 1], true)
                || !in_array($instruccion['ahora'] ?? null, [0, 1], true)) {
                throw new InvalidArgumentException('Los cambios de instrucciones no son válidos.');
            }
            $instruccionesVistas[$instruccion['id']] = true;
        }
        if (($cambio['instrucciones'] === []) !== ($cambio['manual'] !== null)) {
            throw new InvalidArgumentException('El estado manual de la tarea no es válido.');
        }
    }
    $pdo->beginTransaction();
    try {
        foreach ($cambios as $cambio) {
            $actual = gestaloConsultarTareasPortal($pdo, $idEmpresa, $idPersonal, $cambio['id'], true)[0] ?? null;
            if ($actual === null || $actual['estado'] !== $cambio['estado']
                || (int) $actual['idInmueble'] !== $cambio['inmueble']
                || (int) ($actual['idAlojamiento'] ?? 0) !== $cambio['alojamiento']) {
                throw new DomainException('Una tarea cambió o ya no está asignada. Recarga y revisa los cambios.');
            }
            $stmt = $pdo->prepare(
                'SELECT idInstruccion, estado FROM vw_gestalo_personal_tarea_instrucciones
                 WHERE idEmpresa = ? AND idTarea = ? ORDER BY orden FOR UPDATE'
            );
            $stmt->execute([$idEmpresa, $cambio['id']]);
            $actuales = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (count($actuales) !== count($cambio['instrucciones'])) {
                throw new DomainException('Las instrucciones cambiaron. Recarga y revisa los cambios.');
            }
            $porId = [];
            foreach ($actuales as $instruccion) {
                $porId[(int) $instruccion['idInstruccion']] = (int) $instruccion['estado'];
            }
            $completada = true;
            foreach ($cambio['instrucciones'] as $instruccion) {
                if (!array_key_exists($instruccion['id'], $porId)
                    || $porId[$instruccion['id']] !== $instruccion['antes']) {
                    throw new DomainException('Una instrucción cambió. Recarga y revisa los cambios.');
                }
                if ($instruccion['ahora'] !== $instruccion['antes']) {
                    $stmt = $pdo->prepare(
                        'UPDATE vw_gestalo_personal_tarea_instrucciones SET estado = ?
                         WHERE idEmpresa = ? AND idTarea = ? AND idInstruccion = ? AND estado = ?'
                    );
                    $stmt->execute([$instruccion['ahora'], $idEmpresa, $cambio['id'], $instruccion['id'], $instruccion['antes']]);
                    if ($stmt->rowCount() !== 1) {
                        throw new DomainException('Una instrucción cambió. Recarga y revisa los cambios.');
                    }
                }
                $completada = $completada && $instruccion['ahora'] === 1;
            }
            if (!$cambio['instrucciones']) {
                $completada = $cambio['manual'] === 1;
            }
            $nuevoEstado = $completada ? 'completada' : ($actual['estado'] === 'en proceso' ? 'en proceso' : 'pendiente');
            if ($nuevoEstado !== $actual['estado']) {
                $stmt = $pdo->prepare(
                    'UPDATE vw_gestalo_personal_tarea SET estado = ?
                     WHERE idEmpresa = ? AND idPersonal = ? AND idTarea = ? AND eliminado = 0 AND estado = ?'
                );
                $stmt->execute([$nuevoEstado, $idEmpresa, $idPersonal, $cambio['id'], $actual['estado']]);
                if ($stmt->rowCount() !== 1) {
                    throw new DomainException('Una tarea cambió. Recarga y revisa los cambios.');
                }
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

