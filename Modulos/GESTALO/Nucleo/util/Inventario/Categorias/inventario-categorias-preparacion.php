<?php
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

