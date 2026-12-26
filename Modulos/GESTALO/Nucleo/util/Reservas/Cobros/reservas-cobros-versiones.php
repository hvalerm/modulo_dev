<?php
function gestaloCobrosLeerDetalleLegado(PDO $pdo, int $empresa, array $reserva): array
{
    if (!is_string($reserva['previstoCheckIn'] ?? null)
        || !is_string($reserva['previstoCheckOut'] ?? null)
        || !is_string($reserva['zonaHoraria'] ?? null)
        || !is_string($reserva['monedaReserva'] ?? null)
        || !is_string($reserva['precioNoche'] ?? null)
        || !is_string($reserva['totalReserva'] ?? null)
        || !preg_match('/\A[A-Z]{3}\z/', $reserva['monedaReserva'])) {
        throw new DomainException('Faltan fechas, zona horaria, moneda o importes comprobables; no se puede crear el original financiero.');
    }
    $fechas = gestaloFechasNochesReserva(
        $reserva['previstoCheckIn'],
        $reserva['previstoCheckOut'],
        $reserva['zonaHoraria']
    );
    $stmt = $pdo->prepare(
        'SELECT fecha, precioNoche FROM vw_gestalo_estancias_noches
         WHERE idEmpresa = ? AND idEstancia = ? ORDER BY fecha'
    );
    $stmt->execute([$empresa, (int) $reserva['idEstancia']]);
    $noches = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
        $fecha = (string) $fila['fecha'];
        if (isset($noches[$fecha])) {
            throw new DomainException('El detalle antiguo contiene noches duplicadas que no pueden copiarse sin pérdida.');
        }
        $noches[$fecha] = gestaloImporte(gestaloCentavos((string) $fila['precioNoche']));
    }
    $fechasOrdenadas = array_keys($noches);
    sort($fechasOrdenadas);
    if ($fechasOrdenadas !== $fechas) {
        throw new DomainException('El detalle de noches no coincide exactamente con las fechas previstas; el dato histórico queda sin verificar.');
    }
    $cargos = gestaloCargosExtraReserva($pdo, $empresa, (int) $reserva['idEstancia']);
    $total = 0;
    foreach ($noches as $importe) {
        $centavos = gestaloCentavos($importe);
        if ($centavos > 999999999999999 - $total) {
            throw new DomainException('El detalle financiero excede el máximo permitido.');
        }
        $total += $centavos;
    }
    foreach ($cargos as &$cargo) {
        foreach ($cargo['noches'] as $fecha) {
            if (!array_key_exists($fecha, $noches)) {
                throw new DomainException('Un cargo antiguo no corresponde a una noche prevista comprobable.');
            }
            $importe = gestaloCentavos((string) $cargo['importe']);
            if ($importe > 999999999999999 - $total) {
                throw new DomainException('El detalle financiero excede el máximo permitido.');
            }
            $total += $importe;
        }
    }
    unset($cargo);
    if ($total !== gestaloCentavos($reserva['totalReserva'])) {
        throw new DomainException('El detalle de noches y cargos no coincide con el total reservado; no se inferirán datos históricos.');
    }
    return ['noches' => $noches, 'cargos' => $cargos, 'fechas' => $fechas];
}

function gestaloCobrosUltimaVersion(PDO $pdo, int $empresa, int $idEstancia, bool $bloquear = false): ?array
{
    $stmt = $pdo->prepare(
        'SELECT v.* FROM vw_gestalo_cobro_versiones v
         INNER JOIN vw_gestalo_cobro_versiones_cerradas c
           ON c.idEmpresa = v.idEmpresa AND c.idEstancia = v.idEstancia AND c.version = v.version
         WHERE v.idEmpresa = ? AND v.idEstancia = ?
         ORDER BY v.version DESC LIMIT 1'
        . ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '')
    );
    $stmt->execute([$empresa, $idEstancia]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    return $fila === false ? null : $fila;
}

function gestaloCobrosSiguienteVersion(PDO $pdo, int $empresa, int $idEstancia): int
{
    $abiertas = $pdo->prepare(
        'SELECT COUNT(*) FROM vw_gestalo_cobro_versiones v
         LEFT JOIN vw_gestalo_cobro_versiones_cerradas c
           ON c.idEmpresa = v.idEmpresa AND c.idEstancia = v.idEstancia AND c.version = v.version
         WHERE v.idEmpresa = ? AND v.idEstancia = ? AND c.version IS NULL'
    );
    $abiertas->execute([$empresa, $idEstancia]);
    if ((int) $abiertas->fetchColumn() !== 0) {
        throw new DomainException('Existe una versión financiera sin cerrar; requiere revisión antes de continuar.');
    }
    $stmt = $pdo->prepare(
        'SELECT COALESCE(MAX(version), -1) FROM vw_gestalo_cobro_versiones
         WHERE idEmpresa = ? AND idEstancia = ?'
    );
    $stmt->execute([$empresa, $idEstancia]);
    $ultima = (int) $stmt->fetchColumn();
    if ($ultima >= PHP_INT_MAX) {
        throw new DomainException('Se alcanzó el límite de versiones de la reserva.');
    }
    return $ultima + 1;
}

function gestaloCobrosGuardarVersion(PDO $pdo, int $empresa, int $idEstancia, array $version): int
{
    $cuenta = gestaloCobrosCuentaActual();
    $clase = $version['clase'] ?? null;
    if (!in_array($clase, ['original', 'base_actual', 'edicion', 'seleccion'], true)) {
        throw new InvalidArgumentException('La clase de versión financiera no es válida.');
    }
    $noches = array_values($version['noches'] ?? []);
    $cargos = array_values($version['cargos'] ?? []);
    if ($clase === 'seleccion' && (empty($version['detalleCompleto']) || $noches === [])) {
        throw new DomainException('Una selección de cobro debe guardar noches completas.');
    }
    foreach ($noches as $noche) {
        if (!is_array($noche)
            || !is_string($noche['fecha'] ?? null)
            || !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $noche['fecha'])
            || !is_string($noche['zonaHoraria'] ?? null)
            || !in_array($noche['decisionZona'] ?? null, ['base', 'sin_cambio', 'adaptada', 'conservada', 'nueva', 'desconocida'], true)
            || !in_array($noche['cobrarBase'] ?? null, [null, 0, 1, '0', '1'], true)
            || (($noche['versionOrigen'] ?? null) === null) !== (($noche['numeroNocheOrigen'] ?? null) === null)) {
            throw new DomainException('Una noche de la versión financiera tiene datos incompletos o inválidos.');
        }
        if ($clase === 'seleccion'
            && (!in_array((string) $noche['cobrarBase'], ['0', '1'], true)
                || ((string) $noche['cobrarBase'] === '1' && ($noche['precioBase'] ?? null) === null))) {
            throw new DomainException('La selección de noches contiene una decisión o tarifa desconocida.');
        }
    }
    $cantidadNoches = count($noches);
    foreach ($cargos as $cargo) {
        $seleccionNoches = $cargo['noches'] ?? null;
        if (!is_array($seleccionNoches)
            || array_keys($seleccionNoches) !== ($cantidadNoches > 0 ? range(1, $cantidadNoches) : [])) {
            throw new DomainException('Cada cargo debe incluir una decisión para todas las noches de la versión.');
        }
        foreach ($seleccionNoches as $seleccionNoche) {
            if (!in_array($seleccionNoche, [null, 0, 1, '0', '1'], true)
                || ($clase === 'seleccion' && !in_array((string) $seleccionNoche, ['0', '1'], true))) {
                throw new DomainException('Un cargo contiene una decisión de noche inválida o desconocida.');
            }
        }
    }
    $numero = gestaloCobrosSiguienteVersion($pdo, $empresa, $idEstancia);
    foreach ($noches as $noche) {
        $origen = $noche['versionOrigen'] ?? null;
        if ($origen !== null && (int) $origen >= $numero) {
            throw new DomainException('Una noche no puede tener como origen esta versión o una posterior.');
        }
    }
    $cabecera = $version['cabecera'] ?? [];
    $detalleCompleto = !empty($version['detalleCompleto']) ? 1 : 0;
    $stmt = $pdo->prepare(
        'INSERT INTO vw_gestalo_cobro_versiones
         (idEmpresa, idEstancia, version, clase, estado, detalleCompleto, idAlojamiento,
          nombreAlojamiento, zonaHoraria, previstoCheckIn, previstoCheckOut, checkIn,
          checkOut, moneda, precioReservado, totalReservado, baseCobro,
          tarifaNochesNuevas, idCuenta, motivo)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $empresa, $idEstancia, $numero, $clase, $cabecera['estado'],
        $detalleCompleto, $cabecera['idAlojamiento'], $cabecera['nombreAlojamiento'],
        $cabecera['zonaHoraria'], $cabecera['previstoCheckIn'], $cabecera['previstoCheckOut'],
        $cabecera['checkIn'], $cabecera['checkOut'], $cabecera['moneda'],
        $cabecera['precioReservado'], $cabecera['totalReservado'],
        $cabecera['baseCobro'], $cabecera['tarifaNochesNuevas'], $cuenta,
        mb_substr((string) ($version['motivo'] ?? 'Registro financiero de reserva'), 0, 500, 'UTF-8'),
    ]);

    $insertarNoche = $pdo->prepare(
        'INSERT INTO vw_gestalo_cobro_noches
         (idEmpresa, idEstancia, version, numeroNoche, fecha, zonaHoraria,
          decisionZona, precioBase, cobrarBase, versionOrigen, numeroNocheOrigen)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($version['noches'] ?? [] as $indice => $noche) {
        $insertarNoche->execute([
            $empresa, $idEstancia, $numero, $indice + 1, $noche['fecha'],
            $noche['zonaHoraria'], $noche['decisionZona'], $noche['precioBase'],
            $noche['cobrarBase'], $noche['versionOrigen'], $noche['numeroNocheOrigen'],
        ]);
    }
    $insertarCargo = $pdo->prepare(
        'INSERT INTO vw_gestalo_cobro_cargos
         (idEmpresa, idEstancia, version, numeroCargo, idCargoExtraOriginal, descripcion, importeNoche)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $insertarCargoNoche = $pdo->prepare(
        'INSERT INTO vw_gestalo_cobro_cargos_noches
         (idEmpresa, idEstancia, version, numeroCargo, numeroNoche, cobrar)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    foreach ($version['cargos'] ?? [] as $indice => $cargo) {
        $numeroCargo = $indice + 1;
        $insertarCargo->execute([
            $empresa, $idEstancia, $numero, $numeroCargo, $cargo['idCargoExtraOriginal'],
            $cargo['descripcion'], $cargo['importeNoche'],
        ]);
        foreach ($cargo['noches'] as $numeroNoche => $cobrar) {
            $insertarCargoNoche->execute([
                $empresa, $idEstancia, $numero, $numeroCargo, $numeroNoche, $cobrar,
            ]);
        }
    }
    $cierre = $pdo->prepare(
        'INSERT INTO vw_gestalo_cobro_versiones_cerradas (idEmpresa, idEstancia, version) VALUES (?, ?, ?)'
    );
    $cierre->execute([$empresa, $idEstancia, $numero]);
    return $numero;
}

function gestaloCobrosCabeceraReserva(array $reserva, ?string $estado = null): array
{
    return [
        'estado' => $estado ?? $reserva['estado'],
        'idAlojamiento' => (int) $reserva['idAlojamiento'],
        'nombreAlojamiento' => mb_substr((string) $reserva['nombreAlojamiento'], 0, 100, 'UTF-8'),
        'zonaHoraria' => (string) $reserva['zonaHoraria'],
        'previstoCheckIn' => $reserva['previstoCheckIn'],
        'previstoCheckOut' => $reserva['previstoCheckOut'],
        'checkIn' => $reserva['checkIn'],
        'checkOut' => $reserva['checkOut'],
        'moneda' => $reserva['monedaReserva'],
        'precioReservado' => $reserva['precioNoche'],
        'totalReservado' => $reserva['totalReserva'],
        'baseCobro' => null,
        'tarifaNochesNuevas' => null,
    ];
}

function gestaloCobrosVersionOriginal(PDO $pdo, int $empresa, array $reserva): int
{
    $existente = $pdo->prepare(
        'SELECT version FROM vw_gestalo_cobro_versiones
         WHERE idEmpresa = ? AND idEstancia = ? AND clase = \'original\' LIMIT 1'
    );
    $existente->execute([$empresa, (int) $reserva['idEstancia']]);
    if ($existente->fetchColumn() !== false) {
        throw new DomainException('La reserva ya tiene una versión original; no se repetirá la captura.');
    }
    $detalle = gestaloCobrosLeerDetalleLegado($pdo, $empresa, $reserva);
    $noches = [];
    foreach ($detalle['noches'] as $fecha => $importe) {
        $noches[] = [
            'fecha' => $fecha, 'zonaHoraria' => $reserva['zonaHoraria'],
            'decisionZona' => 'base', 'precioBase' => $importe,
            'cobrarBase' => null, 'versionOrigen' => null, 'numeroNocheOrigen' => null,
        ];
    }
    $cargos = [];
    foreach ($detalle['cargos'] as $cargo) {
        $cobrar = [];
        foreach (array_keys($detalle['noches']) as $indice => $_fecha) {
            $cobrar[$indice + 1] = null;
        }
        $cargos[] = [
            'idCargoExtraOriginal' => $cargo['id'],
            'descripcion' => $cargo['descripcion'],
            'importeNoche' => $cargo['importe'],
            'noches' => $cobrar,
        ];
    }
    return gestaloCobrosGuardarVersion($pdo, $empresa, (int) $reserva['idEstancia'], [
        'clase' => 'original', 'detalleCompleto' => true,
        'cabecera' => gestaloCobrosCabeceraReserva($reserva),
        'noches' => $noches, 'cargos' => $cargos,
        'motivo' => 'Captura comprobada inmediatamente antes de confirmar la reserva',
    ]);
}

