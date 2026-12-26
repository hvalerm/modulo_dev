<?php
function gestaloDatosConfirmacionReservaEstancia(
    PDO $pdo, string $accion, int $idEmpresa, string $nombreEmpresa,
    Closure $entero, Closure $texto
): array {
    switch ($accion) {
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
        default:
            throw new InvalidArgumentException('La acción indicada no está disponible.');
    }
}
