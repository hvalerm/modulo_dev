<?php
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

