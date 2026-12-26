<?php
function gestaloListarCategorias(PDO $pdo, int $idEmpresa, string $buscar = '', string $estado = ''): array
{
    $buscar = trim($buscar);
    if ($idEmpresa < 1 || mb_strlen($buscar, 'UTF-8') > 100
        || !in_array($estado, ['', 'habilitada', 'inhabilitada'], true)) {
        throw new InvalidArgumentException('Los filtros de categorías no son válidos.');
    }

    $sql = 'SELECT c.idCategoria, c.nombreCategoria, c.tipoArticulo, c.habilitado,
                   COALESCE(a.cantidadArticulos, 0) AS cantidadArticulos
            FROM vw_gestalo_categorias AS c
            LEFT JOIN vw_gestalo_categoria_articulos AS a
              ON a.idEmpresa = c.idEmpresa AND a.idCategoria = c.idCategoria
            WHERE c.idEmpresa = ?';
    $parametros = [$idEmpresa];
    if ($buscar !== '') {
        $sql .= ' AND c.nombreCategoria LIKE ?';
        $parametros[] = '%' . $buscar . '%';
    }
    if ($estado !== '') {
        $sql .= ' AND c.habilitado = ?';
        $parametros[] = $estado === 'habilitada' ? 1 : 0;
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY c.nombreCategoria, c.idCategoria');
    $stmt->execute($parametros);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloBuscarCategoria(PDO $pdo, int $idEmpresa, int $idCategoria, bool $bloquear = false): ?array
{
    if ($idEmpresa < 1 || $idCategoria < 1) {
        throw new InvalidArgumentException('La categoría indicada no es válida.');
    }
    $sql = 'SELECT idCategoria, nombreCategoria, tipoArticulo, habilitado
            FROM vw_gestalo_categorias
            WHERE idEmpresa = ? AND idCategoria = ?';
    if ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idEmpresa, $idCategoria]);
    $categoria = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($categoria === false) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT cantidadArticulos
         FROM vw_gestalo_categoria_articulos
         WHERE idEmpresa = ? AND idCategoria = ?'
    );
    $stmt->execute([$idEmpresa, $idCategoria]);
    $cantidadArticulos = $stmt->fetchColumn();
    return [
        'idCategoria' => (string) $categoria['idCategoria'],
        'nombreCategoria' => (string) $categoria['nombreCategoria'],
        'tipoArticulo' => (string) $categoria['tipoArticulo'],
        'habilitado' => (string) (int) $categoria['habilitado'],
        'cantidadArticulos' => $cantidadArticulos === false ? 0 : (int) $cantidadArticulos,
    ];
}

function gestaloComprobarNombreCategoria(PDO $pdo, int $idEmpresa, string $nombreCategoria, ?int $idExcluir = null): void
{
    $sql = 'SELECT idCategoria
            FROM vw_gestalo_categorias
            WHERE idEmpresa = ? AND nombreCategoria = ?';
    $parametros = [$idEmpresa, $nombreCategoria];
    if ($idExcluir !== null) {
        $sql .= ' AND idCategoria <> ?';
        $parametros[] = $idExcluir;
    }
    $sql .= ' LIMIT 1';
    if ($pdo->inTransaction() && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    if ($stmt->fetchColumn() !== false) {
        throw new DomainException('Ese nombre de categoría ya está en uso. Ingresa otro.');
    }
}

function gestaloCategoriaDuplicada(PDOException $e): bool
{
    return (int) ($e->errorInfo[1] ?? 0) === 1062;
}

function gestaloCrearCategoria(PDO $pdo, int $idEmpresa, string $nombreCategoria, string $tipoArticulo): int
{
    $datos = gestaloValidarDatosCategoria($idEmpresa, $nombreCategoria, $tipoArticulo);
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        gestaloComprobarNombreCategoria($pdo, $idEmpresa, $datos['nombreCategoria']);
        $stmt = $pdo->prepare(
            'INSERT INTO vw_gestalo_categorias (idEmpresa, nombreCategoria, tipoArticulo)
             VALUES (?, ?, ?)'
        );
        try {
            $stmt->execute([$idEmpresa, $datos['nombreCategoria'], $datos['tipoArticulo']]);
        } catch (PDOException $e) {
            if (gestaloCategoriaDuplicada($e)) {
                throw new DomainException('Ese nombre de categoría ya está en uso. Ingresa otro.', 0, $e);
            }
            throw $e;
        }
        $idCategoria = (int) $pdo->lastInsertId();
        if ($idCategoria < 1) {
            throw new RuntimeException('No se pudo obtener el identificador de la categoría creada.');
        }
        $pdo->commit();
        return $idCategoria;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloActualizarCategoria(
    PDO $pdo,
    int $idEmpresa,
    int $idCategoria,
    string $nombreCategoria,
    string $tipoArticulo,
    array $confirmado
): bool {
    $datos = gestaloValidarDatosCategoria($idEmpresa, $nombreCategoria, $tipoArticulo);
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarCategoria($pdo, $idEmpresa, $idCategoria, true);
        if ($actual === null || $actual !== $confirmado) {
            throw new DomainException('La categoría cambió o ya no está disponible. Revisa y solicita nuevamente la acción.');
        }
        if ($actual['tipoArticulo'] !== $datos['tipoArticulo'] && $actual['cantidadArticulos'] > 0) {
            throw new DomainException('No se puede cambiar el tipo mientras haya artículos asociados a esta categoría.');
        }
        gestaloComprobarNombreCategoria($pdo, $idEmpresa, $datos['nombreCategoria'], $idCategoria);
        $cambio = $actual['nombreCategoria'] !== $datos['nombreCategoria']
            || $actual['tipoArticulo'] !== $datos['tipoArticulo'];
        if ($cambio) {
            $stmt = $pdo->prepare(
                'UPDATE vw_gestalo_categorias
                 SET nombreCategoria = ?, tipoArticulo = ?
                 WHERE idEmpresa = ? AND idCategoria = ?'
            );
            try {
                $stmt->execute([$datos['nombreCategoria'], $datos['tipoArticulo'], $idEmpresa, $idCategoria]);
            } catch (PDOException $e) {
                if (gestaloCategoriaDuplicada($e)) {
                    throw new DomainException('Ese nombre de categoría ya está en uso. Ingresa otro.', 0, $e);
                }
                throw $e;
            }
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

function gestaloCambiarHabilitadoCategoria(
    PDO $pdo,
    int $idEmpresa,
    int $idCategoria,
    bool $habilitado,
    array $confirmado
): bool {
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarCategoria($pdo, $idEmpresa, $idCategoria, true);
        if ($actual === null || $actual !== $confirmado) {
            throw new DomainException('La categoría cambió o ya no está disponible. Revisa y solicita nuevamente la acción.');
        }
        $estado = $habilitado ? '1' : '0';
        if ($actual['habilitado'] !== $estado) {
            $stmt = $pdo->prepare(
                'UPDATE vw_gestalo_categorias SET habilitado = ?
                 WHERE idEmpresa = ? AND idCategoria = ?'
            );
            $stmt->execute([$estado, $idEmpresa, $idCategoria]);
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

