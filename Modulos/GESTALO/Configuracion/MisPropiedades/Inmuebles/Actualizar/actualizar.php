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
$confirmacion = gestaloLeerDecision('inmueble_actualizar', $idEmpresa, $_SESSION['csrf']);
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
    } elseif ($idInmueble === false || ($idGet !== null && $idGet !== $idInmueble)) {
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
$valores = [];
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
                    $valores[$campo] = $metodo === 'POST'
                        ? (is_string($_POST[$campo] ?? null) ? $_POST[$campo] : '')
                        : $alojamientoUnico[$columna];
                }
                $disponibleAlojamiento = $metodo === 'POST'
                    ? ($_POST['disponibleAlojamiento'] ?? null) === '1' : (int) $alojamientoUnico['disponible'] === 1;
                $habilitadoAlojamiento = $metodo === 'POST'
                    ? ($_POST['habilitadoAlojamiento'] ?? null) === '1' : (int) $alojamientoUnico['habilitado'] === 1;
            }
            foreach (['nombreInmueble', 'direccionInmueble', 'zonaHoraria', 'horaEntrada', 'horaSalida'] as $campo) {
                $valores[$campo] = $metodo === 'POST'
                    ? (is_string($_POST[$campo] ?? null) ? $_POST[$campo] : '')
                    : ($inmueble[$campo] ?? '');
            }
            if ($metodo === 'POST' && !$confirmacion['cancelada']) {
                try {
                    if (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'inmueble_actualizar', $idEmpresa, $empresa['nombre_empresa'])) {
                        if (!$confirmacion['sinCambios']) {
                            gestaloActualizarInmueble(
                                $pdo, $idEmpresa, $idInmueble,
                                $valores['nombreInmueble'], $valores['direccionInmueble'], $valores['zonaHoraria'],
                                $valores['horaEntrada'], $valores['horaSalida'],
                                $alojamientoUnico !== null ? [
                                    'descripcion' => $valores['descripcionAlojamiento'],
                                    'tipoMoneda' => $valores['tipoMonedaAlojamiento'], 'precio' => $valores['precioAlojamiento'],
                                    'disponible' => $disponibleAlojamiento, 'habilitado' => $habilitadoAlojamiento,
                                ] : null,
                                $confirmacion['antes']
                            );
                            $guardado = true;
                        }
                        $mensaje = $confirmacion['sinCambios'] ? 'No hay cambios que guardar.'
                            : ($alojamientoUnico !== null ? 'Los datos del inmueble y su alojamiento se guardaron correctamente.'
                                : 'Los datos del inmueble se guardaron correctamente.');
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
                }
            }
            $alojamientos = gestaloListarEstadosAlojamientos($pdo, $idEmpresa, '', '', $idInmueble);
        }
    }
    $inmuebles = gestaloListarInmueblesNoEliminados($pdo, $idEmpresa);
} catch (DomainException $e) {
    http_response_code(409);
    $error = $e->getMessage();
    $inmueble = null;
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudo actualizar o cargar el inmueble: ' . $e->getMessage());
    http_response_code(503);
    $error = $guardado ? 'Los datos se guardaron, pero no se pudieron cargar. Actualiza la página.'
        : 'No se pudieron cargar o guardar los datos. Inténtalo más tarde.';
    $inmueble = null;
    $mensaje = '';
}
if ($error !== '') {
    $confirmacion['pendiente'] = null;
}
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
        .exito { background: #eaf6ed; color: #245c31; }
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
        <form method="post" id="editarInmueble">
            <h2>Datos de <?= $h($inmueble['nombreInmueble']) ?></h2>
            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
            <input type="hidden" name="idInmueble" value="<?= $h($idInmueble) ?>">
            <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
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
            <button type="submit" class="guardar">Guardar datos</button>
        </form>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
<?php gestaloNotificarCambioMenu($idEmpresa, $mensaje !== ''); ?>
<script>
    const combo = document.getElementById('idInmueble');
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
</script>
</body>
</html>
