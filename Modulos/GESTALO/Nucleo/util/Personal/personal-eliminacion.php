<?php
function gestaloTareasPendientesPersonal(PDO $pdo, int $idEmpresa, int $idPersonal, bool $bloquear = false): array
{
    $sql = "SELECT idTarea, idEstancia, fechaYHora, titulo, descripcion, estado
            FROM vw_gestalo_personal_tarea
            WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 0 AND estado IN ('pendiente', 'en proceso')
            ORDER BY idTarea";
    if ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idEmpresa, $idPersonal]);
    $tareas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($tareas as &$tarea) {
        $tarea['idTarea'] = (string) $tarea['idTarea'];
        $tarea['idEstancia'] = (string) $tarea['idEstancia'];
    }
    return $tareas;
}

function gestaloPrepararRestauracionPersonal(PDO $pdo, int $idEmpresa, int $idPersonal, bool $bloquear = false): array
{
    throw new DomainException('El personal eliminado no se puede restaurar.');
}

function gestaloRestaurarPersonal(PDO $pdo, int $idEmpresa, int $idPersonal, array $confirmado): void
{
    throw new DomainException('El personal eliminado no se puede restaurar.');
}

function gestaloPrepararEliminacionPersonal(
    PDO $pdo, int $idEmpresa, int $idPersonal, array $asignaciones, bool $bloquear = false
): array {
    $personal = gestaloBuscarPersonal($pdo, $idEmpresa, $idPersonal, $bloquear);
    if ($personal === null) {
        throw new DomainException('El personal no existe, fue eliminado o no pertenece a esta empresa.');
    }
    $tareas = gestaloTareasPendientesPersonal($pdo, $idEmpresa, $idPersonal, $bloquear);
    $idsTareas = array_map(static fn(array $tarea): string => $tarea['idTarea'], $tareas);
    $idsEnviados = array_map('strval', array_keys($asignaciones));
    sort($idsTareas, SORT_NUMERIC);
    sort($idsEnviados, SORT_NUMERIC);
    if ($idsTareas !== $idsEnviados) {
        throw new DomainException('Las tareas cambiaron o la selección está incompleta. Solicita nuevamente la eliminación.');
    }
    $destinos = [];
    $normalizadas = [];
    foreach ($tareas as $tarea) {
        $idTarea = $tarea['idTarea'];
        $valor = $asignaciones[$idTarea];
        if (!is_string($valor)) {
            throw new InvalidArgumentException('La asignación de tareas no es válida.');
        }
        if ($valor === '') {
            $normalizadas[$idTarea] = '';
            continue;
        }
        $idDestino = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($idDestino === false || $idDestino === $idPersonal) {
            throw new InvalidArgumentException('Selecciona otro personal o Sin asignar.');
        }
        $normalizadas[$idTarea] = (string) $idDestino;
        $destinos[(string) $idDestino] = null;
    }
    ksort($destinos, SORT_NUMERIC);
    foreach ($destinos as $idDestino => $_) {
        $destino = gestaloBuscarPersonal($pdo, $idEmpresa, (int) $idDestino, $bloquear);
        if ($destino === null) {
            throw new DomainException('Un destino no existe, fue eliminado o no pertenece a esta empresa.');
        }
        $destinos[$idDestino] = $destino;
    }
    foreach ($tareas as $tarea) {
        $destino = $normalizadas[$tarea['idTarea']];
        if ($destino !== '') {
            $fecha = substr($tarea['fechaYHora'], 0, 10);
            gestaloValidarPersonalSinFalta($pdo, $idEmpresa, (int) $destino, $fecha, $fecha);
        }
    }
    return ['personal' => $personal, 'tareas' => $tareas, 'destinos' => $destinos, 'asignaciones' => $normalizadas];
}

function gestaloEliminarPersonal(PDO $pdo, int $idEmpresa, int $idPersonal, array $asignaciones, array $confirmados): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actuales = gestaloPrepararEliminacionPersonal($pdo, $idEmpresa, $idPersonal, $asignaciones, true);
        if ($actuales !== $confirmados) {
            throw new DomainException('Los datos o las tareas cambiaron desde la confirmación. Solicita nuevamente la eliminación.');
        }
        $habilitar = $pdo->prepare('UPDATE vw_gestalo_personal SET habilitado = 1 WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 0 AND habilitado = 0');
        foreach ($actuales['destinos'] as $idDestino => $destino) {
            if ($destino['habilitado'] === '0') {
                $habilitar->execute([$idEmpresa, (int) $idDestino]);
                if ($habilitar->rowCount() !== 1) {
                    throw new DomainException('No se pudo habilitar el personal de destino.');
                }
            }
        }
        $reasignar = $pdo->prepare("UPDATE vw_gestalo_personal_tarea SET idPersonal = ?
            WHERE idEmpresa = ? AND idTarea = ? AND idPersonal = ? AND eliminado = 0 AND estado IN ('pendiente', 'en proceso')");
        foreach ($actuales['asignaciones'] as $idTarea => $destino) {
            $reasignar->execute([$destino === '' ? null : (int) $destino, $idEmpresa, (int) $idTarea, $idPersonal]);
            if ($reasignar->rowCount() !== 1) {
                throw new DomainException('No se pudo reasignar una tarea. Solicita nuevamente la eliminación.');
            }
        }
        $stmt = $pdo->prepare('UPDATE vw_gestalo_personal SET eliminado = 1 WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 0');
        $stmt->execute([$idEmpresa, $idPersonal]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('No se pudo eliminar el personal seleccionado.');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

