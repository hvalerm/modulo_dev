<?php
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

