<?php
function gestaloListarPlataformas(PDO $pdo, int $idEmpresa, bool $bloquear = false): array
{
    if ($idEmpresa < 1) {
        throw new InvalidArgumentException('La empresa indicada no es válida.');
    }
    $bloqueo = $bloquear ? ' FOR UPDATE' : '';
    $catalogoStmt = $pdo->query($bloquear
        ? 'CALL sp_gestalo_bloquear_plataformas()'
        : 'SELECT idPlataforma, nombrePlataforma FROM vw_gestalo_plataformas ORDER BY idPlataforma');
    $catalogo = $catalogoStmt->fetchAll(PDO::FETCH_ASSOC);
    $catalogoStmt->closeCursor();
    $stmt = $pdo->prepare('SELECT idPlataforma, habilitado FROM vw_gestalo_empresas_plataformas WHERE idEmpresa = ? ORDER BY idPlataforma' . $bloqueo);
    $stmt->execute([$idEmpresa]);
    $estados = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
        $estados[(int) $fila['idPlataforma']] = (int) $fila['habilitado'];
    }
    foreach ($catalogo as &$plataforma) {
        $id = (int) $plataforma['idPlataforma'];
        $plataforma['idPlataforma'] = $id;
        $plataforma['registrada'] = array_key_exists($id, $estados);
        $plataforma['habilitado'] = $estados[$id] ?? 0;
    }
    unset($plataforma);
    return $catalogo;
}

function gestaloValidarPlataformas($seleccion, array $catalogo): array
{
    if (!is_array($seleccion) || !array_is_list($seleccion)) {
        throw new InvalidArgumentException('La selección de plataformas no es válida.');
    }
    $disponibles = [];
    foreach ($catalogo as $plataforma) {
        if (!gestaloEsPlataformaDirecta($plataforma['nombrePlataforma'])) {
            $disponibles[] = $plataforma['idPlataforma'];
        }
    }
    $ids = [];
    foreach ($seleccion as $valor) {
        $id = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!is_string($valor) || $id === false || !in_array($id, $disponibles, true) || in_array($id, $ids, true)) {
            throw new InvalidArgumentException('La selección contiene una plataforma no válida.');
        }
        $ids[] = $id;
    }
    sort($ids, SORT_NUMERIC);
    return $ids;
}

function gestaloCompletarSeleccionPlataformas(array $ids, array $catalogo): array
{
    foreach ($catalogo as $plataforma) {
        if (gestaloEsPlataformaDirecta($plataforma['nombrePlataforma']) && $plataforma['habilitado'] === 1) {
            $ids[] = $plataforma['idPlataforma'];
        }
    }
    sort($ids, SORT_NUMERIC);
    return $ids;
}

function gestaloGuardarPlataformas(PDO $pdo, int $idEmpresa, array $seleccion, array $confirmadas): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actuales = gestaloListarPlataformas($pdo, $idEmpresa, true);
        if ($actuales !== $confirmadas) {
            throw new DomainException('Las plataformas cambiaron desde la confirmación. Revisa y solicita nuevamente el guardado.');
        }

        $ids = gestaloValidarPlataformas($seleccion, $actuales);
        $insertar = $pdo->prepare('INSERT INTO vw_gestalo_empresas_plataformas (idEmpresa, idPlataforma, habilitado) VALUES (?, ?, 1)');
        $actualizar = $pdo->prepare('UPDATE vw_gestalo_empresas_plataformas SET habilitado = ? WHERE idEmpresa = ? AND idPlataforma = ?');
        foreach ($actuales as $plataforma) {
            if (gestaloEsPlataformaDirecta($plataforma['nombrePlataforma'])) {
                continue;
            }
            $elegida = in_array($plataforma['idPlataforma'], $ids, true) ? 1 : 0;
            if (!$plataforma['registrada'] && $elegida) {
                $insertar->execute([$idEmpresa, $plataforma['idPlataforma']]);
            } elseif ($plataforma['registrada'] && $plataforma['habilitado'] !== $elegida) {
                $actualizar->execute([$elegida, $idEmpresa, $plataforma['idPlataforma']]);
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloPlataformasRecienSeleccionadas(array $catalogo, array $seleccion): array
{
    $ids = gestaloValidarPlataformas($seleccion, $catalogo);
    $idsRecientes = [];
    foreach ($catalogo as $plataforma) {
        $idPlataforma = (int) $plataforma['idPlataforma'];
        if ((int) $plataforma['habilitado'] !== 1
            && in_array($idPlataforma, $ids, true)
            && !gestaloEsPlataformaDirecta($plataforma['nombrePlataforma'])) {
            $idsRecientes[] = $idPlataforma;
        }
    }
    return $idsRecientes;
}

function gestaloPlataformasHabilitadas(PDO $pdo, int $idEmpresa): array
{
    $stmt = $pdo->prepare('SELECT p.idPlataforma, p.nombrePlataforma
        FROM vw_gestalo_plataformas p
        INNER JOIN vw_gestalo_empresas_plataformas ep ON ep.idPlataforma = p.idPlataforma
        WHERE ep.idEmpresa = ? AND ep.habilitado = 1 ORDER BY p.nombrePlataforma, p.idPlataforma');
    $stmt->execute([$idEmpresa]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloPlataformasConfiguracionPendiente(PDO $pdo, int $idEmpresa, array $plataformas): array
{
    $revisar = array_filter($plataformas, static fn(array $plataforma): bool =>
        !gestaloEsPlataformaDirecta($plataforma['nombrePlataforma']));
    if (!$revisar) {
        return [];
    }
    if ($idEmpresa < 1) {
        throw new InvalidArgumentException('La empresa o plataforma indicada no es válida.');
    }

    $stmt = $pdo->prepare('SELECT ep.idPlataforma, c.idConfiguracion, c.modalidadCobro, c.porcentaje,
        c.monto, c.moneda, c.frecuenciaCobro, c.metodoPagoCargo, c.referenciaPagoExterna,
        c.vigenteDesde, c.vigenteHasta, c.condiciones
        FROM vw_gestalo_empresas_plataformas ep
        INNER JOIN vw_gestalo_plataformas p ON p.idPlataforma = ep.idPlataforma
        LEFT JOIN vw_gestalo_empresas_plataformas_configuracion c
            ON c.idEmpresa = ep.idEmpresa AND c.idPlataforma = ep.idPlataforma
        WHERE ep.idEmpresa = ? AND ep.habilitado = 1');
    $stmt->execute([$idEmpresa]);
    $configuraciones = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
        $configuraciones[(int) $fila['idPlataforma']][] = $fila;
    }

    $pendientes = [];
    foreach ($revisar as $plataforma) {
        $id = (int) $plataforma['idPlataforma'];
        $filas = $configuraciones[$id] ?? [];
        if (!$filas) {
            throw new DomainException('Plataforma ' . $plataforma['nombrePlataforma'] . ': La plataforma no está habilitada para esta empresa.');
        }
        if (count($filas) > 1) {
            throw new DomainException('Plataforma ' . $plataforma['nombrePlataforma'] . ': Esta plataforma tiene varias configuraciones. Contacta al administrador antes de modificarla.');
        }
        $configuracion = $filas[0];
        if ($configuracion['idConfiguracion'] === null) {
            $pendientes[] = $id;
            continue;
        }
        foreach ($configuracion as $campo => $valor) {
            if ($valor === null) {
                $configuracion[$campo] = '';
            }
        }
        try {
            gestaloValidarConfiguracionPlataforma($configuracion);
        } catch (InvalidArgumentException $e) {
            $pendientes[] = $id;
        }
    }
    return $pendientes;
}

