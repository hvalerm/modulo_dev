<?php
require_once __DIR__ . '/../../Nucleo/util/db.php';
require_once __DIR__ . '/../../Nucleo/util/consultas.php';
require_once __DIR__ . '/../../Nucleo/util/eliminaciones.php';
require_once __DIR__ . '/../../Configuracion/util/interacciones.php';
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
$csrf = $_SESSION['csrf'];
$accion = in_array($_POST['accion'] ?? null, ['personal_tarea_asignar', 'personal_tarea_anular'], true)
    ? $_POST['accion'] : '';
$confirmacion = gestaloLeerDecision($accion !== '' ? $accion : 'personal_tarea_asignar', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_personal_tareas'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_personal_tareas'][$idEmpresa]);
$buscar = $_GET['buscar'] ?? '';
$estado = $_GET['estado'] ?? '';
$desde = $_GET['desde'] ?? '';
$hasta = $_GET['hasta'] ?? '';
if (!is_string($buscar) || mb_strlen(trim($buscar), 'UTF-8') > 100
    || !is_string($estado) || !in_array($estado, ['', 'pendiente', 'en proceso', 'completada', 'eliminada'], true)
    || !is_string($desde) || ($desde !== '' && !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $desde))
    || !is_string($hasta) || ($hasta !== '' && !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $hasta))
    || ($desde !== '' && $hasta !== '' && $hasta < $desde)) {
    http_response_code(400);
    $error = 'Los filtros de tareas no son válidos.';
    $buscar = '';
    $estado = '';
    $desde = '';
    $hasta = '';
}
$buscar = trim($buscar);
$parametros = ['empresa' => $idEmpresa, 'buscar' => $buscar, 'estado' => $estado, 'desde' => $desde, 'hasta' => $hasta];
if (($_GET['embed'] ?? null) === '1') {
    $parametros['embed'] = '1';
}

if ($metodo === 'POST' && $accion !== '' && !$confirmacion['cancelada'] && $error === '') {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
        http_response_code(403);
        $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
    } else {
        try {
            $pdo = getGestaloPDO();
            if (gestaloConfirmarProcesamiento($confirmacion, $pdo, $accion, $idEmpresa, $empresa['nombre_empresa'])) {
                if ($accion === 'personal_tarea_asignar') {
                    $idPersonal = $confirmacion['datos']['idPersonal'] === ''
                        ? null : (int) $confirmacion['datos']['idPersonal'];
                    gestaloCambiarAsignacionTareaPersonal(
                        $pdo,
                        $idEmpresa,
                        (int) $confirmacion['datos']['idTarea'],
                        $idPersonal,
                        $confirmacion['antes']
                    );
                    $_SESSION['gestalo_personal_tareas'][$idEmpresa] = $idPersonal === null
                        ? 'La tarea quedó sin asignar.' : 'La tarea se asignó al personal seleccionado.';
                } else {
                    gestaloAnularTareaPersonal(
                        $pdo,
                        $idEmpresa,
                        (int) $confirmacion['datos']['idTarea'],
                        $confirmacion['antes']
                    );
                    $_SESSION['gestalo_personal_tareas'][$idEmpresa] = 'La tarea se anuló.';
                }
                header('Location: tareas.php?' . http_build_query($parametros), true, 303);
                exit;
            }
        } catch (InvalidArgumentException $e) {
            http_response_code(400);
            $error = $e->getMessage();
        } catch (DomainException $e) {
            http_response_code(409);
            $error = $e->getMessage();
        } catch (PDOException | RuntimeException $e) {
            error_log('GESTALO: no se pudo actualizar una tarea personal: ' . $e->getMessage());
            http_response_code(503);
            $error = 'No se pudo actualizar la tarea. Inténtalo más tarde.';
        }
    }
}

$tareas = [];
$personal = [];
if ($error === '') {
    try {
        $pdo = getGestaloPDO();
        $tareas = gestaloListarTareasPersonal($pdo, $idEmpresa, $buscar, $estado, $desde, $hasta);
        $personal = gestaloListarPersonal($pdo, $idEmpresa);
    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        $error = $e->getMessage();
    } catch (PDOException | RuntimeException $e) {
        error_log('GESTALO: no se pudieron listar las tareas personales: ' . $e->getMessage());
        http_response_code(503);
        $error = 'No se pudieron cargar las tareas. Inténtalo más tarde.';
    }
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
    <title>Tareas | GESTALO</title>
    <link rel="icon" type="image/png" href="../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #edf2f5; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1180px; margin: auto; padding: 28px; background: #fff; border: 1px solid #dfe7ec; border-radius: 14px; box-shadow: 0 8px 24px rgba(30,65,82,.08); }
        .migas { margin: 0 0 8px; color: #587080; }
        h1 { margin: 0; }
        .empresa { margin: 12px 0 20px; color: #587080; }
        .empresa strong { color: #1b2a35; }
        .filtros { display: grid; grid-template-columns: minmax(220px, 2fr) minmax(150px, 1fr) minmax(150px, 1fr) minmax(150px, 1fr) auto; gap: 12px; align-items: end; margin: 0 0 18px; padding: 16px; border: 1px solid #dfe7ec; border-radius: 10px; background: #fbfcfd; }
        label { display: block; color: #405663; font-weight: 650; }
        input, select { width: 100%; margin-top: 7px; padding: 11px 12px; border: 1px solid #aebdc6; border-radius: 7px; background: #fff; font: inherit; }
        input[type="search"] { border-style: dotted; }
        input:focus, select:focus, button:focus-visible { outline: 3px solid #77b8d5; outline-offset: 2px; }
        button { min-height: 42px; padding: 10px 14px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 650; cursor: pointer; }
        .tabla-contenedor { overflow-x: auto; border: 1px solid #dfe7ec; border-radius: 10px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 13px 14px; border-bottom: 1px solid #dfe7ec; text-align: left; overflow-wrap: anywhere; vertical-align: top; }
        th { background: #f1f5f7; color: #405663; }
        tbody tr:hover { background: #f7fafb; }
        tbody tr:last-child td { border-bottom: 0; }
        .estado { display: inline-flex; align-items: center; min-height: 28px; padding: 4px 9px; border-radius: 999px; font-size: .88rem; font-weight: 700; }
        .estado-pendiente { background: #fdeed2; color: #7a5616; }
        .estado-en-proceso { background: #dcecf7; color: #23566e; }
        .estado-completada { background: #dff1e5; color: #1f6635; }
        .estado-eliminada { background: #e8ecef; color: #4c5d66; }
        .acciones-tarea { display: grid; gap: 8px; min-width: 260px; }
        .anular { background: #b52b2b; }
        .vacio, .error { padding: 12px; border-radius: 7px; }
        .vacio { background: #f3f6f8; }
        .error { background: #fff0ef; color: #8c241d; }
        @media (max-width: 760px) {
            body { padding: 12px; }
            main { padding: 18px; }
            .filtros { grid-template-columns: 1fr; }
            th, td { padding: 11px 10px; }
        }
    </style>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p class="migas">GESTALO › Mi personal</p>
    <h1>Tareas</h1>
    <p class="empresa">Operación diaria de tareas de <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php if ($error !== ''): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($error === ''): ?>
        <form method="get" class="filtros">
            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
            <?php if (isset($parametros['embed'])): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
            <label>Descripción o personal<input name="buscar" type="search" maxlength="100" value="<?= $h($buscar) ?>"></label>
            <label>Estado<select name="estado">
                <?php foreach (['' => 'Todas', 'pendiente' => 'Pendientes', 'en proceso' => 'En proceso', 'completada' => 'Completadas', 'eliminada' => 'Anuladas'] as $clave => $etiqueta): ?>
                    <option value="<?= $h($clave) ?>"<?= $estado === $clave ? ' selected' : '' ?>><?= $h($etiqueta) ?></option>
                <?php endforeach; ?>
            </select></label>
            <label>Desde<input name="desde" type="date" value="<?= $h($desde) ?>"></label>
            <label>Hasta<input name="hasta" type="date" value="<?= $h($hasta) ?>"></label>
            <button type="submit">Aplicar filtros</button>
        </form>
        <?php if ($tareas): ?>
            <div class="tabla-contenedor">
                <table>
                    <thead><tr><th>Tarea</th><th>Fecha y hora</th><th>Asignación</th><th>Estado</th><th>Acciones</th></tr></thead>
                    <tbody>
                    <?php foreach ($tareas as $tarea):
                        $activo = (int) $tarea['eliminado'] === 0;
                        $completada = $tarea['estado'] === 'completada';
                        $nombrePersonal = trim(($tarea['nombres'] ?? '') . ' ' . ($tarea['apellidos'] ?? ''));
                        $estadoEtiqueta = (int) $tarea['eliminado'] === 1 ? 'eliminada' : $tarea['estado'];
                    ?>
                        <tr>
                            <td><?= $h($tarea['descripcion']) ?></td>
                            <td><?= $h($tarea['fechaYHora']) ?></td>
                            <td><?= $h($nombrePersonal !== '' ? $nombrePersonal : 'Sin asignar') ?></td>
                            <td><span class="estado estado-<?= $h(str_replace(' ', '-', $estadoEtiqueta)) ?>"><?= $h(ucfirst($estadoEtiqueta)) ?></span></td>
                            <td>
                                <?php if ($activo && !$completada): ?>
                                    <form method="post" class="acciones-tarea">
                                        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                                        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                                        <input type="hidden" name="accion" value="personal_tarea_asignar">
                                        <input type="hidden" name="idTarea" value="<?= $h($tarea['idTarea']) ?>">
                                        <label>Personal
                                            <select name="idPersonal">
                                                <option value="">Sin asignar</option>
                                                <?php foreach ($personal as $persona): ?>
                                                    <option value="<?= $h($persona['idPersonal']) ?>"<?= (string) $persona['idPersonal'] === (string) ($tarea['idPersonal'] ?? '') ? ' selected' : '' ?>>
                                                        <?= $h(trim($persona['nombres'] . ' ' . $persona['apellidos'] . ' — ' . $persona['tipoDocumento'] . ' ' . $persona['numeroDocumento'] . ' — ' . ((int) $persona['habilitado'] === 1 ? 'HABILITADO' : 'INHABILITADO'))) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </label>
                                        <button type="submit">Asignar</button>
                                        <button type="submit" name="accion" value="personal_tarea_anular" class="anular" formaction="">Anular</button>
                                    </form>
                                <?php elseif ((int) $tarea['eliminado'] === 1): ?>
                                    Anulada
                                <?php else: ?>
                                    Completada
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="vacio">No hay tareas que coincidan con los filtros seleccionados.</p>
        <?php endif; ?>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
</body>
</html>
