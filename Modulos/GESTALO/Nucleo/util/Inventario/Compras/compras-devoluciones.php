<?php
function gestaloPlanificarDevolucionCompra(
    PDO $pdo,
    int $idEmpresa,
    int $idCompra,
    array $lineas
): array {
    $planLineas = [];
    $necesidadPorArticulo = [];
    $resumen = [
        'total' => 0,
        'disponibles' => 0,
        'noDisponibles' => 0,
        'sustitucionesNecesarias' => 0,
        'sustitucionesDisponibles' => 0,
        'faltantesSustitucion' => 0,
    ];
    $directas = $pdo->prepare(
        'SELECT u.idDetalleCompra, COUNT(*) AS cantidadDirecta
         FROM vw_gestalo_unidades_inventario AS u
         INNER JOIN vw_gestalo_compras_detalle AS d
           ON d.idEmpresa = u.idEmpresa AND d.idDetalleCompra = u.idDetalleCompra
         WHERE d.idEmpresa = ? AND d.idCompra = ?
           AND u.estado = \'en_almacen\' AND u.idAlmacen IS NOT NULL
         GROUP BY u.idDetalleCompra'
    );
    $directas->execute([$idEmpresa, $idCompra]);
    $directasPorDetalle = array_column(
        $directas->fetchAll(PDO::FETCH_ASSOC),
        'cantidadDirecta',
        'idDetalleCompra'
    );
    foreach ($lineas as $linea) {
        $cantidadRecibida = (int) $linea['cantidadRecibida'];
        if ($cantidadRecibida < 1) {
            continue;
        }
        $idDetalleCompra = (string) $linea['idDetalleCompra'];
        $idArticulo = (string) $linea['idArticulo'];
        $cantidadDirecta = min($cantidadRecibida, (int) ($directasPorDetalle[$idDetalleCompra] ?? 0));
        $faltantes = $cantidadRecibida - $cantidadDirecta;
        $indice = count($planLineas);
        $planLineas[] = [
            'idDetalleCompra' => $idDetalleCompra,
            'idArticulo' => $idArticulo,
            'nombreArticulo' => (string) $linea['nombreArticulo'],
            'cantidadRecibida' => $cantidadRecibida,
            'cantidadDirecta' => $cantidadDirecta,
            'sustituciones' => [],
        ];
        $resumen['total'] += $cantidadRecibida;
        $resumen['disponibles'] += $cantidadDirecta;
        $resumen['noDisponibles'] += $faltantes;
        if ($faltantes > 0) {
            $necesidadPorArticulo[$idArticulo][] = [
                'indice' => $indice,
                'faltantes' => $faltantes,
            ];
            $resumen['sustitucionesNecesarias'] += $faltantes;
        }
    }

    $consultaAlmacenes = $pdo->prepare(
        'SELECT u.idAlmacen, a.nombreAlmacen, COUNT(*) AS cantidadDisponible
         FROM vw_gestalo_unidades_inventario AS u
         INNER JOIN vw_gestalo_almacenes AS a
           ON a.idEmpresa = u.idEmpresa AND a.idAlmacen = u.idAlmacen
         WHERE u.idEmpresa = ? AND u.idArticulo = ?
           AND u.estado = \'en_almacen\' AND u.idAlmacen IS NOT NULL
           AND NOT EXISTS (
               SELECT 1
               FROM vw_gestalo_compras_detalle AS d
               WHERE d.idEmpresa = u.idEmpresa AND d.idCompra = ?
                 AND d.idDetalleCompra = u.idDetalleCompra
           )
         GROUP BY u.idAlmacen, a.nombreAlmacen
         ORDER BY u.idAlmacen'
    );
    foreach ($necesidadPorArticulo as $idArticulo => $necesidades) {
        $consultaAlmacenes->execute([$idEmpresa, $idArticulo, $idCompra]);
        $almacenes = $consultaAlmacenes->fetchAll(PDO::FETCH_ASSOC);
        $indiceNecesidad = 0;
        $faltantesLinea = $necesidades[0]['faltantes'];
        $totalPorArticulo = array_sum(array_column($necesidades, 'faltantes'));
        $disponibleAsignable = 0;
        foreach ($almacenes as $almacen) {
            $disponiblesAlmacen = (int) $almacen['cantidadDisponible'];
            while ($disponiblesAlmacen > 0 && $indiceNecesidad < count($necesidades)) {
                $cantidad = min($disponiblesAlmacen, $faltantesLinea);
                $planLineas[$necesidades[$indiceNecesidad]['indice']]['sustituciones'][] = [
                    'idAlmacen' => (string) $almacen['idAlmacen'],
                    'nombreAlmacen' => (string) $almacen['nombreAlmacen'],
                    'cantidad' => $cantidad,
                ];
                $disponiblesAlmacen -= $cantidad;
                $faltantesLinea -= $cantidad;
                $disponibleAsignable += $cantidad;
                if ($faltantesLinea === 0) {
                    $indiceNecesidad++;
                    if ($indiceNecesidad < count($necesidades)) {
                        $faltantesLinea = $necesidades[$indiceNecesidad]['faltantes'];
                    }
                }
            }
        }
        $resumen['sustitucionesDisponibles'] += $disponibleAsignable;
        $resumen['faltantesSustitucion'] += $totalPorArticulo - $disponibleAsignable;
    }

    $detalleSustituciones = [];
    foreach ($planLineas as $linea) {
        foreach ($linea['sustituciones'] as $sustitucion) {
            $clave = $linea['idArticulo'] . ':' . $sustitucion['idAlmacen'];
            if (!isset($detalleSustituciones[$clave])) {
                $detalleSustituciones[$clave] = [
                    'nombreArticulo' => $linea['nombreArticulo'],
                    'nombreAlmacen' => $sustitucion['nombreAlmacen'],
                    'cantidad' => 0,
                ];
            }
            $detalleSustituciones[$clave]['cantidad'] += $sustitucion['cantidad'];
        }
    }
    return [
        'lineas' => $planLineas,
        'resumen' => $resumen,
        'sustituciones' => array_values($detalleSustituciones),
    ];
}

function gestaloResumenUnidadesCompra(PDO $pdo, int $idEmpresa, int $idCompra, array $compra): array
{
    return gestaloPlanificarDevolucionCompra($pdo, $idEmpresa, $idCompra, $compra['lineas'])['resumen'];
}

function gestaloRetirarUnidadesDevolucionCompra(
    PDO $pdo,
    int $idEmpresa,
    int $idCompra,
    int $idCuenta,
    array $planLineas
): void {
    $actualizarUnidad = $pdo->prepare(
        'UPDATE vw_gestalo_unidades_inventario
         SET estado = \'retirada\', idAlmacen = NULL, idInmueble = NULL
         WHERE idEmpresa = ? AND idUnidad = ? AND estado = \'en_almacen\' AND idAlmacen = ?'
    );
    $insertarMovimiento = $pdo->prepare(
        'INSERT INTO vw_gestalo_movimientos_inventario
            (idEmpresa, idUnidad, idDetalleCompra, idCuentaConfirmadora,
             fechaMovimiento, fechaConfirmacion, tipoMovimiento, estadoAnterior, estadoNuevo,
             idAlmacenOrigen, motivo)
         VALUES (?, ?, ?, ?, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6),
                 \'devolucion_proveedor\', \'en_almacen\', \'retirada\', ?, ?)'
    );
    $retirar = static function (
        string $sql,
        array $parametros,
        int $cantidad,
        string $idDetalleCompra,
        bool $sustituta
    ) use ($pdo, $idEmpresa, $idCompra, $idCuenta, $actualizarUnidad, $insertarMovimiento): void {
        $restantes = $cantidad;
        while ($restantes > 0) {
            $lote = min(250, $restantes);
            $stmt = $pdo->prepare($sql);
            $stmt->execute([...$parametros, $lote]);
            $unidades = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (count($unidades) !== $lote) {
                throw new DomainException(
                    'Cambió el inventario disponible durante la devolución. No se canceló la compra; revisa y confirma nuevamente.'
                );
            }
            foreach ($unidades as $unidad) {
                $actualizarUnidad->execute([
                    $idEmpresa,
                    $unidad['idUnidad'],
                    $unidad['idAlmacen'],
                ]);
                if ($actualizarUnidad->rowCount() !== 1) {
                    throw new DomainException('Una unidad cambió de ubicación. No se canceló la compra.');
                }
                $insertarMovimiento->execute([
                    $idEmpresa,
                    $unidad['idUnidad'],
                    $idDetalleCompra,
                    $idCuenta,
                    $unidad['idAlmacen'],
                    $sustituta
                        ? 'Devolución al proveedor por cancelación de compra; unidad sustituta del mismo artículo.'
                        : 'Devolución al proveedor por cancelación de compra.',
                ]);
            }
            $restantes -= count($unidades);
        }
    };

    foreach ($planLineas as $linea) {
        $idDetalleCompra = (string) $linea['idDetalleCompra'];
        $retirar(
            'SELECT idUnidad, idAlmacen
             FROM vw_gestalo_unidades_inventario
             WHERE idEmpresa = ? AND idDetalleCompra = ? AND estado = \'en_almacen\'
               AND idAlmacen IS NOT NULL
             ORDER BY idUnidad LIMIT ? FOR UPDATE',
            [$idEmpresa, $idDetalleCompra],
            (int) $linea['cantidadDirecta'],
            $idDetalleCompra,
            false
        );
        foreach ($linea['sustituciones'] as $sustitucion) {
            $retirar(
                'SELECT u.idUnidad, u.idAlmacen
                 FROM vw_gestalo_unidades_inventario AS u
                 WHERE u.idEmpresa = ? AND u.idArticulo = ? AND u.idAlmacen = ?
                   AND u.estado = \'en_almacen\'
                   AND NOT EXISTS (
                       SELECT 1
                       FROM vw_gestalo_compras_detalle AS d
                       WHERE d.idEmpresa = u.idEmpresa AND d.idCompra = ?
                         AND d.idDetalleCompra = u.idDetalleCompra
                   )
                 ORDER BY u.idUnidad LIMIT ? FOR UPDATE',
                [$idEmpresa, $linea['idArticulo'], $sustitucion['idAlmacen'], $idCompra],
                (int) $sustitucion['cantidad'],
                $idDetalleCompra,
                true
            );
        }
    }
}

