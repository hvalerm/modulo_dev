<?php
function gestaloReservasAnteriores(array $reservas, ?DateTimeImmutable $ahora = null): array
{
    $ahora ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $anteriores = [];
    $sinSalida = 0;
    foreach ($reservas as $reserva) {
        if (($reserva['estado'] ?? null) === 'en curso') continue;
        $valor = $reserva['checkOut'] ?? $reserva['previstoCheckOut'];
        if ($valor === null) {
            $sinSalida++;
            continue;
        }
        $salida = gestaloFechaSqlReserva($valor);
        if ($salida === null) {
            throw new DomainException('Una reserva tiene una fecha de salida inválida. Contacta al administrador.');
        }
        if ($salida < $ahora) $anteriores[] = $reserva;
    }
    return ['reservas' => $anteriores, 'sinSalida' => $sinSalida];
}

function gestaloReservasActuales(array $reservas, ?DateTimeImmutable $ahora = null): array
{
    $ahora ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $actuales = [];
    foreach ($reservas as $reserva) {
        if ($reserva['estado'] !== 'en curso') continue;
        $entrada = gestaloFechaSqlReserva($reserva['checkIn'] ?? null);
        if ($entrada === null) {
            throw new DomainException('Una reserva en curso tiene fechas inválidas. Contacta al administrador.');
        }
        if ($entrada <= $ahora) $actuales[] = $reserva;
    }
    return $actuales;
}

function gestaloReservaCancelable(array $reserva, ?DateTimeImmutable $ahora = null): bool
{
    if (($reserva['estado'] ?? null) !== 'reservada' || ($reserva['checkIn'] ?? null) !== null) {
        return false;
    }
    $entrada = gestaloFechaSqlReserva(is_string($reserva['previstoCheckIn'] ?? null) ? $reserva['previstoCheckIn'] : null);
    $salida = gestaloFechaSqlReserva(is_string($reserva['previstoCheckOut'] ?? null) ? $reserva['previstoCheckOut'] : null);
    $ahora ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
    return $entrada !== null && $salida !== null && $salida > $entrada && $salida > $ahora;
}

function gestaloReservaAnulable(array $reserva): bool
{
    return in_array($reserva['estado'] ?? null, ['en curso', 'finalizada'], true);
}

function gestaloHistorialAnulacion(PDO $pdo, int $empresa, int $idEstancia): ?array
{
    $stmt = $pdo->prepare(
        'SELECT idLog, estadoAnterior, estadoNuevo FROM vw_gestalo_estancias_cambios_estado
         WHERE idEmpresa = ? AND idEstancia = ? ORDER BY idLog DESC LIMIT 1'
    );
    $stmt->execute([$empresa, $idEstancia]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($fila === false || $fila['estadoNuevo'] !== 'anulada'
        || !in_array($fila['estadoAnterior'], ['en curso', 'finalizada'], true)) {
        return null;
    }
    return ['idLog' => (string) $fila['idLog'], 'estado' => $fila['estadoAnterior']];
}

function gestaloDatosReversionReserva(PDO $pdo, int $empresa, array $reserva, string $destino): array
{
    if (($reserva['estado'] ?? null) !== 'anulada') {
        throw new DomainException('Solo se puede revertir una reserva anulada.');
    }
    if (!in_array($destino, ['en curso', 'finalizada'], true)) {
        throw new InvalidArgumentException('Selecciona el estado al que volverá la reserva.');
    }
    $historial = gestaloHistorialAnulacion($pdo, $empresa, (int) $reserva['idEstancia']);
    if ($historial !== null && $historial['estado'] !== $destino) {
        throw new DomainException('El estado seleccionado no coincide con el estado anterior registrado.');
    }
    return [
        'estado' => $reserva['estado'], 'idAlojamiento' => $reserva['idAlojamiento'],
        'idHuespedTitular' => $reserva['idHuespedTitular'], 'checkIn' => $reserva['checkIn'],
        'checkOut' => $reserva['checkOut'], 'zonaHoraria' => $reserva['zonaHoraria'],
        'historial' => $historial,
    ];
}

function gestaloReservaConfirmable(array $reserva): bool
{
    if (($reserva['estado'] ?? null) !== 'reservada'
        || !is_string($reserva['previstoCheckIn'] ?? null)
        || !is_string($reserva['previstoCheckOut'] ?? null)) {
        return false;
    }
    $salida = gestaloFechaSqlReserva($reserva['previstoCheckOut']);
    $entrada = gestaloFechaSqlReserva($reserva['previstoCheckIn']);
    if ($entrada === null || $salida === null || $salida <= $entrada) {
        return false;
    }
    return gestaloFechaReservaLocal($reserva['previstoCheckIn'], $reserva['zonaHoraria'] ?? null, 'Y-m-d') !== null;
}

function gestaloAccionesListadoReserva(array $reserva, ?DateTimeImmutable $ahora = null): array
{
    return [
        'modificar' => in_array($reserva['estado'] ?? null, ['reservada', 'en curso', 'finalizada'], true),
        'confirmar' => gestaloReservaConfirmable($reserva),
        'anular' => gestaloReservaAnulable($reserva),
        'cancelar' => gestaloReservaCancelable($reserva, $ahora),
        'revertir' => ($reserva['estado'] ?? null) === 'anulada',
    ];
}

function gestaloRevertirAnulacionReserva(PDO $pdo, int $empresa, int $idEstancia, string $destino, array $confirmados): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $empresa);
        $actual = gestaloBuscarReserva($pdo, $empresa, $idEstancia, true);
        if ($actual === null) {
            throw new DomainException('La reserva no existe o no pertenece a esta empresa.');
        }
        if (gestaloDatosReversionReserva($pdo, $empresa, $actual, $destino) !== $confirmados) {
            throw new DomainException('La reserva o su historial cambió desde la revisión. Solicita nuevamente la acción.');
        }
        if ($destino === 'en curso') {
            $entrada = gestaloFechaSqlReserva($actual['checkIn']);
            $salida = gestaloFechaSqlReserva($actual['checkOut'] ?? $actual['previstoCheckOut']);
            if ($entrada === null || $salida === null || $salida <= $entrada) {
                throw new DomainException('La reserva necesita fechas de entrada y salida válidas para volver a estar en curso.');
            }
            if (gestaloBuscarDatosAlojamiento($pdo, $empresa, (int) $actual['idAlojamiento'], true) === null) {
                throw new DomainException('No se puede reactivar una reserva de un alojamiento o inmueble eliminado.');
            }
            gestaloComprobarDisponibilidadReserva($pdo, $empresa, (int) $actual['idAlojamiento'],
                $actual['checkIn'], ($actual['checkOut'] ?? $actual['previstoCheckOut']), $idEstancia);
        }
        $stmt = $pdo->prepare('UPDATE vw_gestalo_estancias SET estado = ? WHERE idEmpresa = ? AND idEstancia = ?');
        $stmt->execute([$destino, $empresa, $idEstancia]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function gestaloComprobarDisponibilidadReserva(PDO $pdo, int $empresa, int $alojamiento, string $inicio, string $fin, ?int $excluir = null): void
{
    $stmt = $pdo->prepare(
        "SELECT idEstancia, estado, previstoCheckIn, previstoCheckOut, checkIn, checkOut
         FROM vw_gestalo_estancias
         WHERE idEmpresa = ? AND idAlojamiento = ? AND estado IN ('reservada', 'en curso')"
        . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' && $pdo->inTransaction() ? ' FOR UPDATE' : '')
    );
    $stmt->execute([$empresa, $alojamiento]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $reserva) {
        if ((int) $reserva['idEstancia'] === $excluir) {
            continue;
        }
        $desde = $reserva['estado'] === 'reservada' ? $reserva['previstoCheckIn'] : $reserva['checkIn'];
        $hasta = $reserva['estado'] === 'reservada' ? $reserva['previstoCheckOut'] : null;
        if (!is_string($desde) || gestaloFechaSqlReserva($desde) === null
            || ($reserva['estado'] === 'reservada' && (!is_string($hasta)
                || gestaloFechaSqlReserva($hasta) === null || $hasta <= $desde))) {
            throw new DomainException('Una reserva activa no tiene fechas válidas. Contacta al administrador.');
        }
        if ($desde < $fin && ($hasta === null || $hasta > $inicio)) {
            throw new DomainException('El horario seleccionado se solapa con una reserva o reserva activa.');
        }
    }
}

