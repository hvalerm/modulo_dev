<?php
require_once __DIR__ . '/../../../../Nucleo/util/db.php';
require_once __DIR__ . '/../../../../Nucleo/util/consultas.php';
require_once __DIR__ . '/../../../util/interacciones.php';
require_once __DIR__ . '/../../../util/tarifa.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
$idEmpresa = (int) $empresa['id_empresa'];
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($metodo, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Método no permitido.');
}
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
if (!is_string($_SESSION['csrf'] ?? null)) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$accionInteraccion = ($_POST['accion'] ?? null) === 'gasto_mensual' ? 'gasto_mensual' : 'inmueble_actualizar';
$confirmacion = gestaloLeerDecision($accionInteraccion, $idEmpresa, $_SESSION['csrf']);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_inmueble_actualizado'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_inmueble_actualizado'][$idEmpresa]);
$idInmueble = null;
$idGet = isset($_GET['idInmueble'])
    ? filter_var($_GET['idInmueble'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : null;
if ($metodo === 'POST') {
    $idInmueble = filter_var($_POST['idInmueble'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $token = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
    if (!hash_equals($_SESSION['csrf'], $token)) {
        http_response_code(403);
        $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
    } elseif ($error === '' && ($idInmueble === false || ($idGet !== null && $idGet !== $idInmueble))) {
        http_response_code(400);
        $error = 'El inmueble indicado no es válido.';
    }
} else {
    $idInmueble = $idGet;
    if ($idInmueble === false) {
        http_response_code(400);
        $error = 'El inmueble indicado no es válido.';
    }
}

$inmuebles = [];
$inmueble = null;
$alojamientos = [];
$alojamientoUnico = null;
$disponibleAlojamiento = false;
$habilitadoAlojamiento = false;
$guardado = false;
$guardandoLote = false;
$valores = [];
$gastosMensuales = [];
$cargosActuales = [];
$errorGastos = '';
$monedaPreferida = null;
$fechaGastos = null;
try {
    $pdo = getGestaloPDO();
    if ($error === '') {
        if ($idInmueble !== null) {
            $inmueble = gestaloBuscarInmueble($pdo, $idEmpresa, $idInmueble);
            if ($inmueble === null || (int) $inmueble['eliminado'] !== 0) {
                http_response_code(404);
                $error = 'El inmueble no existe, fue eliminado o no pertenece a esta empresa.';
                $inmueble = null;
            }
        }
        if ($inmueble !== null) {
            if ((int) $inmueble['esAlojamiento'] === 1) {
                $alojamientoUnico = gestaloDatosEdicionInmueble($pdo, $idEmpresa, $idInmueble)['alojamiento'];
                foreach (['descripcionAlojamiento' => 'descripcion',
                    'tipoMonedaAlojamiento' => 'tipoMoneda', 'precioAlojamiento' => 'precio'] as $campo => $columna) {
                    $valores[$campo] = $metodo === 'POST' && $accionInteraccion === 'inmueble_actualizar'
                        ? (is_string($_POST[$campo] ?? null) ? $_POST[$campo] : '')
                        : $alojamientoUnico[$columna];
                }
                $disponibleAlojamiento = $metodo === 'POST' && $accionInteraccion === 'inmueble_actualizar'
                    ? ($_POST['disponibleAlojamiento'] ?? null) === '1' : (int) $alojamientoUnico['disponible'] === 1;
                $habilitadoAlojamiento = $metodo === 'POST' && $accionInteraccion === 'inmueble_actualizar'
                    ? ($_POST['habilitadoAlojamiento'] ?? null) === '1' : (int) $alojamientoUnico['habilitado'] === 1;
            }
            foreach (['nombreInmueble', 'direccionInmueble', 'zonaHoraria', 'horaEntrada', 'horaSalida'] as $campo) {
                $valores[$campo] = $metodo === 'POST' && $accionInteraccion === 'inmueble_actualizar'
                    ? (is_string($_POST[$campo] ?? null) ? $_POST[$campo] : '')
                    : ($inmueble[$campo] ?? '');
            }
            if ($metodo === 'POST' && !$confirmacion['cancelada'] && $accionInteraccion === 'inmueble_actualizar') {
                try {
                    if (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'inmueble_actualizar', $idEmpresa, $empresa['nombre_empresa'])) {
                        if (!$confirmacion['sinCambios']) {
                            $alojamientoNuevo = $alojamientoUnico !== null ? [
                                'descripcion' => $valores['descripcionAlojamiento'],
                                'tipoMoneda' => $valores['tipoMonedaAlojamiento'], 'precio' => $valores['precioAlojamiento'],
                                'disponible' => $disponibleAlojamiento, 'habilitado' => $habilitadoAlojamiento,
                            ] : null;
                            $lote = $confirmacion['antes']['gastosLote'] ?? [];
                            if (gestaloOperacionesLoteGastos($lote) !== []) {
                                $nombreBase = getenv('DB_NAME_GESTALO');
                                if (!is_string($nombreBase) || trim($nombreBase) === '') {
                                    throw new RuntimeException('Falta configurar DB_NAME_GESTALO.');
                                }
                                $conexionLote = crearConexionPDO($nombreBase, '+00:00');
                                $guardandoLote = true;
                                gestaloActualizarInmuebleConGastos(
                                    $conexionLote, $idEmpresa, $idInmueble, (int) ($_SESSION['usuario_id'] ?? 0),
                                    $valores['nombreInmueble'], $valores['direccionInmueble'], $valores['zonaHoraria'],
                                    $valores['horaEntrada'], $valores['horaSalida'], $alojamientoNuevo, $confirmacion['antes']
                                );
                                $guardandoLote = false;
                            } else {
                                $anteriores = $confirmacion['antes'];
                                unset($anteriores['gastosLote']);
                                gestaloActualizarInmueble(
                                    $pdo, $idEmpresa, $idInmueble, $valores['nombreInmueble'], $valores['direccionInmueble'],
                                    $valores['zonaHoraria'], $valores['horaEntrada'], $valores['horaSalida'],
                                    $alojamientoNuevo, $anteriores
                                );
                            }
                            $guardado = true;
                        }
                        $mensaje = $confirmacion['sinCambios'] ? 'No hay cambios que guardar.'
                            : (gestaloOperacionesLoteGastos($confirmacion['antes']['gastosLote'] ?? []) !== []
                                ? 'Los datos del inmueble y los gastos pendientes se actualizaron correctamente.'
                                : ($alojamientoUnico !== null ? 'Los datos del inmueble y su alojamiento se guardaron correctamente.'
                                    : 'Los datos del inmueble se guardaron correctamente.'));
                        $_SESSION['gestalo_inmueble_actualizado'][$idEmpresa] = $mensaje;
                        $parametros = ['empresa' => $idEmpresa, 'idInmueble' => $idInmueble];
                        if (($_GET['embed'] ?? null) === '1') {
                            $parametros['embed'] = '1';
                        }
                        header('Location: actualizar.php?' . http_build_query($parametros), true, 303);
                        exit;
                    }
                } catch (InvalidArgumentException $e) {
                    http_response_code(422);
                    $error = $e->getMessage();
                } catch (DomainException $e) {
                    http_response_code(409);
                    $error = $e->getMessage();
                } catch (PDOException | RuntimeException $e) {
                    error_log('GESTALO: no se pudo actualizar el inmueble y sus gastos: ' . $e->getMessage());
                    http_response_code(503);
                    if ($guardandoLote && $e instanceof PDOException
                        && in_array((int) ($e->errorInfo[1] ?? 0), [1305, 1370], true)) {
                        $error = 'Falta una rutina o permiso para actualizar conjuntamente. Solicita revisar la migración y los permisos; vuelve a cargar el inmueble y revisa el resultado antes de reintentar.';
                    } else {
                        $error = $guardandoLote
                            ? 'No se pudo confirmar si se guardaron el inmueble y los gastos. Vuelve a cargar el inmueble y revisa el resultado antes de reintentar.'
                            : 'No se pudo preparar o guardar la actualización. Inténtalo más tarde.';
                    }
                }
            }
            if ($error === '' || $accionInteraccion === 'inmueble_actualizar') {
                $guardandoGasto = false;
                try {
                    $actor = (int) ($_SESSION['usuario_id'] ?? 0);
                    if ($metodo === 'POST' && !$confirmacion['cancelada'] && $accionInteraccion === 'gasto_mensual') {
                        if (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'gasto_mensual', $idEmpresa, $empresa['nombre_empresa'])) {
                            $guardandoGasto = !$confirmacion['sinCambios'];
                            $modificado = gestaloGuardarGestionGasto($pdo, $idEmpresa, $actor, $confirmacion);
                            $guardandoGasto = false;
                            $_SESSION['gestalo_inmueble_actualizado'][$idEmpresa] = $modificado
                                ? 'El gasto fijo se guardó correctamente.'
                                : 'No hay cambios que guardar en el gasto.';
                            $parametros = ['empresa' => $idEmpresa, 'idInmueble' => $idInmueble];
                            if (($_GET['embed'] ?? null) === '1') $parametros['embed'] = '1';
                            header('Location: actualizar.php?' . http_build_query($parametros) . '#gastos-mensuales', true, 303);
                            exit;
                        }
                        if ($confirmacion['pendiente'] !== null) $confirmacion['pendiente']['accion'] = 'gasto_mensual';
                    }
                } catch (InvalidArgumentException $e) {
                    http_response_code(422);
                    $errorGastos = $e->getMessage();
                } catch (DomainException $e) {
                    http_response_code(409);
                    $errorGastos = $e->getMessage();
                } catch (PDOException | RuntimeException $e) {
                    error_log('GESTALO: no se pudo cargar o guardar el gasto mensual: ' . $e->getMessage());
                    http_response_code(503);
                    $errorGastos = $guardandoGasto
                        ? 'No se pudo confirmar si el gasto se guardó. Usa «Volver a cargar el inmueble» y revísalo antes de volver a intentarlo.'
                        : 'No se pudo preparar la operación del gasto fijo. Inténtalo más tarde.';
                }
                try {
                    $gastosMensuales = gestaloListarGastosMensuales($pdo, $idEmpresa, $actor, $idInmueble);
                    $categorias = array_count_values(array_column($gastosMensuales, 'tipoGasto'));
                    foreach (['alquiler', 'mantenimiento', 'administracion'] as $categoria) {
                        if (($categorias[$categoria] ?? 0) !== 1) {
                            throw new RuntimeException('Falta o está duplicada una identidad fija del inmueble.');
                        }
                    }
                    $monedaPreferida = gestaloMonedaPreferida($pdo, $idEmpresa);
                    if (!in_array($inmueble['zonaHoraria'], DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
                        throw new RuntimeException('La zona horaria del inmueble no es válida.');
                    }
                    $fechaGastos = new DateTimeImmutable('now', new DateTimeZone($inmueble['zonaHoraria']));
                    foreach ($gastosMensuales as $gasto) {
                        if ((int) $gasto['configurado'] === 1) {
                            $cargosActuales[$gasto['idGasto']] = gestaloCargoMensualActual(
                                $pdo, $idEmpresa, $actor, (int) $gasto['idGasto'],
                                (int) $fechaGastos->format('Y'), (int) $fechaGastos->format('n')
                            );
                        }
                    }
                } catch (PDOException | RuntimeException $e) {
                    error_log('GESTALO: no se pudieron cargar los gastos mensuales: ' . $e->getMessage());
                    http_response_code(503);
                    $errorGastos = ($errorGastos !== '' ? $errorGastos . ' ' : '')
                        . 'No se pudieron cargar los gastos fijos. Inténtalo más tarde.';
                    $gastosMensuales = [];
                }
            }
            $alojamientos = gestaloListarEstadosAlojamientos($pdo, $idEmpresa, '', '', $idInmueble);
        }
    }
    $inmuebles = gestaloListarInmueblesNoEliminados($pdo, $idEmpresa);
} catch (DomainException $e) {
    http_response_code(409);
    $error = $e->getMessage();
    if ($errorGastos !== '') $error .= ' ' . $errorGastos;
    $inmueble = null;
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudo actualizar o cargar el inmueble: ' . $e->getMessage());
    http_response_code(503);
    $error = $guardandoLote
        ? 'No se pudo confirmar si se guardaron el inmueble y los gastos. Vuelve a cargar el inmueble y revisa el resultado antes de reintentar.'
        : ($guardado ? 'Los datos se guardaron, pero no se pudieron cargar. Actualiza la página.'
            : 'No se pudieron cargar o guardar los datos. Inténtalo más tarde.');
    if ($errorGastos !== '') $error .= ' ' . $errorGastos;
    $inmueble = null;
    $mensaje = '';
}
if ($error !== '' || $errorGastos !== '') {
    if (isset($confirmacion['pendiente']['token'])) {
        unset($_SESSION['gestalo_confirmaciones'][$confirmacion['pendiente']['token']]);
    }
    $confirmacion['pendiente'] = null;
}
$urlRecargaGastos = 'actualizar.php?' . http_build_query([
    'empresa' => $idEmpresa,
    'idInmueble' => $idInmueble,
] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : [])) . '#gastos-mensuales';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Actualizar datos de inmueble | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1050px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; }
        h1 { margin-top: 0; }
        .contexto-empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; color: #123f57; font-size: 1.05rem; font-weight: 600; line-height: 1.5; overflow-wrap: anywhere; }
        .contexto-empresa strong { font-size: 1.2em; font-weight: 800; }
        label { display: block; margin: 16px 0 7px; font-weight: 600; }
        input, select, textarea { width: 100%; min-width: 0; padding: 11px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        textarea { resize: vertical; }
        .check { display: flex; align-items: center; gap: 9px; }
        .check input { width: auto; }
        fieldset { min-width: 0; margin-top: 24px; padding: 18px; border: 1px solid #aebdc6; border-radius: 7px; }
        legend { font-weight: 600; }
        button, .boton { padding: 11px 16px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; cursor: pointer; }
        .boton { display: inline-block; text-decoration: none; }
        button:hover, .boton:hover { filter: brightness(.9); }
        .cabecera-alojamientos { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 16px; }
        .cabecera-alojamientos h2 { margin: 0; }
        .seleccion { display: grid; grid-template-columns: 1fr 1fr; gap: 28px; margin: 24px 0; }
        .seleccion button, .guardar { margin-top: 16px; }
        .campo { display: flex; gap: 8px; align-items: center; }
        .limpiar { flex-shrink: 0; display: flex; align-items: center; padding: 11px; background: #b52b2b; }
        .limpiar svg { width: 22px; height: 22px; }
        .tabla-contenedor { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; text-align: left; }
        th, td { padding: 10px; border-bottom: 1px solid #dce4e8; }
        th { background: #f5f8fa; }
        .aviso { padding: 12px; border-radius: 7px; }
        .error { background: #fff0ef; color: #8c241d; }
        .gastos-fijos { margin: 24px 0; padding: 18px; border: 1px solid #aebdc6; border-radius: 7px; }
        .gasto-fila { display: grid; grid-template-columns: minmax(160px, 1fr) minmax(130px, 1fr) minmax(150px, 1fr) minmax(90px, .7fr); gap: 12px; align-items: end; }
        .gasto-fila label { margin-top: 12px; }
        .gasto-campos { display: contents; }
        .gasto-campos[hidden], .gasto-guardar[hidden], .gasto-desactivar[hidden], #nuevo-gasto[hidden], #agregar-gasto[hidden] { display: none; }
        .gasto-personalizado { margin-top: 16px; padding-top: 8px; border-top: 1px solid #dce4e8; }
        .gastos-fijos button { margin-top: 14px; }
        .gastos-fijos .quitar-gasto-nuevo { background: #8c241d; }
        .gasto-personalizado details { margin-top: 16px; }
        summary { cursor: pointer; font-weight: 600; }
        @media (max-width: 720px) { .gasto-fila { grid-template-columns: 1fr; gap: 0; } }
        @media (max-width: 700px) { .seleccion { grid-template-columns: 1fr; } body { padding: 12px; } main { padding: 20px; } }
    </style>
    <link rel="stylesheet" href="../../../../Nucleo/tablas.css">
    <script src="../../../../Nucleo/tablas.js" defer></script>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <h1>Actualizar datos de inmueble</h1>
    <p class="contexto-empresa">Actualizando inmueble de empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if (($guardandoLote || ($errorGastos !== '' && $inmueble === null)) && $idInmueble !== null && $idInmueble !== false): ?>
        <p><a class="boton" href="<?= $h($urlRecargaGastos) ?>">Volver a cargar el inmueble</a></p>
    <?php endif; ?>
    <?php if ($inmueble === null && $metodo === 'POST' && is_string($_POST['gastosLote'] ?? null)
        && $_POST['gastosLote'] !== ''): ?>
        <details open>
            <summary>No se pudieron cargar los gastos pendientes</summary>
            <p>Copia estos datos antes de volver a cargar el inmueble.</p>
            <textarea readonly rows="6"><?= $h($_POST['gastosLote']) ?></textarea>
        </details>
    <?php endif; ?>
    <div class="seleccion">
        <form method="get" id="seleccionarInmueble">
            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
            <?php if (($_GET['embed'] ?? null) === '1'): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
            <label for="filtroInmueble">Filtrar nombres de inmuebles</label>
            <input id="filtroInmueble" type="search" maxlength="100" aria-controls="idInmueble" autocomplete="off">
            <label for="idInmueble">Inmueble</label>
            <select id="idInmueble" name="idInmueble" required>
                <option value="">Selecciona un inmueble</option>
                <?php foreach ($inmuebles as $opcion): ?>
                    <option value="<?= $h($opcion['idInmueble']) ?>" <?= (int) $opcion['idInmueble'] === $idInmueble ? 'selected' : '' ?>><?= $h($opcion['nombreInmueble']) ?></option>
                <?php endforeach; ?>
            </select>
            <noscript><button type="submit">Cargar inmueble</button></noscript>
            <?php if (!$inmuebles && $error === ''): ?><p>Esta empresa no tiene inmuebles para editar.</p><?php endif; ?>
        </form>
        <section aria-labelledby="tituloAlojamientos">
            <div class="cabecera-alojamientos">
                <h2 id="tituloAlojamientos">Alojamientos asignados</h2>
                <?php if ($inmueble !== null && (int) $inmueble['esAlojamiento'] === 0): ?>
                    <a class="boton" href="<?= $h('../../Alojamientos/Crear/crear.php?' . http_build_query([
                        'empresa' => $idEmpresa,
                        'idInmueble' => (int) $inmueble['idInmueble'],
                        'nuevo' => '1',
                    ] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : []))) ?>">Crear alojamiento</a>
                <?php endif; ?>
            </div>
            <?php if ($inmueble === null): ?>
                <p>Selecciona un inmueble para consultar sus alojamientos.</p>
            <?php else: ?>
                <div class="tabla-contenedor">
                    <table>
                        <caption><?= $h($inmueble['nombreInmueble']) ?></caption>
                        <thead><tr><th>Nombre</th><th>Disponible</th><th>Estado</th></tr></thead>
                        <tbody>
                        <?php foreach ($alojamientos as $alojamiento): ?>
                            <tr>
                                <td><?= $h($alojamiento['nombreAlojamiento']) ?></td>
                                <td><?= (int) $alojamiento['disponible'] === 1 ? 'Sí' : 'No' ?></td>
                                <td><?= (int) $alojamiento['eliminado'] !== 0 ? 'Eliminado' : ((int) $alojamiento['habilitado'] === 1 ? 'Habilitado' : 'Deshabilitado') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$alojamientos): ?><tr><td colspan="3">Este inmueble no tiene alojamientos asignados.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>
    <?php if ($inmueble !== null): ?>
        <form method="post" id="editarInmueble"<?= $metodo === 'POST' && $accionInteraccion === 'inmueble_actualizar'
            && ($error !== '' || $errorGastos !== '' || $confirmacion['cancelada']) && $confirmacion['pendiente'] === null
            ? ' data-cambios-pendientes="1"' : '' ?>>
            <h2>Datos de <?= $h($inmueble['nombreInmueble']) ?></h2>
            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
            <input type="hidden" name="idInmueble" value="<?= $h($idInmueble) ?>">
            <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
            <input type="hidden" name="gastosLote" id="gastosLote" disabled value="<?= $h(
                $metodo === 'POST' && $accionInteraccion === 'inmueble_actualizar'
                && ($error !== '' || $errorGastos !== '' || $confirmacion['cancelada']) && $confirmacion['pendiente'] === null
                && is_string($_POST['gastosLote'] ?? null) ? $_POST['gastosLote'] : ''
            ) ?>">
            <?php foreach ([
                'nombreInmueble' => ['Nombre del inmueble', 100],
                'direccionInmueble' => ['Dirección del inmueble', 255],
                'zonaHoraria' => ['Zona horaria', 64],
            ] as $campo => [$etiqueta, $limite]): ?>
                <label for="<?= $h($campo) ?>"><?= $h($etiqueta) ?></label>
                <div class="campo">
                    <input id="<?= $h($campo) ?>" name="<?= $h($campo) ?>" type="text" maxlength="<?= $limite ?>" required
                           <?= $campo === 'zonaHoraria' ? 'list="zonasHorarias"' : '' ?> value="<?= $h($valores[$campo]) ?>">
                    <button type="button" class="limpiar" data-limpiar="<?= $h($campo) ?>" title="<?= $h('Borrar contenido: ' . $etiqueta) ?>" aria-label="<?= $h('Borrar contenido: ' . $etiqueta) ?>">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg>
                    </button>
                </div>
            <?php endforeach; ?>
            <?php foreach (['horaEntrada' => 'Hora de entrada', 'horaSalida' => 'Hora de salida'] as $campo => $etiqueta): ?>
                <label for="<?= $h($campo) ?>"><?= $h($etiqueta) ?></label>
                <input id="<?= $h($campo) ?>" name="<?= $h($campo) ?>" type="time" required
                       value="<?= $h(substr($valores[$campo], 0, 5)) ?>">
            <?php endforeach; ?>
            <p>Los horarios corresponden a la zona horaria del inmueble y no modifican reservas ya guardadas.</p>
            <label class="check" for="esAlojamiento">
                <input id="esAlojamiento" name="esAlojamiento" type="checkbox" value="1" disabled
                       <?= (int) $inmueble['esAlojamiento'] === 1 ? 'checked' : '' ?>>
                Es también un alojamiento
            </label>
            <p>El tipo definido al crear el inmueble no se puede cambiar.</p>
            <?php if ($alojamientoUnico !== null): ?>
                <fieldset>
                    <legend>Alojamiento del inmueble completo</legend>
                    <p>El alojamiento tiene el mismo nombre que el inmueble.</p>
                    <label for="descripcionAlojamiento">Descripción del alojamiento</label>
                    <div class="campo">
                        <textarea id="descripcionAlojamiento" name="descripcionAlojamiento" maxlength="2500" rows="4"><?= $h($valores['descripcionAlojamiento']) ?></textarea>
                        <button type="button" class="limpiar" data-limpiar="descripcionAlojamiento" title="Borrar contenido: Descripción del alojamiento" aria-label="Borrar contenido: Descripción del alojamiento">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg>
                        </button>
                    </div>
                    <?php gestaloCamposTarifa($valores['tipoMonedaAlojamiento'], $valores['precioAlojamiento'], 'Alojamiento'); ?>
                    <label class="check" for="disponibleAlojamiento">
                        <input id="disponibleAlojamiento" name="disponibleAlojamiento" type="checkbox" value="1" <?= $disponibleAlojamiento ? 'checked' : '' ?>>
                        Disponible
                    </label>
                    <label class="check" for="habilitadoAlojamiento">
                        <input id="habilitadoAlojamiento" name="habilitadoAlojamiento" type="checkbox" value="1" <?= $habilitadoAlojamiento ? 'checked' : '' ?>>
                        Habilitado del alojamiento
                    </label>
                </fieldset>
            <?php endif; ?>
            <datalist id="zonasHorarias">
                <?php foreach (DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC) as $zona): ?><option value="<?= $h($zona) ?>"></option><?php endforeach; ?>
            </datalist>
        </form>
        <?php require __DIR__ . '/gastos.php'; ?>
        <details id="recuperacion-gastos" hidden>
            <summary>No se pudieron restaurar todos los gastos pendientes</summary>
            <p>Copia estos datos antes de volver a cargar el inmueble.</p>
            <textarea id="datos-recuperacion-gastos" readonly rows="6"></textarea>
        </details>
        <p>Actualiza conjuntamente los datos del inmueble y los gastos pendientes.</p>
        <noscript><p>Sin JavaScript, actualiza cada gasto por separado antes de guardar el inmueble.</p></noscript>
        <button type="submit" class="guardar" form="editarInmueble"<?= $guardandoLote ? ' disabled' : '' ?>>Actualizar datos</button>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
<?php gestaloNotificarCambioMenu($idEmpresa, $mensaje !== ''); ?>
<script id="script-editar-inmueble">
    const combo = document.getElementById('idInmueble');
    const opcionInmuebleInicial = combo.selectedOptions[0]?.cloneNode(true);
    window.gestaloFiltrarCombo(document.getElementById('filtroInmueble'), combo);
    combo.addEventListener('change', () => {
        if (combo.value !== '') document.getElementById('seleccionarInmueble').requestSubmit();
    });
    document.querySelectorAll('[data-limpiar]').forEach(boton => {
        boton.addEventListener('click', () => {
            const campo = document.getElementById(boton.dataset.limpiar);
            campo.value = '';
            campo.dispatchEvent(new Event('input', { bubbles: true }));
            campo.focus();
        });
    });
    const formulariosEditables = Array.from(document.querySelectorAll('#editarInmueble, #gastos-mensuales form'));
    const modificados = new WeakSet();
    const formularioInmueble = document.getElementById('editarInmueble');
    const campoLote = document.getElementById('gastosLote');
    if (campoLote) campoLote.disabled = false;
    let navegacionAutorizada = false;
    const prepararLote = () => {
        if (campoLote.dataset.incompleto === '1') {
            window.alert('No se pudieron restaurar todos los gastos. Copia los datos pendientes y vuelve a cargar el inmueble.');
            return null;
        }
        const lote = [];
        const campos = new Set(['idGasto', 'revision', 'gastoActivo', 'nombre', 'importe', 'moneda',
            'diaCobro', 'periodoCargo', 'versionCargo', 'decisionCargo']);
        for (const formulario of formulariosEditables) {
            if (!formulario.dataset.lote || !modificados.has(formulario)) continue;
            const tipo = formulario.dataset.lote;
            if (tipo === 'nuevo' && formulario.closest('.gasto-personalizado').hidden) continue;
            let accion;
            if (tipo === 'fijo') {
                const marcado = formulario.querySelector('.gasto-activo').checked;
                if (!marcado && formulario.dataset.activo !== '1') continue;
                accion = marcado ? (formulario.dataset.configurado === '1' && formulario.dataset.activo !== '1'
                    ? 'reactivar' : 'actualizar') : 'deshabilitar';
            } else if (tipo === 'personalizado') {
                accion = formulario.dataset.activo === '1' ? 'actualizar' : 'reactivar';
            } else if (tipo === 'decision') {
                accion = formulario.elements.namedItem('accionPendiente').value;
                if (!accion) {
                    window.alert('Selecciona la acción conjunta para el gasto personalizado.');
                    formulario.elements.namedItem('accionPendiente').focus();
                    return null;
                }
            } else {
                accion = 'crear_personalizado';
            }
            if (!formulario.reportValidity()) return null;
            if (accion === 'deshabilitar' || accion === 'eliminar_personalizado') {
                const decision = formulario.elements.namedItem('decisionCargo');
                if (!decision.value) {
                    decision.setCustomValidity('Elige qué hacer con el cargo del mes actual.');
                    decision.reportValidity();
                    decision.setCustomValidity('');
                    return null;
                }
            }
            const datos = { accionGasto: accion };
            for (const [nombre, valor] of new FormData(formulario)) {
                if (campos.has(nombre) && typeof valor === 'string') datos[nombre] = valor;
            }
            lote.push(datos);
        }
        return lote;
    };
    const registrarFormularioEditable = formulario => {
        if (formulario.dataset.cambiosPendientes === '1') modificados.add(formulario);
        const marcar = evento => {
            if (evento.target.matches('input[type="search"]')) return;
            modificados.add(formulario);
        };
        formulario.addEventListener('input', marcar);
        formulario.addEventListener('change', marcar);
        formulario.addEventListener('submit', evento => {
            if (formulario === formularioInmueble && campoLote) {
                const lote = prepararLote();
                if (lote === null) {
                    evento.preventDefault();
                    return;
                }
                campoLote.value = JSON.stringify(lote);
                navegacionAutorizada = true;
                return;
            }
            if (formulariosEditables.some(otro => otro !== formulario && modificados.has(otro))
                && !window.confirm('Hay cambios sin guardar en otro formulario. Si continúas, se perderán. ¿Deseas continuar?')) {
                evento.preventDefault();
                return;
            }
            navegacionAutorizada = true;
        });
    };
    formulariosEditables.forEach(registrarFormularioEditable);
    window.gestaloRegistrarFormularioGasto = formulario => {
        formulariosEditables.push(formulario);
        registrarFormularioEditable(formulario);
    };
    window.gestaloDescartarFormularioGasto = formulario => {
        if (modificados.has(formulario)
            && !window.confirm('Se perderán los datos de este gasto sin guardar. ¿Deseas quitarlo?')) return false;
        modificados.delete(formulario);
        const indice = formulariosEditables.indexOf(formulario);
        if (indice !== -1) formulariosEditables.splice(indice, 1);
        return true;
    };
    document.getElementById('seleccionarInmueble').addEventListener('submit', evento => {
        if (formulariosEditables.some(formulario => modificados.has(formulario))
            && !window.confirm('Hay cambios sin guardar. Si cambias de inmueble, se perderán. ¿Deseas continuar?')) {
            evento.preventDefault();
            if (opcionInmuebleInicial) {
                if (!Array.from(combo.options).some(opcion => opcion.value === opcionInmuebleInicial.value)) {
                    combo.add(opcionInmuebleInicial.cloneNode(true));
                }
                combo.value = opcionInmuebleInicial.value;
            }
            return;
        }
        navegacionAutorizada = true;
    });
    window.addEventListener('beforeunload', evento => {
        if (!navegacionAutorizada && formulariosEditables.some(formulario => modificados.has(formulario))) {
            evento.preventDefault();
            evento.returnValue = '';
        }
    });
    window.addEventListener('pageshow', () => { navegacionAutorizada = false; });
</script>
<script id="script-gastos-inmueble">
    document.querySelectorAll('#gastos-mensuales .gasto-fijo').forEach(formulario => {
        const check = formulario.querySelector('.gasto-activo');
        const campos = formulario.querySelector('.gasto-campos');
        const guardar = formulario.querySelector('.gasto-guardar');
        const desactivar = formulario.querySelector('.gasto-desactivar');
        const actualizar = () => {
            campos.hidden = !check.checked;
            guardar.hidden = !check.checked;
            desactivar.hidden = check.checked;
            campos.querySelectorAll('input, select, button').forEach(control => { control.disabled = !check.checked; });
            guardar.querySelectorAll('button').forEach(control => { control.disabled = !check.checked; });
            desactivar.querySelectorAll('select, button').forEach(control => { control.disabled = check.checked; });
            if (check.checked) window.gestaloIniciarFiltrosMoneda?.(campos);
        };
        check.addEventListener('change', actualizar);
        actualizar();
    });
    const agregarGasto = document.getElementById('agregar-gasto');
    const nuevoGasto = document.getElementById('nuevo-gasto');
    const gastosNuevos = document.getElementById('gastos-nuevos');
    const plantillaGasto = document.getElementById('plantilla-gasto-nuevo');
    if (agregarGasto && nuevoGasto && gastosNuevos && plantillaGasto) {
        let siguienteGasto = 0;
        nuevoGasto.hidden = nuevoGasto.dataset.abrir !== '1';
        agregarGasto.hidden = false;
        nuevoGasto.querySelector('.quitar-gasto-nuevo').hidden = false;
        agregarGasto.addEventListener('click', () => {
            let gasto;
            if (nuevoGasto.isConnected && nuevoGasto.hidden) {
                nuevoGasto.hidden = false;
                gasto = nuevoGasto;
            } else {
                const plantilla = plantillaGasto.innerHTML.replaceAll('__INDEX__', String(siguienteGasto++));
                gastosNuevos.insertAdjacentHTML('beforeend', plantilla);
                gasto = gastosNuevos.lastElementChild;
                const formulario = gasto.querySelector('form');
                window.gestaloRegistrarFormularioGasto(formulario);
                window.gestaloIniciarFiltrosMoneda?.(formulario);
            }
            gasto.querySelector('input[name="nombre"]').focus();
        });
        gastosNuevos.addEventListener('click', evento => {
            const boton = evento.target.closest('.quitar-gasto-nuevo');
            if (!boton || !gastosNuevos.contains(boton)) return;
            const gasto = boton.closest('.gasto-personalizado');
            if (window.gestaloDescartarFormularioGasto(gasto.querySelector('form'))) gasto.remove();
        });
    }
</script>
<script>
    (() => {
        const campo = document.getElementById('gastosLote');
        if (!campo || !campo.value) return;
        const mostrarRecuperacion = () => {
            campo.dataset.incompleto = '1';
            document.getElementById('datos-recuperacion-gastos').value = campo.value;
            const aviso = document.getElementById('recuperacion-gastos');
            aviso.hidden = false;
            aviso.open = true;
        };
        let lote;
        try {
            lote = JSON.parse(campo.value);
        } catch (error) {
            console.error('No se pudieron leer los gastos pendientes.', error);
            mostrarRecuperacion();
            return;
        }
        if (!Array.isArray(lote)) {
            mostrarRecuperacion();
            return;
        }
        for (const datos of lote) {
            if (!datos || typeof datos !== 'object' || Array.isArray(datos)
                || typeof datos.accionGasto !== 'string') {
                mostrarRecuperacion();
                return;
            }
            let formulario;
            if (datos.accionGasto === 'crear_personalizado') {
                const agregar = document.getElementById('agregar-gasto');
                if (!agregar) { mostrarRecuperacion(); return; }
                agregar.click();
                const visibles = Array.from(document.querySelectorAll('#gastos-nuevos .gasto-personalizado'))
                    .filter(elemento => !elemento.hidden);
                formulario = visibles.at(-1)?.querySelector('form');
            } else {
                const candidatos = Array.from(document.querySelectorAll('#gastos-mensuales form[data-lote]'))
                    .filter(elemento => elemento.elements.namedItem('idGasto')?.value === datos.idGasto);
                formulario = candidatos.find(elemento => elemento.dataset.lote === 'fijo')
                    || candidatos.find(elemento => elemento.dataset.lote === (
                        ['deshabilitar', 'eliminar_personalizado'].includes(datos.accionGasto) ? 'decision' : 'personalizado'));
            }
            if (!formulario) { mostrarRecuperacion(); return; }
            const check = formulario.querySelector('.gasto-activo');
            if (check) {
                check.checked = datos.accionGasto !== 'deshabilitar';
                check.dispatchEvent(new Event('change', { bubbles: true }));
            }
            for (const [nombre, valor] of Object.entries(datos)) {
                if (nombre === 'accionGasto' || nombre === 'gastoActivo') continue;
                const control = formulario.elements.namedItem(nombre);
                if (!control || typeof valor !== 'string') { mostrarRecuperacion(); return; }
                control.value = valor;
                if (control.value !== valor) { mostrarRecuperacion(); return; }
            }
            const accion = formulario.elements.namedItem('accionPendiente');
            if (accion) {
                accion.value = datos.accionGasto;
                if (accion.value !== datos.accionGasto) { mostrarRecuperacion(); return; }
            }
            const detalle = formulario.closest('details');
            if (detalle) detalle.open = true;
            formulario.dispatchEvent(new Event('input', { bubbles: true }));
        }
    })();
</script>
</body>
</html>
