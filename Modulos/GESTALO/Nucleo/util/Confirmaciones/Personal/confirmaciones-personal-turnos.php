<?php
function gestaloConfirmacionPersonalTurnos(
    PDO $pdo, string $accion, int $idEmpresa, string $nombreEmpresa, ?array $plataformaActual,
    Closure $entero, Closure $texto, Closure $check
): array {
    switch ($accion) {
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
        default:
            throw new InvalidArgumentException('La acción indicada no está disponible.');
    }
}
