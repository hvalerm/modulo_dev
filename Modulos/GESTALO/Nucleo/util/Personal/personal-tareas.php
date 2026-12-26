<?php
function gestaloListarTareasPersonal(
    PDO $pdo,
    int $idEmpresa,
    string $buscar = '',
    string $estado = '',
    string $desde = '',
    string $hasta = ''
): array
{
    if ($idEmpresa < 1 || mb_strlen($buscar, 'UTF-8') > 100
        || !in_array($estado, ['', 'pendiente', 'en proceso', 'completada'], true)
        || ($desde !== '' && !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $desde))
        || ($hasta !== '' && !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $hasta))
        || ($desde !== '' && $hasta !== '' && $hasta < $desde)) {
        throw new InvalidArgumentException('Los filtros de tareas no son válidos.');
    }
    $sql = 'SELECT t.idTarea, t.idEmpresa, t.idPersonal, t.idEstancia, t.fechaYHora,
                   t.titulo, t.descripcion, t.prioridad, t.estado, t.eliminado,
                   p.nombres, p.apellidos, p.tipoDocumento, p.numeroDocumento, p.habilitado
            FROM vw_gestalo_personal_tarea t
            LEFT JOIN vw_gestalo_personal p
              ON p.idEmpresa = t.idEmpresa AND p.idPersonal = t.idPersonal AND p.eliminado = 0
            WHERE t.idEmpresa = ? AND t.eliminado = 0';
    $parametros = [$idEmpresa];
    if ($estado !== '') {
        $sql .= ' AND t.estado = ?';
        $parametros[] = $estado;
    }
    if ($buscar !== '') {
        $sql .= ' AND (t.titulo LIKE ? OR t.descripcion LIKE ? OR p.nombres LIKE ? OR p.apellidos LIKE ?)';
        $parametros[] = '%' . $buscar . '%';
        $parametros[] = '%' . $buscar . '%';
        $parametros[] = '%' . $buscar . '%';
        $parametros[] = '%' . $buscar . '%';
    }
    if ($desde !== '') {
        $sql .= ' AND DATE(t.fechaYHora) >= ?';
        $parametros[] = $desde;
    }
    if ($hasta !== '') {
        $sql .= ' AND DATE(t.fechaYHora) <= ?';
        $parametros[] = $hasta;
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY DATE(t.fechaYHora) DESC, t.prioridad ASC, t.idTarea ASC');
    $stmt->execute($parametros);
    $tareas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($tareas as &$tarea) {
        $tarea['idTarea'] = (string) $tarea['idTarea'];
        $tarea['idPersonal'] = $tarea['idPersonal'] === null ? null : (string) $tarea['idPersonal'];
        $tarea['prioridad'] = (int) $tarea['prioridad'];
        $tarea['eliminado'] = (string) $tarea['eliminado'];
    }
    unset($tarea);
    return gestaloAdjuntarInstruccionesTareas($pdo, $idEmpresa, $tareas);
}

function gestaloValidarDatosCrearTareaPersonal(
    string $titulo,
    string $descripcion,
    string $tipoDestino,
    ?int $idDestino,
    string $fecha,
    array $instrucciones = []
): array
{
    $titulo = trim($titulo);
    $descripcion = trim($descripcion);
    $tipoDestino = trim($tipoDestino);
    if ($titulo === '' || mb_strlen($titulo, 'UTF-8') > 150) {
        throw new InvalidArgumentException('Indica un título de hasta 150 caracteres.');
    }
    if ($descripcion === '' || mb_strlen($descripcion, 'UTF-8') > 500) {
        throw new InvalidArgumentException('Describe la tarea con un máximo de 500 caracteres.');
    }
    $seleccionadas = [];
    foreach ($instrucciones as $instruccion) {
        if (!is_array($instruccion) || !is_string($instruccion['descripcion'] ?? null)
            || (isset($instruccion['incluida']) && $instruccion['incluida'] !== '1')) {
            throw new InvalidArgumentException('Las instrucciones de la tarea no son válidas.');
        }
        if (!isset($instruccion['incluida'])) {
            continue;
        }
        $texto = trim($instruccion['descripcion']);
        if (mb_strlen($texto, 'UTF-8') > 500) {
            throw new InvalidArgumentException('Cada instrucción admite hasta 500 caracteres.');
        }
        if ($texto !== '') {
            $seleccionadas[] = ['descripcion' => $texto, 'incluida' => '1'];
        }
    }
    if (!in_array($tipoDestino, ['reserva', 'alojamiento', 'inmueble'], true) || $idDestino === null || $idDestino < 1) {
        throw new InvalidArgumentException('Selecciona el vínculo de la tarea.');
    }
    $fechaValida = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
    $errores = DateTimeImmutable::getLastErrors();
    if (!$fechaValida || $fechaValida->format('Y-m-d') !== $fecha
        || ($errores !== false && ($errores['warning_count'] > 0 || $errores['error_count'] > 0))) {
        throw new InvalidArgumentException('Indica una fecha válida.');
    }
    return [
        'titulo' => $titulo,
        'descripcion' => $descripcion,
        'tipoDestino' => $tipoDestino,
        'idDestino' => $idDestino,
        'fecha' => $fechaValida->format('Y-m-d'),
        'instrucciones' => $seleccionadas,
    ];
}

function gestaloCrearTareaPersonal(
    PDO $pdo,
    int $idEmpresa,
    int $idPersonal,
    array $datos
): int
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $personal = gestaloBuscarPersonal($pdo, $idEmpresa, $idPersonal, true);
        if ($personal === null) {
            throw new DomainException('El personal seleccionado no existe, fue eliminado o no pertenece a esta empresa.');
        }
        gestaloValidarPersonalSinFalta($pdo, $idEmpresa, $idPersonal, $datos['fecha'], $datos['fecha']);
        $stmt = $pdo->prepare(
            'SELECT COALESCE(MAX(prioridad), 0) + 1
             FROM vw_gestalo_personal_tarea
             WHERE idEmpresa = ? AND DATE(fechaYHora) = ?'
        );
        $stmt->execute([$idEmpresa, $datos['fecha']]);
        $prioridad = (int) $stmt->fetchColumn();
        if ($prioridad < 1 || $prioridad > 2147483647) {
            throw new DomainException('No se pudo asignar el siguiente número de prioridad para esa fecha.');
        }
        $idEstancia = $datos['tipoDestino'] === 'reserva' ? $datos['idDestino'] : null;
        $stmt = $pdo->prepare(
            'INSERT INTO vw_gestalo_personal_tarea
             (idEmpresa, idPersonal, idEstancia, fechaYHora, titulo, descripcion, prioridad,
              tipoDestino, idDestino, estado, eliminado)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, \'pendiente\', 0)'
        );
        $stmt->execute([
            $idEmpresa,
            $idPersonal,
            $idEstancia,
            $datos['fecha'] . ' 00:00:00',
            $datos['titulo'],
            $datos['descripcion'],
            $prioridad,
            $datos['tipoDestino'],
            $datos['idDestino'],
        ]);
        $idTarea = (int) $pdo->lastInsertId();
        $instrucciones = $datos['instrucciones'] ?? [];
        if ($instrucciones) {
            $stmt = $pdo->prepare(
                'INSERT INTO vw_gestalo_personal_tarea_instrucciones
                 (idEmpresa, idTarea, orden, descripcion, estado) VALUES (?, ?, ?, ?, 0)'
            );
            foreach ($instrucciones as $indice => $instruccion) {
                $stmt->execute([$idEmpresa, $idTarea, $indice + 1, $instruccion['descripcion']]);
            }
        }
        $pdo->commit();
        return $idTarea;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloBuscarTareaPersonal(PDO $pdo, int $idEmpresa, int $idTarea, bool $bloquear = false): ?array
{
    $sql = 'SELECT idTarea, idPersonal, fechaYHora, titulo, descripcion, estado, eliminado
            FROM vw_gestalo_personal_tarea
            WHERE idEmpresa = ? AND idTarea = ?';
    if ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idEmpresa, $idTarea]);
    $tarea = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($tarea === false) {
        return null;
    }
    $tarea['idTarea'] = (string) $tarea['idTarea'];
    $tarea['idPersonal'] = $tarea['idPersonal'] === null ? null : (string) $tarea['idPersonal'];
    $tarea['eliminado'] = (string) $tarea['eliminado'];
    return $tarea;
}

function gestaloCambiarAsignacionTareaPersonal(PDO $pdo, int $idEmpresa, int $idTarea, ?int $idPersonal, array $confirmado): bool
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarTareaPersonal($pdo, $idEmpresa, $idTarea, true);
        if ($actual === null || $actual !== $confirmado
            || (int) $actual['eliminado'] === 1
            || in_array($actual['estado'], ['completada'], true)) {
            throw new DomainException('La tarea cambió o ya no admite una nueva asignación.');
        }
        if ($idPersonal !== null) {
            $destino = gestaloBuscarPersonal($pdo, $idEmpresa, $idPersonal, true);
            if ($destino === null) {
                throw new DomainException('El personal destino no existe, fue eliminado o no pertenece a esta empresa.');
            }
            $fecha = substr($actual['fechaYHora'], 0, 10);
            gestaloValidarPersonalSinFalta($pdo, $idEmpresa, $idPersonal, $fecha, $fecha);
        }
        $stmt = $pdo->prepare('UPDATE vw_gestalo_personal_tarea SET idPersonal = ?
            WHERE idEmpresa = ? AND idTarea = ? AND eliminado = 0');
        $stmt->execute([$idPersonal, $idEmpresa, $idTarea]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('No se pudo cambiar la asignación de la tarea.');
        }
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function gestaloAnularTareaPersonal(PDO $pdo, int $idEmpresa, int $idTarea, array $confirmado): bool
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarTareaPersonal($pdo, $idEmpresa, $idTarea, true);
        if ($actual === null || $actual !== $confirmado
            || (int) $actual['eliminado'] === 1
            || in_array($actual['estado'], ['completada'], true)) {
            throw new DomainException('La tarea cambió o ya no puede anularse.');
        }
        $stmt = $pdo->prepare('UPDATE vw_gestalo_personal_tarea SET eliminado = 1
            WHERE idEmpresa = ? AND idTarea = ? AND eliminado = 0');
        $stmt->execute([$idEmpresa, $idTarea]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('No se pudo anular la tarea.');
        }
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

