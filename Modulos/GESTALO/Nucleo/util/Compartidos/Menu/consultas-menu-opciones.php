<?php
function gestaloDisponibilidadPorAlojamiento(array $alojamientos, array $reservas, ?DateTimeImmutable $ahora = null): array
{
    $ahora ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $ingresosHoy = gestaloAlojamientosConIngresoHoy($reservas, $ahora);
    $proximos = [];
    foreach ($reservas as $reserva) {
        if (!in_array($reserva['estado'], ['reservada', 'en curso'], true)
            || (int) ($reserva['inmuebleEliminado'] ?? 0) === 1
            || (int) ($reserva['alojamientoEliminado'] ?? 0) === 1) {
            continue;
        }
        $fecha = $reserva['estado'] === 'reservada' ? $reserva['previstoCheckIn'] : $reserva['checkIn'];
        $local = gestaloFechaReservaLocal($fecha, $reserva['zonaHoraria'], 'Y-m-d');
        if ($local === null) {
            throw new DomainException('Una reserva activa no tiene ingreso válido.');
        }
        $hoy = $ahora->setTimezone(new DateTimeZone($reserva['zonaHoraria']))->format('Y-m-d');
        $id = (int) $reserva['idAlojamiento'];
        if ($local > $hoy && (!isset($proximos[$id]) || $local < $proximos[$id])) {
            $proximos[$id] = $local;
        }
    }
    gestaloAlojamientosUnicosMenu($alojamientos);
    $resultado = [];
    foreach ($alojamientos as $alojamiento) {
        $disponible = (string) $alojamiento['disponible'];
        if (!in_array($disponible, ['0', '1'], true)) {
            throw new UnexpectedValueException('Disponibilidad de alojamiento no válida.');
        }
        $id = (int) $alojamiento['idAlojamiento'];
        if ($disponible !== '1' || isset($ingresosHoy[$id])) continue;
        $proximo = $proximos[$id] ?? null;
        $hoy = $ahora->setTimezone(new DateTimeZone($alojamiento['zonaHoraria']))->format('Y-m-d');
        $alojamiento['proximoIngreso'] = $proximo;
        $alojamiento['diasHastaIngreso'] = $proximo === null ? null
            : (int) (new DateTimeImmutable($hoy))->diff(new DateTimeImmutable($proximo))->format('%a');
        $resultado[(int) $alojamiento['idInmueble']][] = $alojamiento;
    }
    return $resultado;
}

function gestaloAlojamientosUnicosMenu(array $alojamientos): array
{
    $unicos = [];
    foreach ($alojamientos as $alojamiento) {
        if ((int) $alojamiento['esAlojamiento'] !== 1) {
            continue;
        }
        $id = (int) $alojamiento['idInmueble'];
        if (isset($unicos[$id])) {
            throw new UnexpectedValueException('Un inmueble tiene varios alojamientos únicos habilitados.');
        }
        $unicos[$id] = (int) $alojamiento['idAlojamiento'];
    }
    return $unicos;
}

function gestaloAccesoAlojamientoMenu(array $alojamiento, ?int $idEmpresa = null): array
{
    $idAlojamiento = (int) $alojamiento['idAlojamiento'];
    return [
        $alojamiento['nombreAlojamiento'], null,
        '../Modulos/GESTALO/Nucleo/calendario.php?id=' . $idAlojamiento
            . ($idEmpresa !== null ? '&empresa=' . $idEmpresa : ''),
        'alojamiento-' . $idAlojamiento, GESTALO_ICONO_CALENDARIO,
    ];
}

function gestaloDesplazarMesesCalendario(DateTimeImmutable $fecha, int $meses): DateTimeImmutable
{
    $dia = (int) $fecha->format('j');
    $mes = $fecha->modify('first day of this month')->modify(($meses >= 0 ? '+' : '') . $meses . ' months');
    return $mes->setDate((int) $mes->format('Y'), (int) $mes->format('n'), min($dia, (int) $mes->format('t')));
}

function gestaloPeriodosReserva(bool $pendiente): array
{
    return $pendiente
        ? ['anteriores' => 'Anteriores', 'hoy' => 'Hoy', 'manana' => 'Mañana', 'semana' => 'En 7 días',
            'mes' => 'En 1 mes', 'anio' => 'En 1 año', 'futuro' => 'Más adelante']
        : ['futuras' => 'Futuras', 'hoy' => 'Hoy', 'ayer' => 'Ayer', 'semana' => 'Hace 7 días',
            'mes' => 'Hace 1 mes', 'anio' => 'Hace 1 año', 'pasado' => 'Más atrás'];
}

function gestaloPeriodoReserva(array $reserva, ?DateTimeImmutable $ahora = null): array
{
    $ahora ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $pendiente = $reserva['estado'] === 'reservada';
    $fechaUtc = $pendiente ? $reserva['previstoCheckIn'] : $reserva['checkIn'];
    $zona = $reserva['zonaHoraria'];
    $fechaLocal = gestaloFechaReservaLocal($fechaUtc, $zona, 'Y-m-d H:i:s');
    if ($fechaLocal === null || (int) ($reserva['idAlojamiento'] ?? 0) < 1
        || (int) ($reserva['idInmueble'] ?? 0) < 1) {
        throw new DomainException('Una reserva activa no tiene ingreso o alojamiento válido.');
    }
    $hoy = $ahora->setTimezone(new DateTimeZone($zona))->setTime(12, 0);
    $dia = substr($fechaLocal, 0, 10);
    $fechaHoy = $hoy->format('Y-m-d');
    if ($dia === $fechaHoy) {
        $periodo = 'hoy';
    } elseif ($pendiente && $dia < $fechaHoy) {
        $periodo = 'anteriores';
    } elseif (!$pendiente && $dia > $fechaHoy) {
        $periodo = 'futuras';
    } else {
        $direccion = $pendiente ? 1 : -1;
        $dentro = static fn(string $fecha, string $limite): bool => $pendiente ? $fecha <= $limite : $fecha >= $limite;
        if ($dia === $hoy->modify(($direccion > 0 ? '+' : '-') . '1 day')->format('Y-m-d')) {
            $periodo = $pendiente ? 'manana' : 'ayer';
        } elseif ($dentro($dia, $hoy->modify(($direccion > 0 ? '+' : '-') . '7 days')->format('Y-m-d'))) {
            $periodo = 'semana';
        } elseif ($dentro($dia, gestaloDesplazarMesesCalendario($hoy, $direccion)->format('Y-m-d'))) {
            $periodo = 'mes';
        } elseif ($dentro($dia, gestaloDesplazarMesesCalendario($hoy, $direccion * 12)->format('Y-m-d'))) {
            $periodo = 'anio';
        } else {
            $periodo = $pendiente ? 'futuro' : 'pasado';
        }
    }
    return [$periodo, $fechaLocal];
}

function gestaloMenuReservas(array $reservas, ?int $idEmpresa = null, ?DateTimeImmutable $ahora = null): array
{
    $ahora ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $categorias = [
        'pendiente' => ['Por confirmar', gestaloPeriodosReserva(true)],
        'confirmada' => ['En curso', gestaloPeriodosReserva(false)],
    ];
    $grupos = [];
    foreach ($reservas as $reserva) {
        if (!in_array($reserva['estado'], ['reservada', 'en curso'], true)
            || (int) ($reserva['inmuebleEliminado'] ?? 0) === 1
            || (int) ($reserva['alojamientoEliminado'] ?? 0) === 1) continue;
        $pendiente = $reserva['estado'] === 'reservada';
        $tipo = $pendiente ? 'pendiente' : 'confirmada';
        [$periodo, $fechaLocal] = gestaloPeriodoReserva($reserva, $ahora);
        $idAlojamiento = (int) $reserva['idAlojamiento'];
        $idEstancia = (int) $reserva['idEstancia'];
        $huesped = trim($reserva['nombres'] . ' ' . $reserva['apellidos']) ?: 'Huésped no disponible';
        $ruta = $pendiente ? 'Confirmar/confirmar.php' : 'Modificar/modificar.php';
        $grupos[$tipo][$periodo][$idAlojamiento]['nombre'] =
            $reserva['nombreAlojamiento'] . ' · ' . $reserva['nombreInmueble'];
        $grupos[$tipo][$periodo][$idAlojamiento]['reservas'][] = [
            $huesped . ' · ' . substr($fechaLocal, 0, 16) . ' (' . ($pendiente ? 'Por confirmar' : 'Confirmada') . ')',
            null, '../Modulos/GESTALO/Configuracion/Reservas/' . $ruta . '?idEstancia=' . $idEstancia
                . ($idEmpresa !== null ? '&empresa=' . $idEmpresa : ''),
            'reserva-' . $tipo . '-' . $idEstancia, GESTALO_ICONO_CALENDARIO,
        ];
    }
    $resultado = [];
    foreach ($categorias as $tipo => [$titulo, $periodos]) {
        $listaPeriodos = [];
        foreach ($periodos as $periodo => $etiqueta) {
            $alojamientos = [];
            foreach ($grupos[$tipo][$periodo] ?? [] as $idAlojamiento => $grupo) {
                $alojamientos[] = [
                    $grupo['nombre'], $grupo['reservas'], null, 'alojamiento-' . $idAlojamiento,
                    GESTALO_ICONO_INMUEBLE, '', 'gestalo-reservas-' . $tipo . '-' . $periodo . '-' . $idAlojamiento,
                ];
            }
            if ($alojamientos !== []) {
                $listaPeriodos[] = [
                    $etiqueta, $alojamientos, null, $periodo, GESTALO_ICONO_CALENDARIO,
                    '', 'gestalo-periodo-' . $tipo . '-' . $periodo,
                ];
            }
        }
        if ($listaPeriodos !== []) {
            $resultado[] = [$titulo, $listaPeriodos, null, $tipo, GESTALO_ICONO_CALENDARIO,
                '', 'gestalo-estado-reserva-' . $tipo];
        }
    }
    return $resultado;
}

function gestaloInmueblesMenu(array $inmuebles, ?int $idEmpresa = null, array $alojamientos = []): array
{
    $alojamientosUnicos = gestaloAlojamientosUnicosMenu($alojamientos);
    $accesos = [];
    foreach ($alojamientos as $alojamiento) {
        if ((int) $alojamiento['esAlojamiento'] !== 1) {
            $accesos[(int) $alojamiento['idInmueble']][] = gestaloAccesoAlojamientoMenu($alojamiento, $idEmpresa);
        }
    }
    $itemsInmuebles = [];
    $itemsAlojamientos = [];
    foreach ($inmuebles as $inmueble) {
        if ((int) $inmueble['habilitado'] !== 1) {
            continue;
        }
        $idInmueble = (int) $inmueble['idInmueble'];
        if ((int) $inmueble['esAlojamiento'] !== 1) {
            $itemsInmuebles[] = [
                $inmueble['nombreInmueble'], $accesos[$idInmueble] ?? [], null,
                'inmueble-' . $idInmueble, GESTALO_ICONO_INMUEBLE,
                'No hay alojamientos habilitados.', 'gestalo-inmueble-' . $idInmueble,
            ];
            continue;
        }
        $idUnico = $alojamientosUnicos[$idInmueble] ?? null;
        $ruta = $idUnico !== null
            ? 'calendario.php?id=' . $idUnico
            : 'inmueble.php?id=' . $idInmueble;
        $itemsAlojamientos[] = [
            $inmueble['nombreInmueble'], null,
            '../Modulos/GESTALO/Nucleo/' . $ruta . ($idEmpresa !== null ? '&empresa=' . $idEmpresa : ''),
            'inmueble-' . $idInmueble, GESTALO_ICONO_INMUEBLE,
        ];
    }
    $items = $itemsInmuebles;
    if ($itemsInmuebles !== [] && $itemsAlojamientos !== []) {
        $items[] = '-';
    }
    array_push($items, ...$itemsAlojamientos);
    return $items;
}

function gestaloAlojamientosConIngresoHoy(array $reservas, ?DateTimeImmutable $ahora = null): array
{
    $ahora ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $ingresos = [];
    foreach ($reservas as $reserva) {
        if (!in_array($reserva['estado'], ['reservada', 'en curso', 'finalizada'], true)
            || (int) ($reserva['inmuebleEliminado'] ?? 0) === 1
            || (int) ($reserva['alojamientoEliminado'] ?? 0) === 1) {
            continue;
        }
        $idAlojamiento = (int) ($reserva['idAlojamiento'] ?? 0);
        $fechaUtc = $reserva['estado'] === 'reservada' ? $reserva['previstoCheckIn'] : $reserva['checkIn'];
        $zona = $reserva['zonaHoraria'];
        $fechaLocal = gestaloFechaReservaLocal($fechaUtc, $zona, 'Y-m-d');
        if ($idAlojamiento < 1 || $fechaLocal === null) {
            throw new DomainException('Una reserva no tiene ingreso o alojamiento válido.');
        }
        if ($fechaLocal === $ahora->setTimezone(new DateTimeZone($zona))->format('Y-m-d')) {
            $ingresos[$idAlojamiento] = true;
        }
    }
    return $ingresos;
}

function gestaloListasMenu(array $alojamientos, ?int $idEmpresa, array $ingresosHoy): array
{
    gestaloAlojamientosUnicosMenu($alojamientos);
    $grupos = ['disponibles' => [], 'ocupados' => []];
    foreach ($alojamientos as $alojamiento) {
        $disponible = (string) $alojamiento['disponible'];
        if ($disponible !== '0' && $disponible !== '1') {
            throw new UnexpectedValueException('Disponibilidad de alojamiento no valida.');
        }
        $idInmueble = (int) $alojamiento['idInmueble'];
        $idAlojamiento = (int) $alojamiento['idAlojamiento'];
        $tipo = $disponible === '1' && !isset($ingresosHoy[$idAlojamiento]) ? 'disponibles' : 'ocupados';
        if ((int) $alojamiento['esAlojamiento'] === 1) {
            if (isset($grupos[$tipo][$idInmueble])) {
                throw new UnexpectedValueException('Un inmueble tiene varios alojamientos únicos habilitados.');
            }
            $grupos[$tipo][$idInmueble] = [
                $alojamiento['nombreInmueble'], null,
                '../Modulos/GESTALO/Nucleo/calendario.php?id=' . $idAlojamiento
                    . ($idEmpresa !== null ? '&empresa=' . $idEmpresa : ''),
                'inmueble-' . $idInmueble, GESTALO_ICONO_CALENDARIO,
            ];
            continue;
        }
        if (!isset($grupos[$tipo][$idInmueble])) {
            $grupos[$tipo][$idInmueble] = [
                $alojamiento['nombreInmueble'], [], null, 'inmueble-' . $idInmueble, GESTALO_ICONO_INMUEBLE,
            ];
        }
        $grupos[$tipo][$idInmueble][1][] = gestaloAccesoAlojamientoMenu($alojamiento, $idEmpresa);
    }

    return [
        'disponibles' => array_values($grupos['disponibles']),
        'ocupados' => array_values($grupos['ocupados']),
    ];
}

