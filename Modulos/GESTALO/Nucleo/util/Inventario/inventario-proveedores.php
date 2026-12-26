<?php
function gestaloValidarDatosProveedor(
    int $idEmpresa,
    string $nombreProveedor,
    string $identificacionFiscal,
    string $correo,
    string $telefono
): array {
    $nombreProveedor = trim($nombreProveedor);
    $identificacionFiscal = trim($identificacionFiscal);
    $correo = trim($correo);
    $telefono = trim($telefono);
    if ($idEmpresa < 1 || $nombreProveedor === '' || mb_strlen($nombreProveedor, 'UTF-8') > 150
        || mb_strlen($identificacionFiscal, 'UTF-8') > 40
        || mb_strlen($correo, 'UTF-8') > 254
        || mb_strlen($telefono, 'UTF-8') > 30) {
        throw new InvalidArgumentException('Ingresa un nombre válido y verifica los límites de identificación fiscal, correo y teléfono.');
    }
    if ($correo !== '' && filter_var($correo, FILTER_VALIDATE_EMAIL) === false) {
        throw new InvalidArgumentException('Ingresa un correo electrónico válido o deja el campo vacío.');
    }
    return [
        'nombreProveedor' => $nombreProveedor,
        'identificacionFiscal' => $identificacionFiscal,
        'correo' => $correo,
        'telefono' => $telefono,
    ];
}

function gestaloListarProveedores(PDO $pdo, int $idEmpresa, string $buscar = '', string $estado = ''): array
{
    $buscar = trim($buscar);
    if ($idEmpresa < 1 || mb_strlen($buscar, 'UTF-8') > 254
        || !in_array($estado, ['', 'habilitado', 'inhabilitado'], true)) {
        throw new InvalidArgumentException('Los filtros de proveedores no son válidos.');
    }

    $sql = 'SELECT idProveedor, nombreProveedor, identificacionFiscal, correo, telefono, habilitado
            FROM vw_gestalo_proveedores
            WHERE idEmpresa = ?';
    $parametros = [$idEmpresa];
    if ($buscar !== '') {
        $sql .= ' AND (nombreProveedor LIKE ? OR identificacionFiscal LIKE ?
                  OR correo LIKE ? OR telefono LIKE ?)';
        for ($i = 0; $i < 4; $i++) {
            $parametros[] = '%' . $buscar . '%';
        }
    }
    if ($estado !== '') {
        $sql .= ' AND habilitado = ?';
        $parametros[] = $estado === 'habilitado' ? 1 : 0;
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY nombreProveedor, idProveedor');
    $stmt->execute($parametros);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloBuscarProveedor(PDO $pdo, int $idEmpresa, int $idProveedor, bool $bloquear = false): ?array
{
    if ($idEmpresa < 1 || $idProveedor < 1) {
        throw new InvalidArgumentException('El proveedor indicado no es válido.');
    }
    $sql = 'SELECT idProveedor, nombreProveedor, identificacionFiscal, correo, telefono, habilitado
            FROM vw_gestalo_proveedores
            WHERE idEmpresa = ? AND idProveedor = ?';
    if ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idEmpresa, $idProveedor]);
    $proveedor = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($proveedor === false) {
        return null;
    }
    return [
        'idProveedor' => (string) $proveedor['idProveedor'],
        'nombreProveedor' => (string) $proveedor['nombreProveedor'],
        'identificacionFiscal' => (string) ($proveedor['identificacionFiscal'] ?? ''),
        'correo' => (string) ($proveedor['correo'] ?? ''),
        'telefono' => (string) ($proveedor['telefono'] ?? ''),
        'habilitado' => (string) (int) $proveedor['habilitado'],
    ];
}

function gestaloCrearProveedor(
    PDO $pdo,
    int $idEmpresa,
    string $nombreProveedor,
    string $identificacionFiscal,
    string $correo,
    string $telefono
): int {
    $datos = gestaloValidarDatosProveedor($idEmpresa, $nombreProveedor, $identificacionFiscal, $correo, $telefono);
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $stmt = $pdo->prepare(
            'INSERT INTO vw_gestalo_proveedores
             (idEmpresa, nombreProveedor, identificacionFiscal, correo, telefono)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $idEmpresa,
            $datos['nombreProveedor'],
            $datos['identificacionFiscal'] === '' ? null : $datos['identificacionFiscal'],
            $datos['correo'] === '' ? null : $datos['correo'],
            $datos['telefono'] === '' ? null : $datos['telefono'],
        ]);
        $idProveedor = (int) $pdo->lastInsertId();
        if ($idProveedor < 1) {
            throw new RuntimeException('No se pudo obtener el identificador del proveedor creado.');
        }
        $pdo->commit();
        return $idProveedor;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloActualizarProveedor(
    PDO $pdo,
    int $idEmpresa,
    int $idProveedor,
    string $nombreProveedor,
    string $identificacionFiscal,
    string $correo,
    string $telefono,
    array $confirmado
): bool {
    $datos = gestaloValidarDatosProveedor($idEmpresa, $nombreProveedor, $identificacionFiscal, $correo, $telefono);
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarProveedor($pdo, $idEmpresa, $idProveedor, true);
        if ($actual === null || $actual !== $confirmado) {
            throw new DomainException('El proveedor cambió o ya no está disponible. Revisa y solicita nuevamente la acción.');
        }
        $cambio = $actual['nombreProveedor'] !== $datos['nombreProveedor']
            || $actual['identificacionFiscal'] !== $datos['identificacionFiscal']
            || $actual['correo'] !== $datos['correo']
            || $actual['telefono'] !== $datos['telefono'];
        if ($cambio) {
            $stmt = $pdo->prepare(
                'UPDATE vw_gestalo_proveedores
                 SET nombreProveedor = ?, identificacionFiscal = ?, correo = ?, telefono = ?
                 WHERE idEmpresa = ? AND idProveedor = ?'
            );
            $stmt->execute([
                $datos['nombreProveedor'],
                $datos['identificacionFiscal'] === '' ? null : $datos['identificacionFiscal'],
                $datos['correo'] === '' ? null : $datos['correo'],
                $datos['telefono'] === '' ? null : $datos['telefono'],
                $idEmpresa,
                $idProveedor,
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

function gestaloCambiarHabilitadoProveedor(
    PDO $pdo,
    int $idEmpresa,
    int $idProveedor,
    bool $habilitado,
    array $confirmado
): bool {
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarProveedor($pdo, $idEmpresa, $idProveedor, true);
        if ($actual === null || $actual !== $confirmado) {
            throw new DomainException('El proveedor cambió o ya no está disponible. Revisa y solicita nuevamente la acción.');
        }
        $estado = $habilitado ? '1' : '0';
        if ($actual['habilitado'] !== $estado) {
            $stmt = $pdo->prepare(
                'UPDATE vw_gestalo_proveedores SET habilitado = ?
                 WHERE idEmpresa = ? AND idProveedor = ?'
            );
            $stmt->execute([$estado, $idEmpresa, $idProveedor]);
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

