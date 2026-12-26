<?php
function gestaloListarTurnosPersonal(
    PDO $pdo,
    int $idEmpresa,
    string $buscar = '',
    string $estado = '',
    string $desde = '',
    string $hasta = ''
): array {
    if ($idEmpresa < 1 || mb_strlen($buscar, 'UTF-8') > 100
        || !in_array($estado, ['', 'pendiente', 'en curso', 'completado', 'anulado'], true)
        || ($desde !== '' && !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $desde))
        || ($hasta !== '' && !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $hasta))
        || ($desde !== '' && $hasta !== '' && $hasta < $desde)) {
        throw new InvalidArgumentException('Los filtros de turnos no son válidos.');
    }
    $sql = 'SELECT t.idTurno, t.idEmpresa, t.idPersonal, t.idAlojamiento,
                   t.inicio, t.fin, t.descripcion, t.estado, t.eliminado,
                   p.nombres, p.apellidos, p.tipoDocumento, p.numeroDocumento,
                   a.nombreAlojamiento,
                   EXISTS (SELECT 1 FROM vw_gestalo_personal_faltas f
                     WHERE f.idEmpresa = t.idEmpresa AND f.idPersonal = t.idPersonal AND f.eliminado = 0
                       AND f.fechaInicio <= DATE(t.fin) AND f.fechaFin >= DATE(t.inicio)
                       AND NOT (f.fechaInicio = DATE(t.fin) AND TIME(t.fin) = \'00:00:00\')) AS tieneFalta
            FROM vw_gestalo_personal_turnos t
            LEFT JOIN vw_gestalo_personal p
              ON p.idEmpresa = t.idEmpresa AND p.idPersonal = t.idPersonal AND p.eliminado = 0
            LEFT JOIN vw_gestalo_alojamientos a
              ON a.idEmpresa = t.idEmpresa AND a.idAlojamiento = t.idAlojamiento
                 AND a.eliminado = 0
                 AND EXISTS (SELECT 1 FROM vw_gestalo_inmuebles i
                   WHERE i.idEmpresa = a.idEmpresa AND i.idInmueble = a.idInmueble AND i.eliminado = 0)
            WHERE t.idEmpresa = ? AND t.eliminado = 0';
    $parametros = [$idEmpresa];
    if ($estado !== '') {
        $sql .= ' AND t.estado = ?';
        $parametros[] = $estado;
    }
    if ($buscar !== '') {
        $sql .= ' AND (t.descripcion LIKE ? OR p.nombres LIKE ? OR p.apellidos LIKE ? OR a.nombreAlojamiento LIKE ?)';
        $parametros[] = '%' . $buscar . '%';
        $parametros[] = '%' . $buscar . '%';
        $parametros[] = '%' . $buscar . '%';
        $parametros[] = '%' . $buscar . '%';
    }
    if ($desde !== '') {
        $sql .= ' AND DATE(t.fin) >= ?';
        $parametros[] = $desde;
    }
    if ($hasta !== '') {
        $sql .= ' AND DATE(t.inicio) <= ?';
        $parametros[] = $hasta;
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY t.inicio DESC, t.idTurno DESC');
    $stmt->execute($parametros);
    $turnos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($turnos as &$turno) {
        $turno['idTurno'] = (string) $turno['idTurno'];
        $turno['idPersonal'] = (string) $turno['idPersonal'];
        $turno['idAlojamiento'] = $turno['idAlojamiento'] === null ? null : (string) $turno['idAlojamiento'];
        $turno['eliminado'] = (string) $turno['eliminado'];
    }
    unset($turno);
    return $turnos;
}

function gestaloBuscarTurnoPersonal(PDO $pdo, int $idEmpresa, int $idTurno, bool $bloquear = false): ?array
{
    $sql = 'SELECT idTurno, idEmpresa, idPersonal, idAlojamiento, inicio, fin,
                   descripcion, estado, eliminado, fechaEliminacion
            FROM vw_gestalo_personal_turnos
            WHERE idEmpresa = ? AND idTurno = ?';
    if ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idEmpresa, $idTurno]);
    $turno = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($turno === false) {
        return null;
    }
    $turno['idTurno'] = (string) $turno['idTurno'];
    $turno['idPersonal'] = (string) $turno['idPersonal'];
    $turno['idAlojamiento'] = $turno['idAlojamiento'] === null ? null : (string) $turno['idAlojamiento'];
    $turno['eliminado'] = (string) $turno['eliminado'];
    return $turno;
}

function gestaloValidarTurnoPersonal(
    PDO $pdo,
    int $idEmpresa,
    int $idPersonal,
    ?int $idAlojamiento,
    string $inicio,
    string $fin,
    ?int $idTurnoExcluir = null
): void {
    $inicioDt = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $inicio);
    $finDt = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $fin);
    if (!$inicioDt || !$finDt
        || $inicioDt->format('Y-m-d\TH:i') !== $inicio
        || $finDt->format('Y-m-d\TH:i') !== $fin
        || $finDt <= $inicioDt) {
        throw new InvalidArgumentException('La salida debe ser posterior a la entrada del turno.');
    }
    $personal = gestaloBuscarPersonal($pdo, $idEmpresa, $idPersonal);
    if ($personal === null) {
        throw new DomainException('El personal no existe, fue eliminado o no pertenece a esta empresa.');
    }
    if ($idAlojamiento !== null) {
        $stmt = $pdo->prepare('SELECT 1 FROM vw_gestalo_alojamientos
            WHERE idEmpresa = ? AND idAlojamiento = ? AND eliminado = 0');
        $stmt->execute([$idEmpresa, $idAlojamiento]);
        if ($stmt->fetchColumn() === false) {
            throw new DomainException('El alojamiento no existe, fue eliminado o no pertenece a esta empresa.');
        }
    }
    $inicioSql = $inicioDt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s') . '.000000';
    $finSql = $finDt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s') . '.000000';
    $turnoExistente = $idTurnoExcluir === null ? null : gestaloBuscarTurnoPersonal($pdo, $idEmpresa, $idTurnoExcluir);
    $conservaAsignacion = $turnoExistente !== null && (int) $turnoExistente['idPersonal'] === $idPersonal
        && substr($turnoExistente['inicio'], 0, 19) === substr($inicioSql, 0, 19)
        && substr($turnoExistente['fin'], 0, 19) === substr($finSql, 0, 19);
    if (!$conservaAsignacion) {
        gestaloValidarPersonalSinFalta($pdo, $idEmpresa, $idPersonal,
            substr($inicioSql, 0, 10),
            $finDt->setTimezone(new DateTimeZone('UTC'))->modify('-1 second')->format('Y-m-d'));
    }
    $sql = 'SELECT idTurno FROM vw_gestalo_personal_turnos
            WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 0
              AND estado IN (\'pendiente\', \'en curso\')
              AND inicio < ? AND fin > ?';
    $parametros = [$idEmpresa, $idPersonal, $finSql, $inicioSql];
    if ($idTurnoExcluir !== null) {
        $sql .= ' AND idTurno <> ?';
        $parametros[] = $idTurnoExcluir;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    if ($stmt->fetchColumn() !== false) {
        throw new DomainException('El turno se solapa con otro turno activo de esta persona.');
    }
}

function gestaloCrearTurnoPersonal(
    PDO $pdo,
    int $idEmpresa,
    int $idPersonal,
    ?int $idAlojamiento,
    string $inicio,
    string $fin,
    string $descripcion
): int {
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        gestaloValidarTurnoPersonal($pdo, $idEmpresa, $idPersonal, $idAlojamiento, $inicio, $fin);
        $inicioDt = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $inicio);
        $finDt = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $fin);
        $inicioSql = $inicioDt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s') . '.000000';
        $finSql = $finDt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s') . '.000000';
        $stmt = $pdo->prepare('INSERT INTO vw_gestalo_personal_turnos
            (idEmpresa, idPersonal, idAlojamiento, inicio, fin, descripcion)
            VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute([$idEmpresa, $idPersonal, $idAlojamiento, $inicioSql, $finSql, $descripcion !== '' ? $descripcion : null]);
        $idTurno = (int) $pdo->lastInsertId();
        $pdo->commit();
        return $idTurno;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function gestaloActualizarTurnoPersonal(
    PDO $pdo,
    int $idEmpresa,
    int $idTurno,
    int $idPersonal,
    ?int $idAlojamiento,
    string $inicio,
    string $fin,
    string $descripcion,
    array $confirmado
): bool {
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarTurnoPersonal($pdo, $idEmpresa, $idTurno, true);
        if ($actual === null || $actual !== $confirmado
            || (int) $actual['eliminado'] === 1
            || in_array($actual['estado'], ['completado', 'anulado'], true)) {
            throw new DomainException('El turno cambió o ya no puede modificarse.');
        }
        gestaloValidarTurnoPersonal($pdo, $idEmpresa, $idPersonal, $idAlojamiento, $inicio, $fin, $idTurno);
        $inicioDt = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $inicio);
        $finDt = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $fin);
        $stmt = $pdo->prepare('UPDATE vw_gestalo_personal_turnos
            SET idPersonal = ?, idAlojamiento = ?, inicio = ?, fin = ?, descripcion = ?
            WHERE idEmpresa = ? AND idTurno = ? AND eliminado = 0');
        $stmt->execute([
            $idPersonal,
            $idAlojamiento,
            $inicioDt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s') . '.000000',
            $finDt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s') . '.000000',
            $descripcion !== '' ? $descripcion : null,
            $idEmpresa,
            $idTurno,
        ]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('No se pudo actualizar el turno.');
        }
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function gestaloAnularTurnoPersonal(PDO $pdo, int $idEmpresa, int $idTurno, array $confirmado): bool
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarTurnoPersonal($pdo, $idEmpresa, $idTurno, true);
        if ($actual === null || $actual !== $confirmado
            || (int) $actual['eliminado'] === 1
            || in_array($actual['estado'], ['completado', 'anulado'], true)) {
            throw new DomainException('El turno cambió o ya no puede anularse.');
        }
        $stmt = $pdo->prepare('UPDATE vw_gestalo_personal_turnos
            SET estado = \'anulado\', eliminado = 1
            WHERE idEmpresa = ? AND idTurno = ? AND eliminado = 0');
        $stmt->execute([$idEmpresa, $idTurno]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('No se pudo anular el turno.');
        }
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

