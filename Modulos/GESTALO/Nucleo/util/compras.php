<?php
require_once __DIR__ . '/inventario.php';

function gestaloEtiquetaEventoCompra(string $tipoEvento): string
{
    return match ($tipoEvento) {
        'creada' => 'Compra en preparación creada',
        'editada' => 'Compra en preparación editada',
        'ordenada' => 'Compra ordenada',
        'recepcion' => 'Recepción registrada',
        'cancelada' => 'Compra cancelada',
        default => throw new InvalidArgumentException('El evento de compra no es válido.'),
    };
}

function gestaloRegistrarEventoCompra(
    PDO $pdo,
    int $idEmpresa,
    int $idCompra,
    int $idCuentaActor,
    string $tipoEvento
): void {
    if ($idEmpresa < 1 || $idCompra < 1 || $idCuentaActor < 1
        || !in_array($tipoEvento, ['creada', 'editada', 'ordenada', 'recepcion', 'cancelada'], true)) {
        throw new InvalidArgumentException('Los datos de auditoría de la compra no son válidos.');
    }
    $stmt = $pdo->prepare(
        'INSERT INTO vw_gestalo_compras_eventos
            (idEmpresa, idCompra, idCuentaActor, tipoEvento)
         VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([$idEmpresa, $idCompra, $idCuentaActor, $tipoEvento]);
    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException('No se pudo registrar la actividad de la compra.');
    }
}

function gestaloListarEventosCompra(PDO $pdo, int $idEmpresa, int $idCompra): array
{
    if ($idEmpresa < 1 || $idCompra < 1) {
        throw new InvalidArgumentException('La compra indicada no es válida.');
    }
    $stmt = $pdo->prepare(
        'SELECT e.idEvento, e.tipoEvento, e.fechaEvento, e.idCuentaActor,
                c.nombreCuenta, c.correoCuenta
         FROM vw_gestalo_compras_eventos AS e
         LEFT JOIN vw_gestalo_cuentas AS c
           ON c.idEmpresa = e.idEmpresa AND c.idCuenta = e.idCuentaActor
         WHERE e.idEmpresa = ? AND e.idCompra = ?
         ORDER BY e.fechaEvento, e.idEvento'
    );
    $stmt->execute([$idEmpresa, $idCompra]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloValidarFormularioCompra(array $entrada): array
{
    $idProveedor = filter_var(
        $entrada['idProveedor'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    $idAlmacen = filter_var(
        $entrada['idAlmacenDestino'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    $fechaCompra = $entrada['fechaCompra'] ?? null;
    $moneda = $entrada['moneda'] ?? null;
    $observaciones = $entrada['observaciones'] ?? '';
    if ($idProveedor === false || $idAlmacen === false
        || !is_string($fechaCompra) || !gestaloCompraFechaValida($fechaCompra)
        || !is_string($moneda) || !is_string($observaciones)
        || mb_strlen(trim($observaciones), 'UTF-8') > 1000) {
        throw new InvalidArgumentException('Completa proveedor, almacén, fecha y moneda; las observaciones admiten hasta 1000 caracteres.');
    }

    $lineasEntrada = $entrada['lineas'] ?? null;
    if (!is_array($lineasEntrada) || count($lineasEntrada) < 1) {
        throw new InvalidArgumentException('Incluye al menos una línea en la compra.');
    }

    $lineas = [];
    $eliminarDetalleCompra = [];
    $idsDetalle = [];
    $eliminarEntrada = $entrada['eliminarDetalleCompra'] ?? [];
    if (!is_array($eliminarEntrada)) {
        throw new InvalidArgumentException('La lista de líneas por quitar no es válida.');
    }
    foreach ($eliminarEntrada as $idDetalleEntrada) {
        $idDetalle = filter_var(
            $idDetalleEntrada,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($idDetalle === false || isset($idsDetalle[$idDetalle])) {
            throw new InvalidArgumentException('La lista de líneas por quitar no es válida.');
        }
        $idsDetalle[$idDetalle] = true;
        $eliminarDetalleCompra[] = (string) $idDetalle;
    }
    foreach ($lineasEntrada as $lineaEntrada) {
        if (!is_array($lineaEntrada)) {
            throw new InvalidArgumentException('Una línea de compra no tiene un formato válido.');
        }
        $idDetalleEntrada = $lineaEntrada['idDetalleCompra'] ?? '';
        if (!is_string($idDetalleEntrada) && !is_int($idDetalleEntrada)) {
            throw new InvalidArgumentException('La referencia de una línea de compra no es válida.');
        }
        $idDetalle = $idDetalleEntrada === '' ? false : filter_var(
            $idDetalleEntrada,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($idDetalle === false && $idDetalleEntrada !== '') {
            throw new InvalidArgumentException('La referencia de una línea de compra no es válida.');
        }
        if ($idDetalle !== false) {
            $idDetalle = (int) $idDetalle;
            if (isset($idsDetalle[$idDetalle])) {
                throw new InvalidArgumentException('No repitas una línea de compra.');
            }
            $idsDetalle[$idDetalle] = true;
        }

        $eliminar = $lineaEntrada['eliminar'] ?? '';
        if ($eliminar !== '' && $eliminar !== '1') {
            throw new InvalidArgumentException('La opción para quitar una línea no es válida.');
        }
        if ($eliminar === '1') {
            if ($idDetalle === false) {
                throw new InvalidArgumentException('Solo se pueden quitar líneas ya guardadas.');
            }
            $eliminarDetalleCompra[] = (string) $idDetalle;
            continue;
        }

        $idArticuloEntrada = $lineaEntrada['idArticulo'] ?? '';
        $cantidadEntrada = $lineaEntrada['cantidadSolicitada'] ?? '';
        $costoEntrada = $lineaEntrada['costoUnitario'] ?? '';
        $vencimientoEntrada = $lineaEntrada['fechaVencimiento'] ?? '';
        foreach ([$idArticuloEntrada, $cantidadEntrada, $costoEntrada, $vencimientoEntrada] as $valor) {
            if (!is_string($valor) && !is_int($valor)) {
                throw new InvalidArgumentException('Completa los datos de cada línea de compra.');
            }
        }
        $idArticuloEntrada = (string) $idArticuloEntrada;
        $cantidadEntrada = (string) $cantidadEntrada;
        $costoEntrada = (string) $costoEntrada;
        $vencimientoEntrada = (string) $vencimientoEntrada;
        if ($idDetalle === false && $idArticuloEntrada === '' && $cantidadEntrada === ''
            && $costoEntrada === '' && $vencimientoEntrada === '') {
            continue;
        }

        $idArticulo = filter_var(
            $idArticuloEntrada,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        $cantidad = filter_var(
            $cantidadEntrada,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 4294967295]]
        );
        if ($idArticulo === false || $cantidad === false || $costoEntrada === '') {
            throw new InvalidArgumentException('Cada línea necesita artículo, cantidad positiva y costo unitario.');
        }
        $costo = gestaloValidarPrecio($costoEntrada);
        $vencimiento = $vencimientoEntrada === '' ? null : $vencimientoEntrada;
        if ($vencimiento !== null && !gestaloCompraFechaValida($vencimiento)) {
            throw new InvalidArgumentException('La fecha de vencimiento de una línea no es válida.');
        }
        $lineas[] = [
            'idDetalleCompra' => $idDetalle === false ? '' : (string) $idDetalle,
            'idArticulo' => (string) $idArticulo,
            'cantidadSolicitada' => (string) $cantidad,
            'costoUnitario' => $costo,
            'fechaVencimiento' => $vencimiento ?? '',
        ];
    }
    if ($lineas === []) {
        throw new InvalidArgumentException('La compra debe conservar al menos una línea con artículo y cantidad.');
    }

    return [
        'idProveedor' => (string) $idProveedor,
        'idAlmacenDestino' => (string) $idAlmacen,
        'fechaCompra' => $fechaCompra,
        'moneda' => gestaloValidarTipoMoneda($moneda),
        'observaciones' => trim($observaciones),
        'lineas' => $lineas,
        'eliminarDetalleCompra' => $eliminarDetalleCompra,
    ];
}

function gestaloCompraFechaValida(string $fecha): bool
{
    $validada = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha, new DateTimeZone('UTC'));
    $errores = DateTimeImmutable::getLastErrors();
    return $validada !== false
        && $validada->format('Y-m-d') === $fecha
        && ($errores === false || ($errores['warning_count'] === 0 && $errores['error_count'] === 0))
        && $fecha >= '1000-01-01';
}

function gestaloCompraDatosFormulario(array $compra): array
{
    return [
        'idProveedor' => (string) $compra['idProveedor'],
        'idAlmacenDestino' => (string) $compra['idAlmacenDestino'],
        'fechaCompra' => (string) $compra['fechaCompra'],
        'moneda' => (string) $compra['moneda'],
        'observaciones' => (string) ($compra['observaciones'] ?? ''),
        'lineas' => array_map(
            static fn(array $linea): array => [
                'idDetalleCompra' => (string) $linea['idDetalleCompra'],
                'idArticulo' => (string) $linea['idArticulo'],
                'cantidadSolicitada' => (string) $linea['cantidadSolicitada'],
                'costoUnitario' => (string) $linea['costoUnitario'],
                'fechaVencimiento' => (string) ($linea['fechaVencimiento'] ?? ''),
            ],
            $compra['lineas']
        ),
        'eliminarDetalleCompra' => [],
    ];
}

function gestaloListarCompras(
    PDO $pdo,
    int $idEmpresa,
    string $buscar = '',
    string $estado = '',
    int $pagina = 1,
    int $porPagina = 25
): array {
    $buscar = trim($buscar);
    if ($idEmpresa < 1 || mb_strlen($buscar, 'UTF-8') > 100
        || !in_array($estado, ['', 'borrador', 'ordenada', 'recibida', 'cancelada'], true)
        || $pagina < 1 || $porPagina < 1 || $porPagina > 100) {
        throw new InvalidArgumentException('Los filtros de compras no son válidos.');
    }
    $where = ' WHERE p.idEmpresa = ?';
    $parametros = [$idEmpresa];
    if ($buscar !== '') {
        $where .= ' AND (pr.nombreProveedor LIKE ? OR CAST(p.idCompra AS CHAR) LIKE ?)';
        $parametros[] = '%' . $buscar . '%';
        $parametros[] = '%' . $buscar . '%';
    }
    if ($estado !== '') {
        $where .= ' AND p.estado = ?';
        $parametros[] = $estado;
    }
    $base = ' FROM vw_gestalo_compras AS p
              INNER JOIN vw_gestalo_proveedores AS pr
                ON pr.idEmpresa = p.idEmpresa AND pr.idProveedor = p.idProveedor'
        . $where;
    $stmt = $pdo->prepare('SELECT COUNT(*)' . $base);
    $stmt->execute($parametros);
    $total = (int) $stmt->fetchColumn();
    $paginas = max(1, (int) ceil($total / $porPagina));
    $pagina = min($pagina, $paginas);
    $offset = ($pagina - 1) * $porPagina;

    $stmt = $pdo->prepare(
        'SELECT p.idCompra, p.fechaCompra, p.moneda, p.estado, pr.nombreProveedor,
                ubicacion.etiquetaUbicacion AS nombreAlmacen,
                COALESCE(t.cantidadSolicitada, 0) AS cantidadSolicitada,
                COALESCE(t.cantidadRecibida, 0) AS cantidadRecibida
         FROM vw_gestalo_compras AS p
         INNER JOIN vw_gestalo_proveedores AS pr
           ON pr.idEmpresa = p.idEmpresa AND pr.idProveedor = p.idProveedor
         INNER JOIN vw_gestalo_almacenes AS al
           ON al.idEmpresa = p.idEmpresa AND al.idAlmacen = p.idAlmacenDestino
         INNER JOIN vw_gestalo_ubicaciones_inventario AS ubicacion
           ON ubicacion.idEmpresa = al.idEmpresa AND ubicacion.idAlmacen = al.idAlmacen
         LEFT JOIN (
             SELECT d.idEmpresa, d.idCompra, SUM(d.cantidadSolicitada) AS cantidadSolicitada,
                    SUM(COALESCE(r.cantidadRecibida, 0)) AS cantidadRecibida
             FROM vw_gestalo_compras_detalle AS d
             LEFT JOIN (
                 SELECT idEmpresa, idDetalleCompra, COUNT(*) AS cantidadRecibida
                 FROM vw_gestalo_unidades_inventario
                 GROUP BY idEmpresa, idDetalleCompra
             ) AS r
               ON r.idEmpresa = d.idEmpresa AND r.idDetalleCompra = d.idDetalleCompra
             GROUP BY d.idEmpresa, d.idCompra
         ) AS t
           ON t.idEmpresa = p.idEmpresa AND t.idCompra = p.idCompra'
        . $where
        . ' ORDER BY p.fechaCompra DESC, p.idCompra DESC LIMIT ? OFFSET ?'
    );
    $stmt->execute([...$parametros, $porPagina, $offset]);
    return [
        'compras' => $stmt->fetchAll(PDO::FETCH_ASSOC),
        'pagina' => $pagina,
        'paginas' => $paginas,
        'total' => $total,
    ];
}

function gestaloBuscarCompra(PDO $pdo, int $idEmpresa, int $idCompra): ?array
{
    if ($idEmpresa < 1 || $idCompra < 1) {
        throw new InvalidArgumentException('La compra indicada no es válida.');
    }
    $stmt = $pdo->prepare(
        'SELECT p.idCompra, p.idEmpresa, p.idProveedor, p.idAlmacenDestino,
                p.fechaCompra, p.moneda, p.estado, p.observaciones,
                pr.nombreProveedor, pr.habilitado AS proveedorHabilitado,
                ubicacion.etiquetaUbicacion AS nombreAlmacen, al.habilitado AS almacenHabilitado
         FROM vw_gestalo_compras AS p
         INNER JOIN vw_gestalo_proveedores AS pr
           ON pr.idEmpresa = p.idEmpresa AND pr.idProveedor = p.idProveedor
         INNER JOIN vw_gestalo_almacenes AS al
           ON al.idEmpresa = p.idEmpresa AND al.idAlmacen = p.idAlmacenDestino
         INNER JOIN vw_gestalo_ubicaciones_inventario AS ubicacion
           ON ubicacion.idEmpresa = al.idEmpresa AND ubicacion.idAlmacen = al.idAlmacen
         WHERE p.idEmpresa = ? AND p.idCompra = ?'
    );
    $stmt->execute([$idEmpresa, $idCompra]);
    $compra = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($compra === false) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT d.idDetalleCompra, d.idArticulo, d.cantidadSolicitada, d.costoUnitario,
                d.fechaVencimiento, a.nombreArticulo, a.requiereVencimiento,
                a.habilitado AS articuloHabilitado, c.habilitado AS categoriaHabilitada,
                COALESCE(r.cantidadRecibida, 0) AS cantidadRecibida,
                COALESCE(r.cantidadEnAlmacen, 0) AS cantidadEnAlmacen,
                COALESCE(v.cantidadDevuelta, 0) AS cantidadDevuelta
         FROM vw_gestalo_compras_detalle AS d
         INNER JOIN vw_gestalo_articulos AS a
           ON a.idEmpresa = d.idEmpresa AND a.idArticulo = d.idArticulo
         INNER JOIN vw_gestalo_categorias AS c
           ON c.idEmpresa = a.idEmpresa AND c.idCategoria = a.idCategoria
         LEFT JOIN (
             SELECT idEmpresa, idDetalleCompra, COUNT(*) AS cantidadRecibida,
                    SUM(estado = \'en_almacen\') AS cantidadEnAlmacen
             FROM vw_gestalo_unidades_inventario
             WHERE idDetalleCompra IS NOT NULL
             GROUP BY idEmpresa, idDetalleCompra
         ) AS r
           ON r.idEmpresa = d.idEmpresa AND r.idDetalleCompra = d.idDetalleCompra
         LEFT JOIN (
             SELECT idEmpresa, idDetalleCompra, COUNT(*) AS cantidadDevuelta
             FROM vw_gestalo_movimientos_inventario
             WHERE tipoMovimiento = \'devolucion_proveedor\'
             GROUP BY idEmpresa, idDetalleCompra
         ) AS v
           ON v.idEmpresa = d.idEmpresa AND v.idDetalleCompra = d.idDetalleCompra
         WHERE d.idEmpresa = ? AND d.idCompra = ?
         ORDER BY d.idDetalleCompra'
    );
    $stmt->execute([$idEmpresa, $idCompra]);
    $compra['lineas'] = array_map(
        static function (array $linea): array {
            foreach (['cantidadSolicitada', 'cantidadRecibida', 'cantidadEnAlmacen', 'cantidadDevuelta',
                'requiereVencimiento', 'articuloHabilitado', 'categoriaHabilitada'] as $campo) {
                $linea[$campo] = (int) $linea[$campo];
            }
            $linea['idDetalleCompra'] = (string) $linea['idDetalleCompra'];
            $linea['idArticulo'] = (string) $linea['idArticulo'];
            $linea['costoUnitario'] = (string) $linea['costoUnitario'];
            $linea['fechaVencimiento'] = $linea['fechaVencimiento'] === null
                ? null : (string) $linea['fechaVencimiento'];
            return $linea;
        },
        $stmt->fetchAll(PDO::FETCH_ASSOC)
    );
    foreach (['idCompra', 'idEmpresa', 'idProveedor', 'idAlmacenDestino'] as $campo) {
        $compra[$campo] = (string) $compra[$campo];
    }
    foreach (['proveedorHabilitado', 'almacenHabilitado'] as $campo) {
        $compra[$campo] = (int) $compra[$campo];
    }
    $compra['fechaCompra'] = (string) $compra['fechaCompra'];
    $compra['moneda'] = (string) $compra['moneda'];
    $compra['estado'] = (string) $compra['estado'];
    $compra['observaciones'] = (string) ($compra['observaciones'] ?? '');
    $compra['eventos'] = gestaloListarEventosCompra($pdo, $idEmpresa, $idCompra);
    return $compra;
}

function gestaloValidarReferenciasCompra(PDO $pdo, int $idEmpresa, array $datos, bool $exigirHabilitados = false): array
{
    $proveedor = gestaloBuscarProveedor($pdo, $idEmpresa, (int) $datos['idProveedor']);
    $almacen = gestaloBuscarAlmacen($pdo, $idEmpresa, (int) $datos['idAlmacenDestino']);
    if ($proveedor === null || ($exigirHabilitados && (int) $proveedor['habilitado'] !== 1)) {
        throw new DomainException('Selecciona un proveedor válido' . ($exigirHabilitados ? ' y habilitado' : '') . ' de esta empresa.');
    }
    if ($almacen === null || ($exigirHabilitados && (int) $almacen['habilitado'] !== 1)) {
        throw new DomainException('Selecciona un almacén válido' . ($exigirHabilitados ? ' y habilitado' : '') . ' de esta empresa.');
    }
    $stmt = $pdo->prepare(
        'SELECT admiteRecepcionCompra, etiquetaUbicacion FROM vw_gestalo_ubicaciones_inventario
         WHERE idEmpresa = ? AND idAlmacen = ?'
    );
    $stmt->execute([$idEmpresa, (int) $datos['idAlmacenDestino']]);
    $ubicacion = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($ubicacion === false || (int) $ubicacion['admiteRecepcionCompra'] !== 1) {
        throw new DomainException('Selecciona una ubicación que admita recepciones de compras.');
    }
    foreach ($datos['lineas'] as $linea) {
        $articulo = gestaloBuscarArticulo($pdo, $idEmpresa, (int) $linea['idArticulo']);
        if ($articulo === null
            || ($exigirHabilitados && ((int) $articulo['habilitado'] !== 1
                || (int) $articulo['categoriaHabilitada'] !== 1))) {
            throw new DomainException(
                'Cada línea debe usar un artículo válido'
                . ($exigirHabilitados ? ' y habilitado de una categoría habilitada' : '')
                . '.'
            );
        }
        if ((int) $articulo['requiereVencimiento'] === 1 && $linea['fechaVencimiento'] === '') {
            throw new DomainException(
                'El artículo ' . $articulo['nombreArticulo'] . ' requiere fecha de vencimiento.'
            );
        }
    }
    return $ubicacion;
}

function gestaloPrepararDatosCompra(
    PDO $pdo,
    int $idEmpresa,
    string $nombreEmpresa,
    array $entrada
): array {
    if ($idEmpresa < 1) {
        throw new InvalidArgumentException('La empresa indicada no es válida.');
    }
    $operacion = $entrada['operacion'] ?? null;
    if (!is_string($operacion)
        || !in_array($operacion, ['crear', 'editar', 'ordenar', 'cancelar', 'recibir'], true)) {
        throw new InvalidArgumentException('La operación de compra no es válida.');
    }
    if ($operacion === 'recibir') {
        $movimiento = gestaloPrepararDatosMovimiento($pdo, $idEmpresa, $nombreEmpresa, $entrada);
        $movimiento['datos']['operacion'] = 'recibir';
        return $movimiento;
    }

    if ($operacion === 'crear' || $operacion === 'editar') {
        $datos = gestaloValidarFormularioCompra($entrada);
        $datos['operacion'] = $operacion;
        $antes = null;
        $tipo = 'Registrar compra';
        $sinCambios = false;
        if ($operacion === 'editar') {
            $idCompra = filter_var($entrada['idCompra'] ?? null, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);
            if ($idCompra === false) {
                throw new InvalidArgumentException('La compra indicada no es válida.');
            }
            $antes = gestaloBuscarCompra($pdo, $idEmpresa, $idCompra);
            if ($antes === null || $antes['estado'] !== 'borrador') {
                throw new DomainException('Solo se pueden modificar compras que sigan en preparación.');
            }
            $idsPresentados = [];
            foreach ($datos['lineas'] as $linea) {
                if ($linea['idDetalleCompra'] !== '') {
                    $idsPresentados[] = $linea['idDetalleCompra'];
                }
            }
            $idsPresentados = [...$idsPresentados, ...$datos['eliminarDetalleCompra']];
            $idsActuales = array_column($antes['lineas'], 'idDetalleCompra');
            sort($idsPresentados);
            sort($idsActuales);
            if ($idsPresentados !== $idsActuales) {
                throw new DomainException('Los artículos de la compra cambiaron. Recarga la compra antes de editarla.');
            }
            foreach ($datos['eliminarDetalleCompra'] as $idDetalle) {
                if (!in_array($idDetalle, $idsActuales, true)) {
                    throw new DomainException('No se puede quitar una línea que no pertenece a esta compra.');
                }
            }
            $datos['idCompra'] = (string) $idCompra;
            $tipo = 'Actualizar compra en preparación';
            $actualizado = gestaloCompraDatosFormulario($antes);
            $actualizado['operacion'] = 'editar';
            $actualizado['idCompra'] = (string) $idCompra;
            $sinCambios = $datos === $actualizado;
        }
        $ubicacion = gestaloValidarReferenciasCompra($pdo, $idEmpresa, $datos);
        $detalles = [
            ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
            ['etiqueta' => 'Proveedor', 'nuevo' => gestaloBuscarProveedor(
                $pdo,
                $idEmpresa,
                (int) $datos['idProveedor']
            )['nombreProveedor']],
            ['etiqueta' => 'Almacén de destino', 'nuevo' => $ubicacion['etiquetaUbicacion']],
            ['etiqueta' => 'Fecha de compra', 'nuevo' => $datos['fechaCompra']],
            ['etiqueta' => 'Moneda', 'nuevo' => $datos['moneda']],
        ];
        foreach ($datos['lineas'] as $indice => $linea) {
            $articulo = gestaloBuscarArticulo($pdo, $idEmpresa, (int) $linea['idArticulo']);
            $detalles[] = [
                'etiqueta' => 'Línea ' . ($indice + 1),
                'nuevo' => $articulo['nombreArticulo'] . ' — ' . $linea['cantidadSolicitada']
                    . ' unidades — ' . $datos['moneda'] . ' ' . $linea['costoUnitario']
                    . ($linea['fechaVencimiento'] !== '' ? ' — vence ' . $linea['fechaVencimiento'] : ''),
            ];
        }
        if ($datos['eliminarDetalleCompra'] !== []) {
            $detalles[] = [
                'etiqueta' => 'Líneas que se quitarán',
                'nuevo' => (string) count($datos['eliminarDetalleCompra']),
            ];
        }
        if ($datos['observaciones'] !== '') {
            $detalles[] = ['etiqueta' => 'Observaciones', 'nuevo' => $datos['observaciones']];
        }
        return [
            'datos' => $datos,
            'antes' => $antes,
            'titulo' => $tipo,
            'detalles' => $detalles,
            'sinCambios' => $sinCambios,
        ];
    }

    $idCompra = filter_var($entrada['idCompra'] ?? null, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
    if ($idCompra === false) {
        throw new InvalidArgumentException('La compra indicada no es válida.');
    }
    $compra = gestaloBuscarCompra($pdo, $idEmpresa, $idCompra);
    if ($compra === null) {
        throw new DomainException('La compra no existe o no pertenece a esta empresa.');
    }
    $datos = ['operacion' => $operacion, 'idCompra' => (string) $idCompra];
    $confirmacionObligatoria = false;
    $pregunta = null;
    if ($operacion === 'ordenar') {
        if ($compra['estado'] !== 'borrador') {
            throw new DomainException('Solo se pueden ordenar compras que sigan en preparación.');
        }
        $formulario = gestaloCompraDatosFormulario($compra);
        gestaloValidarReferenciasCompra($pdo, $idEmpresa, $formulario, true);
        $detalles = [
            ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
            ['etiqueta' => 'Proveedor', 'nuevo' => $compra['nombreProveedor']],
            ['etiqueta' => 'Almacén de destino', 'nuevo' => $compra['nombreAlmacen']],
            ['etiqueta' => 'Fecha de compra', 'nuevo' => $compra['fechaCompra']],
            ['etiqueta' => 'Moneda', 'nuevo' => $compra['moneda']],
            ['etiqueta' => 'Líneas de compra', 'nuevo' => (string) count($compra['lineas'])],
            ['etiqueta' => 'Efecto', 'nuevo' => 'La compra quedará ordenada y habilitada para recepción. Ya no se podrá editar.'],
        ];
        $titulo = 'Ordenar compra';
    } else {
        if (!in_array($compra['estado'], ['borrador', 'ordenada', 'recibida'], true)) {
            throw new DomainException('Solo se pueden cancelar compras en preparación, ordenadas o recibidas.');
        }
        $cantidadRecibida = array_sum(array_column($compra['lineas'], 'cantidadRecibida'));
        if ($cantidadRecibida > 0 && !array_key_exists('manejoRecibido', $entrada)) {
            throw new InvalidArgumentException('Elige si conservar o devolver las unidades ya recibidas.');
        }
        $manejoEntrada = $entrada['manejoRecibido'] ?? 'conservar';
        if (!is_string($manejoEntrada)) {
            throw new InvalidArgumentException('Selecciona qué hacer con las unidades recibidas.');
        }
        $manejo = $cantidadRecibida === 0 ? 'conservar' : $manejoEntrada;
        if (!in_array($manejo, ['conservar', 'devolver'], true)) {
            throw new InvalidArgumentException('Selecciona si conservar o devolver las unidades recibidas.');
        }
        $planDevolucion = null;
        if ($manejo === 'devolver') {
            $planDevolucion = gestaloPlanificarDevolucionCompra($pdo, $idEmpresa, $idCompra, $compra['lineas']);
            if ($planDevolucion['resumen']['faltantesSustitucion'] > 0) {
                $faltantes = $planDevolucion['resumen']['faltantesSustitucion'];
                throw new DomainException(
                    'No hay suficientes unidades del mismo artículo en los almacenes de la empresa para completar la devolución. '
                    . ($faltantes === 1 ? 'Falta 1 unidad.' : 'Faltan ' . $faltantes . ' unidades.')
                    . ' Puedes cancelar conservando las unidades recibidas.'
                );
            }
            $datos['planDevolucion'] = $planDevolucion['lineas'];
        }
        $datos['manejoRecibido'] = $manejo;
        $detalles = [
            ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
            ['etiqueta' => 'Proveedor', 'nuevo' => $compra['nombreProveedor']],
            ['etiqueta' => 'Estado', 'nuevo' => $compra['estado']],
            ['etiqueta' => 'Unidades recibidas', 'nuevo' => (string) $cantidadRecibida],
            ['etiqueta' => 'Unidades pendientes', 'nuevo' => (string) max(
                0,
                array_sum(array_column($compra['lineas'], 'cantidadSolicitada'))
                    - $cantidadRecibida
            )],
            ['etiqueta' => 'Destino de las unidades recibidas', 'nuevo' => $manejo === 'devolver'
                ? 'Devolver al proveedor; se registrará un movimiento trazable.'
                : ($cantidadRecibida > 0
                    ? 'Conservar en inventario las unidades recibidas; se cancelarán las unidades pendientes.'
                    : 'No hay unidades recibidas; solo se cancelarán las unidades pendientes.')],
        ];
        $confirmacionObligatoria = $planDevolucion !== null
            && $planDevolucion['resumen']['sustitucionesNecesarias'] > 0;
        if ($planDevolucion !== null) {
            $detalles[] = [
                'etiqueta' => 'Unidades originales disponibles',
                'nuevo' => (string) $planDevolucion['resumen']['disponibles'],
            ];
        }
        if ($confirmacionObligatoria) {
            $cantidadSustitutas = $planDevolucion['resumen']['sustitucionesNecesarias'];
            $detalles[] = [
                'etiqueta' => 'Aviso: sustitución de inventario',
                'nuevo' => ($cantidadSustitutas === 1 ? 'Se descontará 1 unidad' : 'Se descontarán ' . $cantidadSustitutas . ' unidades')
                    . ' existente' . ($cantidadSustitutas === 1 ? '' : 's')
                    . ' del mismo artículo. Revisa los almacenes antes de confirmar.',
                'advertencia' => true,
            ];
            foreach ($planDevolucion['sustituciones'] as $sustitucion) {
                $cantidad = $sustitucion['cantidad'];
                $detalles[] = [
                    'etiqueta' => $sustitucion['nombreArticulo'] . ' — ' . $sustitucion['nombreAlmacen'],
                    'nuevo' => ($cantidad === 1 ? '1 unidad sustituta que se descontará' : $cantidad . ' unidades sustitutas que se descontarán')
                        . ' del inventario.',
                    'advertencia' => true,
                ];
            }
        }
        $titulo = 'Cancelar compra';
        if ($confirmacionObligatoria) {
            $titulo = 'Confirmar cancelación y descuento de inventario';
            $pregunta = 'Para devolver esta compra se descontarán unidades existentes del mismo artículo. Confirma solo si autorizas este ajuste de inventario.';
        }
    }
    return [
        'datos' => $datos,
        'antes' => $compra,
        'titulo' => $titulo,
        'detalles' => $detalles,
        'sinCambios' => false,
        'confirmacionObligatoria' => $confirmacionObligatoria,
        'pregunta' => $pregunta,
    ];
}

function gestaloPlanificarDevolucionCompra(
    PDO $pdo,
    int $idEmpresa,
    int $idCompra,
    array $lineas
): array {
    $planLineas = [];
    $necesidadPorArticulo = [];
    $resumen = [
        'total' => 0,
        'disponibles' => 0,
        'noDisponibles' => 0,
        'sustitucionesNecesarias' => 0,
        'sustitucionesDisponibles' => 0,
        'faltantesSustitucion' => 0,
    ];
    $directas = $pdo->prepare(
        'SELECT u.idDetalleCompra, COUNT(*) AS cantidadDirecta
         FROM vw_gestalo_unidades_inventario AS u
         INNER JOIN vw_gestalo_compras_detalle AS d
           ON d.idEmpresa = u.idEmpresa AND d.idDetalleCompra = u.idDetalleCompra
         WHERE d.idEmpresa = ? AND d.idCompra = ?
           AND u.estado = \'en_almacen\' AND u.idAlmacen IS NOT NULL
         GROUP BY u.idDetalleCompra'
    );
    $directas->execute([$idEmpresa, $idCompra]);
    $directasPorDetalle = array_column(
        $directas->fetchAll(PDO::FETCH_ASSOC),
        'cantidadDirecta',
        'idDetalleCompra'
    );
    foreach ($lineas as $linea) {
        $cantidadRecibida = (int) $linea['cantidadRecibida'];
        if ($cantidadRecibida < 1) {
            continue;
        }
        $idDetalleCompra = (string) $linea['idDetalleCompra'];
        $idArticulo = (string) $linea['idArticulo'];
        $cantidadDirecta = min($cantidadRecibida, (int) ($directasPorDetalle[$idDetalleCompra] ?? 0));
        $faltantes = $cantidadRecibida - $cantidadDirecta;
        $indice = count($planLineas);
        $planLineas[] = [
            'idDetalleCompra' => $idDetalleCompra,
            'idArticulo' => $idArticulo,
            'nombreArticulo' => (string) $linea['nombreArticulo'],
            'cantidadRecibida' => $cantidadRecibida,
            'cantidadDirecta' => $cantidadDirecta,
            'sustituciones' => [],
        ];
        $resumen['total'] += $cantidadRecibida;
        $resumen['disponibles'] += $cantidadDirecta;
        $resumen['noDisponibles'] += $faltantes;
        if ($faltantes > 0) {
            $necesidadPorArticulo[$idArticulo][] = [
                'indice' => $indice,
                'faltantes' => $faltantes,
            ];
            $resumen['sustitucionesNecesarias'] += $faltantes;
        }
    }

    $consultaAlmacenes = $pdo->prepare(
        'SELECT u.idAlmacen, a.nombreAlmacen, COUNT(*) AS cantidadDisponible
         FROM vw_gestalo_unidades_inventario AS u
         INNER JOIN vw_gestalo_almacenes AS a
           ON a.idEmpresa = u.idEmpresa AND a.idAlmacen = u.idAlmacen
         WHERE u.idEmpresa = ? AND u.idArticulo = ?
           AND u.estado = \'en_almacen\' AND u.idAlmacen IS NOT NULL
           AND NOT EXISTS (
               SELECT 1
               FROM vw_gestalo_compras_detalle AS d
               WHERE d.idEmpresa = u.idEmpresa AND d.idCompra = ?
                 AND d.idDetalleCompra = u.idDetalleCompra
           )
         GROUP BY u.idAlmacen, a.nombreAlmacen
         ORDER BY u.idAlmacen'
    );
    foreach ($necesidadPorArticulo as $idArticulo => $necesidades) {
        $consultaAlmacenes->execute([$idEmpresa, $idArticulo, $idCompra]);
        $almacenes = $consultaAlmacenes->fetchAll(PDO::FETCH_ASSOC);
        $indiceNecesidad = 0;
        $faltantesLinea = $necesidades[0]['faltantes'];
        $totalPorArticulo = array_sum(array_column($necesidades, 'faltantes'));
        $disponibleAsignable = 0;
        foreach ($almacenes as $almacen) {
            $disponiblesAlmacen = (int) $almacen['cantidadDisponible'];
            while ($disponiblesAlmacen > 0 && $indiceNecesidad < count($necesidades)) {
                $cantidad = min($disponiblesAlmacen, $faltantesLinea);
                $planLineas[$necesidades[$indiceNecesidad]['indice']]['sustituciones'][] = [
                    'idAlmacen' => (string) $almacen['idAlmacen'],
                    'nombreAlmacen' => (string) $almacen['nombreAlmacen'],
                    'cantidad' => $cantidad,
                ];
                $disponiblesAlmacen -= $cantidad;
                $faltantesLinea -= $cantidad;
                $disponibleAsignable += $cantidad;
                if ($faltantesLinea === 0) {
                    $indiceNecesidad++;
                    if ($indiceNecesidad < count($necesidades)) {
                        $faltantesLinea = $necesidades[$indiceNecesidad]['faltantes'];
                    }
                }
            }
        }
        $resumen['sustitucionesDisponibles'] += $disponibleAsignable;
        $resumen['faltantesSustitucion'] += $totalPorArticulo - $disponibleAsignable;
    }

    $detalleSustituciones = [];
    foreach ($planLineas as $linea) {
        foreach ($linea['sustituciones'] as $sustitucion) {
            $clave = $linea['idArticulo'] . ':' . $sustitucion['idAlmacen'];
            if (!isset($detalleSustituciones[$clave])) {
                $detalleSustituciones[$clave] = [
                    'nombreArticulo' => $linea['nombreArticulo'],
                    'nombreAlmacen' => $sustitucion['nombreAlmacen'],
                    'cantidad' => 0,
                ];
            }
            $detalleSustituciones[$clave]['cantidad'] += $sustitucion['cantidad'];
        }
    }
    return [
        'lineas' => $planLineas,
        'resumen' => $resumen,
        'sustituciones' => array_values($detalleSustituciones),
    ];
}

function gestaloResumenUnidadesCompra(PDO $pdo, int $idEmpresa, int $idCompra, array $compra): array
{
    return gestaloPlanificarDevolucionCompra($pdo, $idEmpresa, $idCompra, $compra['lineas'])['resumen'];
}

function gestaloRetirarUnidadesDevolucionCompra(
    PDO $pdo,
    int $idEmpresa,
    int $idCompra,
    int $idCuenta,
    array $planLineas
): void {
    $actualizarUnidad = $pdo->prepare(
        'UPDATE vw_gestalo_unidades_inventario
         SET estado = \'retirada\', idAlmacen = NULL, idInmueble = NULL
         WHERE idEmpresa = ? AND idUnidad = ? AND estado = \'en_almacen\' AND idAlmacen = ?'
    );
    $insertarMovimiento = $pdo->prepare(
        'INSERT INTO vw_gestalo_movimientos_inventario
            (idEmpresa, idUnidad, idDetalleCompra, idCuentaConfirmadora,
             fechaMovimiento, fechaConfirmacion, tipoMovimiento, estadoAnterior, estadoNuevo,
             idAlmacenOrigen, motivo)
         VALUES (?, ?, ?, ?, UTC_TIMESTAMP(6), UTC_TIMESTAMP(6),
                 \'devolucion_proveedor\', \'en_almacen\', \'retirada\', ?, ?)'
    );
    $retirar = static function (
        string $sql,
        array $parametros,
        int $cantidad,
        string $idDetalleCompra,
        bool $sustituta
    ) use ($pdo, $idEmpresa, $idCompra, $idCuenta, $actualizarUnidad, $insertarMovimiento): void {
        $restantes = $cantidad;
        while ($restantes > 0) {
            $lote = min(250, $restantes);
            $stmt = $pdo->prepare($sql);
            $stmt->execute([...$parametros, $lote]);
            $unidades = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (count($unidades) !== $lote) {
                throw new DomainException(
                    'Cambió el inventario disponible durante la devolución. No se canceló la compra; revisa y confirma nuevamente.'
                );
            }
            foreach ($unidades as $unidad) {
                $actualizarUnidad->execute([
                    $idEmpresa,
                    $unidad['idUnidad'],
                    $unidad['idAlmacen'],
                ]);
                if ($actualizarUnidad->rowCount() !== 1) {
                    throw new DomainException('Una unidad cambió de ubicación. No se canceló la compra.');
                }
                $insertarMovimiento->execute([
                    $idEmpresa,
                    $unidad['idUnidad'],
                    $idDetalleCompra,
                    $idCuenta,
                    $unidad['idAlmacen'],
                    $sustituta
                        ? 'Devolución al proveedor por cancelación de compra; unidad sustituta del mismo artículo.'
                        : 'Devolución al proveedor por cancelación de compra.',
                ]);
            }
            $restantes -= count($unidades);
        }
    };

    foreach ($planLineas as $linea) {
        $idDetalleCompra = (string) $linea['idDetalleCompra'];
        $retirar(
            'SELECT idUnidad, idAlmacen
             FROM vw_gestalo_unidades_inventario
             WHERE idEmpresa = ? AND idDetalleCompra = ? AND estado = \'en_almacen\'
               AND idAlmacen IS NOT NULL
             ORDER BY idUnidad LIMIT ? FOR UPDATE',
            [$idEmpresa, $idDetalleCompra],
            (int) $linea['cantidadDirecta'],
            $idDetalleCompra,
            false
        );
        foreach ($linea['sustituciones'] as $sustitucion) {
            $retirar(
                'SELECT u.idUnidad, u.idAlmacen
                 FROM vw_gestalo_unidades_inventario AS u
                 WHERE u.idEmpresa = ? AND u.idArticulo = ? AND u.idAlmacen = ?
                   AND u.estado = \'en_almacen\'
                   AND NOT EXISTS (
                       SELECT 1
                       FROM vw_gestalo_compras_detalle AS d
                       WHERE d.idEmpresa = u.idEmpresa AND d.idCompra = ?
                         AND d.idDetalleCompra = u.idDetalleCompra
                   )
                 ORDER BY u.idUnidad LIMIT ? FOR UPDATE',
                [$idEmpresa, $linea['idArticulo'], $sustitucion['idAlmacen'], $idCompra],
                (int) $sustitucion['cantidad'],
                $idDetalleCompra,
                true
            );
        }
    }
}

function gestaloProcesarCompra(
    PDO $pdo,
    int $idEmpresa,
    int $idCuenta,
    array $confirmado,
    string $nombreEmpresa
): array {
    if ($idEmpresa < 1 || $idCuenta < 1
        || !isset($confirmado['datos'], $confirmado['antes'], $confirmado['detalles'])) {
        throw new InvalidArgumentException('Los datos confirmados de la compra no son válidos.');
    }
    $operacion = $confirmado['datos']['operacion'] ?? null;
    if ($operacion === 'recibir') {
        $resultado = gestaloRegistrarMovimientoInventario(
            $pdo,
            $idEmpresa,
            $idCuenta,
            $confirmado,
            $nombreEmpresa
        );
        return $resultado + [
            'operacion' => 'recibir',
            'idCompra' => (string) $confirmado['antes']['idCompra'],
        ];
    }
    if (!in_array($operacion, ['crear', 'editar', 'ordenar', 'cancelar'], true)) {
        throw new InvalidArgumentException('La operación de compra no es válida.');
    }

    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $idCompra = isset($confirmado['datos']['idCompra'])
            ? (int) $confirmado['datos']['idCompra'] : 0;
        if ($idCompra > 0) {
            $stmt = $pdo->prepare(
                'SELECT idCompra FROM vw_gestalo_compras
                 WHERE idEmpresa = ? AND idCompra = ? FOR UPDATE'
            );
            $stmt->execute([$idEmpresa, $idCompra]);
            if ($stmt->fetchColumn() === false) {
                throw new DomainException('La compra ya no está disponible.');
            }
        }
        $actual = gestaloPrepararDatosCompra(
            $pdo,
            $idEmpresa,
            $nombreEmpresa,
            $confirmado['datos']
        );
        if ($actual['datos'] !== $confirmado['datos']
            || $actual['antes'] !== $confirmado['antes']
            || $actual['detalles'] !== $confirmado['detalles']) {
            throw new DomainException('La compra cambió desde la confirmación. Revisa y solicita nuevamente la acción.');
        }
        if ($actual['sinCambios']) {
            $pdo->commit();
            return ['operacion' => $operacion, 'idCompra' => $idCompra, 'sinCambios' => true];
        }

        if ($operacion === 'crear') {
            $datos = $actual['datos'];
            $stmt = $pdo->prepare(
                'INSERT INTO vw_gestalo_compras
                    (idEmpresa, idProveedor, idAlmacenDestino, fechaCompra, moneda, estado, observaciones)
                 VALUES (?, ?, ?, ?, ?, \'borrador\', ?)'
            );
            $stmt->execute([
                $idEmpresa,
                $datos['idProveedor'],
                $datos['idAlmacenDestino'],
                $datos['fechaCompra'],
                $datos['moneda'],
                $datos['observaciones'] !== '' ? $datos['observaciones'] : null,
            ]);
            $idCompra = (int) $pdo->lastInsertId();
            if ($idCompra < 1) {
                throw new RuntimeException('No se pudo obtener el identificador de la compra.');
            }
            $insertar = $pdo->prepare(
                'INSERT INTO vw_gestalo_compras_detalle
                    (idEmpresa, idCompra, idArticulo, cantidadSolicitada, costoUnitario, fechaVencimiento)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            foreach ($datos['lineas'] as $linea) {
                $insertar->execute([
                    $idEmpresa,
                    $idCompra,
                    $linea['idArticulo'],
                    $linea['cantidadSolicitada'],
                    $linea['costoUnitario'],
                    $linea['fechaVencimiento'] !== '' ? $linea['fechaVencimiento'] : null,
                ]);
            }
        } elseif ($operacion === 'editar') {
            $datos = $actual['datos'];
            $stmt = $pdo->prepare(
                'UPDATE vw_gestalo_compras
                 SET idProveedor = ?, idAlmacenDestino = ?, fechaCompra = ?, moneda = ?, observaciones = ?
                 WHERE idEmpresa = ? AND idCompra = ? AND estado = \'borrador\''
            );
            $stmt->execute([
                $datos['idProveedor'],
                $datos['idAlmacenDestino'],
                $datos['fechaCompra'],
                $datos['moneda'],
                $datos['observaciones'] !== '' ? $datos['observaciones'] : null,
                $idEmpresa,
                $idCompra,
            ]);
            $actuales = array_column($actual['antes']['lineas'], null, 'idDetalleCompra');
            $actualizar = $pdo->prepare(
                'UPDATE vw_gestalo_compras_detalle
                 SET idArticulo = ?, cantidadSolicitada = ?, costoUnitario = ?, fechaVencimiento = ?
                 WHERE idEmpresa = ? AND idCompra = ? AND idDetalleCompra = ?'
            );
            $insertar = $pdo->prepare(
                'INSERT INTO vw_gestalo_compras_detalle
                    (idEmpresa, idCompra, idArticulo, cantidadSolicitada, costoUnitario, fechaVencimiento)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            foreach ($datos['lineas'] as $linea) {
                $parametros = [
                    $linea['idArticulo'],
                    $linea['cantidadSolicitada'],
                    $linea['costoUnitario'],
                    $linea['fechaVencimiento'] !== '' ? $linea['fechaVencimiento'] : null,
                ];
                if ($linea['idDetalleCompra'] !== '') {
                    $actualizar->execute([
                        ...$parametros,
                        $idEmpresa,
                        $idCompra,
                        $linea['idDetalleCompra'],
                    ]);
                    unset($actuales[$linea['idDetalleCompra']]);
                } else {
                    $insertar->execute([
                        $idEmpresa,
                        $idCompra,
                        ...$parametros,
                    ]);
                }
            }
            foreach ($datos['eliminarDetalleCompra'] as $idDetalle) {
                if (!isset($actuales[$idDetalle])) {
                    throw new DomainException('Un artículo que intentas quitar ya no pertenece a la compra.');
                }
                $stmt = $pdo->prepare(
                    'DELETE FROM vw_gestalo_compras_detalle
                     WHERE idEmpresa = ? AND idCompra = ? AND idDetalleCompra = ?'
                );
                $stmt->execute([$idEmpresa, $idCompra, $idDetalle]);
                if ($stmt->rowCount() !== 1) {
                    throw new DomainException('No se pudo quitar un artículo de la compra.');
                }
                unset($actuales[$idDetalle]);
            }
        } elseif ($operacion === 'ordenar') {
            $stmt = $pdo->prepare(
                'UPDATE vw_gestalo_compras SET estado = \'ordenada\'
                 WHERE idEmpresa = ? AND idCompra = ? AND estado = \'borrador\''
            );
            $stmt->execute([$idEmpresa, $idCompra]);
            if ($stmt->rowCount() !== 1) {
                throw new DomainException('La compra cambió y no se pudo ordenar.');
            }
        } else {
            if ($actual['datos']['manejoRecibido'] === 'devolver') {
                $planDevolucion = $actual['datos']['planDevolucion'] ?? null;
                if (!is_array($planDevolucion)) {
                    throw new DomainException('No se pudo validar el plan de devolución. No se canceló la compra.');
                }
                gestaloRetirarUnidadesDevolucionCompra(
                    $pdo,
                    $idEmpresa,
                    $idCompra,
                    $idCuenta,
                    $planDevolucion
                );
            }
            $stmt = $pdo->prepare(
                'UPDATE vw_gestalo_compras SET estado = \'cancelada\'
                 WHERE idEmpresa = ? AND idCompra = ? AND estado IN (\'borrador\', \'ordenada\', \'recibida\')'
            );
            $stmt->execute([$idEmpresa, $idCompra]);
            if ($stmt->rowCount() !== 1) {
                throw new DomainException('La compra cambió y no se pudo cancelar.');
            }
        }
        gestaloRegistrarEventoCompra(
            $pdo,
            $idEmpresa,
            $idCompra,
            $idCuenta,
            match ($operacion) {
                'crear' => 'creada',
                'editar' => 'editada',
                'ordenar' => 'ordenada',
                'cancelar' => 'cancelada',
            }
        );
        $pdo->commit();
        return ['operacion' => $operacion, 'idCompra' => $idCompra, 'sinCambios' => false];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
