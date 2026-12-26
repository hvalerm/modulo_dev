<?php
function gestaloValidarDatosArticulo(
    int $idEmpresa,
    int $idCategoria,
    string $nombreArticulo,
    string $descripcion,
    string $requiereVencimiento
): array {
    $nombreArticulo = trim($nombreArticulo);
    $descripcion = trim($descripcion);
    if ($idEmpresa < 1 || $idCategoria < 1 || $nombreArticulo === ''
        || mb_strlen($nombreArticulo, 'UTF-8') > 150
        || mb_strlen($descripcion, 'UTF-8') > 1000) {
        throw new InvalidArgumentException('Completa un nombre y una categoría válidos; la descripción admite hasta 1000 caracteres.');
    }
    if (!in_array($requiereVencimiento, ['0', '1'], true)) {
        throw new InvalidArgumentException('La opción de vencimiento no es válida.');
    }
    return [
        'idCategoria' => (string) $idCategoria,
        'nombreArticulo' => $nombreArticulo,
        'descripcion' => $descripcion,
        'requiereVencimiento' => $requiereVencimiento,
    ];
}

function gestaloListarArticulosSugeridos(PDO $pdo, int $idEmpresa): array
{
    if ($idEmpresa < 1) {
        throw new InvalidArgumentException('La empresa indicada no es válida.');
    }
    $categorias = gestaloCatalogoCategoriasSugeridas();
    $filas = [];
    $parametros = [];
    foreach (gestaloCatalogoArticulosSugeridos() as $claveCategoria => $articulos) {
        if (!isset($categorias[$claveCategoria])) {
            throw new RuntimeException('El catálogo de artículos sugeridos contiene una categoría desconocida.');
        }
        foreach ($articulos as $indice => $nombre) {
            $filas[] = $filas
                ? 'SELECT ?, ?, ?, ?, ?'
                : 'SELECT ? AS categoria, ? AS nombreCategoria, ? AS tipoArticulo, ? AS articulo, ? AS nombreArticulo';
            array_push(
                $parametros,
                $claveCategoria,
                $categorias[$claveCategoria]['nombreCategoria'],
                $categorias[$claveCategoria]['tipoArticulo'],
                str_pad((string) $indice, 2, '0', STR_PAD_LEFT),
                $nombre
            );
        }
    }
    $sql = 'SELECT s.categoria, s.articulo, s.nombreArticulo, c.idCategoria, c.nombreCategoria
            FROM (' . implode(' UNION ALL ', $filas) . ') AS s
            INNER JOIN vw_gestalo_categorias AS c
              ON c.idEmpresa = ? AND c.nombreCategoria = s.nombreCategoria
             AND c.tipoArticulo = s.tipoArticulo AND c.habilitado = 1
            WHERE NOT EXISTS (
                SELECT 1 FROM vw_gestalo_articulos AS a
                WHERE a.idEmpresa = c.idEmpresa AND a.idCategoria = c.idCategoria
                  AND a.nombreArticulo = s.nombreArticulo
            )
            ORDER BY s.categoria, s.articulo';
    $parametros[] = $idEmpresa;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    $faltantes = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
        $clave = $fila['categoria'] . ':' . $fila['articulo'] . ':' . (int) $fila['idCategoria'];
        $faltantes[$clave] = [
            'idCategoria' => (int) $fila['idCategoria'],
            'nombreCategoria' => (string) $fila['nombreCategoria'],
            'nombreArticulo' => (string) $fila['nombreArticulo'],
        ];
    }
    return $faltantes;
}

function gestaloPrepararArticulosSugeridos(PDO $pdo, int $idEmpresa, mixed $seleccion): array
{
    $maximo = array_sum(array_map('count', gestaloCatalogoArticulosSugeridos()));
    if (!is_array($seleccion) || !array_is_list($seleccion) || !$seleccion || count($seleccion) > $maximo) {
        throw new InvalidArgumentException('Selecciona al menos un artículo sugerido.');
    }
    $solicitados = [];
    foreach ($seleccion as $clave) {
        if (!is_string($clave) || !preg_match('/\A[a-z_]+:[0-9]{2}:[1-9][0-9]*\z/', $clave)
            || isset($solicitados[$clave])) {
            throw new InvalidArgumentException('La selección de artículos sugeridos no es válida.');
        }
        $solicitados[$clave] = true;
    }
    $faltantes = gestaloListarArticulosSugeridos($pdo, $idEmpresa);
    foreach ($solicitados as $clave => $_) {
        if (!isset($faltantes[$clave])) {
            throw new DomainException('Un artículo seleccionado ya existe o su categoría cambió. Actualiza el listado e inténtalo nuevamente.');
        }
    }
    $articulos = array_intersect_key($faltantes, $solicitados);
    return ['claves' => array_keys($articulos), 'articulos' => $articulos];
}

function gestaloCrearArticulosSugeridos(PDO $pdo, int $idEmpresa, array $seleccion, array $confirmados): int
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $preparados = gestaloPrepararArticulosSugeridos($pdo, $idEmpresa, $seleccion);
        if ($preparados['articulos'] !== $confirmados) {
            throw new DomainException('Los artículos o sus categorías cambiaron. Revisa y solicita nuevamente la acción.');
        }
        $stmt = $pdo->prepare(
            'INSERT INTO vw_gestalo_articulos
             (idEmpresa, idCategoria, nombreArticulo, descripcion, requiereVencimiento)
             VALUES (?, ?, ?, NULL, 0)'
        );
        foreach ($preparados['articulos'] as $articulo) {
            $stmt->execute([$idEmpresa, $articulo['idCategoria'], $articulo['nombreArticulo']]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('No se pudo crear uno de los artículos sugeridos.');
            }
        }
        $pdo->commit();
        return count($preparados['articulos']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

