<?php
function gestaloListarSolicitudesAdministracion(
    PDO $pdo,
    int $idEmpresa,
    string $estado = '',
    ?int $idSolicitud = null,
    bool $incluirDetalles = true
): array {
    if (!in_array($estado, ['', 'pendiente', 'parcial', 'aceptada', 'rechazada', 'cancelada'], true)) {
        throw new InvalidArgumentException('El filtro de estado de solicitudes no es válido.');
    }
    if ($idSolicitud !== null && $idSolicitud < 1) {
        throw new InvalidArgumentException('La solicitud seleccionada no es válida.');
    }
    $sql = 'SELECT s.idSolicitud, s.idCuentaSolicitante, s.correoSolicitante,
                   s.idCuentaResolutora, s.estado, s.motivo, s.respuestaAnfitrion,
                   s.fechaSolicitud, s.fechaDecision,
                   p.nombres, p.apellidos
            FROM vw_gestalo_solicitudes_inventario AS s
            LEFT JOIN vw_gestalo_personal AS p
              ON p.idEmpresa = s.idEmpresa AND p.correo = s.correoSolicitante
            WHERE s.idEmpresa = ?';
    $parametros = [$idEmpresa];
    if ($estado !== '') {
        $sql .= ' AND s.estado = ?';
        $parametros[] = $estado;
    }
    if ($idSolicitud !== null) {
        $sql .= ' AND s.idSolicitud = ?';
        $parametros[] = $idSolicitud;
    }
    $sql .= ' ORDER BY FIELD(s.estado, \'pendiente\', \'parcial\', \'aceptada\', \'rechazada\', \'cancelada\'), s.fechaSolicitud DESC, s.idSolicitud DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    $solicitudes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($solicitudes as &$solicitud) {
        if ($incluirDetalles) {
            $solicitud['detalles'] = gestaloListarDetallesSolicitudInventario(
                $pdo,
                $idEmpresa,
                (int) $solicitud['idSolicitud']
            );
        }
        $solicitud['solicitante'] = $solicitud['correoSolicitante'] !== null
            ? trim(($solicitud['nombres'] ?? '') . ' ' . ($solicitud['apellidos'] ?? ''))
                . ' (' . $solicitud['correoSolicitante'] . ')'
            : 'Cuenta #' . (string) $solicitud['idCuentaSolicitante'];
    }
    unset($solicitud);
    return $solicitudes;
}

