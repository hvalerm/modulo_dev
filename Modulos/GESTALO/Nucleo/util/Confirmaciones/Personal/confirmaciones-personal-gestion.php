<?php
function gestaloConfirmacionPersonalGestion(
    PDO $pdo, string $accion, int $idEmpresa, string $nombreEmpresa, ?array $plataformaActual,
    Closure $entero, Closure $texto, Closure $check
): array {
    switch ($accion) {
        case 'personal_restaurar':
            throw new DomainException('El personal eliminado no se puede restaurar.');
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
        default:
            throw new InvalidArgumentException('La acción indicada no está disponible.');
    }
}
