<?php
require_once __DIR__ . '/consultas.php';
require_once __DIR__ . '/eliminaciones.php';
require_once __DIR__ . '/plataformas.php';
require_once __DIR__ . '/reservas.php';
require_once __DIR__ . '/inventario.php';
require_once __DIR__ . '/compras.php';
require_once __DIR__ . '/solicitudes.php';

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

function gestaloEntradaCobrosConfirmacion(PDO $pdo, int $empresa, array $reserva): array
{
    if (isset($_POST['entradaCobros'])) {
        if (!is_array($_POST['entradaCobros'])) {
            throw new InvalidArgumentException('La selección financiera de la reserva no es válida.');
        }
        return $_POST['entradaCobros'];
    }
    $checkInLocal = $_POST['checkInConfirmado'] ?? null;
    $checkOutLocal = $_POST['checkOutConfirmado'] ?? null;
    if (!is_string($checkInLocal) || !is_string($checkOutLocal)) {
        throw new InvalidArgumentException('Completa las fechas confirmadas de entrada y salida.');
    }
    $baseCobro = is_string($_POST['baseCobro'] ?? null) ? $_POST['baseCobro'] : '';
    $checkIn = gestaloParsearFechaReserva(
        $checkInLocal, 'check-in confirmado', $reserva['zonaHoraria'], $reserva['previstoCheckIn']
    );
    $checkOut = gestaloParsearFechaReserva(
        $checkOutLocal, 'check-out confirmado', $reserva['zonaHoraria'], $reserva['previstoCheckOut']
    );
    if (isset($_POST['nochesBase']) && !is_array($_POST['nochesBase'])) {
        throw new InvalidArgumentException('La selección de noches base no es válida.');
    }
    $nochesBase = $_POST['nochesBase'] ?? [];
    foreach ($nochesBase as $fecha) {
        if (!is_string($fecha)) throw new InvalidArgumentException('La selección de noches base no es válida.');
    }
    if (($_POST['accionFormulario'] ?? null) === 'actualizarNoches') {
        $fechasElegibles = $baseCobro === 'previstas'
            ? gestaloFechasNochesReserva($reserva['previstoCheckIn'], $reserva['previstoCheckOut'], $reserva['zonaHoraria'])
            : gestaloFechasNochesReserva($checkIn, $checkOut, $reserva['zonaHoraria']);
        $nochesBase = array_values(array_intersect($nochesBase, $fechasElegibles));
    }
    $cargosNuevos = $_POST['cargosNuevos'] ?? [];
    if (!is_array($cargosNuevos)) {
        throw new InvalidArgumentException('La cantidad de cargos nuevos no es válida.');
    }
    foreach ($cargosNuevos as $cargo) {
        if (!is_array($cargo)
            || !is_string($cargo['descripcion'] ?? null)
            || !is_string($cargo['importe'] ?? null)
            || (isset($cargo['noches']) && !is_array($cargo['noches']))) {
            throw new InvalidArgumentException('Completa los datos de cada cargo nuevo.');
        }
        foreach ($cargo['noches'] ?? [] as $fecha) {
            if (!is_string($fecha)) throw new InvalidArgumentException('Las noches de un cargo nuevo no son válidas.');
        }
    }
    $cargosNuevos = array_values(array_filter($cargosNuevos, static function ($cargo): bool {
        if (!is_array($cargo)) return true;
        $sinDescripcion = trim((string) ($cargo['descripcion'] ?? '')) === '';
        $sinImporte = trim((string) ($cargo['importe'] ?? '')) === '';
        $sinNoches = !is_array($cargo['noches'] ?? null) || $cargo['noches'] === [];
        return !($sinDescripcion && $sinImporte && $sinNoches);
    }));
    if (count($cargosNuevos) > 25) {
        throw new InvalidArgumentException('La cantidad de cargos nuevos no es válida.');
    }
    $entrada = [
        'baseCobro' => $baseCobro,
        'checkIn' => $checkIn,
        'checkOut' => $checkOut,
        'tarifaNochesNuevas' => is_string($_POST['tarifaNochesNuevas'] ?? null) ? $_POST['tarifaNochesNuevas'] : '',
        'precioManual' => is_string($_POST['precioManual'] ?? null) ? trim($_POST['precioManual']) : null,
        'nochesBase' => $nochesBase,
        'cargosNoches' => [],
        'cargosNuevos' => $cargosNuevos,
    ];
    $seleccionesCargos = $_POST['cargosNoches'] ?? [];
    if (!is_array($seleccionesCargos)) {
        throw new InvalidArgumentException('La selección de cargos extra no es válida.');
    }
    foreach (gestaloCargosExtraReserva($pdo, $empresa, (int) $reserva['idEstancia']) as $cargo) {
        $seleccion = $seleccionesCargos[(string) $cargo['id']] ?? [];
        if (!is_array($seleccion)) {
            throw new InvalidArgumentException('La selección de noches de un cargo extra no es válida.');
        }
        $entrada['cargosNoches'][(string) $cargo['id']] = $seleccion;
    }
    return $entrada;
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
    if (array_diff(array_keys($_POST), ['empresa', 'csrf', 'gestalo_token', 'gestalo_decision', 'accion'])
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
    $loteGastos = null;
    switch ($accion) {
        case 'gasto_mensual':
            return gestaloPrepararGestionGasto($pdo, $idEmpresa, (int) ($_SESSION['usuario_id'] ?? 0), $nombreEmpresa);
        case 'reserva_crear':
            $idAlojamiento = $entero('idAlojamiento');
            $actual = gestaloDatosReserva($pdo, $idEmpresa, $idAlojamiento, $_POST);
            $datos = [
                'idAlojamiento' => (string) $idAlojamiento,
                'fechaEntrada' => $texto('fechaEntrada'), 'fechaSalida' => $texto('fechaSalida'),
                'tipoHuesped' => $actual['modo'],
                'alcanceTarifa' => $actual['alcanceTarifa'],
                'precioTarifa' => $actual['alcanceTarifa'] === 'actual' ? '' : $actual['importe']['precio'],
                'controlCompleto' => '1',
            ];
            if ($actual['modo'] === 'existente') {
                $datos['idHuesped'] = (string) $actual['huesped']['idHuesped'];
                $datos['estadoVetado'] = (string) (int) $actual['huesped']['vetado'];
            } else {
                foreach ($actual['huesped'] as $campo => $valor) {
                    $datos[$campo] = $valor ?? '';
                }
            }
            $datos['acompanantes'] = [];
            foreach ($actual['acompanantes'] as $acompanante) {
                if ($acompanante['tipo'] === 'existente') {
                    $datos['acompanantes'][] = [
                        'tipo' => 'existente', 'idHuesped' => (string) $acompanante['huesped']['idHuesped'],
                        'estadoVetado' => (string) (int) $acompanante['huesped']['vetado'],
                    ];
                } else {
                    $datos['acompanantes'][] = ['tipo' => 'nuevo'] + array_map(
                        static fn($valor): string => $valor ?? '', $acompanante['huesped']
                    );
                }
            }
            $datos['cargosExtra'] = $actual['cargosExtra'];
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
            foreach ($actual['acompanantes'] as $acompanante) {
                $huesped = $acompanante['huesped'];
                $vetado = $acompanante['tipo'] === 'existente' && (int) $huesped['vetado'] === 1;
                $detalles[] = [
                    'etiqueta' => $vetado ? 'Acompañante vetado' : 'Acompañante',
                    'nuevo' => trim($huesped['nombres'] . ' ' . $huesped['apellidos'])
                        . ' — ' . $huesped['tipoDocumento'] . ' ' . $huesped['numeroDocumento'],
                    'advertencia' => $vetado,
                ];
            }
            foreach ($actual['cargosExtra'] as $cargo) {
                $detalles[] = [
                    'etiqueta' => 'Cargo extra por noche',
                    'nuevo' => $actual['alojamiento']['tipoMoneda'] . ' ' . $cargo['importe']
                        . ($cargo['descripcion'] !== '' ? ' — ' . $cargo['descripcion'] : '')
                        . ' · Noches: ' . implode(', ', $cargo['noches']),
                ];
            }
            return ['datos' => $datos, 'antes' => $actual, 'titulo' => 'Guardar reserva',
                'detalles' => $detalles, 'sinCambios' => false];
        case 'reservas_cancelar':
            $idEstancia = $entero('idEstancia');
            $actual = gestaloBuscarReserva($pdo, $idEmpresa, $idEstancia);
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
        case 'reservas_validar_estancia':
            $idEstancia = $entero('idEstancia');
            $actual = gestaloBuscarReserva($pdo, $idEmpresa, $idEstancia);
            if ($actual === null) {
                throw new DomainException('La reserva no existe o no pertenece a esta empresa.');
            }
            $antes = gestaloPrepararValidacionEstancia($pdo, $idEmpresa, $actual);
            return [
                'datos' => ['idEstancia' => (string) $idEstancia],
                'antes' => $antes, 'titulo' => 'Validar la estancia', 'sinCambios' => false,
                'confirmacionObligatoria' => true,
                'pregunta' => '¿Confirmas que la estancia se realizó en las fechas previstas y que se pagó el importe completo, incluidos los cargos?',
                'detalles' => [
                    ['etiqueta' => 'Reserva', 'nuevo' => (string) $idEstancia],
                    ['etiqueta' => 'Huésped', 'nuevo' => trim($actual['nombres'] . ' ' . $actual['apellidos'])],
                    ['etiqueta' => 'Alojamiento', 'nuevo' => $actual['nombreAlojamiento']],
                    ['etiqueta' => 'Entrada que se registrará', 'nuevo' => gestaloMostrarFechaReserva($actual['previstoCheckIn'], $actual['zonaHoraria'])],
                    ['etiqueta' => 'Salida que se registrará', 'nuevo' => gestaloMostrarFechaReserva($actual['previstoCheckOut'], $actual['zonaHoraria'])],
                    ['etiqueta' => 'Noches y cargos previstos', 'nuevo' => $actual['monedaReserva'] . ' ' . $antes['plan']['totalSeleccionado']],
                    ['etiqueta' => 'Importe declarado pagado', 'nuevo' => $actual['monedaReserva'] . ' ' . $antes['plan']['totalSeleccionado']],
                    ['etiqueta' => 'Estado', 'anterior' => $actual['estado'], 'nuevo' => 'finalizada'],
                    ['etiqueta' => 'Importante', 'nuevo' => 'Esta acción registra tu declaración de pago; no realiza un cobro automático.'],
                ],
            ];
        case 'reservas_revertir_anulacion':
            $idEstancia = $entero('idEstancia');
            $destino = $texto('estadoDestino');
            $actual = gestaloBuscarReserva($pdo, $idEmpresa, $idEstancia);
            if ($actual === null) {
                throw new DomainException('La reserva no existe o no pertenece a esta empresa.');
            }
            $antes = gestaloDatosReversionReserva($pdo, $idEmpresa, $actual, $destino);
            return [
                'datos' => ['idEstancia' => (string) $idEstancia, 'estadoDestino' => $destino],
                'antes' => $antes, 'titulo' => 'Revertir anulación', 'sinCambios' => false,
                'detalles' => [
                    ['etiqueta' => 'Reserva', 'nuevo' => (string) $idEstancia],
                    ['etiqueta' => 'Alojamiento', 'nuevo' => $actual['nombreAlojamiento']],
                    ['etiqueta' => 'Huésped', 'nuevo' => trim($actual['nombres'] . ' ' . $actual['apellidos'])],
                    ['etiqueta' => 'Check-in', 'nuevo' => gestaloMostrarFechaReserva($actual['checkIn'], $actual['zonaHoraria'])],
                    ['etiqueta' => 'Check-out', 'nuevo' => gestaloMostrarFechaReserva($actual['checkOut'], $actual['zonaHoraria'])],
                    ['etiqueta' => 'Estado', 'anterior' => 'anulada', 'nuevo' => $destino],
                ],
            ];
        case 'reservas_checkout':
            $idEstancia = $entero('idEstancia');
            $actual = gestaloBuscarReserva($pdo, $idEmpresa, $idEstancia);
            if ($actual === null || $actual['estado'] !== 'en curso') {
                throw new DomainException('Solo se puede registrar la salida de una reserva en curso.');
            }
            $local = $texto('checkOutReal');
            $salida = gestaloParsearFechaReserva($local, 'check-out', $actual['zonaHoraria'], $actual['checkOut']);
            if ($salida === null) throw new InvalidArgumentException('Indica la fecha y hora de salida.');
            $base = $texto('baseCobro');
            $cargo = is_string($_POST['cargoTardio'] ?? null) ? $_POST['cargoTardio'] : '';
            $importe = is_string($_POST['importeTardio'] ?? null) ? trim($_POST['importeTardio']) : '';
            $criterios = gestaloCriteriosCheckout($actual, $salida, $base, $cargo, $importe);
            $plan = gestaloCobrosPrepararCheckout($pdo, $idEmpresa, $actual, $criterios);
            return [
                'datos' => [
                    'idEstancia' => (string) $idEstancia, 'checkOutReal' => $local,
                    'baseCobro' => $base, 'cargoTardio' => $cargo, 'importeTardio' => $importe,
                ],
                'antes' => ['reserva' => $actual, 'criterios' => $criterios, 'plan' => $plan],
                'titulo' => 'Registrar check-out', 'sinCambios' => false,
                'detalles' => [
                    ['etiqueta' => 'Reserva', 'nuevo' => (string) $idEstancia],
                    ['etiqueta' => 'Alojamiento', 'nuevo' => $actual['nombreAlojamiento']],
                    ['etiqueta' => 'Salida prevista', 'nuevo' => gestaloMostrarFechaReserva($actual['previstoCheckOut'], $actual['zonaHoraria'])],
                    ['etiqueta' => 'Salida real', 'nuevo' => gestaloMostrarFechaReserva($salida, $actual['zonaHoraria'])],
                    ['etiqueta' => 'Período de cobro', 'nuevo' => $base === 'previstas' ? 'Hasta salida prevista' : 'Hasta salida real'],
                    ['etiqueta' => 'Cargo tardío', 'nuevo' => $actual['monedaReserva'] . ' ' . $criterios['cargoTardio']],
                    ['etiqueta' => 'Total acordado', 'nuevo' => $actual['monedaReserva'] . ' ' . $plan['totalSeleccionado']],
                    ['etiqueta' => 'Estado', 'anterior' => 'en curso', 'nuevo' => 'finalizada'],
                ],
            ];
        case 'reservas_modificar':
        case 'reservas_confirmar':
        case 'reservas_anular':
            $idEstancia = $entero('idEstancia');
            $actual = gestaloBuscarReserva($pdo, $idEmpresa, $idEstancia);
            if ($actual === null) {
                throw new DomainException('La reserva no existe o no pertenece a esta empresa.');
            }
            if ($accion === 'reservas_anular' && !gestaloReservaAnulable($actual)) {
                throw new DomainException('Solo se pueden anular reservas en curso o finalizadas.');
            }
            if ($accion === 'reservas_confirmar' && !gestaloReservaConfirmable($actual)) {
                throw new DomainException('Solo se pueden confirmar reservas pendientes con fechas previstas válidas.');
            }
            if ($accion === 'reservas_modificar') {
                $datos = [
                    'idEstancia' => (string) $idEstancia,
                    'previstoCheckIn' => $texto('previstoCheckIn'),
                    'previstoCheckOut' => $texto('previstoCheckOut'),
                    'checkIn' => $texto('checkIn'),
                    'checkOut' => $texto('checkOut'),
                    'opcionTarifa' => is_string($_POST['opcionTarifa'] ?? null) ? $_POST['opcionTarifa'] : '',
                    'precioManual' => is_string($_POST['precioManual'] ?? null) ? trim($_POST['precioManual']) : '',
                ];
                if (array_key_exists('huespedes', $_POST)) {
                    if (!is_string($_POST['huespedes'])) {
                        throw new InvalidArgumentException('La selección de huéspedes no es válida.');
                    }
                    $datos['huespedes'] = $_POST['huespedes'];
                }
                $entradaCargos = $_POST['cargosExtraNuevos'] ?? '[]';
                if (is_string($entradaCargos)) {
                    try {
                        $cargosDecodificados = json_decode($entradaCargos, false, 512, JSON_THROW_ON_ERROR);
                    } catch (JsonException $e) {
                        throw new InvalidArgumentException('La selección de cargos extra no es válida.', 0, $e);
                    }
                } elseif (is_array($entradaCargos)) {
                    $cargosDecodificados = $entradaCargos;
                } else {
                    throw new InvalidArgumentException('La selección de cargos extra no es válida.');
                }
                if (!is_array($cargosDecodificados) || !array_is_list($cargosDecodificados)) {
                    throw new InvalidArgumentException('La selección de cargos extra no es válida.');
                }
                $datos['cargosExtraNuevos'] = [];
                foreach ($cargosDecodificados as $cargo) {
                    $datos['cargosExtraNuevos'][] = $cargo instanceof stdClass ? get_object_vars($cargo) : $cargo;
                }
                $fechas = gestaloFechasUtcModificacion($datos, $actual);
                gestaloValidarRangoReserva($fechas['previstoCheckIn'], $fechas['previstoCheckOut'], 'previsto');
                gestaloValidarRangoReserva($fechas['checkIn'], $fechas['checkOut'], 'real');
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
                $planTarifas = gestaloPlanTarifasReserva($pdo, $idEmpresa, $actual, [
                    'previstoCheckIn' => $fechas['previstoCheckIn'],
                    'previstoCheckOut' => $fechas['previstoCheckOut'],
                    'opcionTarifa' => $datos['opcionTarifa'], 'precioManual' => $datos['precioManual'],
                    'cargosExtraNuevos' => $datos['cargosExtraNuevos'],
                ]);
                if ($planTarifas !== null) gestaloValidarCargoCancelacionConTotal($actual, $planTarifas['total']);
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
                    ['etiqueta' => 'Reserva', 'nuevo' => (string) $idEstancia],
                    ['etiqueta' => 'Previsto check-in', 'anterior' => gestaloMostrarFechaReserva($antes['previstoCheckIn'], $actual['zonaHoraria'], 'No definido'), 'nuevo' => gestaloMostrarFechaReserva($despues['previstoCheckIn'], $actual['zonaHoraria'], 'No definido')],
                    ['etiqueta' => 'Previsto check-out', 'anterior' => gestaloMostrarFechaReserva($antes['previstoCheckOut'], $actual['zonaHoraria'], 'No definido'), 'nuevo' => gestaloMostrarFechaReserva($despues['previstoCheckOut'], $actual['zonaHoraria'], 'No definido')],
                    ['etiqueta' => 'Check-in real', 'anterior' => gestaloMostrarFechaReserva($antes['checkIn'], $actual['zonaHoraria'], 'No definido'), 'nuevo' => gestaloMostrarFechaReserva($despues['checkIn'], $actual['zonaHoraria'], 'No definido')],
                    ['etiqueta' => 'Check-out real', 'anterior' => gestaloMostrarFechaReserva($antes['checkOut'], $actual['zonaHoraria'], 'No definido'), 'nuevo' => gestaloMostrarFechaReserva($despues['checkOut'], $actual['zonaHoraria'], 'No definido')],
                ];
                if ($actual['totalReserva'] !== null) {
                    $detalles[] = ['etiqueta' => 'Total de la reserva (' . $actual['monedaReserva'] . ')',
                        'anterior' => $antes['totalReserva'], 'nuevo' => $despues['totalReserva']];
                }
                if ($planTarifas !== null && array_diff_key($planTarifas['noches'], $planTarifas['anteriores']) !== []) {
                    $detalles[] = ['etiqueta' => 'Tarifa de las noches nuevas',
                        'nuevo' => $actual['monedaReserva'] . ' ' . $planTarifas['precioNoche']];
                }
                foreach ($planTarifas['cargosNuevos'] ?? [] as $cargo) {
                    $detalles[] = [
                        'etiqueta' => 'Cargo extra por noche agregado',
                        'nuevo' => $actual['monedaReserva'] . ' ' . $cargo['importe']
                            . ($cargo['descripcion'] !== '' ? ' — ' . $cargo['descripcion'] : '')
                            . ' · ' . implode(', ', $cargo['noches']),
                    ];
                }
                foreach ($planTarifas['cargosRetirados'] ?? [] as $cargo) {
                    $detalles[] = [
                        'etiqueta' => 'Cargo extra que se retirará de estas noches',
                        'nuevo' => $actual['monedaReserva'] . ' ' . $cargo['importe']
                            . ($cargo['descripcion'] !== null && $cargo['descripcion'] !== '' ? ' — ' . $cargo['descripcion'] : '')
                            . ' · ' . implode(', ', $cargo['nochesRetiradas']),
                        'advertencia' => true,
                    ];
                }
                $planHuespedes = isset($datos['huespedes'])
                    ? gestaloPrepararHuespedesModificacion($pdo, $idEmpresa, $actual, $datos['huespedes'])
                    : null;
                if ($planHuespedes !== null && $planHuespedes['cambio']) {
                    foreach ($planHuespedes['huespedes'] as $indice => $huesped) {
                        $detalles[] = [
                            'etiqueta' => $indice === 0 ? 'Nuevo titular' : 'Acompañante',
                            'nuevo' => trim($huesped['nombres'] . ' ' . $huesped['apellidos'])
                                . ' — ' . $huesped['tipoDocumento'] . ' ' . $huesped['numeroDocumento']
                                . ((int) $huesped['vetado'] === 1 ? ' — VETADO' : ''),
                            'advertencia' => (int) $huesped['vetado'] === 1,
                        ];
                    }
                    if ($planHuespedes['acompanantes'] === []) {
                        $detalles[] = ['etiqueta' => 'Acompañantes', 'nuevo' => 'Ninguno'];
                    }
                }
                $sinCambios = $antes === $despues
                    && !($planHuespedes['cambio'] ?? false)
                    && ($planTarifas['cargosNuevos'] ?? []) === [];
                $antes['planTarifas'] = $planTarifas;
                $antes['planHuespedes'] = $planHuespedes;
                return ['datos' => $datos, 'antes' => $antes, 'titulo' => 'Modificar reserva',
                    'detalles' => $detalles, 'sinCambios' => $sinCambios,
                    'confirmacionObligatoria' => ($planTarifas['cargosRetirados'] ?? []) !== []
                        || ($planTarifas['cargosNuevos'] ?? []) !== []];
            }
            $acciones = [
                'reservas_confirmar' => ['titulo' => 'Confirmar reserva', 'estado' => 'en curso', 'datos' => []],
                'reservas_anular' => ['titulo' => 'Anular reserva', 'estado' => 'anulada', 'datos' => []],
            ];
            $configuracion = $acciones[$accion];
            $datos = ['idEstancia' => (string) $idEstancia];
            if ($accion === 'reservas_confirmar') {
                $local = $texto('checkInConfirmado');
                $checkIn = gestaloParsearFechaReserva($local, 'check-in', $actual['zonaHoraria'], $actual['previstoCheckIn']);
                if ($checkIn === null || $checkIn >= $actual['previstoCheckOut']) {
                    throw new InvalidArgumentException('El check-in debe ser anterior a la salida prevista.');
                }
                $detalle = gestaloCobrosLeerDetalleLegado($pdo, $idEmpresa, $actual);
                $datos['checkInConfirmado'] = $local;
                return [
                    'datos' => $datos,
                    'antes' => ['reserva' => $actual, 'detalle' => $detalle, 'checkIn' => $checkIn],
                    'titulo' => 'Registrar check-in', 'sinCambios' => false,
                    'detalles' => [
                        ['etiqueta' => 'Reserva', 'nuevo' => (string) $idEstancia],
                        ['etiqueta' => 'Alojamiento', 'nuevo' => $actual['nombreAlojamiento']],
                        ['etiqueta' => 'Huésped', 'nuevo' => trim($actual['nombres'] . ' ' . $actual['apellidos'])],
                        ['etiqueta' => 'Check-in real', 'nuevo' => gestaloMostrarFechaReserva($checkIn, $actual['zonaHoraria'])],
                        ['etiqueta' => 'Salida prevista', 'nuevo' => gestaloMostrarFechaReserva($actual['previstoCheckOut'], $actual['zonaHoraria'])],
                        ['etiqueta' => 'Total reservado (' . $actual['monedaReserva'] . ')', 'nuevo' => $actual['totalReserva']],
                        ['etiqueta' => 'Estado', 'anterior' => $actual['estado'], 'nuevo' => 'en curso'],
                    ],
                ];
            }
            return [
                'datos' => $datos,
                'antes' => $accion === 'reservas_confirmar' ? [
                    'estado' => $actual['estado'],
                    'idAlojamiento' => $actual['idAlojamiento'],
                    'idHuespedTitular' => $actual['idHuespedTitular'],
                    'previstoCheckIn' => $actual['previstoCheckIn'],
                    'previstoCheckOut' => $actual['previstoCheckOut'],
                    'zonaHoraria' => $actual['zonaHoraria'],
                ] : ['estado' => $actual['estado']],
                'titulo' => $configuracion['titulo'],
                'sinCambios' => $actual['estado'] === $configuracion['estado'],
                'detalles' => [
                    ['etiqueta' => 'Reserva', 'nuevo' => (string) $idEstancia],
                    ['etiqueta' => 'Alojamiento', 'nuevo' => $actual['nombreAlojamiento']],
                    ['etiqueta' => 'Huésped', 'nuevo' => trim($actual['nombres'] . ' ' . $actual['apellidos'])],
                    ...($accion === 'reservas_confirmar' ? [
                        ['etiqueta' => 'Ingreso previsto', 'nuevo' => gestaloMostrarFechaReserva($actual['previstoCheckIn'], $actual['zonaHoraria'])],
                        ['etiqueta' => 'Salida prevista', 'nuevo' => gestaloMostrarFechaReserva($actual['previstoCheckOut'], $actual['zonaHoraria'])],
                    ] : []),
                    ...($accion === 'reservas_anular' ? [
                        ['etiqueta' => 'Check-in real', 'nuevo' => gestaloMostrarFechaReserva($actual['checkIn'], $actual['zonaHoraria'], 'No registrado')],
                        ['etiqueta' => 'Check-out real', 'nuevo' => gestaloMostrarFechaReserva($actual['checkOut'], $actual['zonaHoraria'], 'Aún no registrado')],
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
                $detalles[] = ['etiqueta' => 'Tarea: ' . ($tarea['titulo'] ?: 'Sin título') . ' — ' . $tarea['descripcion'],
                    'nuevo' => substr((string) $tarea['fechaYHora'], 0, 10)
                        . ' — ' . $tarea['estado'] . ' — destino: ' . $nombre];
            }
            return ['datos' => ['idPersonal' => (string) $id, 'asignaciones' => $preparacion['asignaciones']],
                'antes' => $preparacion, 'titulo' => 'Eliminar personal',
                'detalles' => $detalles, 'sinCambios' => false];
        case 'personal_falta_crear':
            $idPersonal = $entero('idPersonal');
            $inicio = $texto('fechaInicio');
            $fin = $texto('fechaFin');
            $motivo = $texto('motivo');
            $datos = gestaloValidarFechasFalta($inicio, $fin, $motivo);
            $asignaciones = $_POST['asignaciones'] ?? [];
            if (!is_array($asignaciones)) {
                throw new InvalidArgumentException('La asignación de tareas no es válida.');
            }
            $preparacion = gestaloPrepararFaltaPersonal($pdo, $idEmpresa, $idPersonal, $datos, $asignaciones);
            $detalles = [
                ['etiqueta' => 'Personal', 'nuevo' => trim($preparacion['personal']['nombres'] . ' ' . $preparacion['personal']['apellidos'])],
                ['etiqueta' => 'Periodo', 'nuevo' => $inicio . ' al ' . $fin],
                ['etiqueta' => 'Motivo', 'nuevo' => $motivo !== '' ? $motivo : 'Sin motivo'],
                ['etiqueta' => 'Efecto', 'nuevo' => 'No podrá recibir tareas ni nuevos turnos en estas fechas. Los turnos existentes se conservan.'],
            ];
            foreach ($preparacion['tareas'] as $tarea) {
                $idDestino = $preparacion['asignaciones'][$tarea['idTarea']];
                $destino = $idDestino === '' ? null : $preparacion['destinos'][$idDestino];
                $detalles[] = ['etiqueta' => 'Tarea: ' . ($tarea['titulo'] ?: 'Sin título') . ' — ' . $tarea['descripcion'], 'nuevo' => $destino === null
                    ? 'Sin asignar' : trim($destino['nombres'] . ' ' . $destino['apellidos'])];
            }
            $asignacionesConfirmadas = array_map(
                static fn(string $destino): string => $destino === '' ? 'sin_asignar' : $destino,
                $preparacion['asignaciones']
            );
            return ['datos' => ['idPersonal' => (string) $idPersonal] + $datos + ['asignaciones' => $asignacionesConfirmadas],
                'antes' => $preparacion, 'accion' => 'personal_falta_crear', 'titulo' => 'Registrar falta',
                'confirmacionObligatoria' => true, 'sinCambios' => false, 'detalles' => $detalles];
        case 'personal_falta_anular':
            $id = $entero('idFalta');
            $falta = gestaloBuscarFaltaPersonal($pdo, $idEmpresa, $id);
            if ($falta === null || (int) $falta['eliminado'] === 1) {
                throw new DomainException('La falta no existe o ya está anulada.');
            }
            return ['datos' => ['idFalta' => (string) $id], 'antes' => $falta,
                'accion' => 'personal_falta_anular', 'titulo' => 'Anular falta', 'sinCambios' => false,
                'detalles' => [
                    ['etiqueta' => 'Periodo', 'nuevo' => $falta['fechaInicio'] . ' al ' . $falta['fechaFin']],
                    ['etiqueta' => 'Efecto', 'nuevo' => 'Se libera la disponibilidad. Las tareas reasignadas no vuelven automáticamente.'],
                ]];
        case 'personal_tarea_crear':
            $idPersonal = $entero('idPersonal');
            $personal = gestaloBuscarPersonal($pdo, $idEmpresa, $idPersonal);
            if ($personal === null) {
                throw new DomainException('El personal seleccionado no existe, fue eliminado o no pertenece a esta empresa.');
            }
            $titulo = $_POST['titulo'] ?? null;
            $descripcion = $_POST['descripcion'] ?? null;
            $tipoDestino = $_POST['tipoDestino'] ?? null;
            $instrucciones = $_POST['instrucciones'] ?? [];
            $idDestino = $entero('idDestino');
            $fecha = $_POST['fecha'] ?? null;
            if (!is_string($titulo) || !is_string($descripcion) || !is_string($tipoDestino) || !is_string($fecha)
                || !is_array($instrucciones)) {
                throw new InvalidArgumentException('Los datos de la tarea no son válidos.');
            }
            $datos = gestaloValidarDatosCrearTareaPersonal(
                $titulo,
                $descripcion,
                $tipoDestino,
                $idDestino,
                $fecha,
                $instrucciones
            );
            gestaloValidarPersonalSinFalta($pdo, $idEmpresa, $idPersonal, $fecha, $fecha);
            if ($tipoDestino === 'reserva') {
                $destino = gestaloBuscarReserva($pdo, $idEmpresa, $idDestino);
                $nombreDestino = $destino === null ? '' : 'Reserva ' . $idDestino;
            } elseif ($tipoDestino === 'alojamiento') {
                $destino = gestaloBuscarAlojamiento($pdo, $idEmpresa, $idDestino);
                $nombreDestino = $destino === null ? '' : trim((string) ($destino['nombreAlojamiento'] ?? ''));
            } else {
                $destino = gestaloBuscarInmueble($pdo, $idEmpresa, $idDestino);
                $nombreDestino = $destino === null ? '' : trim((string) ($destino['nombreInmueble'] ?? ''));
            }
            if ($destino === null) {
                throw new DomainException('El vínculo seleccionado no existe, fue eliminado o no pertenece a esta empresa.');
            }
            return [
                'datos' => ['idPersonal' => (string) $idPersonal] + $datos,
                'antes' => null,
                'accion' => 'personal_tarea_crear',
                'titulo' => 'Asignar tarea',
                'sinCambios' => false,
                'detalles' => [
                    ['etiqueta' => 'Personal', 'nuevo' => trim($personal['nombres'] . ' ' . $personal['apellidos'])],
                    ['etiqueta' => 'Título', 'nuevo' => $datos['titulo']],
                    ...array_map(
                        static fn(int $indice, array $instruccion): array => ['etiqueta' => 'Instrucción ' . ($indice + 1), 'nuevo' => $instruccion['descripcion']],
                        array_keys($datos['instrucciones']),
                        $datos['instrucciones']
                    ),
                    ['etiqueta' => 'Descripción', 'nuevo' => $datos['descripcion']],
                    ['etiqueta' => 'Prioridad', 'nuevo' => 'Se numerará desde 1 entre las tareas de la empresa para esa fecha.'],
                    ['etiqueta' => 'Vínculo', 'nuevo' => ucfirst($datos['tipoDestino']) . ': ' . $nombreDestino],
                    ['etiqueta' => 'Fecha', 'nuevo' => $datos['fecha']],
                ],
            ];
        case 'personal_tarea_asignar':
            $idTarea = $entero('idTarea');
            $tarea = gestaloBuscarTareaPersonal($pdo, $idEmpresa, $idTarea);
            if ($tarea === null || (int) $tarea['eliminado'] === 1 || $tarea['estado'] === 'completada') {
                throw new DomainException('La tarea no existe, fue anulada o ya está completada.');
            }
            $valorPersonal = $_POST['idPersonal'] ?? '';
            $idPersonal = null;
            $nombrePersonal = 'Sin asignar';
            if (!is_string($valorPersonal)) {
                throw new InvalidArgumentException('La asignación de la tarea no es válida.');
            }
            if ($valorPersonal !== '') {
                $idPersonal = filter_var($valorPersonal, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($idPersonal === false) {
                    throw new InvalidArgumentException('El personal seleccionado no es válido.');
                }
                $personal = gestaloBuscarPersonal($pdo, $idEmpresa, (int) $idPersonal);
                if ($personal === null) {
                    throw new DomainException('El personal seleccionado no existe, fue eliminado o no pertenece a esta empresa.');
                }
                $fechaTarea = substr($tarea['fechaYHora'], 0, 10);
                gestaloValidarPersonalSinFalta($pdo, $idEmpresa, (int) $idPersonal, $fechaTarea, $fechaTarea);
                $nombrePersonal = trim($personal['nombres'] . ' ' . $personal['apellidos'])
                    . ' — ' . $personal['tipoDocumento'] . ' ' . $personal['numeroDocumento'];
            }
            $anterior = $tarea['idPersonal'] === null
                ? 'Sin asignar' : 'Personal actual identificado por la asignación';
            return [
                'datos' => ['idTarea' => (string) $idTarea, 'idPersonal' => $idPersonal === null ? '' : (string) $idPersonal],
                'antes' => $tarea,
                'accion' => 'personal_tarea_asignar',
                'titulo' => 'Asignar tarea',
                'sinCambios' => (string) ($tarea['idPersonal'] ?? '') === ($idPersonal === null ? '' : (string) $idPersonal),
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Tarea', 'nuevo' => (trim((string) ($tarea['titulo'] ?? '')) !== '' ? $tarea['titulo'] . ' — ' : '') . $tarea['descripcion']],
                    ['etiqueta' => 'Fecha', 'nuevo' => substr((string) $tarea['fechaYHora'], 0, 10)],
                    ['etiqueta' => 'Asignación', 'anterior' => $anterior, 'nuevo' => $nombrePersonal],
                ],
            ];
        case 'personal_tarea_anular':
            $idTarea = $entero('idTarea');
            $tarea = gestaloBuscarTareaPersonal($pdo, $idEmpresa, $idTarea);
            if ($tarea === null || (int) $tarea['eliminado'] === 1 || $tarea['estado'] === 'completada') {
                throw new DomainException('La tarea no existe, ya fue anulada o ya está completada.');
            }
            return [
                'datos' => ['idTarea' => (string) $idTarea],
                'antes' => $tarea,
                'accion' => 'personal_tarea_anular',
                'titulo' => 'Anular tarea',
                'sinCambios' => false,
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Tarea', 'nuevo' => (trim((string) ($tarea['titulo'] ?? '')) !== '' ? $tarea['titulo'] . ' — ' : '') . $tarea['descripcion']],
                    ['etiqueta' => 'Fecha', 'nuevo' => substr((string) $tarea['fechaYHora'], 0, 10)],
                    ['etiqueta' => 'Estado', 'nuevo' => 'Anulada; se conserva el registro y deja de aparecer como activa.'],
                ],
            ];
        case 'personal_vacaciones_crear':
            $idPersonal = $entero('idPersonal');
            $fechaInicio = $_POST['fechaInicio'] ?? null;
            $fechaFin = $_POST['fechaFin'] ?? null;
            $motivo = $_POST['motivo'] ?? null;
            if (!is_string($fechaInicio) || !is_string($fechaFin)
                || !is_string($motivo) || mb_strlen($motivo, 'UTF-8') > 500) {
                throw new InvalidArgumentException('Los datos de vacaciones no son válidos.');
            }
            gestaloValidarIntervaloVacaciones($pdo, $idEmpresa, $idPersonal, $fechaInicio, $fechaFin);
            $personal = gestaloBuscarPersonal($pdo, $idEmpresa, $idPersonal);
            if ($personal === null) {
                throw new DomainException('El personal no existe, fue eliminado o no pertenece a esta empresa.');
            }
            $datos = [
                'idPersonal' => (string) $idPersonal,
                'fechaInicio' => $fechaInicio,
                'fechaFin' => $fechaFin,
                'motivo' => $motivo,
            ];
            return [
                'datos' => $datos,
                'antes' => null,
                'accion' => 'personal_vacaciones_crear',
                'titulo' => 'Registrar vacaciones',
                'sinCambios' => false,
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Personal', 'nuevo' => trim($personal['nombres'] . ' ' . $personal['apellidos'])
                        . ' — ' . $personal['tipoDocumento'] . ' ' . $personal['numeroDocumento']],
                    ['etiqueta' => 'Periodo', 'nuevo' => $fechaInicio . ' al ' . $fechaFin],
                    ['etiqueta' => 'Motivo', 'nuevo' => $motivo !== '' ? $motivo : 'Sin motivo'],
                    ['etiqueta' => 'Estado', 'nuevo' => 'Registradas y autorizadas; no requieren aprobación posterior.'],
                ],
            ];
        case 'personal_vacaciones_revisar':
            $idVacacion = $entero('idVacacion');
            $estado = $_POST['estado'] ?? null;
            $comentario = $_POST['comentarioRevision'] ?? null;
            if (!in_array($estado, ['aprobada', 'rechazada', 'anulada'], true)
                || !is_string($comentario) || mb_strlen($comentario, 'UTF-8') > 500) {
                throw new InvalidArgumentException('La decisión de vacaciones no es válida.');
            }
            $vacacion = gestaloBuscarVacacionPersonal($pdo, $idEmpresa, $idVacacion);
            if ($vacacion === null || (int) $vacacion['eliminado'] === 1 || $vacacion['estado'] !== 'pendiente') {
                throw new DomainException('La solicitud no existe, fue anulada o ya fue revisada.');
            }
            $personal = gestaloBuscarPersonal($pdo, $idEmpresa, (int) $vacacion['idPersonal']);
            return [
                'datos' => ['idVacacion' => (string) $idVacacion, 'estado' => $estado, 'comentarioRevision' => $comentario],
                'antes' => $vacacion,
                'accion' => 'personal_vacaciones_revisar',
                'titulo' => $estado === 'aprobada' ? 'Aprobar vacaciones'
                    : ($estado === 'rechazada' ? 'Rechazar vacaciones' : 'Anular vacaciones'),
                'sinCambios' => false,
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Personal', 'nuevo' => $personal === null ? 'Personal no disponible'
                        : trim($personal['nombres'] . ' ' . $personal['apellidos'])],
                    ['etiqueta' => 'Periodo', 'nuevo' => $vacacion['fechaInicio'] . ' al ' . $vacacion['fechaFin']],
                    ['etiqueta' => 'Decisión', 'anterior' => 'Pendiente',
                        'nuevo' => ucfirst($estado)],
                    ['etiqueta' => 'Comentario', 'nuevo' => $comentario !== '' ? $comentario : 'Sin comentario'],
                ],
            ];
        case 'personal_vacaciones_anular':
            $idVacacion = $entero('idVacacion');
            $vacacion = gestaloBuscarVacacionPersonal($pdo, $idEmpresa, $idVacacion);
            if ($vacacion === null || (int) $vacacion['eliminado'] === 1
                || in_array($vacacion['estado'], ['rechazada', 'anulada', 'finalizada'], true)) {
                throw new DomainException('La solicitud no existe o ya no puede anularse.');
            }
            return [
                'datos' => ['idVacacion' => (string) $idVacacion],
                'antes' => $vacacion,
                'accion' => 'personal_vacaciones_anular',
                'titulo' => 'Anular vacaciones',
                'sinCambios' => false,
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Periodo', 'nuevo' => $vacacion['fechaInicio'] . ' al ' . $vacacion['fechaFin']],
                    ['etiqueta' => 'Estado', 'nuevo' => 'Anulada; se conserva el registro.'],
                ],
            ];
        case 'personal_turno_crear':
        case 'personal_turno_actualizar':
            $idPersonal = $entero('idPersonal');
            $idAlojamiento = $_POST['idAlojamiento'] ?? '';
            $idAlojamientoInt = null;
            if (!is_string($idAlojamiento)) {
                throw new InvalidArgumentException('El alojamiento del turno no es válido.');
            }
            if ($idAlojamiento !== '') {
                $idAlojamientoInt = filter_var($idAlojamiento, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($idAlojamientoInt === false) {
                    throw new InvalidArgumentException('El alojamiento seleccionado no es válido.');
                }
            }
            $inicio = $_POST['inicio'] ?? null;
            $fin = $_POST['fin'] ?? null;
            $descripcion = $_POST['descripcion'] ?? null;
            if (!is_string($inicio) || !is_string($fin) || !is_string($descripcion)
                || mb_strlen($descripcion, 'UTF-8') > 255) {
                throw new InvalidArgumentException('Los datos del turno no son válidos.');
            }
            $idTurnoExcluir = $accion === 'personal_turno_actualizar' ? $entero('idTurno') : null;
            gestaloValidarTurnoPersonal($pdo, $idEmpresa, $idPersonal, $idAlojamientoInt, $inicio, $fin, $idTurnoExcluir);
            $personal = gestaloBuscarPersonal($pdo, $idEmpresa, $idPersonal);
            $nombreAlojamiento = 'General';
            if ($idAlojamientoInt !== null) {
                $stmt = $pdo->prepare('SELECT nombreAlojamiento FROM vw_gestalo_alojamientos
                    WHERE idEmpresa = ? AND idAlojamiento = ? AND eliminado = 0');
                $stmt->execute([$idEmpresa, $idAlojamientoInt]);
                $nombreAlojamiento = (string) $stmt->fetchColumn();
            }
            $datos = [
                'idPersonal' => (string) $idPersonal,
                'idAlojamiento' => $idAlojamientoInt === null ? '' : (string) $idAlojamientoInt,
                'inicio' => $inicio,
                'fin' => $fin,
                'descripcion' => $descripcion,
            ];
            $antes = null;
            if ($accion === 'personal_turno_actualizar') {
                $antes = gestaloBuscarTurnoPersonal($pdo, $idEmpresa, (int) $idTurnoExcluir);
                if ($antes === null || (int) $antes['eliminado'] === 1
                    || in_array($antes['estado'], ['completado', 'anulado'], true)) {
                    throw new DomainException('El turno no existe, fue anulado o ya está completado.');
                }
                $datos['idTurno'] = (string) $idTurnoExcluir;
            }
            return [
                'datos' => $datos,
                'antes' => $antes,
                'titulo' => $accion === 'personal_turno_crear' ? 'Crear turno' : 'Actualizar turno',
                'sinCambios' => false,
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Personal', 'nuevo' => $personal === null ? 'Personal no disponible'
                        : trim($personal['nombres'] . ' ' . $personal['apellidos'])],
                    ['etiqueta' => 'Alojamiento', 'nuevo' => $nombreAlojamiento],
                    ['etiqueta' => 'Entrada', 'nuevo' => $inicio],
                    ['etiqueta' => 'Salida', 'nuevo' => $fin],
                    ['etiqueta' => 'Descripción', 'nuevo' => $descripcion !== '' ? $descripcion : 'Sin descripción'],
                ],
            ];
        case 'personal_turno_anular':
            $idTurno = $entero('idTurno');
            $turno = gestaloBuscarTurnoPersonal($pdo, $idEmpresa, $idTurno);
            if ($turno === null || (int) $turno['eliminado'] === 1
                || in_array($turno['estado'], ['completado', 'anulado'], true)) {
                throw new DomainException('El turno no existe, fue anulado o ya está completado.');
            }
            return [
                'datos' => ['idTurno' => (string) $idTurno],
                'antes' => $turno,
                'titulo' => 'Anular turno',
                'sinCambios' => false,
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Periodo', 'nuevo' => $turno['inicio'] . ' al ' . $turno['fin']],
                    ['etiqueta' => 'Estado', 'nuevo' => 'Anulado; se conserva el registro.'],
                ],
            ];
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
        case 'categoria_crear':
            $datosCategoria = gestaloValidarDatosCategoria(
                $idEmpresa,
                $texto('nombreCategoria'),
                $texto('tipoArticulo')
            );
            return [
                'datos' => $datosCategoria,
                'antes' => null,
                'titulo' => 'Crear categoría',
                'sinCambios' => false,
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Categoría', 'nuevo' => $datosCategoria['nombreCategoria']],
                    ['etiqueta' => 'Tipo de artículo', 'nuevo' => gestaloEtiquetaTipoArticulo($datosCategoria['tipoArticulo'])],
                ],
            ];
        case 'categoria_crear_sugeridas':
            $seleccionCategorias = gestaloPrepararCategoriasSugeridas(
                $pdo,
                $idEmpresa,
                $_POST['categoriasSugeridas'] ?? null
            );
            $detallesCategorias = [
                ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
            ];
            foreach ($seleccionCategorias['categorias'] as $categoria) {
                $detallesCategorias[] = [
                    'etiqueta' => 'Categoría sugerida',
                    'nuevo' => $categoria['nombreCategoria'] . ' — '
                        . gestaloEtiquetaTipoArticulo($categoria['tipoArticulo']),
                ];
            }
            return [
                'datos' => ['categoriasSugeridas' => $seleccionCategorias['claves']],
                'antes' => null,
                'titulo' => 'Crear categorías sugeridas',
                'pregunta' => 'Se crearán solo las categorías seleccionadas para esta empresa. No se crearán artículos ni existencias. ¿Deseas continuar?',
                'sinCambios' => false,
                'detalles' => $detallesCategorias,
            ];
        case 'categoria_actualizar':
            $id = $entero('idCategoria');
            $datosCategoria = gestaloValidarDatosCategoria(
                $idEmpresa,
                $texto('nombreCategoria'),
                $texto('tipoArticulo')
            );
            $actual = gestaloBuscarCategoria($pdo, $idEmpresa, $id);
            if ($actual === null) {
                throw new DomainException('La categoría no existe o no pertenece a esta empresa.');
            }
            if ($actual['tipoArticulo'] !== $datosCategoria['tipoArticulo'] && $actual['cantidadArticulos'] > 0) {
                throw new DomainException('No se puede cambiar el tipo mientras haya artículos asociados a esta categoría.');
            }
            gestaloComprobarNombreCategoria($pdo, $idEmpresa, $datosCategoria['nombreCategoria'], $id);
            return [
                'datos' => ['idCategoria' => (string) $id] + $datosCategoria,
                'antes' => $actual,
                'titulo' => 'Actualizar categoría',
                'sinCambios' => $actual['nombreCategoria'] === $datosCategoria['nombreCategoria']
                    && $actual['tipoArticulo'] === $datosCategoria['tipoArticulo'],
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Nombre', 'anterior' => $actual['nombreCategoria'], 'nuevo' => $datosCategoria['nombreCategoria']],
                    ['etiqueta' => 'Tipo de artículo', 'anterior' => gestaloEtiquetaTipoArticulo($actual['tipoArticulo']),
                        'nuevo' => gestaloEtiquetaTipoArticulo($datosCategoria['tipoArticulo'])],
                ],
            ];
        case 'categoria_habilitar':
            $id = $entero('idCategoria');
            $estado = $_POST['habilitado'] ?? null;
            if (!in_array($estado, ['0', '1'], true)) {
                throw new InvalidArgumentException('El estado de la categoría no es válido.');
            }
            $actual = gestaloBuscarCategoria($pdo, $idEmpresa, $id);
            if ($actual === null) {
                throw new DomainException('La categoría no existe o no pertenece a esta empresa.');
            }
            $detallesCategoria = [
                ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                ['etiqueta' => 'Categoría', 'nuevo' => $actual['nombreCategoria']],
                ['etiqueta' => 'Tipo de artículo', 'nuevo' => gestaloEtiquetaTipoArticulo($actual['tipoArticulo'])],
                ['etiqueta' => 'Estado', 'anterior' => $actual['habilitado'] === '1' ? 'Habilitada' : 'Inhabilitada',
                    'nuevo' => $estado === '1' ? 'Habilitada' : 'Inhabilitada'],
            ];
            if ($estado === '0' && $actual['cantidadArticulos'] > 0) {
                $detallesCategoria[] = [
                    'etiqueta' => 'Artículos asociados',
                    'nuevo' => $actual['cantidadArticulos'] . ' artículo(s); conservarán esta categoría y no se eliminarán.',
                ];
            }
            return [
                'datos' => ['idCategoria' => (string) $id, 'habilitado' => $estado],
                'antes' => $actual,
                'titulo' => $estado === '1' ? 'Habilitar categoría' : 'Inhabilitar categoría',
                'sinCambios' => $actual['habilitado'] === $estado,
                'detalles' => $detallesCategoria,
            ];
        case 'articulo_crear_sugeridos':
            $seleccionArticulos = gestaloPrepararArticulosSugeridos(
                $pdo,
                $idEmpresa,
                $_POST['articulosSugeridos'] ?? null
            );
            $detallesArticulos = [['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa]];
            foreach ($seleccionArticulos['articulos'] as $articulo) {
                $detallesArticulos[] = [
                    'etiqueta' => $articulo['nombreCategoria'],
                    'nuevo' => $articulo['nombreArticulo'],
                ];
            }
            return [
                'datos' => ['articulosSugeridos' => $seleccionArticulos['claves']],
                'antes' => $seleccionArticulos['articulos'],
                'titulo' => 'Crear artículos sugeridos',
                'pregunta' => 'Se crearán solo los artículos seleccionados, sin existencias ni requisito de vencimiento. ¿Deseas continuar?',
                'sinCambios' => false,
                'detalles' => $detallesArticulos,
            ];
        case 'articulo_crear':
            $idCategoria = $entero('idCategoria');
            $datosArticulo = gestaloValidarDatosArticulo(
                $idEmpresa,
                $idCategoria,
                $texto('nombreArticulo'),
                $texto('descripcion'),
                $check('requiereVencimiento')
            );
            $categoria = gestaloBuscarCategoria($pdo, $idEmpresa, $idCategoria);
            if ($categoria === null || $categoria['habilitado'] !== '1') {
                throw new DomainException('Selecciona una categoría habilitada de esta empresa.');
            }
            gestaloComprobarNombreArticulo($pdo, $idEmpresa, $idCategoria, $datosArticulo['nombreArticulo']);
            return [
                'datos' => $datosArticulo,
                'antes' => null,
                'titulo' => 'Crear artículo',
                'sinCambios' => false,
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Artículo', 'nuevo' => $datosArticulo['nombreArticulo']],
                    ['etiqueta' => 'Categoría', 'nuevo' => $categoria['nombreCategoria']],
                    ['etiqueta' => 'Clasificación', 'nuevo' => gestaloEtiquetaTipoArticulo($categoria['tipoArticulo'])],
                    ['etiqueta' => 'Descripción', 'nuevo' => $datosArticulo['descripcion'] !== '' ? $datosArticulo['descripcion'] : 'Sin descripción'],
                    ['etiqueta' => 'Requiere fecha de vencimiento', 'nuevo' => $datosArticulo['requiereVencimiento'] === '1' ? 'Sí' : 'No'],
                ],
            ];
        case 'articulo_actualizar':
            $idArticulo = $entero('idArticulo');
            $idCategoria = $entero('idCategoria');
            $actual = gestaloBuscarArticulo($pdo, $idEmpresa, $idArticulo);
            if ($actual === null) {
                throw new DomainException('El artículo no existe o no pertenece a esta empresa.');
            }
            $datosArticulo = gestaloValidarDatosArticulo(
                $idEmpresa,
                $idCategoria,
                $texto('nombreArticulo'),
                $texto('descripcion'),
                $check('requiereVencimiento')
            );
            $categoria = gestaloBuscarCategoria($pdo, $idEmpresa, $idCategoria);
            if ($categoria === null
                || ($categoria['habilitado'] !== '1' && (string) $idCategoria !== $actual['idCategoria'])) {
                throw new DomainException('Selecciona una categoría habilitada de esta empresa o conserva la categoría actual.');
            }
            if ((string) $idCategoria !== $actual['idCategoria'] || $datosArticulo['nombreArticulo'] !== $actual['nombreArticulo']) {
                gestaloComprobarNombreArticulo($pdo, $idEmpresa, $idCategoria, $datosArticulo['nombreArticulo'], $idArticulo);
            }
            return [
                'datos' => ['idArticulo' => (string) $idArticulo] + $datosArticulo,
                'antes' => $actual,
                'titulo' => 'Actualizar artículo',
                'sinCambios' => $actual['idCategoria'] === $datosArticulo['idCategoria']
                    && $actual['nombreArticulo'] === $datosArticulo['nombreArticulo']
                    && $actual['descripcion'] === $datosArticulo['descripcion']
                    && $actual['requiereVencimiento'] === $datosArticulo['requiereVencimiento'],
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Nombre', 'anterior' => $actual['nombreArticulo'], 'nuevo' => $datosArticulo['nombreArticulo']],
                    ['etiqueta' => 'Categoría', 'anterior' => $actual['nombreCategoria'], 'nuevo' => $categoria['nombreCategoria']],
                    ['etiqueta' => 'Clasificación', 'nuevo' => gestaloEtiquetaTipoArticulo($categoria['tipoArticulo'])],
                    ['etiqueta' => 'Descripción', 'anterior' => $actual['descripcion'] !== '' ? $actual['descripcion'] : 'Sin descripción',
                        'nuevo' => $datosArticulo['descripcion'] !== '' ? $datosArticulo['descripcion'] : 'Sin descripción'],
                    ['etiqueta' => 'Requiere fecha de vencimiento', 'anterior' => $actual['requiereVencimiento'] === '1' ? 'Sí' : 'No',
                        'nuevo' => $datosArticulo['requiereVencimiento'] === '1' ? 'Sí' : 'No'],
                ],
            ];
        case 'articulo_habilitar':
            $idArticulo = $entero('idArticulo');
            $estado = $_POST['habilitado'] ?? null;
            if (!in_array($estado, ['0', '1'], true)) {
                throw new InvalidArgumentException('El estado del artículo no es válido.');
            }
            $actual = gestaloBuscarArticulo($pdo, $idEmpresa, $idArticulo);
            if ($actual === null) {
                throw new DomainException('El artículo no existe o no pertenece a esta empresa.');
            }
            $detallesArticulo = [
                ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                ['etiqueta' => 'Artículo', 'nuevo' => $actual['nombreArticulo']],
                ['etiqueta' => 'Categoría', 'nuevo' => $actual['nombreCategoria']],
                ['etiqueta' => 'Estado', 'anterior' => $actual['habilitado'] === '1' ? 'Habilitado' : 'Inhabilitado',
                    'nuevo' => $estado === '1' ? 'Habilitado' : 'Inhabilitado'],
                ['etiqueta' => 'Efecto', 'nuevo' => 'Solo cambia el estado del artículo; los datos e historial relacionados se conservan.'],
            ];
            return [
                'datos' => ['idArticulo' => (string) $idArticulo, 'habilitado' => $estado],
                'antes' => $actual,
                'titulo' => $estado === '1' ? 'Habilitar artículo' : 'Inhabilitar artículo',
                'sinCambios' => $actual['habilitado'] === $estado,
                'detalles' => $detallesArticulo,
            ];
        case 'almacen_crear':
            $esInmueble = $check('esInmueble') === '1';
            $idInmueble = $esInmueble ? $texto('idInmueble') : '';
            if ($esInmueble && $idInmueble === '') {
                throw new InvalidArgumentException('Selecciona el inmueble que será el almacén.');
            }
            $vinculo = gestaloPrepararVinculoAlmacen($pdo, $idEmpresa, $idInmueble);
            $datosAlmacen = gestaloValidarDatosAlmacen(
                $idEmpresa,
                $vinculo !== null ? $vinculo['nombreInmueble'] : $texto('nombreAlmacen'),
                $vinculo !== null ? $vinculo['direccionInmueble'] : $texto('direccion')
            );
            $datosAlmacen['idInmueble'] = $vinculo['idInmueble'] ?? null;
            if ($esInmueble) {
                $datosAlmacen['esInmueble'] = '1';
            }
            return [
                'datos' => $datosAlmacen,
                'antes' => null,
                'titulo' => 'Crear almacén',
                'sinCambios' => false,
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Almacén', 'nuevo' => $datosAlmacen['nombreAlmacen']],
                    ['etiqueta' => 'Ubicación', 'nuevo' => $vinculo === null ? 'Almacén independiente' : 'Inmueble: ' . $vinculo['nombreInmueble']],
                    ['etiqueta' => 'Dirección', 'nuevo' => $datosAlmacen['direccion'] !== '' ? $datosAlmacen['direccion'] : 'Sin dirección registrada'],
                ],
            ];
        case 'almacen_actualizar':
            $idAlmacen = $entero('idAlmacen');
            $actual = gestaloBuscarAlmacen($pdo, $idEmpresa, $idAlmacen);
            if ($actual === null) {
                throw new DomainException('El almacén no existe o no pertenece a esta empresa.');
            }
            $vinculo = gestaloPrepararVinculoAlmacen($pdo, $idEmpresa, $texto('idInmueble'), $actual);
            gestaloValidarCambioVinculoAlmacen($pdo, $idEmpresa, $actual, $vinculo);
            $nombreAlmacen = $texto('nombreAlmacen');
            $datosAlmacen = gestaloValidarDatosAlmacen(
                $idEmpresa,
                $vinculo['nombreInmueble'] ?? $nombreAlmacen,
                $texto('direccion')
            );
            $datosAlmacen['idInmueble'] = $vinculo['idInmueble'] ?? null;
            return [
                'datos' => ['idAlmacen' => (string) $idAlmacen] + $datosAlmacen,
                'antes' => $actual,
                'titulo' => 'Actualizar almacén',
                'sinCambios' => $actual['nombreAlmacen'] === $datosAlmacen['nombreAlmacen']
                    && $actual['direccion'] === $datosAlmacen['direccion']
                    && $actual['idInmueble'] === $datosAlmacen['idInmueble'],
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Nombre', 'anterior' => $actual['nombreAlmacen'], 'nuevo' => $datosAlmacen['nombreAlmacen']],
                    ['etiqueta' => 'Ubicación', 'anterior' => $actual['idInmueble'] === null ? 'Almacén independiente' : 'Inmueble: ' . $actual['nombreAlmacen'],
                        'nuevo' => $vinculo === null ? 'Almacén independiente' : 'Inmueble: ' . $vinculo['nombreInmueble']],
                    ['etiqueta' => 'Dirección', 'anterior' => $actual['direccion'] !== '' ? $actual['direccion'] : 'Sin dirección registrada',
                        'nuevo' => $datosAlmacen['direccion'] !== '' ? $datosAlmacen['direccion'] : 'Sin dirección registrada'],
                ],
            ];
        case 'almacen_habilitar':
            $idAlmacen = $entero('idAlmacen');
            $estado = $_POST['habilitado'] ?? null;
            if (!in_array($estado, ['0', '1'], true)) {
                throw new InvalidArgumentException('El estado del almacén no es válido.');
            }
            $actual = gestaloBuscarAlmacen($pdo, $idEmpresa, $idAlmacen);
            if ($actual === null) {
                throw new DomainException('El almacén no existe o no pertenece a esta empresa.');
            }
            return [
                'datos' => ['idAlmacen' => (string) $idAlmacen, 'habilitado' => $estado],
                'antes' => $actual,
                'titulo' => $estado === '1' ? 'Habilitar almacén' : 'Inhabilitar almacén',
                'sinCambios' => $actual['habilitado'] === $estado,
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Almacén', 'nuevo' => $actual['nombreAlmacen']],
                    ['etiqueta' => 'Dirección', 'nuevo' => $actual['direccion'] !== '' ? $actual['direccion'] : 'Sin dirección registrada'],
                    ['etiqueta' => 'Estado', 'anterior' => $actual['habilitado'] === '1' ? 'Habilitado' : 'Inhabilitado',
                        'nuevo' => $estado === '1' ? 'Habilitado' : 'Inhabilitado'],
                    ['etiqueta' => 'Efecto', 'nuevo' => 'Solo cambia la disponibilidad; no elimina el almacén ni sus referencias existentes.'],
                ],
            ];
        case 'proveedor_crear':
            $datosProveedor = gestaloValidarDatosProveedor(
                $idEmpresa,
                $texto('nombreProveedor'),
                $texto('identificacionFiscal'),
                $texto('correo'),
                $texto('telefono')
            );
            return [
                'datos' => $datosProveedor,
                'antes' => null,
                'titulo' => 'Crear proveedor',
                'sinCambios' => false,
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Proveedor', 'nuevo' => $datosProveedor['nombreProveedor']],
                    ['etiqueta' => 'Identificación fiscal', 'nuevo' => $datosProveedor['identificacionFiscal'] !== '' ? $datosProveedor['identificacionFiscal'] : 'Sin dato registrado'],
                    ['etiqueta' => 'Correo', 'nuevo' => $datosProveedor['correo'] !== '' ? $datosProveedor['correo'] : 'Sin dato registrado'],
                    ['etiqueta' => 'Teléfono', 'nuevo' => $datosProveedor['telefono'] !== '' ? $datosProveedor['telefono'] : 'Sin dato registrado'],
                ],
            ];
        case 'proveedor_actualizar':
            $idProveedor = $entero('idProveedor');
            $actual = gestaloBuscarProveedor($pdo, $idEmpresa, $idProveedor);
            if ($actual === null) {
                throw new DomainException('El proveedor no existe o no pertenece a esta empresa.');
            }
            $datosProveedor = gestaloValidarDatosProveedor(
                $idEmpresa,
                $texto('nombreProveedor'),
                $texto('identificacionFiscal'),
                $texto('correo'),
                $texto('telefono')
            );
            return [
                'datos' => ['idProveedor' => (string) $idProveedor] + $datosProveedor,
                'antes' => $actual,
                'titulo' => 'Actualizar proveedor',
                'sinCambios' => $actual['nombreProveedor'] === $datosProveedor['nombreProveedor']
                    && $actual['identificacionFiscal'] === $datosProveedor['identificacionFiscal']
                    && $actual['correo'] === $datosProveedor['correo']
                    && $actual['telefono'] === $datosProveedor['telefono'],
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Nombre', 'anterior' => $actual['nombreProveedor'], 'nuevo' => $datosProveedor['nombreProveedor']],
                    ['etiqueta' => 'Identificación fiscal', 'anterior' => $actual['identificacionFiscal'] !== '' ? $actual['identificacionFiscal'] : 'Sin dato registrado',
                        'nuevo' => $datosProveedor['identificacionFiscal'] !== '' ? $datosProveedor['identificacionFiscal'] : 'Sin dato registrado'],
                    ['etiqueta' => 'Correo', 'anterior' => $actual['correo'] !== '' ? $actual['correo'] : 'Sin dato registrado',
                        'nuevo' => $datosProveedor['correo'] !== '' ? $datosProveedor['correo'] : 'Sin dato registrado'],
                    ['etiqueta' => 'Teléfono', 'anterior' => $actual['telefono'] !== '' ? $actual['telefono'] : 'Sin dato registrado',
                        'nuevo' => $datosProveedor['telefono'] !== '' ? $datosProveedor['telefono'] : 'Sin dato registrado'],
                ],
            ];
        case 'proveedor_habilitar':
            $idProveedor = $entero('idProveedor');
            $estado = $_POST['habilitado'] ?? null;
            if (!in_array($estado, ['0', '1'], true)) {
                throw new InvalidArgumentException('El estado del proveedor no es válido.');
            }
            $actual = gestaloBuscarProveedor($pdo, $idEmpresa, $idProveedor);
            if ($actual === null) {
                throw new DomainException('El proveedor no existe o no pertenece a esta empresa.');
            }
            return [
                'datos' => ['idProveedor' => (string) $idProveedor, 'habilitado' => $estado],
                'antes' => $actual,
                'titulo' => $estado === '1' ? 'Habilitar proveedor' : 'Inhabilitar proveedor',
                'sinCambios' => $actual['habilitado'] === $estado,
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Proveedor', 'nuevo' => $actual['nombreProveedor']],
                    ['etiqueta' => 'Estado', 'anterior' => $actual['habilitado'] === '1' ? 'Habilitado' : 'Inhabilitado',
                        'nuevo' => $estado === '1' ? 'Habilitado' : 'Inhabilitado'],
                    ['etiqueta' => 'Efecto', 'nuevo' => 'Solo cambia la disponibilidad; no elimina el proveedor ni las compras que lo referencian.'],
                ],
            ];
        case 'inventario_movimiento':
            return gestaloPrepararDatosMovimiento($pdo, $idEmpresa, $nombreEmpresa, $_POST);
        case 'inventario_compra':
            return gestaloPrepararDatosCompra($pdo, $idEmpresa, $nombreEmpresa, $_POST);
        case 'inventario_solicitud_resolver':
            return gestaloPrepararResolucionSolicitudInventario(
                $pdo,
                $idEmpresa,
                $nombreEmpresa,
                $_POST
            );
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
                if (array_key_exists('gastosLote', $_POST)) {
                    if (!is_string($_POST['gastosLote'])) {
                        throw new InvalidArgumentException('Los gastos pendientes no son válidos.');
                    }
                    try {
                        if (!is_array(json_decode($_POST['gastosLote'], false, 64, JSON_THROW_ON_ERROR))) {
                            throw new InvalidArgumentException('Los gastos pendientes deben formar una lista.');
                        }
                        $formularios = json_decode($_POST['gastosLote'], true, 64, JSON_THROW_ON_ERROR);
                    } catch (JsonException $e) {
                        throw new InvalidArgumentException('No se pudieron leer los gastos pendientes.', 0, $e);
                    }
                    $loteGastos = gestaloPrepararLoteGastos(
                        $pdo, $idEmpresa, (int) ($_SESSION['usuario_id'] ?? 0), $id, $nombreEmpresa, $formularios
                    );
                    foreach ($loteGastos as $gastoPreparado) {
                        if ($gastoPreparado['antes']['cargo'] !== null
                            || isset($gastoPreparado['datos']['decisionCargo'])) {
                            $mesDestino = (new DateTimeImmutable('now', new DateTimeZone($zona)))->format('Y-n');
                            if ($mesDestino !== $gastoPreparado['antes']['anio'] . '-' . $gastoPreparado['antes']['mes']) {
                                throw new DomainException('La nueva zona cambia el mes del cargo. Guarda primero la zona y vuelve a elegir qué hacer con el cargo.');
                            }
                        }
                    }
                    $datos['gastosLote'] = $_POST['gastosLote'];
                    $estadoInmueble['gastosLote'] = $loteGastos;
                }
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
                if ((array_key_exists('gastosFijos', $_POST) || array_key_exists('gastosPersonalizados', $_POST))
                    && ($_POST['gastosCompletos'] ?? null) !== '1') {
                    throw new InvalidArgumentException('No se recibieron todos los datos de gastos. Revisa la cantidad e inténtalo de nuevo.');
                }
                if (array_key_exists('gastosCompletos', $_POST)) {
                    if ($_POST['gastosCompletos'] !== '1') {
                        throw new InvalidArgumentException('Los datos de gastos no son válidos.');
                    }
                    $datos['gastosCompletos'] = '1';
                    $datos['gastosFijos'] = $_POST['gastosFijos'] ?? [];
                    $datos['gastosPersonalizados'] = $_POST['gastosPersonalizados'] ?? [];
                }
                $gastosConfirmados = gestaloGastosFijosDesdeFormulario(
                    $datos['gastosFijos'] ?? [], $datos['gastosPersonalizados'] ?? []
                );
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
    if ($accion === 'inmueble_crear') {
        $nombresGastos = ['alquiler' => 'Alquiler', 'mantenimiento' => 'Mantenimiento',
            'administracion' => 'Administración'];
        foreach ($gastosConfirmados as $gasto) {
            $detalles[] = [
                'etiqueta' => $gasto['nombre'] ?? $nombresGastos[$gasto['tipo']],
                'nuevo' => $gasto['importe'] . ' ' . $gasto['moneda'] . ' al mes; día de pago ' . $gasto['diaCobro'],
            ];
        }
    }
    if ($accion === 'inmueble_actualizar') {
        $gastosGuardados = array_filter(
            gestaloListarGastosMensuales($pdo, $idEmpresa, (int) ($_SESSION['usuario_id'] ?? 0), (int) $datos['idInmueble']),
            static fn(array $gasto): bool => (int) $gasto['configurado'] === 1
        );
        if ($gastosGuardados === []) {
            $detalles[] = ['etiqueta' => 'Gastos fijos guardados', 'nuevo' => 'No hay gastos fijos configurados.'];
        }
        foreach ($gastosGuardados as $gasto) {
            $detalles[] = [
                'etiqueta' => 'Gasto fijo guardado — ' . $gasto['nombreGasto'],
                'nuevo' => $gasto['importe'] . ' ' . $gasto['moneda'] . ' al mes; día de pago '
                    . $gasto['diaCobro'] . '; ' . ((int) $gasto['habilitado'] === 1 ? 'activo' : 'deshabilitado'),
            ];
        }
        foreach ($loteGastos ?? [] as $gastoPreparado) {
            if ($gastoPreparado['sinCambios']) continue;
            foreach (array_slice($gastoPreparado['detalles'], 2) as $detalle) {
                $detalle['etiqueta'] = 'Cambio pendiente — ' . $detalle['etiqueta'];
                $detalles[] = $detalle;
            }
        }
    }
    $titulos = [
        'inmueble_crear' => 'Crear inmueble', 'alojamiento_crear' => 'Crear alojamiento',
        'inmueble_actualizar' => 'Guardar datos del inmueble', 'alojamiento_actualizar' => 'Guardar datos del alojamiento',
        'inmueble_habilitar' => 'Cambiar estado del inmueble', 'alojamiento_habilitar' => 'Cambiar estado del alojamiento',
        'personal_crear' => 'Crear personal', 'personal_actualizar' => 'Guardar datos del personal',
        'huesped_crear' => 'Crear huésped', 'huesped_actualizar' => 'Guardar datos del huésped',
        'huesped_vetar' => 'Cambiar estado del huésped',
        'reservas_modificar' => 'Modificar reserva', 'reservas_confirmar' => 'Confirmar reserva',
        'reservas_cancelar' => 'Cancelar reserva', 'reservas_anular' => 'Anular reserva',
    ];
    return [
        'datos' => $datos, 'antes' => $estadoInmueble ?? $antes, 'detalles' => $detalles,
        'titulo' => $titulos[$accion],
        'sinCambios' => $antes !== null && $antes === $despues
            && ($loteGastos === null || !array_filter($loteGastos, static fn(array $gasto): bool => !$gasto['sinCambios'])),
        'confirmacionObligatoria' => $loteGastos !== null
            && (bool) array_filter($loteGastos, static fn(array $gasto): bool => $gasto['confirmacionObligatoria']),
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

function gestaloConfirmarProcesamiento(array &$estado, PDO $pdo, string $accion, int $idEmpresa, string $nombreEmpresa, ?array $plataformaActual = null, bool $confirmacionObligatoria = false): bool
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
    if (!$confirmacionObligatoria && empty($preparada['confirmacionObligatoria'])
        && !gestaloConfirmacionesHabilitadas($pdo, $idEmpresa)) {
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
