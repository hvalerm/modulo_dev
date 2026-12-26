<?php
function gestaloPrepararHuespedesModificacion(PDO $pdo, int $empresa, array $reserva, string $entrada, bool $bloquear = false): array
{
    try {
        $seleccion = json_decode($entrada, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        throw new InvalidArgumentException('La selección de huéspedes no es válida.', 0, $e);
    }
    if (!is_array($seleccion) || !is_array($seleccion['titular'] ?? null)
        || !is_array($seleccion['acompanantes'] ?? null)) {
        throw new InvalidArgumentException('La selección de huéspedes no es válida.');
    }
    $elegidos = [$seleccion['titular'], ...$seleccion['acompanantes']];
    $ids = [];
    foreach ($elegidos as $elegido) {
        $id = is_array($elegido)
            ? filter_var($elegido['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        if ($id === false || !in_array($elegido['vetado'] ?? null, ['0', '1'], true)
            || in_array($id, $ids, true)) {
            throw new InvalidArgumentException('Selecciona un titular y acompañantes distintos.');
        }
        $ids[] = $id;
    }
    $anteriores = array_map(
        static fn(array $fila): int => (int) $fila['idHuesped'],
        gestaloAcompanantesReserva($pdo, $empresa, (int) $reserva['idEstancia'])
    );
    sort($anteriores);
    $nuevos = array_slice($ids, 1);
    sort($nuevos);
    $cambio = $ids[0] !== (int) $reserva['idHuespedTitular'] || $nuevos !== $anteriores;
    $huespedes = [];
    $documentos = [];
    if ($cambio) {
        foreach ($elegidos as $indice => $elegido) {
            $huesped = gestaloBuscarHuesped($pdo, $empresa, $ids[$indice], $bloquear);
            if ($huesped === null || (string) $huesped['vetado'] !== $elegido['vetado']) {
                throw new DomainException('Un huésped ya no está disponible o su estado cambió. Vuelve a seleccionarlo.');
            }
            $documento = mb_strtolower($huesped['tipoDocumento'] . '|' . $huesped['numeroDocumento'], 'UTF-8');
            if (in_array($documento, $documentos, true)) {
                throw new InvalidArgumentException('El titular y los acompañantes deben tener documentos distintos.');
            }
            $documentos[] = $documento;
            $huespedes[] = $huesped;
        }
    }
    return [
        'cambio' => $cambio, 'titularAnterior' => (int) $reserva['idHuespedTitular'],
        'acompanantesAnteriores' => $anteriores, 'titular' => $ids[0],
        'acompanantes' => $nuevos, 'huespedes' => $huespedes,
    ];
}

function gestaloPlanTarifasReserva(PDO $pdo, int $empresa, array $actual, array $datos): ?array
{
    $cargosEntrada = $datos['cargosExtraNuevos'] ?? [];
    if (!is_array($cargosEntrada)) {
        throw new InvalidArgumentException('Los cargos extra no son válidos.');
    }
    if ($actual['precioNoche'] === null) {
        if ($cargosEntrada !== []) {
            throw new DomainException('No se pueden agregar cargos extra porque el detalle del precio de esta reserva no está disponible.');
        }
        return null;
    }
    if ($actual['previstoCheckIn'] === $datos['previstoCheckIn']
        && $actual['previstoCheckOut'] === $datos['previstoCheckOut']
        && $cargosEntrada === []) {
        return null;
    }
    $detalle = gestaloNochesGuardadasReserva($pdo, $empresa, $actual);
    $guardadas = $detalle['noches'];
    $anteriores = array_keys($guardadas);
    $nuevas = gestaloFechasNochesReserva($datos['previstoCheckIn'], $datos['previstoCheckOut'], $actual['zonaHoraria']);

    $agregadas = array_values(array_diff($nuevas, $anteriores));
    $precioElegido = gestaloImporte(gestaloCentavos((string) $actual['precioNoche']));
    $tarifaActual = null;
    if ($agregadas !== []) {
        $alojamiento = gestaloBuscarDatosAlojamiento($pdo, $empresa, (int) $actual['idAlojamiento'], $pdo->inTransaction());
        if ($alojamiento === null) {
            throw new DomainException('No se encontró el alojamiento para revisar su tarifa actual.');
        }
        $tarifaActual = [
            'precio' => gestaloImporte(gestaloCentavos((string) $alojamiento['precio'])),
            'moneda' => (string) $alojamiento['tipoMoneda'],
        ];
        $diferente = $tarifaActual['precio'] !== $precioElegido || $tarifaActual['moneda'] !== $actual['monedaReserva'];
        $opcion = $datos['opcionTarifa'] ?? '';
        if ($diferente && !in_array($opcion, ['reservada', 'actual', 'manual'], true)) {
            throw new InvalidArgumentException('Elige la tarifa que se aplicará a las noches nuevas.');
        }
        if ($opcion === 'actual') {
            if ($tarifaActual['moneda'] !== $actual['monedaReserva']) {
                throw new InvalidArgumentException('La tarifa actual usa otra moneda. Introduce una tarifa en la moneda de la reserva.');
            }
            $precioElegido = $tarifaActual['precio'];
        } elseif ($opcion === 'manual') {
            if ($tarifaActual['moneda'] === $actual['monedaReserva']) {
                throw new InvalidArgumentException('La tarifa manual solo está disponible cuando la moneda configurada es diferente.');
            }
            $manual = $datos['precioManual'] ?? null;
            $centavos = gestaloCentavos(is_string($manual) ? $manual : '');
            if ($centavos > 9999999999999) {
                throw new InvalidArgumentException('La tarifa por noche supera el máximo permitido.');
            }
            $precioElegido = gestaloImporte($centavos);
        } elseif ($opcion !== '' && $opcion !== 'reservada') {
            throw new InvalidArgumentException('La tarifa seleccionada no es válida.');
        }
    }
    $resultado = [];
    $total = 0;
    foreach ($nuevas as $fecha) {
        $precio = $guardadas[$fecha] ?? $precioElegido;
        $centavos = gestaloCentavos($precio);
        if ($centavos > 999999999999999 - $total) {
            throw new InvalidArgumentException('El total de la reserva supera el máximo permitido.');
        }
        $total += $centavos;
        $resultado[$fecha] = $precio;
    }
    $cargosRetirados = [];
    foreach ($detalle['cargos'] as $cargo) {
        $retiradas = array_values(array_diff($cargo['noches'], $nuevas));
        if ($retiradas !== []) {
            $cargosRetirados[] = $cargo + ['nochesRetiradas' => $retiradas];
        }
        foreach (array_intersect($cargo['noches'], $nuevas) as $fecha) {
            $centavos = gestaloCentavos($cargo['importe']);
            if ($centavos > 999999999999999 - $total) {
                throw new InvalidArgumentException('El total de la reserva supera el máximo permitido.');
            }
            $total += $centavos;
        }
    }
    $cargosNuevos = gestaloValidarExtrasReserva(
        ['cargosExtra' => $cargosEntrada],
        $nuevas,
        $total
    );
    return [
        'persistidas' => $detalle['persistidas'], 'anteriores' => $guardadas, 'noches' => $resultado,
        'tarifaActual' => $tarifaActual, 'precioNoche' => $precioElegido, 'total' => $cargosNuevos['total'],
        'cargos' => $detalle['cargos'], 'cargosRetirados' => $cargosRetirados,
        'cargosNuevos' => $cargosNuevos['cargos'],
    ];
}

function gestaloValidarCargoCancelacionConTotal(array $reserva, ?string $total): void
{
    $modalidad = $reserva['modalidadCancelacion'] ?? null;
    if (($reserva['estado'] ?? null) !== 'cancelada' || $modalidad === null) return;
    try {
        $calculado = gestaloCalcularCancelacion(
            array_replace($reserva, ['totalReserva' => $total]),
            [
                'modalidadCancelacion' => $modalidad,
                'valorCancelacion' => $reserva['valorCancelacion'] ?? '',
                'estadoCobro' => $reserva['estadoCobroCancelacion'] ?? null,
            ]
        );
    } catch (InvalidArgumentException $e) {
        throw new DomainException('El total propuesto no permite conservar el cargo de cancelación registrado. Contacta al administrador.', 0, $e);
    }
    if (gestaloCentavos((string) $calculado['montoCancelacion'])
        !== gestaloCentavos((string) $reserva['montoCancelacion'])) {
        throw new DomainException('El total propuesto no permite conservar el cargo de cancelación registrado. Contacta al administrador.');
    }
}

