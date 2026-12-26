<?php
function gestaloAdjuntarInstruccionesTareas(PDO $pdo, int $idEmpresa, array $tareas): array
{
    if ($idEmpresa < 1) {
        throw new InvalidArgumentException('La empresa de las tareas no es válida.');
    }
    $indices = [];
    foreach ($tareas as $indice => $tarea) {
        $idTarea = (int) $tarea['idTarea'];
        if ($idTarea < 1) {
            throw new InvalidArgumentException('La tarea no es válida.');
        }
        $tareas[$indice]['instrucciones'] = [];
        $indices[$idTarea][] = $indice;
    }
    foreach (array_chunk(array_keys($indices), 500) as $ids) {
        $marcadores = implode(', ', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare(
            'SELECT idInstruccion, idTarea, descripcion, estado FROM vw_gestalo_personal_tarea_instrucciones
             WHERE idEmpresa = ? AND idTarea IN (' . $marcadores . ') ORDER BY idTarea, orden'
        );
        $stmt->execute(array_merge([$idEmpresa], $ids));
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $instruccion) {
            foreach ($indices[(int) $instruccion['idTarea']] as $indice) {
                $tareas[$indice]['instrucciones'][] = $instruccion;
            }
        }
    }
    return $tareas;
}

function gestaloModuloHabilitado(PDO $pdo, int $idEmpresa): bool
{
    $stmt = $pdo->prepare(
        'SELECT nombreModulo
         FROM vw_gestalo_modulos
         WHERE idEmpresa = ? AND habilitado = 1 AND DATE(licenciaExpira) >= CURRENT_DATE'
    );
    $stmt->execute([$idEmpresa]);
    return in_array('GESTALO', $stmt->fetchAll(PDO::FETCH_COLUMN), true);
}

