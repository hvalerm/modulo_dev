<?php
function gestaloDatosConfirmacionReservaCreacion(
    PDO $pdo, string $accion, int $idEmpresa, string $nombreEmpresa,
    Closure $entero, Closure $texto
): array {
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
        default:
            throw new InvalidArgumentException('La acción indicada no está disponible.');
    }
}
