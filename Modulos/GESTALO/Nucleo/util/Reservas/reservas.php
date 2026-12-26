<?php
require_once __DIR__ . '/../Compartidos/consultas.php';

function gestaloIntervaloReserva(array $alojamiento, string $entrada, string $salida, ?DateTimeImmutable $ahora = null): array
{
    if (!in_array($alojamiento['zonaHoraria'], DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
        throw new UnexpectedValueException('Zona horaria del inmueble no válida.');
    }
    if (!is_string($alojamiento['horaEntrada'] ?? null) || !is_string($alojamiento['horaSalida'] ?? null)) {
        throw new DomainException('Configura primero los horarios de entrada y salida del inmueble.');
    }
    $zona = new DateTimeZone($alojamiento['zonaHoraria']);
    $ahora ??= new DateTimeImmutable('now', $zona);
    if ($entrada < $ahora->setTimezone($zona)->format('Y-m-d') || $salida <= $entrada) {
        throw new InvalidArgumentException('Selecciona dos fechas distintas, desde hoy en adelante.');
    }
    $inicio = gestaloFechaLocalReserva($entrada, $alojamiento['horaEntrada'], $zona);
    $fin = gestaloFechaLocalReserva($salida, $alojamiento['horaSalida'], $zona);
    if ($fin <= $inicio) {
        throw new InvalidArgumentException('La salida prevista debe ser posterior a la entrada prevista.');
    }
    $utc = new DateTimeZone('UTC');
    return [$inicio->setTimezone($utc)->format('Y-m-d H:i:s'), $fin->setTimezone($utc)->format('Y-m-d H:i:s')];
}

function gestaloValidarExtrasReserva(array $entrada, array $fechas, int $totalBase): array
{
    $cargos = $entrada['cargosExtra'] ?? [];
    if (!is_array($cargos)) {
        throw new InvalidArgumentException('Los cargos extra no son válidos.');
    }
    $resultado = [];
    $total = $totalBase;
    foreach ($cargos as $cargo) {
        if (!is_array($cargo) || !is_string($cargo['importe'] ?? null)
            || !is_string($cargo['descripcion'] ?? null) || !is_array($cargo['noches'] ?? null)) {
            throw new InvalidArgumentException('Completa los datos de cada cargo extra.');
        }
        $importe = gestaloCentavos($cargo['importe']);
        $descripcion = trim($cargo['descripcion']);
        if ($importe <= 0 || $importe > 9999999999999 || mb_strlen($descripcion, 'UTF-8') > 255) {
            throw new InvalidArgumentException('El cargo debe ser mayor que cero y su descripción no puede superar 255 caracteres.');
        }
        $noches = array_values($cargo['noches']);
        if ($noches === [] || count(array_unique($noches, SORT_REGULAR)) !== count($noches)) {
            throw new InvalidArgumentException('Selecciona al menos una noche distinta para cada cargo extra.');
        }
        foreach ($noches as $fecha) {
            if (!is_string($fecha) || !in_array($fecha, $fechas, true)) {
                throw new InvalidArgumentException('Las noches de cada cargo deben pertenecer a la reserva.');
            }
        }
        sort($noches);
        if (count($noches) > intdiv(999999999999999 - $total, $importe)) {
            throw new InvalidArgumentException('El total de la reserva supera el máximo permitido.');
        }
        $total += $importe * count($noches);
        $resultado[] = ['importe' => gestaloImporte($importe), 'descripcion' => $descripcion, 'noches' => $noches];
    }
    return ['cargos' => $resultado, 'total' => gestaloImporte($total)];
}

function gestaloValidarAcompanantesReserva(PDO $pdo, int $empresa, array $entrada, array $titular, string $modoTitular, bool $bloquear): array
{
    $acompanantes = $entrada['acompanantes'] ?? [];
    if (!is_array($acompanantes)) {
        throw new InvalidArgumentException('Los acompañantes no son válidos.');
    }
    $resultado = [];
    $ids = $modoTitular === 'existente' ? [(int) $titular['idHuesped']] : [];
    $documentos = [mb_strtolower($titular['tipoDocumento'] . '|' . $titular['numeroDocumento'], 'UTF-8')];
    foreach ($acompanantes as $acompanante) {
        if (!is_array($acompanante)) {
            throw new InvalidArgumentException('Los datos de un acompañante no son válidos.');
        }
        $modo = $acompanante['tipo'] ?? null;
        if ($modo === 'existente') {
            $id = filter_var($acompanante['idHuesped'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $huesped = $id ? gestaloBuscarHuesped($pdo, $empresa, $id, $bloquear) : null;
            if ($huesped === null || in_array($id, $ids, true)) {
                throw new DomainException('Selecciona acompañantes distintos de la misma empresa y del titular.');
            }
            if (!in_array((string) $huesped['vetado'], ['0', '1'], true)
                || !in_array($acompanante['estadoVetado'] ?? null, ['0', '1'], true)
                || (int) $acompanante['estadoVetado'] !== (int) $huesped['vetado']) {
                throw new DomainException('El estado de un acompañante cambió. Vuelve a seleccionarlo.');
            }
            $ids[] = $id;
        } elseif ($modo === 'nuevo') {
            $campo = static fn(string $nombre): string => is_string($acompanante[$nombre] ?? null) ? $acompanante[$nombre] : '';
            $huesped = gestaloValidarDatosHuesped(
                $empresa, $campo('nombres'), $campo('apellidos'), $campo('tipoDocumento'), $campo('numeroDocumento'),
                $campo('fechaNacimiento'), $campo('nacionalidad'), $campo('telefono'), $campo('correo'), $campo('direccion')
            );
        } else {
            throw new InvalidArgumentException('Selecciona un acompañante existente o nuevo.');
        }
        $documento = mb_strtolower($huesped['tipoDocumento'] . '|' . $huesped['numeroDocumento'], 'UTF-8');
        if (in_array($documento, $documentos, true)) {
            throw new InvalidArgumentException('El titular y los acompañantes deben tener documentos distintos.');
        }
        $documentos[] = $documento;
        $resultado[] = ['tipo' => $modo, 'huesped' => $huesped];
    }
    return $resultado;
}

function gestaloDatosReserva(PDO $pdo, int $empresa, int $idAlojamiento, array $entrada, bool $bloquear = false): array
{
    $alojamiento = gestaloBuscarDatosAlojamiento($pdo, $empresa, $idAlojamiento, $bloquear);
    if ($alojamiento === null || (int) $alojamiento['habilitado'] !== 1) {
        throw new DomainException('El alojamiento no existe o no está habilitado.');
    }
    $inmueble = gestaloBuscarInmueble($pdo, $empresa, (int) $alojamiento['idInmueble'], $bloquear);
    if ($inmueble === null || (int) $inmueble['habilitado'] !== 1) {
        throw new DomainException('El inmueble no existe o no está habilitado.');
    }
    $desde = is_string($entrada['fechaEntrada'] ?? null) ? $entrada['fechaEntrada'] : '';
    $hasta = is_string($entrada['fechaSalida'] ?? null) ? $entrada['fechaSalida'] : '';
    [$inicio, $fin] = gestaloIntervaloReserva($inmueble, $desde, $hasta);
    $alcanceTarifa = $entrada['alcanceTarifa'] ?? 'actual';
    if (!in_array($alcanceTarifa, ['actual', 'reserva', 'alojamiento'], true)) {
        throw new InvalidArgumentException('Selecciona un alcance válido para el precio.');
    }
    if ($alcanceTarifa === 'actual') {
        if (($entrada['precioTarifa'] ?? '') !== '') {
            throw new InvalidArgumentException('El precio indicado no corresponde al alcance seleccionado.');
        }
        $precio = (string) $alojamiento['precio'];
    } else {
        if (!is_string($entrada['precioTarifa'] ?? null)) {
            throw new InvalidArgumentException('Ingresa el nuevo precio por noche.');
        }
        $precio = gestaloValidarPrecio($entrada['precioTarifa']);
    }
    $importe = gestaloTotalReserva($precio, $desde, $hasta);
    gestaloComprobarDisponibilidadReserva($pdo, $empresa, $idAlojamiento, $inicio, $fin);
    $modo = $entrada['tipoHuesped'] ?? null;
    if ($modo === 'existente') {
        $idHuesped = filter_var($entrada['idHuesped'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $huesped = $idHuesped ? gestaloBuscarHuesped($pdo, $empresa, $idHuesped, $bloquear) : null;
        if ($huesped === null) {
            throw new DomainException('Selecciona un huésped de esta empresa.');
        }
        if (!in_array((string) $huesped['vetado'], ['0', '1'], true)) {
            throw new UnexpectedValueException('El estado del huésped no es válido.');
        }
        if (!in_array($entrada['estadoVetado'] ?? null, ['0', '1'], true)
            || (int) $entrada['estadoVetado'] !== (int) $huesped['vetado']) {
            throw new DomainException('El estado del huésped cambió. Vuelve a seleccionarlo y revisa el aviso.');
        }
    } elseif ($modo === 'nuevo') {
        $campo = static fn(string $nombre): string => is_string($entrada[$nombre] ?? null) ? $entrada[$nombre] : '';
        $huesped = gestaloValidarDatosHuesped(
            $empresa, $campo('nombres'), $campo('apellidos'), $campo('tipoDocumento'), $campo('numeroDocumento'),
            $campo('fechaNacimiento'), $campo('nacionalidad'), $campo('telefono'), $campo('correo'), $campo('direccion')
        );
    } else {
        throw new InvalidArgumentException('Selecciona un huésped existente o nuevo.');
    }
    $acompanantes = gestaloValidarAcompanantesReserva($pdo, $empresa, $entrada, $huesped, $modo, $bloquear);
    $extras = gestaloValidarExtrasReserva(
        $entrada, gestaloFechasNochesReserva($inicio, $fin, $inmueble['zonaHoraria']), gestaloCentavos($importe['total'])
    );
    $importe['total'] = $extras['total'];
    return [
        'alojamiento' => $alojamiento, 'inmueble' => $inmueble, 'huesped' => $huesped,
        'modo' => $modo, 'inicio' => $inicio, 'fin' => $fin, 'importe' => $importe,
        'alcanceTarifa' => $alcanceTarifa, 'acompanantes' => $acompanantes, 'cargosExtra' => $extras['cargos'],
    ];
}

function gestaloGuardarReserva(PDO $pdo, int $empresa, int $idAlojamiento, array $entrada, array $confirmados): int
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $empresa);
        $datos = gestaloDatosReserva($pdo, $empresa, $idAlojamiento, $entrada, true);
        if ($datos !== $confirmados) {
            throw new DomainException('Los datos cambiaron desde la confirmación. Revisa y solicita nuevamente la reserva.');
        }
        $idHuesped = $datos['modo'] === 'nuevo'
            ? gestaloInsertarHuesped($pdo, $empresa, $datos['huesped'])
            : (int) $datos['huesped']['idHuesped'];
        $stmt = $pdo->prepare(
            "INSERT INTO vw_gestalo_estancias (idEmpresa, idAlojamiento, idHuespedTitular, previstoCheckIn, previstoCheckOut,
                precioNoche, monedaReserva, totalReserva, estado)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'reservada')"
        );
        $stmt->execute([$empresa, $idAlojamiento, $idHuesped, $datos['inicio'], $datos['fin'],
            $datos['importe']['precio'], $datos['alojamiento']['tipoMoneda'], $datos['importe']['total']]);
        $id = (int) $pdo->lastInsertId();
        $noches = $pdo->prepare(
            'INSERT INTO vw_gestalo_estancias_noches (idEmpresa, idEstancia, fecha, precioNoche) VALUES (?, ?, ?, ?)'
        );
        foreach (gestaloFechasNochesReserva($datos['inicio'], $datos['fin'], $datos['inmueble']['zonaHoraria']) as $fecha) {
            $noches->execute([$empresa, $id, $fecha, $datos['importe']['precio']]);
        }
        $insertarAcompanante = $pdo->prepare(
            'INSERT INTO vw_gestalo_estancias_acompanantes (idEmpresa, idEstancia, idHuesped) VALUES (?, ?, ?)'
        );
        foreach ($datos['acompanantes'] as $acompanante) {
            $idAcompanante = $acompanante['tipo'] === 'nuevo'
                ? gestaloInsertarHuesped($pdo, $empresa, $acompanante['huesped'])
                : (int) $acompanante['huesped']['idHuesped'];
            $insertarAcompanante->execute([$empresa, $id, $idAcompanante]);
        }
        $insertarCargo = $pdo->prepare(
            'INSERT INTO vw_gestalo_estancias_cargos_extra (idEmpresa, idEstancia, importeNoche, descripcion) VALUES (?, ?, ?, ?)'
        );
        $insertarNocheCargo = $pdo->prepare(
            'INSERT INTO vw_gestalo_estancias_cargos_extra_noches (idEmpresa, idEstancia, idCargoExtra, fecha) VALUES (?, ?, ?, ?)'
        );
        foreach ($datos['cargosExtra'] as $cargo) {
            $insertarCargo->execute([$empresa, $id, $cargo['importe'], $cargo['descripcion'] === '' ? null : $cargo['descripcion']]);
            $idCargo = (int) $pdo->lastInsertId();
            foreach ($cargo['noches'] as $fecha) {
                $insertarNocheCargo->execute([$empresa, $id, $idCargo, $fecha]);
            }
        }
        if ($datos['alcanceTarifa'] === 'alojamiento') {
            $precio = $pdo->prepare(
                'UPDATE vw_gestalo_alojamientos SET precio = ?
                 WHERE idEmpresa = ? AND idAlojamiento = ? AND eliminado = 0'
            );
            $precio->execute([$datos['importe']['precio'], $empresa, $idAlojamiento]);
            if ($precio->rowCount() === 0
                && gestaloValidarPrecio((string) $datos['alojamiento']['precio']) !== $datos['importe']['precio']) {
                throw new DomainException('No se pudo actualizar el precio del alojamiento.');
            }
        }
        $pdo->commit();
        return $id;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
