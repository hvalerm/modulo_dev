<?php
require_once __DIR__ . '/consultas.php';

function gestaloPrepararEliminacionInmueble(
    PDO $pdo, int $idEmpresa, int $idInmueble, string $modo, ?int $idDestino = null, bool $bloquear = false
): array {
    if ($idEmpresa < 1 || $idInmueble < 1 || !in_array($modo, ['solo', 'todos', 'trasladar'], true)
        || ($modo !== 'trasladar' && $idDestino !== null)) {
        throw new InvalidArgumentException('La opción de eliminación no es válida.');
    }
    $inmueble = gestaloBuscarInmueble($pdo, $idEmpresa, $idInmueble, $bloquear);
    if ($inmueble === null || (int) $inmueble['eliminado'] !== 0) {
        throw new DomainException('El inmueble no existe, fue eliminado o no pertenece a esta empresa.');
    }
    $destino = null;
    if ($modo === 'trasladar') {
        if ((int) $inmueble['esAlojamiento'] === 1) {
            throw new DomainException('Este inmueble se alquila completo: debe eliminarse junto con su alojamiento, sin trasladarlo.');
        }
        if ($idDestino === null || $idDestino < 1 || $idDestino === $idInmueble) {
            throw new InvalidArgumentException('Selecciona otro inmueble para trasladar los alojamientos.');
        }
        $destino = gestaloBuscarInmueble($pdo, $idEmpresa, $idDestino, $bloquear);
        if ($destino === null || (int) $destino['eliminado'] !== 0) {
            throw new DomainException('El inmueble destino no existe, fue eliminado o no pertenece a esta empresa.');
        }
        if ((int) $destino['esAlojamiento'] === 1) {
            throw new DomainException('El inmueble destino se alquila completo y no admite otros alojamientos.');
        }
    }
    $stmt = $pdo->prepare(
        'SELECT idAlojamiento, idEmpresa, idInmueble, nombreAlojamiento, disponible, habilitado, eliminado
         FROM vw_gestalo_alojamientos WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0 ORDER BY idAlojamiento'
        . ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '')
    );
    $stmt->execute([$idEmpresa, $idInmueble]);
    $alojamientos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if ($modo === 'solo' && $alojamientos) {
        throw new DomainException('El inmueble tiene alojamientos. Elige trasladarlos o eliminarlos junto con él.');
    }
    if ($modo === 'trasladar') {
        gestaloComprobarSinReservasParaTraslado($pdo, $idEmpresa, null, $idInmueble);
    }
    return ['inmueble' => $inmueble, 'alojamientos' => $alojamientos, 'destino' => $destino];
}

function gestaloPrepararEliminacionAlojamiento(
    PDO $pdo, int $idEmpresa, int $idInmueble, int $idAlojamiento, bool $bloquear = false
): array {
    if ($idEmpresa < 1 || $idInmueble < 1 || $idAlojamiento < 1) {
        throw new InvalidArgumentException('El alojamiento indicado no es válido.');
    }
    $inmueble = gestaloBuscarInmueble($pdo, $idEmpresa, $idInmueble, $bloquear);
    if ($inmueble === null || (int) $inmueble['eliminado'] !== 0) {
        throw new DomainException('El inmueble no existe, fue eliminado o no pertenece a esta empresa.');
    }
    $alojamiento = gestaloBuscarDatosAlojamiento($pdo, $idEmpresa, $idAlojamiento, $bloquear);
    if ($alojamiento === null || (int) $alojamiento['eliminado'] !== 0
        || (int) $alojamiento['idInmueble'] !== $idInmueble) {
        throw new DomainException('El alojamiento no existe, fue eliminado o no está asignado a este inmueble.');
    }
    if ((int) $inmueble['esAlojamiento'] === 1) {
        throw new DomainException('Este alojamiento representa el inmueble completo y no puede eliminarse por separado. Elimina la unidad desde el inmueble.');
    }
    return ['inmueble' => $inmueble, 'alojamiento' => $alojamiento];
}

function gestaloBloquearEmpresaParaEliminar(PDO $pdo, int $idEmpresa): void
{
    gestaloBloquearEmpresa($pdo, $idEmpresa);
}

function gestaloPrepararRestauracionInmueble(PDO $pdo, int $idEmpresa, int $idInmueble, bool $bloquear = false): array
{
    if ($idEmpresa < 1 || $idInmueble < 1) {
        throw new InvalidArgumentException('El inmueble indicado no es válido.');
    }
    $bloqueo = $bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $stmt = $pdo->prepare('SELECT idInmueble, nombreInmueble, habilitado, esAlojamiento, eliminado
        FROM vw_gestalo_inmuebles WHERE idEmpresa = ? AND idInmueble = ?' . $bloqueo);
    $stmt->execute([$idEmpresa, $idInmueble]);
    $inmueble = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($inmueble === false || (int) $inmueble['eliminado'] !== 1) {
        throw new DomainException('El inmueble no existe, no está eliminado o no pertenece a esta empresa.');
    }
    $stmt = $pdo->prepare('SELECT idAlojamiento, nombreAlojamiento, disponible, habilitado, eliminado
        FROM vw_gestalo_alojamientos WHERE idEmpresa = ? AND idInmueble = ? ORDER BY idAlojamiento' . $bloqueo);
    $stmt->execute([$idEmpresa, $idInmueble]);
    $alojamientos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if ((int) $inmueble['esAlojamiento'] === 1 && count($alojamientos) !== 1) {
        throw new DomainException('El inmueble completo debe tener un único alojamiento para restaurarse. Contacta al administrador.');
    }
    return ['inmueble' => $inmueble, 'alojamientos' => $alojamientos];
}

function gestaloRestaurarInmueble(PDO $pdo, int $idEmpresa, int $idInmueble, array $confirmados): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actuales = gestaloPrepararRestauracionInmueble($pdo, $idEmpresa, $idInmueble, true);
        if ($actuales !== $confirmados) {
            throw new DomainException('Los datos cambiaron desde la confirmación. Solicita nuevamente la restauración.');
        }
        gestaloComprobarNombreInmueble($pdo, $idEmpresa, $actuales['inmueble']['nombreInmueble'], $idInmueble);
        $stmt = $pdo->prepare('UPDATE vw_gestalo_inmuebles SET eliminado = 0
            WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 1');
        $stmt->execute([$idEmpresa, $idInmueble]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('No se pudo restaurar el inmueble seleccionado.');
        }
        $stmt = $pdo->prepare('UPDATE vw_gestalo_alojamientos SET eliminado = 0
            WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 1');
        $stmt->execute([$idEmpresa, $idInmueble]);
        $esperados = count(array_filter($actuales['alojamientos'], static fn(array $a): bool => (int) $a['eliminado'] === 1));
        if ($stmt->rowCount() !== $esperados) {
            throw new DomainException('No se pudieron restaurar todos los alojamientos asociados.');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function gestaloPrepararGestionAlojamientoEliminado(
    PDO $pdo, int $idEmpresa, int $idAlojamiento, ?int $idDestino = null, bool $bloquear = false
): array {
    if ($idEmpresa < 1 || $idAlojamiento < 1 || ($idDestino !== null && $idDestino < 1)) {
        throw new InvalidArgumentException('El alojamiento o inmueble indicado no es válido.');
    }
    $bloqueo = $bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $stmt = $pdo->prepare(
        'SELECT a.idAlojamiento, a.idInmueble, a.nombreAlojamiento, a.disponible, a.habilitado, a.eliminado,
                i.nombreInmueble, i.esAlojamiento AS inmuebleEsAlojamiento, i.eliminado AS inmuebleEliminado
         FROM vw_gestalo_alojamientos a
         INNER JOIN vw_gestalo_inmuebles i ON i.idEmpresa = a.idEmpresa AND i.idInmueble = a.idInmueble
         WHERE a.idEmpresa = ? AND a.idAlojamiento = ?' . $bloqueo
    );
    $stmt->execute([$idEmpresa, $idAlojamiento]);
    $alojamiento = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($alojamiento === false || (int) $alojamiento['eliminado'] !== 1) {
        throw new DomainException('El alojamiento no existe, no está eliminado o no pertenece a esta empresa.');
    }
    $destino = null;
    if ($idDestino === null) {
        if ((int) $alojamiento['inmuebleEliminado'] !== 0) {
            throw new DomainException('Primero restaura el inmueble o traslada el alojamiento a otro inmueble.');
        }
        if ((int) $alojamiento['inmuebleEsAlojamiento'] === 1) {
            $stmt = $pdo->prepare('SELECT idAlojamiento FROM vw_gestalo_alojamientos
                WHERE idEmpresa = ? AND idInmueble = ? ORDER BY idAlojamiento' . $bloqueo);
            $stmt->execute([$idEmpresa, (int) $alojamiento['idInmueble']]);
            if (count($stmt->fetchAll(PDO::FETCH_COLUMN)) !== 1) {
                throw new DomainException('El inmueble completo debe tener un único alojamiento para restaurarse. Contacta al administrador.');
            }
        }
    } else {
        if ((int) $alojamiento['inmuebleEliminado'] !== 1 || (int) $alojamiento['inmuebleEsAlojamiento'] === 1) {
            throw new DomainException('Este alojamiento no puede trasladarse desde su inmueble actual.');
        }
        if ($idDestino === (int) $alojamiento['idInmueble']) {
            throw new InvalidArgumentException('Selecciona otro inmueble para el traslado.');
        }
        $destino = gestaloBuscarInmueble($pdo, $idEmpresa, $idDestino, $bloquear);
        if ($destino === null || (int) $destino['esAlojamiento'] === 1) {
            throw new DomainException('El inmueble destino no existe, está eliminado o no admite alojamientos.');
        }
        gestaloComprobarSinReservasParaTraslado($pdo, $idEmpresa, $idAlojamiento);
    }
    return ['alojamiento' => $alojamiento, 'destino' => $destino];
}

function gestaloRestaurarAlojamiento(PDO $pdo, int $idEmpresa, int $idAlojamiento, array $confirmados): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actuales = gestaloPrepararGestionAlojamientoEliminado($pdo, $idEmpresa, $idAlojamiento, null, true);
        if ($actuales !== $confirmados) {
            throw new DomainException('Los datos cambiaron desde la confirmación. Solicita nuevamente la restauración.');
        }
        $stmt = $pdo->prepare('UPDATE vw_gestalo_alojamientos SET eliminado = 0
            WHERE idEmpresa = ? AND idAlojamiento = ? AND idInmueble = ? AND eliminado = 1');
        $stmt->execute([$idEmpresa, $idAlojamiento, (int) $actuales['alojamiento']['idInmueble']]);
        if ($stmt->rowCount() !== 1) throw new DomainException('No se pudo restaurar el alojamiento.');
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function gestaloTrasladarAlojamientoEliminado(
    PDO $pdo, int $idEmpresa, int $idAlojamiento, int $idDestino, array $confirmados
): array {
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actuales = gestaloPrepararGestionAlojamientoEliminado($pdo, $idEmpresa, $idAlojamiento, $idDestino, true);
        if ($actuales !== $confirmados) {
            throw new DomainException('Los datos cambiaron desde la confirmación. Solicita nuevamente el traslado.');
        }
        $stmt = $pdo->prepare('UPDATE vw_gestalo_alojamientos SET idInmueble = ?
            WHERE idEmpresa = ? AND idAlojamiento = ? AND idInmueble = ? AND eliminado = 1');
        $stmt->execute([$idDestino, $idEmpresa, $idAlojamiento, (int) $actuales['alojamiento']['idInmueble']]);
        if ($stmt->rowCount() !== 1) throw new DomainException('No se pudo trasladar el alojamiento.');
        $restauracion = gestaloPrepararGestionAlojamientoEliminado($pdo, $idEmpresa, $idAlojamiento, null, true);
        $pdo->commit();
        return $restauracion;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function gestaloTareasPendientesPersonal(PDO $pdo, int $idEmpresa, int $idPersonal, bool $bloquear = false): array
{
    $sql = "SELECT idTarea, idEstancia, fechaYHora, descripcion, estado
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
    if ($idEmpresa < 1 || $idPersonal < 1) {
        throw new InvalidArgumentException('El personal indicado no es válido.');
    }
    $sql = 'SELECT nombres, apellidos, tipoDocumento, numeroDocumento, habilitado, eliminado
            FROM vw_gestalo_personal WHERE idEmpresa = ? AND idPersonal = ?';
    if ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') $sql .= ' FOR UPDATE';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idEmpresa, $idPersonal]);
    $personal = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($personal === false || (int) $personal['eliminado'] !== 1) {
        throw new DomainException('El personal no existe, no está eliminado o no pertenece a esta empresa.');
    }
    return $personal;
}

function gestaloRestaurarPersonal(PDO $pdo, int $idEmpresa, int $idPersonal, array $confirmado): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloPrepararRestauracionPersonal($pdo, $idEmpresa, $idPersonal, true);
        if ($actual !== $confirmado) {
            throw new DomainException('El personal cambió desde la confirmación. Solicita nuevamente la restauración.');
        }
        $stmt = $pdo->prepare('UPDATE vw_gestalo_personal SET eliminado = 0
            WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 1');
        $stmt->execute([$idEmpresa, $idPersonal]);
        if ($stmt->rowCount() !== 1) throw new DomainException('No se pudo restaurar el personal.');
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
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

function gestaloEliminarInmueble(
    PDO $pdo, int $idEmpresa, int $idInmueble, string $modo, ?int $idDestino = null, ?array $confirmados = null
): void {
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresaParaEliminar($pdo, $idEmpresa);
        $actuales = gestaloPrepararEliminacionInmueble($pdo, $idEmpresa, $idInmueble, $modo, $idDestino, true);
        if ($confirmados !== null && $actuales !== $confirmados) {
            throw new DomainException('Los datos cambiaron desde la confirmación. Solicita nuevamente la eliminación.');
        }
        if ($modo === 'trasladar') {
            $stmt = $pdo->prepare(
                'UPDATE vw_gestalo_alojamientos SET idInmueble = ? WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0'
            );
            $stmt->execute([$idDestino, $idEmpresa, $idInmueble]);
        } elseif ($modo === 'todos') {
            $stmt = $pdo->prepare(
                'UPDATE vw_gestalo_alojamientos SET eliminado = 1 WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0'
            );
            $stmt->execute([$idEmpresa, $idInmueble]);
        }
        $stmt = $pdo->prepare('UPDATE vw_gestalo_inmuebles SET eliminado = 1 WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0');
        $stmt->execute([$idEmpresa, $idInmueble]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('No se pudo eliminar el inmueble seleccionado.');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloEliminarAlojamiento(
    PDO $pdo, int $idEmpresa, int $idInmueble, int $idAlojamiento, ?array $confirmados = null
): void {
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresaParaEliminar($pdo, $idEmpresa);
        $actuales = gestaloPrepararEliminacionAlojamiento($pdo, $idEmpresa, $idInmueble, $idAlojamiento, true);
        if ($confirmados !== null && $actuales !== $confirmados) {
            throw new DomainException('Los datos cambiaron desde la confirmación. Solicita nuevamente la eliminación.');
        }
        $stmt = $pdo->prepare(
            'UPDATE vw_gestalo_alojamientos SET eliminado = 1
             WHERE idEmpresa = ? AND idInmueble = ? AND idAlojamiento = ? AND eliminado = 0'
        );
        $stmt->execute([$idEmpresa, $idInmueble, $idAlojamiento]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('No se pudo eliminar el alojamiento seleccionado.');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
