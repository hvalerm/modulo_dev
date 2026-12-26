<?php
function gestaloValidarIntervaloVacaciones(
    PDO $pdo,
    int $idEmpresa,
    int $idPersonal,
    string $fechaInicio,
    string $fechaFin,
    ?int $idVacacionExcluir = null
): void {
    if (!preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $fechaInicio)
        || !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $fechaFin)) {
        throw new InvalidArgumentException('Las fechas de vacaciones no son válidas.');
    }
    $inicio = DateTimeImmutable::createFromFormat('!Y-m-d', $fechaInicio);
    $fin = DateTimeImmutable::createFromFormat('!Y-m-d', $fechaFin);
    if (!$inicio || !$fin || $inicio->format('Y-m-d') !== $fechaInicio
        || $fin->format('Y-m-d') !== $fechaFin || $fin < $inicio) {
        throw new InvalidArgumentException('La fecha final debe ser igual o posterior a la fecha inicial.');
    }
    $personal = gestaloBuscarPersonal($pdo, $idEmpresa, $idPersonal);
    if ($personal === null) {
        throw new DomainException('El personal no existe, fue eliminado o no pertenece a esta empresa.');
    }
    $sql = 'SELECT idVacacion FROM vw_gestalo_personal_vacaciones
            WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 0
              AND estado IN (\'pendiente\', \'aprobada\')
              AND fechaInicio <= ? AND fechaFin >= ?';
    $parametros = [$idEmpresa, $idPersonal, $fechaFin, $fechaInicio];
    if ($idVacacionExcluir !== null) {
        $sql .= ' AND idVacacion <> ?';
        $parametros[] = $idVacacionExcluir;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    if ($stmt->fetchColumn() !== false) {
        throw new DomainException('Ya existe una solicitud pendiente o aprobada que se solapa con esas fechas.');
    }
}

function gestaloListarVacacionesPersonal(
    PDO $pdo,
    int $idEmpresa,
    string $buscar = '',
    string $estado = '',
    string $desde = '',
    string $hasta = ''
): array {
    if ($idEmpresa < 1 || mb_strlen($buscar, 'UTF-8') > 100
        || !in_array($estado, ['', 'pendiente', 'aprobada', 'rechazada', 'anulada', 'finalizada'], true)
        || ($desde !== '' && !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $desde))
        || ($hasta !== '' && !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $hasta))
        || ($desde !== '' && $hasta !== '' && $hasta < $desde)) {
        throw new InvalidArgumentException('Los filtros de vacaciones no son válidos.');
    }
    $sql = 'SELECT v.idVacacion, v.idEmpresa, v.idPersonal, v.fechaInicio, v.fechaFin,
                   v.motivo, v.estado, v.comentarioRevision, v.fechaRevision,
                   v.eliminado, v.fechaEliminacion,
                   p.nombres, p.apellidos, p.tipoDocumento, p.numeroDocumento
            FROM vw_gestalo_personal_vacaciones v
            LEFT JOIN vw_gestalo_personal p
              ON p.idEmpresa = v.idEmpresa AND p.idPersonal = v.idPersonal AND p.eliminado = 0
            WHERE v.idEmpresa = ? AND v.eliminado = 0';
    $parametros = [$idEmpresa];
    if ($estado !== '') {
        $sql .= ' AND v.estado = ?';
        $parametros[] = $estado;
    }
    if ($buscar !== '') {
        $sql .= ' AND (p.nombres LIKE ? OR p.apellidos LIKE ? OR p.numeroDocumento LIKE ? OR v.motivo LIKE ?)';
        $parametros[] = '%' . $buscar . '%';
        $parametros[] = '%' . $buscar . '%';
        $parametros[] = '%' . $buscar . '%';
        $parametros[] = '%' . $buscar . '%';
    }
    if ($desde !== '') {
        $sql .= ' AND v.fechaFin >= ?';
        $parametros[] = $desde;
    }
    if ($hasta !== '') {
        $sql .= ' AND v.fechaInicio <= ?';
        $parametros[] = $hasta;
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY v.fechaInicio DESC, v.idVacacion DESC');
    $stmt->execute($parametros);
    $vacaciones = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($vacaciones as &$vacacion) {
        $vacacion['idVacacion'] = (string) $vacacion['idVacacion'];
        $vacacion['idPersonal'] = (string) $vacacion['idPersonal'];
        $vacacion['eliminado'] = (string) $vacacion['eliminado'];
    }
    unset($vacacion);
    return $vacaciones;
}

function gestaloBuscarVacacionPersonal(PDO $pdo, int $idEmpresa, int $idVacacion, bool $bloquear = false): ?array
{
    $sql = 'SELECT idVacacion, idEmpresa, idPersonal, fechaInicio, fechaFin, motivo, estado,
                   comentarioRevision, fechaRevision, eliminado, fechaEliminacion
            FROM vw_gestalo_personal_vacaciones
            WHERE idEmpresa = ? AND idVacacion = ?';
    if ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idEmpresa, $idVacacion]);
    $vacacion = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($vacacion === false) {
        return null;
    }
    $vacacion['idVacacion'] = (string) $vacacion['idVacacion'];
    $vacacion['idPersonal'] = (string) $vacacion['idPersonal'];
    $vacacion['eliminado'] = (string) $vacacion['eliminado'];
    return $vacacion;
}

function gestaloCrearVacacionPersonal(
    PDO $pdo,
    int $idEmpresa,
    int $idPersonal,
    string $fechaInicio,
    string $fechaFin,
    string $motivo
): int {
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        gestaloValidarIntervaloVacaciones($pdo, $idEmpresa, $idPersonal, $fechaInicio, $fechaFin);
        $stmt = $pdo->prepare('INSERT INTO vw_gestalo_personal_vacaciones
            (idEmpresa, idPersonal, fechaInicio, fechaFin, motivo, estado, fechaRevision)
            VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$idEmpresa, $idPersonal, $fechaInicio, $fechaFin, $motivo !== '' ? $motivo : null,
            'aprobada', gmdate('Y-m-d H:i:s') . '.000000']);
        $idVacacion = (int) $pdo->lastInsertId();
        $pdo->commit();
        return $idVacacion;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function gestaloRevisarVacacionPersonal(
    PDO $pdo,
    int $idEmpresa,
    int $idVacacion,
    string $estado,
    string $comentario,
    array $confirmado
): bool {
    if (!in_array($estado, ['aprobada', 'rechazada', 'anulada'], true)) {
        throw new InvalidArgumentException('La decisión de vacaciones no es válida.');
    }
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarVacacionPersonal($pdo, $idEmpresa, $idVacacion, true);
        if ($actual === null || $actual !== $confirmado
            || (int) $actual['eliminado'] === 1
            || $actual['estado'] !== 'pendiente') {
            throw new DomainException('La solicitud cambió o ya fue revisada.');
        }
        if ($estado === 'aprobada') {
            gestaloValidarIntervaloVacaciones(
                $pdo,
                $idEmpresa,
                (int) $actual['idPersonal'],
                $actual['fechaInicio'],
                $actual['fechaFin'],
                $idVacacion
            );
        }
        $fechaRevision = gmdate('Y-m-d H:i:s') . '.000000';
        $stmt = $pdo->prepare('UPDATE vw_gestalo_personal_vacaciones
            SET estado = ?, comentarioRevision = ?, fechaRevision = ?
            WHERE idEmpresa = ? AND idVacacion = ? AND eliminado = 0');
        $stmt->execute([$estado, $comentario !== '' ? $comentario : null, $fechaRevision, $idEmpresa, $idVacacion]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('No se pudo revisar la solicitud de vacaciones.');
        }
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function gestaloAnularVacacionPersonal(PDO $pdo, int $idEmpresa, int $idVacacion, array $confirmado): bool
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarVacacionPersonal($pdo, $idEmpresa, $idVacacion, true);
        if ($actual === null || $actual !== $confirmado
            || (int) $actual['eliminado'] === 1
            || in_array($actual['estado'], ['rechazada', 'anulada', 'finalizada'], true)) {
            throw new DomainException('La solicitud cambió o ya no puede anularse.');
        }
        $stmt = $pdo->prepare('UPDATE vw_gestalo_personal_vacaciones
            SET estado = \'anulada\', eliminado = 1
            WHERE idEmpresa = ? AND idVacacion = ? AND eliminado = 0');
        $stmt->execute([$idEmpresa, $idVacacion]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('No se pudo anular la solicitud de vacaciones.');
        }
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

