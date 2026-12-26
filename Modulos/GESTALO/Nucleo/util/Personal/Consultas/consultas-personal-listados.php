<?php
function gestaloListarPersonal(
    PDO $pdo, int $idEmpresa, string $buscar = '', string $documento = '',
    bool $incluirEliminados = false, string $estado = '', bool $incluirCorreo = false
): array
{
    if ($idEmpresa < 1 || mb_strlen($buscar, 'UTF-8') > 100 || mb_strlen($documento, 'UTF-8') > 30
        || !in_array($estado, ['', 'habilitado', 'inhabilitado', 'eliminado'], true)) {
        throw new InvalidArgumentException('Los filtros de personal no son válidos.');
    }
    $sql = 'SELECT idPersonal, nombres, apellidos, tipoDocumento, numeroDocumento, habilitado, eliminado'
            . ($incluirCorreo ? ', correo' : '') . '
            FROM vw_gestalo_personal WHERE idEmpresa = ?';
    if (!$incluirEliminados || $estado === 'habilitado' || $estado === 'inhabilitado') {
        $sql .= ' AND eliminado = 0';
    } elseif ($estado === 'eliminado') {
        $sql .= ' AND eliminado = 1';
    }
    if ($estado === 'habilitado' || $estado === 'inhabilitado') {
        $sql .= ' AND habilitado = ' . ($estado === 'habilitado' ? '1' : '0');
    }
    $parametros = [$idEmpresa];
    if ($buscar !== '') {
        $sql .= ' AND (nombres LIKE ? OR apellidos LIKE ?)';
        $parametros[] = '%' . $buscar . '%';
        $parametros[] = '%' . $buscar . '%';
    }
    if ($documento !== '') {
        $sql .= ' AND numeroDocumento LIKE ?';
        $parametros[] = '%' . $documento . '%';
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY apellidos, nombres, idPersonal');
    $stmt->execute($parametros);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloListarSituacionPersonal(PDO $pdo, int $idEmpresa, string $buscar = '', string $estado = ''): array
{
    if ($idEmpresa < 1 || mb_strlen($buscar, 'UTF-8') > 100
        || !in_array($estado, ['', 'ausente', 'en_turno', 'ocupado', 'sin_asignar', 'inhabilitado'], true)) {
        throw new InvalidArgumentException('Los filtros de situación del personal no son válidos.');
    }
    $hoy = gmdate('Y-m-d');
    $sql = 'SELECT p.idPersonal, p.nombres, p.apellidos, p.tipoDocumento, p.numeroDocumento,
                   p.habilitado,
                   COUNT(DISTINCT t.idTarea) AS tareasActivas,
                   EXISTS (SELECT 1 FROM vw_gestalo_personal_faltas f
                     WHERE f.idEmpresa = p.idEmpresa AND f.idPersonal = p.idPersonal AND f.eliminado = 0
                       AND f.fechaInicio <= ? AND f.fechaFin >= ?) AS faltaVigente,
                   COUNT(DISTINCT CASE WHEN v.estado = \'aprobada\' AND v.eliminado = 0
                                           AND v.fechaInicio <= ? AND v.fechaFin >= ?
                                      THEN v.idVacacion END) AS vacacionesVigentes,
                   COUNT(DISTINCT CASE WHEN tr.eliminado = 0
                                           AND tr.estado IN (\'pendiente\', \'en curso\')
                                           AND tr.inicio <= ? AND tr.fin >= ?
                                      THEN tr.idTurno END) AS turnosActuales
            FROM vw_gestalo_personal p
            LEFT JOIN vw_gestalo_personal_tarea t
              ON t.idEmpresa = p.idEmpresa
             AND t.idPersonal = p.idPersonal
             AND t.eliminado = 0
             AND t.estado IN (\'pendiente\', \'en proceso\')
            LEFT JOIN vw_gestalo_personal_vacaciones v
              ON v.idEmpresa = p.idEmpresa
             AND v.idPersonal = p.idPersonal
            LEFT JOIN vw_gestalo_personal_turnos tr
              ON tr.idEmpresa = p.idEmpresa
             AND tr.idPersonal = p.idPersonal
            WHERE p.idEmpresa = ? AND p.eliminado = 0';
    $ahora = gmdate('Y-m-d H:i:s') . '.000000';
    $parametros = [$hoy, $hoy, $hoy, $hoy, $ahora, $ahora, $idEmpresa];
    if ($buscar !== '') {
        $sql .= ' AND (p.nombres LIKE ? OR p.apellidos LIKE ? OR p.numeroDocumento LIKE ?)';
        $parametros[] = '%' . $buscar . '%';
        $parametros[] = '%' . $buscar . '%';
        $parametros[] = '%' . $buscar . '%';
    }
    $sql .= ' GROUP BY p.idPersonal, p.nombres, p.apellidos, p.tipoDocumento,
                     p.numeroDocumento, p.habilitado';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    $personal = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($personal as &$persona) {
        $tareas = (int) $persona['tareasActivas'];
        $vacaciones = (int) $persona['vacacionesVigentes'] > 0;
        $falta = (int) $persona['faltaVigente'] > 0;
        $ausente = $vacaciones || $falta;
        $enTurno = (int) $persona['turnosActuales'] > 0;
        $habilitado = (int) $persona['habilitado'] === 1;
        $persona['situacion'] = !$habilitado ? 'inhabilitado'
            : ($ausente ? 'ausente' : ($enTurno ? 'en_turno' : ($tareas > 0 ? 'ocupado' : 'sin_asignar')));
        $persona['tareasActivas'] = (string) $tareas;
        $persona['vacacionesVigentes'] = (string) ($vacaciones ? 1 : 0);
        $persona['faltaVigente'] = (string) ($falta ? 1 : 0);
        $persona['turnosActuales'] = (string) ($enTurno ? 1 : 0);
        $persona['habilitado'] = (string) $persona['habilitado'];
    }
    unset($persona);
    if ($estado !== '') {
        $personal = array_values(array_filter(
            $personal,
            static fn(array $persona): bool => $persona['situacion'] === $estado
        ));
    }
    usort($personal, static function (array $a, array $b): int {
        $orden = ['ausente' => 0, 'en_turno' => 1, 'ocupado' => 2, 'sin_asignar' => 3, 'inhabilitado' => 4];
        $comparacion = $orden[$a['situacion']] <=> $orden[$b['situacion']];
        return $comparacion !== 0 ? $comparacion
            : strcasecmp($a['apellidos'] . ' ' . $a['nombres'], $b['apellidos'] . ' ' . $b['nombres']);
    });
    return $personal;
}

function gestaloListarHistorialPersonal(
    PDO $pdo,
    int $idEmpresa,
    string $pestana = 'personal',
    string $buscar = '',
    string $desde = '',
    string $hasta = ''
): array {
    if ($idEmpresa < 1
        || !in_array($pestana, ['personal', 'tareas', 'vacaciones', 'turnos', 'faltas'], true)
        || mb_strlen($buscar, 'UTF-8') > 100
        || ($desde !== '' && !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $desde))
        || ($hasta !== '' && !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $hasta))) {
        throw new InvalidArgumentException('Los filtros del historial no son válidos.');
    }
    $entidad = [
        'personal' => 'personal',
        'tareas' => 'personal_tarea',
        'vacaciones' => 'personal_vacaciones',
        'turnos' => 'personal_turnos',
        'faltas' => 'personal_faltas',
    ][$pestana];
    $sql = 'SELECT idLog, idEmpresa, entidad, operacion, fecha, datosAnteriores, datosNuevos
            FROM logs_gestalo
            WHERE idEmpresa = ? AND entidad = ?';
    $parametros = [$idEmpresa, $entidad];
    if ($desde !== '') {
        $sql .= ' AND fecha >= ?';
        $parametros[] = $desde . ' 00:00:00.000000';
    }
    if ($hasta !== '') {
        $sql .= ' AND fecha <= ?';
        $parametros[] = $hasta . ' 23:59:59.999999';
    }
    if ($buscar !== '') {
        $sql .= ' AND (CAST(datosAnteriores AS CHAR) LIKE ? OR CAST(datosNuevos AS CHAR) LIKE ?)';
        $parametros[] = '%' . $buscar . '%';
        $parametros[] = '%' . $buscar . '%';
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY fecha DESC, idLog DESC');
    $stmt->execute($parametros);
    $historial = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($historial as &$registro) {
        $registro['idLog'] = (string) $registro['idLog'];
        $registro['datosAnteriores'] = json_decode((string) ($registro['datosAnteriores'] ?? ''), true);
        $registro['datosNuevos'] = json_decode((string) ($registro['datosNuevos'] ?? ''), true);
    }
    unset($registro);
    return $historial;
}

