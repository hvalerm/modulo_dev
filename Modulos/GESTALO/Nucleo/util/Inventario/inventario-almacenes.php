<?php
function gestaloValidarDatosAlmacen(int $idEmpresa, string $nombreAlmacen, string $direccion): array
{
    $nombreAlmacen = trim($nombreAlmacen);
    $direccion = trim($direccion);
    if ($idEmpresa < 1 || $nombreAlmacen === '' || mb_strlen($nombreAlmacen, 'UTF-8') > 100
        || mb_strlen($direccion, 'UTF-8') > 255) {
        throw new InvalidArgumentException('Ingresa un nombre de almacén válido y una dirección de hasta 255 caracteres.');
    }
    return ['nombreAlmacen' => $nombreAlmacen, 'direccion' => $direccion];
}

function gestaloPrepararVinculoAlmacen(
    PDO $pdo, int $idEmpresa, string $entrada, ?array $actual = null, bool $bloquear = false
): ?array {
    if ($entrada === '') return null;
    $idInmueble = filter_var($entrada, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($idInmueble === false) {
        throw new InvalidArgumentException('Selecciona un inmueble válido.');
    }
    $sql = 'SELECT idInmueble, nombreInmueble, direccionInmueble, eliminado FROM vw_gestalo_inmuebles
            WHERE idEmpresa = ? AND idInmueble = ?';
    if ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') $sql .= ' FOR UPDATE';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idEmpresa, $idInmueble]);
    $inmueble = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($inmueble === false || ((int) $inmueble['eliminado'] === 1
        && (string) ($actual['idInmueble'] ?? '') !== (string) $idInmueble)) {
        throw new DomainException('El inmueble no está disponible o no pertenece a esta empresa.');
    }
    $stmt = $pdo->prepare(
        'SELECT idAlmacen FROM vw_gestalo_almacenes
         WHERE idEmpresa = ? AND idInmueble = ?'
    );
    $stmt->execute([$idEmpresa, $idInmueble]);
    $existente = $stmt->fetchColumn();
    if ($existente !== false && (string) $existente !== (string) ($actual['idAlmacen'] ?? '')) {
        throw new DomainException('Este inmueble ya tiene un almacén asociado.');
    }
    return [
        'idInmueble' => (string) $idInmueble,
        'nombreInmueble' => (string) $inmueble['nombreInmueble'],
        'direccionInmueble' => (string) $inmueble['direccionInmueble'],
    ];
}

function gestaloValidarCambioVinculoAlmacen(PDO $pdo, int $idEmpresa, array $actual, ?array $vinculo): void
{
    $anterior = $actual['idInmueble'];
    $nuevo = $vinculo['idInmueble'] ?? null;
    if ($anterior === null || $anterior === $nuevo) return;
    $stmt = $pdo->prepare(
        'SELECT EXISTS(SELECT 1 FROM vw_gestalo_unidades_inventario WHERE idEmpresa = ? AND idAlmacen = ?)
             OR EXISTS(SELECT 1 FROM vw_gestalo_compras WHERE idEmpresa = ? AND idAlmacenDestino = ?)
             OR EXISTS(SELECT 1 FROM vw_gestalo_movimientos_inventario
                       WHERE idEmpresa = ? AND (idAlmacenOrigen = ? OR idAlmacenDestino = ?))'
    );
    $idAlmacen = (int) $actual['idAlmacen'];
    $stmt->execute([$idEmpresa, $idAlmacen, $idEmpresa, $idAlmacen, $idEmpresa, $idAlmacen, $idAlmacen]);
    if ((int) $stmt->fetchColumn() === 1) {
        throw new DomainException('No se puede cambiar la asociación porque el almacén tiene unidades, compras o historial.');
    }
}

function gestaloListarAlmacenes(PDO $pdo, int $idEmpresa, string $buscar = '', string $estado = ''): array
{
    $buscar = trim($buscar);
    if ($idEmpresa < 1 || mb_strlen($buscar, 'UTF-8') > 255
        || !in_array($estado, ['', 'habilitado', 'inhabilitado'], true)) {
        throw new InvalidArgumentException('Los filtros de almacenes no son válidos.');
    }

    $sql = 'SELECT idAlmacen, idInmueble, nombreAlmacen, direccion, habilitado
            FROM vw_gestalo_almacenes
            WHERE idEmpresa = ?';
    $parametros = [$idEmpresa];
    if ($buscar !== '') {
        $sql .= ' AND (nombreAlmacen LIKE ? OR direccion LIKE ?)';
        $parametros[] = '%' . $buscar . '%';
        $parametros[] = '%' . $buscar . '%';
    }
    if ($estado !== '') {
        $sql .= ' AND habilitado = ?';
        $parametros[] = $estado === 'habilitado' ? 1 : 0;
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY nombreAlmacen, idAlmacen');
    $stmt->execute($parametros);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloBuscarAlmacen(PDO $pdo, int $idEmpresa, int $idAlmacen, bool $bloquear = false): ?array
{
    if ($idEmpresa < 1 || $idAlmacen < 1) {
        throw new InvalidArgumentException('El almacén indicado no es válido.');
    }
    $sql = 'SELECT idAlmacen, idInmueble, nombreAlmacen, direccion, habilitado
            FROM vw_gestalo_almacenes
            WHERE idEmpresa = ? AND idAlmacen = ?';
    if ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idEmpresa, $idAlmacen]);
    $almacen = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($almacen === false) {
        return null;
    }
    return [
        'idAlmacen' => (string) $almacen['idAlmacen'],
        'idInmueble' => $almacen['idInmueble'] === null ? null : (string) $almacen['idInmueble'],
        'nombreAlmacen' => (string) $almacen['nombreAlmacen'],
        'direccion' => (string) ($almacen['direccion'] ?? ''),
        'habilitado' => (string) (int) $almacen['habilitado'],
    ];
}

function gestaloCrearAlmacen(PDO $pdo, int $idEmpresa, string $nombreAlmacen, string $direccion, ?int $idInmueble = null): int
{
    $datos = gestaloValidarDatosAlmacen($idEmpresa, $nombreAlmacen, $direccion);
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $vinculo = gestaloPrepararVinculoAlmacen($pdo, $idEmpresa, $idInmueble === null ? '' : (string) $idInmueble, null, true);
        if ($vinculo !== null && ($vinculo['nombreInmueble'] !== $datos['nombreAlmacen']
            || trim($vinculo['direccionInmueble']) !== $datos['direccion'])) {
            throw new DomainException('El inmueble cambió desde la confirmación. Revisa nuevamente la acción.');
        }
        $stmt = $pdo->prepare(
            'INSERT INTO vw_gestalo_almacenes (idEmpresa, nombreAlmacen, direccion, idInmueble)
             VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([
            $idEmpresa,
            $datos['nombreAlmacen'],
            $datos['direccion'] === '' ? null : $datos['direccion'],
            $idInmueble,
        ]);
        $idAlmacen = (int) $pdo->lastInsertId();
        if ($idAlmacen < 1) {
            throw new RuntimeException('No se pudo obtener el identificador del almacén creado.');
        }
        $pdo->commit();
        return $idAlmacen;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloActualizarAlmacen(
    PDO $pdo,
    int $idEmpresa,
    int $idAlmacen,
    string $nombreAlmacen,
    string $direccion,
    array $confirmado,
    ?int $idInmueble
): bool {
    $datos = gestaloValidarDatosAlmacen($idEmpresa, $nombreAlmacen, $direccion);
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarAlmacen($pdo, $idEmpresa, $idAlmacen, true);
        if ($actual === null || $actual !== $confirmado) {
            throw new DomainException('El almacén cambió o ya no está disponible. Revisa y solicita nuevamente la acción.');
        }
        $vinculo = gestaloPrepararVinculoAlmacen($pdo, $idEmpresa, $idInmueble === null ? '' : (string) $idInmueble, $actual, true);
        gestaloValidarCambioVinculoAlmacen($pdo, $idEmpresa, $actual, $vinculo);
        if ($vinculo !== null && $vinculo['nombreInmueble'] !== $datos['nombreAlmacen']) {
            throw new DomainException('El inmueble cambió desde la confirmación. Revisa nuevamente la acción.');
        }
        $cambio = $actual['nombreAlmacen'] !== $datos['nombreAlmacen']
            || $actual['direccion'] !== $datos['direccion']
            || $actual['idInmueble'] !== ($vinculo['idInmueble'] ?? null);
        if ($cambio) {
            $stmt = $pdo->prepare(
                'UPDATE vw_gestalo_almacenes
                 SET nombreAlmacen = ?, direccion = ?, idInmueble = ?
                 WHERE idEmpresa = ? AND idAlmacen = ?'
            );
            $stmt->execute([
                $datos['nombreAlmacen'],
                $datos['direccion'] === '' ? null : $datos['direccion'],
                $idInmueble,
                $idEmpresa,
                $idAlmacen,
            ]);
        }
        $pdo->commit();
        return $cambio;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloCambiarHabilitadoAlmacen(
    PDO $pdo,
    int $idEmpresa,
    int $idAlmacen,
    bool $habilitado,
    array $confirmado
): bool {
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarAlmacen($pdo, $idEmpresa, $idAlmacen, true);
        if ($actual === null || $actual !== $confirmado) {
            throw new DomainException('El almacén cambió o ya no está disponible. Revisa y solicita nuevamente la acción.');
        }
        $estado = $habilitado ? '1' : '0';
        if ($actual['habilitado'] !== $estado) {
            $stmt = $pdo->prepare(
                'UPDATE vw_gestalo_almacenes SET habilitado = ?
                 WHERE idEmpresa = ? AND idAlmacen = ?'
            );
            $stmt->execute([$estado, $idEmpresa, $idAlmacen]);
        }
        $pdo->commit();
        return $actual['habilitado'] !== $estado;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

