<?php
function gestaloListarCompras(
    PDO $pdo,
    int $idEmpresa,
    string $buscar = '',
    string $estado = '',
    int $pagina = 1,
    int $porPagina = 25
): array {
    $buscar = trim($buscar);
    if ($idEmpresa < 1 || mb_strlen($buscar, 'UTF-8') > 100
        || !in_array($estado, ['', 'borrador', 'ordenada', 'recibida', 'cancelada'], true)
        || $pagina < 1 || $porPagina < 1 || $porPagina > 100) {
        throw new InvalidArgumentException('Los filtros de compras no son válidos.');
    }
    $where = ' WHERE p.idEmpresa = ?';
    $parametros = [$idEmpresa];
    if ($buscar !== '') {
        $where .= ' AND (pr.nombreProveedor LIKE ? OR CAST(p.idCompra AS CHAR) LIKE ?)';
        $parametros[] = '%' . $buscar . '%';
        $parametros[] = '%' . $buscar . '%';
    }
    if ($estado !== '') {
        $where .= ' AND p.estado = ?';
        $parametros[] = $estado;
    }
    $base = ' FROM vw_gestalo_compras AS p
              INNER JOIN vw_gestalo_proveedores AS pr
                ON pr.idEmpresa = p.idEmpresa AND pr.idProveedor = p.idProveedor'
        . $where;
    $stmt = $pdo->prepare('SELECT COUNT(*)' . $base);
    $stmt->execute($parametros);
    $total = (int) $stmt->fetchColumn();
    $paginas = max(1, (int) ceil($total / $porPagina));
    $pagina = min($pagina, $paginas);
    $offset = ($pagina - 1) * $porPagina;

    $stmt = $pdo->prepare(
        'SELECT p.idCompra, p.fechaCompra, p.moneda, p.estado, pr.nombreProveedor,
                ubicacion.etiquetaUbicacion AS nombreAlmacen,
                COALESCE(t.cantidadSolicitada, 0) AS cantidadSolicitada,
                COALESCE(t.cantidadRecibida, 0) AS cantidadRecibida
         FROM vw_gestalo_compras AS p
         INNER JOIN vw_gestalo_proveedores AS pr
           ON pr.idEmpresa = p.idEmpresa AND pr.idProveedor = p.idProveedor
         INNER JOIN vw_gestalo_almacenes AS al
           ON al.idEmpresa = p.idEmpresa AND al.idAlmacen = p.idAlmacenDestino
         INNER JOIN vw_gestalo_ubicaciones_inventario AS ubicacion
           ON ubicacion.idEmpresa = al.idEmpresa AND ubicacion.idAlmacen = al.idAlmacen
         LEFT JOIN (
             SELECT d.idEmpresa, d.idCompra, SUM(d.cantidadSolicitada) AS cantidadSolicitada,
                    SUM(COALESCE(r.cantidadRecibida, 0)) AS cantidadRecibida
             FROM vw_gestalo_compras_detalle AS d
             LEFT JOIN (
                 SELECT idEmpresa, idDetalleCompra, COUNT(*) AS cantidadRecibida
                 FROM vw_gestalo_unidades_inventario
                 GROUP BY idEmpresa, idDetalleCompra
             ) AS r
               ON r.idEmpresa = d.idEmpresa AND r.idDetalleCompra = d.idDetalleCompra
             GROUP BY d.idEmpresa, d.idCompra
         ) AS t
           ON t.idEmpresa = p.idEmpresa AND t.idCompra = p.idCompra'
        . $where
        . ' ORDER BY p.fechaCompra DESC, p.idCompra DESC LIMIT ? OFFSET ?'
    );
    $stmt->execute([...$parametros, $porPagina, $offset]);
    return [
        'compras' => $stmt->fetchAll(PDO::FETCH_ASSOC),
        'pagina' => $pagina,
        'paginas' => $paginas,
        'total' => $total,
    ];
}

function gestaloBuscarCompra(PDO $pdo, int $idEmpresa, int $idCompra): ?array
{
    if ($idEmpresa < 1 || $idCompra < 1) {
        throw new InvalidArgumentException('La compra indicada no es válida.');
    }
    $stmt = $pdo->prepare(
        'SELECT p.idCompra, p.idEmpresa, p.idProveedor, p.idAlmacenDestino,
                p.fechaCompra, p.moneda, p.estado, p.observaciones,
                pr.nombreProveedor, pr.habilitado AS proveedorHabilitado,
                ubicacion.etiquetaUbicacion AS nombreAlmacen, al.habilitado AS almacenHabilitado
         FROM vw_gestalo_compras AS p
         INNER JOIN vw_gestalo_proveedores AS pr
           ON pr.idEmpresa = p.idEmpresa AND pr.idProveedor = p.idProveedor
         INNER JOIN vw_gestalo_almacenes AS al
           ON al.idEmpresa = p.idEmpresa AND al.idAlmacen = p.idAlmacenDestino
         INNER JOIN vw_gestalo_ubicaciones_inventario AS ubicacion
           ON ubicacion.idEmpresa = al.idEmpresa AND ubicacion.idAlmacen = al.idAlmacen
         WHERE p.idEmpresa = ? AND p.idCompra = ?'
    );
    $stmt->execute([$idEmpresa, $idCompra]);
    $compra = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($compra === false) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT d.idDetalleCompra, d.idArticulo, d.cantidadSolicitada, d.costoUnitario,
                d.fechaVencimiento, a.nombreArticulo, a.requiereVencimiento,
                a.habilitado AS articuloHabilitado, c.habilitado AS categoriaHabilitada,
                COALESCE(r.cantidadRecibida, 0) AS cantidadRecibida,
                COALESCE(r.cantidadEnAlmacen, 0) AS cantidadEnAlmacen,
                COALESCE(v.cantidadDevuelta, 0) AS cantidadDevuelta
         FROM vw_gestalo_compras_detalle AS d
         INNER JOIN vw_gestalo_articulos AS a
           ON a.idEmpresa = d.idEmpresa AND a.idArticulo = d.idArticulo
         INNER JOIN vw_gestalo_categorias AS c
           ON c.idEmpresa = a.idEmpresa AND c.idCategoria = a.idCategoria
         LEFT JOIN (
             SELECT idEmpresa, idDetalleCompra, COUNT(*) AS cantidadRecibida,
                    SUM(estado = \'en_almacen\') AS cantidadEnAlmacen
             FROM vw_gestalo_unidades_inventario
             WHERE idDetalleCompra IS NOT NULL
             GROUP BY idEmpresa, idDetalleCompra
         ) AS r
           ON r.idEmpresa = d.idEmpresa AND r.idDetalleCompra = d.idDetalleCompra
         LEFT JOIN (
             SELECT idEmpresa, idDetalleCompra, COUNT(*) AS cantidadDevuelta
             FROM vw_gestalo_movimientos_inventario
             WHERE tipoMovimiento = \'devolucion_proveedor\'
             GROUP BY idEmpresa, idDetalleCompra
         ) AS v
           ON v.idEmpresa = d.idEmpresa AND v.idDetalleCompra = d.idDetalleCompra
         WHERE d.idEmpresa = ? AND d.idCompra = ?
         ORDER BY d.idDetalleCompra'
    );
    $stmt->execute([$idEmpresa, $idCompra]);
    $compra['lineas'] = array_map(
        static function (array $linea): array {
            foreach (['cantidadSolicitada', 'cantidadRecibida', 'cantidadEnAlmacen', 'cantidadDevuelta',
                'requiereVencimiento', 'articuloHabilitado', 'categoriaHabilitada'] as $campo) {
                $linea[$campo] = (int) $linea[$campo];
            }
            $linea['idDetalleCompra'] = (string) $linea['idDetalleCompra'];
            $linea['idArticulo'] = (string) $linea['idArticulo'];
            $linea['costoUnitario'] = (string) $linea['costoUnitario'];
            $linea['fechaVencimiento'] = $linea['fechaVencimiento'] === null
                ? null : (string) $linea['fechaVencimiento'];
            return $linea;
        },
        $stmt->fetchAll(PDO::FETCH_ASSOC)
    );
    foreach (['idCompra', 'idEmpresa', 'idProveedor', 'idAlmacenDestino'] as $campo) {
        $compra[$campo] = (string) $compra[$campo];
    }
    foreach (['proveedorHabilitado', 'almacenHabilitado'] as $campo) {
        $compra[$campo] = (int) $compra[$campo];
    }
    $compra['fechaCompra'] = (string) $compra['fechaCompra'];
    $compra['moneda'] = (string) $compra['moneda'];
    $compra['estado'] = (string) $compra['estado'];
    $compra['observaciones'] = (string) ($compra['observaciones'] ?? '');
    $compra['eventos'] = gestaloListarEventosCompra($pdo, $idEmpresa, $idCompra);
    return $compra;
}

