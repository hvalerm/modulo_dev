<?php
require_once __DIR__ . '/consultas.php';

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
    return [
        'alojamiento' => $alojamiento, 'inmueble' => $inmueble, 'huesped' => $huesped,
        'modo' => $modo, 'inicio' => $inicio, 'fin' => $fin, 'importe' => $importe,
        'alcanceTarifa' => $alcanceTarifa,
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
        foreach (gestaloFechasNochesEstancia($datos['inicio'], $datos['fin'], $datos['inmueble']['zonaHoraria']) as $fecha) {
            $noches->execute([$empresa, $id, $fecha, $datos['importe']['precio']]);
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
