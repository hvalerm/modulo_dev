<?php
function gestaloDecodificarPropuestaSolicitud(array $detalle): array
{
    try {
        $propuesta = json_decode((string) $detalle['datosPropuestos'], true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        throw new RuntimeException('Una solicitud contiene datos propuestos que no se pueden leer.', 0, $e);
    }
    if (!is_array($propuesta)) {
        throw new RuntimeException('Una solicitud contiene datos propuestos con formato no válido.');
    }
    $detalle['datosPropuestos'] = $propuesta;
    $resolucion = $propuesta['_resolucion'] ?? [];
    $detalle['decision'] = is_array($resolucion) && in_array($resolucion['decision'] ?? null, ['aceptada', 'rechazada'], true)
        ? $resolucion['decision'] : null;
    $detalle['movimientoRegistrado'] = is_array($resolucion) && ($resolucion['movimientoRegistrado'] ?? false) === true;
    return $detalle;
}

function gestaloListarDetallesSolicitudInventario(PDO $pdo, int $idEmpresa, int $idSolicitud): array
{
    $stmt = $pdo->prepare(
        'SELECT d.idDetalleSolicitud, d.idEmpresa, d.idSolicitud, d.idUnidad,
                d.idArticulo, d.tipoAccion, d.datosPropuestos,
                a.nombreArticulo, u.estado AS estadoUnidad,
                u.idAlmacen, u.idInmueble
         FROM vw_gestalo_solicitudes_inventario_detalle AS d
         LEFT JOIN vw_gestalo_articulos AS a
           ON a.idEmpresa = d.idEmpresa AND a.idArticulo = d.idArticulo
         LEFT JOIN vw_gestalo_unidades_inventario AS u
           ON u.idEmpresa = d.idEmpresa AND u.idUnidad = d.idUnidad
         WHERE d.idEmpresa = ? AND d.idSolicitud = ?
         ORDER BY d.idDetalleSolicitud'
    );
    $stmt->execute([$idEmpresa, $idSolicitud]);
    return array_map('gestaloDecodificarPropuestaSolicitud', $stmt->fetchAll(PDO::FETCH_ASSOC));
}

function gestaloListarSolicitudesPersonal(PDO $pdo, int $idEmpresa, string $correo): array
{
    $stmt = $pdo->prepare(
        'SELECT idSolicitud, estado, motivo, respuestaAnfitrion, fechaSolicitud, fechaDecision
         FROM vw_gestalo_solicitudes_inventario
         WHERE idEmpresa = ? AND correoSolicitante = ?
         ORDER BY fechaSolicitud DESC, idSolicitud DESC'
    );
    $stmt->execute([$idEmpresa, $correo]);
    $solicitudes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($solicitudes as &$solicitud) {
        $solicitud['detalles'] = gestaloListarDetallesSolicitudInventario(
            $pdo,
            $idEmpresa,
            (int) $solicitud['idSolicitud']
        );
    }
    unset($solicitud);
    return $solicitudes;
}

