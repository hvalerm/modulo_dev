<?php
require_once __DIR__ . '/Confirmaciones/Reservas/confirmaciones-reservas-creacion.php';
require_once __DIR__ . '/Confirmaciones/Reservas/confirmaciones-reservas-cancelacion.php';
require_once __DIR__ . '/Confirmaciones/Reservas/confirmaciones-reservas-estancia.php';
require_once __DIR__ . '/Confirmaciones/Reservas/confirmaciones-reservas-cambios.php';
function gestaloDatosConfirmacionReservas(
    PDO $pdo, string $accion, int $idEmpresa, string $nombreEmpresa, ?array $plataformaActual,
    Closure $entero, Closure $texto, Closure $check
): array {
    switch ($accion) {
        case 'reserva_crear':
            return gestaloDatosConfirmacionReservaCreacion($pdo, $accion, $idEmpresa, $nombreEmpresa, $entero, $texto);
        case 'reservas_cancelar':
        case 'reservas_revertir_anulacion':
            return gestaloDatosConfirmacionReservaCancelacion($pdo, $accion, $idEmpresa, $nombreEmpresa, $entero, $texto);
        case 'reservas_validar_estancia':
        case 'reservas_checkout':
            return gestaloDatosConfirmacionReservaEstancia($pdo, $accion, $idEmpresa, $nombreEmpresa, $entero, $texto);
        case 'reservas_modificar':
        case 'reservas_confirmar':
        case 'reservas_anular':
            return gestaloDatosConfirmacionReservaCambios($pdo, $accion, $idEmpresa, $nombreEmpresa, $entero, $texto);
        default:
            throw new InvalidArgumentException('La acción indicada no está disponible.');
    }
}
