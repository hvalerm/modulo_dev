<?php
require_once __DIR__ . '/importes.php';
require_once __DIR__ . '/reservas-cobros.php';

function gestaloMensajeErrorInterfazReservas(PDOException $error): string
{
    $codigoMysql = isset($error->errorInfo[1]) ? (int) $error->errorInfo[1] : 0;
    if ($codigoMysql === 1054) {
        return 'No se pudo completar la consulta de reservas. Contacta al administrador para revisar el registro de errores.';
    }
    if ($codigoMysql === 1356) {
        return 'Una vista requerida no es válida o su DEFINER no tiene los permisos necesarios. Contacta al administrador.';
    }
    if ($codigoMysql === 1146) {
        return 'Falta una tabla o vista requerida para reservas. Contacta al administrador.';
    }
    if (in_array($codigoMysql, [1142, 1143], true)) {
        return 'La cuenta de GESTALO no tiene los permisos necesarios para esta operación.';
    }
    return 'No se pudieron cargar o guardar los datos de la reserva.';
}

function gestaloMensajeErrorConexionReservas(RuntimeException $error): string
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
    return 'No se pudieron cargar o guardar los datos de la reserva.';
}

function gestaloListarReservas(PDO $pdo, int $idEmpresa): array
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

function gestaloValidarFiltrosListadoReservas(array $entrada): array
{
    $vista = $entrada['vista'] ?? 'todas';
    $buscar = $entrada['buscar'] ?? '';
    $estado = $entrada['estado'] ?? '';
    $desde = $entrada['desde'] ?? '';
    $hasta = $entrada['hasta'] ?? '';
    $pagina = $entrada['pagina'] ?? '1';
    if (!is_string($vista) || !in_array($vista, ['todas', 'actuales', 'futuras', 'anteriores'], true)
        || !is_string($buscar) || !mb_check_encoding($buscar, 'UTF-8') || mb_strlen($buscar, 'UTF-8') > 100
        || !is_string($estado) || !in_array($estado, ['', 'reservada', 'en curso', 'finalizada', 'cancelada', 'anulada'], true)
        || !is_string($desde) || !is_string($hasta)
        || (!is_string($pagina) && !is_int($pagina))) {
        throw new InvalidArgumentException('Los filtros de reservas no son válidos.');
    }
    foreach (['desde' => $desde, 'hasta' => $hasta] as $campo => $fecha) {
        if ($fecha === '') continue;
        $validada = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha, new DateTimeZone('UTC'));
        $errores = DateTimeImmutable::getLastErrors();
        if ($validada === false
            || ($errores !== false && ($errores['warning_count'] > 0 || $errores['error_count'] > 0))
            || $validada->format('Y-m-d') !== $fecha) {
            throw new InvalidArgumentException('La fecha «' . $campo . '» no es válida.');
        }
    }
    if ($desde !== '' && $hasta !== '' && $desde > $hasta) {
        throw new InvalidArgumentException('La fecha de ingreso «desde» no puede ser posterior a «hasta».');
    }
    $paginaValidada = filter_var($pagina, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($paginaValidada === false) {
        throw new InvalidArgumentException('La página solicitada no es válida.');
    }
    return [
        'vista' => $vista,
        'buscar' => trim($buscar),
        'estado' => $estado,
        'desde' => $desde,
        'hasta' => $hasta,
        'pagina' => (int) $paginaValidada,
    ];
}

function gestaloListarReservasPaginadas(
    PDO $pdo,
    int $idEmpresa,
    array $filtros,
    int $porPagina = 25,
    ?DateTimeImmutable $ahora = null
): array {
    $filtros = gestaloValidarFiltrosListadoReservas($filtros);
    if ($idEmpresa < 1 || $porPagina < 1 || $porPagina > 100) {
        throw new InvalidArgumentException('Los parámetros de paginación no son válidos.');
    }
    $ahora ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $ahoraSql = $ahora->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    $joins = ' FROM vw_gestalo_estancias e
         LEFT JOIN vw_gestalo_alojamientos a
           ON a.idEmpresa = e.idEmpresa AND a.idAlojamiento = e.idAlojamiento
         LEFT JOIN vw_gestalo_huespedes h
           ON h.idEmpresa = e.idEmpresa AND h.idHuesped = e.idHuespedTitular
         LEFT JOIN vw_gestalo_inmuebles i
           ON i.idEmpresa = a.idEmpresa AND i.idInmueble = a.idInmueble';
    $condiciones = ['e.idEmpresa = ?'];
    $parametros = [$idEmpresa];
    $condicionesVista = [];
    $parametrosVista = [];
    if ($filtros['vista'] === 'actuales') {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM vw_gestalo_estancias
             WHERE idEmpresa = ? AND estado = 'en curso' AND checkIn IS NULL"
        );
        $stmt->execute([$idEmpresa]);
        if ((int) $stmt->fetchColumn() > 0) {
            throw new DomainException('Una reserva en curso tiene fechas inválidas. Contacta al administrador.');
        }
        $condicionesVista[] = "e.estado = 'en curso' AND e.checkIn <= ?";
        $parametrosVista[] = $ahoraSql;
    } elseif ($filtros['vista'] === 'anteriores') {
        $condicionesVista[] = "e.estado <> 'en curso' AND COALESCE(e.checkOut, e.previstoCheckOut) < ?";
        $parametrosVista[] = $ahoraSql;
    } elseif ($filtros['vista'] === 'futuras') {
        $condicionesVista[] = 'COALESCE(e.checkIn, e.previstoCheckIn) > ?';
        $parametrosVista[] = $ahoraSql;
    }
    if ($filtros['estado'] !== '') {
        $condiciones[] = 'e.estado = ?';
        $parametros[] = $filtros['estado'];
    }
    $palabras = preg_split('/\s+/u', $filtros['buscar'], -1, PREG_SPLIT_NO_EMPTY);
    if ($palabras === false) {
        throw new InvalidArgumentException('El texto de búsqueda no es válido.');
    }
    foreach ($palabras as $palabra) {
        $patron = '%' . strtr($palabra, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        $condiciones[] = "(COALESCE(h.nombres, '') LIKE ? ESCAPE '!'
            OR COALESCE(h.apellidos, '') LIKE ? ESCAPE '!'
            OR COALESCE(a.nombreAlojamiento, '') LIKE ? ESCAPE '!'
            OR COALESCE(i.nombreInmueble, '') LIKE ? ESCAPE '!')";
        array_push($parametros, $patron, $patron, $patron, $patron);
    }
    if ($filtros['desde'] !== '' || $filtros['hasta'] !== '') {
        // Cada inmueble puede usar una zona horaria distinta; filtra por sus límites locales convertidos a UTC.
        $zonas = $pdo->prepare(
            'SELECT DISTINCT i.zonaHoraria' . $joins . ' WHERE e.idEmpresa = ?'
        );
        $zonas->execute([$idEmpresa]);
        $identificadoresZona = DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC);
        $condicionesZona = [];
        $parametrosZona = [];
        foreach ($zonas->fetchAll(PDO::FETCH_COLUMN) as $nombreZona) {
            if (!is_string($nombreZona) || !in_array($nombreZona, $identificadoresZona, true)) continue;
            $zona = new DateTimeZone($nombreZona);
            $limites = ['i.zonaHoraria = ?'];
            $valores = [$nombreZona];
            if ($filtros['desde'] !== '') {
                $inicio = new DateTimeImmutable($filtros['desde'] . ' 00:00:00', $zona);
                if ($filtros['desde'] === $filtros['hasta'] && $inicio->format('Y-m-d') !== $filtros['desde']) {
                    continue;
                }
                $limites[] = 'COALESCE(e.checkIn, e.previstoCheckIn) >= ?';
                $valores[] = $inicio->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            }
            if ($filtros['hasta'] !== '') {
                $fin = (new DateTimeImmutable($filtros['hasta'] . ' 00:00:00', $zona))->modify('+1 day');
                $limites[] = 'COALESCE(e.checkIn, e.previstoCheckIn) < ?';
                $valores[] = $fin->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            }
            $condicionesZona[] = '(' . implode(' AND ', $limites) . ')';
            array_push($parametrosZona, ...$valores);
        }
        $condiciones[] = $condicionesZona === [] ? '1 = 0' : '(' . implode(' OR ', $condicionesZona) . ')';
        array_push($parametros, ...$parametrosZona);
    }
    $where = implode(' AND ', array_merge($condiciones, $condicionesVista));
    $parametrosConsulta = array_merge($parametros, $parametrosVista);
    $consultaConteo = $pdo->prepare('SELECT COUNT(*)' . $joins . ' WHERE ' . $where);
    $consultaConteo->execute($parametrosConsulta);
    $total = (int) $consultaConteo->fetchColumn();
    $sinSalida = 0;
    if ($filtros['vista'] === 'anteriores') {
        $whereSinSalida = implode(' AND ', $condiciones) . ' AND e.checkOut IS NULL AND e.previstoCheckOut IS NULL';
        $consultaSinSalida = $pdo->prepare('SELECT COUNT(*)' . $joins . ' WHERE ' . $whereSinSalida);
        $consultaSinSalida->execute($parametros);
        $sinSalida = (int) $consultaSinSalida->fetchColumn();
    }
    $paginas = max(1, (int) ceil($total / $porPagina));
    $pagina = min($filtros['pagina'], $paginas);
    $offset = ($pagina - 1) * $porPagina;
    $orden = $filtros['vista'] === 'futuras'
        ? 'COALESCE(e.checkIn, e.previstoCheckIn) ASC, e.idEstancia ASC'
        : 'COALESCE(e.previstoCheckIn, e.checkIn) DESC, e.idEstancia DESC';
    $consultaPagina = $pdo->prepare(
        'SELECT e.idEstancia, e.idAlojamiento, e.idHuespedTitular, e.previstoCheckIn,
                e.previstoCheckOut, e.checkIn, e.checkOut, e.precioNoche, e.monedaReserva, e.totalReserva,
                e.modalidadCancelacion, e.valorCancelacion, e.montoCancelacion, e.estadoCobroCancelacion, e.estado,
                i.idInmueble, i.nombreInmueble, i.zonaHoraria, i.eliminado AS inmuebleEliminado,
                COALESCE(a.nombreAlojamiento, \'Alojamiento no disponible\') AS nombreAlojamiento,
                a.eliminado AS alojamientoEliminado,
                COALESCE(h.nombres, \'\') AS nombres,
                COALESCE(h.apellidos, \'\') AS apellidos'
        . $joins . ' WHERE ' . $where
        . ' ORDER BY ' . $orden . ' LIMIT ? OFFSET ?'
    );
    foreach ($parametrosConsulta as $indice => $parametro) {
        $consultaPagina->bindValue($indice + 1, $parametro, is_int($parametro) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $consultaPagina->bindValue(count($parametrosConsulta) + 1, $porPagina, PDO::PARAM_INT);
    $consultaPagina->bindValue(count($parametrosConsulta) + 2, $offset, PDO::PARAM_INT);
    $consultaPagina->execute();
    return [
        'reservas' => $consultaPagina->fetchAll(PDO::FETCH_ASSOC),
        'total' => $total,
        'pagina' => $pagina,
        'paginas' => $paginas,
        'sinSalida' => $sinSalida,
    ];
}

function gestaloParametrosRetornoListadoReservas(array $entrada, int $idEmpresa): array
{
    $parametros = ['empresa' => $idEmpresa];
    if (($entrada['embed'] ?? null) === '1') $parametros['embed'] = '1';
    if (($entrada['historial'] ?? null) === '1') $parametros['historial'] = '1';
    foreach (['vista', 'buscar', 'estado', 'desde', 'hasta', 'pagina'] as $campo) {
        if (array_key_exists($campo, $entrada)) {
            $parametros[$campo] = $entrada[$campo];
        }
    }
    return $parametros;
}

function gestaloBuscarReserva(PDO $pdo, int $idEmpresa, int $idEstancia, bool $bloquear = false): ?array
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

function gestaloFechaReservaLocal(?string $utc, ?string $zona, string $formato = 'd/m/Y H:i'): ?string
{
    if ($utc === null || $utc === '') return null;
    $instante = gestaloFechaSqlReserva($utc);
    if ($instante === null || $zona === null
        || !in_array($zona, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
        throw new DomainException('La reserva tiene una fecha o zona horaria inválida. Contacta al administrador.');
    }
    return $instante->setTimezone(new DateTimeZone($zona))->format($formato);
}

function gestaloMostrarFechaReserva(?string $utc, ?string $zona, string $sinFecha = 'No registrada'): string
{
    if ($utc === null || $utc === '') return $sinFecha;
    try {
        return gestaloFechaReservaLocal($utc, $zona) . ' (' . $zona . ')';
    } catch (DomainException $e) {
        error_log('GESTALO: ' . $e->getMessage());
        return 'Fecha o zona horaria no válida';
    }
}

function gestaloParsearFechaReserva(?string $valor, string $campo, ?string $zona, ?string $anterior = null): ?string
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
        throw new DomainException('La reserva no tiene una zona horaria válida. Contacta al administrador.');
    }
    $formato = str_contains($valor, 'T') ? 'Y-m-d\TH:i' : 'Y-m-d H:i:s';
    if ($anterior !== null && gestaloFechaReservaLocal($anterior, $zona, $formato) === $valor) {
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
        $fechas[$campo] = gestaloParsearFechaReserva($valor, $etiqueta, $actual['zonaHoraria'], $actual[$campo]);
    }
    return $fechas;
}

function gestaloValidarRangoReserva(?string $entrada, ?string $salida, string $prefijo): void
{
    if ($entrada !== null && $salida !== null && $salida <= $entrada) {
        throw new InvalidArgumentException('La salida ' . $prefijo . ' debe ser posterior a la entrada ' . $prefijo . '.');
    }
}

function gestaloFechaSqlReserva(?string $valor): ?DateTimeImmutable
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

function gestaloCriteriosCheckout(array $reserva, string $salida, string $base, string $cargoTardio, string $importe): array
{
    $entrada = gestaloFechaSqlReserva($reserva['checkIn'] ?? null);
    $prevista = gestaloFechaSqlReserva($reserva['previstoCheckOut'] ?? null);
    $real = gestaloFechaSqlReserva($salida);
    if ($entrada === null || $prevista === null || $real === null || $real <= $entrada) {
        throw new InvalidArgumentException('La salida real debe ser posterior al check-in y la reserva debe tener una salida prevista válida.');
    }
    if (!in_array($base, ['previstas', 'confirmadas'], true)) {
        throw new InvalidArgumentException('Elige si el cobro llega hasta la salida prevista o la salida real.');
    }
    $tardia = $real > $prevista;
    if ($tardia && !in_array($cargoTardio, ['si', 'no'], true)) {
        throw new InvalidArgumentException('Indica si se aplicará un cargo por salida tardía.');
    }
    $centavos = 0;
    if ($tardia && $cargoTardio === 'si') {
        $centavos = gestaloCentavos($importe);
        if ($centavos <= 0 || $centavos > 9999999999999) {
            throw new InvalidArgumentException('Ingresa un cargo tardío positivo dentro del límite permitido.');
        }
    }
    return [
        'checkOut' => $salida, 'baseCobro' => $base, 'salidaTardia' => $tardia,
        'cargoTardio' => gestaloImporte($centavos),
    ];
}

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

function gestaloFechasNochesReserva(?string $entrada, ?string $salida, ?string $zonaHoraria): array
{
    $desde = gestaloFechaSqlReserva($entrada);
    $hasta = gestaloFechaSqlReserva($salida);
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

function gestaloNochesGuardadasReserva(PDO $pdo, int $empresa, array $actual): array
{
    $anteriores = gestaloFechasNochesReserva($actual['previstoCheckIn'], $actual['previstoCheckOut'], $actual['zonaHoraria']);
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
    $cargos = gestaloCargosExtraReserva($pdo, $empresa, (int) $actual['idEstancia']);
    $totalAnterior = array_sum(array_map('gestaloCentavos', $guardadas));
    foreach ($cargos as $cargo) {
        foreach ($cargo['noches'] as $fecha) {
            if (!isset($guardadas[$fecha])) {
                throw new DomainException('Un cargo extra corresponde a una noche ajena a la reserva. Contacta al administrador.');
            }
            $importe = gestaloCentavos($cargo['importe']);
            if ($importe > 999999999999999 - $totalAnterior) {
                throw new DomainException('El total de la reserva supera el máximo permitido.');
            }
            $totalAnterior += $importe;
        }
    }
    if ($totalAnterior !== gestaloCentavos((string) $actual['totalReserva'])) {
        throw new DomainException('El detalle de noches no coincide con el total de la reserva. Contacta al administrador.');
    }
    return ['persistidas' => $persistidas, 'noches' => $guardadas, 'cargos' => $cargos];
}

function gestaloCargosExtraReserva(PDO $pdo, int $empresa, int $idEstancia): array
{
    $stmt = $pdo->prepare(
        'SELECT c.idCargoExtra, c.importeNoche, c.descripcion, n.fecha
         FROM vw_gestalo_estancias_cargos_extra c
         LEFT JOIN vw_gestalo_estancias_cargos_extra_noches n
           ON n.idEmpresa = c.idEmpresa AND n.idEstancia = c.idEstancia AND n.idCargoExtra = c.idCargoExtra
         WHERE c.idEmpresa = ? AND c.idEstancia = ?
         ORDER BY c.idCargoExtra, n.fecha'
    );
    $stmt->execute([$empresa, $idEstancia]);
    $cargos = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
        $id = (int) $fila['idCargoExtra'];
        if (!isset($cargos[$id])) {
            $cargos[$id] = [
                'id' => $id, 'importe' => gestaloImporte(gestaloCentavos((string) $fila['importeNoche'])),
                'descripcion' => $fila['descripcion'], 'noches' => [],
            ];
        }
        if ($fila['fecha'] !== null) {
            $cargos[$id]['noches'][] = $fila['fecha'];
        }
    }
    foreach ($cargos as $cargo) {
        if ($cargo['noches'] === [] || gestaloCentavos($cargo['importe']) <= 0) {
            throw new DomainException('El detalle de cargos extra no es válido. Contacta al administrador.');
        }
    }
    return array_values($cargos);
}

function gestaloAcompanantesReserva(PDO $pdo, int $empresa, int $idEstancia): array
{
    $stmt = $pdo->prepare(
        'SELECT h.idHuesped, h.nombres, h.apellidos, h.tipoDocumento, h.numeroDocumento, h.vetado
         FROM vw_gestalo_estancias_acompanantes a
         INNER JOIN vw_gestalo_huespedes h ON h.idEmpresa = a.idEmpresa AND h.idHuesped = a.idHuesped
         WHERE a.idEmpresa = ? AND a.idEstancia = ?
         ORDER BY h.apellidos, h.nombres, h.idHuesped'
    );
    $stmt->execute([$empresa, $idEstancia]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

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

function gestaloModificarReserva(PDO $pdo, int $idEmpresa, int $idEstancia, array $datos, ?array $confirmados = null): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarReserva($pdo, $idEmpresa, $idEstancia, true);
        if ($actual === null) {
            throw new DomainException('La reserva no existe o no pertenece a esta empresa.');
        }
        if ($confirmados !== null) {
            foreach ($confirmados as $campo => $valor) {
                if ($campo === 'planTarifas' || $campo === 'planHuespedes') continue;
                if (!array_key_exists($campo, $actual) || $actual[$campo] !== $valor) {
                    throw new DomainException('La reserva cambió desde la confirmación. Revisa y solicita nuevamente la modificación.');
                }
            }
        }
        if (in_array($actual['estado'], ['reservada', 'en curso'], true)) {
            if ($actual['estado'] === 'en curso' && $datos['checkOut'] !== $actual['checkOut']) {
                throw new DomainException('Registra la salida real desde Check-out.');
            }
            $inicio = $actual['estado'] === 'reservada' ? $datos['previstoCheckIn'] : $datos['checkIn'];
            $fin = $actual['estado'] === 'reservada' ? $datos['previstoCheckOut'] : ($datos['checkOut'] ?? $datos['previstoCheckOut']);
            if ($inicio === null || $fin === null || $fin <= $inicio) {
                throw new DomainException('Una reserva activa necesita fechas de entrada y salida completas y válidas.');
            }
            gestaloComprobarDisponibilidadReserva($pdo, $idEmpresa, (int) $actual['idAlojamiento'], $inicio, $fin, $idEstancia);
        }
        $plan = gestaloPlanTarifasReserva($pdo, $idEmpresa, $actual, $datos);
        if ($plan !== null) gestaloValidarCargoCancelacionConTotal($actual, $plan['total']);
        if ($confirmados === null
            && (($plan['cargosRetirados'] ?? []) !== [] || ($plan['cargosNuevos'] ?? []) !== [])) {
            throw new DomainException('Confirma los cargos extra antes de modificar la reserva.');
        }
        if ($confirmados !== null && ($confirmados['planTarifas'] ?? null) !== $plan) {
            throw new DomainException('Las tarifas cambiaron desde la confirmación. Revisa nuevamente la modificación.');
        }
        $planHuespedes = isset($datos['huespedes'])
            ? gestaloPrepararHuespedesModificacion($pdo, $idEmpresa, $actual, $datos['huespedes'], true)
            : null;
        if ($confirmados !== null && ($confirmados['planHuespedes'] ?? null) !== $planHuespedes) {
            throw new DomainException('Los huéspedes cambiaron desde la confirmación. Revisa nuevamente la modificación.');
        }
        if ($plan !== null) {
            $eliminarNocheCargo = $pdo->prepare(
                'DELETE FROM vw_gestalo_estancias_cargos_extra_noches
                 WHERE idEmpresa = ? AND idEstancia = ? AND idCargoExtra = ? AND fecha = ?'
            );
            $eliminarCargo = $pdo->prepare(
                'DELETE FROM vw_gestalo_estancias_cargos_extra WHERE idEmpresa = ? AND idEstancia = ? AND idCargoExtra = ?'
            );
            foreach ($plan['cargosRetirados'] as $cargo) {
                foreach ($cargo['nochesRetiradas'] as $fecha) {
                    $eliminarNocheCargo->execute([$idEmpresa, $idEstancia, $cargo['id'], $fecha]);
                }
                if (count($cargo['nochesRetiradas']) === count($cargo['noches'])) {
                    $eliminarCargo->execute([$idEmpresa, $idEstancia, $cargo['id']]);
                }
            }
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
            if ($plan['cargosNuevos'] !== []) {
                $insertarCargo = $pdo->prepare(
                    'INSERT INTO vw_gestalo_estancias_cargos_extra (idEmpresa, idEstancia, importeNoche, descripcion)
                     VALUES (?, ?, ?, ?)'
                );
                $insertarNocheCargo = $pdo->prepare(
                    'INSERT INTO vw_gestalo_estancias_cargos_extra_noches (idEmpresa, idEstancia, idCargoExtra, fecha)
                     VALUES (?, ?, ?, ?)'
                );
                foreach ($plan['cargosNuevos'] as $cargo) {
                    $insertarCargo->execute([
                        $idEmpresa, $idEstancia, $cargo['importe'],
                        $cargo['descripcion'] === '' ? null : $cargo['descripcion'],
                    ]);
                    $idCargo = (int) $pdo->lastInsertId();
                    if ($idCargo < 1) {
                        throw new RuntimeException('No se pudo identificar el nuevo cargo extra de la reserva.');
                    }
                    foreach ($cargo['noches'] as $fecha) {
                        $insertarNocheCargo->execute([$idEmpresa, $idEstancia, $idCargo, $fecha]);
                    }
                }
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
        if ($planHuespedes !== null && $planHuespedes['cambio']) {
            $retirados = array_diff($planHuespedes['acompanantesAnteriores'], $planHuespedes['acompanantes']);
            if ($retirados !== []) {
                $eliminar = $pdo->prepare(
                    'DELETE FROM vw_gestalo_estancias_acompanantes WHERE idEmpresa = ? AND idEstancia = ? AND idHuesped = ?'
                );
                foreach ($retirados as $id) {
                    $eliminar->execute([$idEmpresa, $idEstancia, $id]);
                }
            }
            if ($planHuespedes['titular'] !== $planHuespedes['titularAnterior']) {
                $titular = $pdo->prepare(
                    'UPDATE vw_gestalo_estancias SET idHuespedTitular = ? WHERE idEmpresa = ? AND idEstancia = ?'
                );
                $titular->execute([$planHuespedes['titular'], $idEmpresa, $idEstancia]);
            }
            $agregados = array_diff($planHuespedes['acompanantes'], $planHuespedes['acompanantesAnteriores']);
            if ($agregados !== []) {
                $insertar = $pdo->prepare(
                    'INSERT INTO vw_gestalo_estancias_acompanantes (idEmpresa, idEstancia, idHuesped) VALUES (?, ?, ?)'
                );
                foreach ($agregados as $id) {
                    $insertar->execute([$idEmpresa, $idEstancia, $id]);
                }
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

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
