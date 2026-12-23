<?php
require_once __DIR__ . '/consultas.php';

function gestaloValidarFechasFalta(string $inicio, string $fin, string $motivo): array
{
    foreach ([$inicio, $fin] as $fecha) {
        if (!preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $fecha)) {
            throw new InvalidArgumentException('Selecciona fechas válidas para la falta.');
        }
        $valor = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        if (!$valor || $valor->format('Y-m-d') !== $fecha) {
            throw new InvalidArgumentException('Selecciona fechas válidas para la falta.');
        }
    }
    if ($fin < $inicio || mb_strlen(trim($motivo), 'UTF-8') > 500) {
        throw new InvalidArgumentException('Revisa el intervalo y el motivo de la falta (máximo 500 caracteres).');
    }
    return ['fechaInicio' => $inicio, 'fechaFin' => $fin, 'motivo' => trim($motivo)];
}

function gestaloValidarPersonalSinFalta(PDO $pdo, int $idEmpresa, int $idPersonal, string $inicio, string $fin): void
{
    $stmt = $pdo->prepare('SELECT idFalta FROM vw_gestalo_personal_faltas
        WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 0
          AND fechaInicio <= ? AND fechaFin >= ?');
    $stmt->execute([$idEmpresa, $idPersonal, $fin, $inicio]);
    if ($stmt->fetchColumn() !== false) {
        throw new DomainException('Esta persona tiene una falta registrada en esas fechas. Selecciona otra persona o cambia la fecha.');
    }
}

function gestaloPrepararFaltaPersonal(
    PDO $pdo, int $idEmpresa, int $idPersonal, array $datos, ?array $asignaciones, bool $bloquear = false
): array {
    $personal = gestaloBuscarPersonal($pdo, $idEmpresa, $idPersonal, $bloquear);
    if ($personal === null) {
        throw new DomainException('El personal no existe, fue eliminado o no pertenece a esta empresa.');
    }
    gestaloValidarPersonalSinFalta($pdo, $idEmpresa, $idPersonal, $datos['fechaInicio'], $datos['fechaFin']);
    $sql = "SELECT idTarea, fechaYHora, titulo, descripcion, estado FROM vw_gestalo_personal_tarea
        WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 0
          AND estado IN ('pendiente', 'en proceso')
          AND DATE(fechaYHora) >= ? AND DATE(fechaYHora) <= ? ORDER BY idTarea";
    if ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idEmpresa, $idPersonal, $datos['fechaInicio'], $datos['fechaFin']]);
    $tareas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($tareas as &$tarea) {
        $tarea['idTarea'] = (string) $tarea['idTarea'];
    }
    unset($tarea);
    $normalizadas = [];
    $destinos = [];
    if ($asignaciones !== null) {
        $ids = array_column($tareas, 'idTarea');
        $enviados = array_map('strval', array_keys($asignaciones));
        sort($ids, SORT_NUMERIC);
        sort($enviados, SORT_NUMERIC);
        if ($ids !== $enviados) {
            throw new DomainException('Las tareas cambiaron o falta elegir un destino. Revisa nuevamente la falta.');
        }
        foreach ($tareas as $tarea) {
            $valor = $asignaciones[$tarea['idTarea']];
            if (!is_string($valor)) {
                throw new InvalidArgumentException('La asignación de tareas no es válida.');
            }
            if ($valor === 'sin_asignar') {
                $normalizadas[$tarea['idTarea']] = '';
                continue;
            }
            $id = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false || $id === $idPersonal) {
                throw new InvalidArgumentException('Selecciona otra persona o Sin asignar.');
            }
            $destino = gestaloBuscarPersonal($pdo, $idEmpresa, $id, $bloquear);
            if ($destino === null) {
                throw new DomainException('El personal de destino no existe o no pertenece a esta empresa.');
            }
            $fecha = substr($tarea['fechaYHora'], 0, 10);
            gestaloValidarPersonalSinFalta($pdo, $idEmpresa, $id, $fecha, $fecha);
            $destinos[(string) $id] = $destino;
            $normalizadas[$tarea['idTarea']] = (string) $id;
        }
    }
    return ['personal' => $personal, 'tareas' => $tareas, 'asignaciones' => $normalizadas, 'destinos' => $destinos];
}

function gestaloRegistrarFaltaPersonal(PDO $pdo, int $idEmpresa, int $idPersonal, array $datos, array $confirmados): int
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloPrepararFaltaPersonal($pdo, $idEmpresa, $idPersonal, $datos, $datos['asignaciones'], true);
        if ($actual !== $confirmados) {
            throw new DomainException('El personal o sus tareas cambiaron desde la confirmación. Revisa nuevamente la falta.');
        }
        $stmt = $pdo->prepare("UPDATE vw_gestalo_personal_tarea SET idPersonal = ?
            WHERE idEmpresa = ? AND idTarea = ? AND idPersonal = ? AND eliminado = 0
              AND estado IN ('pendiente', 'en proceso')");
        foreach ($actual['asignaciones'] as $idTarea => $destino) {
            $stmt->execute([$destino === '' ? null : (int) $destino, $idEmpresa, (int) $idTarea, $idPersonal]);
            if ($stmt->rowCount() !== 1) {
                throw new DomainException('No se pudo reasignar una tarea. La falta no se guardó.');
            }
        }
        $stmt = $pdo->prepare('INSERT INTO vw_gestalo_personal_faltas
            (idEmpresa, idPersonal, fechaInicio, fechaFin, motivo, eliminado) VALUES (?, ?, ?, ?, ?, 0)');
        $stmt->execute([$idEmpresa, $idPersonal, $datos['fechaInicio'], $datos['fechaFin'], $datos['motivo']]);
        $id = (int) $pdo->lastInsertId();
        $pdo->commit();
        return $id;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function gestaloBuscarFaltaPersonal(PDO $pdo, int $idEmpresa, int $idFalta): ?array
{
    $stmt = $pdo->prepare('SELECT idFalta, idPersonal, fechaInicio, fechaFin, motivo, eliminado
        FROM vw_gestalo_personal_faltas WHERE idEmpresa = ? AND idFalta = ?');
    $stmt->execute([$idEmpresa, $idFalta]);
    $falta = $stmt->fetch(PDO::FETCH_ASSOC);
    return $falta === false ? null : $falta;
}

function gestaloAnularFaltaPersonal(PDO $pdo, int $idEmpresa, int $idFalta, array $confirmada): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarFaltaPersonal($pdo, $idEmpresa, $idFalta);
        if ($actual === null || $actual !== $confirmada || (int) $actual['eliminado'] === 1) {
            throw new DomainException('La falta cambió o ya está anulada.');
        }
        $stmt = $pdo->prepare('UPDATE vw_gestalo_personal_faltas SET eliminado = 1
            WHERE idEmpresa = ? AND idFalta = ? AND eliminado = 0');
        $stmt->execute([$idEmpresa, $idFalta]);
        if ($stmt->rowCount() !== 1) throw new DomainException('No se pudo anular la falta.');
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function gestaloListarFaltasPersonal(PDO $pdo, int $idEmpresa, string $buscar, string $estado, string $desde, string $hasta): array
{
    if (mb_strlen($buscar, 'UTF-8') > 100 || !in_array($estado, ['', 'registrada', 'anulada'], true)) {
        throw new InvalidArgumentException('Los filtros de faltas no son válidos.');
    }
    if ($desde !== '' || $hasta !== '') {
        gestaloValidarFechasFalta($desde !== '' ? $desde : $hasta, $hasta !== '' ? $hasta : $desde, '');
    }
    $sql = 'SELECT f.*, p.nombres, p.apellidos FROM vw_gestalo_personal_faltas f
        INNER JOIN vw_gestalo_personal p ON p.idEmpresa = f.idEmpresa AND p.idPersonal = f.idPersonal
        WHERE f.idEmpresa = ?';
    $params = [$idEmpresa];
    if ($estado !== '') {
        $sql .= ' AND f.eliminado = ?';
        $params[] = $estado === 'anulada' ? 1 : 0;
    }
    if ($buscar !== '') {
        $sql .= ' AND (p.nombres LIKE ? OR p.apellidos LIKE ? OR p.numeroDocumento LIKE ? OR f.motivo LIKE ?)';
        array_push($params, ...array_fill(0, 4, '%' . $buscar . '%'));
    }
    if ($desde !== '') { $sql .= ' AND f.fechaFin >= ?'; $params[] = $desde; }
    if ($hasta !== '') { $sql .= ' AND f.fechaInicio <= ?'; $params[] = $hasta; }
    $stmt = $pdo->prepare($sql . ' ORDER BY f.fechaInicio DESC, f.idFalta DESC');
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
