<?php
function gestaloInsertarAlojamiento(
    PDO $pdo, int $idEmpresa, int $idInmueble, string $nombre, bool $disponible, bool $habilitado,
    string $descripcion, string $tipoMoneda, string $precio
): int {
    if (!$pdo->inTransaction()) {
        throw new LogicException('La inserción de un alojamiento requiere una transacción.');
    }
    $stmt = $pdo->prepare(
        'INSERT INTO vw_gestalo_alojamientos (idEmpresa, idInmueble, nombreAlojamiento, disponible, habilitado, descripcion, tipoMoneda, precio)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$idEmpresa, $idInmueble, $nombre, $disponible ? 1 : 0, $habilitado ? 1 : 0, $descripcion, $tipoMoneda, $precio]);
    return (int) $pdo->lastInsertId();
}

function gestaloCrearAlojamiento(
    PDO $pdo,
    int $idEmpresa,
    int $idInmueble,
    string $nombre,
    bool $disponible,
    bool $habilitado,
    string $descripcion,
    string $tipoMoneda,
    string $precio
): int {
    $nombre = gestaloValidarDatosAlojamiento($idEmpresa, $idInmueble, $nombre);
    $descripcion = gestaloValidarDescripcionAlojamiento($descripcion);
    $tipoMoneda = gestaloValidarTipoMoneda($tipoMoneda);
    $precio = gestaloValidarPrecio($precio);
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);

        gestaloComprobarAsignacionAlojamiento($pdo, $idEmpresa, $idInmueble);
        $idAlojamiento = gestaloInsertarAlojamiento($pdo, $idEmpresa, $idInmueble, $nombre, $disponible, $habilitado, $descripcion, $tipoMoneda, $precio);
        $pdo->commit();
        return $idAlojamiento;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloBuscarDatosAlojamiento(PDO $pdo, int $idEmpresa, int $idAlojamiento, bool $bloquear = false): ?array
{
    $stmt = $pdo->prepare(
        'SELECT a.idAlojamiento, a.idEmpresa, a.idInmueble, a.nombreAlojamiento,
                a.disponible, a.habilitado, a.descripcion, a.tipoMoneda, a.precio, a.eliminado, i.nombreInmueble,
                i.esAlojamiento AS inmuebleEsAlojamiento
         FROM vw_gestalo_alojamientos a
         INNER JOIN vw_gestalo_inmuebles i ON i.idEmpresa = a.idEmpresa AND i.idInmueble = a.idInmueble
         WHERE a.idEmpresa = ? AND a.idAlojamiento = ? AND a.eliminado = 0 AND i.eliminado = 0'
        . ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '')
    );
    $stmt->execute([$idEmpresa, $idAlojamiento]);
    $alojamiento = $stmt->fetch(PDO::FETCH_ASSOC);
    return $alojamiento === false ? null : $alojamiento;
}

function gestaloActualizarAlojamiento(
    PDO $pdo, int $idEmpresa, int $idAlojamiento, int $idInmueble, string $nombre, bool $disponible, bool $habilitado,
    ?string $descripcion = null, ?string $tipoMoneda = null, ?string $precio = null
): void {
    $nombre = gestaloValidarDatosAlojamiento($idEmpresa, $idInmueble, $nombre);
    if ($descripcion !== null) {
        $descripcion = gestaloValidarDescripcionAlojamiento($descripcion);
    }
    if (($tipoMoneda === null) !== ($precio === null)) {
        throw new InvalidArgumentException('La moneda y el precio deben indicarse juntos.');
    }
    if ($tipoMoneda !== null) {
        $tipoMoneda = gestaloValidarTipoMoneda($tipoMoneda);
        $precio = gestaloValidarPrecio($precio);
    }
    if ($idAlojamiento < 1) {
        throw new InvalidArgumentException('El alojamiento indicado no es válido.');
    }
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        gestaloComprobarAsignacionAlojamiento($pdo, $idEmpresa, $idInmueble, $idAlojamiento);
        $actual = gestaloBuscarDatosAlojamiento($pdo, $idEmpresa, $idAlojamiento, true);
        if ($actual === null) {
            throw new DomainException('El alojamiento no existe, fue eliminado o no pertenece a esta empresa.');
        }
        gestaloComprobarNombreAlojamientoUnico($actual, $nombre);
        $stmt = $pdo->prepare(
            'UPDATE vw_gestalo_alojamientos SET idInmueble = ?, nombreAlojamiento = ?, disponible = ?, habilitado = ?,
                descripcion = COALESCE(?, descripcion), tipoMoneda = COALESCE(?, tipoMoneda), precio = COALESCE(?, precio)
             WHERE idEmpresa = ? AND idAlojamiento = ? AND eliminado = 0'
        );
        $stmt->execute([$idInmueble, $nombre, $disponible ? 1 : 0, $habilitado ? 1 : 0, $descripcion, $tipoMoneda, $precio, $idEmpresa, $idAlojamiento]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloListarEstadosAlojamientos(
    PDO $pdo, int $idEmpresa, string $nombre = '', string $inmueble = '', ?int $idInmueble = null,
    bool $incluirEliminados = false, string $estado = ''
): array
{
    if ($idEmpresa < 1 || mb_strlen($nombre, 'UTF-8') > 100 || mb_strlen($inmueble, 'UTF-8') > 100
        || ($idInmueble !== null && $idInmueble < 1)
        || !in_array($estado, ['', 'habilitado', 'deshabilitado', 'eliminado'], true)) {
        throw new InvalidArgumentException('Los filtros de alojamientos no son válidos.');
    }

    $reserva = $incluirEliminados
        ? ', EXISTS (SELECT 1 FROM vw_gestalo_estancias e WHERE e.idEmpresa = a.idEmpresa AND e.idAlojamiento = a.idAlojamiento) AS tieneReservas'
        : '';
    $sql = 'SELECT a.idAlojamiento, a.idInmueble, a.nombreAlojamiento, a.disponible, a.habilitado, a.descripcion, a.tipoMoneda, a.precio, a.eliminado,
                   i.nombreInmueble, i.eliminado AS inmuebleEliminado, i.esAlojamiento AS inmuebleEsAlojamiento' . $reserva . '
            FROM vw_gestalo_alojamientos a
            INNER JOIN vw_gestalo_inmuebles i ON i.idEmpresa = a.idEmpresa AND i.idInmueble = a.idInmueble
            WHERE a.idEmpresa = ?';
    if (!$incluirEliminados) $sql .= ' AND a.eliminado = 0 AND i.eliminado = 0';
    if ($estado === 'eliminado') {
        $sql .= ' AND (a.eliminado = 1 OR i.eliminado = 1)';
    } elseif ($estado !== '') {
        $sql .= ' AND a.eliminado = 0 AND i.eliminado = 0 AND a.habilitado = ' . ($estado === 'habilitado' ? '1' : '0');
    }
    $parametros = [$idEmpresa];
    if ($idInmueble !== null) {
        $sql .= ' AND a.idInmueble = ?';
        $parametros[] = $idInmueble;
    }
    foreach (['a.nombreAlojamiento' => trim($nombre), 'i.nombreInmueble' => trim($inmueble)] as $columna => $filtro) {
        if ($filtro !== '') {
            $sql .= " AND $columna LIKE ?";
            $parametros[] = '%' . $filtro . '%';
        }
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY i.nombreInmueble, i.idInmueble, a.nombreAlojamiento, a.idAlojamiento');
    $stmt->execute($parametros);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloCambiarHabilitadoAlojamiento(PDO $pdo, int $idEmpresa, int $idAlojamiento, bool $habilitado): void
{
    if ($idEmpresa < 1 || $idAlojamiento < 1) {
        throw new InvalidArgumentException('El alojamiento indicado no es válido.');
    }
    $estado = $habilitado ? 1 : 0;
    $stmt = $pdo->prepare(
        'UPDATE vw_gestalo_alojamientos SET habilitado = ?
         WHERE idEmpresa = ? AND idAlojamiento = ? AND eliminado = 0 AND habilitado <> ?'
    );
    $stmt->execute([$estado, $idEmpresa, $idAlojamiento, $estado]);
    if ($stmt->rowCount() === 0) {
        $stmt = $pdo->prepare('SELECT 1 FROM vw_gestalo_alojamientos WHERE idEmpresa = ? AND idAlojamiento = ? AND eliminado = 0');
        $stmt->execute([$idEmpresa, $idAlojamiento]);
        if ($stmt->fetchColumn() === false) {
            throw new DomainException('El alojamiento no existe, fue eliminado o no pertenece a esta empresa.');
        }
    }
}

function gestaloListarAlojamientos(PDO $pdo, int $idEmpresa, ?int $idInmueble = null): array
{
    $stmt = $pdo->prepare(
        'SELECT i.idInmueble, i.nombreInmueble, i.esAlojamiento, a.idAlojamiento,
                a.nombreAlojamiento, a.disponible
         FROM vw_gestalo_inmuebles i
         INNER JOIN vw_gestalo_alojamientos a
             ON a.idEmpresa = i.idEmpresa AND a.idInmueble = i.idInmueble
         WHERE i.idEmpresa = ? AND i.habilitado = 1 AND i.eliminado = 0
             AND a.habilitado = 1 AND a.eliminado = 0'
        . ($idInmueble !== null ? ' AND i.idInmueble = ?' : '')
        . ' ORDER BY i.nombreInmueble, i.idInmueble, a.nombreAlojamiento, a.idAlojamiento'
    );
    $stmt->execute($idInmueble !== null ? [$idEmpresa, $idInmueble] : [$idEmpresa]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloListarAlojamientosDisponibilidad(PDO $pdo, int $idEmpresa): array
{
    $stmt = $pdo->prepare(
        'SELECT i.idInmueble, i.nombreInmueble, i.esAlojamiento, i.zonaHoraria,
                a.idAlojamiento, a.nombreAlojamiento, a.disponible, a.precio, a.tipoMoneda
         FROM vw_gestalo_inmuebles i
         INNER JOIN vw_gestalo_alojamientos a
             ON a.idEmpresa = i.idEmpresa AND a.idInmueble = i.idInmueble
         WHERE i.idEmpresa = ? AND i.habilitado = 1 AND i.eliminado = 0
             AND a.habilitado = 1 AND a.eliminado = 0
         ORDER BY i.nombreInmueble, i.idInmueble, a.nombreAlojamiento, a.idAlojamiento'
    );
    $stmt->execute([$idEmpresa]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

