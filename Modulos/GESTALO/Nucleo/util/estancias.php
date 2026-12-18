<?php
require_once __DIR__ . '/importes.php';

function gestaloMensajeErrorInterfazEstancias(PDOException $error): string
{
    $codigoMysql = isset($error->errorInfo[1]) ? (int) $error->errorInfo[1] : 0;
    if ($codigoMysql === 1054) {
        return 'No se pudo completar la consulta de estancias. Contacta al administrador para revisar el registro de errores.';
    }
    if ($codigoMysql === 1356) {
        return 'Una vista requerida no es válida o su DEFINER no tiene los permisos necesarios. Contacta al administrador.';
    }
    if ($codigoMysql === 1146) {
        return 'Falta una tabla o vista requerida para estancias. Contacta al administrador.';
    }
    if (in_array($codigoMysql, [1142, 1143], true)) {
        return 'La cuenta de GESTALO no tiene los permisos necesarios para esta operación.';
    }
    return 'No se pudieron cargar o guardar los datos de la estancia.';
}

function gestaloMensajeErrorConexionEstancias(RuntimeException $error): string
{
    $mensaje = $error->getMessage();
    if (in_array($mensaje, [
        'Falta configurar DB_NAME_GESTALO.',
        'Falta configurar DB_HOST.',
        'Falta configurar DB_PORT.',
        'Falta configurar DB_USER.',
        'Falta configurar DB_PASS.',
        'DB_PORT debe ser un puerto válido.',
    ], true)) {
        return $mensaje;
    }
    return 'No se pudieron cargar o guardar los datos de la estancia.';
}

function gestaloListarEstancias(PDO $pdo, int $idEmpresa): array
{
    $stmt = $pdo->prepare(
        'SELECT e.idEstancia, e.idAlojamiento, e.idHuespedTitular, e.previstoCheckIn,
                e.previstoCheckOut, e.checkIn, e.checkOut, e.precioNoche, e.monedaReserva, e.totalReserva,
                e.modalidadCancelacion, e.valorCancelacion, e.montoCancelacion, e.estadoCobroCancelacion, e.estado, i.zonaHoraria,
                COALESCE(a.nombreAlojamiento, \'Alojamiento no disponible\') AS nombreAlojamiento,
                COALESCE(h.nombres, \'\') AS nombres,
                COALESCE(h.apellidos, \'\') AS apellidos
         FROM vw_gestalo_estancias e
         LEFT JOIN vw_gestalo_alojamientos a
           ON a.idEmpresa = e.idEmpresa AND a.idAlojamiento = e.idAlojamiento
         LEFT JOIN vw_gestalo_huespedes h
           ON h.idEmpresa = e.idEmpresa AND h.idHuesped = e.idHuespedTitular
         LEFT JOIN vw_gestalo_inmuebles i
           ON i.idEmpresa = a.idEmpresa AND i.idInmueble = a.idInmueble
         WHERE e.idEmpresa = ?
         ORDER BY COALESCE(e.previstoCheckIn, e.checkIn) DESC, e.idEstancia DESC'
    );
    $stmt->execute([$idEmpresa]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloBuscarEstancia(PDO $pdo, int $idEmpresa, int $idEstancia, bool $bloquear = false): ?array
{
    $sql = 'SELECT e.idEstancia, e.idEmpresa, e.idAlojamiento, e.idHuespedTitular,
                   e.previstoCheckIn, e.previstoCheckOut, e.checkIn, e.checkOut, e.estado,
                   e.precioNoche, e.monedaReserva, e.totalReserva,
                   e.modalidadCancelacion, e.valorCancelacion, e.montoCancelacion, e.estadoCobroCancelacion,
                   i.zonaHoraria,
                   COALESCE(a.nombreAlojamiento, \'Alojamiento no disponible\') AS nombreAlojamiento,
                   COALESCE(h.nombres, \'\') AS nombres,
                   COALESCE(h.apellidos, \'\') AS apellidos
            FROM vw_gestalo_estancias e
            LEFT JOIN vw_gestalo_alojamientos a
              ON a.idEmpresa = e.idEmpresa AND a.idAlojamiento = e.idAlojamiento
            LEFT JOIN vw_gestalo_huespedes h
              ON h.idEmpresa = e.idEmpresa AND h.idHuesped = e.idHuespedTitular
            LEFT JOIN vw_gestalo_inmuebles i
              ON i.idEmpresa = a.idEmpresa AND i.idInmueble = a.idInmueble
            WHERE e.idEmpresa = ? AND e.idEstancia = ?';
    if ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idEmpresa, $idEstancia]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    return $fila === false ? null : $fila;
}

function gestaloParsearFechaEstancia(?string $valor, string $campo): ?string
{
    if ($valor === null || trim($valor) === '') {
        return null;
    }
    $valor = trim($valor);
    $formatos = ['Y-m-d\TH:i', 'Y-m-d H:i:s'];
    $fecha = false;
    foreach ($formatos as $formato) {
        $candidata = DateTimeImmutable::createFromFormat($formato, $valor, new DateTimeZone('UTC'));
        $errores = DateTimeImmutable::getLastErrors();
        if ($candidata !== false
            && ($errores === false || ($errores['warning_count'] === 0 && $errores['error_count'] === 0))
            && $candidata->format($formato) === $valor) {
            $fecha = $candidata;
            break;
        }
    }
    if (!$fecha) {
        throw new InvalidArgumentException('La fecha de ' . $campo . ' no es válida.');
    }
    return $fecha->format('Y-m-d H:i:s');
}

function gestaloValidarRangoEstancia(?string $entrada, ?string $salida, string $prefijo): void
{
    if ($entrada !== null && $salida !== null && $salida <= $entrada) {
        throw new InvalidArgumentException('La salida ' . $prefijo . ' debe ser posterior a la entrada ' . $prefijo . '.');
    }
}

function gestaloFechaSqlEstancia(?string $valor): ?DateTimeImmutable
{
    if ($valor === null) {
        return null;
    }
    $fecha = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $valor, new DateTimeZone('UTC'));
    $errores = DateTimeImmutable::getLastErrors();
    if ($fecha === false
        || ($errores !== false && ($errores['warning_count'] > 0 || $errores['error_count'] > 0))
        || $fecha->format('Y-m-d H:i:s') !== $valor) {
        return null;
    }
    return $fecha;
}

function gestaloReservaCancelable(array $estancia, ?DateTimeImmutable $ahora = null): bool
{
    if (($estancia['estado'] ?? null) !== 'reservada' || ($estancia['checkIn'] ?? null) !== null) {
        return false;
    }
    $entrada = gestaloFechaSqlEstancia(is_string($estancia['previstoCheckIn'] ?? null) ? $estancia['previstoCheckIn'] : null);
    $salida = gestaloFechaSqlEstancia(is_string($estancia['previstoCheckOut'] ?? null) ? $estancia['previstoCheckOut'] : null);
    $ahora ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
    return $entrada !== null && $salida !== null && $salida > $entrada && $salida > $ahora;
}

function gestaloEstanciaAnulable(array $estancia): bool
{
    return in_array($estancia['estado'] ?? null, ['en curso', 'finalizada'], true);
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
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $estancia) {
        if ((int) $estancia['idEstancia'] === $excluir) {
            continue;
        }
        $desde = $estancia['estado'] === 'reservada' ? $estancia['previstoCheckIn'] : $estancia['checkIn'];
        $hasta = $estancia['estado'] === 'reservada' ? $estancia['previstoCheckOut'] : $estancia['checkOut'];
        if (!is_string($desde) || !is_string($hasta)
            || gestaloFechaSqlEstancia($desde) === null || gestaloFechaSqlEstancia($hasta) === null || $hasta <= $desde) {
            throw new DomainException('Una estancia activa no tiene fechas válidas. Contacta al administrador.');
        }
        if ($desde < $fin && $hasta > $inicio) {
            throw new DomainException('El horario seleccionado se solapa con una reserva o estancia activa.');
        }
    }
}

function gestaloTotalTrasModificarEstancia(array $actual, array $datos): ?string
{
    $total = $actual['totalReserva'];
    if ($actual['precioNoche'] === null
        || ($actual['previstoCheckIn'] === $datos['previstoCheckIn'] && $actual['previstoCheckOut'] === $datos['previstoCheckOut'])) {
        return $total;
    }
    $desde = gestaloFechaSqlEstancia($datos['previstoCheckIn']);
    $hasta = gestaloFechaSqlEstancia($datos['previstoCheckOut']);
    if ($desde === null || $hasta === null || !is_string($actual['zonaHoraria'])
        || !in_array($actual['zonaHoraria'], DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
        throw new DomainException('No se puede recalcular el total sin fechas previstas y zona horaria válidas.');
    }
    $zona = new DateTimeZone($actual['zonaHoraria']);
    return gestaloTotalReserva((string) $actual['precioNoche'], $desde->setTimezone($zona)->format('Y-m-d'),
        $hasta->setTimezone($zona)->format('Y-m-d'))['total'];
}

function gestaloModificarEstancia(PDO $pdo, int $idEmpresa, int $idEstancia, array $datos, ?array $confirmados = null): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarEstancia($pdo, $idEmpresa, $idEstancia, true);
        if ($actual === null) {
            throw new DomainException('La estancia no existe o no pertenece a esta empresa.');
        }
        if ($confirmados !== null) {
            foreach ($confirmados as $campo => $valor) {
                if (!array_key_exists($campo, $actual) || $actual[$campo] !== $valor) {
                    throw new DomainException('La estancia cambió desde la confirmación. Revisa y solicita nuevamente la modificación.');
                }
            }
        }
        if (in_array($actual['estado'], ['cancelada', 'anulada'], true)) {
            throw new DomainException('Una estancia cancelada o anulada no puede modificarse.');
        }
        if (in_array($actual['estado'], ['reservada', 'en curso'], true)) {
            $inicio = $actual['estado'] === 'reservada' ? $datos['previstoCheckIn'] : $datos['checkIn'];
            $fin = $actual['estado'] === 'reservada' ? $datos['previstoCheckOut'] : $datos['checkOut'];
            if ($inicio === null || $fin === null || $fin <= $inicio) {
                throw new DomainException('Una estancia activa necesita fechas de entrada y salida completas y válidas.');
            }
            gestaloComprobarDisponibilidadReserva($pdo, $idEmpresa, (int) $actual['idAlojamiento'], $inicio, $fin, $idEstancia);
        }
        $total = gestaloTotalTrasModificarEstancia($actual, $datos);
        $stmt = $pdo->prepare(
            'UPDATE vw_gestalo_estancias
             SET previstoCheckIn = ?, previstoCheckOut = ?, checkIn = ?, checkOut = ?, totalReserva = ?
             WHERE idEmpresa = ? AND idEstancia = ?'
        );
        $stmt->execute([
            $datos['previstoCheckIn'], $datos['previstoCheckOut'],
            $datos['checkIn'], $datos['checkOut'], $total, $idEmpresa, $idEstancia,
        ]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloConfirmarEstancia(PDO $pdo, int $idEmpresa, int $idEstancia): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarEstancia($pdo, $idEmpresa, $idEstancia, true);
        if ($actual === null) {
            throw new DomainException('La estancia no existe o no pertenece a esta empresa.');
        }
        if ($actual['estado'] !== 'reservada'
            || $actual['previstoCheckIn'] === null || $actual['previstoCheckOut'] === null) {
            throw new DomainException('Solo se puede confirmar una reserva con ambos previstos completos.');
        }
        if ($actual['previstoCheckOut'] <= $actual['previstoCheckIn']) {
            throw new DomainException('El previsto check-out debe ser posterior al previsto check-in.');
        }
        gestaloComprobarDisponibilidadReserva($pdo, $idEmpresa, (int) $actual['idAlojamiento'],
            $actual['previstoCheckIn'], $actual['previstoCheckOut'], $idEstancia);
        $stmt = $pdo->prepare(
            'UPDATE vw_gestalo_estancias
             SET checkIn = previstoCheckIn, checkOut = previstoCheckOut, estado = ?
             WHERE idEmpresa = ? AND idEstancia = ?'
        );
        $stmt->execute(['en curso', $idEmpresa, $idEstancia]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloCambiarEstadoEstancia(PDO $pdo, int $idEmpresa, int $idEstancia, string $estado): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarEstancia($pdo, $idEmpresa, $idEstancia, true);
        if ($actual === null) {
            throw new DomainException('La estancia no existe o no pertenece a esta empresa.');
        }
        $permitido = $estado === 'anulada' && gestaloEstanciaAnulable($actual);
        if (!$permitido) {
            throw new DomainException('La estancia no admite la acción solicitada en su estado actual.');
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

function gestaloCancelarReserva(PDO $pdo, int $empresa, int $idEstancia, array $entrada, array $confirmados): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $empresa);
        $actual = gestaloBuscarEstancia($pdo, $empresa, $idEstancia, true);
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
