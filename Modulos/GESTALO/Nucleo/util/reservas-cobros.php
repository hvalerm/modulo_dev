<?php
require_once __DIR__ . '/importes.php';

function gestaloCobrosCuentaActual(): int
{
    $cuenta = filter_var($_SESSION['usuario_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($cuenta === false) {
        throw new DomainException('No se pudo identificar la cuenta de la sesión para registrar el historial financiero.');
    }
    return (int) $cuenta;
}

function gestaloCobrosIniciarTransaccion(PDO $pdo): void
{
    if ($pdo->inTransaction()) {
        throw new LogicException('El flujo financiero debe controlar su propia transacción.');
    }
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
    }
    $pdo->beginTransaction();
}

function gestaloCobrosBloquearReserva(
    PDO $pdo,
    int $empresa,
    int $idEstancia,
    ?int $idAlojamiento = null
): array {
    if (!$pdo->inTransaction()) {
        throw new LogicException('El bloqueo financiero requiere una transacción activa.');
    }
    gestaloBloquearEmpresa($pdo, $empresa);
    if ($idAlojamiento === null) {
        $consulta = $pdo->prepare(
            'SELECT idAlojamiento FROM vw_gestalo_estancias WHERE idEmpresa = ? AND idEstancia = ?'
        );
        $consulta->execute([$empresa, $idEstancia]);
        $idAlojamiento = $consulta->fetchColumn();
        if ($idAlojamiento === false) {
            throw new DomainException('La reserva no existe o no pertenece a esta empresa.');
        }
        $idAlojamiento = (int) $idAlojamiento;
    }
    $alojamiento = $pdo->prepare(
        'SELECT idAlojamiento, idEmpresa, idInmueble, nombreAlojamiento
         FROM vw_gestalo_alojamientos WHERE idEmpresa = ? AND idAlojamiento = ?'
        . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '')
    );
    $alojamiento->execute([$empresa, $idAlojamiento]);
    $alojamientoActual = $alojamiento->fetch(PDO::FETCH_ASSOC);
    if ($alojamientoActual === false) {
        throw new DomainException('El alojamiento asociado no existe o no pertenece a esta empresa.');
    }
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $reservas = $pdo->prepare(
            'SELECT idEstancia FROM vw_gestalo_estancias
             WHERE idEmpresa = ? AND idAlojamiento = ? ORDER BY idEstancia FOR UPDATE'
        );
        $reservas->execute([$empresa, $idAlojamiento]);
        $reservas->fetchAll(PDO::FETCH_COLUMN);
    }
    $reserva = gestaloBuscarReserva($pdo, $empresa, $idEstancia, true);
    if ($reserva === null || (int) $reserva['idAlojamiento'] !== $idAlojamiento) {
        throw new DomainException('La reserva o su alojamiento cambiaron. Vuelve a revisar la operación.');
    }
    return $reserva;
}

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

function gestaloCobrosPrepararSeleccionConfirmacion(
    PDO $pdo,
    int $empresa,
    array $reserva,
    array $entrada
): array {
    $baseCobro = $entrada['baseCobro'] ?? 'previstas';
    if (!in_array($baseCobro, ['previstas', 'confirmadas'], true)) {
        throw new InvalidArgumentException('Elige si se cobrarán las noches previstas o las confirmadas.');
    }
    $checkIn = $entrada['checkIn'] ?? $reserva['previstoCheckIn'];
    $checkOut = $entrada['checkOut'] ?? $reserva['previstoCheckOut'];
    if (!is_string($checkIn) || !is_string($checkOut)
        || $checkOut <= $checkIn
        || gestaloFechaSqlReserva($checkIn) === null || gestaloFechaSqlReserva($checkOut) === null) {
        throw new InvalidArgumentException('Las fechas confirmadas deben ser completas y válidas.');
    }
    $detalle = gestaloCobrosLeerDetalleLegado($pdo, $empresa, $reserva);
    $nochesPrevistas = $detalle['fechas'];
    $nochesConfirmadas = gestaloFechasNochesReserva($checkIn, $checkOut, $reserva['zonaHoraria']);
    $fechasElegibles = $baseCobro === 'previstas' ? $nochesPrevistas : $nochesConfirmadas;
    $fechasTodas = array_values(array_unique(array_merge($nochesPrevistas, $nochesConfirmadas)));
    sort($fechasTodas);
    $precioPorFecha = $detalle['noches'];
    $tarifaNochesNuevas = $entrada['tarifaNochesNuevas'] ?? 'reservada';
    if (!in_array($tarifaNochesNuevas, ['reservada', 'actual', 'manual'], true)) {
        throw new InvalidArgumentException('La opción de tarifa para noches nuevas no es válida.');
    }
    $fechasNuevas = array_values(array_diff($nochesConfirmadas, $nochesPrevistas));
    if ($fechasNuevas !== []) {
        $alojamiento = gestaloBuscarDatosAlojamiento(
            $pdo, $empresa, (int) $reserva['idAlojamiento'], $pdo->inTransaction()
        );
        if ($alojamiento === null) {
            throw new DomainException('No se pudo verificar la tarifa vigente del alojamiento.');
        }
        foreach ($fechasNuevas as $fecha) {
            if ($tarifaNochesNuevas === 'actual') {
                if (!is_string($alojamiento['tipoMoneda'] ?? null)
                    || (string) $alojamiento['tipoMoneda'] !== (string) $reserva['monedaReserva']) {
                    throw new InvalidArgumentException('La tarifa actual usa otra moneda; elige una tarifa manual en la moneda original.');
                }
                if (!is_string($alojamiento['precio'] ?? null)) {
                    throw new DomainException('No se pudo verificar el importe de la tarifa actual.');
                }
                $precioPorFecha[$fecha] = gestaloImporte(gestaloCentavos((string) $alojamiento['precio']));
            } elseif ($tarifaNochesNuevas === 'manual') {
                $manual = $entrada['precioManual'] ?? null;
                if (!is_string($manual)) {
                    throw new InvalidArgumentException('Ingresa una tarifa manual en la moneda original.');
                }
                $importeManual = gestaloCentavos($manual);
                if ($importeManual > 9999999999999) {
                    throw new InvalidArgumentException('La tarifa manual supera el máximo permitido por noche.');
                }
                $precioPorFecha[$fecha] = gestaloImporte($importeManual);
            } else {
                $precioPorFecha[$fecha] = gestaloImporte(gestaloCentavos((string) $reserva['precioNoche']));
            }
        }
    }
    $marcadas = $entrada['nochesBase'] ?? null;
    if ($marcadas !== null && !is_array($marcadas)) {
        throw new InvalidArgumentException('La selección de noches no es válida.');
    }
    if ($marcadas === null) $marcadas = $fechasElegibles;
    foreach ($marcadas as $fecha) {
        if (!is_string($fecha) || !in_array($fecha, $fechasElegibles, true)) {
            throw new InvalidArgumentException('La tarifa base solo puede seleccionarse para noches del período elegido.');
        }
    }
    $marcadas = array_values(array_unique($marcadas));
    $noches = [];
    $numeroPorFecha = [];
    foreach ($fechasTodas as $indice => $fecha) {
        $numero = $indice + 1;
        $numeroPorFecha[$fecha] = $numero;
        $indiceOrigen = array_search($fecha, $nochesPrevistas, true);
        $noches[] = [
            'fecha' => $fecha, 'zonaHoraria' => (string) $reserva['zonaHoraria'],
            'decisionZona' => $indiceOrigen === false ? 'nueva' : 'sin_cambio',
            'precioBase' => $precioPorFecha[$fecha] ?? null,
            'cobrarBase' => in_array($fecha, $marcadas, true) ? 1 : 0,
            'versionOrigen' => null, 'numeroNocheOrigen' => null,
        ];
    }
    $seleccionCargos = $entrada['cargosNoches'] ?? [];
    if (!is_array($seleccionCargos)) {
        throw new InvalidArgumentException('La selección de cargos extra no es válida.');
    }
    $cargos = [];
    foreach ($detalle['cargos'] as $cargo) {
        $elegidas = $seleccionCargos[(string) $cargo['id']] ?? $cargo['noches'];
        if (!is_array($elegidas)) {
            throw new InvalidArgumentException('Selecciona noches válidas para cada cargo extra.');
        }
        foreach ($elegidas as $fecha) {
            if (!is_string($fecha) || !in_array($fecha, $fechasTodas, true)) {
                throw new InvalidArgumentException('Un cargo extra está asociado a una noche que no pertenece a la selección.');
            }
        }
        $nochesCargo = [];
        foreach ($numeroPorFecha as $fecha => $numeroNoche) {
            $nochesCargo[$numeroNoche] = in_array($fecha, $elegidas, true) ? 1 : 0;
        }
        $cargos[] = [
            'idCargoExtraOriginal' => (int) $cargo['id'],
            'descripcion' => $cargo['descripcion'],
            'importeNoche' => (string) $cargo['importe'],
            'noches' => $nochesCargo,
        ];
    }
    $nuevos = $entrada['cargosNuevos'] ?? [];
    if (!is_array($nuevos)) {
        throw new InvalidArgumentException('Los cargos extra nuevos no son válidos.');
    }
    foreach ($nuevos as $nuevo) {
        if (!is_array($nuevo)
            || !is_string($nuevo['descripcion'] ?? null)
            || !is_string($nuevo['importe'] ?? null)
            || !is_array($nuevo['noches'] ?? null)) {
            throw new InvalidArgumentException('Completa la descripción, tarifa y noches de cada cargo nuevo.');
        }
        $descripcion = trim($nuevo['descripcion']);
        $importe = gestaloCentavos($nuevo['importe']);
        if ($importe <= 0 || $importe > 9999999999999
            || mb_strlen($descripcion, 'UTF-8') > 255 || $nuevo['noches'] === []) {
            throw new InvalidArgumentException('Cada cargo nuevo requiere una tarifa positiva, descripción de hasta 255 caracteres y al menos una noche.');
        }
        $nochesCargo = array_fill_keys(array_values($numeroPorFecha), 0);
        foreach ($nuevo['noches'] as $fecha) {
            if (!is_string($fecha) || !isset($numeroPorFecha[$fecha])) {
                throw new InvalidArgumentException('Un cargo nuevo selecciona una noche no válida.');
            }
            $nochesCargo[$numeroPorFecha[$fecha]] = 1;
        }
        $cargos[] = [
            'idCargoExtraOriginal' => null, 'descripcion' => $descripcion,
            'importeNoche' => gestaloImporte($importe), 'noches' => $nochesCargo,
        ];
    }
    $total = 0;
    foreach ($noches as $noche) {
        if ($noche['cobrarBase'] === 1) {
            if ($noche['precioBase'] === null) throw new DomainException('No hay una tarifa comprobable para una noche seleccionada.');
            $importe = gestaloCentavos((string) $noche['precioBase']);
            if ($importe > 999999999999999 - $total) throw new DomainException('El total seleccionado supera el máximo permitido.');
            $total += $importe;
        }
    }
    foreach ($cargos as $cargo) {
        foreach ($cargo['noches'] as $cobrar) {
            if ($cobrar === 1) {
                $importe = gestaloCentavos($cargo['importeNoche']);
                if ($importe > 999999999999999 - $total) throw new DomainException('El total seleccionado supera el máximo permitido.');
                $total += $importe;
            }
        }
    }
    return [
        'baseCobro' => $baseCobro, 'checkIn' => $checkIn, 'checkOut' => $checkOut,
        'tarifaNochesNuevas' => $tarifaNochesNuevas,
        'cabecera' => array_replace(gestaloCobrosCabeceraReserva($reserva, 'en curso'), [
            'checkIn' => $checkIn, 'checkOut' => $checkOut, 'baseCobro' => $baseCobro,
            'tarifaNochesNuevas' => $fechasNuevas === [] ? null : $tarifaNochesNuevas,
        ]),
        'noches' => $noches, 'cargos' => $cargos,
        'totalSeleccionado' => gestaloImporte($total),
    ];
}

function gestaloCobrosGuardarSeleccion(PDO $pdo, int $empresa, int $idEstancia, array $seleccion): int
{
    $versionOrigen = gestaloCobrosUltimaVersion($pdo, $empresa, $idEstancia);
    if ($versionOrigen === null) {
        throw new DomainException('No existe una versión original para vincular la selección.');
    }
    foreach ($seleccion['noches'] as &$noche) {
        if ($noche['versionOrigen'] === null && $noche['decisionZona'] === 'sin_cambio') {
            foreach (gestaloCobrosDetalleVersion(
                $pdo, $empresa, $idEstancia, (int) $versionOrigen['version']
            )['noches'] as $origen) {
                if ($origen['fecha'] === $noche['fecha']) {
                    $noche['versionOrigen'] = (int) $versionOrigen['version'];
                    $noche['numeroNocheOrigen'] = (int) $origen['numeroNoche'];
                    break;
                }
            }
            if ($noche['versionOrigen'] === null) {
                throw new DomainException('No se pudo enlazar una noche conservada con su origen.');
            }
        }
    }
    unset($noche);
    return gestaloCobrosGuardarVersion($pdo, $empresa, $idEstancia, [
        'clase' => 'seleccion', 'detalleCompleto' => true,
        'cabecera' => $seleccion['cabecera'],
        'noches' => $seleccion['noches'], 'cargos' => $seleccion['cargos'],
        'motivo' => 'Selección confirmada por el usuario',
    ]);
}

function gestaloCobrosPrepararCheckout(PDO $pdo, int $empresa, array $reserva, array $criterios): array
{
    $legado = gestaloCobrosLeerDetalleLegado($pdo, $empresa, $reserva);
    $version = gestaloCobrosUltimaVersion($pdo, $empresa, (int) $reserva['idEstancia']);
    if ($version !== null && !in_array($version['clase'], ['original', 'seleccion'], true)) {
        throw new DomainException('El historial financiero necesita revisión antes de registrar la salida.');
    }
    $detalleOrigen = $version !== null
        ? gestaloCobrosDetalleVersion($pdo, $empresa, (int) $reserva['idEstancia'], (int) $version['version'])
        : null;
    $detalle = $version !== null && $version['clase'] === 'seleccion' ? $detalleOrigen : null;
    $previstas = $legado['fechas'];
    $zona = (string) $reserva['zonaHoraria'];
    $inicioLocal = gestaloFechaReservaLocal($reserva['checkIn'], $zona, 'Y-m-d');
    $finLocal = gestaloFechaReservaLocal($criterios['checkOut'], $zona, 'Y-m-d');
    if ($inicioLocal === null || $finLocal === null || $finLocal < $inicioLocal) {
        throw new DomainException('Las fechas reales no se pueden interpretar en la zona del inmueble.');
    }
    $reales = $inicioLocal === $finLocal ? [] : gestaloFechasNochesReserva($reserva['checkIn'], $criterios['checkOut'], $zona);
    $elegibles = $criterios['baseCobro'] === 'previstas' ? $previstas : $reales;
    $anteriores = [];
    foreach ($detalle['noches'] ?? [] as $noche) {
        $anteriores[$noche['fecha']] = $noche;
    }
    $origenes = [];
    foreach ($detalleOrigen['noches'] ?? [] as $noche) {
        $origenes[$noche['fecha']] = $noche;
    }
    $fechas = array_values(array_unique(array_merge($previstas, $reales, array_keys($anteriores))));
    sort($fechas);
    if ($fechas === []) throw new DomainException('No hay noches verificables para el cierre.');
    $noches = [];
    $indicePorFecha = [];
    foreach ($fechas as $indice => $fecha) {
        $anterior = $anteriores[$fecha] ?? null;
        $origen = $origenes[$fecha] ?? null;
        $precio = $anterior['precioBase'] ?? $legado['noches'][$fecha] ?? $reserva['precioNoche'];
        if (!is_string($precio)) throw new DomainException('No hay una tarifa verificable para la noche ' . $fecha . '.');
        $indicePorFecha[$fecha] = $indice + 1;
        $noches[] = [
            'fecha' => $fecha, 'zonaHoraria' => $zona,
            'decisionZona' => $origen !== null || $version === null && in_array($fecha, $previstas, true) ? 'sin_cambio' : 'nueva',
            'precioBase' => gestaloImporte(gestaloCentavos($precio)),
            'cobrarBase' => in_array($fecha, $elegibles, true)
                && ($anterior === null || (string) $anterior['cobrarBase'] === '1') ? 1 : 0,
            'versionOrigen' => $origen === null ? null : (int) $version['version'],
            'numeroNocheOrigen' => $origen === null ? null : (int) $origen['numeroNoche'],
        ];
    }
    $cargos = [];
    if ($detalle !== null) {
        foreach ($detalle['cargos'] as $cargo) {
            $marcadas = array_fill_keys(array_values($indicePorFecha), 0);
            foreach ($detalle['noches'] as $noche) {
                if ((string) ($cargo['noches'][(int) $noche['numeroNoche']] ?? '') === '1'
                    && in_array($noche['fecha'], $elegibles, true)) {
                    $marcadas[$indicePorFecha[$noche['fecha']]] = 1;
                }
            }
            $cargos[] = [
                'idCargoExtraOriginal' => $cargo['idCargoExtraOriginal'] === null ? null : (int) $cargo['idCargoExtraOriginal'],
                'descripcion' => $cargo['descripcion'], 'importeNoche' => $cargo['importeNoche'], 'noches' => $marcadas,
            ];
        }
    } else {
        foreach ($legado['cargos'] as $cargo) {
            $marcadas = array_fill_keys(array_values($indicePorFecha), 0);
            foreach ($cargo['noches'] as $fecha) {
                if (in_array($fecha, $elegibles, true)) $marcadas[$indicePorFecha[$fecha]] = 1;
            }
            $cargos[] = [
                'idCargoExtraOriginal' => (int) $cargo['id'], 'descripcion' => $cargo['descripcion'],
                'importeNoche' => $cargo['importe'], 'noches' => $marcadas,
            ];
        }
    }
    if (gestaloCentavos($criterios['cargoTardio']) > 0) {
        $marcadas = array_fill_keys(array_values($indicePorFecha), 0);
        $marcadas[count($fechas)] = 1;
        $cargos[] = [
            'idCargoExtraOriginal' => null, 'descripcion' => 'Cargo único por salida tardía',
            'importeNoche' => $criterios['cargoTardio'], 'noches' => $marcadas,
        ];
    }
    $cabecera = gestaloCobrosCabeceraReserva($reserva, 'finalizada');
    $cabecera['checkOut'] = $criterios['checkOut'];
    $cabecera['baseCobro'] = $criterios['baseCobro'];
    $cabecera['tarifaNochesNuevas'] = array_diff($reales, $previstas) === [] ? null : 'reservada';
    $seleccion = [
        'cabecera' => $cabecera, 'noches' => $noches, 'cargos' => $cargos,
        'versionAnterior' => $version, 'detalleAnterior' => $detalleOrigen, 'detalleReservado' => $legado,
    ];
    $seleccion['totalSeleccionado'] = gestaloCobrosTotalVersionSeleccion($seleccion);
    if ($seleccion['totalSeleccionado'] === null) {
        throw new DomainException('El total de salida no se puede comprobar.');
    }
    return $seleccion;
}

function gestaloCobrosRegistrarAcumulado(
    PDO $pdo,
    int $empresa,
    array $reserva,
    string $importe,
    string $motivo
): int {
    $centavos = gestaloCentavos($importe);
    if ($centavos > 999999999999999) {
        throw new InvalidArgumentException('El acumulado supera el máximo permitido.');
    }
    $moneda = $reserva['monedaReserva'] ?? null;
    if (!is_string($moneda) || !preg_match('/\A[A-Z]{3}\z/', $moneda)) {
        throw new DomainException('No se conoce una moneda válida para registrar el acumulado.');
    }
    $revision = $pdo->prepare(
        'SELECT COALESCE(MAX(revision), 0) + 1 FROM vw_gestalo_cobro_acumulados
         WHERE idEmpresa = ? AND idEstancia = ?'
    );
    $revision->execute([$empresa, (int) $reserva['idEstancia']]);
    $numero = (int) $revision->fetchColumn();
    if ($numero < 1) throw new DomainException('No se pudo asignar la revisión del acumulado.');
    $insertar = $pdo->prepare(
        'INSERT INTO vw_gestalo_cobro_acumulados
         (idEmpresa, idEstancia, revision, importe, moneda, idCuenta, motivo)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $insertar->execute([
        $empresa, (int) $reserva['idEstancia'], $numero, gestaloImporte($centavos),
        $moneda, gestaloCobrosCuentaActual(), mb_substr(trim($motivo), 0, 500, 'UTF-8'),
    ]);
    return $numero;
}

function gestaloCobrosInsertarResolucion(
    PDO $pdo,
    int $empresa,
    int $idEstancia,
    string $tipo,
    string $moneda,
    string $importe,
    ?int $revisionLiquidacion,
    ?array $compromiso,
    ?string $tipoVinculo,
    string $motivo
): int {
    if (!in_array($tipo, ['donativo', 'devolucion'], true)) {
        throw new InvalidArgumentException('El tipo de resolución no es válido.');
    }
    $centavos = gestaloCentavos($importe);
    if ($centavos <= 0 || !preg_match('/\A[A-Z]{3}\z/', $moneda)) {
        throw new InvalidArgumentException('El importe o moneda de la resolución no es válido.');
    }
    if ($compromiso === null && $tipoVinculo !== null) {
        throw new InvalidArgumentException('No se puede asociar una resolución sin un compromiso identificado.');
    }
    if ($compromiso !== null && !in_array($tipoVinculo, ['origen_verificado', 'imputacion_autorizada'], true)) {
        throw new InvalidArgumentException('Indica si el vínculo del compromiso está verificado o fue imputado.');
    }
    $cabecera = $pdo->prepare(
        'INSERT INTO vw_gestalo_cobro_resoluciones
         (idEmpresa, idEstancia, tipo, moneda, revisionLiquidacion) VALUES (?, ?, ?, ?, ?)'
    );
    $cabecera->execute([$empresa, $idEstancia, $tipo, $moneda, $revisionLiquidacion]);
    $idResolucion = (int) $pdo->lastInsertId();
    if ($idResolucion < 1) {
        throw new DomainException('No se pudo obtener el identificador de la resolución.');
    }
    $historial = $pdo->prepare(
        'INSERT INTO vw_gestalo_cobro_resoluciones_historial
         (idEmpresa, idEstancia, idResolucion, revision, importe, revisionCompromiso,
          numeroCompromiso, tipoVinculoCompromiso, idCuenta, motivo)
         VALUES (?, ?, ?, 1, ?, ?, ?, ?, ?, ?)'
    );
    $historial->execute([
        $empresa, $idEstancia, $idResolucion, gestaloImporte($centavos),
        $compromiso['revision'] ?? null, $compromiso['numero'] ?? null, $tipoVinculo,
        gestaloCobrosCuentaActual(), mb_substr(trim($motivo), 0, 500, 'UTF-8'),
    ]);
    return $idResolucion;
}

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
