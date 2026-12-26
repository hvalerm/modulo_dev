<?php
function gestaloConfirmacionPersonalTareas(
    PDO $pdo, string $accion, int $idEmpresa, string $nombreEmpresa, ?array $plataformaActual,
    Closure $entero, Closure $texto, Closure $check
): array {
    switch ($accion) {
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
        default:
            throw new InvalidArgumentException('La acción indicada no está disponible.');
    }
}
