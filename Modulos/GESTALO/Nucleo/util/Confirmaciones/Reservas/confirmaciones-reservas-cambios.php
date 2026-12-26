<?php
function gestaloDatosConfirmacionReservaCambios(
    PDO $pdo, string $accion, int $idEmpresa, string $nombreEmpresa,
    Closure $entero, Closure $texto
): array {
    switch ($accion) {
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
        default:
            throw new InvalidArgumentException('La acción indicada no está disponible.');
    }
}
