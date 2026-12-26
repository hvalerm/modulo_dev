<?php
function gestaloFechasNochesReserva(?string $entrada, ?string $salida, ?string $zonaHoraria): array
{
    $desde = gestaloFechaSqlReserva($entrada);
    $hasta = gestaloFechaSqlReserva($salida);
    if ($desde === null || $hasta === null || $hasta <= $desde || $zonaHoraria === null
        || !in_array($zonaHoraria, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
        throw new DomainException('No se puede recalcular el total sin fechas previstas y zona horaria válidas.');
    }
    $zona = new DateTimeZone($zonaHoraria);
    $inicio = new DateTimeImmutable($desde->setTimezone($zona)->format('Y-m-d'), new DateTimeZone('UTC'));
    $fin = new DateTimeImmutable($hasta->setTimezone($zona)->format('Y-m-d'), new DateTimeZone('UTC'));
    if ($fin <= $inicio) {
        throw new DomainException('La salida prevista debe ser en una fecha posterior a la entrada.');
    }
    $fechas = [];
    foreach (new DatePeriod($inicio, new DateInterval('P1D'), $fin) as $fecha) {
        $fechas[] = $fecha->format('Y-m-d');
    }
    return $fechas;
}

function gestaloNochesGuardadasReserva(PDO $pdo, int $empresa, array $actual): array
{
    $anteriores = gestaloFechasNochesReserva($actual['previstoCheckIn'], $actual['previstoCheckOut'], $actual['zonaHoraria']);
    $stmt = $pdo->prepare(
        'SELECT fecha, precioNoche FROM vw_gestalo_estancias_noches WHERE idEmpresa = ? AND idEstancia = ? ORDER BY fecha'
        . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' && $pdo->inTransaction() ? ' FOR UPDATE' : '')
    );
    $stmt->execute([$empresa, $actual['idEstancia']]);
    $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $guardadas = [];
    foreach ($filas as $fila) {
        $guardadas[$fila['fecha']] = gestaloImporte(gestaloCentavos((string) $fila['precioNoche']));
    }
    $persistidas = $guardadas !== [];
    if (!$persistidas) {
        $precio = gestaloImporte(gestaloCentavos((string) $actual['precioNoche']));
        $guardadas = array_fill_keys($anteriores, $precio);
    }
    if (array_keys($guardadas) !== $anteriores) {
        throw new DomainException('El detalle de noches no coincide con las fechas de la reserva. Contacta al administrador.');
    }
    $cargos = gestaloCargosExtraReserva($pdo, $empresa, (int) $actual['idEstancia']);
    $totalAnterior = array_sum(array_map('gestaloCentavos', $guardadas));
    foreach ($cargos as $cargo) {
        foreach ($cargo['noches'] as $fecha) {
            if (!isset($guardadas[$fecha])) {
                throw new DomainException('Un cargo extra corresponde a una noche ajena a la reserva. Contacta al administrador.');
            }
            $importe = gestaloCentavos($cargo['importe']);
            if ($importe > 999999999999999 - $totalAnterior) {
                throw new DomainException('El total de la reserva supera el máximo permitido.');
            }
            $totalAnterior += $importe;
        }
    }
    if ($totalAnterior !== gestaloCentavos((string) $actual['totalReserva'])) {
        throw new DomainException('El detalle de noches no coincide con el total de la reserva. Contacta al administrador.');
    }
    return ['persistidas' => $persistidas, 'noches' => $guardadas, 'cargos' => $cargos];
}

function gestaloCargosExtraReserva(PDO $pdo, int $empresa, int $idEstancia): array
{
    $stmt = $pdo->prepare(
        'SELECT c.idCargoExtra, c.importeNoche, c.descripcion, n.fecha
         FROM vw_gestalo_estancias_cargos_extra c
         LEFT JOIN vw_gestalo_estancias_cargos_extra_noches n
           ON n.idEmpresa = c.idEmpresa AND n.idEstancia = c.idEstancia AND n.idCargoExtra = c.idCargoExtra
         WHERE c.idEmpresa = ? AND c.idEstancia = ?
         ORDER BY c.idCargoExtra, n.fecha'
    );
    $stmt->execute([$empresa, $idEstancia]);
    $cargos = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
        $id = (int) $fila['idCargoExtra'];
        if (!isset($cargos[$id])) {
            $cargos[$id] = [
                'id' => $id, 'importe' => gestaloImporte(gestaloCentavos((string) $fila['importeNoche'])),
                'descripcion' => $fila['descripcion'], 'noches' => [],
            ];
        }
        if ($fila['fecha'] !== null) {
            $cargos[$id]['noches'][] = $fila['fecha'];
        }
    }
    foreach ($cargos as $cargo) {
        if ($cargo['noches'] === [] || gestaloCentavos($cargo['importe']) <= 0) {
            throw new DomainException('El detalle de cargos extra no es válido. Contacta al administrador.');
        }
    }
    return array_values($cargos);
}

function gestaloAcompanantesReserva(PDO $pdo, int $empresa, int $idEstancia): array
{
    $stmt = $pdo->prepare(
        'SELECT h.idHuesped, h.nombres, h.apellidos, h.tipoDocumento, h.numeroDocumento, h.vetado
         FROM vw_gestalo_estancias_acompanantes a
         INNER JOIN vw_gestalo_huespedes h ON h.idEmpresa = a.idEmpresa AND h.idHuesped = a.idHuesped
         WHERE a.idEmpresa = ? AND a.idEstancia = ?
         ORDER BY h.apellidos, h.nombres, h.idHuesped'
    );
    $stmt->execute([$empresa, $idEstancia]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

