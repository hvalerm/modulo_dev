<?php
require_once __DIR__ . '/consultas.php';
require_once __DIR__ . '/monedas.php';
require_once __DIR__ . '/articulos_sugeridos.php';

function gestaloEtiquetaTipoArticulo(string $tipo): string
{
    return match ($tipo) {
        'consumible' => 'Consumible',
        'duradero' => 'Duradero',
        default => throw new InvalidArgumentException('El tipo de artículo no es válido.'),
    };
}

function gestaloValidarDatosCategoria(int $idEmpresa, string $nombreCategoria, string $tipoArticulo): array
{
    $nombreCategoria = trim($nombreCategoria);
    if ($idEmpresa < 1 || $nombreCategoria === '' || mb_strlen($nombreCategoria, 'UTF-8') > 100) {
        throw new InvalidArgumentException('Ingresa un nombre de categoría de hasta 100 caracteres.');
    }
    if (!in_array($tipoArticulo, ['consumible', 'duradero'], true)) {
        throw new InvalidArgumentException('Selecciona si la categoría corresponde a consumibles o duraderos.');
    }
    return ['nombreCategoria' => $nombreCategoria, 'tipoArticulo' => $tipoArticulo];
}

function gestaloCatalogoCategoriasSugeridas(): array
{
    return [
        'limpieza' => [
            'nombreCategoria' => 'Productos de limpieza',
            'tipoArticulo' => 'consumible',
            'descripcion' => 'Productos consumibles para limpiar el alojamiento.',
        ],
        'higiene' => [
            'nombreCategoria' => 'Higiene personal',
            'tipoArticulo' => 'consumible',
            'descripcion' => 'Productos de aseo personal para huéspedes y personal.',
        ],
        'alimentos' => [
            'nombreCategoria' => 'Alimentos y bebidas',
            'tipoArticulo' => 'consumible',
            'descripcion' => 'Comidas, bebidas y sus ingredientes.',
        ],
        'desechables_cocina' => [
            'nombreCategoria' => 'Desechables de cocina',
            'tipoArticulo' => 'consumible',
            'descripcion' => 'Artículos desechables para alimentos y cocina.',
        ],
        'papeleria' => [
            'nombreCategoria' => 'Papelería',
            'tipoArticulo' => 'consumible',
            'descripcion' => 'Material de escritura y organización en papel.',
        ],
        'mobiliario' => [
            'nombreCategoria' => 'Muebles',
            'tipoArticulo' => 'duradero',
            'descripcion' => 'Camas, mesas, sillas y otros muebles reutilizables.',
        ],
        'electrodomesticos' => [
            'nombreCategoria' => 'Electrodomésticos y aparatos de uso diario',
            'tipoArticulo' => 'duradero',
            'descripcion' => 'Aparatos de uso cotidiano, excepto herramientas de mantenimiento.',
        ],
        'herramientas' => [
            'nombreCategoria' => 'Herramientas de mantenimiento',
            'tipoArticulo' => 'duradero',
            'descripcion' => 'Herramientas reutilizables para mantenimiento.',
        ],
        'textiles' => [
            'nombreCategoria' => 'Textiles del hogar',
            'tipoArticulo' => 'duradero',
            'descripcion' => 'Ropa de cama, baño, cocina y cortinas.',
        ],
        'utensilios_cocina' => [
            'nombreCategoria' => 'Utensilios de cocina y vajilla',
            'tipoArticulo' => 'duradero',
            'descripcion' => 'Utensilios reutilizables para preparar y servir alimentos.',
        ],
        'utensilios_limpieza' => [
            'nombreCategoria' => 'Utensilios de limpieza',
            'tipoArticulo' => 'duradero',
            'descripcion' => 'Utensilios reutilizables para limpiar el alojamiento.',
        ],
    ];
}

function gestaloListarCategoriasSugeridas(PDO $pdo, int $idEmpresa): array
{
    if ($idEmpresa < 1) {
        throw new InvalidArgumentException('La empresa indicada no es válida.');
    }
    $bloqueo = $pdo->inTransaction() && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
        ? ' FOR UPDATE'
        : '';
    $stmt = $pdo->prepare(
        'SELECT idCategoria
         FROM vw_gestalo_categorias
         WHERE idEmpresa = ? AND nombreCategoria = ?
         LIMIT 1' . $bloqueo
    );
    $faltantes = [];
    foreach (gestaloCatalogoCategoriasSugeridas() as $clave => $categoria) {
        $stmt->execute([$idEmpresa, $categoria['nombreCategoria']]);
        if ($stmt->fetchColumn() === false) {
            $faltantes[$clave] = $categoria;
        }
    }
    return $faltantes;
}

function gestaloPrepararCategoriasSugeridas(PDO $pdo, int $idEmpresa, mixed $seleccion): array
{
    $catalogo = gestaloCatalogoCategoriasSugeridas();
    if (!is_array($seleccion) || !array_is_list($seleccion) || !$seleccion
        || count($seleccion) > count($catalogo)) {
        throw new InvalidArgumentException('Selecciona al menos una categoría sugerida.');
    }
    $solicitadas = [];
    foreach ($seleccion as $clave) {
        if (!is_string($clave) || !array_key_exists($clave, $catalogo)) {
            throw new InvalidArgumentException('La selección de categorías sugeridas no es válida.');
        }
        if (isset($solicitadas[$clave])) {
            throw new InvalidArgumentException('No repitas una categoría sugerida.');
        }
        $solicitadas[$clave] = true;
    }
    $faltantes = gestaloListarCategoriasSugeridas($pdo, $idEmpresa);
    foreach (array_keys($solicitadas) as $clave) {
        if (!array_key_exists($clave, $faltantes)) {
            throw new DomainException('Una categoría seleccionada ya existe. Actualiza el listado e inténtalo nuevamente.');
        }
    }
    $claves = array_values(array_filter(
        array_keys($faltantes),
        static fn(string $clave): bool => isset($solicitadas[$clave])
    ));
    return [
        'claves' => $claves,
        'categorias' => array_intersect_key($faltantes, array_fill_keys($claves, true)),
    ];
}

function gestaloCrearCategoriasSugeridas(PDO $pdo, int $idEmpresa, array $seleccion): int
{
    if ($idEmpresa < 1) {
        throw new InvalidArgumentException('La empresa indicada no es válida.');
    }
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $preparadas = gestaloPrepararCategoriasSugeridas($pdo, $idEmpresa, $seleccion);
        $stmt = $pdo->prepare(
            'INSERT INTO vw_gestalo_categorias (idEmpresa, nombreCategoria, tipoArticulo)
             VALUES (?, ?, ?)'
        );
        foreach ($preparadas['categorias'] as $categoria) {
            $stmt->execute([
                $idEmpresa,
                $categoria['nombreCategoria'],
                $categoria['tipoArticulo'],
            ]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('No se pudo crear una de las categorías sugeridas.');
            }
        }
        $pdo->commit();
        return count($preparadas['categorias']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e instanceof PDOException && gestaloCategoriaDuplicada($e)) {
            throw new DomainException('Una categoría sugerida ya existe. Actualiza el listado e inténtalo nuevamente.', 0, $e);
        }
        throw $e;
    }
}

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

function gestaloEtiquetaEstadoUnidadInventario(string $estado): string
{
    return match ($estado) {
        'en_almacen' => 'En almacén',
        'en_inmueble' => 'En inmueble',
        'en_mantenimiento' => 'En mantenimiento',
        'consumida' => 'Consumida',
        'retirada' => 'Retirada',
        'perdida' => 'Pérdida',
        default => throw new InvalidArgumentException('El estado de la unidad no es válido.'),
    };
}

function gestaloValidarFiltrosSituacionInventario(
    int $idEmpresa,
    string $buscar,
    ?int $idCategoria,
    string $ubicacion,
    string $estado
): array {
    $buscar = trim($buscar);
    if ($idEmpresa < 1 || mb_strlen($buscar, 'UTF-8') > 255
        || ($idCategoria !== null && $idCategoria < 1)
        || !in_array($ubicacion, ['', 'almacen', 'inmueble', 'sin_ubicacion'], true)
        || !in_array($estado, ['', 'en_almacen', 'en_inmueble', 'en_mantenimiento', 'consumida', 'retirada', 'perdida'], true)) {
        throw new InvalidArgumentException('Los filtros de situación del inventario no son válidos.');
    }
    return [
        'buscar' => $buscar,
        'idCategoria' => $idCategoria,
        'ubicacion' => $ubicacion,
        'estado' => $estado,
    ];
}

function gestaloListarSituacionInventario(
    PDO $pdo,
    int $idEmpresa,
    string $buscar = '',
    ?int $idCategoria = null,
    string $ubicacion = '',
    string $estado = ''
): array {
    $filtros = gestaloValidarFiltrosSituacionInventario($idEmpresa, $buscar, $idCategoria, $ubicacion, $estado);
    $sql = 'SELECT idArticulo, nombreArticulo, idCategoria, nombreCategoria, tipoArticulo,
                   articuloHabilitado, categoriaHabilitada, requiereVencimiento,
                   estado, tipoUbicacion, idUbicacion, etiquetaUbicacion, idAlmacen, nombreAlmacen, almacenHabilitado,
                   idInmueble, nombreInmueble, inmuebleHabilitado, inmuebleEliminado,
                   fechaVencimiento, cantidad
            FROM vw_gestalo_situacion_inventario
            WHERE idEmpresa = ?';
    $parametros = [$idEmpresa];
    if ($filtros['buscar'] !== '') {
        $sql .= ' AND (nombreArticulo LIKE ? OR nombreCategoria LIKE ?
                  OR COALESCE(nombreAlmacen, \'\') LIKE ?
                  OR COALESCE(nombreInmueble, \'\') LIKE ?)';
        for ($i = 0; $i < 4; $i++) {
            $parametros[] = '%' . $filtros['buscar'] . '%';
        }
    }
    if ($filtros['idCategoria'] !== null) {
        $sql .= ' AND idCategoria = ?';
        $parametros[] = $filtros['idCategoria'];
    }
    if ($filtros['ubicacion'] === 'almacen') {
        $sql .= ' AND idAlmacen IS NOT NULL';
    } elseif ($filtros['ubicacion'] === 'inmueble') {
        $sql .= ' AND idInmueble IS NOT NULL';
    } elseif ($filtros['ubicacion'] === 'sin_ubicacion') {
        $sql .= ' AND idAlmacen IS NULL AND idInmueble IS NULL';
    }
    if ($filtros['estado'] !== '') {
        $sql .= ' AND estado = ?';
        $parametros[] = $filtros['estado'];
    }
    $stmt = $pdo->prepare(
        $sql . ' ORDER BY nombreArticulo, idArticulo, fechaVencimiento, estado,
                  nombreAlmacen, nombreInmueble'
    );
    $stmt->execute($parametros);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloMensajeErrorInterfazHistorial(PDOException $error): string
{
    $codigoMysql = isset($error->errorInfo[1]) ? (int) $error->errorInfo[1] : 0;
    if ($codigoMysql === 1054) {
        return 'No se pudo completar la consulta del historial. Revisa el registro de errores y confirma que las interfaces requeridas están desplegadas.';
    }
    if ($codigoMysql === 1356) {
        return 'Una vista requerida para el historial no es válida o su DEFINER no tiene los permisos necesarios.';
    }
    if ($codigoMysql === 1146) {
        return 'Falta una tabla o vista requerida para el historial.';
    }
    if (in_array($codigoMysql, [1142, 1143], true)) {
        return 'La cuenta de GESTALO no tiene los permisos necesarios para cargar el historial.';
    }
    return 'No se pudo cargar el historial del inventario. Inténtalo más tarde.';
}

function gestaloValidarFiltrosHistorialInventario(int $idEmpresa, array $entrada): array
{
    $buscar = $entrada['buscar'] ?? '';
    $tipoMovimiento = $entrada['tipoMovimiento'] ?? '';
    $desde = $entrada['desde'] ?? '';
    $hasta = $entrada['hasta'] ?? '';
    $idUnidadEntrada = $entrada['idUnidad'] ?? '';
    $paginaEntrada = $entrada['pagina'] ?? '1';
    $tipos = [
        '', 'recepcion', 'traslado', 'asignacion_inmueble', 'devolucion_proveedor',
        'inicio_mantenimiento', 'fin_mantenimiento', 'consumo', 'baja', 'perdida', 'ajuste',
    ];
    $fechaValida = static function (string $fecha): bool {
        if ($fecha === '') {
            return true;
        }
        if (!preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $fecha)) {
            return false;
        }
        [$anio, $mes, $dia] = array_map('intval', explode('-', $fecha));
        if ($anio < 1000 || $anio > 9998 || !checkdate($mes, $dia, $anio)) {
            return false;
        }
        $valor = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha, new DateTimeZone('UTC'));
        $errores = DateTimeImmutable::getLastErrors();
        return $valor !== false && $valor->format('Y-m-d') === $fecha
            && ($errores === false || ($errores['warning_count'] === 0 && $errores['error_count'] === 0));
    };
    if ($idEmpresa < 1 || !is_string($buscar) || mb_strlen(trim($buscar), 'UTF-8') > 100
        || !is_string($tipoMovimiento) || !in_array($tipoMovimiento, $tipos, true)
        || !is_string($desde) || !$fechaValida($desde)
        || !is_string($hasta) || !$fechaValida($hasta)
        || ($desde !== '' && $hasta !== '' && $hasta < $desde)
        || !is_string($idUnidadEntrada)
        || ($idUnidadEntrada !== '' && filter_var(
            $idUnidadEntrada,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        ) === false)
        || !is_string($paginaEntrada)
        || filter_var($paginaEntrada, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
        throw new InvalidArgumentException('Los filtros del historial de inventario no son válidos.');
    }
    return [
        'buscar' => trim($buscar),
        'tipoMovimiento' => $tipoMovimiento,
        'desde' => $desde,
        'hasta' => $hasta,
        'idUnidad' => $idUnidadEntrada,
        'pagina' => (int) $paginaEntrada,
    ];
}

function gestaloListarHistorialInventario(PDO $pdo, int $idEmpresa, array $entrada = []): array
{
    $filtros = gestaloValidarFiltrosHistorialInventario($idEmpresa, $entrada);
    $where = ' WHERE m.idEmpresa = ?';
    $parametros = [$idEmpresa];
    if ($filtros['buscar'] !== '') {
        $where .= ' AND (a.nombreArticulo LIKE ? OR COALESCE(m.motivo, \'\') LIKE ?
            OR COALESCE(almacenOrigen.nombreAlmacen, \'\') LIKE ?
            OR COALESCE(almacenDestino.nombreAlmacen, \'\') LIKE ?
            OR COALESCE(inmuebleOrigen.nombreInmueble, \'\') LIKE ?
            OR COALESCE(inmuebleDestino.nombreInmueble, \'\') LIKE ?
            OR CAST(m.idMovimiento AS CHAR) LIKE ?
            OR CAST(m.idUnidad AS CHAR) LIKE ?
            OR CAST(s.idSolicitud AS CHAR) LIKE ?
            OR CAST(compra.idCompra AS CHAR) LIKE ?)';
        for ($i = 0; $i < 10; $i++) {
            $parametros[] = '%' . $filtros['buscar'] . '%';
        }
    }
    if ($filtros['tipoMovimiento'] !== '') {
        $where .= ' AND m.tipoMovimiento = ?';
        $parametros[] = $filtros['tipoMovimiento'];
    }
    if ($filtros['idUnidad'] !== '') {
        $where .= ' AND m.idUnidad = ?';
        $parametros[] = (int) $filtros['idUnidad'];
    }
    if ($filtros['desde'] !== '') {
        $where .= ' AND m.fechaMovimiento >= ?';
        $parametros[] = $filtros['desde'] . ' 00:00:00';
    }
    if ($filtros['hasta'] !== '') {
        $hastaExclusivo = (new DateTimeImmutable($filtros['hasta'], new DateTimeZone('UTC')))
            ->modify('+1 day')->format('Y-m-d 00:00:00');
        $where .= ' AND m.fechaMovimiento < ?';
        $parametros[] = $hastaExclusivo;
    }
    $joins = ' FROM vw_gestalo_movimientos_inventario AS m
        INNER JOIN vw_gestalo_unidades_inventario AS u
          ON u.idEmpresa = m.idEmpresa AND u.idUnidad = m.idUnidad
        INNER JOIN vw_gestalo_articulos AS a
          ON a.idEmpresa = u.idEmpresa AND a.idArticulo = u.idArticulo
        LEFT JOIN vw_gestalo_almacenes AS almacenOrigen
          ON almacenOrigen.idEmpresa = m.idEmpresa AND almacenOrigen.idAlmacen = m.idAlmacenOrigen
        LEFT JOIN vw_gestalo_almacenes AS almacenDestino
          ON almacenDestino.idEmpresa = m.idEmpresa AND almacenDestino.idAlmacen = m.idAlmacenDestino
        LEFT JOIN vw_gestalo_inmuebles AS inmuebleOrigen
          ON inmuebleOrigen.idEmpresa = m.idEmpresa
         AND inmuebleOrigen.idInmueble = COALESCE(m.idInmuebleOrigen, almacenOrigen.idInmueble)
        LEFT JOIN vw_gestalo_inmuebles AS inmuebleDestino
          ON inmuebleDestino.idEmpresa = m.idEmpresa
         AND inmuebleDestino.idInmueble = COALESCE(m.idInmuebleDestino, almacenDestino.idInmueble)
        LEFT JOIN vw_gestalo_solicitudes_inventario_detalle AS detalleSolicitud
          ON detalleSolicitud.idEmpresa = m.idEmpresa
         AND detalleSolicitud.idDetalleSolicitud = m.idDetalleSolicitud
        LEFT JOIN vw_gestalo_solicitudes_inventario AS s
          ON s.idEmpresa = detalleSolicitud.idEmpresa AND s.idSolicitud = detalleSolicitud.idSolicitud
        LEFT JOIN vw_gestalo_personal AS personalSolicitante
          ON personalSolicitante.idEmpresa = s.idEmpresa
         AND personalSolicitante.correo = s.correoSolicitante
        LEFT JOIN vw_gestalo_cuentas AS cuentaSolicitante
          ON cuentaSolicitante.idEmpresa = s.idEmpresa
         AND cuentaSolicitante.idCuenta = s.idCuentaSolicitante
        LEFT JOIN vw_gestalo_cuentas AS cuentaConfirmadora
          ON cuentaConfirmadora.idEmpresa = m.idEmpresa
         AND cuentaConfirmadora.idCuenta = m.idCuentaConfirmadora
        LEFT JOIN vw_gestalo_compras_detalle AS detalleCompra
          ON detalleCompra.idEmpresa = m.idEmpresa AND detalleCompra.idDetalleCompra = m.idDetalleCompra
        LEFT JOIN vw_gestalo_compras AS compra
          ON compra.idEmpresa = detalleCompra.idEmpresa AND compra.idCompra = detalleCompra.idCompra'
        . $where;
    $stmt = $pdo->prepare('SELECT COUNT(*)' . $joins);
    $stmt->execute($parametros);
    $total = (int) $stmt->fetchColumn();
    $porPagina = 50;
    $paginas = max(1, (int) ceil($total / $porPagina));
    $pagina = min($filtros['pagina'], $paginas);
    $offset = ($pagina - 1) * $porPagina;
    $stmt = $pdo->prepare(
        'SELECT m.idMovimiento, m.idUnidad, u.idArticulo, a.nombreArticulo,
                m.idDetalleSolicitud, s.idSolicitud, m.idDetalleCompra, compra.idCompra,
                s.idCuentaSolicitante, s.correoSolicitante,
                personalSolicitante.nombres AS nombresSolicitante,
                personalSolicitante.apellidos AS apellidosSolicitante,
                cuentaSolicitante.nombreCuenta AS nombreCuentaSolicitante,
                cuentaSolicitante.correoCuenta AS correoCuentaSolicitante,
                m.idCuentaConfirmadora, cuentaConfirmadora.nombreCuenta AS nombreCuentaConfirmadora,
                cuentaConfirmadora.correoCuenta AS correoCuentaConfirmadora,
                m.fechaConfirmacion, m.tipoMovimiento,
                m.estadoAnterior, m.estadoNuevo, m.idAlmacenOrigen,
                almacenOrigen.nombreAlmacen AS nombreAlmacenOrigen, almacenOrigen.idInmueble AS idInmuebleAlmacenOrigen,
                m.idInmuebleOrigen, inmuebleOrigen.nombreInmueble AS nombreInmuebleOrigen,
                m.idAlmacenDestino, almacenDestino.nombreAlmacen AS nombreAlmacenDestino, almacenDestino.idInmueble AS idInmuebleAlmacenDestino,
                m.idInmuebleDestino, inmuebleDestino.nombreInmueble AS nombreInmuebleDestino,
                m.fechaMovimiento, m.motivo'
        . $joins
        . ' ORDER BY m.fechaMovimiento DESC, m.idMovimiento DESC LIMIT ? OFFSET ?'
    );
    $stmt->execute([...$parametros, $porPagina, $offset]);
    $filtros['pagina'] = $pagina;
    return [
        'movimientos' => $stmt->fetchAll(PDO::FETCH_ASSOC),
        'pagina' => $pagina,
        'paginas' => $paginas,
        'total' => $total,
        'porPagina' => $porPagina,
        'filtros' => $filtros,
    ];
}

const GESTALO_MAX_UNIDADES_MOVIMIENTO = 100;

function gestaloValidarFormularioMovimiento(array $entrada): array
{
    $tipo = $entrada['tipoMovimiento'] ?? null;
    $tipos = [
        'recepcion',
        'traslado',
        'asignacion_inmueble',
        'inicio_mantenimiento',
        'fin_mantenimiento',
        'consumo',
        'baja',
        'devolucion_proveedor',
        'perdida',
    ];
    if (!is_string($tipo) || !in_array($tipo, $tipos, true)) {
        throw new InvalidArgumentException('Selecciona un tipo de movimiento válido.');
    }

    $motivo = $entrada['motivo'] ?? '';
    if (!is_string($motivo) || mb_strlen(trim($motivo), 'UTF-8') > 500) {
        throw new InvalidArgumentException('El motivo debe tener como máximo 500 caracteres.');
    }
    $datos = ['tipoMovimiento' => $tipo, 'motivo' => trim($motivo)];

    if ($tipo === 'recepcion') {
        $idDetalle = filter_var(
            $entrada['idDetalleCompra'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        $cantidad = filter_var(
            $entrada['cantidad'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => GESTALO_MAX_UNIDADES_MOVIMIENTO]]
        );
        if ($idDetalle === false || $cantidad === false) {
            throw new InvalidArgumentException(
                'Selecciona una línea de compra y una cantidad entre 1 y '
                . GESTALO_MAX_UNIDADES_MOVIMIENTO . ' unidades.'
            );
        }
        return $datos + [
            'idDetalleCompra' => (string) $idDetalle,
            'cantidad' => (string) $cantidad,
        ];
    }

    $idArticulo = filter_var(
        $entrada['idArticulo'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    $idsEntrada = $entrada['idUnidades'] ?? null;
    if ($idArticulo === false || !is_array($idsEntrada)
        || count($idsEntrada) < 1 || count($idsEntrada) > GESTALO_MAX_UNIDADES_MOVIMIENTO
        || array_keys($idsEntrada) !== range(0, count($idsEntrada) - 1)) {
        throw new InvalidArgumentException(
            'Selecciona un artículo y entre 1 y ' . GESTALO_MAX_UNIDADES_MOVIMIENTO . ' unidades.'
        );
    }
    $ids = [];
    foreach ($idsEntrada as $idEntrada) {
        $idUnidad = filter_var($idEntrada, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($idUnidad === false) {
            throw new InvalidArgumentException('La selección de unidades no es válida.');
        }
        $ids[] = (string) $idUnidad;
    }
    if (count(array_unique($ids)) !== count($ids)) {
        throw new InvalidArgumentException('No repitas una unidad en el mismo movimiento.');
    }
    $datos['idArticulo'] = (string) $idArticulo;
    $datos['idUnidades'] = $ids;

    if (in_array($tipo, ['traslado', 'asignacion_inmueble'], true)) {
        $destino = $entrada['destino'] ?? null;
        if (!is_string($destino)
            || !preg_match('/\A(almacen|inmueble):([1-9][0-9]*)\z/', $destino, $coincidencias)
            || filter_var($coincidencias[2], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            throw new InvalidArgumentException('Selecciona una ubicación de destino válida.');
        }
        if ($tipo === 'asignacion_inmueble' && $coincidencias[1] !== 'inmueble') {
            throw new InvalidArgumentException('La asignación requiere un inmueble de destino.');
        }
        $datos['destino'] = $coincidencias[1] . ':' . (int) $coincidencias[2];
    }
    return $datos;
}

function gestaloEtiquetaTipoMovimientoInventario(string $tipo): string
{
    return match ($tipo) {
        'recepcion' => 'Recepción de compra',
        'traslado' => 'Traslado',
        'asignacion_inmueble' => 'Asignación a inmueble',
        'devolucion_proveedor' => 'Devolución al proveedor',
        'inicio_mantenimiento' => 'Inicio de mantenimiento',
        'fin_mantenimiento' => 'Fin de mantenimiento',
        'consumo' => 'Consumo',
        'ajuste' => 'Ajuste de inventario',
        'baja' => 'Baja o retiro',
        'perdida' => 'Pérdida',
        default => throw new InvalidArgumentException('El tipo de movimiento no es válido.'),
    };
}

function gestaloTiposOperacionDisponiblesPorTipoArticulo(string $tipoArticulo): array
{
    $comunes = ['traslado', 'asignacion_inmueble', 'baja', 'perdida'];
    return match ($tipoArticulo) {
        'consumible' => [...$comunes, 'consumo'],
        'duradero' => [...$comunes, 'inicio_mantenimiento', 'fin_mantenimiento'],
        default => throw new InvalidArgumentException('El tipo de artículo no es válido.'),
    };
}

function gestaloUnidadAdmiteMovimiento(array $unidad, string $tipo): bool
{
    $estado = (string) ($unidad['estado'] ?? '');
    $tipoArticulo = (string) ($unidad['tipoArticulo'] ?? '');
    return match ($tipo) {
        'traslado' => in_array($estado, ['en_almacen', 'en_inmueble'], true),
        'asignacion_inmueble' => $estado === 'en_almacen',
        'inicio_mantenimiento' => $tipoArticulo === 'duradero'
            && in_array($estado, ['en_almacen', 'en_inmueble'], true),
        'fin_mantenimiento' => $tipoArticulo === 'duradero' && $estado === 'en_mantenimiento',
        'consumo' => $tipoArticulo === 'consumible'
            && in_array($estado, ['en_almacen', 'en_inmueble'], true),
        'baja', 'perdida' => in_array($estado, ['en_almacen', 'en_inmueble', 'en_mantenimiento'], true),
        'devolucion_proveedor' => $estado === 'en_almacen',
        default => false,
    };
}

function gestaloConstruirTransicionUnidadInventario(
    string $tipo,
    array $unidad,
    ?array $destino = null
): array {
    if (!gestaloUnidadAdmiteMovimiento($unidad, $tipo)) {
        throw new DomainException('Una o más unidades ya no admiten este tipo de movimiento.');
    }
    $estadoAnterior = (string) $unidad['estado'];
    $idAlmacenOrigen = $unidad['idAlmacen'] === null ? null : (int) $unidad['idAlmacen'];
    $idInmuebleOrigen = $unidad['idInmueble'] === null ? null : (int) $unidad['idInmueble'];
    $estadoNuevo = $estadoAnterior;
    $idAlmacenDestino = $idAlmacenOrigen;
    $idInmuebleDestino = $idInmuebleOrigen;

    if (in_array($tipo, ['traslado', 'asignacion_inmueble'], true)) {
        if ($destino === null || !in_array($destino['tipo'] ?? null, ['almacen', 'inmueble'], true)
            || (int) ($destino['id'] ?? 0) < 1) {
            throw new InvalidArgumentException('La ubicación de destino no es válida.');
        }
        $inmuebleOrigen = $idInmuebleOrigen
            ?? (isset($unidad['idInmuebleAlmacen']) ? (int) $unidad['idInmuebleAlmacen'] : null);
        if ($destino['tipo'] === 'inmueble' && $inmuebleOrigen === (int) $destino['id']) {
            throw new DomainException('El destino ya es la ubicación actual de una o más unidades.');
        }
        if ($tipo === 'asignacion_inmueble' && ($destino['tipo'] !== 'inmueble' || $estadoAnterior !== 'en_almacen')) {
            throw new DomainException('Solo se puede asignar a un inmueble una unidad que esté en un almacén.');
        }
        if ($destino['tipo'] === 'almacen') {
            if ($idAlmacenOrigen === (int) $destino['id'] && $idInmuebleOrigen === null) {
                throw new DomainException('El destino ya es la ubicación actual de una o más unidades.');
            }
            $estadoNuevo = 'en_almacen';
            $idAlmacenDestino = (int) $destino['id'];
            $idInmuebleDestino = null;
        } else {
            if ($idInmuebleOrigen === (int) $destino['id'] && $idAlmacenOrigen === null) {
                throw new DomainException('El destino ya es la ubicación actual de una o más unidades.');
            }
            $estadoNuevo = 'en_inmueble';
            $idAlmacenDestino = null;
            $idInmuebleDestino = (int) $destino['id'];
        }
    } elseif ($tipo === 'inicio_mantenimiento') {
        $estadoNuevo = 'en_mantenimiento';
    } elseif ($tipo === 'fin_mantenimiento') {
        $estadoNuevo = $idAlmacenOrigen === null ? 'en_inmueble' : 'en_almacen';
    } elseif ($tipo === 'consumo') {
        $estadoNuevo = 'consumida';
        $idAlmacenDestino = null;
        $idInmuebleDestino = null;
    } elseif (in_array($tipo, ['baja', 'devolucion_proveedor'], true)) {
        $estadoNuevo = 'retirada';
        $idAlmacenDestino = null;
        $idInmuebleDestino = null;
    } elseif ($tipo === 'perdida') {
        $estadoNuevo = 'perdida';
        $idAlmacenDestino = null;
        $idInmuebleDestino = null;
    } else {
        throw new InvalidArgumentException('El tipo de movimiento no es válido.');
    }

    return [
        'estadoAnterior' => $estadoAnterior,
        'estadoNuevo' => $estadoNuevo,
        'idAlmacenOrigen' => $idAlmacenOrigen,
        'idInmuebleOrigen' => $idInmuebleOrigen,
        'idAlmacenDestino' => $idAlmacenDestino,
        'idInmuebleDestino' => $idInmuebleDestino,
    ];
}

function gestaloListarArticulosConUnidades(PDO $pdo, int $idEmpresa, ?int $idCategoria = null): array
{
    if ($idEmpresa < 1 || ($idCategoria !== null && $idCategoria < 1)) {
        throw new InvalidArgumentException('La empresa o categoría indicada no es válida.');
    }
    $sql = 'SELECT a.idArticulo, a.idCategoria, a.nombreArticulo, a.habilitado, c.tipoArticulo,
                COUNT(u.idUnidad) AS cantidadUnidades
         FROM vw_gestalo_articulos AS a
         INNER JOIN vw_gestalo_categorias AS c
           ON c.idEmpresa = a.idEmpresa AND c.idCategoria = a.idCategoria
         INNER JOIN vw_gestalo_unidades_inventario AS u
           ON u.idEmpresa = a.idEmpresa AND u.idArticulo = a.idArticulo
         WHERE a.idEmpresa = ?';
    $parametros = [$idEmpresa];
    if ($idCategoria !== null) {
        $sql .= ' AND a.idCategoria = ?';
        $parametros[] = $idCategoria;
    }
    $stmt = $pdo->prepare($sql . '
         GROUP BY a.idArticulo, a.idCategoria, a.nombreArticulo, a.habilitado, c.tipoArticulo
         ORDER BY a.nombreArticulo, a.idArticulo');
    $stmt->execute($parametros);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloObtenerUnidadesArticulo(PDO $pdo, int $idEmpresa, int $idArticulo): array
{
    $stmt = $pdo->prepare(
        'SELECT u.idUnidad, u.idArticulo, u.idDetalleCompra, u.estado,
                u.idAlmacen, u.idInmueble, u.fechaRegistro, a.nombreArticulo,
                a.requiereVencimiento, c.tipoArticulo, al.nombreAlmacen, al.idInmueble AS idInmuebleAlmacen,
                i.nombreInmueble, cd.fechaVencimiento, p.fechaCompra
         FROM vw_gestalo_unidades_inventario AS u
         INNER JOIN vw_gestalo_articulos AS a
           ON a.idEmpresa = u.idEmpresa AND a.idArticulo = u.idArticulo
         INNER JOIN vw_gestalo_categorias AS c
           ON c.idEmpresa = a.idEmpresa AND c.idCategoria = a.idCategoria
         LEFT JOIN vw_gestalo_almacenes AS al
           ON al.idEmpresa = u.idEmpresa AND al.idAlmacen = u.idAlmacen
         LEFT JOIN vw_gestalo_inmuebles AS i
           ON i.idEmpresa = u.idEmpresa AND i.idInmueble = COALESCE(u.idInmueble, al.idInmueble)
         LEFT JOIN vw_gestalo_compras_detalle AS cd
           ON cd.idEmpresa = u.idEmpresa AND cd.idDetalleCompra = u.idDetalleCompra
         LEFT JOIN vw_gestalo_compras AS p
           ON p.idEmpresa = cd.idEmpresa AND p.idCompra = cd.idCompra
         WHERE u.idEmpresa = ? AND u.idArticulo = ?
         ORDER BY u.fechaRegistro, u.idUnidad'
    );
    $stmt->execute([$idEmpresa, $idArticulo]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloListarUnidadesParaMovimiento(
    PDO $pdo,
    int $idEmpresa,
    int $idArticulo,
    string $tipo
): array {
    if ($idEmpresa < 1 || $idArticulo < 1 || !in_array($tipo, [
        'traslado', 'asignacion_inmueble', 'inicio_mantenimiento', 'fin_mantenimiento',
        'consumo', 'baja', 'perdida',
    ], true)) {
        throw new InvalidArgumentException('Los filtros de unidades no son válidos.');
    }
    return array_values(array_filter(
        gestaloObtenerUnidadesArticulo($pdo, $idEmpresa, $idArticulo),
        static fn(array $unidad): bool => gestaloUnidadAdmiteMovimiento($unidad, $tipo)
    ));
}

function gestaloListarDestinosMovimiento(PDO $pdo, int $idEmpresa): array
{
    if ($idEmpresa < 1) {
        throw new InvalidArgumentException('La empresa indicada no es válida.');
    }
    $stmt = $pdo->prepare(
        'SELECT tipoUbicacion, idUbicacion, etiquetaUbicacion
         FROM vw_gestalo_ubicaciones_inventario
         WHERE idEmpresa = ? AND admiteTrasladoEntrada = 1
         ORDER BY etiquetaUbicacion, tipoUbicacion, idUbicacion'
    );
    $stmt->execute([$idEmpresa]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloListarAlmacenesCompra(PDO $pdo, int $idEmpresa): array
{
    if ($idEmpresa < 1) throw new InvalidArgumentException('La empresa indicada no es válida.');
    $stmt = $pdo->prepare(
        'SELECT idAlmacen, etiquetaUbicacion AS nombreAlmacen, almacenHabilitado AS habilitado,
                inmuebleEliminado, admiteRecepcionCompra
         FROM vw_gestalo_ubicaciones_inventario
         WHERE idEmpresa = ? AND idAlmacen IS NOT NULL
         ORDER BY etiquetaUbicacion, idAlmacen'
    );
    $stmt->execute([$idEmpresa]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloListarRecepcionesPendientes(PDO $pdo, int $idEmpresa): array
{
    if ($idEmpresa < 1) {
        throw new InvalidArgumentException('La empresa indicada no es válida.');
    }
    $stmt = $pdo->prepare(
        'SELECT p.idCompra, p.fechaCompra, pr.nombreProveedor,
                d.idDetalleCompra, d.idArticulo, d.cantidadSolicitada,
                d.fechaVencimiento, a.nombreArticulo, a.requiereVencimiento,
                c.tipoArticulo, p.idAlmacenDestino, ubicacion.etiquetaUbicacion AS nombreAlmacen,
                al.habilitado AS almacenHabilitado, ubicacion.admiteRecepcionCompra,
                COALESCE(r.cantidadRecibida, 0) AS cantidadRecibida
         FROM vw_gestalo_compras AS p
         INNER JOIN vw_gestalo_proveedores AS pr
           ON pr.idEmpresa = p.idEmpresa AND pr.idProveedor = p.idProveedor
         INNER JOIN vw_gestalo_compras_detalle AS d
           ON d.idEmpresa = p.idEmpresa AND d.idCompra = p.idCompra
         INNER JOIN vw_gestalo_articulos AS a
           ON a.idEmpresa = d.idEmpresa AND a.idArticulo = d.idArticulo
         INNER JOIN vw_gestalo_categorias AS c
           ON c.idEmpresa = a.idEmpresa AND c.idCategoria = a.idCategoria
         INNER JOIN vw_gestalo_almacenes AS al
           ON al.idEmpresa = p.idEmpresa AND al.idAlmacen = p.idAlmacenDestino
         INNER JOIN vw_gestalo_ubicaciones_inventario AS ubicacion
           ON ubicacion.idEmpresa = al.idEmpresa AND ubicacion.idAlmacen = al.idAlmacen
         LEFT JOIN (
             SELECT idEmpresa, idDetalleCompra, COUNT(*) AS cantidadRecibida
             FROM vw_gestalo_unidades_inventario
             WHERE idEmpresa = ? AND idDetalleCompra IS NOT NULL
             GROUP BY idEmpresa, idDetalleCompra
         ) AS r
           ON r.idEmpresa = d.idEmpresa AND r.idDetalleCompra = d.idDetalleCompra
         WHERE p.idEmpresa = ? AND p.estado = \'ordenada\'
         ORDER BY p.fechaCompra, p.idCompra, d.idDetalleCompra'
    );
    $stmt->execute([$idEmpresa, $idEmpresa]);
    return array_values(array_filter(
        $stmt->fetchAll(PDO::FETCH_ASSOC),
        static fn(array $linea): bool => (int) $linea['cantidadRecibida'] < (int) $linea['cantidadSolicitada']
    ));
}

function gestaloBuscarDestinoMovimiento(PDO $pdo, int $idEmpresa, string $tipo, int $idDestino): array
{
    if (!in_array($tipo, ['almacen', 'inmueble'], true)) {
        throw new InvalidArgumentException('La ubicación de destino no es válida.');
    }
    $stmt = $pdo->prepare(
        'SELECT idUbicacion AS id, nombreUbicacion AS nombre, etiquetaUbicacion
         FROM vw_gestalo_ubicaciones_inventario
         WHERE idEmpresa = ? AND tipoUbicacion = ? AND idUbicacion = ?
           AND admiteTrasladoEntrada = 1'
    );
    $stmt->execute([$idEmpresa, $tipo, $idDestino]);
    $destino = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($destino === false) {
        throw new DomainException('La ubicación de destino no está disponible para entradas o no pertenece a esta empresa.');
    }
    return ['tipo' => $tipo, 'id' => (int) $destino['id'], 'nombre' => (string) $destino['nombre'],
        'etiqueta' => (string) $destino['etiquetaUbicacion']];
}

function gestaloPrepararDatosMovimiento(
    PDO $pdo,
    int $idEmpresa,
    string $nombreEmpresa,
    array $entrada
): array {
    if ($idEmpresa < 1) {
        throw new InvalidArgumentException('La empresa indicada no es válida.');
    }
    $datos = gestaloValidarFormularioMovimiento($entrada);
    if ($datos['tipoMovimiento'] === 'recepcion') {
        $idDetalle = (int) $datos['idDetalleCompra'];
        $stmt = $pdo->prepare(
            'SELECT p.idCompra, p.fechaCompra, p.estado AS estadoCompra,
                    p.idAlmacenDestino, pr.nombreProveedor,
                    d.idDetalleCompra, d.idArticulo, d.cantidadSolicitada,
                    d.fechaVencimiento, a.nombreArticulo, a.requiereVencimiento,
                    ubicacion.etiquetaUbicacion AS nombreAlmacen,
                    al.habilitado AS almacenHabilitado, ubicacion.admiteRecepcionCompra,
                    ubicacion.idInmueble AS idInmuebleAlmacen
             FROM vw_gestalo_compras_detalle AS d
             INNER JOIN vw_gestalo_compras AS p
               ON p.idEmpresa = d.idEmpresa AND p.idCompra = d.idCompra
             INNER JOIN vw_gestalo_proveedores AS pr
               ON pr.idEmpresa = p.idEmpresa AND pr.idProveedor = p.idProveedor
             INNER JOIN vw_gestalo_articulos AS a
               ON a.idEmpresa = d.idEmpresa AND a.idArticulo = d.idArticulo
             INNER JOIN vw_gestalo_almacenes AS al
               ON al.idEmpresa = p.idEmpresa AND al.idAlmacen = p.idAlmacenDestino
             INNER JOIN vw_gestalo_ubicaciones_inventario AS ubicacion
               ON ubicacion.idEmpresa = al.idEmpresa AND ubicacion.idAlmacen = al.idAlmacen
             WHERE d.idEmpresa = ? AND d.idDetalleCompra = ?'
        );
        $stmt->execute([$idEmpresa, $idDetalle]);
        $linea = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($linea === false || $linea['estadoCompra'] !== 'ordenada') {
            throw new DomainException('La línea de compra ya no está disponible para recepción.');
        }
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM vw_gestalo_unidades_inventario
             WHERE idEmpresa = ? AND idDetalleCompra = ?'
        );
        $stmt->execute([$idEmpresa, $idDetalle]);
        $recibidas = (int) $stmt->fetchColumn();
        $pendientes = (int) $linea['cantidadSolicitada'] - $recibidas;
        if ($pendientes < 1 || (int) $datos['cantidad'] > $pendientes) {
            throw new DomainException('La cantidad solicitada supera las unidades pendientes de esta línea.');
        }
        if ((int) $linea['almacenHabilitado'] !== 1) {
            throw new DomainException('Habilita el almacén de destino antes de recibir la compra.');
        }
        if ((int) $linea['admiteRecepcionCompra'] !== 1) {
            throw new DomainException('No se puede recibir la compra porque el inmueble de destino está eliminado.');
        }
        if ((int) $linea['requiereVencimiento'] === 1 && $linea['fechaVencimiento'] === null) {
            throw new DomainException('La línea no tiene fecha de vencimiento, pero el artículo la requiere. Corrige la compra antes de recibirla.');
        }
        $antes = [
            'idCompra' => (string) $linea['idCompra'],
            'idDetalleCompra' => (string) $linea['idDetalleCompra'],
            'estadoCompra' => (string) $linea['estadoCompra'],
            'idArticulo' => (string) $linea['idArticulo'],
            'nombreArticulo' => (string) $linea['nombreArticulo'],
            'nombreProveedor' => (string) $linea['nombreProveedor'],
            'fechaCompra' => (string) $linea['fechaCompra'],
            'cantidadSolicitada' => (int) $linea['cantidadSolicitada'],
            'cantidadRecibida' => $recibidas,
            'cantidadPendiente' => $pendientes,
            'fechaVencimiento' => $linea['fechaVencimiento'] === null ? null : (string) $linea['fechaVencimiento'],
            'idAlmacenDestino' => (string) $linea['idAlmacenDestino'],
            'nombreAlmacen' => (string) $linea['nombreAlmacen'],
            'almacenHabilitado' => (int) $linea['almacenHabilitado'],
            'admiteRecepcionCompra' => (int) $linea['admiteRecepcionCompra'],
            'idInmuebleAlmacen' => $linea['idInmuebleAlmacen'] === null ? null : (string) $linea['idInmuebleAlmacen'],
        ];
        return [
            'datos' => $datos,
            'antes' => $antes,
            'titulo' => 'Recibir unidades de compra',
            'sinCambios' => false,
            'detalles' => [
                ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                ['etiqueta' => 'Proveedor', 'nuevo' => $antes['nombreProveedor']],
                ['etiqueta' => 'Artículo', 'nuevo' => $antes['nombreArticulo']],
                ['etiqueta' => 'Compra', 'nuevo' => $antes['fechaCompra']],
                ['etiqueta' => 'Almacén de destino', 'nuevo' => $antes['nombreAlmacen']],
                ['etiqueta' => 'Unidades por recibir', 'nuevo' => $datos['cantidad']],
                ['etiqueta' => 'Pendientes antes de recibir', 'nuevo' => (string) $pendientes],
                ['etiqueta' => 'Vencimiento', 'nuevo' => $antes['fechaVencimiento'] ?? 'No aplica'],
                ['etiqueta' => 'Motivo', 'nuevo' => $datos['motivo'] !== '' ? $datos['motivo'] : 'No indicado'],
            ],
        ];
    }

    $idArticulo = (int) $datos['idArticulo'];
    $ids = array_map('intval', $datos['idUnidades']);
    $unidadesDisponibles = gestaloObtenerUnidadesArticulo($pdo, $idEmpresa, $idArticulo);
    $porId = [];
    foreach ($unidadesDisponibles as $unidad) {
        $porId[(int) $unidad['idUnidad']] = $unidad;
    }
    $unidades = [];
    foreach ($ids as $idUnidad) {
        if (!isset($porId[$idUnidad])) {
            throw new DomainException('Una unidad no existe, no pertenece a esta empresa o pertenece a otro artículo.');
        }
        $unidad = $porId[$idUnidad];
        if (!gestaloUnidadAdmiteMovimiento($unidad, $datos['tipoMovimiento'])) {
            throw new DomainException('Una o más unidades ya no admiten este tipo de movimiento.');
        }
        $unidades[] = $unidad;
    }

    $destino = null;
    if (isset($datos['destino'])) {
        [$tipoDestino, $idDestino] = explode(':', $datos['destino'], 2);
        $destino = gestaloBuscarDestinoMovimiento($pdo, $idEmpresa, $tipoDestino, (int) $idDestino);
    }
    $transiciones = [];
    foreach ($unidades as $unidad) {
        $transiciones[] = gestaloConstruirTransicionUnidadInventario($datos['tipoMovimiento'], $unidad, $destino);
    }
    $primera = $unidades[0];
    $antes = [
        'idArticulo' => (string) $idArticulo,
        'nombreArticulo' => (string) $primera['nombreArticulo'],
        'tipoArticulo' => (string) $primera['tipoArticulo'],
        'unidades' => $unidades,
        'destino' => $destino,
        'transiciones' => $transiciones,
    ];
    $destinoEtiqueta = $destino === null
        ? null
        : $destino['etiqueta'];
    $origenes = [];
    $estadosNuevos = [];
    foreach ($unidades as $indice => $unidad) {
        $origen = ($unidad['idInmueble'] !== null || $unidad['idInmuebleAlmacen'] !== null)
            ? ($unidad['nombreInmueble'] ?? 'No disponible') . ' (Inmueble)'
            : ($unidad['idAlmacen'] !== null
                ? ($unidad['nombreAlmacen'] ?? 'No disponible') . ' (Independiente)'
                : 'Sin ubicación');
        $origenes[$origen] = true;
        $estadosNuevos[$transiciones[$indice]['estadoNuevo']] = true;
    }
    $detalles = [
        ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
        ['etiqueta' => 'Movimiento', 'nuevo' => gestaloEtiquetaTipoMovimientoInventario($datos['tipoMovimiento'])],
        ['etiqueta' => 'Artículo', 'nuevo' => $antes['nombreArticulo']],
        ['etiqueta' => 'Unidades', 'nuevo' => (string) count($unidades)],
        ['etiqueta' => 'Ubicación actual', 'nuevo' => implode('; ', array_keys($origenes))],
        ['etiqueta' => 'Estado resultante', 'nuevo' => implode(', ', array_map(
            static fn(string $estado): string => gestaloEtiquetaEstadoUnidadInventario($estado),
            array_keys($estadosNuevos)
        ))],
    ];
    if ($destinoEtiqueta !== null) {
        $detalles[] = ['etiqueta' => 'Destino', 'nuevo' => $destinoEtiqueta];
    }
    $detalles[] = ['etiqueta' => 'Motivo', 'nuevo' => $datos['motivo'] !== '' ? $datos['motivo'] : 'No indicado'];
    return [
        'datos' => $datos,
        'antes' => $antes,
        'titulo' => gestaloEtiquetaTipoMovimientoInventario($datos['tipoMovimiento']),
        'sinCambios' => false,
        'detalles' => $detalles,
    ];
}

function gestaloBloquearUbicacionesMovimiento(PDO $pdo, int $idEmpresa, array $antes): void
{
    $almacenes = [];
    $inmuebles = [];
    $agregar = static function (array &$ids, mixed $id): void {
        if ($id !== null && (int) $id > 0) $ids[] = (int) $id;
    };
    $agregar($almacenes, $antes['idAlmacenDestino'] ?? null);
    $agregar($inmuebles, $antes['idInmuebleAlmacen'] ?? null);
    foreach ($antes['unidades'] ?? [] as $unidad) {
        $agregar($almacenes, $unidad['idAlmacen'] ?? null);
        $agregar($inmuebles, $unidad['idInmueble'] ?? null);
        $agregar($inmuebles, $unidad['idInmuebleAlmacen'] ?? null);
    }
    $destino = $antes['destino'] ?? null;
    if ($destino !== null) {
        if (($destino['tipo'] ?? null) === 'almacen') {
            $agregar($almacenes, $destino['id'] ?? null);
        } elseif (($destino['tipo'] ?? null) === 'inmueble') {
            $agregar($inmuebles, $destino['id'] ?? null);
        } else {
            throw new InvalidArgumentException('La ubicación confirmada no es válida.');
        }
    }
    $almacenes = array_values(array_unique($almacenes));
    $inmuebles = array_values(array_unique($inmuebles));
    sort($almacenes);
    sort($inmuebles);
    $almacenesBloqueados = [];
    $inmueblesBloqueados = [];
    $condiciones = [];
    $parametros = [$idEmpresa];
    if ($almacenes !== []) {
        $condiciones[] = 'idAlmacen IN (' . implode(', ', array_fill(0, count($almacenes), '?')) . ')';
        array_push($parametros, ...$almacenes);
    }
    if ($inmuebles !== []) {
        $condiciones[] = 'idInmueble IN (' . implode(', ', array_fill(0, count($inmuebles), '?')) . ')';
        array_push($parametros, ...$inmuebles);
    }
    if ($condiciones !== []) {
        $stmt = $pdo->prepare(
            'SELECT idAlmacen, idInmueble, habilitado FROM vw_gestalo_almacenes
             WHERE idEmpresa = ? AND (' . implode(' OR ', $condiciones) . ')
             ORDER BY idAlmacen FOR UPDATE'
        );
        $stmt->execute($parametros);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $almacen) {
            $almacenesBloqueados[(int) $almacen['idAlmacen']] = $almacen;
            $agregar($inmuebles, $almacen['idInmueble']);
        }
    }
    if ($inmuebles !== []) {
        $inmuebles = array_values(array_unique($inmuebles));
        sort($inmuebles);
        $stmt = $pdo->prepare(
            'SELECT idInmueble, eliminado FROM vw_gestalo_inmuebles WHERE idEmpresa = ?
             AND idInmueble IN (' . implode(', ', array_fill(0, count($inmuebles), '?')) . ')
             ORDER BY idInmueble FOR UPDATE'
        );
        $stmt->execute([$idEmpresa, ...$inmuebles]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $inmueble) {
            $inmueblesBloqueados[(int) $inmueble['idInmueble']] = $inmueble;
        }
    }
    foreach ($antes['unidades'] ?? [] as $unidad) {
        if (($unidad['idAlmacen'] ?? null) === null) continue;
        $almacen = $almacenesBloqueados[(int) $unidad['idAlmacen']] ?? null;
        if ($almacen === null || (string) ($almacen['idInmueble'] ?? '') !== (string) ($unidad['idInmuebleAlmacen'] ?? '')) {
            throw new DomainException('La ubicación de una unidad cambió. Revisa nuevamente el movimiento.');
        }
    }
    $idRecepcion = $antes['idAlmacenDestino'] ?? null;
    if ($idRecepcion !== null) {
        $almacen = $almacenesBloqueados[(int) $idRecepcion] ?? null;
        if ($almacen === null || (int) $almacen['habilitado'] !== 1) {
            throw new DomainException('El almacén de destino no admite recepciones.');
        }
        if ((string) ($almacen['idInmueble'] ?? '') !== (string) ($antes['idInmuebleAlmacen'] ?? '')) {
            throw new DomainException('La ubicación de destino cambió. Revisa nuevamente la recepción.');
        }
        $idInmueble = $almacen['idInmueble'];
        if ($idInmueble !== null && (int) ($inmueblesBloqueados[(int) $idInmueble]['eliminado'] ?? 1) !== 0) {
            throw new DomainException('No se puede recibir la compra porque el inmueble de destino está eliminado.');
        }
    }
    if ($destino !== null) {
        if ($destino['tipo'] === 'inmueble') {
            if ((int) ($inmueblesBloqueados[(int) $destino['id']]['eliminado'] ?? 1) !== 0) {
                throw new DomainException('El inmueble de destino ya no admite entradas.');
            }
        } else {
            $almacen = $almacenesBloqueados[(int) $destino['id']] ?? null;
            if ($almacen === null || $almacen['idInmueble'] !== null) {
                throw new DomainException('El almacén de destino cambió de ubicación. Revisa nuevamente el movimiento.');
            }
        }
    }
}

function gestaloRegistrarMovimientoInventario(
    PDO $pdo,
    int $idEmpresa,
    int $idCuenta,
    array $confirmado,
    string $nombreEmpresa
): array {
    if ($idEmpresa < 1 || $idCuenta < 1 || !isset($confirmado['datos'], $confirmado['antes'], $confirmado['detalles'])) {
        throw new InvalidArgumentException('Los datos confirmados del movimiento no son válidos.');
    }
    $datos = gestaloValidarFormularioMovimiento($confirmado['datos']);
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        gestaloBloquearUbicacionesMovimiento($pdo, $idEmpresa, $confirmado['antes']);
        if ($datos['tipoMovimiento'] === 'recepcion') {
            $stmt = $pdo->prepare(
                'SELECT idCompra FROM vw_gestalo_compras_detalle
                 WHERE idEmpresa = ? AND idDetalleCompra = ? FOR UPDATE'
            );
            $stmt->execute([$idEmpresa, $datos['idDetalleCompra']]);
            $idCompra = $stmt->fetchColumn();
            if ($idCompra === false) {
                throw new DomainException('La línea de compra ya no está disponible.');
            }
            $stmt = $pdo->prepare(
                'SELECT idCompra FROM vw_gestalo_compras
                 WHERE idEmpresa = ? AND idCompra = ? FOR UPDATE'
            );
            $stmt->execute([$idEmpresa, $idCompra]);
            if ($stmt->fetchColumn() === false) {
                throw new DomainException('La compra ya no está disponible.');
            }
        } else {
            $marcadores = implode(', ', array_fill(0, count($datos['idUnidades']), '?'));
            $stmt = $pdo->prepare(
                'SELECT idUnidad FROM vw_gestalo_unidades_inventario
                 WHERE idEmpresa = ? AND idUnidad IN (' . $marcadores . ')
                 ORDER BY idUnidad FOR UPDATE'
            );
            $stmt->execute([$idEmpresa, ...$datos['idUnidades']]);
            if (count($stmt->fetchAll(PDO::FETCH_COLUMN)) !== count($datos['idUnidades'])) {
                throw new DomainException('Una o más unidades ya no están disponibles. Actualiza la página.');
            }
        }
        $actual = gestaloPrepararDatosMovimiento($pdo, $idEmpresa, $nombreEmpresa, $datos);
        if ($actual['datos'] !== $datos
            || $actual['antes'] !== $confirmado['antes']
            || $actual['detalles'] !== $confirmado['detalles']) {
            throw new DomainException('Los datos cambiaron desde la confirmación. Revisa y solicita nuevamente el movimiento.');
        }

        if ($datos['tipoMovimiento'] === 'recepcion') {
            $unidadesCreadas = [];
            $insertarUnidad = $pdo->prepare(
                'INSERT INTO vw_gestalo_unidades_inventario
                    (idEmpresa, idArticulo, idDetalleCompra, estado, idAlmacen, idInmueble)
                 VALUES (?, ?, ?, \'en_almacen\', ?, NULL)'
            );
            $insertarMovimiento = $pdo->prepare(
                'INSERT INTO vw_gestalo_movimientos_inventario
                    (idEmpresa, idUnidad, idDetalleCompra, idCuentaConfirmadora,
                     fechaMovimiento, fechaConfirmacion, tipoMovimiento, estadoAnterior, estadoNuevo,
                     idAlmacenDestino, motivo)
                 VALUES (?, ?, ?, ?, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6),
                         \'recepcion\', NULL, \'en_almacen\', ?, ?)'
            );
            for ($i = 0; $i < (int) $datos['cantidad']; $i++) {
                $insertarUnidad->execute([
                    $idEmpresa,
                    $actual['antes']['idArticulo'],
                    $datos['idDetalleCompra'],
                    $actual['antes']['idAlmacenDestino'],
                ]);
                $idUnidad = (int) $pdo->lastInsertId();
                if ($idUnidad < 1) {
                    throw new RuntimeException('No se pudo identificar una unidad recibida.');
                }
                $insertarMovimiento->execute([
                    $idEmpresa,
                    $idUnidad,
                    $datos['idDetalleCompra'],
                    $idCuenta,
                    $actual['antes']['idAlmacenDestino'],
                    $datos['motivo'] !== '' ? $datos['motivo'] : null,
                ]);
                $unidadesCreadas[] = $idUnidad;
            }
            $stmt = $pdo->prepare(
                'SELECT d.cantidadSolicitada, COUNT(u.idUnidad) AS cantidadRecibida
                 FROM vw_gestalo_compras_detalle AS d
                 LEFT JOIN vw_gestalo_unidades_inventario AS u
                   ON u.idEmpresa = d.idEmpresa AND u.idDetalleCompra = d.idDetalleCompra
                 WHERE d.idEmpresa = ? AND d.idCompra = ?
                 GROUP BY d.idDetalleCompra, d.cantidadSolicitada'
            );
            $stmt->execute([$idEmpresa, $idCompra]);
            $lineas = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (!$lineas) {
                throw new DomainException('La compra no contiene líneas para recibir.');
            }
            $compraCompleta = true;
            foreach ($lineas as $linea) {
                if ((int) $linea['cantidadRecibida'] > (int) $linea['cantidadSolicitada']) {
                    throw new DomainException('La compra tiene más unidades recibidas que las solicitadas. Contacta al administrador.');
                }
                $compraCompleta = $compraCompleta
                    && (int) $linea['cantidadRecibida'] === (int) $linea['cantidadSolicitada'];
            }
            if ($compraCompleta) {
                $stmt = $pdo->prepare(
                    'UPDATE vw_gestalo_compras SET estado = \'recibida\'
                     WHERE idEmpresa = ? AND idCompra = ? AND estado = \'ordenada\''
                );
                $stmt->execute([$idEmpresa, $idCompra]);
                if ($stmt->rowCount() !== 1) {
                    throw new DomainException('La compra cambió y no se pudo completar su recepción.');
                }
            }
            $stmt = $pdo->prepare(
                'INSERT INTO vw_gestalo_compras_eventos
                    (idEmpresa, idCompra, idCuentaActor, tipoEvento)
                 VALUES (?, ?, ?, \'recepcion\')'
            );
            $stmt->execute([$idEmpresa, $idCompra, $idCuenta]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('No se pudo registrar la actividad de recepción de la compra.');
            }
            $pdo->commit();
            return ['cantidad' => count($unidadesCreadas), 'tipo' => 'recepcion', 'compraCompleta' => $compraCompleta];
        }

        $actualizarUnidad = $pdo->prepare(
            'UPDATE vw_gestalo_unidades_inventario
             SET estado = ?, idAlmacen = ?, idInmueble = ?
             WHERE idEmpresa = ? AND idUnidad = ? AND estado = ?'
        );
        $insertarMovimiento = $pdo->prepare(
            'INSERT INTO vw_gestalo_movimientos_inventario
                (idEmpresa, idUnidad, idDetalleCompra, idCuentaConfirmadora,
                 fechaMovimiento, fechaConfirmacion, tipoMovimiento, estadoAnterior, estadoNuevo,
                 idAlmacenOrigen, idInmuebleOrigen, idAlmacenDestino, idInmuebleDestino, motivo)
             VALUES (?, ?, ?, ?, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6), ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($actual['antes']['unidades'] as $indice => $unidad) {
            $transicion = $actual['antes']['transiciones'][$indice];
            $actualizarUnidad->execute([
                $transicion['estadoNuevo'],
                $transicion['idAlmacenDestino'],
                $transicion['idInmuebleDestino'],
                $idEmpresa,
                $unidad['idUnidad'],
                $transicion['estadoAnterior'],
            ]);
            if ($actualizarUnidad->rowCount() !== 1) {
                throw new DomainException('Una unidad cambió durante el movimiento. No se aplicaron cambios.');
            }
            $insertarMovimiento->execute([
                $idEmpresa,
                $unidad['idUnidad'],
                $unidad['idDetalleCompra'],
                $idCuenta,
                $datos['tipoMovimiento'],
                $transicion['estadoAnterior'],
                $transicion['estadoNuevo'],
                $transicion['idAlmacenOrigen'],
                $transicion['idInmuebleOrigen'],
                $transicion['idAlmacenDestino'],
                $transicion['idInmuebleDestino'],
                $datos['motivo'] !== '' ? $datos['motivo'] : null,
            ]);
        }
        $pdo->commit();
        return ['cantidad' => count($actual['antes']['unidades']), 'tipo' => $datos['tipoMovimiento']];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
