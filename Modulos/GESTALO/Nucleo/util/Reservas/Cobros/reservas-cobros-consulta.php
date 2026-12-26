<?php
function gestaloCobrosDetalleVersion(PDO $pdo, int $empresa, int $idEstancia, int $version): array
{
    $nochesStmt = $pdo->prepare(
        'SELECT numeroNoche, fecha, zonaHoraria, decisionZona, precioBase, cobrarBase,
                versionOrigen, numeroNocheOrigen
         FROM vw_gestalo_cobro_noches
         WHERE idEmpresa = ? AND idEstancia = ? AND version = ?
         ORDER BY numeroNoche'
    );
    $nochesStmt->execute([$empresa, $idEstancia, $version]);
    $noches = $nochesStmt->fetchAll(PDO::FETCH_ASSOC);
    $cargosStmt = $pdo->prepare(
        'SELECT numeroCargo, idCargoExtraOriginal, descripcion, importeNoche
         FROM vw_gestalo_cobro_cargos
         WHERE idEmpresa = ? AND idEstancia = ? AND version = ?
         ORDER BY numeroCargo'
    );
    $cargosStmt->execute([$empresa, $idEstancia, $version]);
    $cargos = $cargosStmt->fetchAll(PDO::FETCH_ASSOC);
    $cargosNochesStmt = $pdo->prepare(
        'SELECT numeroCargo, numeroNoche, cobrar
         FROM vw_gestalo_cobro_cargos_noches
         WHERE idEmpresa = ? AND idEstancia = ? AND version = ?
         ORDER BY numeroCargo, numeroNoche'
    );
    $cargosNochesStmt->execute([$empresa, $idEstancia, $version]);
    $porCargo = [];
    foreach ($cargosNochesStmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
        $porCargo[(int) $fila['numeroCargo']][(int) $fila['numeroNoche']] = $fila['cobrar'];
    }
    foreach ($cargos as &$cargo) {
        $cargo['noches'] = $porCargo[(int) $cargo['numeroCargo']] ?? [];
    }
    unset($cargo);
    return ['noches' => $noches, 'cargos' => $cargos];
}

function gestaloCobrosTotalVersionSeleccion(array $detalle): ?string
{
    $total = 0;
    foreach ($detalle['noches'] as $noche) {
        $seleccionado = (string) ($noche['cobrarBase'] ?? '');
        if (!in_array($seleccionado, ['0', '1'], true)
            || ($seleccionado === '1' && $noche['precioBase'] === null)) {
            return null;
        }
        if ($seleccionado === '1') {
            $importe = gestaloCentavos((string) $noche['precioBase']);
            if ($importe > 999999999999999 - $total) {
                throw new DomainException('El total aplicable supera el máximo permitido.');
            }
            $total += $importe;
        }
    }
    foreach ($detalle['cargos'] as $cargo) {
        foreach ($cargo['noches'] as $cobrar) {
            if (!in_array((string) $cobrar, ['0', '1'], true)) return null;
            if ((string) $cobrar === '1') {
                $importe = gestaloCentavos((string) $cargo['importeNoche']);
                if ($importe > 999999999999999 - $total) {
                    throw new DomainException('El total aplicable supera el máximo permitido.');
                }
                $total += $importe;
            }
        }
    }
    return gestaloImporte($total);
}

function gestaloCobrosUltimoAcumulado(PDO $pdo, int $empresa, int $idEstancia): ?array
{
    $stmt = $pdo->prepare(
        'SELECT revision, importe, moneda FROM vw_gestalo_cobro_acumulados
         WHERE idEmpresa = ? AND idEstancia = ? ORDER BY revision DESC LIMIT 1'
    );
    $stmt->execute([$empresa, $idEstancia]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    return $fila === false ? null : $fila;
}

function gestaloCobrosResolucionesVigentes(PDO $pdo, int $empresa, int $idEstancia): array
{
    $stmt = $pdo->prepare(
        'SELECT r.idResolucion, r.tipo, r.moneda, h.revision, h.importe,
                h.revisionCompromiso, h.numeroCompromiso, h.tipoVinculoCompromiso
         FROM vw_gestalo_cobro_resoluciones r
         INNER JOIN vw_gestalo_cobro_resoluciones_historial h
           ON h.idEmpresa = r.idEmpresa AND h.idEstancia = r.idEstancia
          AND h.idResolucion = r.idResolucion
         WHERE r.idEmpresa = ? AND r.idEstancia = ?
           AND h.revision = (
               SELECT MAX(h2.revision)
               FROM vw_gestalo_cobro_resoluciones_historial h2
               WHERE h2.idEmpresa = r.idEmpresa AND h2.idEstancia = r.idEstancia
                 AND h2.idResolucion = r.idResolucion
           )
         ORDER BY r.idResolucion'
    );
    $stmt->execute([$empresa, $idEstancia]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloCobrosUltimaLiquidacion(PDO $pdo, int $empresa, int $idEstancia): ?array
{
    $stmt = $pdo->prepare(
        'SELECT l.* FROM vw_gestalo_cobro_liquidaciones l
         INNER JOIN vw_gestalo_cobro_liquidaciones_cerradas c
           ON c.idEmpresa = l.idEmpresa AND c.idEstancia = l.idEstancia AND c.revision = l.revision
         WHERE l.idEmpresa = ? AND l.idEstancia = ?
         ORDER BY l.revision DESC LIMIT 1'
    );
    $stmt->execute([$empresa, $idEstancia]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    return $fila === false ? null : $fila;
}

function gestaloCobrosResumen(PDO $pdo, int $empresa, array $reserva): array
{
    $idEstancia = (int) $reserva['idEstancia'];
    $version = gestaloCobrosUltimaVersion($pdo, $empresa, $idEstancia);
    $liquidacion = gestaloCobrosUltimaLiquidacion($pdo, $empresa, $idEstancia);
    $total = null;
    if (in_array($reserva['estado'], ['cancelada', 'anulada'], true)) {
        if ($liquidacion !== null && $liquidacion['cargoAplicable'] !== null) {
            $total = (string) $liquidacion['cargoAplicable'];
        }
    } elseif ($version !== null && $version['clase'] === 'original' && $reserva['estado'] === 'en curso'
        && (int) $version['detalleCompleto'] === 1) {
        $total = (string) $version['totalReservado'];
    } elseif ($version !== null && $version['clase'] === 'seleccion' && (int) $version['detalleCompleto'] === 1) {
        $total = gestaloCobrosTotalVersionSeleccion(
            gestaloCobrosDetalleVersion($pdo, $empresa, $idEstancia, (int) $version['version'])
        );
    } elseif ($liquidacion !== null && $liquidacion['tipoEvento'] === 'reversion_anulacion') {
        $base = $version !== null && $version['clase'] === 'seleccion'
            ? gestaloCobrosTotalVersionSeleccion(
                gestaloCobrosDetalleVersion($pdo, $empresa, $idEstancia, (int) $version['version'])
            )
            : null;
        if ($base !== null) {
            $adicional = 0;
            $compromisos = $pdo->prepare(
                'SELECT importeAcordado FROM vw_gestalo_cobro_liquidacion_compromisos
                 WHERE idEmpresa = ? AND idEstancia = ? AND revision = ?
                   AND tipoCompromiso = \'cargo\' AND decisionReversion = \'sumar_estancia\''
            );
            $compromisos->execute([$empresa, $idEstancia, (int) $liquidacion['revision']]);
            foreach ($compromisos->fetchAll(PDO::FETCH_COLUMN) as $importe) {
                $valor = gestaloCentavos((string) $importe);
                if ($valor > 999999999999999 - $adicional) {
                    throw new DomainException('El cargo de la reversión supera el máximo permitido.');
                }
                $adicional += $valor;
            }
            $baseCentavos = gestaloCentavos($base);
            if ($adicional <= 999999999999999 - $baseCentavos) {
                $total = gestaloImporte($baseCentavos + $adicional);
            }
        }
    }
    $acumulado = gestaloCobrosUltimoAcumulado($pdo, $empresa, $idEstancia);
    $resoluciones = gestaloCobrosResolucionesVigentes($pdo, $empresa, $idEstancia);
    $donativos = [];
    $devoluciones = [];
    foreach ($resoluciones as $resolucion) {
        if ($resolucion['tipo'] === 'donativo') $donativos[] = (string) $resolucion['importe'];
        if ($resolucion['tipo'] === 'devolucion') $devoluciones[] = (string) $resolucion['importe'];
    }
    $saldo = gestaloSaldoCobroReserva($acumulado['importe'] ?? null, $total, $donativos, $devoluciones);
    return [
        'version' => $version, 'liquidacion' => $liquidacion, 'acumulado' => $acumulado,
        'resoluciones' => $resoluciones, 'totalAplicable' => $total, 'saldo' => $saldo,
    ];
}
