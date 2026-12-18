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
                e.modalidadCancelacion, e.valorCancelacion, e.montoCancelacion, e.estadoCobroCancelacion, e.estado,
                i.idInmueble, i.nombreInmueble, i.zonaHoraria, i.eliminado AS inmuebleEliminado,
                COALESCE(a.nombreAlojamiento, \'Alojamiento no disponible\') AS nombreAlojamiento,
                a.eliminado AS alojamientoEliminado,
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

function gestaloFechaLocalReserva(string $fecha, string $hora, DateTimeZone $zona): DateTimeImmutable
{
    $texto = $fecha . ' ' . $hora;
    $local = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $texto, new DateTimeZone('UTC'));
    if ($local === false || $local->format('Y-m-d H:i:s') !== $texto) {
        throw new InvalidArgumentException('La fecha o el horario del inmueble no es válido.');
    }
    $instante = $local->getTimestamp();
    $transiciones = $zona->getTransitions($instante - 172800, $instante + 172800);
    if ($transiciones === false) {
        throw new UnexpectedValueException('No se pudieron consultar las transiciones de la zona horaria.');
    }
    $candidatos = [];
    foreach ($transiciones as $transicion) {
        $candidato = (new DateTimeImmutable('@' . ($instante - $transicion['offset'])))->setTimezone($zona);
        if ($candidato->format('Y-m-d H:i:s') === $texto) {
            $candidatos[$candidato->getTimestamp()] = $candidato;
        }
    }
    if (count($candidatos) !== 1) {
        throw new DomainException('La fecha y hora local no existe o es ambigua por el cambio de horario.');
    }
    return reset($candidatos);
}

function gestaloFechaEstanciaLocal(?string $utc, ?string $zona, string $formato = 'd/m/Y H:i'): ?string
{
    if ($utc === null || $utc === '') return null;
    $instante = gestaloFechaSqlEstancia($utc);
    if ($instante === null || $zona === null
        || !in_array($zona, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
        throw new DomainException('La estancia tiene una fecha o zona horaria inválida. Contacta al administrador.');
    }
    return $instante->setTimezone(new DateTimeZone($zona))->format($formato);
}

function gestaloMostrarFechaEstancia(?string $utc, ?string $zona, string $sinFecha = 'No registrada'): string
{
    if ($utc === null || $utc === '') return $sinFecha;
    try {
        return gestaloFechaEstanciaLocal($utc, $zona) . ' (' . $zona . ')';
    } catch (DomainException $e) {
        error_log('GESTALO: ' . $e->getMessage());
        return 'Fecha o zona horaria no válida';
    }
}

function gestaloParsearFechaEstancia(?string $valor, string $campo, ?string $zona, ?string $anterior = null): ?string
{
    if ($valor === null || trim($valor) === '') {
        return null;
    }
    $valor = trim($valor);
    $formatos = ['Y-m-d\TH:i', 'Y-m-d H:i:s'];
    $fecha = false;
    foreach ($formatos as $formato) {
        $candidata = DateTimeImmutable::createFromFormat('!' . $formato, $valor, new DateTimeZone('UTC'));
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
    if ($zona === null || !in_array($zona, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
        throw new DomainException('La estancia no tiene una zona horaria válida. Contacta al administrador.');
    }
    $formato = str_contains($valor, 'T') ? 'Y-m-d\TH:i' : 'Y-m-d H:i:s';
    if ($anterior !== null && gestaloFechaEstanciaLocal($anterior, $zona, $formato) === $valor) {
        return $anterior;
    }
    return gestaloFechaLocalReserva($fecha->format('Y-m-d'), $fecha->format('H:i:s'), new DateTimeZone($zona))
        ->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

function gestaloFechasUtcModificacion(array $datos, array $actual): array
{
    $fechas = [];
    foreach (['previstoCheckIn' => 'previsto check-in', 'previstoCheckOut' => 'previsto check-out',
        'checkIn' => 'check-in', 'checkOut' => 'check-out'] as $campo => $etiqueta) {
        $valor = $datos[$campo] ?? '';
        if (!is_string($valor)) throw new InvalidArgumentException('La fecha de ' . $etiqueta . ' no es válida.');
        $fechas[$campo] = gestaloParsearFechaEstancia($valor, $etiqueta, $actual['zonaHoraria'], $actual[$campo]);
    }
    return $fechas;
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

function gestaloEstanciasAnteriores(array $estancias, ?DateTimeImmutable $ahora = null): array
{
    $ahora ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $anteriores = [];
    $sinSalida = 0;
    foreach ($estancias as $estancia) {
        $valor = $estancia['checkOut'] ?? $estancia['previstoCheckOut'];
        if ($valor === null) {
            $sinSalida++;
            continue;
        }
        $salida = gestaloFechaSqlEstancia($valor);
        if ($salida === null) {
            throw new DomainException('Una estancia tiene una fecha de salida inválida. Contacta al administrador.');
        }
        if ($salida < $ahora) $anteriores[] = $estancia;
    }
    return ['estancias' => $anteriores, 'sinSalida' => $sinSalida];
}

function gestaloEstanciasActuales(array $estancias, ?DateTimeImmutable $ahora = null): array
{
    $ahora ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $actuales = [];
    foreach ($estancias as $estancia) {
        if ($estancia['estado'] !== 'en curso') continue;
        $entrada = gestaloFechaSqlEstancia($estancia['checkIn'] ?? null);
        $salida = gestaloFechaSqlEstancia($estancia['checkOut'] ?? null);
        if ($entrada === null || $salida === null || $salida <= $entrada) {
            throw new DomainException('Una estancia en curso tiene fechas inválidas. Contacta al administrador.');
        }
        if ($entrada <= $ahora && $ahora < $salida) $actuales[] = $estancia;
    }
    return $actuales;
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

function gestaloAccionesListadoEstancia(array $estancia, ?DateTimeImmutable $ahora = null): array
{
    return [
        'modificar' => in_array($estancia['estado'] ?? null, ['reservada', 'en curso', 'finalizada'], true),
        'confirmar' => ($estancia['estado'] ?? null) === 'reservada'
            && ($estancia['previstoCheckIn'] ?? null) !== null
            && ($estancia['previstoCheckOut'] ?? null) !== null,
        'anular' => gestaloEstanciaAnulable($estancia),
        'cancelar' => gestaloReservaCancelable($estancia, $ahora),
    ];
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

function gestaloFechasNochesEstancia(?string $entrada, ?string $salida, ?string $zonaHoraria): array
{
    $desde = gestaloFechaSqlEstancia($entrada);
    $hasta = gestaloFechaSqlEstancia($salida);
    if ($desde === null || $hasta === null || $hasta <= $desde || $zonaHoraria === null
        || !in_array($zonaHoraria, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
        throw new DomainException('No se puede recalcular el total sin fechas previstas y zona horaria válidas.');
    }
    $zona = new DateTimeZone($zonaHoraria);
    $inicio = new DateTimeImmutable($desde->setTimezone($zona)->format('Y-m-d'), new DateTimeZone('UTC'));
    $fin = new DateTimeImmutable($hasta->setTimezone($zona)->format('Y-m-d'), new DateTimeZone('UTC'));
    if ($fin <= $inicio) {
        throw new DomainException('La salida prevista debe ser en una fecha posterior a la entrada.');
    }
    $fechas = [];
    foreach (new DatePeriod($inicio, new DateInterval('P1D'), $fin) as $fecha) {
        $fechas[] = $fecha->format('Y-m-d');
    }
    return $fechas;
}

function gestaloNochesGuardadasEstancia(PDO $pdo, int $empresa, array $actual): array
{
    $anteriores = gestaloFechasNochesEstancia($actual['previstoCheckIn'], $actual['previstoCheckOut'], $actual['zonaHoraria']);
    $stmt = $pdo->prepare(
        'SELECT fecha, precioNoche FROM vw_gestalo_estancias_noches WHERE idEmpresa = ? AND idEstancia = ? ORDER BY fecha'
        . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' && $pdo->inTransaction() ? ' FOR UPDATE' : '')
    );
    $stmt->execute([$empresa, $actual['idEstancia']]);
    $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $guardadas = [];
    foreach ($filas as $fila) {
        $guardadas[$fila['fecha']] = gestaloImporte(gestaloCentavos((string) $fila['precioNoche']));
    }
    $persistidas = $guardadas !== [];
    if (!$persistidas) {
        $precio = gestaloImporte(gestaloCentavos((string) $actual['precioNoche']));
        $guardadas = array_fill_keys($anteriores, $precio);
    }
    if (array_keys($guardadas) !== $anteriores) {
        throw new DomainException('El detalle de noches no coincide con las fechas de la reserva. Contacta al administrador.');
    }
    $totalAnterior = array_sum(array_map('gestaloCentavos', $guardadas));
    if ($totalAnterior !== gestaloCentavos((string) $actual['totalReserva'])) {
        throw new DomainException('El detalle de noches no coincide con el total de la reserva. Contacta al administrador.');
    }
    return ['persistidas' => $persistidas, 'noches' => $guardadas];
}

function gestaloPlanTarifasEstancia(PDO $pdo, int $empresa, array $actual, array $datos): ?array
{
    if ($actual['precioNoche'] === null
        || ($actual['previstoCheckIn'] === $datos['previstoCheckIn'] && $actual['previstoCheckOut'] === $datos['previstoCheckOut'])) {
        return null;
    }
    $detalle = gestaloNochesGuardadasEstancia($pdo, $empresa, $actual);
    $guardadas = $detalle['noches'];
    $anteriores = array_keys($guardadas);
    $nuevas = gestaloFechasNochesEstancia($datos['previstoCheckIn'], $datos['previstoCheckOut'], $actual['zonaHoraria']);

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
    return [
        'persistidas' => $detalle['persistidas'], 'anteriores' => $guardadas, 'noches' => $resultado,
        'tarifaActual' => $tarifaActual, 'precioNoche' => $precioElegido, 'total' => gestaloImporte($total),
    ];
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
                if ($campo === 'planTarifas') continue;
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
        $plan = gestaloPlanTarifasEstancia($pdo, $idEmpresa, $actual, $datos);
        if ($confirmados !== null && ($confirmados['planTarifas'] ?? null) !== $plan) {
            throw new DomainException('Las tarifas cambiaron desde la confirmación. Revisa nuevamente la modificación.');
        }
        if ($plan !== null) {
            if ($plan['persistidas']) {
                $eliminar = $pdo->prepare('DELETE FROM vw_gestalo_estancias_noches WHERE idEmpresa = ? AND idEstancia = ? AND fecha = ?');
                foreach (array_diff_key($plan['anteriores'], $plan['noches']) as $fecha => $precio) {
                    $eliminar->execute([$idEmpresa, $idEstancia, $fecha]);
                }
            }
            $insertar = $pdo->prepare('INSERT INTO vw_gestalo_estancias_noches (idEmpresa, idEstancia, fecha, precioNoche) VALUES (?, ?, ?, ?)');
            $nuevas = $plan['persistidas'] ? array_diff_key($plan['noches'], $plan['anteriores']) : $plan['noches'];
            foreach ($nuevas as $fecha => $precio) {
                $insertar->execute([$idEmpresa, $idEstancia, $fecha, $precio]);
            }
        }
        $stmt = $pdo->prepare(
            'UPDATE vw_gestalo_estancias
             SET previstoCheckIn = ?, previstoCheckOut = ?, checkIn = ?, checkOut = ?, precioNoche = ?, totalReserva = ?
             WHERE idEmpresa = ? AND idEstancia = ?'
        );
        $stmt->execute([
            $datos['previstoCheckIn'], $datos['previstoCheckOut'],
            $datos['checkIn'], $datos['checkOut'], $plan['precioNoche'] ?? $actual['precioNoche'],
            $plan['total'] ?? $actual['totalReserva'], $idEmpresa, $idEstancia,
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
