<?php
function gestaloConfirmarReserva(
    PDO $pdo,
    int $idEmpresa,
    int $idEstancia,
    array $confirmados
): void
{
    gestaloCobrosIniciarTransaccion($pdo);
    try {
        $actual = gestaloCobrosBloquearReserva($pdo, $idEmpresa, $idEstancia);
        if (($confirmados['reserva'] ?? null) !== $actual
            || ($confirmados['detalle'] ?? null) !== gestaloCobrosLeerDetalleLegado($pdo, $idEmpresa, $actual)) {
            throw new DomainException('La reserva o su detalle cambió desde la revisión. Revisa nuevamente sus datos.');
        }
        if ($actual['estado'] !== 'reservada'
            || $actual['previstoCheckIn'] === null || $actual['previstoCheckOut'] === null) {
            throw new DomainException('Solo se puede confirmar una reserva con ambos previstos completos.');
        }
        if ($actual['previstoCheckOut'] <= $actual['previstoCheckIn']) {
            throw new DomainException('El previsto check-out debe ser posterior al previsto check-in.');
        }
        if (!gestaloReservaConfirmable($actual)) {
            throw new DomainException('La reserva debe tener fechas previstas válidas.');
        }
        $checkIn = $confirmados['checkIn'] ?? null;
        if (!is_string($checkIn) || gestaloFechaSqlReserva($checkIn) === null || $checkIn >= $actual['previstoCheckOut']) {
            throw new DomainException('El check-in debe ser válido y anterior a la salida prevista.');
        }
        gestaloComprobarDisponibilidadReserva(
            $pdo, $idEmpresa, (int) $actual['idAlojamiento'],
            $checkIn, $actual['previstoCheckOut'], $idEstancia
        );
        gestaloCobrosVersionOriginal($pdo, $idEmpresa, $actual);
        $stmt = $pdo->prepare(
            'UPDATE vw_gestalo_estancias SET checkIn = ?, checkOut = NULL, estado = ?
             WHERE idEmpresa = ? AND idEstancia = ?'
        );
        $stmt->execute([$checkIn, 'en curso', $idEmpresa, $idEstancia]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloReservaAnteriorSinConfirmar(array $reserva, ?DateTimeImmutable $ahora = null): bool
{
    if (($reserva['estado'] ?? null) !== 'reservada'
        || ($reserva['checkIn'] ?? null) !== null || ($reserva['checkOut'] ?? null) !== null) {
        return false;
    }
    $salida = $reserva['previstoCheckOut'] ?? null;
    $fecha = is_string($salida) ? gestaloFechaSqlReserva($salida) : null;
    return $fecha !== null && $fecha < ($ahora ?? new DateTimeImmutable('now', new DateTimeZone('UTC')));
}

function gestaloPrepararValidacionEstancia(PDO $pdo, int $empresa, array $reserva): array
{
    if (!gestaloReservaAnteriorSinConfirmar($reserva)) {
        throw new DomainException('Solo se pueden validar reservas pendientes sin check-in ni check-out cuya salida prevista ya pasó.');
    }
    $plan = gestaloCobrosPrepararSeleccionConfirmacion($pdo, $empresa, $reserva, [
        'checkIn' => $reserva['previstoCheckIn'], 'checkOut' => $reserva['previstoCheckOut'],
        'baseCobro' => 'previstas',
    ]);
    if ($plan['totalSeleccionado'] !== $reserva['totalReserva']) {
        throw new DomainException('El total de noches y cargos no coincide con el importe reservado.');
    }
    $plan['cabecera']['estado'] = 'finalizada';
    $acumulado = gestaloCobrosUltimoAcumulado($pdo, $empresa, (int) $reserva['idEstancia']);
    if ($acumulado !== null && ($acumulado['moneda'] !== $reserva['monedaReserva']
        || gestaloCentavos((string) $acumulado['importe']) > gestaloCentavos($plan['totalSeleccionado']))) {
        throw new DomainException('El cobro registrado usa otra moneda o supera el total reservado. Revisa el historial antes de validar la estancia.');
    }
    return [
        'reserva' => $reserva, 'plan' => $plan, 'acumulado' => $acumulado,
        'version' => gestaloCobrosUltimaVersion($pdo, $empresa, (int) $reserva['idEstancia']),
    ];
}

function gestaloValidarEstanciaAnterior(PDO $pdo, int $empresa, int $idEstancia, array $confirmados): void
{
    gestaloCobrosIniciarTransaccion($pdo);
    try {
        $actual = gestaloCobrosBloquearReserva($pdo, $empresa, $idEstancia);
        if (gestaloPrepararValidacionEstancia($pdo, $empresa, $actual) !== $confirmados) {
            throw new DomainException('La reserva o sus cobros cambiaron desde la revisión. Vuelve a validar la estancia.');
        }
        gestaloComprobarDisponibilidadReserva(
            $pdo, $empresa, (int) $actual['idAlojamiento'],
            $actual['previstoCheckIn'], $actual['previstoCheckOut'], $idEstancia
        );
        $original = $pdo->prepare(
            "SELECT version FROM vw_gestalo_cobro_versiones
             WHERE idEmpresa = ? AND idEstancia = ? AND clase = 'original' LIMIT 1"
        );
        $original->execute([$empresa, $idEstancia]);
        if ($original->fetchColumn() === false) {
            gestaloCobrosVersionOriginal($pdo, $empresa, $actual);
        }
        gestaloCobrosGuardarSeleccion($pdo, $empresa, $idEstancia, $confirmados['plan']);
        gestaloCobrosRegistrarAcumulado(
            $pdo, $empresa, $actual, $confirmados['plan']['totalSeleccionado'],
            'Estancia anterior validada por el usuario: importe completo declarado pagado, con fechas previstas de entrada y salida'
        );
        $stmt = $pdo->prepare(
            "UPDATE vw_gestalo_estancias SET checkIn = ?, checkOut = ?, estado = 'finalizada'
             WHERE idEmpresa = ? AND idEstancia = ? AND estado = 'reservada'
               AND checkIn IS NULL AND checkOut IS NULL"
        );
        $stmt->execute([$actual['previstoCheckIn'], $actual['previstoCheckOut'], $empresa, $idEstancia]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('La reserva ya no está pendiente de validación.');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function gestaloCambiarEstadoReserva(PDO $pdo, int $idEmpresa, int $idEstancia, string $estado): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarReserva($pdo, $idEmpresa, $idEstancia, true);
        if ($actual === null) {
            throw new DomainException('La reserva no existe o no pertenece a esta empresa.');
        }
        $permitido = $estado === 'anulada' && gestaloReservaAnulable($actual);
        if (!$permitido) {
            throw new DomainException('La reserva no admite la acción solicitada en su estado actual.');
        }

        $stmt = $pdo->prepare(
            'UPDATE vw_gestalo_estancias SET estado = ?
             WHERE idEmpresa = ? AND idEstancia = ?'
        );
        $stmt->execute([$estado, $idEmpresa, $idEstancia]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloRegistrarCheckout(PDO $pdo, int $empresa, int $idEstancia, array $confirmados): void
{
    gestaloCobrosIniciarTransaccion($pdo);
    try {
        $actual = gestaloCobrosBloquearReserva($pdo, $empresa, $idEstancia);
        if ($actual !== ($confirmados['reserva'] ?? null) || $actual['estado'] !== 'en curso') {
            throw new DomainException('La reserva cambió desde la revisión. Vuelve a revisar la salida.');
        }
        $criterios = $confirmados['criterios'] ?? null;
        if (!is_array($criterios)
            || gestaloCobrosPrepararCheckout($pdo, $empresa, $actual, $criterios) !== ($confirmados['plan'] ?? null)) {
            throw new DomainException('El detalle de cobro cambió desde la revisión. Vuelve a revisar la salida.');
        }
        if (gestaloCobrosUltimaVersion($pdo, $empresa, $idEstancia, true) === null) {
            gestaloCobrosVersionOriginal($pdo, $empresa, $actual);
        }
        gestaloCobrosGuardarSeleccion($pdo, $empresa, $idEstancia, $confirmados['plan']);
        $stmt = $pdo->prepare(
            "UPDATE vw_gestalo_estancias SET checkOut = ?, estado = 'finalizada'
             WHERE idEmpresa = ? AND idEstancia = ? AND estado = 'en curso'"
        );
        $stmt->execute([$criterios['checkOut'], $empresa, $idEstancia]);
        if ($stmt->rowCount() !== 1) throw new DomainException('La reserva ya no está en curso.');
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function gestaloCancelarReserva(PDO $pdo, int $empresa, int $idEstancia, array $entrada, array $confirmados): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $empresa);
        $actual = gestaloBuscarReserva($pdo, $empresa, $idEstancia, true);
        if ($actual === null || !gestaloReservaCancelable($actual)) {
            throw new DomainException('La reserva ya no se puede cancelar.');
        }
        if ($actual !== $confirmados) {
            throw new DomainException('La reserva cambió desde la confirmación. Revisa y solicita nuevamente la cancelación.');
        }
        $cargo = gestaloCalcularCancelacion($actual, $entrada);
        $stmt = $pdo->prepare(
            "UPDATE vw_gestalo_estancias SET estado = 'cancelada', modalidadCancelacion = ?,
             valorCancelacion = ?, montoCancelacion = ?, estadoCobroCancelacion = ?
             WHERE idEmpresa = ? AND idEstancia = ?"
        );
        $stmt->execute([$cargo['modalidadCancelacion'], $cargo['valorCancelacion'], $cargo['montoCancelacion'],
            $cargo['estadoCobroCancelacion'], $empresa, $idEstancia]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
