<?php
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

