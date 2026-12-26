<?php
require_once __DIR__ . '/confirmaciones-personal-gestion.php';
require_once __DIR__ . '/confirmaciones-personal-ausencias.php';
require_once __DIR__ . '/confirmaciones-personal-tareas.php';
require_once __DIR__ . '/confirmaciones-personal-turnos.php';
function gestaloDatosConfirmacionPersonal(
    PDO $pdo, string $accion, int $idEmpresa, string $nombreEmpresa, ?array $plataformaActual,
    Closure $entero, Closure $texto, Closure $check
): array {
    switch ($accion) {
        case 'personal_restaurar':
        case 'personal_eliminar':
        case 'personal_habilitar':
            return gestaloConfirmacionPersonalGestion($pdo, $accion, $idEmpresa, $nombreEmpresa, $plataformaActual, $entero, $texto, $check);
        case 'personal_falta_crear':
        case 'personal_falta_anular':
        case 'personal_vacaciones_crear':
        case 'personal_vacaciones_revisar':
        case 'personal_vacaciones_anular':
            return gestaloConfirmacionPersonalAusencias($pdo, $accion, $idEmpresa, $nombreEmpresa, $plataformaActual, $entero, $texto, $check);
        case 'personal_tarea_crear':
        case 'personal_tarea_asignar':
        case 'personal_tarea_anular':
            return gestaloConfirmacionPersonalTareas($pdo, $accion, $idEmpresa, $nombreEmpresa, $plataformaActual, $entero, $texto, $check);
        case 'personal_turno_crear':
        case 'personal_turno_actualizar':
        case 'personal_turno_anular':
            return gestaloConfirmacionPersonalTurnos($pdo, $accion, $idEmpresa, $nombreEmpresa, $plataformaActual, $entero, $texto, $check);
        default:
            throw new InvalidArgumentException('La acción indicada no está disponible.');
    }
}
