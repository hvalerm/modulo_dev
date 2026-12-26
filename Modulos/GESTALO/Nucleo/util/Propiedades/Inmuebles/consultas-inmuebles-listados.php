<?php
function gestaloListarInmuebles(
    PDO $pdo, int $idEmpresa, string $nombre = '', string $direccion = '', string $zonaHoraria = '',
    bool $incluirEliminados = false, string $estado = ''
): array
{
    if ($idEmpresa < 1
        || mb_strlen($nombre, 'UTF-8') > 100
        || mb_strlen($direccion, 'UTF-8') > 255
        || mb_strlen($zonaHoraria, 'UTF-8') > 64
        || !in_array($estado, ['', 'habilitado', 'deshabilitado', 'eliminado'], true)
        || (!$incluirEliminados && $estado === 'eliminado')) {
        throw new InvalidArgumentException('Los filtros de inmuebles no son válidos.');
    }

    $sql = 'SELECT idInmueble, nombreInmueble, direccionInmueble, zonaHoraria, habilitado, eliminado
            FROM vw_gestalo_inmuebles
            WHERE idEmpresa = ?';
    $parametros = [$idEmpresa];
    if (!$incluirEliminados || $estado === 'habilitado' || $estado === 'deshabilitado') {
        $sql .= ' AND eliminado = 0';
    } elseif ($estado === 'eliminado') {
        $sql .= ' AND eliminado = 1';
    }
    if ($estado === 'habilitado' || $estado === 'deshabilitado') {
        $sql .= ' AND habilitado = ?';
        $parametros[] = $estado === 'habilitado' ? 1 : 0;
    }
    foreach ([
        'nombreInmueble' => trim($nombre),
        'direccionInmueble' => trim($direccion),
        'zonaHoraria' => trim($zonaHoraria),
    ] as $columna => $filtro) {
        if ($filtro !== '') {
            $sql .= " AND $columna LIKE ?";
            $parametros[] = '%' . $filtro . '%';
        }
    }
    $sql .= ' ORDER BY nombreInmueble, idInmueble';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloBuscarInmueble(PDO $pdo, int $idEmpresa, int $idInmueble, bool $bloquear = false): ?array
{
    $stmt = $pdo->prepare(
        'SELECT idInmueble, idEmpresa, nombreInmueble, direccionInmueble, zonaHoraria, horaEntrada, horaSalida, habilitado, esAlojamiento, eliminado
         FROM vw_gestalo_inmuebles WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0'
        . ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '')
    );
    $stmt->execute([$idEmpresa, $idInmueble]);
    $inmueble = $stmt->fetch(PDO::FETCH_ASSOC);
    return $inmueble === false ? null : $inmueble;
}

function gestaloCambiarHabilitadoInmueble(PDO $pdo, int $idEmpresa, int $idInmueble, bool $habilitado): void
{
    if ($idEmpresa < 1 || $idInmueble < 1) {
        throw new InvalidArgumentException('El inmueble indicado no es válido.');
    }

    $stmt = $pdo->prepare(
        'UPDATE vw_gestalo_inmuebles SET habilitado = ?
         WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0 AND habilitado <> ?'
    );
    $estado = $habilitado ? 1 : 0;
    $stmt->execute([$estado, $idEmpresa, $idInmueble, $estado]);
    if ($stmt->rowCount() === 0) {
        $inmueble = gestaloBuscarInmueble($pdo, $idEmpresa, $idInmueble);
        if ($inmueble === null || (int) $inmueble['eliminado'] !== 0) {
            throw new DomainException('El inmueble no existe, fue eliminado o no pertenece a esta empresa.');
        }
    }
}

function gestaloListarInmueblesNoEliminados(PDO $pdo, int $idEmpresa, bool $soloHabilitados = false): array
{
    if ($idEmpresa < 1) {
        throw new InvalidArgumentException('La empresa indicada no es válida.');
    }

    $stmt = $pdo->prepare(
        'SELECT idInmueble, nombreInmueble, habilitado, esAlojamiento
         FROM vw_gestalo_inmuebles
         WHERE idEmpresa = ? AND eliminado = 0'
         . ($soloHabilitados ? ' AND habilitado = 1' : '')
         . ' ORDER BY nombreInmueble, idInmueble'
    );
    $stmt->execute([$idEmpresa]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

