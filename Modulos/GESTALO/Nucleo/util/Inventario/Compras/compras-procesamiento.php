<?php
function gestaloProcesarCompra(
    PDO $pdo,
    int $idEmpresa,
    int $idCuenta,
    array $confirmado,
    string $nombreEmpresa
): array {
    if ($idEmpresa < 1 || $idCuenta < 1
        || !isset($confirmado['datos'], $confirmado['antes'], $confirmado['detalles'])) {
        throw new InvalidArgumentException('Los datos confirmados de la compra no son válidos.');
    }
    $operacion = $confirmado['datos']['operacion'] ?? null;
    if ($operacion === 'recibir') {
        $resultado = gestaloRegistrarMovimientoInventario(
            $pdo,
            $idEmpresa,
            $idCuenta,
            $confirmado,
            $nombreEmpresa
        );
        return $resultado + [
            'operacion' => 'recibir',
            'idCompra' => (string) $confirmado['antes']['idCompra'],
        ];
    }
    if (!in_array($operacion, ['crear', 'editar', 'ordenar', 'cancelar'], true)) {
        throw new InvalidArgumentException('La operación de compra no es válida.');
    }

    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $idCompra = isset($confirmado['datos']['idCompra'])
            ? (int) $confirmado['datos']['idCompra'] : 0;
        if ($idCompra > 0) {
            $stmt = $pdo->prepare(
                'SELECT idCompra FROM vw_gestalo_compras
                 WHERE idEmpresa = ? AND idCompra = ? FOR UPDATE'
            );
            $stmt->execute([$idEmpresa, $idCompra]);
            if ($stmt->fetchColumn() === false) {
                throw new DomainException('La compra ya no está disponible.');
            }
        }
        $actual = gestaloPrepararDatosCompra(
            $pdo,
            $idEmpresa,
            $nombreEmpresa,
            $confirmado['datos']
        );
        if ($actual['datos'] !== $confirmado['datos']
            || $actual['antes'] !== $confirmado['antes']
            || $actual['detalles'] !== $confirmado['detalles']) {
            throw new DomainException('La compra cambió desde la confirmación. Revisa y solicita nuevamente la acción.');
        }
        if ($actual['sinCambios']) {
            $pdo->commit();
            return ['operacion' => $operacion, 'idCompra' => $idCompra, 'sinCambios' => true];
        }

        if ($operacion === 'crear') {
            $datos = $actual['datos'];
            $stmt = $pdo->prepare(
                'INSERT INTO vw_gestalo_compras
                    (idEmpresa, idProveedor, idAlmacenDestino, fechaCompra, moneda, estado, observaciones)
                 VALUES (?, ?, ?, ?, ?, \'borrador\', ?)'
            );
            $stmt->execute([
                $idEmpresa,
                $datos['idProveedor'],
                $datos['idAlmacenDestino'],
                $datos['fechaCompra'],
                $datos['moneda'],
                $datos['observaciones'] !== '' ? $datos['observaciones'] : null,
            ]);
            $idCompra = (int) $pdo->lastInsertId();
            if ($idCompra < 1) {
                throw new RuntimeException('No se pudo obtener el identificador de la compra.');
            }
            $insertar = $pdo->prepare(
                'INSERT INTO vw_gestalo_compras_detalle
                    (idEmpresa, idCompra, idArticulo, cantidadSolicitada, costoUnitario, fechaVencimiento)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            foreach ($datos['lineas'] as $linea) {
                $insertar->execute([
                    $idEmpresa,
                    $idCompra,
                    $linea['idArticulo'],
                    $linea['cantidadSolicitada'],
                    $linea['costoUnitario'],
                    $linea['fechaVencimiento'] !== '' ? $linea['fechaVencimiento'] : null,
                ]);
            }
        } elseif ($operacion === 'editar') {
            $datos = $actual['datos'];
            $stmt = $pdo->prepare(
                'UPDATE vw_gestalo_compras
                 SET idProveedor = ?, idAlmacenDestino = ?, fechaCompra = ?, moneda = ?, observaciones = ?
                 WHERE idEmpresa = ? AND idCompra = ? AND estado = \'borrador\''
            );
            $stmt->execute([
                $datos['idProveedor'],
                $datos['idAlmacenDestino'],
                $datos['fechaCompra'],
                $datos['moneda'],
                $datos['observaciones'] !== '' ? $datos['observaciones'] : null,
                $idEmpresa,
                $idCompra,
            ]);
            $actuales = array_column($actual['antes']['lineas'], null, 'idDetalleCompra');
            $actualizar = $pdo->prepare(
                'UPDATE vw_gestalo_compras_detalle
                 SET idArticulo = ?, cantidadSolicitada = ?, costoUnitario = ?, fechaVencimiento = ?
                 WHERE idEmpresa = ? AND idCompra = ? AND idDetalleCompra = ?'
            );
            $insertar = $pdo->prepare(
                'INSERT INTO vw_gestalo_compras_detalle
                    (idEmpresa, idCompra, idArticulo, cantidadSolicitada, costoUnitario, fechaVencimiento)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            foreach ($datos['lineas'] as $linea) {
                $parametros = [
                    $linea['idArticulo'],
                    $linea['cantidadSolicitada'],
                    $linea['costoUnitario'],
                    $linea['fechaVencimiento'] !== '' ? $linea['fechaVencimiento'] : null,
                ];
                if ($linea['idDetalleCompra'] !== '') {
                    $actualizar->execute([
                        ...$parametros,
                        $idEmpresa,
                        $idCompra,
                        $linea['idDetalleCompra'],
                    ]);
                    unset($actuales[$linea['idDetalleCompra']]);
                } else {
                    $insertar->execute([
                        $idEmpresa,
                        $idCompra,
                        ...$parametros,
                    ]);
                }
            }
            foreach ($datos['eliminarDetalleCompra'] as $idDetalle) {
                if (!isset($actuales[$idDetalle])) {
                    throw new DomainException('Un artículo que intentas quitar ya no pertenece a la compra.');
                }
                $stmt = $pdo->prepare(
                    'DELETE FROM vw_gestalo_compras_detalle
                     WHERE idEmpresa = ? AND idCompra = ? AND idDetalleCompra = ?'
                );
                $stmt->execute([$idEmpresa, $idCompra, $idDetalle]);
                if ($stmt->rowCount() !== 1) {
                    throw new DomainException('No se pudo quitar un artículo de la compra.');
                }
                unset($actuales[$idDetalle]);
            }
        } elseif ($operacion === 'ordenar') {
            $stmt = $pdo->prepare(
                'UPDATE vw_gestalo_compras SET estado = \'ordenada\'
                 WHERE idEmpresa = ? AND idCompra = ? AND estado = \'borrador\''
            );
            $stmt->execute([$idEmpresa, $idCompra]);
            if ($stmt->rowCount() !== 1) {
                throw new DomainException('La compra cambió y no se pudo ordenar.');
            }
        } else {
            if ($actual['datos']['manejoRecibido'] === 'devolver') {
                $planDevolucion = $actual['datos']['planDevolucion'] ?? null;
                if (!is_array($planDevolucion)) {
                    throw new DomainException('No se pudo validar el plan de devolución. No se canceló la compra.');
                }
                gestaloRetirarUnidadesDevolucionCompra(
                    $pdo,
                    $idEmpresa,
                    $idCompra,
                    $idCuenta,
                    $planDevolucion
                );
            }
            $stmt = $pdo->prepare(
                'UPDATE vw_gestalo_compras SET estado = \'cancelada\'
                 WHERE idEmpresa = ? AND idCompra = ? AND estado IN (\'borrador\', \'ordenada\', \'recibida\')'
            );
            $stmt->execute([$idEmpresa, $idCompra]);
            if ($stmt->rowCount() !== 1) {
                throw new DomainException('La compra cambió y no se pudo cancelar.');
            }
        }
        gestaloRegistrarEventoCompra(
            $pdo,
            $idEmpresa,
            $idCompra,
            $idCuenta,
            match ($operacion) {
                'crear' => 'creada',
                'editar' => 'editada',
                'ordenar' => 'ordenada',
                'cancelar' => 'cancelada',
            }
        );
        $pdo->commit();
        return ['operacion' => $operacion, 'idCompra' => $idCompra, 'sinCambios' => false];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
