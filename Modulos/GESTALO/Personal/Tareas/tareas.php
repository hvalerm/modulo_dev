<?php
require_once __DIR__ . '/../../Nucleo/util/db.php';
require_once __DIR__ . '/../../Nucleo/util/consultas.php';
require_once __DIR__ . '/../../Nucleo/util/eliminaciones.php';
require_once __DIR__ . '/../../Configuracion/util/interacciones.php';
require_once __DIR__ . '/../../Configuracion/util/tarea_personal.php';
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
$accion = in_array($_POST['accion'] ?? null, ['personal_tarea_crear', 'personal_tarea_asignar', 'personal_tarea_anular'], true)
    ? $_POST['accion'] : '';
$confirmacion = gestaloLeerDecision($accion !== '' ? $accion : 'personal_tarea_asignar', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_personal_tareas'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_personal_tareas'][$idEmpresa]);
$buscar = $_GET['buscar'] ?? '';
$estado = $_GET['estado'] ?? '';
$desde = $_GET['desde'] ?? '';
$hasta = $_GET['hasta'] ?? '';
$crear = ($_GET['crear'] ?? '') === '1';
$buscarPersonal = $_GET['buscarPersonal'] ?? '';
$documentoPersonal = $_GET['documentoPersonal'] ?? '';
$estadoPersonal = $_GET['estadoPersonal'] ?? '';
if (!is_string($buscar) || mb_strlen(trim($buscar), 'UTF-8') > 100
    || !is_string($estado) || !in_array($estado, ['', 'pendiente', 'en proceso', 'completada', 'eliminada'], true)
    || !is_string($desde) || ($desde !== '' && !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $desde))
    || !is_string($hasta) || ($hasta !== '' && !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $hasta))
    || ($crear && (!is_string($buscarPersonal) || mb_strlen(trim($buscarPersonal), 'UTF-8') > 100
        || !is_string($documentoPersonal) || mb_strlen(trim($documentoPersonal), 'UTF-8') > 30
        || !is_string($estadoPersonal) || !in_array($estadoPersonal, ['', 'habilitado', 'inhabilitado'], true)))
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
                if ($accion === 'personal_tarea_crear') {
                    $datos = $confirmacion['datos'];
                    gestaloCrearTareaPersonal(
                        $pdo,
                        $idEmpresa,
                        (int) $datos['idPersonal'],
                        $datos
                    );
                    $_SESSION['gestalo_personal_tareas'][$idEmpresa] = 'La tarea se creó y asignó al personal seleccionado.';
                } elseif ($accion === 'personal_tarea_asignar') {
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
$personalAsignacion = [];
$reservas = [];
$alojamientos = [];
$inmuebles = [];
if ($error === '') {
    try {
        $pdo = getGestaloPDO();
        $tareas = gestaloListarTareasPersonal($pdo, $idEmpresa, $buscar, $estado, $desde, $hasta);
        $personal = $crear
            ? gestaloListarPersonal($pdo, $idEmpresa, trim($buscarPersonal), trim($documentoPersonal), false, $estadoPersonal)
            : gestaloListarPersonal($pdo, $idEmpresa);
        $personalAsignacion = $crear ? gestaloListarPersonal($pdo, $idEmpresa) : $personal;
        $reservas = gestaloListarReservas($pdo, $idEmpresa);
        $alojamientos = gestaloListarAlojamientos($pdo, $idEmpresa);
        $inmuebles = gestaloListarInmueblesNoEliminados($pdo, $idEmpresa, true);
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
        h2 { margin: 0 0 12px; }
        h2 + .filtros { margin-top: 0; }
        hr { margin: 18px 0; border: 0; border-top: 1px solid #dfe7ec; }
        hr.separador-asignacion { margin-bottom: 10px; }
        hr.separador-listado { margin-top: 60px; }
        hr.separador-personal { margin-top: 72px; }
        .empresa { margin: 12px 0 20px; color: #587080; }
        .empresa strong { color: #1b2a35; }
        .filtros { display: grid; grid-template-columns: minmax(220px, 2fr) minmax(150px, 1fr) minmax(150px, 1fr) minmax(150px, 1fr) auto; gap: 12px; align-items: end; margin: 0 0 18px; padding: 16px; border: 1px solid #dfe7ec; border-radius: 10px; background: #fbfcfd; }
        .filtros-personal { grid-template-columns: minmax(0, 2fr) minmax(0, 1fr) minmax(0, 1fr) auto; }
        .filtros-personal label, .filtros-personal input, .filtros-personal select { min-width: 0; }
        .titulo-seleccionar-personal { margin: 24px 0 16px; text-align: center; font-size: 1.5rem; font-weight: 700; }
        .barra-tareas { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin: 18px 0 12px; }
        .barra-tareas p { margin: 0; color: #587080; }
        .tareas-registradas { border: 1px solid #dfe7ec; border-radius: 10px; }
        .tareas-registradas > summary { padding: 16px; color: #23566e; cursor: pointer; font-size: 1.2rem; font-weight: 700; }
        .tareas-registradas > summary:focus-visible { outline: 3px solid #77b8d5; outline-offset: 2px; }
        .tareas-registradas[open] > summary { border-bottom: 1px solid #dfe7ec; }
        .contenido-tareas-registradas { padding: 16px; }
        .contenido-tareas-registradas .filtros { margin-bottom: 18px; }
        label { display: block; color: #405663; font-weight: 650; }
        input, select { width: 100%; margin-top: 7px; padding: 11px 12px; border: 1px solid #aebdc6; border-radius: 7px; background: #fff; font: inherit; }
        input[type="search"] { border-style: dotted; }
        input:focus, select:focus, button:focus-visible { outline: 3px solid #77b8d5; outline-offset: 2px; }
        button { min-height: 42px; padding: 10px 14px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 650; cursor: pointer; }
        .boton, .boton-volver { display: inline-block; min-height: 42px; padding: 10px 14px; border-radius: 7px; background: #236d8e; color: #fff; font-weight: 650; text-decoration: none; }
        .boton-volver { background: #fff; border: 1px solid #aebdc6; color: #23566e; }
        .tabla-contenedor { overflow-x: auto; border: 1px solid #dfe7ec; border-radius: 10px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 13px 14px; border-bottom: 1px solid #dfe7ec; text-align: left; overflow-wrap: anywhere; vertical-align: top; }
        th { background: #f1f5f7; color: #405663; }
        tbody tr:hover { background: #f7fafb; }
        tbody tr.acceso-personal { cursor: pointer; }
        tbody tr.acceso-personal:focus-within { outline: 3px solid #77b8d5; outline-offset: -3px; }
        tbody tr.acceso-personal:focus-visible { outline: 3px solid #77b8d5; outline-offset: -3px; }
        tbody tr:last-child td { border-bottom: 0; }
        .estado { display: inline-flex; align-items: center; min-height: 28px; padding: 4px 9px; border-radius: 999px; font-size: .88rem; font-weight: 700; }
        .estado-pendiente { background: #fdeed2; color: #7a5616; }
        .estado-en-proceso { background: #dcecf7; color: #23566e; }
        .estado-completada { background: #dff1e5; color: #1f6635; }
        .estado-eliminada { background: #e8ecef; color: #4c5d66; }
        .acciones-tarea { display: grid; gap: 8px; min-width: 260px; }
        .tabla-tareas .acciones-tarea { min-width: 0; }
        .acciones-tarea form, .acciones-tarea button { width: 100%; }
        .anular { background: #b52b2b; }
        #dialogoReasignarTarea { width: min(620px, calc(100% - 32px)); max-height: calc(100dvh - 32px); padding: 24px; border: 0; border-radius: 12px; color: #1b2a35; box-shadow: 0 18px 50px rgba(21,48,65,.24); }
        #dialogoReasignarTarea::backdrop { background: rgba(27,42,53,.48); }
        #dialogoReasignarTarea p { color: #587080; }
        #dialogoReasignarTarea select { min-width: 0; }
        .dialogo-acciones { display: flex; justify-content: flex-end; gap: 10px; margin-top: 18px; }
        .dialogo-acciones .secundario { background: #fff; border: 1px solid #aebdc6; color: #23566e; }
        .vacio, .error { padding: 12px; border-radius: 7px; }
        .vacio { background: #f3f6f8; }
        .error { background: #fff0ef; color: #8c241d; }
        @media (max-width: 760px) {
            body { padding: 12px; }
            main { padding: 18px; }
            .filtros { grid-template-columns: 1fr; }
            .filtros-personal { grid-template-columns: repeat(3, minmax(0, 1fr)); }
            .filtros-personal > button { grid-column: 1 / -1; }
            .barra-tareas { align-items: stretch; flex-direction: column; }
            th, td { padding: 11px 10px; }
            .tabla-contenedor { border: 0; overflow: visible; }
            table, tbody, tr, td { display: block; width: 100%; }
            .tabla-tareas { table-layout: auto; }
            .tabla-tareas th:nth-child(n), .tabla-tareas td:nth-child(n) { width: 100%; white-space: normal; }
            thead { display: none; }
            tbody { display: grid; gap: 10px; }
            tbody tr { border: 1px solid #dfe7ec; border-radius: 10px; background: #fff; }
            tbody tr td { border: 0; border-bottom: 1px solid #edf1f3; }
            tbody tr td:last-child { border-bottom: 0; }
            tbody tr td:first-child { padding: 14px 12px; font-size: 1.05rem; font-weight: 700; }
            tbody tr td:not(:first-child) { display: grid; grid-template-columns: 110px minmax(0, 1fr); align-items: start; column-gap: 10px; }
            tbody tr td:not(:first-child):before { content: attr(data-etiqueta) ":"; color: #587080; font-weight: 650; }
            .acciones-tarea { min-width: 0; }
            .dialogo-acciones { flex-direction: column-reverse; }
            .dialogo-acciones button { width: 100%; }
        }
        @media (max-width: 400px) {
            .filtros-personal { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
    </style>
    <link rel="stylesheet" href="../../Nucleo/tablas.css">
    <script src="../../Nucleo/tablas.js" defer></script>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p class="migas">GESTALO › Mi personal</p>
    <h1>Tareas</h1>
    <p class="empresa">Operación diaria de tareas de <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php if ($error !== ''): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($error === ''): ?>
        <?php if ($crear): ?>
            <p><a class="boton-volver" href="tareas.php?<?= $h(http_build_query(['empresa' => $idEmpresa] + (isset($parametros['embed']) ? ['embed' => '1'] : []))) ?>">Volver al listado de tareas</a></p>
            <hr class="separador-asignacion">
            <h2>Asignar tarea</h2>
            <p class="empresa">Selecciona el personal al que deseas asignar la tarea.</p>
            <form method="get" class="filtros filtros-personal">
                <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                <input type="hidden" name="crear" value="1">
                <?php if (isset($parametros['embed'])): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
                <label>Nombre o apellidos<input name="buscarPersonal" type="search" maxlength="100" value="<?= $h(trim($buscarPersonal)) ?>"></label>
                <label>Documento<input name="documentoPersonal" maxlength="30" value="<?= $h(trim($documentoPersonal)) ?>"></label>
                <label>Estado<select name="estadoPersonal">
                    <?php foreach (['' => 'Todos', 'habilitado' => 'Habilitados', 'inhabilitado' => 'Inhabilitados'] as $valor => $etiqueta): ?>
                        <option value="<?= $h($valor) ?>"<?= $estadoPersonal === $valor ? ' selected' : '' ?>><?= $h($etiqueta) ?></option>
                    <?php endforeach; ?>
                </select></label>
                <button type="submit">Aplicar filtros</button>
            </form>
            <h3 class="titulo-seleccionar-personal">Escoge un personal</h3>
            <div class="tabla-contenedor">
                <table>
                    <thead><tr><th>Personal</th><th>Documento</th><th>Estado</th></tr></thead>
                    <tbody>
                    <?php foreach ($personal as $persona): ?>
                        <tr class="acceso-personal abrir-tarea-personal" tabindex="0" role="button"
                            data-id="<?= $h($persona['idPersonal']) ?>"
                            data-nombre="<?= $h(trim($persona['nombres'] . ' ' . $persona['apellidos'])) ?>"
                            aria-label="Asignar tarea a <?= $h(trim($persona['nombres'] . ' ' . $persona['apellidos'])) ?>">
                            <td data-etiqueta="Personal"><?= $h(trim($persona['nombres'] . ' ' . $persona['apellidos'])) ?></td>
                            <td data-etiqueta="Documento"><?= $h(trim($persona['tipoDocumento'] . ' ' . $persona['numeroDocumento'])) ?></td>
                            <td data-etiqueta="Estado"><?= (int) $persona['habilitado'] === 1 ? 'HABILITADO' : 'INHABILITADO' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if (!$personal): ?><p class="vacio">No hay personal que coincida con los filtros.</p><?php endif; ?>
        <?php else: ?>
            <div class="barra-tareas">
                <p><?= count($tareas) ?> tarea<?= count($tareas) === 1 ? '' : 's' ?> en esta consulta.</p>
                <a class="boton" href="tareas.php?<?= $h(http_build_query(['empresa' => $idEmpresa, 'crear' => '1'] + (isset($parametros['embed']) ? ['embed' => '1'] : []))) ?>">Asignar tarea</a>
            </div>
        <?php endif; ?>
        <?php if ($crear): ?>
            <?php gestaloMostrarCrearTareaPersonal($idEmpresa, $csrf, $reservas, $alojamientos, $inmuebles); ?>
        <?php endif; ?>
        <hr class="separador-listado<?= $crear ? ' separador-personal' : '' ?>">
        <details class="tareas-registradas"<?= isset($_GET['buscar']) ? ' open' : '' ?>>
            <summary>Tareas registradas</summary>
            <div class="contenido-tareas-registradas">
                <form method="get" class="filtros">
                    <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                    <?php if (isset($parametros['embed'])): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
                    <?php if ($crear): ?>
                        <input type="hidden" name="crear" value="1">
                        <input type="hidden" name="buscarPersonal" value="<?= $h(trim($buscarPersonal)) ?>">
                        <input type="hidden" name="documentoPersonal" value="<?= $h(trim($documentoPersonal)) ?>">
                        <input type="hidden" name="estadoPersonal" value="<?= $h($estadoPersonal) ?>">
                    <?php endif; ?>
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
                        <table class="tabla-tareas">
                            <thead><tr><th>Tarea</th><th>Prioridad</th><th>Fecha</th><th>Asignación</th><th>Estado</th><th>Acciones</th></tr></thead>
                            <tbody>
                            <?php foreach ($tareas as $tarea):
                                $activo = (int) $tarea['eliminado'] === 0;
                                $completada = $tarea['estado'] === 'completada';
                                $nombrePersonal = trim(($tarea['nombres'] ?? '') . ' ' . ($tarea['apellidos'] ?? ''));
                                $estadoEtiqueta = (int) $tarea['eliminado'] === 1 ? 'eliminada' : $tarea['estado'];
                            ?>
                                <tr>
                                    <td data-etiqueta="Tarea">
                                        <?php if (trim((string) ($tarea['titulo'] ?? '')) !== ''): ?><strong><?= $h($tarea['titulo']) ?></strong><br><?php endif; ?>
                                        <?php if ($tarea['instrucciones']): ?>
                                            <strong>Instrucciones</strong>
                                            <ol>
                                                <?php foreach ($tarea['instrucciones'] as $instruccion): ?>
                                                    <li><?= $h($instruccion['descripcion']) ?> — <?= (int) $instruccion['estado'] === 1 ? 'Completada' : 'No completada' ?></li>
                                                <?php endforeach; ?>
                                            </ol>
                                        <?php endif; ?>
                                        <?= $h($tarea['descripcion']) ?>
                                    </td>
                                    <td data-etiqueta="Prioridad"><?= $h($tarea['prioridad']) ?></td>
                                    <td data-etiqueta="Fecha"><?= $h(substr((string) $tarea['fechaYHora'], 0, 10)) ?></td>
                                    <td data-etiqueta="Asignación"><?= $h($nombrePersonal !== '' ? $nombrePersonal : 'Sin asignar') ?></td>
                                    <td data-etiqueta="Estado"><span class="estado estado-<?= $h(str_replace(' ', '-', $estadoEtiqueta)) ?>"><?= $h(ucfirst($estadoEtiqueta)) ?></span></td>
                                    <td data-etiqueta="Acciones">
                                        <?php if ($activo && !$completada): ?>
                                            <div class="acciones-tarea">
                                                <button type="button" class="abrir-reasignar-tarea"
                                                    data-tarea="<?= $h($tarea['idTarea']) ?>"
                                                    data-personal="<?= $h($tarea['idPersonal'] ?? '') ?>">Reasignar</button>
                                                <form method="post">
                                                    <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                                                    <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                                                    <input type="hidden" name="accion" value="personal_tarea_anular">
                                                    <input type="hidden" name="idTarea" value="<?= $h($tarea['idTarea']) ?>">
                                                    <button type="submit" class="anular">Anular</button>
                                                </form>
                                            </div>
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
            </div>
        </details>
        <script>
        (() => {
            const registradas = document.querySelector('.tareas-registradas');
            registradas.addEventListener('toggle', () => {
                if (registradas.open) {
                    registradas.querySelector('summary').scrollIntoView({ block: 'start' });
                }
            });
        })();
        </script>
        <?php if ($tareas): ?>
            <dialog id="dialogoReasignarTarea" aria-labelledby="tituloReasignarTarea" aria-describedby="ayudaReasignarTarea">
                <form method="post">
                    <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                    <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                    <input type="hidden" name="accion" value="personal_tarea_asignar">
                    <input type="hidden" name="idTarea" id="reasignarIdTarea">
                    <h2 id="tituloReasignarTarea">Reasignar tarea</h2>
                    <p id="ayudaReasignarTarea">Selecciona la persona responsable o deja la tarea sin asignar.</p>
                    <label>Personal
                        <select name="idPersonal" id="reasignarIdPersonal">
                            <option value="">Sin asignar</option>
                            <?php foreach ($personalAsignacion as $persona): ?>
                                <option value="<?= $h($persona['idPersonal']) ?>"><?= $h(trim($persona['nombres'] . ' ' . $persona['apellidos'] . ' — ' . $persona['tipoDocumento'] . ' ' . $persona['numeroDocumento'] . ' — ' . ((int) $persona['habilitado'] === 1 ? 'HABILITADO' : 'INHABILITADO'))) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <div class="dialogo-acciones">
                        <button type="button" class="secundario" id="cancelarReasignarTarea">Cancelar</button>
                        <button type="submit">Guardar cambio</button>
                    </div>
                </form>
            </dialog>
            <script>
            (() => {
                const dialogo = document.getElementById('dialogoReasignarTarea');
                const tarea = document.getElementById('reasignarIdTarea');
                const personal = document.getElementById('reasignarIdPersonal');
                document.querySelectorAll('.abrir-reasignar-tarea').forEach(boton => {
                    boton.addEventListener('click', () => {
                        tarea.value = boton.dataset.tarea;
                        personal.value = boton.dataset.personal;
                        if (personal.selectedIndex === -1) personal.value = '';
                        dialogo.showModal();
                        personal.focus();
                    });
                });
                document.getElementById('cancelarReasignarTarea').addEventListener('click', () => dialogo.close());
                dialogo.addEventListener('keydown', evento => {
                    if (evento.key === 'Escape') {
                        evento.preventDefault();
                        dialogo.close();
                    }
                });
            })();
            </script>
        <?php endif; ?>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
</body>
</html>
