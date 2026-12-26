<?php
function gestaloListarHuespedes(
    PDO $pdo, int $idEmpresa, string $buscar = '', string $documento = '', string $estado = '', bool $soloSelector = false
): array {
    if ($idEmpresa < 1 || mb_strlen($buscar, 'UTF-8') > 100 || mb_strlen($documento, 'UTF-8') > 30
        || !in_array($estado, ['', 'vetado', 'permitido'], true)) {
        throw new InvalidArgumentException('Los filtros de huéspedes no son válidos.');
    }
    $columnas = $soloSelector
        ? 'idHuesped, nombres, apellidos, tipoDocumento, numeroDocumento, vetado'
        : 'idHuesped, idEmpresa, nombres, apellidos, tipoDocumento, numeroDocumento,
           fechaNacimiento, nacionalidad, telefono, correo, direccion, vetado';
    $sql = 'SELECT ' . $columnas . ' FROM vw_gestalo_huespedes WHERE idEmpresa = ?';
    $parametros = [$idEmpresa];
    $buscar = trim($buscar);
    $documento = trim($documento);
    if ($buscar !== '') {
        $sql .= ' AND (nombres LIKE ? OR apellidos LIKE ?)';
        $parametros[] = '%' . $buscar . '%';
        $parametros[] = '%' . $buscar . '%';
    }
    if ($documento !== '') {
        $sql .= ' AND numeroDocumento LIKE ?';
        $parametros[] = '%' . $documento . '%';
    }
    if ($estado !== '') {
        $sql .= ' AND vetado = ?';
        $parametros[] = $estado === 'vetado' ? 1 : 0;
    }
    $sql .= ' ORDER BY apellidos, nombres, idHuesped';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloBuscarHuesped(PDO $pdo, int $idEmpresa, int $idHuesped, bool $bloquear = false): ?array
{
    if ($idEmpresa < 1 || $idHuesped < 1) {
        throw new InvalidArgumentException('El huésped indicado no es válido.');
    }
    $stmt = $pdo->prepare(
        'SELECT idHuesped, idEmpresa, nombres, apellidos, tipoDocumento, numeroDocumento,
                fechaNacimiento, nacionalidad, telefono, correo, direccion, vetado
         FROM vw_gestalo_huespedes
         WHERE idEmpresa = ? AND idHuesped = ?'
        . ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '')
    );
    $stmt->execute([$idEmpresa, $idHuesped]);
    $huesped = $stmt->fetch(PDO::FETCH_ASSOC);
    return $huesped === false ? null : $huesped;
}

function gestaloCrearHuesped(PDO $pdo, int $idEmpresa, array $datos): int
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $idHuesped = gestaloInsertarHuesped($pdo, $idEmpresa, $datos);
        $pdo->commit();
        return $idHuesped;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloInsertarHuesped(PDO $pdo, int $idEmpresa, array $datos): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO vw_gestalo_huespedes
         (idEmpresa, nombres, apellidos, tipoDocumento, numeroDocumento,
          fechaNacimiento, nacionalidad, telefono, correo, direccion, vetado)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)'
    );
    $stmt->execute([
        $idEmpresa, $datos['nombres'], $datos['apellidos'], $datos['tipoDocumento'],
        $datos['numeroDocumento'], $datos['fechaNacimiento'], $datos['nacionalidad'],
        $datos['telefono'], $datos['correo'], $datos['direccion'],
    ]);
    return (int) $pdo->lastInsertId();
}

function gestaloActualizarHuesped(PDO $pdo, int $idEmpresa, int $idHuesped, array $datos): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarHuesped($pdo, $idEmpresa, $idHuesped, true);
        if ($actual === null) {
            throw new DomainException('El huésped no existe o no pertenece a esta empresa.');
        }
        $stmt = $pdo->prepare(
            'UPDATE vw_gestalo_huespedes
             SET nombres = ?, apellidos = ?, tipoDocumento = ?, numeroDocumento = ?,
                 fechaNacimiento = ?, nacionalidad = ?, telefono = ?, correo = ?, direccion = ?
             WHERE idEmpresa = ? AND idHuesped = ?'
        );
        $stmt->execute([
            $datos['nombres'], $datos['apellidos'], $datos['tipoDocumento'], $datos['numeroDocumento'],
            $datos['fechaNacimiento'], $datos['nacionalidad'], $datos['telefono'], $datos['correo'],
            $datos['direccion'], $idEmpresa, $idHuesped,
        ]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloCambiarVetadoHuesped(PDO $pdo, int $idEmpresa, int $idHuesped, bool $vetado, array $confirmado): bool
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarHuesped($pdo, $idEmpresa, $idHuesped, true);
        if ($actual === null) {
            throw new DomainException('El huésped no existe o no pertenece a esta empresa.');
        }
        if (['vetado' => (string) $actual['vetado']] !== $confirmado) {
            throw new DomainException('El estado del huésped cambió. Solicita nuevamente la acción.');
        }
        if ((bool) $actual['vetado'] === $vetado) {
            $pdo->commit();
            return false;
        }
        $stmt = $pdo->prepare(
            'UPDATE vw_gestalo_huespedes SET vetado = ?
             WHERE idEmpresa = ? AND idHuesped = ?'
        );
        $stmt->execute([$vetado ? 1 : 0, $idEmpresa, $idHuesped]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
