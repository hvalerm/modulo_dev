<?php
require_once __DIR__ . '/consultas.php';
require_once __DIR__ . '/faltas.php';

function gestaloPrepararEliminacionInmueble(
    PDO $pdo, int $idEmpresa, int $idInmueble, string $modo, ?int $idDestino = null, bool $bloquear = false
): array {
    if ($idEmpresa < 1 || $idInmueble < 1 || !in_array($modo, ['solo', 'todos', 'trasladar'], true)
        || ($modo !== 'trasladar' && $idDestino !== null)) {
        throw new InvalidArgumentException('La opción de eliminación no es válida.');
    }
    $inmueble = gestaloBuscarInmueble($pdo, $idEmpresa, $idInmueble, $bloquear);
    if ($inmueble === null || (int) $inmueble['eliminado'] !== 0) {
        throw new DomainException('El inmueble no existe, fue eliminado o no pertenece a esta empresa.');
    }
    $destino = null;
    if ($modo === 'trasladar') {
        if ((int) $inmueble['esAlojamiento'] === 1) {
            throw new DomainException('Este inmueble se alquila completo: debe eliminarse junto con su alojamiento, sin trasladarlo.');
        }
        if ($idDestino === null || $idDestino < 1 || $idDestino === $idInmueble) {
            throw new InvalidArgumentException('Selecciona otro inmueble para trasladar los alojamientos.');
        }
        $destino = gestaloBuscarInmueble($pdo, $idEmpresa, $idDestino, $bloquear);
        if ($destino === null || (int) $destino['eliminado'] !== 0) {
            throw new DomainException('El inmueble destino no existe, fue eliminado o no pertenece a esta empresa.');
        }
        if ((int) $destino['esAlojamiento'] === 1) {
            throw new DomainException('El inmueble destino se alquila completo y no admite otros alojamientos.');
        }
    }
    $stmt = $pdo->prepare(
        'SELECT idAlojamiento, idEmpresa, idInmueble, nombreAlojamiento, disponible, habilitado, eliminado
         FROM vw_gestalo_alojamientos WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0 ORDER BY idAlojamiento'
        . ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '')
    );
    $stmt->execute([$idEmpresa, $idInmueble]);
    $alojamientos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if ($modo === 'solo' && $alojamientos) {
        throw new DomainException('El inmueble tiene alojamientos. Elige trasladarlos o eliminarlos junto con él.');
    }
    if ($modo === 'trasladar') {
        gestaloComprobarSinReservasParaTraslado($pdo, $idEmpresa, null, $idInmueble);
    }
    return ['inmueble' => $inmueble, 'alojamientos' => $alojamientos, 'destino' => $destino];
}

function gestaloPrepararEliminacionAlojamiento(
    PDO $pdo, int $idEmpresa, int $idInmueble, int $idAlojamiento, bool $bloquear = false
): array {
    if ($idEmpresa < 1 || $idInmueble < 1 || $idAlojamiento < 1) {
        throw new InvalidArgumentException('El alojamiento indicado no es válido.');
    }
    $inmueble = gestaloBuscarInmueble($pdo, $idEmpresa, $idInmueble, $bloquear);
    if ($inmueble === null || (int) $inmueble['eliminado'] !== 0) {
        throw new DomainException('El inmueble no existe, fue eliminado o no pertenece a esta empresa.');
    }
    $alojamiento = gestaloBuscarDatosAlojamiento($pdo, $idEmpresa, $idAlojamiento, $bloquear);
    if ($alojamiento === null || (int) $alojamiento['eliminado'] !== 0
        || (int) $alojamiento['idInmueble'] !== $idInmueble) {
        throw new DomainException('El alojamiento no existe, fue eliminado o no está asignado a este inmueble.');
    }
    if ((int) $inmueble['esAlojamiento'] === 1) {
        throw new DomainException('Este alojamiento representa el inmueble completo y no puede eliminarse por separado. Elimina la unidad desde el inmueble.');
    }
    return ['inmueble' => $inmueble, 'alojamiento' => $alojamiento];
}

function gestaloBloquearEmpresaParaEliminar(PDO $pdo, int $idEmpresa): void
{
    gestaloBloquearEmpresa($pdo, $idEmpresa);
}

function gestaloPrepararRestauracionInmueble(PDO $pdo, int $idEmpresa, int $idInmueble, bool $bloquear = false): array
{
    if ($idEmpresa < 1 || $idInmueble < 1) {
        throw new InvalidArgumentException('El inmueble indicado no es válido.');
    }
    $bloqueo = $bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $stmt = $pdo->prepare('SELECT idInmueble, nombreInmueble, habilitado, esAlojamiento, eliminado
        FROM vw_gestalo_inmuebles WHERE idEmpresa = ? AND idInmueble = ?' . $bloqueo);
    $stmt->execute([$idEmpresa, $idInmueble]);
    $inmueble = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($inmueble === false || (int) $inmueble['eliminado'] !== 1) {
        throw new DomainException('El inmueble no existe, no está eliminado o no pertenece a esta empresa.');
    }
    $stmt = $pdo->prepare('SELECT idAlojamiento, nombreAlojamiento, disponible, habilitado, eliminado
        FROM vw_gestalo_alojamientos WHERE idEmpresa = ? AND idInmueble = ? ORDER BY idAlojamiento' . $bloqueo);
    $stmt->execute([$idEmpresa, $idInmueble]);
    $alojamientos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if ((int) $inmueble['esAlojamiento'] === 1 && count($alojamientos) !== 1) {
        throw new DomainException('El inmueble completo debe tener un único alojamiento para restaurarse. Contacta al administrador.');
    }
    return ['inmueble' => $inmueble, 'alojamientos' => $alojamientos];
}

function gestaloRestaurarInmueble(PDO $pdo, int $idEmpresa, int $idInmueble, array $confirmados): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actuales = gestaloPrepararRestauracionInmueble($pdo, $idEmpresa, $idInmueble, true);
        if ($actuales !== $confirmados) {
            throw new DomainException('Los datos cambiaron desde la confirmación. Solicita nuevamente la restauración.');
        }
        gestaloComprobarNombreInmueble($pdo, $idEmpresa, $actuales['inmueble']['nombreInmueble'], $idInmueble);
        $stmt = $pdo->prepare('UPDATE vw_gestalo_inmuebles SET eliminado = 0
            WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 1');
        $stmt->execute([$idEmpresa, $idInmueble]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('No se pudo restaurar el inmueble seleccionado.');
        }
        $stmt = $pdo->prepare('UPDATE vw_gestalo_alojamientos SET eliminado = 0
            WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 1');
        $stmt->execute([$idEmpresa, $idInmueble]);
        $esperados = count(array_filter($actuales['alojamientos'], static fn(array $a): bool => (int) $a['eliminado'] === 1));
        if ($stmt->rowCount() !== $esperados) {
            throw new DomainException('No se pudieron restaurar todos los alojamientos asociados.');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function gestaloPrepararGestionAlojamientoEliminado(
    PDO $pdo, int $idEmpresa, int $idAlojamiento, ?int $idDestino = null, bool $bloquear = false
): array {
    if ($idEmpresa < 1 || $idAlojamiento < 1 || ($idDestino !== null && $idDestino < 1)) {
        throw new InvalidArgumentException('El alojamiento o inmueble indicado no es válido.');
    }
    $bloqueo = $bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $stmt = $pdo->prepare(
        'SELECT a.idAlojamiento, a.idInmueble, a.nombreAlojamiento, a.disponible, a.habilitado, a.eliminado,
                i.nombreInmueble, i.esAlojamiento AS inmuebleEsAlojamiento, i.eliminado AS inmuebleEliminado
         FROM vw_gestalo_alojamientos a
         INNER JOIN vw_gestalo_inmuebles i ON i.idEmpresa = a.idEmpresa AND i.idInmueble = a.idInmueble
         WHERE a.idEmpresa = ? AND a.idAlojamiento = ?' . $bloqueo
    );
    $stmt->execute([$idEmpresa, $idAlojamiento]);
    $alojamiento = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($alojamiento === false || (int) $alojamiento['eliminado'] !== 1) {
        throw new DomainException('El alojamiento no existe, no está eliminado o no pertenece a esta empresa.');
    }
    $destino = null;
    if ($idDestino === null) {
        if ((int) $alojamiento['inmuebleEliminado'] !== 0) {
            throw new DomainException('Primero restaura el inmueble o traslada el alojamiento a otro inmueble.');
        }
        if ((int) $alojamiento['inmuebleEsAlojamiento'] === 1) {
            $stmt = $pdo->prepare('SELECT idAlojamiento FROM vw_gestalo_alojamientos
                WHERE idEmpresa = ? AND idInmueble = ? ORDER BY idAlojamiento' . $bloqueo);
            $stmt->execute([$idEmpresa, (int) $alojamiento['idInmueble']]);
            if (count($stmt->fetchAll(PDO::FETCH_COLUMN)) !== 1) {
                throw new DomainException('El inmueble completo debe tener un único alojamiento para restaurarse. Contacta al administrador.');
            }
        }
    } else {
        if ((int) $alojamiento['inmuebleEliminado'] !== 1 || (int) $alojamiento['inmuebleEsAlojamiento'] === 1) {
            throw new DomainException('Este alojamiento no puede trasladarse desde su inmueble actual.');
        }
        if ($idDestino === (int) $alojamiento['idInmueble']) {
            throw new InvalidArgumentException('Selecciona otro inmueble para el traslado.');
        }
        $destino = gestaloBuscarInmueble($pdo, $idEmpresa, $idDestino, $bloquear);
        if ($destino === null || (int) $destino['esAlojamiento'] === 1) {
            throw new DomainException('El inmueble destino no existe, está eliminado o no admite alojamientos.');
        }
        gestaloComprobarSinReservasParaTraslado($pdo, $idEmpresa, $idAlojamiento);
    }
    return ['alojamiento' => $alojamiento, 'destino' => $destino];
}

function gestaloRestaurarAlojamiento(PDO $pdo, int $idEmpresa, int $idAlojamiento, array $confirmados): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actuales = gestaloPrepararGestionAlojamientoEliminado($pdo, $idEmpresa, $idAlojamiento, null, true);
        if ($actuales !== $confirmados) {
            throw new DomainException('Los datos cambiaron desde la confirmación. Solicita nuevamente la restauración.');
        }
        $stmt = $pdo->prepare('UPDATE vw_gestalo_alojamientos SET eliminado = 0
            WHERE idEmpresa = ? AND idAlojamiento = ? AND idInmueble = ? AND eliminado = 1');
        $stmt->execute([$idEmpresa, $idAlojamiento, (int) $actuales['alojamiento']['idInmueble']]);
        if ($stmt->rowCount() !== 1) throw new DomainException('No se pudo restaurar el alojamiento.');
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function gestaloTrasladarAlojamientoEliminado(
    PDO $pdo, int $idEmpresa, int $idAlojamiento, int $idDestino, array $confirmados
): array {
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actuales = gestaloPrepararGestionAlojamientoEliminado($pdo, $idEmpresa, $idAlojamiento, $idDestino, true);
        if ($actuales !== $confirmados) {
            throw new DomainException('Los datos cambiaron desde la confirmación. Solicita nuevamente el traslado.');
        }
        $stmt = $pdo->prepare('UPDATE vw_gestalo_alojamientos SET idInmueble = ?
            WHERE idEmpresa = ? AND idAlojamiento = ? AND idInmueble = ? AND eliminado = 1');
        $stmt->execute([$idDestino, $idEmpresa, $idAlojamiento, (int) $actuales['alojamiento']['idInmueble']]);
        if ($stmt->rowCount() !== 1) throw new DomainException('No se pudo trasladar el alojamiento.');
        $restauracion = gestaloPrepararGestionAlojamientoEliminado($pdo, $idEmpresa, $idAlojamiento, null, true);
        $pdo->commit();
        return $restauracion;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function gestaloListarTurnosPersonal(
    PDO $pdo,
    int $idEmpresa,
    string $buscar = '',
    string $estado = '',
    string $desde = '',
    string $hasta = ''
): array {
    if ($idEmpresa < 1 || mb_strlen($buscar, 'UTF-8') > 100
        || !in_array($estado, ['', 'pendiente', 'en curso', 'completado', 'anulado', 'eliminado'], true)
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
              ON p.idEmpresa = t.idEmpresa AND p.idPersonal = t.idPersonal
            LEFT JOIN vw_gestalo_alojamientos a
              ON a.idEmpresa = t.idEmpresa AND a.idAlojamiento = t.idAlojamiento
            WHERE t.idEmpresa = ?';
    $parametros = [$idEmpresa];
    if ($estado === 'eliminado') {
        $sql .= ' AND t.eliminado = 1';
    } elseif ($estado !== '') {
        $sql .= ' AND t.eliminado = 0 AND t.estado = ?';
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
        || !in_array($estado, ['', 'pendiente', 'en proceso', 'completada', 'eliminada'], true)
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
            WHERE t.idEmpresa = ?';
    $parametros = [$idEmpresa];
    if ($estado === 'eliminada') {
        $sql .= ' AND t.eliminado = 1';
    } elseif ($estado !== '') {
        $sql .= ' AND t.eliminado = 0 AND t.estado = ?';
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
        || !in_array($estado, ['', 'pendiente', 'aprobada', 'rechazada', 'anulada', 'finalizada', 'eliminada'], true)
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
              ON p.idEmpresa = v.idEmpresa AND p.idPersonal = v.idPersonal
            WHERE v.idEmpresa = ?';
    $parametros = [$idEmpresa];
    if ($estado === 'eliminada') {
        $sql .= ' AND v.eliminado = 1';
    } elseif ($estado !== '') {
        $sql .= ' AND v.eliminado = 0 AND v.estado = ?';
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

function gestaloTareasPendientesPersonal(PDO $pdo, int $idEmpresa, int $idPersonal, bool $bloquear = false): array
{
    $sql = "SELECT idTarea, idEstancia, fechaYHora, titulo, descripcion, estado
            FROM vw_gestalo_personal_tarea
            WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 0 AND estado IN ('pendiente', 'en proceso')
            ORDER BY idTarea";
    if ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idEmpresa, $idPersonal]);
    $tareas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($tareas as &$tarea) {
        $tarea['idTarea'] = (string) $tarea['idTarea'];
        $tarea['idEstancia'] = (string) $tarea['idEstancia'];
    }
    return $tareas;
}

function gestaloPrepararRestauracionPersonal(PDO $pdo, int $idEmpresa, int $idPersonal, bool $bloquear = false): array
{
    if ($idEmpresa < 1 || $idPersonal < 1) {
        throw new InvalidArgumentException('El personal indicado no es válido.');
    }
    $sql = 'SELECT nombres, apellidos, tipoDocumento, numeroDocumento, habilitado, eliminado
            FROM vw_gestalo_personal WHERE idEmpresa = ? AND idPersonal = ?';
    if ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') $sql .= ' FOR UPDATE';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idEmpresa, $idPersonal]);
    $personal = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($personal === false || (int) $personal['eliminado'] !== 1) {
        throw new DomainException('El personal no existe, no está eliminado o no pertenece a esta empresa.');
    }
    return $personal;
}

function gestaloRestaurarPersonal(PDO $pdo, int $idEmpresa, int $idPersonal, array $confirmado): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloPrepararRestauracionPersonal($pdo, $idEmpresa, $idPersonal, true);
        if ($actual !== $confirmado) {
            throw new DomainException('El personal cambió desde la confirmación. Solicita nuevamente la restauración.');
        }
        $stmt = $pdo->prepare('UPDATE vw_gestalo_personal SET eliminado = 0
            WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 1');
        $stmt->execute([$idEmpresa, $idPersonal]);
        if ($stmt->rowCount() !== 1) throw new DomainException('No se pudo restaurar el personal.');
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function gestaloPrepararEliminacionPersonal(
    PDO $pdo, int $idEmpresa, int $idPersonal, array $asignaciones, bool $bloquear = false
): array {
    $personal = gestaloBuscarPersonal($pdo, $idEmpresa, $idPersonal, $bloquear);
    if ($personal === null) {
        throw new DomainException('El personal no existe, fue eliminado o no pertenece a esta empresa.');
    }
    $tareas = gestaloTareasPendientesPersonal($pdo, $idEmpresa, $idPersonal, $bloquear);
    $idsTareas = array_map(static fn(array $tarea): string => $tarea['idTarea'], $tareas);
    $idsEnviados = array_map('strval', array_keys($asignaciones));
    sort($idsTareas, SORT_NUMERIC);
    sort($idsEnviados, SORT_NUMERIC);
    if ($idsTareas !== $idsEnviados) {
        throw new DomainException('Las tareas cambiaron o la selección está incompleta. Solicita nuevamente la eliminación.');
    }
    $destinos = [];
    $normalizadas = [];
    foreach ($tareas as $tarea) {
        $idTarea = $tarea['idTarea'];
        $valor = $asignaciones[$idTarea];
        if (!is_string($valor)) {
            throw new InvalidArgumentException('La asignación de tareas no es válida.');
        }
        if ($valor === '') {
            $normalizadas[$idTarea] = '';
            continue;
        }
        $idDestino = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($idDestino === false || $idDestino === $idPersonal) {
            throw new InvalidArgumentException('Selecciona otro personal o Sin asignar.');
        }
        $normalizadas[$idTarea] = (string) $idDestino;
        $destinos[(string) $idDestino] = null;
    }
    ksort($destinos, SORT_NUMERIC);
    foreach ($destinos as $idDestino => $_) {
        $destino = gestaloBuscarPersonal($pdo, $idEmpresa, (int) $idDestino, $bloquear);
        if ($destino === null) {
            throw new DomainException('Un destino no existe, fue eliminado o no pertenece a esta empresa.');
        }
        $destinos[$idDestino] = $destino;
    }
    foreach ($tareas as $tarea) {
        $destino = $normalizadas[$tarea['idTarea']];
        if ($destino !== '') {
            $fecha = substr($tarea['fechaYHora'], 0, 10);
            gestaloValidarPersonalSinFalta($pdo, $idEmpresa, (int) $destino, $fecha, $fecha);
        }
    }
    return ['personal' => $personal, 'tareas' => $tareas, 'destinos' => $destinos, 'asignaciones' => $normalizadas];
}

function gestaloEliminarPersonal(PDO $pdo, int $idEmpresa, int $idPersonal, array $asignaciones, array $confirmados): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actuales = gestaloPrepararEliminacionPersonal($pdo, $idEmpresa, $idPersonal, $asignaciones, true);
        if ($actuales !== $confirmados) {
            throw new DomainException('Los datos o las tareas cambiaron desde la confirmación. Solicita nuevamente la eliminación.');
        }
        $habilitar = $pdo->prepare('UPDATE vw_gestalo_personal SET habilitado = 1 WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 0 AND habilitado = 0');
        foreach ($actuales['destinos'] as $idDestino => $destino) {
            if ($destino['habilitado'] === '0') {
                $habilitar->execute([$idEmpresa, (int) $idDestino]);
                if ($habilitar->rowCount() !== 1) {
                    throw new DomainException('No se pudo habilitar el personal de destino.');
                }
            }
        }
        $reasignar = $pdo->prepare("UPDATE vw_gestalo_personal_tarea SET idPersonal = ?
            WHERE idEmpresa = ? AND idTarea = ? AND idPersonal = ? AND eliminado = 0 AND estado IN ('pendiente', 'en proceso')");
        foreach ($actuales['asignaciones'] as $idTarea => $destino) {
            $reasignar->execute([$destino === '' ? null : (int) $destino, $idEmpresa, (int) $idTarea, $idPersonal]);
            if ($reasignar->rowCount() !== 1) {
                throw new DomainException('No se pudo reasignar una tarea. Solicita nuevamente la eliminación.');
            }
        }
        $stmt = $pdo->prepare('UPDATE vw_gestalo_personal SET eliminado = 1 WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 0');
        $stmt->execute([$idEmpresa, $idPersonal]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('No se pudo eliminar el personal seleccionado.');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloEliminarInmueble(
    PDO $pdo, int $idEmpresa, int $idInmueble, string $modo, ?int $idDestino = null, ?array $confirmados = null
): void {
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresaParaEliminar($pdo, $idEmpresa);
        $actuales = gestaloPrepararEliminacionInmueble($pdo, $idEmpresa, $idInmueble, $modo, $idDestino, true);
        if ($confirmados !== null && $actuales !== $confirmados) {
            throw new DomainException('Los datos cambiaron desde la confirmación. Solicita nuevamente la eliminación.');
        }
        if ($modo === 'trasladar') {
            $stmt = $pdo->prepare(
                'UPDATE vw_gestalo_alojamientos SET idInmueble = ? WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0'
            );
            $stmt->execute([$idDestino, $idEmpresa, $idInmueble]);
        } elseif ($modo === 'todos') {
            $stmt = $pdo->prepare(
                'UPDATE vw_gestalo_alojamientos SET eliminado = 1 WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0'
            );
            $stmt->execute([$idEmpresa, $idInmueble]);
        }
        $stmt = $pdo->prepare('UPDATE vw_gestalo_inmuebles SET eliminado = 1 WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0');
        $stmt->execute([$idEmpresa, $idInmueble]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('No se pudo eliminar el inmueble seleccionado.');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloEliminarAlojamiento(
    PDO $pdo, int $idEmpresa, int $idInmueble, int $idAlojamiento, ?array $confirmados = null
): void {
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresaParaEliminar($pdo, $idEmpresa);
        $actuales = gestaloPrepararEliminacionAlojamiento($pdo, $idEmpresa, $idInmueble, $idAlojamiento, true);
        if ($confirmados !== null && $actuales !== $confirmados) {
            throw new DomainException('Los datos cambiaron desde la confirmación. Solicita nuevamente la eliminación.');
        }
        $stmt = $pdo->prepare(
            'UPDATE vw_gestalo_alojamientos SET eliminado = 1
             WHERE idEmpresa = ? AND idInmueble = ? AND idAlojamiento = ? AND eliminado = 0'
        );
        $stmt->execute([$idEmpresa, $idInmueble, $idAlojamiento]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('No se pudo eliminar el alojamiento seleccionado.');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
