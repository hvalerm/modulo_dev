<?php
require_once __DIR__ . '/monedas.php';

function gestaloValidarGastosFijos(mixed $entrada): array
{
    if (!is_array($entrada) || !array_is_list($entrada)) {
        throw new InvalidArgumentException('Los gastos fijos no son válidos.');
    }

    $gastos = [];
    $fijos = [];
    foreach ($entrada as $gasto) {
        if (!is_array($gasto)
            || array_diff(array_keys($gasto), ['tipo', 'nombre', 'importe', 'moneda', 'diaCobro'])
            || !is_string($gasto['tipo'] ?? null)
            || !is_string($gasto['nombre'] ?? null)
            || !is_string($gasto['importe'] ?? null)
            || !is_string($gasto['moneda'] ?? null)
            || !is_string($gasto['diaCobro'] ?? null)) {
            throw new InvalidArgumentException('Completa los datos de cada gasto fijo.');
        }

        $tipo = $gasto['tipo'];
        $nombre = trim($gasto['nombre']);
        if (!in_array($tipo, ['alquiler', 'mantenimiento', 'administracion', 'personalizado'], true)) {
            throw new InvalidArgumentException('El tipo de gasto fijo no es válido.');
        }
        if ($tipo === 'personalizado') {
            if ($nombre === '' || mb_strlen($nombre, 'UTF-8') > 100) {
                throw new InvalidArgumentException('Indica un nombre de gasto de hasta 100 caracteres.');
            }
        } elseif ($nombre !== '') {
            throw new InvalidArgumentException('Las categorías predefinidas no admiten un nombre personalizado.');
        } elseif (isset($fijos[$tipo])) {
            throw new InvalidArgumentException('Las categorías de gastos fijos no pueden repetirse.');
        } else {
            $fijos[$tipo] = true;
        }

        if (!preg_match('/\A0*(?:[1-9]|[12][0-9]|3[01])\z/', $gasto['diaCobro'])) {
            throw new InvalidArgumentException('Selecciona un día de cobro entre 1 y 31.');
        }
        $gastos[] = [
            'tipo' => $tipo,
            'nombre' => $tipo === 'personalizado' ? $nombre : null,
            'importe' => gestaloValidarPrecio($gasto['importe']),
            'moneda' => gestaloValidarTipoMoneda($gasto['moneda']),
            'diaCobro' => (int) $gasto['diaCobro'],
        ];
    }
    return $gastos;
}

function gestaloGastosFijosDesdeFormulario(mixed $fijos, mixed $personalizados): array
{
    if (!is_array($fijos) || !is_array($personalizados)
        || array_diff(array_keys($fijos), ['alquiler', 'mantenimiento', 'administracion'])) {
        throw new InvalidArgumentException('Los gastos fijos no son válidos.');
    }
    $entrada = [];
    foreach ($fijos as $tipo => $gasto) {
        if (!is_array($gasto) || array_diff(array_keys($gasto), ['activo', 'importe', 'moneda', 'diaCobro'])
            || (array_key_exists('activo', $gasto) && $gasto['activo'] !== '1')) {
            throw new InvalidArgumentException('Las opciones de gastos fijos no son válidas.');
        }
        foreach (['importe', 'moneda', 'diaCobro'] as $campo) {
            if (array_key_exists($campo, $gasto) && !is_string($gasto[$campo])) {
                throw new InvalidArgumentException('Los datos del gasto fijo no son válidos.');
            }
        }
        if (isset($gasto['activo'])) {
            $entrada[] = ['tipo' => $tipo, 'nombre' => '', 'importe' => $gasto['importe'] ?? null,
                'moneda' => $gasto['moneda'] ?? null, 'diaCobro' => $gasto['diaCobro'] ?? null];
        }
    }
    foreach ($personalizados as $gasto) {
        if (!is_array($gasto) || array_diff(array_keys($gasto), ['nombre', 'importe', 'moneda', 'diaCobro'])) {
            throw new InvalidArgumentException('Los gastos personalizados no son válidos.');
        }
        $entrada[] = ['tipo' => 'personalizado', 'nombre' => $gasto['nombre'] ?? null,
            'importe' => $gasto['importe'] ?? null, 'moneda' => $gasto['moneda'] ?? null,
            'diaCobro' => $gasto['diaCobro'] ?? null];
    }
    return gestaloValidarGastosFijos($entrada);
}

function gestaloListarGastosMensuales(PDO $pdo, int $empresa, int $actor, int $inmueble): array
{
    $stmt = $pdo->prepare('CALL sp_gestalo_gastos_mensuales_listar(?, ?, ?)');
    $stmt->execute([$empresa, $actor, $inmueble]);
    $gastos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    return $gastos;
}

function gestaloCargoMensualActual(PDO $pdo, int $empresa, int $actor, int $gasto, int $anio, int $mes): ?array
{
    $stmt = $pdo->prepare('CALL sp_gestalo_gastos_mensuales_historial_cargos(?, ?, ?)');
    $stmt->execute([$empresa, $actor, $gasto]);
    $actual = null;
    while ($fila = $stmt->fetch(PDO::FETCH_ASSOC)) {
        if ((int) $fila['periodoAnio'] === $anio && (int) $fila['periodoMes'] === $mes) {
            $actual = [
                'versionCargo' => (string) $fila['versionCargo'], 'estado' => $fila['estado'],
                'importe' => $fila['importe'], 'moneda' => $fila['moneda'],
                'zonaHoraria' => $fila['zonaHoraria'],
            ];
        }
    }
    $stmt->closeCursor();
    return $actual;
}

function gestaloPrepararGestionGasto(PDO $pdo, int $empresa, int $actor, string $nombreEmpresa, ?array $formulario = null): array
{
    $formulario ??= $_POST;
    $idInmueble = filter_var($formulario['idInmueble'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $accion = $formulario['accionGasto'] ?? null;
    if ($actor < 1 || $idInmueble === false || $idInmueble === null || !is_string($accion)
        || !in_array($accion, ['crear_personalizado', 'actualizar', 'reactivar', 'deshabilitar', 'eliminar_personalizado'], true)) {
        throw new InvalidArgumentException('La solicitud del gasto no es válida.');
    }
    $inmueble = gestaloBuscarInmueble($pdo, $empresa, $idInmueble);
    if ($inmueble === null || (int) $inmueble['eliminado'] !== 0) {
        throw new DomainException('El inmueble ya no está disponible.');
    }
    if (!in_array($inmueble['zonaHoraria'], DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
        throw new DomainException('La zona horaria del inmueble no es válida. Corrígela antes de gestionar gastos.');
    }
    $fecha = new DateTimeImmutable('now', new DateTimeZone($inmueble['zonaHoraria']));
    $anio = (int) $fecha->format('Y');
    $mes = (int) $fecha->format('n');
    $gastos = gestaloListarGastosMensuales($pdo, $empresa, $actor, $idInmueble);
    $gasto = null;
    $idGasto = null;
    $revision = null;
    if ($accion !== 'crear_personalizado') {
        $idGasto = filter_var($formulario['idGasto'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $revision = filter_var($formulario['revision'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($idGasto === false || $idGasto === null || $revision === false || $revision === null) {
            throw new InvalidArgumentException('El gasto o su revisión no son válidos.');
        }
        foreach ($gastos as $fila) {
            if ((int) $fila['idGasto'] === $idGasto) {
                $gasto = $fila;
                break;
            }
        }
        if ($gasto === null || (int) $gasto['versionActual'] !== $revision) {
            throw new DomainException('El gasto cambió o ya no está disponible. Recarga la página.');
        }
        $activo = (int) $gasto['habilitado'] === 1;
        $configurado = (int) $gasto['configurado'] === 1;
        if (($accion === 'actualizar' && $configurado && !$activo)
            || ($accion === 'reactivar' && (!$configurado || $activo))
            || ($accion === 'deshabilitar' && (!$configurado || !$activo))
            || ($accion === 'eliminar_personalizado' && $gasto['tipoGasto'] !== 'personalizado')) {
            throw new DomainException('La acción no corresponde al estado actual del gasto.');
        }
        if ($gasto['tipoGasto'] !== 'personalizado'
            && ((in_array($accion, ['actualizar', 'reactivar'], true) && ($formulario['gastoActivo'] ?? null) !== '1')
                || ($accion === 'deshabilitar' && array_key_exists('gastoActivo', $formulario)))) {
            throw new InvalidArgumentException('La casilla del gasto no corresponde a la acción seleccionada.');
        }
    }
    $datos = ['idInmueble' => (string) $idInmueble, 'accion' => 'gasto_mensual', 'accionGasto' => $accion];
    if ($gasto !== null) {
        $datos += ['idGasto' => (string) $idGasto, 'revision' => (string) $revision];
        if ($gasto['tipoGasto'] !== 'personalizado' && in_array($accion, ['actualizar', 'reactivar'], true)) {
            $datos['gastoActivo'] = '1';
        }
    }
    $detalles = [
        ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
        ['etiqueta' => 'Inmueble', 'nuevo' => $inmueble['nombreInmueble']],
    ];
    $cargo = null;
    $sinCambios = false;
    if (in_array($accion, ['actualizar', 'reactivar', 'crear_personalizado'], true)) {
        $tipo = $gasto['tipoGasto'] ?? 'personalizado';
        $entrada = [[
            'tipo' => $tipo,
            'nombre' => $tipo === 'personalizado' ? ($formulario['nombre'] ?? null) : '',
            'importe' => $formulario['importe'] ?? null,
            'moneda' => $formulario['moneda'] ?? null,
            'diaCobro' => $formulario['diaCobro'] ?? null,
        ]];
        $validado = gestaloValidarGastosFijos($entrada)[0];
        $datos += ['nombre' => $validado['nombre'] ?? '', 'importe' => $validado['importe'],
            'moneda' => $validado['moneda'], 'diaCobro' => (string) $validado['diaCobro']];
        $sinCambios = $accion === 'actualizar' && (int) $gasto['configurado'] === 1
            && ($validado['nombre'] ?? '') === ($tipo === 'personalizado' ? $gasto['nombreGasto'] : '')
            && $validado['importe'] === gestaloValidarPrecio((string) $gasto['importe'])
            && $validado['moneda'] === $gasto['moneda']
            && $validado['diaCobro'] === (int) $gasto['diaCobro'];
        $detalles[] = ['etiqueta' => 'Gasto', 'nuevo' => $validado['nombre'] ?? $gasto['nombreGasto']];
        $detalles[] = ['etiqueta' => 'Configuración mensual', 'nuevo' => $validado['importe'] . ' '
            . $validado['moneda'] . '; día de pago ' . $validado['diaCobro']];
        $detalles[] = ['etiqueta' => 'Cargo simulado', 'nuevo' => $sinCambios
            ? 'Sin cambios en la configuración; el cargo actual no se modificará.'
            : 'Se creará o actualizará el cargo del mes actual; los meses anteriores no cambian.'];
    } else {
        $cargo = gestaloCargoMensualActual($pdo, $empresa, $actor, $idGasto, $anio, $mes);
        $periodo = sprintf('%04d-%02d', $anio, $mes);
        $versionCargo = $cargo['versionCargo'] ?? 'ausente';
        if (($formulario['periodoCargo'] ?? null) !== $periodo
            || ($formulario['versionCargo'] ?? null) !== $versionCargo) {
            throw new DomainException('El cargo o el mes cambió. Recarga la página y vuelve a elegir.');
        }
        $decision = $formulario['decisionCargo'] ?? null;
        $opciones = $cargo === null ? ['crear', 'sin_cargo'] : ['mantener', 'deshabilitar'];
        if (!is_string($decision) || !in_array($decision, $opciones, true)) {
            throw new InvalidArgumentException('Elige qué hacer con el cargo del mes actual.');
        }
        $datos += ['decisionCargo' => $decision, 'periodoCargo' => $periodo, 'versionCargo' => $versionCargo];
        $detalles[] = ['etiqueta' => 'Gasto', 'nuevo' => $gasto['nombreGasto']];
        $detalles[] = ['etiqueta' => 'Acción', 'nuevo' => $accion === 'deshabilitar'
            ? 'Deshabilitar conservando los datos para una posible reactivación.'
            : 'Eliminar lógicamente. Este gasto no se podrá restaurar.'];
        $detalles[] = ['etiqueta' => 'Cargo simulado del mes actual', 'nuevo' => [
            'crear' => 'Crear y conservar el cargo', 'sin_cargo' => 'No crear un cargo',
            'mantener' => 'Conservar el cargo', 'deshabilitar' => 'Deshabilitar el cargo',
        ][$decision]];
    }
    return [
        'datos' => $datos, 'antes' => ['gasto' => $gasto, 'cargo' => $cargo,
            'zona' => $inmueble['zonaHoraria'], 'anio' => $anio, 'mes' => $mes],
        'detalles' => $detalles, 'titulo' => 'Confirmar gasto fijo', 'sinCambios' => $sinCambios,
        'confirmacionObligatoria' => $accion === 'reactivar',
    ];
}

function gestaloPrepararLoteGastos(PDO $pdo, int $empresa, int $actor, int $idInmueble, string $nombreEmpresa, mixed $formularios): array
{
    if (!is_array($formularios) || !array_is_list($formularios)) {
        throw new InvalidArgumentException('Los gastos pendientes no son válidos.');
    }
    $preparados = [];
    $ids = [];
    foreach ($formularios as $formulario) {
        if (!is_array($formulario) || array_is_list($formulario)
            || array_diff(array_keys($formulario), ['accionGasto', 'idGasto', 'revision', 'gastoActivo',
                'nombre', 'importe', 'moneda', 'diaCobro', 'periodoCargo', 'versionCargo', 'decisionCargo'])) {
            throw new InvalidArgumentException('Los datos de un gasto pendiente no son válidos.');
        }
        foreach ($formulario as $valor) {
            if (!is_string($valor)) throw new InvalidArgumentException('Los datos de un gasto pendiente no son válidos.');
        }
        if (isset($formulario['idGasto'])) {
            $id = filter_var($formulario['idGasto'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false || isset($ids[$id])) {
                throw new InvalidArgumentException('Un gasto pendiente es inválido o está repetido.');
            }
            $ids[$id] = true;
        }
        $formulario['idInmueble'] = (string) $idInmueble;
        $preparados[] = gestaloPrepararGestionGasto($pdo, $empresa, $actor, $nombreEmpresa, $formulario);
    }
    return $preparados;
}

function gestaloOperacionesLoteGastos(array $preparados): array
{
    $operaciones = [];
    foreach ($preparados as $preparado) {
        if ($preparado['sinCambios']) continue;
        $datos = $preparado['datos'];
        $antes = $preparado['antes'];
        $cargo = $antes['cargo'];
        $requiereCargo = in_array($datos['accionGasto'], ['deshabilitar', 'eliminar_personalizado'], true);
        $operaciones[] = [
            'idGasto' => isset($datos['idGasto']) ? (int) $datos['idGasto'] : null,
            'accion' => $datos['accionGasto'],
            'revisionEsperada' => isset($datos['revision']) ? (int) $datos['revision'] : null,
            'nombrePersonalizado' => ($datos['nombre'] ?? '') !== '' ? $datos['nombre'] : null,
            'importe' => $datos['importe'] ?? null,
            'moneda' => $datos['moneda'] ?? null,
            'diaCobro' => isset($datos['diaCobro']) ? (int) $datos['diaCobro'] : null,
            'decisionCargoActual' => $datos['decisionCargo'] ?? null,
            'cargoEsperado' => $requiereCargo ? [
                'periodoAnio' => $antes['anio'], 'periodoMes' => $antes['mes'],
                'zonaPeriodoConfirmado' => $antes['zona'],
                'existe' => $cargo === null ? 0 : 1,
                'versionCargo' => $cargo === null ? null : (int) $cargo['versionCargo'],
                'zonaCargoHoraria' => $cargo['zonaHoraria'] ?? null,
            ] : null,
            'motivo' => null,
        ];
    }
    return $operaciones;
}

function gestaloGuardarGestionGasto(PDO $pdo, int $empresa, int $actor, array $confirmacion): bool
{
    if ($confirmacion['sinCambios']) {
        return false;
    }
    $datos = $confirmacion['datos'];
    $antes = $confirmacion['antes'];
    $fecha = new DateTimeImmutable('now', new DateTimeZone($antes['zona']));
    if ((int) $fecha->format('Y') !== $antes['anio'] || (int) $fecha->format('n') !== $antes['mes']) {
        throw new DomainException('Cambió el mes del inmueble. Revisa nuevamente la operación.');
    }
    $stmt = $pdo->prepare('CALL sp_gestalo_gastos_mensuales_guardar(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, @gestalo_gasto_resultado)');
    $stmt->execute([
        $empresa, $actor, (int) $datos['idInmueble'], isset($datos['idGasto']) ? (int) $datos['idGasto'] : null,
        $datos['accionGasto'], isset($datos['revision']) ? (int) $datos['revision'] : null,
        ($datos['nombre'] ?? '') !== '' ? $datos['nombre'] : null,
        $datos['importe'] ?? null, $datos['moneda'] ?? null,
        isset($datos['diaCobro']) ? (int) $datos['diaCobro'] : null,
        $antes['anio'], $antes['mes'], $antes['zona'], $datos['decisionCargo'] ?? null, null,
    ]);
    $stmt->closeCursor();
    return true;
}
