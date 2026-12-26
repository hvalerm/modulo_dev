<?php
function gestaloMensajeErrorInterfazHistorial(PDOException $error): string
{
    $codigoMysql = isset($error->errorInfo[1]) ? (int) $error->errorInfo[1] : 0;
    if ($codigoMysql === 1054) {
        return 'No se pudo completar la consulta del historial. Revisa el registro de errores y confirma que las interfaces requeridas están desplegadas.';
    }
    if ($codigoMysql === 1356) {
        return 'Una vista requerida para el historial no es válida o su DEFINER no tiene los permisos necesarios.';
    }
    if ($codigoMysql === 1146) {
        return 'Falta una tabla o vista requerida para el historial.';
    }
    if (in_array($codigoMysql, [1142, 1143], true)) {
        return 'La cuenta de GESTALO no tiene los permisos necesarios para cargar el historial.';
    }
    return 'No se pudo cargar el historial del inventario. Inténtalo más tarde.';
}

function gestaloValidarFiltrosHistorialInventario(int $idEmpresa, array $entrada): array
{
    $buscar = $entrada['buscar'] ?? '';
    $tipoMovimiento = $entrada['tipoMovimiento'] ?? '';
    $desde = $entrada['desde'] ?? '';
    $hasta = $entrada['hasta'] ?? '';
    $idUnidadEntrada = $entrada['idUnidad'] ?? '';
    $paginaEntrada = $entrada['pagina'] ?? '1';
    $tipos = [
        '', 'recepcion', 'traslado', 'asignacion_inmueble', 'devolucion_proveedor',
        'inicio_mantenimiento', 'fin_mantenimiento', 'consumo', 'baja', 'perdida', 'ajuste',
    ];
    $fechaValida = static function (string $fecha): bool {
        if ($fecha === '') {
            return true;
        }
        if (!preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $fecha)) {
            return false;
        }
        [$anio, $mes, $dia] = array_map('intval', explode('-', $fecha));
        if ($anio < 1000 || $anio > 9998 || !checkdate($mes, $dia, $anio)) {
            return false;
        }
        $valor = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha, new DateTimeZone('UTC'));
        $errores = DateTimeImmutable::getLastErrors();
        return $valor !== false && $valor->format('Y-m-d') === $fecha
            && ($errores === false || ($errores['warning_count'] === 0 && $errores['error_count'] === 0));
    };
    if ($idEmpresa < 1 || !is_string($buscar) || mb_strlen(trim($buscar), 'UTF-8') > 100
        || !is_string($tipoMovimiento) || !in_array($tipoMovimiento, $tipos, true)
        || !is_string($desde) || !$fechaValida($desde)
        || !is_string($hasta) || !$fechaValida($hasta)
        || ($desde !== '' && $hasta !== '' && $hasta < $desde)
        || !is_string($idUnidadEntrada)
        || ($idUnidadEntrada !== '' && filter_var(
            $idUnidadEntrada,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        ) === false)
        || !is_string($paginaEntrada)
        || filter_var($paginaEntrada, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
        throw new InvalidArgumentException('Los filtros del historial de inventario no son válidos.');
    }
    return [
        'buscar' => trim($buscar),
        'tipoMovimiento' => $tipoMovimiento,
        'desde' => $desde,
        'hasta' => $hasta,
        'idUnidad' => $idUnidadEntrada,
        'pagina' => (int) $paginaEntrada,
    ];
}

function gestaloListarHistorialInventario(PDO $pdo, int $idEmpresa, array $entrada = []): array
{
    $filtros = gestaloValidarFiltrosHistorialInventario($idEmpresa, $entrada);
    $where = ' WHERE m.idEmpresa = ?';
    $parametros = [$idEmpresa];
    if ($filtros['buscar'] !== '') {
        $where .= ' AND (a.nombreArticulo LIKE ? OR COALESCE(m.motivo, \'\') LIKE ?
            OR COALESCE(almacenOrigen.nombreAlmacen, \'\') LIKE ?
            OR COALESCE(almacenDestino.nombreAlmacen, \'\') LIKE ?
            OR COALESCE(inmuebleOrigen.nombreInmueble, \'\') LIKE ?
            OR COALESCE(inmuebleDestino.nombreInmueble, \'\') LIKE ?
            OR CAST(m.idMovimiento AS CHAR) LIKE ?
            OR CAST(m.idUnidad AS CHAR) LIKE ?
            OR CAST(s.idSolicitud AS CHAR) LIKE ?
            OR CAST(compra.idCompra AS CHAR) LIKE ?)';
        for ($i = 0; $i < 10; $i++) {
            $parametros[] = '%' . $filtros['buscar'] . '%';
        }
    }
    if ($filtros['tipoMovimiento'] !== '') {
        $where .= ' AND m.tipoMovimiento = ?';
        $parametros[] = $filtros['tipoMovimiento'];
    }
    if ($filtros['idUnidad'] !== '') {
        $where .= ' AND m.idUnidad = ?';
        $parametros[] = (int) $filtros['idUnidad'];
    }
    if ($filtros['desde'] !== '') {
        $where .= ' AND m.fechaMovimiento >= ?';
        $parametros[] = $filtros['desde'] . ' 00:00:00';
    }
    if ($filtros['hasta'] !== '') {
        $hastaExclusivo = (new DateTimeImmutable($filtros['hasta'], new DateTimeZone('UTC')))
            ->modify('+1 day')->format('Y-m-d 00:00:00');
        $where .= ' AND m.fechaMovimiento < ?';
        $parametros[] = $hastaExclusivo;
    }
    $joins = ' FROM vw_gestalo_movimientos_inventario AS m
        INNER JOIN vw_gestalo_unidades_inventario AS u
          ON u.idEmpresa = m.idEmpresa AND u.idUnidad = m.idUnidad
        INNER JOIN vw_gestalo_articulos AS a
          ON a.idEmpresa = u.idEmpresa AND a.idArticulo = u.idArticulo
        LEFT JOIN vw_gestalo_almacenes AS almacenOrigen
          ON almacenOrigen.idEmpresa = m.idEmpresa AND almacenOrigen.idAlmacen = m.idAlmacenOrigen
        LEFT JOIN vw_gestalo_almacenes AS almacenDestino
          ON almacenDestino.idEmpresa = m.idEmpresa AND almacenDestino.idAlmacen = m.idAlmacenDestino
        LEFT JOIN vw_gestalo_inmuebles AS inmuebleOrigen
          ON inmuebleOrigen.idEmpresa = m.idEmpresa
         AND inmuebleOrigen.idInmueble = COALESCE(m.idInmuebleOrigen, almacenOrigen.idInmueble)
        LEFT JOIN vw_gestalo_inmuebles AS inmuebleDestino
          ON inmuebleDestino.idEmpresa = m.idEmpresa
         AND inmuebleDestino.idInmueble = COALESCE(m.idInmuebleDestino, almacenDestino.idInmueble)
        LEFT JOIN vw_gestalo_solicitudes_inventario_detalle AS detalleSolicitud
          ON detalleSolicitud.idEmpresa = m.idEmpresa
         AND detalleSolicitud.idDetalleSolicitud = m.idDetalleSolicitud
        LEFT JOIN vw_gestalo_solicitudes_inventario AS s
          ON s.idEmpresa = detalleSolicitud.idEmpresa AND s.idSolicitud = detalleSolicitud.idSolicitud
        LEFT JOIN vw_gestalo_personal AS personalSolicitante
          ON personalSolicitante.idEmpresa = s.idEmpresa
         AND personalSolicitante.correo = s.correoSolicitante
        LEFT JOIN vw_gestalo_cuentas AS cuentaSolicitante
          ON cuentaSolicitante.idEmpresa = s.idEmpresa
         AND cuentaSolicitante.idCuenta = s.idCuentaSolicitante
        LEFT JOIN vw_gestalo_cuentas AS cuentaConfirmadora
          ON cuentaConfirmadora.idEmpresa = m.idEmpresa
         AND cuentaConfirmadora.idCuenta = m.idCuentaConfirmadora
        LEFT JOIN vw_gestalo_compras_detalle AS detalleCompra
          ON detalleCompra.idEmpresa = m.idEmpresa AND detalleCompra.idDetalleCompra = m.idDetalleCompra
        LEFT JOIN vw_gestalo_compras AS compra
          ON compra.idEmpresa = detalleCompra.idEmpresa AND compra.idCompra = detalleCompra.idCompra'
        . $where;
    $stmt = $pdo->prepare('SELECT COUNT(*)' . $joins);
    $stmt->execute($parametros);
    $total = (int) $stmt->fetchColumn();
    $porPagina = 50;
    $paginas = max(1, (int) ceil($total / $porPagina));
    $pagina = min($filtros['pagina'], $paginas);
    $offset = ($pagina - 1) * $porPagina;
    $stmt = $pdo->prepare(
        'SELECT m.idMovimiento, m.idUnidad, u.idArticulo, a.nombreArticulo,
                m.idDetalleSolicitud, s.idSolicitud, m.idDetalleCompra, compra.idCompra,
                s.idCuentaSolicitante, s.correoSolicitante,
                personalSolicitante.nombres AS nombresSolicitante,
                personalSolicitante.apellidos AS apellidosSolicitante,
                cuentaSolicitante.nombreCuenta AS nombreCuentaSolicitante,
                cuentaSolicitante.correoCuenta AS correoCuentaSolicitante,
                m.idCuentaConfirmadora, cuentaConfirmadora.nombreCuenta AS nombreCuentaConfirmadora,
                cuentaConfirmadora.correoCuenta AS correoCuentaConfirmadora,
                m.fechaConfirmacion, m.tipoMovimiento,
                m.estadoAnterior, m.estadoNuevo, m.idAlmacenOrigen,
                almacenOrigen.nombreAlmacen AS nombreAlmacenOrigen, almacenOrigen.idInmueble AS idInmuebleAlmacenOrigen,
                m.idInmuebleOrigen, inmuebleOrigen.nombreInmueble AS nombreInmuebleOrigen,
                m.idAlmacenDestino, almacenDestino.nombreAlmacen AS nombreAlmacenDestino, almacenDestino.idInmueble AS idInmuebleAlmacenDestino,
                m.idInmuebleDestino, inmuebleDestino.nombreInmueble AS nombreInmuebleDestino,
                m.fechaMovimiento, m.motivo'
        . $joins
        . ' ORDER BY m.fechaMovimiento DESC, m.idMovimiento DESC LIMIT ? OFFSET ?'
    );
    $stmt->execute([...$parametros, $porPagina, $offset]);
    $filtros['pagina'] = $pagina;
    return [
        'movimientos' => $stmt->fetchAll(PDO::FETCH_ASSOC),
        'pagina' => $pagina,
        'paginas' => $paginas,
        'total' => $total,
        'porPagina' => $porPagina,
        'filtros' => $filtros,
    ];
}

