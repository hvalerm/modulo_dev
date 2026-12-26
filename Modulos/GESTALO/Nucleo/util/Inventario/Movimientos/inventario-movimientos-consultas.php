<?php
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

