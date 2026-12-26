<?php
function gestaloDatosConfirmacionReservaCancelacion(
    PDO $pdo, string $accion, int $idEmpresa, string $nombreEmpresa,
    Closure $entero, Closure $texto
): array {
    switch ($accion) {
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
        default:
            throw new InvalidArgumentException('La acción indicada no está disponible.');
    }
}
