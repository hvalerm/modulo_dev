<?php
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

