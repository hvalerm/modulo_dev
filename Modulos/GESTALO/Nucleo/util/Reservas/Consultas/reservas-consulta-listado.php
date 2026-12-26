<?php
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

function gestaloListarIngresosDisponibilidad(PDO $pdo, int $idEmpresa): array
{
    $stmt = $pdo->prepare(
        "SELECT e.idAlojamiento, e.estado, e.previstoCheckIn, e.checkIn, i.zonaHoraria,
                i.eliminado AS inmuebleEliminado, a.eliminado AS alojamientoEliminado
         FROM vw_gestalo_estancias e
         LEFT JOIN vw_gestalo_alojamientos a
           ON a.idEmpresa = e.idEmpresa AND a.idAlojamiento = e.idAlojamiento
         LEFT JOIN vw_gestalo_inmuebles i
           ON i.idEmpresa = a.idEmpresa AND i.idInmueble = a.idInmueble
         WHERE e.idEmpresa = ? AND e.estado IN ('reservada', 'en curso', 'finalizada')"
    );
    $stmt->execute([$idEmpresa]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloOrigenListadoReservas(): string
{
    return ' FROM vw_gestalo_estancias e
         LEFT JOIN vw_gestalo_alojamientos a
           ON a.idEmpresa = e.idEmpresa AND a.idAlojamiento = e.idAlojamiento
         LEFT JOIN vw_gestalo_huespedes h
           ON h.idEmpresa = e.idEmpresa AND h.idHuesped = e.idHuespedTitular
         LEFT JOIN vw_gestalo_inmuebles i
           ON i.idEmpresa = a.idEmpresa AND i.idInmueble = a.idInmueble';
}

function gestaloListarReservasPanel(PDO $pdo, int $idEmpresa, string $estado): array
{
    $stmt = $pdo->prepare(
        'SELECT e.idEstancia, e.idAlojamiento, e.previstoCheckIn, e.previstoCheckOut, e.checkIn, e.checkOut,
                e.monedaReserva, e.totalReserva, e.estado, i.idInmueble, i.nombreInmueble, i.esAlojamiento,
                i.zonaHoraria, i.eliminado AS inmuebleEliminado, a.eliminado AS alojamientoEliminado,
                COALESCE(a.nombreAlojamiento, \'Alojamiento no disponible\') AS nombreAlojamiento,
                COALESCE(h.nombres, \'\') AS nombres, COALESCE(h.apellidos, \'\') AS apellidos'
        . gestaloOrigenListadoReservas()
        . ' WHERE e.idEmpresa = ? AND e.estado = ?
            ORDER BY COALESCE(e.previstoCheckIn, e.checkIn) DESC, e.idEstancia DESC'
    );
    $stmt->execute([$idEmpresa, $estado]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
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
                COALESCE(h.apellidos, \'\') AS apellidos'
        . gestaloOrigenListadoReservas()
        . ' WHERE e.idEmpresa = ?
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
    $joins = gestaloOrigenListadoReservas();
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
    if ($total === 0) {
        return ['reservas' => [], 'total' => 0, 'pagina' => 1, 'paginas' => 1, 'sinSalida' => $sinSalida];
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

