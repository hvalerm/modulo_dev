<?php
function gestaloComprobarNombreArticulo(PDO $pdo, int $idEmpresa, int $idCategoria, string $nombre, ?int $idExcluir = null): void
{
    $sql = 'SELECT idArticulo FROM vw_gestalo_articulos
            WHERE idEmpresa = ? AND idCategoria = ? AND nombreArticulo = ?';
    $parametros = [$idEmpresa, $idCategoria, $nombre];
    if ($idExcluir !== null) {
        $sql .= ' AND idArticulo <> ?';
        $parametros[] = $idExcluir;
    }
    $stmt = $pdo->prepare($sql . ' LIMIT 1');
    $stmt->execute($parametros);
    if ($stmt->fetchColumn() !== false) {
        throw new DomainException('Ya existe un artículo con ese nombre en la categoría, incluso si está inhabilitado.');
    }
}

function gestaloListarArticulos(
    PDO $pdo,
    int $idEmpresa,
    string $buscar = '',
    ?int $idCategoria = null,
    string $estado = ''
): array {
    $buscar = trim($buscar);
    if ($idEmpresa < 1 || mb_strlen($buscar, 'UTF-8') > 150
        || ($idCategoria !== null && $idCategoria < 1)
        || !in_array($estado, ['', 'habilitado', 'inhabilitado'], true)) {
        throw new InvalidArgumentException('Los filtros de artículos no son válidos.');
    }

    $sql = 'SELECT a.idArticulo, a.idCategoria, a.nombreArticulo, a.descripcion,
                   a.requiereVencimiento, a.habilitado, c.nombreCategoria,
                   c.tipoArticulo, c.habilitado AS categoriaHabilitada
            FROM vw_gestalo_articulos AS a
            INNER JOIN vw_gestalo_categorias AS c
              ON c.idEmpresa = a.idEmpresa AND c.idCategoria = a.idCategoria
            WHERE a.idEmpresa = ?';
    $parametros = [$idEmpresa];
    if ($buscar !== '') {
        $sql .= ' AND a.nombreArticulo LIKE ?';
        $parametros[] = '%' . $buscar . '%';
    }
    if ($idCategoria !== null) {
        $sql .= ' AND a.idCategoria = ?';
        $parametros[] = $idCategoria;
    }
    if ($estado !== '') {
        $sql .= ' AND a.habilitado = ?';
        $parametros[] = $estado === 'habilitado' ? 1 : 0;
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY a.nombreArticulo, a.idArticulo');
    $stmt->execute($parametros);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloBuscarArticulo(PDO $pdo, int $idEmpresa, int $idArticulo, bool $bloquear = false): ?array
{
    if ($idEmpresa < 1 || $idArticulo < 1) {
        throw new InvalidArgumentException('El artículo indicado no es válido.');
    }
    $sql = 'SELECT idArticulo, idCategoria, nombreArticulo, descripcion,
                   requiereVencimiento, habilitado
            FROM vw_gestalo_articulos
            WHERE idEmpresa = ? AND idArticulo = ?';
    if ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idEmpresa, $idArticulo]);
    $articulo = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($articulo === false) {
        return null;
    }
    $categoria = gestaloBuscarCategoria($pdo, $idEmpresa, (int) $articulo['idCategoria'], $bloquear);
    if ($categoria === null) {
        throw new RuntimeException('El artículo tiene una categoría inexistente. Contacta al administrador.');
    }
    return [
        'idArticulo' => (string) $articulo['idArticulo'],
        'idCategoria' => (string) $articulo['idCategoria'],
        'nombreArticulo' => (string) $articulo['nombreArticulo'],
        'descripcion' => (string) ($articulo['descripcion'] ?? ''),
        'requiereVencimiento' => (string) (int) $articulo['requiereVencimiento'],
        'habilitado' => (string) (int) $articulo['habilitado'],
        'nombreCategoria' => $categoria['nombreCategoria'],
        'tipoArticulo' => $categoria['tipoArticulo'],
        'categoriaHabilitada' => $categoria['habilitado'],
    ];
}

function gestaloCrearArticulo(
    PDO $pdo,
    int $idEmpresa,
    int $idCategoria,
    string $nombreArticulo,
    string $descripcion,
    string $requiereVencimiento
): int {
    $datos = gestaloValidarDatosArticulo(
        $idEmpresa,
        $idCategoria,
        $nombreArticulo,
        $descripcion,
        $requiereVencimiento
    );
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $categoria = gestaloBuscarCategoria($pdo, $idEmpresa, $idCategoria, true);
        if ($categoria === null || $categoria['habilitado'] !== '1') {
            throw new DomainException('Selecciona una categoría habilitada de esta empresa.');
        }
        gestaloComprobarNombreArticulo($pdo, $idEmpresa, $idCategoria, $datos['nombreArticulo']);
        $stmt = $pdo->prepare(
            'INSERT INTO vw_gestalo_articulos
             (idEmpresa, idCategoria, nombreArticulo, descripcion, requiereVencimiento)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $idEmpresa,
            $idCategoria,
            $datos['nombreArticulo'],
            $datos['descripcion'] === '' ? null : $datos['descripcion'],
            $datos['requiereVencimiento'],
        ]);
        $idArticulo = (int) $pdo->lastInsertId();
        if ($idArticulo < 1) {
            throw new RuntimeException('No se pudo obtener el identificador del artículo creado.');
        }
        $pdo->commit();
        return $idArticulo;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloActualizarArticulo(
    PDO $pdo,
    int $idEmpresa,
    int $idArticulo,
    int $idCategoria,
    string $nombreArticulo,
    string $descripcion,
    string $requiereVencimiento,
    array $confirmado
): bool {
    $datos = gestaloValidarDatosArticulo(
        $idEmpresa,
        $idCategoria,
        $nombreArticulo,
        $descripcion,
        $requiereVencimiento
    );
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarArticulo($pdo, $idEmpresa, $idArticulo, true);
        if ($actual === null || $actual !== $confirmado) {
            throw new DomainException('El artículo cambió o ya no está disponible. Revisa y solicita nuevamente la acción.');
        }
        $idCategoriaActual = (int) $actual['idCategoria'];
        $idCategoriaDestino = (int) $datos['idCategoria'];
        $categoriaDestino = gestaloBuscarCategoria($pdo, $idEmpresa, $idCategoriaDestino, true);
        if ($categoriaDestino === null
            || ($categoriaDestino['habilitado'] !== '1' && $idCategoriaDestino !== $idCategoriaActual)) {
            throw new DomainException('Selecciona una categoría habilitada de esta empresa o conserva la categoría actual.');
        }
        if ($idCategoriaDestino !== $idCategoriaActual || $datos['nombreArticulo'] !== $actual['nombreArticulo']) {
            gestaloComprobarNombreArticulo($pdo, $idEmpresa, $idCategoriaDestino, $datos['nombreArticulo'], $idArticulo);
        }
        $cambio = $actual['idCategoria'] !== $datos['idCategoria']
            || $actual['nombreArticulo'] !== $datos['nombreArticulo']
            || $actual['descripcion'] !== $datos['descripcion']
            || $actual['requiereVencimiento'] !== $datos['requiereVencimiento'];
        if ($cambio) {
            $stmt = $pdo->prepare(
                'UPDATE vw_gestalo_articulos
                 SET idCategoria = ?, nombreArticulo = ?, descripcion = ?, requiereVencimiento = ?
                 WHERE idEmpresa = ? AND idArticulo = ?'
            );
            $stmt->execute([
                $idCategoriaDestino,
                $datos['nombreArticulo'],
                $datos['descripcion'] === '' ? null : $datos['descripcion'],
                $datos['requiereVencimiento'],
                $idEmpresa,
                $idArticulo,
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

function gestaloCambiarHabilitadoArticulo(
    PDO $pdo,
    int $idEmpresa,
    int $idArticulo,
    bool $habilitado,
    array $confirmado
): bool {
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarArticulo($pdo, $idEmpresa, $idArticulo, true);
        if ($actual === null || $actual !== $confirmado) {
            throw new DomainException('El artículo cambió o ya no está disponible. Revisa y solicita nuevamente la acción.');
        }
        $estado = $habilitado ? '1' : '0';
        if ($actual['habilitado'] !== $estado) {
            $stmt = $pdo->prepare(
                'UPDATE vw_gestalo_articulos SET habilitado = ?
                 WHERE idEmpresa = ? AND idArticulo = ?'
            );
            $stmt->execute([$estado, $idEmpresa, $idArticulo]);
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

