<?php
function gestaloConfirmacionPersonalAusencias(
    PDO $pdo, string $accion, int $idEmpresa, string $nombreEmpresa, ?array $plataformaActual,
    Closure $entero, Closure $texto, Closure $check
): array {
    switch ($accion) {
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
        default:
            throw new InvalidArgumentException('La acción indicada no está disponible.');
    }
}
