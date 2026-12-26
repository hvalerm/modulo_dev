<?php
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
