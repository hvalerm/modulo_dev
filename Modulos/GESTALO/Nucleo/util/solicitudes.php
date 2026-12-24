<?php
require_once __DIR__ . '/inventario.php';
require_once __DIR__ . '/personal_acceso.php';

function gestaloMensajeErrorInterfazSolicitudes(PDOException $error): string
{
    $codigoMysql = isset($error->errorInfo[1]) ? (int) $error->errorInfo[1] : 0;
    if ($codigoMysql === 1054) {
        return 'No se pudo completar la consulta de solicitudes. Revisa el registro de errores y confirma que las interfaces requeridas están desplegadas.';
    }
    if ($codigoMysql === 1356) {
        return 'Una vista requerida para solicitudes no es válida o su DEFINER no tiene los permisos necesarios.';
    }
    if ($codigoMysql === 1146) {
        return 'Falta una tabla o vista requerida para solicitudes.';
    }
    if (in_array($codigoMysql, [1142, 1143], true)) {
        return 'La cuenta de GESTALO no tiene los permisos necesarios para cargar o procesar solicitudes.';
    }
    return 'No se pudieron cargar o procesar las solicitudes. Inténtalo más tarde.';
}

function gestaloValidarPropuestaSolicitudInventario(array $entrada): array
{
    $tipo = $entrada['tipoAccion'] ?? null;
    if ($tipo === 'sin_inventario') {
        $tipo = 'otra';
        $entrada['idArticulo'] = '';
    }
    if (!is_string($tipo) || !in_array($tipo, ['alta', 'edicion', 'movimiento', 'ajuste', 'baja', 'perdida', 'otra'], true)) {
        throw new InvalidArgumentException('Selecciona un tipo de solicitud válido.');
    }
    $motivo = $entrada['motivo'] ?? null;
    if (!is_string($motivo) || trim($motivo) === '' || mb_strlen(trim($motivo), 'UTF-8') > 500) {
        throw new InvalidArgumentException('Escribe un título para la solicitud de hasta 500 caracteres.');
    }
    $descripcion = $entrada['descripcionPropuesta'] ?? '';
    if (!is_string($descripcion) || trim($descripcion) === '' || mb_strlen(trim($descripcion), 'UTF-8') > 500) {
        throw new InvalidArgumentException('Escribe una descripción de la solicitud de hasta 500 caracteres.');
    }
    $descripcion = trim($descripcion);
    $idArticuloEntrada = $entrada['idArticulo'] ?? '';
    $idArticulo = $idArticuloEntrada === '' ? null
        : filter_var($idArticuloEntrada, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($idArticulo === false) {
        throw new InvalidArgumentException('El artículo seleccionado no es válido.');
    }
    $base = [
        'tipoAccion' => $tipo,
        'motivo' => trim($motivo),
        'idArticulo' => $idArticulo === null ? null : (string) $idArticulo,
        'descripcionPropuesta' => $descripcion,
    ];

    if ($tipo === 'alta') {
        $cantidad = filter_var($entrada['cantidadSolicitada'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($idArticulo === null || $cantidad === false) {
            throw new InvalidArgumentException('Selecciona un artículo y una cantidad positiva.');
        }
        return $base + ['cantidadSolicitada' => (string) $cantidad, 'idUnidades' => []];
    }

    if ($tipo === 'movimiento' || $tipo === 'baja' || $tipo === 'perdida') {
        if ($idArticulo === null) {
            throw new InvalidArgumentException('Selecciona el artículo de las unidades.');
        }
        $idsEntrada = $entrada['idUnidades'] ?? null;
        if (!is_array($idsEntrada) || !$idsEntrada || count($idsEntrada) > GESTALO_MAX_UNIDADES_MOVIMIENTO
            || array_keys($idsEntrada) !== range(0, count($idsEntrada) - 1)) {
            throw new InvalidArgumentException(
                'Selecciona entre 1 y ' . GESTALO_MAX_UNIDADES_MOVIMIENTO . ' unidades.'
            );
        }
        $ids = [];
        foreach ($idsEntrada as $valor) {
            $id = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) {
                throw new InvalidArgumentException('La selección de unidades no es válida.');
            }
            $ids[] = (string) $id;
        }
        if (count(array_unique($ids)) !== count($ids)) {
            throw new InvalidArgumentException('No repitas una unidad en la misma solicitud.');
        }
        $base['idUnidades'] = $ids;
        if ($tipo === 'movimiento') {
            $tipoMovimiento = $entrada['tipoMovimiento'] ?? null;
            if (!is_string($tipoMovimiento)
                || !in_array($tipoMovimiento, [
                    'traslado', 'asignacion_inmueble', 'inicio_mantenimiento',
                    'fin_mantenimiento', 'consumo',
                ], true)) {
                throw new InvalidArgumentException('Selecciona un movimiento que pueda solicitarse.');
            }
            $datosMovimiento = gestaloValidarFormularioMovimiento([
                'tipoMovimiento' => $tipoMovimiento,
                'idArticulo' => (string) $idArticulo,
                'idUnidades' => $ids,
                'destino' => $entrada['destino'] ?? '',
                'motivo' => $base['motivo'],
            ]);
            $base['tipoMovimiento'] = $datosMovimiento['tipoMovimiento'];
            $base['destino'] = $datosMovimiento['destino'] ?? null;
        }
        return $base;
    }

    if ($tipo === 'edicion' && $idArticulo === null) {
        throw new InvalidArgumentException('Selecciona el artículo que propones actualizar.');
    }
    if ($tipo === 'ajuste') {
        $idUnidad = filter_var($entrada['idUnidad'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($idUnidad === false) {
            throw new InvalidArgumentException('Selecciona la unidad que propones ajustar.');
        }
        $base['idUnidades'] = [(string) $idUnidad];
    } else {
        $base['idUnidades'] = [];
    }
    return $base;
}

function gestaloListarArticulosSolicitud(PDO $pdo, int $idEmpresa): array
{
    $stmt = $pdo->prepare(
        'SELECT idArticulo, nombreArticulo
         FROM vw_gestalo_articulos
         WHERE idEmpresa = ? AND habilitado = 1
         ORDER BY nombreArticulo, idArticulo'
    );
    $stmt->execute([$idEmpresa]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloListarUnidadesSolicitud(
    PDO $pdo,
    int $idEmpresa,
    int $idArticulo,
    string $tipoAccion,
    string $tipoMovimiento = ''
): array {
    $tipo = $tipoAccion === 'movimiento' ? $tipoMovimiento : $tipoAccion;
    if (!in_array($tipo, [
        'traslado', 'asignacion_inmueble', 'inicio_mantenimiento', 'fin_mantenimiento',
        'consumo', 'baja', 'perdida',
    ], true)) {
        throw new InvalidArgumentException('El tipo de acción no permite seleccionar unidades.');
    }
    return gestaloListarUnidadesParaMovimiento($pdo, $idEmpresa, $idArticulo, $tipo);
}

function gestaloCrearSolicitudInventario(PDO $pdo, int $idEmpresa, string $correo, array $entrada): int
{
    if ($idEmpresa < 1 || filter_var($correo, FILTER_VALIDATE_EMAIL) === false) {
        throw new InvalidArgumentException('La identidad del solicitante no es válida.');
    }
    $datos = gestaloValidarPropuestaSolicitudInventario($entrada);
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $solicitante = $pdo->prepare(
            'SELECT idPersonal FROM vw_gestalo_personal_acceso
             WHERE idEmpresa = ? AND correo = ? AND pwd IS NOT NULL
               AND debeCambiarPwd = 0 AND habilitado = 1 AND eliminado = 0 FOR UPDATE'
        );
        $solicitante->execute([$idEmpresa, mb_strtolower(trim($correo), 'UTF-8')]);
        if ($solicitante->fetchColumn() === false) {
            throw new DomainException('El acceso del personal no está disponible para presentar solicitudes.');
        }

        $unidades = [];
        $transiciones = [];
        if ($datos['idArticulo'] !== null) {
            $articulo = $pdo->prepare(
                'SELECT idArticulo FROM vw_gestalo_articulos
                 WHERE idEmpresa = ? AND idArticulo = ? AND habilitado = 1'
            );
            $articulo->execute([$idEmpresa, $datos['idArticulo']]);
            if ($articulo->fetchColumn() === false) {
                throw new DomainException('El artículo no está habilitado o no pertenece a esta empresa.');
            }
        }
        if ($datos['tipoAccion'] === 'movimiento') {
            $propuestaMovimiento = [
                'tipoMovimiento' => $datos['tipoMovimiento'],
                'idArticulo' => $datos['idArticulo'],
                'idUnidades' => $datos['idUnidades'],
                'motivo' => $datos['motivo'],
            ];
            if ($datos['destino'] !== null) {
                $propuestaMovimiento['destino'] = $datos['destino'];
            }
            $preparada = gestaloPrepararDatosMovimiento($pdo, $idEmpresa, '', $propuestaMovimiento);
            $unidades = $preparada['antes']['unidades'];
            $transiciones = $preparada['antes']['transiciones'];
        } elseif (in_array($datos['tipoAccion'], ['baja', 'perdida'], true)) {
            $disponibles = gestaloObtenerUnidadesArticulo($pdo, $idEmpresa, (int) $datos['idArticulo']);
            $porId = [];
            foreach ($disponibles as $unidad) {
                $porId[(string) $unidad['idUnidad']] = $unidad;
            }
            foreach ($datos['idUnidades'] as $idUnidad) {
                if (!isset($porId[$idUnidad])
                    || !gestaloUnidadAdmiteMovimiento($porId[$idUnidad], $datos['tipoAccion'])) {
                    throw new DomainException('Una unidad ya no está disponible para la acción solicitada.');
                }
                $unidades[] = $porId[$idUnidad];
            }
        } elseif ($datos['tipoAccion'] === 'ajuste') {
            $stmt = $pdo->prepare(
                'SELECT idUnidad, idArticulo FROM vw_gestalo_unidades_inventario
                 WHERE idEmpresa = ? AND idUnidad = ?'
            );
            $stmt->execute([$idEmpresa, $datos['idUnidades'][0]]);
            $unidad = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($unidad === false || ($datos['idArticulo'] !== null
                && (string) $unidad['idArticulo'] !== $datos['idArticulo'])) {
                throw new DomainException('La unidad indicada no pertenece a esta empresa o artículo.');
            }
            $unidades[] = $unidad;
        }

        $insertarSolicitud = $pdo->prepare(
            'INSERT INTO vw_gestalo_solicitudes_inventario
                (idEmpresa, idCuentaSolicitante, correoSolicitante, estado, motivo)
             VALUES (?, NULL, ?, \'pendiente\', ?)'
        );
        $insertarSolicitud->execute([$idEmpresa, mb_strtolower(trim($correo), 'UTF-8'), $datos['motivo']]);
        $idSolicitud = (int) $pdo->lastInsertId();
        if ($idSolicitud < 1) {
            throw new RuntimeException('No se pudo identificar la solicitud creada.');
        }
        $insertarDetalle = $pdo->prepare(
            'INSERT INTO vw_gestalo_solicitudes_inventario_detalle
                (idEmpresa, idSolicitud, idUnidad, idArticulo, tipoAccion, datosPropuestos)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        if ($datos['tipoAccion'] === 'movimiento') {
            foreach ($unidades as $indice => $unidad) {
                $propuesta = [
                    'descripcion' => $datos['descripcionPropuesta'],
                    'tipoMovimiento' => $datos['tipoMovimiento'],
                    'destino' => $datos['destino'],
                    'origen' => [
                        'estado' => (string) $unidad['estado'],
                        'idAlmacen' => $unidad['idAlmacen'] === null ? null : (int) $unidad['idAlmacen'],
                        'idInmueble' => $unidad['idInmueble'] === null ? null : (int) $unidad['idInmueble'],
                    ],
                ];
                $insertarDetalle->execute([
                    $idEmpresa, $idSolicitud, $unidad['idUnidad'], $unidad['idArticulo'],
                    'movimiento', json_encode($propuesta, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                ]);
            }
        } elseif (in_array($datos['tipoAccion'], ['baja', 'perdida'], true)) {
            foreach ($unidades as $unidad) {
                $propuesta = ['descripcion' => $datos['descripcionPropuesta']];
                $insertarDetalle->execute([
                    $idEmpresa, $idSolicitud, $unidad['idUnidad'], $unidad['idArticulo'],
                    $datos['tipoAccion'], json_encode($propuesta, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                ]);
            }
        } else {
            $propuesta = $datos['tipoAccion'] === 'alta'
                ? ['cantidadSolicitada' => (int) $datos['cantidadSolicitada'],
                    'descripcion' => $datos['descripcionPropuesta']]
                : ['descripcion' => $datos['descripcionPropuesta']];
            $unidad = $unidades[0] ?? null;
            $insertarDetalle->execute([
                $idEmpresa, $idSolicitud, $unidad['idUnidad'] ?? null,
                $datos['idArticulo'] ?? ($unidad['idArticulo'] ?? null), $datos['tipoAccion'],
                json_encode($propuesta, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ]);
        }
        $pdo->commit();
        return $idSolicitud;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloDecodificarPropuestaSolicitud(array $detalle): array
{
    try {
        $propuesta = json_decode((string) $detalle['datosPropuestos'], true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        throw new RuntimeException('Una solicitud contiene datos propuestos que no se pueden leer.', 0, $e);
    }
    if (!is_array($propuesta)) {
        throw new RuntimeException('Una solicitud contiene datos propuestos con formato no válido.');
    }
    $detalle['datosPropuestos'] = $propuesta;
    $resolucion = $propuesta['_resolucion'] ?? [];
    $detalle['decision'] = is_array($resolucion) && in_array($resolucion['decision'] ?? null, ['aceptada', 'rechazada'], true)
        ? $resolucion['decision'] : null;
    $detalle['movimientoRegistrado'] = is_array($resolucion) && ($resolucion['movimientoRegistrado'] ?? false) === true;
    return $detalle;
}

function gestaloListarDetallesSolicitudInventario(PDO $pdo, int $idEmpresa, int $idSolicitud): array
{
    $stmt = $pdo->prepare(
        'SELECT d.idDetalleSolicitud, d.idEmpresa, d.idSolicitud, d.idUnidad,
                d.idArticulo, d.tipoAccion, d.datosPropuestos,
                a.nombreArticulo, u.estado AS estadoUnidad,
                u.idAlmacen, u.idInmueble
         FROM vw_gestalo_solicitudes_inventario_detalle AS d
         LEFT JOIN vw_gestalo_articulos AS a
           ON a.idEmpresa = d.idEmpresa AND a.idArticulo = d.idArticulo
         LEFT JOIN vw_gestalo_unidades_inventario AS u
           ON u.idEmpresa = d.idEmpresa AND u.idUnidad = d.idUnidad
         WHERE d.idEmpresa = ? AND d.idSolicitud = ?
         ORDER BY d.idDetalleSolicitud'
    );
    $stmt->execute([$idEmpresa, $idSolicitud]);
    return array_map('gestaloDecodificarPropuestaSolicitud', $stmt->fetchAll(PDO::FETCH_ASSOC));
}

function gestaloListarSolicitudesPersonal(PDO $pdo, int $idEmpresa, string $correo): array
{
    $stmt = $pdo->prepare(
        'SELECT idSolicitud, estado, motivo, respuestaAnfitrion, fechaSolicitud, fechaDecision
         FROM vw_gestalo_solicitudes_inventario
         WHERE idEmpresa = ? AND correoSolicitante = ?
         ORDER BY fechaSolicitud DESC, idSolicitud DESC'
    );
    $stmt->execute([$idEmpresa, $correo]);
    $solicitudes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($solicitudes as &$solicitud) {
        $solicitud['detalles'] = gestaloListarDetallesSolicitudInventario(
            $pdo,
            $idEmpresa,
            (int) $solicitud['idSolicitud']
        );
    }
    unset($solicitud);
    return $solicitudes;
}

function gestaloConsultarTareasPortal(
    PDO $pdo,
    int $idEmpresa,
    int $idPersonal,
    ?int $idTarea = null,
    bool $bloquear = false,
    ?DateTimeImmutable $ahora = null
): array
{
    if ($idEmpresa < 1 || $idPersonal < 1 || ($idTarea !== null && $idTarea < 1)) {
        throw new InvalidArgumentException('La identidad del personal no es válida.');
    }
    $ahora = ($ahora ?? new DateTimeImmutable('now', new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone('UTC'));
    $inicio = $ahora->setTime(0, 0)->modify('-1 day')->format('Y-m-d H:i:s');
    $fin = $ahora->setTime(0, 0)->modify('+2 days')->format('Y-m-d H:i:s');
    $sql = 'SELECT t.idTarea, t.idEstancia, t.fechaYHora, t.titulo, t.descripcion, t.prioridad,
                   t.tipoDestino, t.idDestino, t.estado,
                   a.idAlojamiento, a.nombreAlojamiento, i.idInmueble, i.nombreInmueble, i.esAlojamiento, i.zonaHoraria
            FROM vw_gestalo_personal_tarea t
            LEFT JOIN vw_gestalo_estancias r
              ON r.idEmpresa = t.idEmpresa AND t.tipoDestino = \'reserva\' AND r.idEstancia = t.idEstancia
            LEFT JOIN vw_gestalo_alojamientos a
              ON a.idEmpresa = t.idEmpresa AND a.idAlojamiento =
                 CASE WHEN t.tipoDestino = \'reserva\' THEN r.idAlojamiento
                      WHEN t.tipoDestino = \'alojamiento\' THEN t.idDestino ELSE NULL END
            LEFT JOIN vw_gestalo_inmuebles i
              ON i.idEmpresa = t.idEmpresa AND i.idInmueble =
                 CASE WHEN t.tipoDestino = \'inmueble\' THEN t.idDestino ELSE a.idInmueble END
            WHERE t.idEmpresa = ? AND t.idPersonal = ? AND t.eliminado = 0
              AND t.fechaYHora >= ? AND t.fechaYHora < ?';
    $parametros = [$idEmpresa, $idPersonal, $inicio, $fin];
    if ($idTarea !== null) {
        $sql .= ' AND t.idTarea = ?';
        $parametros[] = $idTarea;
    }
    $sql .= ' ORDER BY t.prioridad ASC, t.idTarea ASC';
    if ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    $tareas = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $tarea) {
        $zona = $tarea['zonaHoraria'] ?? null;
        if (!is_string($zona) || !in_array($zona, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            throw new DomainException('No se pudo determinar la zona horaria de una tarea. Contacta al responsable.');
        }
        if (substr((string) $tarea['fechaYHora'], 0, 10) === $ahora->setTimezone(new DateTimeZone($zona))->format('Y-m-d')) {
            $tareas[] = $tarea;
        }
    }
    return $tareas;
}

function gestaloHuespedesTareaPersonal(
    PDO $pdo,
    int $idEmpresa,
    int $idPersonal,
    int $idTarea,
    DateTimeImmutable $ahora
): array {
    $relacion = ' FROM vw_gestalo_personal_tarea t
        INNER JOIN vw_gestalo_estancias e ON e.idEmpresa = t.idEmpresa AND (
            (t.tipoDestino = \'reserva\' AND e.idEstancia = t.idEstancia)
            OR (((t.tipoDestino = \'alojamiento\' AND e.idAlojamiento = t.idDestino)
                 OR (t.tipoDestino = \'inmueble\' AND EXISTS (
                     SELECT 1 FROM vw_gestalo_alojamientos a
                     INNER JOIN vw_gestalo_inmuebles i ON i.idEmpresa = a.idEmpresa
                         AND i.idInmueble = a.idInmueble AND i.esAlojamiento = 1
                     WHERE a.idEmpresa = t.idEmpresa AND a.idInmueble = t.idDestino
                         AND a.idAlojamiento = e.idAlojamiento
                 )))
                AND e.estado = \'en curso\' AND e.checkIn <= ?)
        )';
    $filtro = ' WHERE t.idEmpresa = ? AND t.idPersonal = ? AND t.idTarea = ? AND t.eliminado = 0';
    $sql = 'SELECT e.idEstancia, \'Titular\' AS rol, h.nombres, h.apellidos, h.telefono'
        . $relacion
        . ' INNER JOIN vw_gestalo_huespedes h ON h.idEmpresa = e.idEmpresa AND h.idHuesped = e.idHuespedTitular'
        . $filtro
        . ' UNION ALL SELECT e.idEstancia, \'Acompañante\' AS rol, h.nombres, h.apellidos, h.telefono'
        . $relacion
        . ' INNER JOIN vw_gestalo_estancias_acompanantes c ON c.idEmpresa = e.idEmpresa AND c.idEstancia = e.idEstancia'
        . ' INNER JOIN vw_gestalo_huespedes h ON h.idEmpresa = c.idEmpresa AND h.idHuesped = c.idHuesped'
        . $filtro . ' ORDER BY idEstancia, rol DESC, apellidos, nombres';
    $instante = $ahora->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    $parametros = [$instante, $idEmpresa, $idPersonal, $idTarea];
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_merge($parametros, $parametros));
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloListarTareasAsignadasPersonal(
    PDO $pdo,
    int $idEmpresa,
    int $idPersonal,
    ?DateTimeImmutable $ahora = null
): array {
    $ahora ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $tareas = gestaloAdjuntarInstruccionesTareas(
        $pdo, $idEmpresa, gestaloConsultarTareasPortal($pdo, $idEmpresa, $idPersonal, null, false, $ahora)
    );
    foreach ($tareas as &$tarea) {
        $tarea['huespedes'] = gestaloHuespedesTareaPersonal($pdo, $idEmpresa, $idPersonal, (int) $tarea['idTarea'], $ahora);
    }
    unset($tarea);
    return $tareas;
}

function gestaloCambiarEstadoTareaPortal(
    PDO $pdo, int $idEmpresa, int $idPersonal, array $confirmada, string $nuevo, ?DateTimeImmutable $ahora = null
): void {
    $idTarea = filter_var($confirmada['idTarea'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $estadoAnterior = $confirmada['estado'] ?? null;
    if ($idTarea === false || !in_array($nuevo, ['pendiente', 'completada'], true)
        || !in_array($estadoAnterior, ['pendiente', 'en proceso', 'completada'], true)
        || ($nuevo === 'pendiente' && $estadoAnterior !== 'completada')
        || ($nuevo === 'completada' && $estadoAnterior === 'completada')) {
        throw new InvalidArgumentException('La acción sobre la tarea no es válida.');
    }
    $pdo->beginTransaction();
    try {
        $actuales = gestaloConsultarTareasPortal($pdo, $idEmpresa, $idPersonal, $idTarea, true, $ahora);
        $actual = $actuales[0] ?? null;
        if ($actual === null || $actual !== $confirmada) {
            throw new DomainException('La tarea cambió, ya no está asignada o no corresponde a hoy. Revísala nuevamente.');
        }
        $stmt = $pdo->prepare(
            'SELECT idInstruccion FROM vw_gestalo_personal_tarea_instrucciones
             WHERE idEmpresa = ? AND idTarea = ? LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([$idEmpresa, $idTarea]);
        if ($stmt->fetchColumn() !== false) {
            throw new DomainException('Actualiza las instrucciones desde el acceso del alojamiento o inmueble.');
        }
        $stmt = $pdo->prepare(
            'UPDATE vw_gestalo_personal_tarea SET estado = ?
             WHERE idEmpresa = ? AND idPersonal = ? AND idTarea = ? AND eliminado = 0 AND estado = ?'
        );
        $stmt->execute([$nuevo, $idEmpresa, $idPersonal, $idTarea, $estadoAnterior]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('No se pudo actualizar la tarea porque cambió. Revísala nuevamente.');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloGuardarProgresoTareasPortal(PDO $pdo, int $idEmpresa, int $idPersonal, array $cambios): void
{
    if ($idEmpresa < 1 || $idPersonal < 1 || !$cambios || !array_is_list($cambios)) {
        throw new InvalidArgumentException('Los cambios de tareas no son válidos.');
    }
    $tareasVistas = [];
    foreach ($cambios as $cambio) {
        if (!is_array($cambio) || !is_int($cambio['id'] ?? null) || $cambio['id'] < 1
            || isset($tareasVistas[$cambio['id']])
            || !is_int($cambio['inmueble'] ?? null) || $cambio['inmueble'] < 1
            || !is_int($cambio['alojamiento'] ?? null) || $cambio['alojamiento'] < 0
            || !in_array($cambio['estado'] ?? null, ['pendiente', 'en proceso', 'completada'], true)
            || !is_array($cambio['instrucciones'] ?? null) || !array_is_list($cambio['instrucciones'])
            || !array_key_exists('manual', $cambio) || !in_array($cambio['manual'], [0, 1, null], true)) {
            throw new InvalidArgumentException('Los cambios de tareas no son válidos.');
        }
        $tareasVistas[$cambio['id']] = true;
        $instruccionesVistas = [];
        foreach ($cambio['instrucciones'] as $instruccion) {
            if (!is_array($instruccion) || !is_int($instruccion['id'] ?? null) || $instruccion['id'] < 1
                || isset($instruccionesVistas[$instruccion['id']])
                || !in_array($instruccion['antes'] ?? null, [0, 1], true)
                || !in_array($instruccion['ahora'] ?? null, [0, 1], true)) {
                throw new InvalidArgumentException('Los cambios de instrucciones no son válidos.');
            }
            $instruccionesVistas[$instruccion['id']] = true;
        }
        if (($cambio['instrucciones'] === []) !== ($cambio['manual'] !== null)) {
            throw new InvalidArgumentException('El estado manual de la tarea no es válido.');
        }
    }
    $pdo->beginTransaction();
    try {
        foreach ($cambios as $cambio) {
            $actual = gestaloConsultarTareasPortal($pdo, $idEmpresa, $idPersonal, $cambio['id'], true)[0] ?? null;
            if ($actual === null || $actual['estado'] !== $cambio['estado']
                || (int) $actual['idInmueble'] !== $cambio['inmueble']
                || (int) ($actual['idAlojamiento'] ?? 0) !== $cambio['alojamiento']) {
                throw new DomainException('Una tarea cambió o ya no está asignada. Recarga y revisa los cambios.');
            }
            $stmt = $pdo->prepare(
                'SELECT idInstruccion, estado FROM vw_gestalo_personal_tarea_instrucciones
                 WHERE idEmpresa = ? AND idTarea = ? ORDER BY orden FOR UPDATE'
            );
            $stmt->execute([$idEmpresa, $cambio['id']]);
            $actuales = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (count($actuales) !== count($cambio['instrucciones'])) {
                throw new DomainException('Las instrucciones cambiaron. Recarga y revisa los cambios.');
            }
            $porId = [];
            foreach ($actuales as $instruccion) {
                $porId[(int) $instruccion['idInstruccion']] = (int) $instruccion['estado'];
            }
            $completada = true;
            foreach ($cambio['instrucciones'] as $instruccion) {
                if (!array_key_exists($instruccion['id'], $porId)
                    || $porId[$instruccion['id']] !== $instruccion['antes']) {
                    throw new DomainException('Una instrucción cambió. Recarga y revisa los cambios.');
                }
                if ($instruccion['ahora'] !== $instruccion['antes']) {
                    $stmt = $pdo->prepare(
                        'UPDATE vw_gestalo_personal_tarea_instrucciones SET estado = ?
                         WHERE idEmpresa = ? AND idTarea = ? AND idInstruccion = ? AND estado = ?'
                    );
                    $stmt->execute([$instruccion['ahora'], $idEmpresa, $cambio['id'], $instruccion['id'], $instruccion['antes']]);
                    if ($stmt->rowCount() !== 1) {
                        throw new DomainException('Una instrucción cambió. Recarga y revisa los cambios.');
                    }
                }
                $completada = $completada && $instruccion['ahora'] === 1;
            }
            if (!$cambio['instrucciones']) {
                $completada = $cambio['manual'] === 1;
            }
            $nuevoEstado = $completada ? 'completada' : ($actual['estado'] === 'en proceso' ? 'en proceso' : 'pendiente');
            if ($nuevoEstado !== $actual['estado']) {
                $stmt = $pdo->prepare(
                    'UPDATE vw_gestalo_personal_tarea SET estado = ?
                     WHERE idEmpresa = ? AND idPersonal = ? AND idTarea = ? AND eliminado = 0 AND estado = ?'
                );
                $stmt->execute([$nuevoEstado, $idEmpresa, $idPersonal, $cambio['id'], $actual['estado']]);
                if ($stmt->rowCount() !== 1) {
                    throw new DomainException('Una tarea cambió. Recarga y revisa los cambios.');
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

function gestaloListarSolicitudesAdministracion(
    PDO $pdo,
    int $idEmpresa,
    string $estado = '',
    ?int $idSolicitud = null,
    bool $incluirDetalles = true
): array {
    if (!in_array($estado, ['', 'pendiente', 'parcial', 'aceptada', 'rechazada', 'cancelada'], true)) {
        throw new InvalidArgumentException('El filtro de estado de solicitudes no es válido.');
    }
    if ($idSolicitud !== null && $idSolicitud < 1) {
        throw new InvalidArgumentException('La solicitud seleccionada no es válida.');
    }
    $sql = 'SELECT s.idSolicitud, s.idCuentaSolicitante, s.correoSolicitante,
                   s.idCuentaResolutora, s.estado, s.motivo, s.respuestaAnfitrion,
                   s.fechaSolicitud, s.fechaDecision,
                   p.nombres, p.apellidos
            FROM vw_gestalo_solicitudes_inventario AS s
            LEFT JOIN vw_gestalo_personal AS p
              ON p.idEmpresa = s.idEmpresa AND p.correo = s.correoSolicitante
            WHERE s.idEmpresa = ?';
    $parametros = [$idEmpresa];
    if ($estado !== '') {
        $sql .= ' AND s.estado = ?';
        $parametros[] = $estado;
    }
    if ($idSolicitud !== null) {
        $sql .= ' AND s.idSolicitud = ?';
        $parametros[] = $idSolicitud;
    }
    $sql .= ' ORDER BY FIELD(s.estado, \'pendiente\', \'parcial\', \'aceptada\', \'rechazada\', \'cancelada\'), s.fechaSolicitud DESC, s.idSolicitud DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    $solicitudes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($solicitudes as &$solicitud) {
        if ($incluirDetalles) {
            $solicitud['detalles'] = gestaloListarDetallesSolicitudInventario(
                $pdo,
                $idEmpresa,
                (int) $solicitud['idSolicitud']
            );
        }
        $solicitud['solicitante'] = $solicitud['correoSolicitante'] !== null
            ? trim(($solicitud['nombres'] ?? '') . ' ' . ($solicitud['apellidos'] ?? ''))
                . ' (' . $solicitud['correoSolicitante'] . ')'
            : 'Cuenta #' . (string) $solicitud['idCuentaSolicitante'];
    }
    unset($solicitud);
    return $solicitudes;
}

function gestaloPrepararResolucionSolicitudInventario(
    PDO $pdo,
    int $idEmpresa,
    string $nombreEmpresa,
    array $entrada
): array {
    $idSolicitud = filter_var($entrada['idSolicitud'] ?? null, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
    $decisionesEntrada = $entrada['decisiones'] ?? [];
    $ejecutar = $entrada['ejecutarMovimientos'] ?? '0';
    $aceptarTodo = $entrada['aceptarTodo'] ?? '0';
    $respuesta = $entrada['respuestaAnfitrion'] ?? '';
    if ($idEmpresa < 1 || $idSolicitud === false || !is_array($decisionesEntrada)
        || !in_array($ejecutar, ['0', '1'], true)
        || !in_array($aceptarTodo, ['0', '1'], true)
        || !is_string($respuesta) || mb_strlen(trim($respuesta), 'UTF-8') > 500) {
        throw new InvalidArgumentException('Los datos para resolver la solicitud no son válidos.');
    }
    $stmt = $pdo->prepare(
        'SELECT idSolicitud, idCuentaSolicitante, correoSolicitante, idCuentaResolutora,
                estado, motivo, respuestaAnfitrion, fechaSolicitud, fechaDecision
         FROM vw_gestalo_solicitudes_inventario
         WHERE idEmpresa = ? AND idSolicitud = ?'
    );
    $stmt->execute([$idEmpresa, $idSolicitud]);
    $solicitud = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($solicitud === false || !in_array($solicitud['estado'], ['pendiente', 'parcial', 'aceptada'], true)) {
        throw new DomainException('La solicitud no está disponible para resolver o ejecutar movimientos.');
    }
    $detalles = gestaloListarDetallesSolicitudInventario($pdo, $idEmpresa, (int) $idSolicitud);
    if (!$detalles) {
        throw new DomainException('La solicitud no contiene acciones que se puedan resolver.');
    }
    $porId = [];
    foreach ($detalles as $detalle) {
        $porId[(string) $detalle['idDetalleSolicitud']] = $detalle;
    }
    $decisiones = [];
    foreach ($decisionesEntrada as $idEntrada => $decision) {
        if (!is_string($idEntrada) && !is_int($idEntrada)) {
            throw new InvalidArgumentException('La selección de detalles no es válida.');
        }
        $idDetalle = filter_var((string) $idEntrada, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($idDetalle === false || !isset($porId[(string) $idDetalle])) {
            throw new InvalidArgumentException('Una acción seleccionada no pertenece a esta solicitud.');
        }
        if ($decision === '' || $decision === null) {
            continue;
        }
        if (!in_array($decision, ['aceptada', 'rechazada'], true)
            || $porId[(string) $idDetalle]['decision'] !== null) {
            throw new DomainException('Solo se pueden decidir acciones que todavía están pendientes.');
        }
        $decisiones[(string) $idDetalle] = $decision;
    }
    if ($aceptarTodo === '1') {
        if (array_filter($detalles, static fn(array $d): bool => $d['tipoAccion'] !== 'movimiento')) {
            throw new InvalidArgumentException('La opción de aceptar todo solo aplica a solicitudes de movimiento.');
        }
        foreach ($detalles as $detalle) {
            if ($detalle['decision'] === null) {
                $decisiones[(string) $detalle['idDetalleSolicitud']] = 'aceptada';
            }
        }
    }
    if ($solicitud['estado'] === 'aceptada' && $decisiones) {
        throw new DomainException('Una solicitud aceptada ya no admite nuevas decisiones.');
    }
    if ($solicitud['estado'] !== 'aceptada' && !$decisiones && $ejecutar !== '1') {
        throw new InvalidArgumentException('Selecciona una decisión o una acción de ejecución.');
    }
    $hayMovimientoPendiente = false;
    foreach ($detalles as $detalle) {
        $decisionFinal = $decisiones[(string) $detalle['idDetalleSolicitud']] ?? $detalle['decision'];
        if ($decisionFinal === 'aceptada' && $detalle['tipoAccion'] === 'movimiento'
            && !$detalle['movimientoRegistrado']) {
            $hayMovimientoPendiente = true;
        }
    }
    if ($ejecutar === '1' && !$hayMovimientoPendiente) {
        throw new DomainException('No hay movimientos aceptados pendientes de registrar.');
    }
    $normalizadas = [];
    foreach ($detalles as $detalle) {
        $idDetalle = (string) $detalle['idDetalleSolicitud'];
        if (isset($decisiones[$idDetalle])) {
            $normalizadas[$idDetalle] = $decisiones[$idDetalle];
        }
    }
    $antes = ['solicitud' => $solicitud, 'detalles' => $detalles];
    $conteoAceptar = count(array_filter($normalizadas, static fn(string $d): bool => $d === 'aceptada'));
    $conteoRechazar = count(array_filter($normalizadas, static fn(string $d): bool => $d === 'rechazada'));
    $resumen = 'Decisiones nuevas: ' . $conteoAceptar . ' aceptadas y ' . $conteoRechazar . ' rechazadas.';
    if ($ejecutar === '1') {
        $resumen .= ' También se registrarán los movimientos aprobados que sigan pendientes.';
    }
    return [
        'datos' => [
            'idSolicitud' => (string) $idSolicitud,
            'decisiones' => $normalizadas,
            'ejecutarMovimientos' => $ejecutar,
            'respuestaAnfitrion' => trim($respuesta),
        ],
        'antes' => $antes,
        'titulo' => 'Resolver solicitud de inventario',
        'sinCambios' => false,
        'detalles' => [
            ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
            ['etiqueta' => 'Solicitud', 'nuevo' => '#' . $idSolicitud],
            ['etiqueta' => 'Estado actual', 'nuevo' => (string) $solicitud['estado']],
            ['etiqueta' => 'Resultado de esta acción', 'nuevo' => $resumen],
            ['etiqueta' => 'Respuesta al solicitante', 'nuevo' => trim($respuesta) !== '' ? trim($respuesta) : 'Sin respuesta escrita'],
        ],
    ];
}

function gestaloProcesarResolucionSolicitudInventario(
    PDO $pdo,
    int $idEmpresa,
    int $idCuenta,
    array $confirmado,
    string $nombreEmpresa
): array {
    if ($idEmpresa < 1 || $idCuenta < 1
        || !isset($confirmado['datos']['idSolicitud'], $confirmado['antes']['solicitud'], $confirmado['antes']['detalles'])) {
        throw new InvalidArgumentException('La resolución confirmada no es válida.');
    }
    $datos = $confirmado['datos'];
    $idSolicitud = (int) $datos['idSolicitud'];
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $stmt = $pdo->prepare(
            'SELECT idSolicitud, idCuentaSolicitante, correoSolicitante, idCuentaResolutora,
                    estado, motivo, respuestaAnfitrion, fechaSolicitud, fechaDecision
             FROM vw_gestalo_solicitudes_inventario
             WHERE idEmpresa = ? AND idSolicitud = ? FOR UPDATE'
        );
        $stmt->execute([$idEmpresa, $idSolicitud]);
        $solicitud = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($solicitud === false || $solicitud !== $confirmado['antes']['solicitud']
            || !in_array($solicitud['estado'], ['pendiente', 'parcial', 'aceptada'], true)) {
            throw new DomainException('La solicitud cambió o ya no está disponible. Actualiza la página.');
        }
        $bloquearDetalles = $pdo->prepare(
            'SELECT idDetalleSolicitud FROM vw_gestalo_solicitudes_inventario_detalle
             WHERE idEmpresa = ? AND idSolicitud = ?
             ORDER BY idDetalleSolicitud FOR UPDATE'
        );
        $bloquearDetalles->execute([$idEmpresa, $idSolicitud]);
        $idsBloqueados = array_map('strval', $bloquearDetalles->fetchAll(PDO::FETCH_COLUMN));
        $actuales = gestaloListarDetallesSolicitudInventario($pdo, $idEmpresa, $idSolicitud);
        if ($actuales !== $confirmado['antes']['detalles']
            || $idsBloqueados !== array_map(
                static fn(array $d): string => (string) $d['idDetalleSolicitud'],
                $confirmado['antes']['detalles']
            )) {
            throw new DomainException('Las acciones propuestas cambiaron. Revisa la solicitud nuevamente.');
        }
        $porId = [];
        foreach ($actuales as $detalle) {
            $porId[(string) $detalle['idDetalleSolicitud']] = $detalle;
        }
        $actualizarDetalle = $pdo->prepare(
            'UPDATE vw_gestalo_solicitudes_inventario_detalle
             SET datosPropuestos = ?
             WHERE idEmpresa = ? AND idSolicitud = ? AND idDetalleSolicitud = ?'
        );
        $ahora = gmdate('Y-m-d\TH:i:s\Z');
        foreach ($datos['decisiones'] as $idDetalle => $decision) {
            if (!isset($porId[(string) $idDetalle]) || $porId[(string) $idDetalle]['decision'] !== null
                || !in_array($decision, ['aceptada', 'rechazada'], true)) {
                throw new DomainException('Una acción ya fue decidida o cambió desde que se cargó la página.');
            }
            $propuesta = $porId[(string) $idDetalle]['datosPropuestos'];
            $propuesta['_resolucion'] = [
                'decision' => $decision,
                'idCuenta' => $idCuenta,
                'fechaDecision' => $ahora,
                'movimientoRegistrado' => false,
            ];
            $actualizarDetalle->execute([
                json_encode($propuesta, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                $idEmpresa, $idSolicitud, $idDetalle,
            ]);
            if ($actualizarDetalle->rowCount() !== 1) {
                throw new DomainException('No se pudo guardar una decisión de la solicitud.');
            }
            $porId[(string) $idDetalle]['datosPropuestos'] = $propuesta;
            $porId[(string) $idDetalle]['decision'] = $decision;
        }
        $cantidadMovimientos = 0;
        if ($datos['ejecutarMovimientos'] === '1') {
            foreach ($porId as $idDetalle => &$detalle) {
                if ($detalle['tipoAccion'] !== 'movimiento' || $detalle['decision'] !== 'aceptada'
                    || $detalle['movimientoRegistrado']) {
                    continue;
                }
                gestaloRegistrarMovimientoSolicitudDetalle(
                    $pdo,
                    $idEmpresa,
                    $idCuenta,
                    $solicitud,
                    $detalle
                );
                $actualizarDetalle->execute([
                    json_encode($detalle['datosPropuestos'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    $idEmpresa, $idSolicitud, $idDetalle,
                ]);
                if ($actualizarDetalle->rowCount() !== 1) {
                    throw new DomainException('No se pudo dejar constancia del movimiento registrado.');
                }
                $cantidadMovimientos++;
            }
            unset($detalle);
        }
        $decisionesFinales = array_map(
            static fn(array $d): ?string => $d['decision'],
            array_values($porId)
        );
        $aceptadas = count(array_filter($decisionesFinales, static fn(?string $d): bool => $d === 'aceptada'));
        $rechazadas = count(array_filter($decisionesFinales, static fn(?string $d): bool => $d === 'rechazada'));
        $sinDecidir = count(array_filter($decisionesFinales, static fn(?string $d): bool => $d === null));
        $estado = $aceptadas === 0 && $rechazadas === 0 ? 'pendiente'
            : ($aceptadas === count($decisionesFinales) ? 'aceptada'
                : ($rechazadas === count($decisionesFinales) ? 'rechazada' : 'parcial'));
        if ($estado === 'pendiente' && $solicitud['estado'] !== 'pendiente') {
            throw new DomainException('No se puede reabrir una solicitud que ya tiene decisiones.');
        }
        $respuesta = trim((string) $datos['respuestaAnfitrion']);
        if ($respuesta === '') {
            $respuesta = $solicitud['respuestaAnfitrion'];
        }
        $actualizarSolicitud = $pdo->prepare(
            'UPDATE vw_gestalo_solicitudes_inventario
             SET estado = ?, idCuentaResolutora = ?, respuestaAnfitrion = ?,
                 fechaDecision = UTC_TIMESTAMP(6)
             WHERE idEmpresa = ? AND idSolicitud = ?'
        );
        $actualizarSolicitud->execute([
            $estado, $idCuenta, $respuesta, $idEmpresa, $idSolicitud,
        ]);
        if ($actualizarSolicitud->rowCount() !== 1) {
            throw new DomainException('No se pudo actualizar el estado de la solicitud.');
        }
        $pdo->commit();
        return [
            'estado' => $estado,
            'aceptadas' => $aceptadas,
            'rechazadas' => $rechazadas,
            'sinDecidir' => $sinDecidir,
            'movimientos' => $cantidadMovimientos,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloRegistrarMovimientoSolicitudDetalle(
    PDO $pdo,
    int $idEmpresa,
    int $idCuenta,
    array $solicitud,
    array &$detalle
): void {
    $propuesta = $detalle['datosPropuestos'];
    $idUnidad = (string) ($detalle['idUnidad'] ?? '');
    $tipoMovimiento = $propuesta['tipoMovimiento'] ?? null;
    if ($idUnidad === '' || !is_string($tipoMovimiento)) {
        throw new DomainException('Una propuesta de movimiento está incompleta.');
    }
    $formulario = [
        'tipoMovimiento' => $tipoMovimiento,
        'idArticulo' => (string) $detalle['idArticulo'],
        'idUnidades' => [$idUnidad],
        'motivo' => (string) $solicitud['motivo'],
    ];
    if (isset($propuesta['destino']) && is_string($propuesta['destino'])) {
        $formulario['destino'] = $propuesta['destino'];
    }
    $actual = gestaloPrepararDatosMovimiento($pdo, $idEmpresa, '', $formulario);
    $unidad = $actual['antes']['unidades'][0] ?? null;
    $transicion = $actual['antes']['transiciones'][0] ?? null;
    $origen = $propuesta['origen'] ?? null;
    if (!is_array($unidad) || !is_array($transicion) || !is_array($origen)) {
        throw new DomainException('La unidad propuesta ya no está disponible.');
    }
    gestaloBloquearUbicacionesMovimiento($pdo, $idEmpresa, $actual['antes']);
    $stmt = $pdo->prepare(
        'SELECT estado, idAlmacen, idInmueble FROM vw_gestalo_unidades_inventario
         WHERE idEmpresa = ? AND idUnidad = ? FOR UPDATE'
    );
    $stmt->execute([$idEmpresa, $idUnidad]);
    $unidadBloqueada = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($unidadBloqueada === false
        || (string) $unidadBloqueada['estado'] !== (string) $unidad['estado']
        || (string) ($unidadBloqueada['idAlmacen'] ?? '') !== (string) ($unidad['idAlmacen'] ?? '')
        || (string) ($unidadBloqueada['idInmueble'] ?? '') !== (string) ($unidad['idInmueble'] ?? '')) {
        throw new DomainException('La unidad cambió durante la resolución. Revisa nuevamente la solicitud.');
    }
    $origenActual = [
        'estado' => (string) $unidad['estado'],
        'idAlmacen' => $unidad['idAlmacen'] === null ? null : (int) $unidad['idAlmacen'],
        'idInmueble' => $unidad['idInmueble'] === null ? null : (int) $unidad['idInmueble'],
    ];
    if ($origenActual !== $origen) {
        throw new DomainException('La ubicación o el estado de una unidad cambió desde que se solicitó el movimiento.');
    }
    $actualizarUnidad = $pdo->prepare(
        'UPDATE vw_gestalo_unidades_inventario
         SET estado = ?, idAlmacen = ?, idInmueble = ?
         WHERE idEmpresa = ? AND idUnidad = ? AND estado = ?'
    );
    $actualizarUnidad->execute([
        $transicion['estadoNuevo'],
        $transicion['idAlmacenDestino'],
        $transicion['idInmuebleDestino'],
        $idEmpresa,
        $idUnidad,
        $transicion['estadoAnterior'],
    ]);
    if ($actualizarUnidad->rowCount() !== 1) {
        throw new DomainException('Una unidad cambió durante el movimiento; no se aplicaron cambios.');
    }
    $insertarMovimiento = $pdo->prepare(
        'INSERT INTO vw_gestalo_movimientos_inventario
            (idEmpresa, idUnidad, idDetalleSolicitud, idDetalleCompra,
             idCuentaConfirmadora, fechaMovimiento, fechaConfirmacion,
             tipoMovimiento, estadoAnterior, estadoNuevo, idAlmacenOrigen,
             idInmuebleOrigen, idAlmacenDestino, idInmuebleDestino, motivo)
         VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6), ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $insertarMovimiento->execute([
        $idEmpresa,
        $idUnidad,
        $detalle['idDetalleSolicitud'],
        $unidad['idDetalleCompra'],
        $idCuenta,
        $tipoMovimiento,
        $transicion['estadoAnterior'],
        $transicion['estadoNuevo'],
        $transicion['idAlmacenOrigen'],
        $transicion['idInmuebleOrigen'],
        $transicion['idAlmacenDestino'],
        $transicion['idInmuebleDestino'],
        $solicitud['motivo'] !== '' ? $solicitud['motivo'] : null,
    ]);
    $propuesta['_resolucion']['movimientoRegistrado'] = true;
    $propuesta['_resolucion']['fechaMovimiento'] = gmdate('Y-m-d\TH:i:s\Z');
    $detalle['datosPropuestos'] = $propuesta;
    $detalle['movimientoRegistrado'] = true;
}

function gestaloCancelarSolicitudPersonal(PDO $pdo, int $idEmpresa, string $correo, int $idSolicitud): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $stmt = $pdo->prepare(
            'SELECT estado FROM vw_gestalo_solicitudes_inventario
             WHERE idEmpresa = ? AND idSolicitud = ? AND correoSolicitante = ? FOR UPDATE'
        );
        $stmt->execute([$idEmpresa, $idSolicitud, $correo]);
        if ($stmt->fetchColumn() !== 'pendiente') {
            throw new DomainException('Solo puedes cancelar tus solicitudes que siguen pendientes.');
        }
        $actualizar = $pdo->prepare(
            'UPDATE vw_gestalo_solicitudes_inventario
             SET estado = \'cancelada\', fechaDecision = UTC_TIMESTAMP(6)
             WHERE idEmpresa = ? AND idSolicitud = ? AND correoSolicitante = ? AND estado = \'pendiente\''
        );
        $actualizar->execute([$idEmpresa, $idSolicitud, $correo]);
        if ($actualizar->rowCount() !== 1) {
            throw new DomainException('La solicitud cambió y no se pudo cancelar.');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloCancelarSolicitudAdministracion(PDO $pdo, int $idEmpresa, int $idCuenta, int $idSolicitud): void
{
    if ($idEmpresa < 1 || $idCuenta < 1 || $idSolicitud < 1) {
        throw new InvalidArgumentException('Los datos de cancelación no son válidos.');
    }
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $stmt = $pdo->prepare(
            'SELECT estado FROM vw_gestalo_solicitudes_inventario
             WHERE idEmpresa = ? AND idSolicitud = ? FOR UPDATE'
        );
        $stmt->execute([$idEmpresa, $idSolicitud]);
        $estado = $stmt->fetchColumn();
        if (!in_array($estado, ['pendiente', 'parcial'], true)) {
            throw new DomainException('Solo se pueden cancelar solicitudes pendientes o parciales.');
        }
        $actualizar = $pdo->prepare(
            'UPDATE vw_gestalo_solicitudes_inventario
             SET estado = \'cancelada\', idCuentaResolutora = ?, fechaDecision = UTC_TIMESTAMP(6)
             WHERE idEmpresa = ? AND idSolicitud = ? AND estado = ?'
        );
        $actualizar->execute([$idCuenta, $idEmpresa, $idSolicitud, $estado]);
        if ($actualizar->rowCount() !== 1) {
            throw new DomainException('La solicitud cambió y no se pudo cancelar.');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
