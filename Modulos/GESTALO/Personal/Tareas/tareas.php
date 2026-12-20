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
        .empresa { margin: 12px 0 20px; color: #587080; }
        .empresa strong { color: #1b2a35; }
        .filtros { display: grid; grid-template-columns: minmax(220px, 2fr) minmax(150px, 1fr) minmax(150px, 1fr) minmax(150px, 1fr) auto; gap: 12px; align-items: end; margin: 0 0 18px; padding: 16px; border: 1px solid #dfe7ec; border-radius: 10px; background: #fbfcfd; }
        .barra-tareas { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin: 18px 0 12px; }
        .barra-tareas p { margin: 0; color: #587080; }
        dialog { width: min(720px, calc(100vw - 28px)); max-height: calc(100vh - 28px); border: 1px solid #dfe7ec; border-radius: 12px; padding: 0; color: #1b2a35; box-shadow: 0 18px 50px rgba(21,48,65,.24); }
        dialog::backdrop { background: rgba(27,42,53,.48); }
        .dialogo { padding: 22px; }
        .dialogo h2 { margin: 0 0 6px; }
        .dialogo-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
        fieldset { margin: 12px 0; padding: 10px 12px; border: 1px solid #dfe7ec; border-radius: 8px; }
        fieldset label { display: inline-flex; align-items: center; gap: 6px; margin-right: 14px; }
        fieldset input[type="radio"] { width: auto; margin: 0; }
        .personal-seleccionado { margin: 12px 0 16px; padding: 12px 14px; border-left: 5px solid #236d8e; border-radius: 8px; background: #edf7fb; }
        .personal-seleccionado strong { display: block; margin-bottom: 3px; }
        .ayuda-campo { display: block; margin-top: 6px; color: #587080; font-size: .88rem; font-weight: 400; }
        .opciones-vinculo { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin-top: 12px; }
        .opciones-vinculo label { display: grid; grid-template-columns: auto 1fr; gap: 7px; align-items: start; margin: 0; padding: 12px; border: 1px solid #b4c3cb; border-radius: 8px; background: #fff; cursor: pointer; }
        .opciones-vinculo label:has(input:checked) { border: 2px solid #236d8e; background: #edf7fb; }
        .opciones-vinculo strong { display: block; }
        .tabla-personal { max-height: 220px; overflow: auto; border: 1px solid #dfe7ec; border-radius: 8px; }
        .tabla-personal table { width: 100%; border-collapse: collapse; }
        .tabla-personal th, .tabla-personal td { padding: 9px 10px; border-bottom: 1px solid #dfe7ec; text-align: left; }
        .tabla-personal tr:last-child td { border-bottom: 0; }
        .tabla-personal input { width: auto; margin: 0 7px 0 0; }
        textarea { width: 100%; min-height: 92px; margin-top: 7px; padding: 11px 12px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; resize: vertical; }
        .dialogo-acciones { display: flex; justify-content: flex-end; gap: 10px; margin-top: 18px; }
        .secundario { background: #fff; border: 1px solid #aebdc6; color: #23566e; }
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
        .anular { background: #b52b2b; }
        .vacio, .error { padding: 12px; border-radius: 7px; }
        .vacio { background: #f3f6f8; }
        .error { background: #fff0ef; color: #8c241d; }
        @media (max-width: 760px) {
            body { padding: 12px; }
            main { padding: 18px; }
            .filtros { grid-template-columns: 1fr; }
            .barra-tareas { align-items: stretch; flex-direction: column; }
            .dialogo-grid { grid-template-columns: 1fr; }
            .opciones-vinculo { grid-template-columns: 1fr; }
            .dialogo-acciones { flex-direction: column-reverse; }
            .dialogo-acciones button { width: 100%; }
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
        <?php if ($crear): ?>
            <p><a class="boton-volver" href="tareas.php?<?= $h(http_build_query(['empresa' => $idEmpresa] + (isset($parametros['embed']) ? ['embed' => '1'] : []))) ?>">Volver al listado de tareas</a></p>
            <form method="get" class="filtros">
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
            <div class="tabla-contenedor">
                <table>
                    <thead><tr><th>Personal</th><th>Documento</th><th>Estado</th></tr></thead>
                    <tbody>
                    <?php foreach ($personal as $persona): ?>
                        <tr class="acceso-personal abrir-tarea-personal" tabindex="0" role="button"
                            data-id="<?= $h($persona['idPersonal']) ?>"
                            data-nombre="<?= $h(trim($persona['nombres'] . ' ' . $persona['apellidos'])) ?>"
                            aria-label="Crear tarea para <?= $h(trim($persona['nombres'] . ' ' . $persona['apellidos'])) ?>">
                            <td><?= $h(trim($persona['nombres'] . ' ' . $persona['apellidos'])) ?></td>
                            <td><?= $h(trim($persona['tipoDocumento'] . ' ' . $persona['numeroDocumento'])) ?></td>
                            <td><?= (int) $persona['habilitado'] === 1 ? 'HABILITADO' : 'INHABILITADO' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if (!$personal): ?><p class="vacio">No hay personal que coincida con los filtros.</p><?php endif; ?>
        <?php else: ?>
            <div class="barra-tareas">
                <p><?= count($tareas) ?> tarea<?= count($tareas) === 1 ? '' : 's' ?> en esta consulta.</p>
                <a class="boton" href="tareas.php?<?= $h(http_build_query(['empresa' => $idEmpresa, 'crear' => '1'] + (isset($parametros['embed']) ? ['embed' => '1'] : []))) ?>">Crear tarea</a>
            </div>
        <?php endif; ?>
        <?php if ($crear): ?>
            <dialog id="dialogoCrearTarea" aria-labelledby="tituloCrearTarea">
                <form method="post" class="dialogo">
                    <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                    <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                    <input type="hidden" name="accion" value="personal_tarea_crear">
                    <input type="hidden" name="idPersonal" id="crearIdPersonal">
                    <input type="hidden" name="tipoDestino" id="crearTipoDestino" value="reserva">
                    <input type="hidden" name="idDestino" id="crearIdDestino">
                    <h2 id="tituloCrearTarea">Crear tarea</h2>
                    <p class="personal-seleccionado"><strong>Persona responsable</strong><span id="crearNombrePersonal"></span></p>
                    <div class="dialogo-grid">
                        <label>¿Qué tipo de trabajo es?
                            <select name="tipoTarea" id="crearTipoTarea" aria-describedby="descripcionTipoTarea" required>
                                <option value="operativas" data-descripcion="Actividades habituales para que todo funcione bien.">Trabajo diario</option>
                                <option value="mantenimiento" data-descripcion="Revisar o reparar instalaciones, equipos y muebles.">Revisión y arreglos</option>
                                <option value="limpieza" data-descripcion="Limpiar y ordenar espacios.">Limpieza</option>
                                <option value="recepcion" data-descripcion="Recibir, orientar o ayudar a los huéspedes.">Atención a huéspedes</option>
                                <option value="inventario" data-descripcion="Revisar o contar materiales y suministros.">Revisión de materiales</option>
                                <option value="administrativas" data-descripcion="Organizar documentos, pagos u otras gestiones.">Administración</option>
                                <option value="personalizadas" data-descripcion="Una tarea que no encaja en las otras opciones.">Otro tipo de trabajo</option>
                            </select>
                            <span class="ayuda-campo" id="descripcionTipoTarea" aria-live="polite">Actividades habituales para que todo funcione bien.</span>
                        </label>
                        <label>¿Qué tan urgente es?
                            <select name="prioridad" id="crearPrioridad" aria-describedby="descripcionPrioridad" required>
                                <option value="baja" data-descripcion="Puede hacerse otro día.">Baja</option>
                                <option value="normal" data-descripcion="Dentro del horario habitual." selected>Normal</option>
                                <option value="alta" data-descripcion="Necesita atención hoy.">Alta</option>
                                <option value="urgente" data-descripcion="Debe hacerse de inmediato.">Urgente</option>
                            </select>
                            <span class="ayuda-campo" id="descripcionPrioridad" aria-live="polite">Dentro del horario habitual.</span>
                        </label>
                    </div>
                    <fieldset>
                        <legend>¿Dónde se realizará?</legend>
                        <div class="opciones-vinculo">
                            <label><input type="radio" name="tipoDestinoRadio" value="reserva" checked><span><strong>Reserva concreta</strong><span class="ayuda-campo">Una visita o reserva específica.</span></span></label>
                            <label><input type="radio" name="tipoDestinoRadio" value="alojamiento"><span><strong>Habitación o unidad</strong><span class="ayuda-campo">Un alojamiento de la propiedad.</span></span></label>
                            <label><input type="radio" name="tipoDestinoRadio" value="inmueble"><span><strong>Propiedad</strong><span class="ayuda-campo">El inmueble o edificio completo.</span></span></label>
                        </div>
                    </fieldset>
                    <label>Selecciona una opción
                        <select id="crearSeleccionDestino" required>
                            <option value="">Primero elige Reserva, Alojamiento o Inmueble</option>
                        </select>
                    </label>
                    <label>¿Cuándo debe hacerse?
                        <input type="datetime-local" name="fechaYHora" value="<?= $h(date('Y-m-d\TH:i')) ?>" required>
                        <span class="ayuda-campo">Puedes cambiar el día y la hora. Por defecto aparece ahora.</span>
                    </label>
                    <label>¿Qué debe hacer exactamente?
                        <textarea name="descripcion" maxlength="500" required></textarea>
                        <span class="ayuda-campo">Escribe una instrucción clara y breve.</span>
                    </label>
                    <div class="dialogo-acciones">
                        <button type="button" class="secundario" id="cancelarCrearTarea">Cancelar</button>
                        <button type="submit">Crear tarea</button>
                    </div>
                </form>
            </dialog>
        <?php endif; ?>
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
<script>
    const dialogoCrearTarea = document.getElementById('dialogoCrearTarea');
    const cancelarCrearTarea = document.getElementById('cancelarCrearTarea');
    const crearIdPersonal = document.getElementById('crearIdPersonal');
    const crearNombrePersonal = document.getElementById('crearNombrePersonal');
    const crearTipoDestino = document.getElementById('crearTipoDestino');
    const crearIdDestino = document.getElementById('crearIdDestino');
    const crearSeleccionDestino = document.getElementById('crearSeleccionDestino');
    function vincularDescripcion(selectorId, descripcionId) {
        const selector = document.getElementById(selectorId);
        const descripcion = document.getElementById(descripcionId);
        if (!selector || !descripcion) return;
        const actualizar = () => {
            descripcion.textContent = selector.selectedOptions[0].dataset.descripcion;
        };
        selector.addEventListener('change', actualizar);
        actualizar();
    }
    vincularDescripcion('crearTipoTarea', 'descripcionTipoTarea');
    vincularDescripcion('crearPrioridad', 'descripcionPrioridad');
    const opcionesDestino = {
        reserva: <?= json_encode(array_map(static fn(array $e): array => [
            'id' => (string) $e['idEstancia'],
            'label' => 'Reserva ' . $e['idEstancia'] . ' — ' . trim(($e['nombreAlojamiento'] ?? '') . ' · ' . ($e['nombreInmueble'] ?? ''), ' ·'),
        ], $reservas), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>,
        alojamiento: <?= json_encode(array_map(static fn(array $a): array => [
            'id' => (string) $a['idAlojamiento'],
            'label' => 'Alojamiento: ' . ($a['nombreAlojamiento'] ?? '') . ' — ' . ($a['nombreInmueble'] ?? ''),
        ], $alojamientos), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>,
        inmueble: <?= json_encode(array_map(static fn(array $i): array => [
            'id' => (string) $i['idInmueble'],
            'label' => 'Inmueble: ' . ($i['nombreInmueble'] ?? ''),
        ], $inmuebles), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>,
    };

    function cargarOpcionesDestino(tipo) {
        if (!crearSeleccionDestino) return;
        crearTipoDestino.value = tipo;
        crearIdDestino.value = '';
        crearSeleccionDestino.innerHTML = '<option value="">Selecciona una opción</option>';
        (opcionesDestino[tipo] || []).forEach(opcion => {
            const option = document.createElement('option');
            option.value = opcion.id;
            option.textContent = opcion.label;
            crearSeleccionDestino.appendChild(option);
        });
    }

    document.querySelectorAll('.abrir-tarea-personal').forEach(boton => {
        boton.addEventListener('click', () => {
            crearIdPersonal.value = boton.dataset.id || '';
            crearNombrePersonal.textContent = boton.dataset.nombre || '';
            cargarOpcionesDestino('reserva');
            document.querySelectorAll('input[name="tipoDestinoRadio"]').forEach(radio => {
                radio.checked = radio.value === 'reserva';
            });
            if (typeof dialogoCrearTarea.showModal === 'function') {
                dialogoCrearTarea.showModal();
            } else {
                dialogoCrearTarea.setAttribute('open', 'open');
            }
        });
        boton.addEventListener('keydown', evento => {
            if (evento.key === 'Enter' || evento.key === ' ') {
                evento.preventDefault();
                boton.click();
            }
        });
    });
    if (cancelarCrearTarea && dialogoCrearTarea) {
        cancelarCrearTarea.addEventListener('click', () => dialogoCrearTarea.close());
    }
    document.querySelectorAll('input[name="tipoDestinoRadio"]').forEach(radio => {
        radio.addEventListener('change', () => {
            if (radio.checked) cargarOpcionesDestino(radio.value);
        });
    });
    if (crearSeleccionDestino) {
        crearSeleccionDestino.addEventListener('change', () => {
            crearIdDestino.value = crearSeleccionDestino.value;
        });
    }
</script>
</body>
</html>
