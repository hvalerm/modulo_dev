<?php
function gestaloValidarFormularioMovimiento(array $entrada): array
{
    $tipo = $entrada['tipoMovimiento'] ?? null;
    $tipos = [
        'recepcion',
        'traslado',
        'asignacion_inmueble',
        'inicio_mantenimiento',
        'fin_mantenimiento',
        'consumo',
        'baja',
        'devolucion_proveedor',
        'perdida',
    ];
    if (!is_string($tipo) || !in_array($tipo, $tipos, true)) {
        throw new InvalidArgumentException('Selecciona un tipo de movimiento válido.');
    }

    $motivo = $entrada['motivo'] ?? '';
    if (!is_string($motivo) || mb_strlen(trim($motivo), 'UTF-8') > 500) {
        throw new InvalidArgumentException('El motivo debe tener como máximo 500 caracteres.');
    }
    $datos = ['tipoMovimiento' => $tipo, 'motivo' => trim($motivo)];

    if ($tipo === 'recepcion') {
        $idDetalle = filter_var(
            $entrada['idDetalleCompra'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        $cantidad = filter_var(
            $entrada['cantidad'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => GESTALO_MAX_UNIDADES_MOVIMIENTO]]
        );
        if ($idDetalle === false || $cantidad === false) {
            throw new InvalidArgumentException(
                'Selecciona una línea de compra y una cantidad entre 1 y '
                . GESTALO_MAX_UNIDADES_MOVIMIENTO . ' unidades.'
            );
        }
        return $datos + [
            'idDetalleCompra' => (string) $idDetalle,
            'cantidad' => (string) $cantidad,
        ];
    }

    $idArticulo = filter_var(
        $entrada['idArticulo'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    $idsEntrada = $entrada['idUnidades'] ?? null;
    if ($idArticulo === false || !is_array($idsEntrada)
        || count($idsEntrada) < 1 || count($idsEntrada) > GESTALO_MAX_UNIDADES_MOVIMIENTO
        || array_keys($idsEntrada) !== range(0, count($idsEntrada) - 1)) {
        throw new InvalidArgumentException(
            'Selecciona un artículo y entre 1 y ' . GESTALO_MAX_UNIDADES_MOVIMIENTO . ' unidades.'
        );
    }
    $ids = [];
    foreach ($idsEntrada as $idEntrada) {
        $idUnidad = filter_var($idEntrada, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($idUnidad === false) {
            throw new InvalidArgumentException('La selección de unidades no es válida.');
        }
        $ids[] = (string) $idUnidad;
    }
    if (count(array_unique($ids)) !== count($ids)) {
        throw new InvalidArgumentException('No repitas una unidad en el mismo movimiento.');
    }
    $datos['idArticulo'] = (string) $idArticulo;
    $datos['idUnidades'] = $ids;

    if (in_array($tipo, ['traslado', 'asignacion_inmueble'], true)) {
        $destino = $entrada['destino'] ?? null;
        if (!is_string($destino)
            || !preg_match('/\A(almacen|inmueble):([1-9][0-9]*)\z/', $destino, $coincidencias)
            || filter_var($coincidencias[2], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            throw new InvalidArgumentException('Selecciona una ubicación de destino válida.');
        }
        if ($tipo === 'asignacion_inmueble' && $coincidencias[1] !== 'inmueble') {
            throw new InvalidArgumentException('La asignación requiere un inmueble de destino.');
        }
        $datos['destino'] = $coincidencias[1] . ':' . (int) $coincidencias[2];
    }
    return $datos;
}

function gestaloEtiquetaTipoMovimientoInventario(string $tipo): string
{
    return match ($tipo) {
        'recepcion' => 'Recepción de compra',
        'traslado' => 'Traslado',
        'asignacion_inmueble' => 'Asignación a inmueble',
        'devolucion_proveedor' => 'Devolución al proveedor',
        'inicio_mantenimiento' => 'Inicio de mantenimiento',
        'fin_mantenimiento' => 'Fin de mantenimiento',
        'consumo' => 'Consumo',
        'ajuste' => 'Ajuste de inventario',
        'baja' => 'Baja o retiro',
        'perdida' => 'Pérdida',
        default => throw new InvalidArgumentException('El tipo de movimiento no es válido.'),
    };
}

function gestaloTiposOperacionDisponiblesPorTipoArticulo(string $tipoArticulo): array
{
    $comunes = ['traslado', 'asignacion_inmueble', 'baja', 'perdida'];
    return match ($tipoArticulo) {
        'consumible' => [...$comunes, 'consumo'],
        'duradero' => [...$comunes, 'inicio_mantenimiento', 'fin_mantenimiento'],
        default => throw new InvalidArgumentException('El tipo de artículo no es válido.'),
    };
}

function gestaloUnidadAdmiteMovimiento(array $unidad, string $tipo): bool
{
    $estado = (string) ($unidad['estado'] ?? '');
    $tipoArticulo = (string) ($unidad['tipoArticulo'] ?? '');
    return match ($tipo) {
        'traslado' => in_array($estado, ['en_almacen', 'en_inmueble'], true),
        'asignacion_inmueble' => $estado === 'en_almacen',
        'inicio_mantenimiento' => $tipoArticulo === 'duradero'
            && in_array($estado, ['en_almacen', 'en_inmueble'], true),
        'fin_mantenimiento' => $tipoArticulo === 'duradero' && $estado === 'en_mantenimiento',
        'consumo' => $tipoArticulo === 'consumible'
            && in_array($estado, ['en_almacen', 'en_inmueble'], true),
        'baja', 'perdida' => in_array($estado, ['en_almacen', 'en_inmueble', 'en_mantenimiento'], true),
        'devolucion_proveedor' => $estado === 'en_almacen',
        default => false,
    };
}

function gestaloConstruirTransicionUnidadInventario(
    string $tipo,
    array $unidad,
    ?array $destino = null
): array {
    if (!gestaloUnidadAdmiteMovimiento($unidad, $tipo)) {
        throw new DomainException('Una o más unidades ya no admiten este tipo de movimiento.');
    }
    $estadoAnterior = (string) $unidad['estado'];
    $idAlmacenOrigen = $unidad['idAlmacen'] === null ? null : (int) $unidad['idAlmacen'];
    $idInmuebleOrigen = $unidad['idInmueble'] === null ? null : (int) $unidad['idInmueble'];
    $estadoNuevo = $estadoAnterior;
    $idAlmacenDestino = $idAlmacenOrigen;
    $idInmuebleDestino = $idInmuebleOrigen;

    if (in_array($tipo, ['traslado', 'asignacion_inmueble'], true)) {
        if ($destino === null || !in_array($destino['tipo'] ?? null, ['almacen', 'inmueble'], true)
            || (int) ($destino['id'] ?? 0) < 1) {
            throw new InvalidArgumentException('La ubicación de destino no es válida.');
        }
        $inmuebleOrigen = $idInmuebleOrigen
            ?? (isset($unidad['idInmuebleAlmacen']) ? (int) $unidad['idInmuebleAlmacen'] : null);
        if ($destino['tipo'] === 'inmueble' && $inmuebleOrigen === (int) $destino['id']) {
            throw new DomainException('El destino ya es la ubicación actual de una o más unidades.');
        }
        if ($tipo === 'asignacion_inmueble' && ($destino['tipo'] !== 'inmueble' || $estadoAnterior !== 'en_almacen')) {
            throw new DomainException('Solo se puede asignar a un inmueble una unidad que esté en un almacén.');
        }
        if ($destino['tipo'] === 'almacen') {
            if ($idAlmacenOrigen === (int) $destino['id'] && $idInmuebleOrigen === null) {
                throw new DomainException('El destino ya es la ubicación actual de una o más unidades.');
            }
            $estadoNuevo = 'en_almacen';
            $idAlmacenDestino = (int) $destino['id'];
            $idInmuebleDestino = null;
        } else {
            if ($idInmuebleOrigen === (int) $destino['id'] && $idAlmacenOrigen === null) {
                throw new DomainException('El destino ya es la ubicación actual de una o más unidades.');
            }
            $estadoNuevo = 'en_inmueble';
            $idAlmacenDestino = null;
            $idInmuebleDestino = (int) $destino['id'];
        }
    } elseif ($tipo === 'inicio_mantenimiento') {
        $estadoNuevo = 'en_mantenimiento';
    } elseif ($tipo === 'fin_mantenimiento') {
        $estadoNuevo = $idAlmacenOrigen === null ? 'en_inmueble' : 'en_almacen';
    } elseif ($tipo === 'consumo') {
        $estadoNuevo = 'consumida';
        $idAlmacenDestino = null;
        $idInmuebleDestino = null;
    } elseif (in_array($tipo, ['baja', 'devolucion_proveedor'], true)) {
        $estadoNuevo = 'retirada';
        $idAlmacenDestino = null;
        $idInmuebleDestino = null;
    } elseif ($tipo === 'perdida') {
        $estadoNuevo = 'perdida';
        $idAlmacenDestino = null;
        $idInmuebleDestino = null;
    } else {
        throw new InvalidArgumentException('El tipo de movimiento no es válido.');
    }

    return [
        'estadoAnterior' => $estadoAnterior,
        'estadoNuevo' => $estadoNuevo,
        'idAlmacenOrigen' => $idAlmacenOrigen,
        'idInmuebleOrigen' => $idInmuebleOrigen,
        'idAlmacenDestino' => $idAlmacenDestino,
        'idInmuebleDestino' => $idInmuebleDestino,
    ];
}

