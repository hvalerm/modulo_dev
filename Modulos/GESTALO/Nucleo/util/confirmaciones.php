<?php
require_once __DIR__ . '/consultas.php';
require_once __DIR__ . '/eliminaciones.php';
require_once __DIR__ . '/plataformas.php';
require_once __DIR__ . '/reservas.php';

function cuentaPuedeAdministrarConfirmacionesGestalo(PDO $pdo, int $idCuenta, int $idEmpresa): bool
{
    $stmt = $pdo->prepare(
        'SELECT c.nombreCargo FROM v_emp_empresas_cuentas ec
         INNER JOIN v_emp_cargos c ON c.idCargo = ec.idCargo
         WHERE ec.idCuenta = ? AND ec.idEmpresa = ?
           AND ec.habilitado = 1 AND c.estado = 1'
    );
    $stmt->execute([$idCuenta, $idEmpresa]);
    $cargos = $stmt->fetchAll(PDO::FETCH_COLUMN);
    return in_array('Administrador', $cargos, true) || in_array('Anfitrion', $cargos, true);
}

function gestaloLeerDecision(string $accion, int $idEmpresa, string $csrf): array
{
    $estado = ['aceptada' => false, 'cancelada' => false, 'confirmacionOmitida' => false,
        'pendiente' => null, 'error' => '', 'sinCambios' => false];
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST'
        || (!isset($_POST['gestalo_decision']) && !isset($_POST['gestalo_token']))) {
        return $estado;
    }
    $rechazar = static function (int $codigo, string $mensaje) use ($estado): array {
        http_response_code($codigo);
        error_log('GESTALO: confirmación rechazada: ' . $mensaje);
        return array_replace($estado, ['error' => $mensaje]);
    };
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
        return $rechazar(403, 'Solicitud no válida. Recarga la página e inténtalo de nuevo.');
    }
    if (array_diff(array_keys($_POST), ['empresa', 'csrf', 'gestalo_token', 'gestalo_decision'])
        || !in_array($_POST['gestalo_decision'] ?? null, ['aceptar', 'cancelar'], true)
        || !is_string($_POST['gestalo_token'] ?? null)
        || !preg_match('/\A[a-f0-9]{64}\z/', $_POST['gestalo_token'])) {
        return $rechazar(400, 'La decisión o los datos de confirmación fueron alterados.');
    }
    $token = $_POST['gestalo_token'];
    $registro = $_SESSION['gestalo_confirmaciones'][$token] ?? null;
    if (!is_array($registro) || $registro['accion'] !== $accion || $registro['empresa'] !== $idEmpresa) {
        return $rechazar(409, 'Esta confirmación no corresponde a la acción o ya fue utilizada.');
    }
    unset($_SESSION['gestalo_confirmaciones'][$token]);
    if ($registro['expira'] < time()) {
        return $rechazar(410, 'La confirmación expiró. Solicita nuevamente la acción.');
    }
    $decision = $_POST['gestalo_decision'];
    $_POST = $registro['datos'] + ['empresa' => (string) $idEmpresa, 'csrf' => $csrf];
    $estado['aceptada'] = $decision === 'aceptar';
    $estado['cancelada'] = $decision === 'cancelar';
    $estado['datos'] = $registro['datos'];
    $estado['antes'] = $registro['antes'];
    $estado['detalles'] = $registro['detalles'];
    return $estado;
}

function gestaloConfirmacionesHabilitadas(PDO $pdo, int $idEmpresa): bool
{
    $stmt = $pdo->prepare(
        'SELECT confirmarAcciones FROM vw_gestalo_configuracion_empresa WHERE idEmpresa = ?'
    );
    $stmt->execute([$idEmpresa]);
    $valor = $stmt->fetchColumn();
    return $valor === false || (bool) $valor;
}

function gestaloGuardarPreferenciaConfirmaciones(PDO $pdo, int $idEmpresa, bool $habilitada): void
{
    $stmt = $pdo->prepare('CALL sp_gestalo_guardar_confirmaciones_empresa(?, ?)');
    $stmt->execute([$idEmpresa, $habilitada ? 1 : 0]);
    $stmt->closeCursor();
}

function gestaloDatosConfirmacion(PDO $pdo, string $accion, int $idEmpresa, string $nombreEmpresa, ?array $plataformaActual = null): array
{
    $stmt = $pdo->prepare('SELECT idEmpresa FROM vw_gestalo_empresas WHERE idEmpresa = ?');
    $stmt->execute([$idEmpresa]);
    if ($stmt->fetchColumn() === false) {
        throw new DomainException('La empresa no está inicializada en GESTALO. Contacta al administrador.');
    }
    $entero = static function (string $campo): int {
        $valor = filter_var($_POST[$campo] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($valor === false) {
            throw new InvalidArgumentException('El identificador indicado no es válido.');
        }
        return $valor;
    };
    $texto = static function (string $campo): string {
        if (!is_string($_POST[$campo] ?? null)) {
            throw new InvalidArgumentException('Completa los datos de la acción.');
        }
        return trim($_POST[$campo]);
    };
    $check = static function (string $campo): string {
        if (array_key_exists($campo, $_POST) && $_POST[$campo] !== '1') {
            throw new InvalidArgumentException('Las opciones de la acción no son válidas.');
        }
        return isset($_POST[$campo]) ? '1' : '0';
    };
    $datos = [];
    $antes = null;
    $despues = [];
    $etiquetas = [];
    $identificacion = [];
    $estadoInmueble = null;
    switch ($accion) {
        case 'reserva_crear':
            $idAlojamiento = $entero('idAlojamiento');
            $actual = gestaloDatosReserva($pdo, $idEmpresa, $idAlojamiento, $_POST);
            $datos = [
                'idAlojamiento' => (string) $idAlojamiento,
                'fechaEntrada' => $texto('fechaEntrada'), 'fechaSalida' => $texto('fechaSalida'),
                'tipoHuesped' => $actual['modo'],
                'alcanceTarifa' => $actual['alcanceTarifa'],
                'precioTarifa' => $actual['alcanceTarifa'] === 'actual' ? '' : $actual['importe']['precio'],
            ];
            if ($actual['modo'] === 'existente') {
                $datos['idHuesped'] = (string) $actual['huesped']['idHuesped'];
                $datos['estadoVetado'] = (string) (int) $actual['huesped']['vetado'];
            } else {
                foreach ($actual['huesped'] as $campo => $valor) {
                    $datos[$campo] = $valor ?? '';
                }
            }
            $zona = new DateTimeZone($actual['inmueble']['zonaHoraria']);
            $fechaLocal = static fn(string $utc): string => (new DateTimeImmutable($utc, new DateTimeZone('UTC')))
                ->setTimezone($zona)->format('d/m/Y H:i');
            $detalles = [
                ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                ['etiqueta' => 'Inmueble', 'nuevo' => $actual['inmueble']['nombreInmueble']],
                ['etiqueta' => 'Alojamiento', 'nuevo' => $actual['alojamiento']['nombreAlojamiento']],
                ['etiqueta' => 'Entrada prevista', 'nuevo' => $fechaLocal($actual['inicio']) . ' (' . $zona->getName() . ')'],
                ['etiqueta' => 'Salida prevista', 'nuevo' => $fechaLocal($actual['fin']) . ' (' . $zona->getName() . ')'],
                ['etiqueta' => 'Precio por noche', 'nuevo' => $actual['alojamiento']['tipoMoneda'] . ' ' . $actual['importe']['precio']],
                ['etiqueta' => 'Aplicación del precio', 'nuevo' => match ($actual['alcanceTarifa']) {
                    'actual' => 'Precio actual del alojamiento',
                    'reserva' => 'Solo esta reserva',
                    'alojamiento' => 'Esta reserva y el precio del alojamiento para futuras reservas',
                }],
                ['etiqueta' => 'Noches', 'nuevo' => (string) $actual['importe']['noches']],
                ['etiqueta' => 'Total de la reserva', 'nuevo' => $actual['alojamiento']['tipoMoneda'] . ' ' . $actual['importe']['total']],
                ['etiqueta' => 'Huésped titular', 'nuevo' => trim($actual['huesped']['nombres'] . ' ' . $actual['huesped']['apellidos'])
                    . ' — ' . $actual['huesped']['tipoDocumento'] . ' ' . $actual['huesped']['numeroDocumento']],
            ];
            if ($actual['alcanceTarifa'] === 'alojamiento') {
                $detalles[] = [
                    'etiqueta' => 'Precio del alojamiento',
                    'anterior' => $actual['alojamiento']['tipoMoneda'] . ' ' . $actual['alojamiento']['precio'],
                    'nuevo' => $actual['alojamiento']['tipoMoneda'] . ' ' . $actual['importe']['precio'],
                ];
            }
            if ($actual['modo'] === 'existente' && (int) $actual['huesped']['vetado'] === 1) {
                $detalles[] = ['etiqueta' => 'Advertencia', 'nuevo' => 'Huésped vetado: estás registrando una reserva para una persona marcada como vetada.', 'advertencia' => true];
            }
            return ['datos' => $datos, 'antes' => $actual, 'titulo' => 'Guardar reserva',
                'detalles' => $detalles, 'sinCambios' => false];
        case 'estancias_cancelar':
            $idEstancia = $entero('idEstancia');
            $actual = gestaloBuscarEstancia($pdo, $idEmpresa, $idEstancia);
            if ($actual === null || !gestaloReservaCancelable($actual)) {
                throw new DomainException('Solo se pueden cancelar reservas sin check-in cuya salida prevista no haya pasado.');
            }
            $cargo = gestaloCalcularCancelacion($actual, $_POST);
            $datos = [
                'idEstancia' => (string) $idEstancia,
                'modalidadCancelacion' => $cargo['modalidadCancelacion'],
                'valorCancelacion' => $cargo['valorCancelacion'] ?? '',
                'estadoCobro' => $cargo['estadoCobroCancelacion'] ?? '',
            ];
            $detalles = [
                ['etiqueta' => 'Alojamiento', 'nuevo' => $actual['nombreAlojamiento']],
                ['etiqueta' => 'Huésped', 'nuevo' => trim($actual['nombres'] . ' ' . $actual['apellidos'])],
                ['etiqueta' => 'Total de la reserva', 'nuevo' => $actual['monedaReserva'] . ' ' . $actual['totalReserva']],
                ['etiqueta' => 'Modalidad', 'nuevo' => $cargo['modalidadCancelacion']],
                ...($cargo['valorCancelacion'] !== null ? [['etiqueta' => 'Valor indicado', 'nuevo' =>
                    $cargo['valorCancelacion'] . ($cargo['modalidadCancelacion'] === 'porcentaje' ? ' %' : ' ' . $actual['monedaReserva'])]] : []),
                ['etiqueta' => 'Cargo de cancelación', 'nuevo' => $actual['monedaReserva'] . ' ' . $cargo['montoCancelacion']],
                ['etiqueta' => 'Estado del cobro', 'nuevo' => $cargo['estadoCobroCancelacion'] ?? 'No se cobra'],
            ];
            return ['datos' => $datos, 'antes' => $actual, 'titulo' => 'Cancelar reserva', 'detalles' => $detalles, 'sinCambios' => false];
        case 'estancias_modificar':
        case 'estancias_confirmar':
        case 'estancias_anular':
            $idEstancia = $entero('idEstancia');
            $actual = gestaloBuscarEstancia($pdo, $idEmpresa, $idEstancia);
            if ($actual === null) {
                throw new DomainException('La estancia no existe o no pertenece a esta empresa.');
            }
            if ($accion === 'estancias_anular' && !gestaloEstanciaAnulable($actual)) {
                throw new DomainException('Solo se pueden anular estancias en curso o finalizadas.');
            }
            if ($accion === 'estancias_modificar') {
                $datos = [
                    'idEstancia' => (string) $idEstancia,
                    'previstoCheckIn' => $texto('previstoCheckIn'),
                    'previstoCheckOut' => $texto('previstoCheckOut'),
                    'checkIn' => $texto('checkIn'),
                    'checkOut' => $texto('checkOut'),
                    'opcionTarifa' => is_string($_POST['opcionTarifa'] ?? null) ? $_POST['opcionTarifa'] : '',
                    'precioManual' => is_string($_POST['precioManual'] ?? null) ? trim($_POST['precioManual']) : '',
                ];
                $fechas = gestaloFechasUtcModificacion($datos, $actual);
                gestaloValidarRangoEstancia($fechas['previstoCheckIn'], $fechas['previstoCheckOut'], 'previsto');
                gestaloValidarRangoEstancia($fechas['checkIn'], $fechas['checkOut'], 'real');
                if ($fechas['checkOut'] !== null && $fechas['checkIn'] === null) {
                    throw new InvalidArgumentException('El check-out real requiere un check-in real.');
                }
                $antes = [
                    'idAlojamiento' => $actual['idAlojamiento'], 'estado' => $actual['estado'],
                    'previstoCheckIn' => $actual['previstoCheckIn'], 'previstoCheckOut' => $actual['previstoCheckOut'],
                    'checkIn' => $actual['checkIn'], 'checkOut' => $actual['checkOut'],
                    'precioNoche' => $actual['precioNoche'], 'monedaReserva' => $actual['monedaReserva'],
                    'totalReserva' => $actual['totalReserva'], 'zonaHoraria' => $actual['zonaHoraria'],
                ];
                $planTarifas = gestaloPlanTarifasEstancia($pdo, $idEmpresa, $actual, [
                    'previstoCheckIn' => $fechas['previstoCheckIn'],
                    'previstoCheckOut' => $fechas['previstoCheckOut'],
                    'opcionTarifa' => $datos['opcionTarifa'], 'precioManual' => $datos['precioManual'],
                ]);
                $despues = [
                    'idAlojamiento' => $actual['idAlojamiento'], 'estado' => $actual['estado'],
                    'previstoCheckIn' => $fechas['previstoCheckIn'],
                    'previstoCheckOut' => $fechas['previstoCheckOut'],
                    'checkIn' => $fechas['checkIn'],
                    'checkOut' => $fechas['checkOut'],
                    'precioNoche' => $planTarifas['precioNoche'] ?? $actual['precioNoche'], 'monedaReserva' => $actual['monedaReserva'],
                    'totalReserva' => $planTarifas['total'] ?? $actual['totalReserva'], 'zonaHoraria' => $actual['zonaHoraria'],
                ];
                $detalles = [
                    ['etiqueta' => 'Estancia', 'nuevo' => (string) $idEstancia],
                    ['etiqueta' => 'Previsto check-in', 'anterior' => gestaloMostrarFechaEstancia($antes['previstoCheckIn'], $actual['zonaHoraria'], 'No definido'), 'nuevo' => gestaloMostrarFechaEstancia($despues['previstoCheckIn'], $actual['zonaHoraria'], 'No definido')],
                    ['etiqueta' => 'Previsto check-out', 'anterior' => gestaloMostrarFechaEstancia($antes['previstoCheckOut'], $actual['zonaHoraria'], 'No definido'), 'nuevo' => gestaloMostrarFechaEstancia($despues['previstoCheckOut'], $actual['zonaHoraria'], 'No definido')],
                    ['etiqueta' => 'Check-in real', 'anterior' => gestaloMostrarFechaEstancia($antes['checkIn'], $actual['zonaHoraria'], 'No definido'), 'nuevo' => gestaloMostrarFechaEstancia($despues['checkIn'], $actual['zonaHoraria'], 'No definido')],
                    ['etiqueta' => 'Check-out real', 'anterior' => gestaloMostrarFechaEstancia($antes['checkOut'], $actual['zonaHoraria'], 'No definido'), 'nuevo' => gestaloMostrarFechaEstancia($despues['checkOut'], $actual['zonaHoraria'], 'No definido')],
                ];
                if ($actual['totalReserva'] !== null) {
                    $detalles[] = ['etiqueta' => 'Total de la reserva (' . $actual['monedaReserva'] . ')',
                        'anterior' => $antes['totalReserva'], 'nuevo' => $despues['totalReserva']];
                }
                if ($planTarifas !== null && array_diff_key($planTarifas['noches'], $planTarifas['anteriores']) !== []) {
                    $detalles[] = ['etiqueta' => 'Tarifa de las noches nuevas',
                        'nuevo' => $actual['monedaReserva'] . ' ' . $planTarifas['precioNoche']];
                }
                $sinCambios = $antes === $despues;
                $antes['planTarifas'] = $planTarifas;
                return ['datos' => $datos, 'antes' => $antes, 'titulo' => 'Modificar estancia',
                    'detalles' => $detalles, 'sinCambios' => $sinCambios];
            }
            $acciones = [
                'estancias_confirmar' => ['titulo' => 'Confirmar reserva', 'estado' => 'en curso', 'datos' => []],
                'estancias_anular' => ['titulo' => 'Anular estancia', 'estado' => 'anulada', 'datos' => []],
            ];
            $configuracion = $acciones[$accion];
            $datos = ['idEstancia' => (string) $idEstancia];
            return [
                'datos' => $datos,
                'antes' => ['estado' => $actual['estado']],
                'titulo' => $configuracion['titulo'],
                'sinCambios' => $actual['estado'] === $configuracion['estado'],
                'detalles' => [
                    ['etiqueta' => 'Estancia', 'nuevo' => (string) $idEstancia],
                    ['etiqueta' => 'Alojamiento', 'nuevo' => $actual['nombreAlojamiento']],
                    ['etiqueta' => 'Huésped', 'nuevo' => trim($actual['nombres'] . ' ' . $actual['apellidos'])],
                    ...($accion === 'estancias_anular' ? [
                        ['etiqueta' => 'Check-in real', 'nuevo' => gestaloMostrarFechaEstancia($actual['checkIn'], $actual['zonaHoraria'], 'No registrado')],
                        ['etiqueta' => 'Check-out real', 'nuevo' => gestaloMostrarFechaEstancia($actual['checkOut'], $actual['zonaHoraria'], 'Aún no registrado')],
                    ] : []),
                    ['etiqueta' => 'Estado', 'anterior' => $actual['estado'], 'nuevo' => $configuracion['estado']],
                ],
            ];
        case 'plataforma_configurar':
            $idPlataforma = $entero('idPlataforma');
            if ($plataformaActual !== null && (int) ($plataformaActual['plataforma']['idPlataforma'] ?? 0) !== $idPlataforma) {
                throw new InvalidArgumentException('La plataforma consultada no coincide con la seleccionada.');
            }
            $actual = $plataformaActual ?? gestaloDatosConfiguracionPlataforma($pdo, $idEmpresa, $idPlataforma);
            gestaloExigirPlataformaConfigurable($actual['plataforma']);
            $configuracion = gestaloValidarConfiguracionPlataforma($_POST);
            $datos = ['idPlataforma' => (string) $idPlataforma];
            foreach ($configuracion as $campo => $valor) {
                $datos[$campo] = $valor ?? '';
            }
            $etiquetas = ['modalidadCobro' => 'Modalidad de cobro', 'porcentaje' => 'Porcentaje',
                'monto' => 'Monto', 'moneda' => 'Moneda', 'frecuenciaCobro' => 'Frecuencia de cobro',
                'metodoPagoCargo' => 'Método de pago del cargo', 'referenciaPagoExterna' => 'Referencia de pago externa',
                'vigenteDesde' => 'Vigente desde', 'vigenteHasta' => 'Vigente hasta', 'condiciones' => 'Condiciones'];
            $detalles = [
                ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                ['etiqueta' => 'Plataforma', 'nuevo' => $actual['plataforma']['nombrePlataforma']],
            ];
            $camposModalidad = [
                'porcentaje' => ['porcentaje', 'frecuenciaCobro', 'metodoPagoCargo', 'referenciaPagoExterna'],
                'monto_fijo' => ['monto', 'moneda', 'frecuenciaCobro', 'metodoPagoCargo', 'referenciaPagoExterna'],
                'suscripcion' => ['monto', 'moneda', 'frecuenciaCobro', 'metodoPagoCargo', 'referenciaPagoExterna', 'vigenteDesde', 'vigenteHasta'],
                'gratuito' => [],
            ];
            $camposVisibles = ['modalidadCobro', 'condiciones', ...$camposModalidad[$configuracion['modalidadCobro']]];
            foreach ($etiquetas as $campo => $etiqueta) {
                if (!in_array($campo, $camposVisibles, true)) {
                    continue;
                }
                $detalle = ['etiqueta' => $etiqueta, 'nuevo' => $configuracion[$campo] ?? 'No especificado'];
                if ($actual['configuracion'] !== null) {
                    $detalle['anterior'] = $actual['configuracion'][$campo] ?? 'No especificado';
                }
                if ($campo === 'metodoPagoCargo') {
                    $metodos = gestaloMetodosPagoCargo();
                    $detalle['nuevo'] = $metodos[$detalle['nuevo']] ?? $detalle['nuevo'];
                    if (isset($detalle['anterior'])) {
                        $detalle['anterior'] = $metodos[$detalle['anterior']] ?? $detalle['anterior'];
                    }
                }
                $detalles[] = $detalle;
            }
            return ['datos' => $datos, 'antes' => $actual, 'titulo' => 'Guardar configuración de plataforma',
                'detalles' => $detalles, 'sinCambios' => $actual['configuracion'] !== null
                    && array_intersect_key($actual['configuracion'], $configuracion) === $configuracion];
        case 'plataformas_recargar':
        case 'plataformas_elegir':
            $antes = gestaloListarPlataformas($pdo, $idEmpresa);
            $idsEditables = gestaloValidarPlataformas($_POST['plataformas'] ?? [], $antes);
            $ids = gestaloCompletarSeleccionPlataformas($idsEditables, $antes);
            $anteriores = [];
            $idsAnteriores = [];
            $nuevas = [];
            foreach ($antes as $plataforma) {
                if ($plataforma['habilitado'] === 1) {
                    $anteriores[] = $plataforma['nombrePlataforma'];
                    $idsAnteriores[] = $plataforma['idPlataforma'];
                }
                if (in_array($plataforma['idPlataforma'], $ids, true)) {
                    $nuevas[] = $plataforma['nombrePlataforma'];
                }
            }
            $datos = ['plataformas' => array_map('strval', $idsEditables)];
            if ($accion === 'plataformas_recargar') {
                $filtro = $_POST['filtro_plataformas'] ?? '';
                if (!is_string($filtro) || mb_strlen($filtro, 'UTF-8') > 50) {
                    throw new InvalidArgumentException('El filtro de plataformas no es válido.');
                }
                $datos['filtro_plataformas'] = $filtro;
            }
            $seleccionAnterior = $accion === 'plataformas_recargar' ? $nuevas : $anteriores;
            $seleccionNueva = $accion === 'plataformas_recargar' ? $anteriores : $nuevas;
            return [
                'datos' => $datos,
                'antes' => $antes,
                'titulo' => $accion === 'plataformas_recargar' ? 'Cargar selección guardada' : 'Guardar plataformas',
                ...($accion === 'plataformas_recargar' ? ['pregunta' => '¿Deseas descartar los cambios sin guardar y cargar la selección guardada?'] : []),
                'sinCambios' => $idsAnteriores === $ids,
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Plataformas seleccionadas',
                        'anterior' => $seleccionAnterior ? implode(', ', $seleccionAnterior) : 'Ninguna',
                        'nuevo' => $seleccionNueva ? implode(', ', $seleccionNueva) : 'Ninguna'],
                ],
            ];
        case 'personal_restaurar':
            $id = $entero('idPersonal');
            $actual = gestaloPrepararRestauracionPersonal($pdo, $idEmpresa, $id);
            return [
                'datos' => ['idPersonal' => (string) $id], 'antes' => $actual,
                'titulo' => 'Restaurar personal', 'sinCambios' => false,
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Personal', 'nuevo' => trim($actual['nombres'] . ' ' . $actual['apellidos'])],
                    ['etiqueta' => 'Documento', 'nuevo' => $actual['tipoDocumento'] . ' ' . $actual['numeroDocumento']],
                    ['etiqueta' => 'Tareas', 'nuevo' => 'Las asignaciones actuales se conservan; no se reasignan tareas.'],
                ],
            ];
        case 'personal_eliminar':
            $id = $entero('idPersonal');
            $asignaciones = $_POST['asignaciones'] ?? [];
            if (!is_array($asignaciones)) {
                throw new InvalidArgumentException('La asignación de tareas no es válida.');
            }
            $preparacion = gestaloPrepararEliminacionPersonal($pdo, $idEmpresa, $id, $asignaciones);
            $detalles = [
                ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                ['etiqueta' => 'Personal a eliminar', 'nuevo' => trim($preparacion['personal']['nombres'] . ' ' . $preparacion['personal']['apellidos'])
                    . ' — ' . $preparacion['personal']['tipoDocumento'] . ' ' . $preparacion['personal']['numeroDocumento']],
            ];
            foreach ($preparacion['destinos'] as $destino) {
                if ($destino['habilitado'] === '0') {
                    $detalles[] = ['etiqueta' => 'Advertencia: personal inhabilitado',
                        'nuevo' => trim($destino['nombres'] . ' ' . $destino['apellidos'])
                            . ' — ' . $destino['tipoDocumento'] . ' ' . $destino['numeroDocumento']
                            . ' está INHABILITADO y se habilitará si confirmas.'];
                }
            }
            foreach ($preparacion['tareas'] as $tarea) {
                $destino = $preparacion['asignaciones'][$tarea['idTarea']];
                $nombre = $destino === '' ? 'Sin asignar' : trim($preparacion['destinos'][$destino]['nombres']
                    . ' ' . $preparacion['destinos'][$destino]['apellidos']) . ' — '
                    . $preparacion['destinos'][$destino]['tipoDocumento'] . ' ' . $preparacion['destinos'][$destino]['numeroDocumento'];
                $detalles[] = ['etiqueta' => 'Tarea: ' . $tarea['descripcion'],
                    'nuevo' => $tarea['fechaYHora'] . ' — ' . $tarea['estado'] . ' — destino: ' . $nombre];
            }
            return ['datos' => ['idPersonal' => (string) $id, 'asignaciones' => $preparacion['asignaciones']],
                'antes' => $preparacion, 'titulo' => 'Eliminar personal',
                'detalles' => $detalles, 'sinCambios' => false];
        case 'personal_habilitar':
            $id = $entero('idPersonal');
            $estado = $_POST['habilitado'] ?? null;
            if (!in_array($estado, ['0', '1'], true)) {
                throw new InvalidArgumentException('El estado indicado no es válido.');
            }
            $actual = gestaloBuscarPersonal($pdo, $idEmpresa, $id);
            if ($actual === null) {
                throw new DomainException('El personal no existe, fue eliminado o no pertenece a esta empresa.');
            }
            return [
                'datos' => ['idPersonal' => (string) $id, 'habilitado' => $estado],
                'antes' => $actual,
                'titulo' => $estado === '1' ? 'Habilitar personal' : 'Inhabilitar personal',
                'sinCambios' => $actual['habilitado'] === $estado,
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Personal', 'nuevo' => trim($actual['nombres'] . ' ' . $actual['apellidos'])],
                    ['etiqueta' => 'Documento', 'nuevo' => $actual['tipoDocumento'] . ' ' . $actual['numeroDocumento']],
                    ['etiqueta' => 'Estado', 'anterior' => $actual['habilitado'] === '1' ? 'Habilitado' : 'Inhabilitado',
                        'nuevo' => $estado === '1' ? 'Habilitado' : 'Inhabilitado'],
                ],
            ];
        case 'personal_crear':
        case 'personal_actualizar':
        case 'huesped_crear':
        case 'huesped_actualizar':
        case 'huesped_vetar':
            if (in_array($accion, ['personal_crear', 'personal_actualizar'], true)) {
                foreach (['fechaNacimiento', 'nacionalidad', 'telefono', 'correo', 'direccion'] as $campo) {
                    if (isset($_POST[$campo]) && !is_string($_POST[$campo])) {
                        throw new InvalidArgumentException('Los datos del personal no son válidos.');
                    }
                }
            }
            if ($accion === 'huesped_vetar') {
                $id = $entero('idHuesped');
                $estado = $_POST['vetado'] ?? null;
                if (!in_array($estado, ['0', '1'], true)) {
                    throw new InvalidArgumentException('La acción de vetar o permitir no es válida.');
                }
                $actual = gestaloBuscarHuesped($pdo, $idEmpresa, $id);
                if ($actual === null) {
                    throw new DomainException('El huésped no existe o no pertenece a esta empresa.');
                }
                $datos = ['idHuesped' => (string) $id, 'vetado' => $estado];
                $antes = ['vetado' => (string) $actual['vetado']];
                $despues = ['vetado' => $estado];
                $identificacion = ['Huésped' => trim($actual['nombres'] . ' ' . $actual['apellidos'])];
                $etiquetas = ['vetado' => 'Estado'];
                break;
            }
            $tipoAnterior = null;
            $nacionalidadAnterior = null;
            if (in_array($accion, ['huesped_actualizar', 'personal_actualizar'], true)) {
                $esPersonal = $accion === 'personal_actualizar';
                $id = $entero($esPersonal ? 'idPersonal' : 'idHuesped');
                $actual = $esPersonal ? gestaloBuscarDatosPersonal($pdo, $idEmpresa, $id)
                    : gestaloBuscarHuesped($pdo, $idEmpresa, $id);
                if ($actual === null) {
                    throw new DomainException($esPersonal
                        ? 'El personal no existe, fue eliminado o no pertenece a esta empresa.'
                        : 'El huésped no existe o no pertenece a esta empresa.');
                }
                $tipoAnterior = $actual['tipoDocumento'];
                $nacionalidadAnterior = $actual['nacionalidad'];
            }
            $datosHuesped = gestaloValidarDatosHuesped(
                $idEmpresa,
                $texto('nombres'),
                $texto('apellidos'),
                $texto('tipoDocumento'),
                $texto('numeroDocumento'),
                array_key_exists('fechaNacimiento', $_POST) ? (is_string($_POST['fechaNacimiento']) ? $_POST['fechaNacimiento'] : null) : null,
                array_key_exists('nacionalidad', $_POST) ? (is_string($_POST['nacionalidad']) ? $_POST['nacionalidad'] : null) : null,
                array_key_exists('telefono', $_POST) ? (is_string($_POST['telefono']) ? $_POST['telefono'] : null) : null,
                array_key_exists('correo', $_POST) ? (is_string($_POST['correo']) ? $_POST['correo'] : null) : null,
                array_key_exists('direccion', $_POST) ? (is_string($_POST['direccion']) ? $_POST['direccion'] : null) : null,
                $tipoAnterior,
                $nacionalidadAnterior,
                in_array($accion, ['personal_crear', 'personal_actualizar'], true) ? 'personal' : 'huésped'
            );
            $datos = $datosHuesped;
            $etiquetas = [
                'nombres' => 'Nombres',
                'apellidos' => 'Apellidos',
                'tipoDocumento' => 'Tipo de documento',
                'numeroDocumento' => 'Número de documento',
                'fechaNacimiento' => 'Fecha de nacimiento',
                'nacionalidad' => 'Nacionalidad',
                'telefono' => 'Teléfono',
                'correo' => 'Correo',
                'direccion' => 'Dirección',
            ];
            if (in_array($accion, ['huesped_actualizar', 'personal_actualizar'], true)) {
                $esPersonal = $accion === 'personal_actualizar';
                $datos[$esPersonal ? 'idPersonal' : 'idHuesped'] = (string) $id;
                $antes = array_intersect_key($actual, $etiquetas);
                $identificacion = [$esPersonal ? 'Personal (ID)' : 'Huésped (ID)' => (string) $id];
                $despues = $datosHuesped;
            } else {
                $antes = null;
                $despues = $datosHuesped;
            }
            break;
        case 'alojamiento_eliminar':
            if (($_POST['tipo'] ?? null) !== 'alojamiento') {
                throw new InvalidArgumentException('La solicitud debe corresponder a la eliminación de un alojamiento.');
            }
            return gestaloDatosConfirmacionEliminacion($pdo, $idEmpresa, $nombreEmpresa);
        case 'alojamiento_restaurar':
        case 'alojamiento_trasladar_eliminado':
            $id = $entero('idAlojamiento');
            $idDestino = $accion === 'alojamiento_trasladar_eliminado' ? $entero('idDestino') : null;
            $actuales = gestaloPrepararGestionAlojamientoEliminado($pdo, $idEmpresa, $id, $idDestino);
            $alojamiento = $actuales['alojamiento'];
            $detalles = [
                ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                ['etiqueta' => 'Alojamiento', 'nuevo' => $alojamiento['nombreAlojamiento']],
                ['etiqueta' => 'Inmueble de origen', 'nuevo' => $alojamiento['nombreInmueble']],
            ];
            $datos = ['idAlojamiento' => (string) $id];
            if ($idDestino !== null) {
                $datos['idDestino'] = (string) $idDestino;
                $detalles[] = ['etiqueta' => 'Inmueble destino', 'nuevo' => $actuales['destino']['nombreInmueble']];
                $detalles[] = ['etiqueta' => 'Acción', 'nuevo' => 'Trasladar el alojamiento sin restaurarlo todavía.'];
            }
            return [
                'datos' => $datos, 'antes' => $actuales, 'detalles' => $detalles,
                'titulo' => $idDestino === null ? 'Restaurar alojamiento' : 'Trasladar alojamiento eliminado',
                'sinCambios' => false,
            ];
        case 'inmueble_restaurar':
            $id = $entero('idInmueble');
            $actuales = gestaloPrepararRestauracionInmueble($pdo, $idEmpresa, $id);
            $cantidad = count(array_filter($actuales['alojamientos'], static fn(array $a): bool => (int) $a['eliminado'] === 1));
            return [
                'datos' => ['idInmueble' => (string) $id],
                'antes' => $actuales,
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Inmueble', 'nuevo' => $actuales['inmueble']['nombreInmueble']],
                    ['etiqueta' => 'Alojamientos', 'nuevo' => 'Se restaurarán ' . $cantidad
                        . ' alojamientos eliminados asociados, incluidos los eliminados individualmente.'],
                ],
                'titulo' => 'Restaurar inmueble',
                'sinCambios' => false,
            ];
        case 'inmueble_eliminar':
            return gestaloDatosConfirmacionEliminacion($pdo, $idEmpresa, $nombreEmpresa);
        case 'inmueble_crear':
        case 'inmueble_actualizar':
            [$nombre, $direccion, $zona] = gestaloValidarDatosInmueble(
                $idEmpresa, $texto('nombreInmueble'), $texto('direccionInmueble'), $texto('zonaHoraria')
            );
            $entrada = gestaloValidarHoraInmueble($texto('horaEntrada'), 'entrada');
            $salida = gestaloValidarHoraInmueble($texto('horaSalida'), 'salida');
            $datos = ['nombreInmueble' => $nombre, 'direccionInmueble' => $direccion, 'zonaHoraria' => $zona,
                'horaEntrada' => $entrada, 'horaSalida' => $salida];
            $etiquetas = ['nombreInmueble' => 'Nombre', 'direccionInmueble' => 'Dirección', 'zonaHoraria' => 'Zona horaria',
                'horaEntrada' => 'Hora de entrada', 'horaSalida' => 'Hora de salida'];
            if ($accion === 'inmueble_actualizar') {
                $id = $entero('idInmueble');
                if (array_key_exists('esAlojamiento', $_POST)) {
                    throw new InvalidArgumentException('El tipo del inmueble se define al crear y no se puede cambiar.');
                }
                $estadoInmueble = gestaloDatosEdicionInmueble($pdo, $idEmpresa, $id);
                $registro = $estadoInmueble['inmueble'];
                $datos['idInmueble'] = (string) $id;
                $antes = array_intersect_key($registro, $etiquetas);
                $identificacion['Inmueble (ID)'] = (string) $id;
                gestaloComprobarNombreInmueble($pdo, $idEmpresa, $nombre, $id);
                $etiquetas['esAlojamiento'] = 'Es también un alojamiento (tipo fijo)';
                $antes['esAlojamiento'] = (string) $registro['esAlojamiento'];
                if ($estadoInmueble['alojamiento'] !== null) {
                    $unico = $estadoInmueble['alojamiento'];
                    $datos['nombreAlojamiento'] = $nombre;
                    $datos['descripcionAlojamiento'] = gestaloValidarDescripcionAlojamiento($texto('descripcionAlojamiento'));
                    $datos['tipoMonedaAlojamiento'] = gestaloValidarTipoMoneda($texto('tipoMonedaAlojamiento'));
                    $datos['precioAlojamiento'] = gestaloValidarPrecio($texto('precioAlojamiento'));
                    $etiquetas += ['nombreAlojamiento' => 'Nombre del alojamiento',
                        'descripcionAlojamiento' => 'Descripción del alojamiento',
                        'tipoMonedaAlojamiento' => 'Tipo de moneda', 'precioAlojamiento' => 'Precio',
                        'disponibleAlojamiento' => 'Disponible', 'habilitadoAlojamiento' => 'Habilitado del alojamiento'];
                    $antes += ['nombreAlojamiento' => $unico['nombreAlojamiento'],
                        'descripcionAlojamiento' => $unico['descripcion'],
                        'tipoMonedaAlojamiento' => $unico['tipoMoneda'], 'precioAlojamiento' => $unico['precio'],
                        'disponibleAlojamiento' => (string) $unico['disponible'],
                        'habilitadoAlojamiento' => (string) $unico['habilitado']];
                    foreach (['disponibleAlojamiento', 'habilitadoAlojamiento'] as $campo) {
                        if ($check($campo) === '1') {
                            $datos[$campo] = '1';
                        }
                    }
                }
            } else {
                gestaloComprobarNombreInmueble($pdo, $idEmpresa, $nombre);
                if ($check('habilitado') === '1') {
                    $datos['habilitado'] = '1';
                }
                $etiquetas['habilitado'] = 'Habilitado';
                $etiquetas['esAlojamiento'] = 'Es también un alojamiento';
                if ($check('esAlojamiento') === '1') {
                    $datos['esAlojamiento'] = '1';
                    $datos['nombreAlojamiento'] = $nombre;
                    $datos['descripcionAlojamiento'] = gestaloValidarDescripcionAlojamiento($texto('descripcionAlojamiento'));
                    $datos['tipoMonedaAlojamiento'] = gestaloValidarTipoMoneda($texto('tipoMonedaAlojamiento'));
                    $datos['precioAlojamiento'] = gestaloValidarPrecio($texto('precioAlojamiento'));
                    $etiquetas += ['nombreAlojamiento' => 'Nombre del alojamiento',
                        'descripcionAlojamiento' => 'Descripción del alojamiento',
                        'tipoMonedaAlojamiento' => 'Tipo de moneda', 'precioAlojamiento' => 'Precio',
                        'disponibleAlojamiento' => 'Disponible', 'habilitadoAlojamiento' => 'Habilitado del alojamiento'];
                    foreach (['disponibleAlojamiento', 'habilitadoAlojamiento'] as $campo) {
                        if ($check($campo) === '1') {
                            $datos[$campo] = '1';
                        }
                    }
                }
            }
            $despues = array_intersect_key($datos, $etiquetas);
            if ($accion === 'inmueble_actualizar') {
                $despues['esAlojamiento'] = $antes['esAlojamiento'];
                if ($estadoInmueble['alojamiento'] !== null) {
                    $despues['disponibleAlojamiento'] = $datos['disponibleAlojamiento'] ?? '0';
                    $despues['habilitadoAlojamiento'] = $datos['habilitadoAlojamiento'] ?? '0';
                }
                $ordenados = [];
                foreach (array_keys($etiquetas) as $campo) {
                    $ordenados[$campo] = $despues[$campo];
                }
                $despues = $ordenados;
            }
            if ($accion === 'inmueble_crear') {
                $despues['habilitado'] = $datos['habilitado'] ?? '0';
                $despues['esAlojamiento'] = $datos['esAlojamiento'] ?? '0';
                if (isset($datos['esAlojamiento'])) {
                    $despues['disponibleAlojamiento'] = $datos['disponibleAlojamiento'] ?? '0';
                    $despues['habilitadoAlojamiento'] = $datos['habilitadoAlojamiento'] ?? '0';
                }
            }
            break;
        case 'alojamiento_crear':
        case 'alojamiento_actualizar':
            $idInmueble = $entero('idInmueble');
            $nombre = gestaloValidarDatosAlojamiento($idEmpresa, $idInmueble, $texto('nombreAlojamiento'));
            $inmueble = gestaloBuscarInmueble($pdo, $idEmpresa, $idInmueble);
            if ($inmueble === null || (int) $inmueble['eliminado'] !== 0) {
                throw new DomainException('El inmueble no existe, fue eliminado o no pertenece a esta empresa.');
            }
            $datos = ['nombreAlojamiento' => $nombre, 'idInmueble' => (string) $idInmueble];
            foreach (['disponible', 'habilitado'] as $campo) {
                if ($check($campo) === '1') {
                    $datos[$campo] = '1';
                }
            }
            $etiquetas = ['nombreAlojamiento' => 'Nombre', 'idInmueble' => 'Inmueble', 'disponible' => 'Disponible', 'habilitado' => 'Habilitado'];
            if ($accion === 'alojamiento_crear') {
                $datos['descripcionAlojamiento'] = gestaloValidarDescripcionAlojamiento(
                    array_key_exists('descripcionAlojamiento', $_POST) ? $texto('descripcionAlojamiento') : ''
                );
                $etiquetas['descripcionAlojamiento'] = 'Descripción del alojamiento';
                $datos['tipoMoneda'] = gestaloValidarTipoMoneda($texto('tipoMoneda'));
                $datos['precio'] = gestaloValidarPrecio($texto('precio'));
                $etiquetas += ['tipoMoneda' => 'Tipo de moneda', 'precio' => 'Precio'];
            }
            if ($accion === 'alojamiento_actualizar') {
                $id = $entero('idAlojamiento');
                $registro = gestaloBuscarDatosAlojamiento($pdo, $idEmpresa, $id);
                if ($registro === null || (int) $registro['eliminado'] !== 0) {
                    throw new DomainException('El alojamiento no existe, fue eliminado o no pertenece a esta empresa.');
                }
                $datos['idAlojamiento'] = (string) $id;
                $antes = [
                    'nombreAlojamiento' => $registro['nombreAlojamiento'],
                    'idInmueble' => (string) $registro['idInmueble'],
                    'disponible' => (string) $registro['disponible'],
                    'habilitado' => (string) $registro['habilitado'],
                    'descripcionAlojamiento' => $registro['descripcion'],
                    'tipoMoneda' => $registro['tipoMoneda'], 'precio' => $registro['precio'],
                ];
                $datos['descripcionAlojamiento'] = gestaloValidarDescripcionAlojamiento(
                    array_key_exists('descripcionAlojamiento', $_POST) ? $texto('descripcionAlojamiento') : $registro['descripcion']
                );
                $etiquetas['descripcionAlojamiento'] = 'Descripción del alojamiento';
                $datos['tipoMoneda'] = gestaloValidarTipoMoneda($texto('tipoMoneda'));
                $datos['precio'] = gestaloValidarPrecio($texto('precio'));
                $etiquetas += ['tipoMoneda' => 'Tipo de moneda', 'precio' => 'Precio'];
                $identificacion['Alojamiento (ID)'] = (string) $id;
            }
            gestaloComprobarAsignacionAlojamiento($pdo, $idEmpresa, $idInmueble,
                $accion === 'alojamiento_actualizar' ? $id : null);
            if ($accion === 'alojamiento_actualizar') {
                gestaloComprobarNombreAlojamientoUnico($registro, $nombre);
            }
            $despues = [
                'nombreAlojamiento' => $nombre, 'idInmueble' => (string) $idInmueble,
                'disponible' => $datos['disponible'] ?? '0', 'habilitado' => $datos['habilitado'] ?? '0',
            ];
            $despues['descripcionAlojamiento'] = $datos['descripcionAlojamiento'];
            $despues['tipoMoneda'] = $datos['tipoMoneda'];
            $despues['precio'] = $datos['precio'];
            break;
        case 'inmueble_habilitar':
        case 'alojamiento_habilitar':
            $esInmueble = $accion === 'inmueble_habilitar';
            $campoId = $esInmueble ? 'idInmueble' : 'idAlojamiento';
            $id = $entero($campoId);
            $estado = $_POST['habilitado'] ?? null;
            if (!in_array($estado, ['0', '1'], true)) {
                throw new InvalidArgumentException('El estado indicado no es válido.');
            }
            $registro = $esInmueble
                ? gestaloBuscarInmueble($pdo, $idEmpresa, $id)
                : gestaloBuscarDatosAlojamiento($pdo, $idEmpresa, $id);
            if ($registro === null || (int) $registro['eliminado'] !== 0) {
                throw new DomainException('El registro no existe, fue eliminado o no pertenece a esta empresa.');
            }
            $datos = [$campoId => (string) $id, 'habilitado' => $estado];
            $antes = ['habilitado' => (string) $registro['habilitado']];
            $despues = ['habilitado' => $estado];
            $etiquetas = ['habilitado' => 'Habilitado'];
            $identificacion[($esInmueble ? 'Inmueble' : 'Alojamiento') . ' (ID ' . $id . ')']
                = $registro[$esInmueble ? 'nombreInmueble' : 'nombreAlojamiento'];
            break;
        default:
            throw new InvalidArgumentException('La acción indicada no está disponible.');
    }
    $detalles = [['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa]];
    foreach ($identificacion as $etiqueta => $valor) {
        $detalles[] = ['etiqueta' => $etiqueta, 'nuevo' => $valor];
    }
    foreach ($etiquetas as $campo => $etiqueta) {
        $formatear = static function ($valor) use ($campo, $pdo, $idEmpresa): string {
            if (in_array($campo, ['habilitado', 'disponible', 'vetado', 'esAlojamiento', 'disponibleAlojamiento', 'habilitadoAlojamiento'], true)) {
                if ($campo === 'vetado') {
                    return (string) $valor === '1' ? 'Vetado' : 'Permitido';
                }
                return (string) $valor === '1' ? 'Sí' : 'No';
            }
            if ($campo === 'idInmueble') {
                $registro = gestaloBuscarInmueble($pdo, $idEmpresa, (int) $valor);
                if ($registro === null) {
                    throw new DomainException('El inmueble de la confirmación ya no está disponible.');
                }
                return $registro['nombreInmueble'] . ' (ID ' . $valor . ')';
            }
            return (string) $valor;
        };
        $detalle = ['etiqueta' => $etiqueta, 'nuevo' => $formatear($despues[$campo])];
        if ($antes !== null) {
            $detalle['anterior'] = $formatear($antes[$campo]);
        }
        $detalles[] = $detalle;
    }
    $titulos = [
        'inmueble_crear' => 'Crear inmueble', 'alojamiento_crear' => 'Crear alojamiento',
        'inmueble_actualizar' => 'Guardar datos del inmueble', 'alojamiento_actualizar' => 'Guardar datos del alojamiento',
        'inmueble_habilitar' => 'Cambiar estado del inmueble', 'alojamiento_habilitar' => 'Cambiar estado del alojamiento',
        'personal_crear' => 'Crear personal', 'personal_actualizar' => 'Guardar datos del personal',
        'huesped_crear' => 'Crear huésped', 'huesped_actualizar' => 'Guardar datos del huésped',
        'huesped_vetar' => 'Cambiar estado del huésped',
        'estancias_modificar' => 'Modificar estancia', 'estancias_confirmar' => 'Confirmar reserva',
        'estancias_cancelar' => 'Cancelar reserva', 'estancias_anular' => 'Anular estancia',
    ];
    return [
        'datos' => $datos, 'antes' => $estadoInmueble ?? $antes, 'detalles' => $detalles,
        'titulo' => $titulos[$accion], 'sinCambios' => $antes !== null && $antes === $despues,
    ];
}

function gestaloDatosConfirmacionEliminacion(PDO $pdo, int $idEmpresa, string $nombreEmpresa): array
{
    $idInmueble = filter_var($_POST['idInmueble'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $tipo = $_POST['tipo'] ?? null;
    if ($idInmueble === false || !in_array($tipo, ['inmueble', 'alojamiento'], true)) {
        throw new InvalidArgumentException('La solicitud de eliminación no es válida.');
    }
    $datos = ['tipo' => $tipo, 'idInmueble' => (string) $idInmueble];
    if ($tipo === 'alojamiento') {
        $idAlojamiento = filter_var($_POST['idAlojamiento'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($idAlojamiento === false) {
            throw new InvalidArgumentException('El alojamiento indicado no es válido.');
        }
        $antes = gestaloPrepararEliminacionAlojamiento($pdo, $idEmpresa, $idInmueble, $idAlojamiento);
        $datos['idAlojamiento'] = (string) $idAlojamiento;
        $titulo = 'Eliminar alojamiento';
        $detallesAccion = [
            ['etiqueta' => 'Alojamiento', 'nuevo' => $antes['alojamiento']['nombreAlojamiento'] . ' (ID ' . $idAlojamiento . ')'],
            ['etiqueta' => 'Acción', 'nuevo' => 'Eliminar lógicamente este alojamiento. El inmueble y los demás alojamientos se conservarán.'],
        ];
    } else {
        $modo = $_POST['modo'] ?? null;
        if (!in_array($modo, ['solo', 'todos', 'trasladar'], true)) {
            throw new InvalidArgumentException('Selecciona una opción de eliminación válida.');
        }
        $datos['modo'] = $modo;
        $idDestino = null;
        if ($modo === 'trasladar') {
            $idDestino = filter_var($_POST['idDestino'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($idDestino === false) {
                throw new InvalidArgumentException('Selecciona un inmueble destino válido.');
            }
            $datos['idDestino'] = (string) $idDestino;
        }
        $antes = gestaloPrepararEliminacionInmueble($pdo, $idEmpresa, $idInmueble, $modo, $idDestino);
        $titulo = $modo === 'trasladar' ? 'Trasladar alojamientos y eliminar inmueble' : 'Eliminar inmueble';
        $detallesAccion = [
            ['etiqueta' => 'Alojamientos afectados', 'nuevo' => (string) count($antes['alojamientos'])],
            ['etiqueta' => 'Acción', 'nuevo' => $modo === 'trasladar'
                ? 'Trasladar los alojamientos no eliminados y eliminar lógicamente el inmueble de origen.'
                : 'Eliminar lógicamente el inmueble y sus alojamientos no eliminados.'],
        ];
        if ($antes['destino'] !== null) {
            $detallesAccion[] = ['etiqueta' => 'Inmueble destino', 'nuevo' => $antes['destino']['nombreInmueble'] . ' (ID ' . $idDestino . ')'];
        }
        foreach ($antes['alojamientos'] as $alojamiento) {
            $detallesAccion[] = ['etiqueta' => 'Alojamiento', 'nuevo' => $alojamiento['nombreAlojamiento'] . ' (ID ' . $alojamiento['idAlojamiento'] . ')'];
        }
    }
    return [
        'datos' => $datos, 'antes' => $antes, 'titulo' => $titulo, 'sinCambios' => false,
        'detalles' => [
            ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
            ['etiqueta' => 'Inmueble de origen', 'nuevo' => $antes['inmueble']['nombreInmueble'] . ' (ID ' . $idInmueble . ')'],
            ...$detallesAccion,
        ],
    ];
}

function gestaloConfirmarProcesamiento(array &$estado, PDO $pdo, string $accion, int $idEmpresa, string $nombreEmpresa, ?array $plataformaActual = null): bool
{
    if ($estado['cancelada'] || $estado['error'] !== '') {
        throw new InvalidArgumentException('No se puede procesar una decisión cancelada o inválida.');
    }
    $preparada = gestaloDatosConfirmacion($pdo, $accion, $idEmpresa, $nombreEmpresa, $plataformaActual);
    if ($estado['aceptada']) {
        if ($estado['datos'] !== $preparada['datos'] || $estado['antes'] !== $preparada['antes']
            || $estado['detalles'] !== $preparada['detalles']) {
            throw new DomainException('Los datos cambiaron desde la confirmación. Revisa y solicita nuevamente la acción.');
        }
        $estado['sinCambios'] = $preparada['sinCambios'];
        return true;
    }
    if (!gestaloConfirmacionesHabilitadas($pdo, $idEmpresa)) {
        $estado['datos'] = $preparada['datos'];
        $estado['antes'] = $preparada['antes'];
        $estado['detalles'] = $preparada['detalles'];
        $estado['sinCambios'] = $preparada['sinCambios'];
        $estado['confirmacionOmitida'] = true;
        return true;
    }
    foreach ($_SESSION['gestalo_confirmaciones'] ?? [] as $token => $registro) {
        if ($registro['expira'] < time()) {
            unset($_SESSION['gestalo_confirmaciones'][$token]);
        }
    }
    if (count($_SESSION['gestalo_confirmaciones'] ?? []) >= 20) {
        throw new DomainException('Hay demasiadas confirmaciones pendientes. Cancela alguna o espera unos minutos.');
    }
    $token = bin2hex(random_bytes(32));
    $_SESSION['gestalo_confirmaciones'][$token] = [
        'accion' => $accion, 'empresa' => $idEmpresa, 'datos' => $preparada['datos'],
        'antes' => $preparada['antes'], 'detalles' => $preparada['detalles'], 'expira' => time() + 600,
    ];
    $estado['pendiente'] = $preparada + ['token' => $token, 'empresa' => $idEmpresa];
    return false;
}
