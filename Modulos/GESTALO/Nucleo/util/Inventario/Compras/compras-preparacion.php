<?php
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

