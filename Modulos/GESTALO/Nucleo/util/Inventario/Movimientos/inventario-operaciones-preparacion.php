<?php
function gestaloPrepararDatosMovimiento(
    PDO $pdo,
    int $idEmpresa,
    string $nombreEmpresa,
    array $entrada
): array {
    if ($idEmpresa < 1) {
        throw new InvalidArgumentException('La empresa indicada no es válida.');
    }
    $datos = gestaloValidarFormularioMovimiento($entrada);
    if ($datos['tipoMovimiento'] === 'recepcion') {
        $idDetalle = (int) $datos['idDetalleCompra'];
        $stmt = $pdo->prepare(
            'SELECT p.idCompra, p.fechaCompra, p.estado AS estadoCompra,
                    p.idAlmacenDestino, pr.nombreProveedor,
                    d.idDetalleCompra, d.idArticulo, d.cantidadSolicitada,
                    d.fechaVencimiento, a.nombreArticulo, a.requiereVencimiento,
                    ubicacion.etiquetaUbicacion AS nombreAlmacen,
                    al.habilitado AS almacenHabilitado, ubicacion.admiteRecepcionCompra,
                    ubicacion.idInmueble AS idInmuebleAlmacen
             FROM vw_gestalo_compras_detalle AS d
             INNER JOIN vw_gestalo_compras AS p
               ON p.idEmpresa = d.idEmpresa AND p.idCompra = d.idCompra
             INNER JOIN vw_gestalo_proveedores AS pr
               ON pr.idEmpresa = p.idEmpresa AND pr.idProveedor = p.idProveedor
             INNER JOIN vw_gestalo_articulos AS a
               ON a.idEmpresa = d.idEmpresa AND a.idArticulo = d.idArticulo
             INNER JOIN vw_gestalo_almacenes AS al
               ON al.idEmpresa = p.idEmpresa AND al.idAlmacen = p.idAlmacenDestino
             INNER JOIN vw_gestalo_ubicaciones_inventario AS ubicacion
               ON ubicacion.idEmpresa = al.idEmpresa AND ubicacion.idAlmacen = al.idAlmacen
             WHERE d.idEmpresa = ? AND d.idDetalleCompra = ?'
        );
        $stmt->execute([$idEmpresa, $idDetalle]);
        $linea = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($linea === false || $linea['estadoCompra'] !== 'ordenada') {
            throw new DomainException('La línea de compra ya no está disponible para recepción.');
        }
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM vw_gestalo_unidades_inventario
             WHERE idEmpresa = ? AND idDetalleCompra = ?'
        );
        $stmt->execute([$idEmpresa, $idDetalle]);
        $recibidas = (int) $stmt->fetchColumn();
        $pendientes = (int) $linea['cantidadSolicitada'] - $recibidas;
        if ($pendientes < 1 || (int) $datos['cantidad'] > $pendientes) {
            throw new DomainException('La cantidad solicitada supera las unidades pendientes de esta línea.');
        }
        if ((int) $linea['almacenHabilitado'] !== 1) {
            throw new DomainException('Habilita el almacén de destino antes de recibir la compra.');
        }
        if ((int) $linea['admiteRecepcionCompra'] !== 1) {
            throw new DomainException('No se puede recibir la compra porque el inmueble de destino está eliminado.');
        }
        if ((int) $linea['requiereVencimiento'] === 1 && $linea['fechaVencimiento'] === null) {
            throw new DomainException('La línea no tiene fecha de vencimiento, pero el artículo la requiere. Corrige la compra antes de recibirla.');
        }
        $antes = [
            'idCompra' => (string) $linea['idCompra'],
            'idDetalleCompra' => (string) $linea['idDetalleCompra'],
            'estadoCompra' => (string) $linea['estadoCompra'],
            'idArticulo' => (string) $linea['idArticulo'],
            'nombreArticulo' => (string) $linea['nombreArticulo'],
            'nombreProveedor' => (string) $linea['nombreProveedor'],
            'fechaCompra' => (string) $linea['fechaCompra'],
            'cantidadSolicitada' => (int) $linea['cantidadSolicitada'],
            'cantidadRecibida' => $recibidas,
            'cantidadPendiente' => $pendientes,
            'fechaVencimiento' => $linea['fechaVencimiento'] === null ? null : (string) $linea['fechaVencimiento'],
            'idAlmacenDestino' => (string) $linea['idAlmacenDestino'],
            'nombreAlmacen' => (string) $linea['nombreAlmacen'],
            'almacenHabilitado' => (int) $linea['almacenHabilitado'],
            'admiteRecepcionCompra' => (int) $linea['admiteRecepcionCompra'],
            'idInmuebleAlmacen' => $linea['idInmuebleAlmacen'] === null ? null : (string) $linea['idInmuebleAlmacen'],
        ];
        return [
            'datos' => $datos,
            'antes' => $antes,
            'titulo' => 'Recibir unidades de compra',
            'sinCambios' => false,
            'detalles' => [
                ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                ['etiqueta' => 'Proveedor', 'nuevo' => $antes['nombreProveedor']],
                ['etiqueta' => 'Artículo', 'nuevo' => $antes['nombreArticulo']],
                ['etiqueta' => 'Compra', 'nuevo' => $antes['fechaCompra']],
                ['etiqueta' => 'Almacén de destino', 'nuevo' => $antes['nombreAlmacen']],
                ['etiqueta' => 'Unidades por recibir', 'nuevo' => $datos['cantidad']],
                ['etiqueta' => 'Pendientes antes de recibir', 'nuevo' => (string) $pendientes],
                ['etiqueta' => 'Vencimiento', 'nuevo' => $antes['fechaVencimiento'] ?? 'No aplica'],
                ['etiqueta' => 'Motivo', 'nuevo' => $datos['motivo'] !== '' ? $datos['motivo'] : 'No indicado'],
            ],
        ];
    }

    $idArticulo = (int) $datos['idArticulo'];
    $ids = array_map('intval', $datos['idUnidades']);
    $unidadesDisponibles = gestaloObtenerUnidadesArticulo($pdo, $idEmpresa, $idArticulo);
    $porId = [];
    foreach ($unidadesDisponibles as $unidad) {
        $porId[(int) $unidad['idUnidad']] = $unidad;
    }
    $unidades = [];
    foreach ($ids as $idUnidad) {
        if (!isset($porId[$idUnidad])) {
            throw new DomainException('Una unidad no existe, no pertenece a esta empresa o pertenece a otro artículo.');
        }
        $unidad = $porId[$idUnidad];
        if (!gestaloUnidadAdmiteMovimiento($unidad, $datos['tipoMovimiento'])) {
            throw new DomainException('Una o más unidades ya no admiten este tipo de movimiento.');
        }
        $unidades[] = $unidad;
    }

    $destino = null;
    if (isset($datos['destino'])) {
        [$tipoDestino, $idDestino] = explode(':', $datos['destino'], 2);
        $destino = gestaloBuscarDestinoMovimiento($pdo, $idEmpresa, $tipoDestino, (int) $idDestino);
    }
    $transiciones = [];
    foreach ($unidades as $unidad) {
        $transiciones[] = gestaloConstruirTransicionUnidadInventario($datos['tipoMovimiento'], $unidad, $destino);
    }
    $primera = $unidades[0];
    $antes = [
        'idArticulo' => (string) $idArticulo,
        'nombreArticulo' => (string) $primera['nombreArticulo'],
        'tipoArticulo' => (string) $primera['tipoArticulo'],
        'unidades' => $unidades,
        'destino' => $destino,
        'transiciones' => $transiciones,
    ];
    $destinoEtiqueta = $destino === null
        ? null
        : $destino['etiqueta'];
    $origenes = [];
    $estadosNuevos = [];
    foreach ($unidades as $indice => $unidad) {
        $origen = ($unidad['idInmueble'] !== null || $unidad['idInmuebleAlmacen'] !== null)
            ? ($unidad['nombreInmueble'] ?? 'No disponible') . ' (Inmueble)'
            : ($unidad['idAlmacen'] !== null
                ? ($unidad['nombreAlmacen'] ?? 'No disponible') . ' (Independiente)'
                : 'Sin ubicación');
        $origenes[$origen] = true;
        $estadosNuevos[$transiciones[$indice]['estadoNuevo']] = true;
    }
    $detalles = [
        ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
        ['etiqueta' => 'Movimiento', 'nuevo' => gestaloEtiquetaTipoMovimientoInventario($datos['tipoMovimiento'])],
        ['etiqueta' => 'Artículo', 'nuevo' => $antes['nombreArticulo']],
        ['etiqueta' => 'Unidades', 'nuevo' => (string) count($unidades)],
        ['etiqueta' => 'Ubicación actual', 'nuevo' => implode('; ', array_keys($origenes))],
        ['etiqueta' => 'Estado resultante', 'nuevo' => implode(', ', array_map(
            static fn(string $estado): string => gestaloEtiquetaEstadoUnidadInventario($estado),
            array_keys($estadosNuevos)
        ))],
    ];
    if ($destinoEtiqueta !== null) {
        $detalles[] = ['etiqueta' => 'Destino', 'nuevo' => $destinoEtiqueta];
    }
    $detalles[] = ['etiqueta' => 'Motivo', 'nuevo' => $datos['motivo'] !== '' ? $datos['motivo'] : 'No indicado'];
    return [
        'datos' => $datos,
        'antes' => $antes,
        'titulo' => gestaloEtiquetaTipoMovimientoInventario($datos['tipoMovimiento']),
        'sinCambios' => false,
        'detalles' => $detalles,
    ];
}

