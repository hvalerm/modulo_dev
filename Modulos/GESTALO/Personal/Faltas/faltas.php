<?php
require_once __DIR__ . '/../../Nucleo/util/Compartidos/db.php';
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
if (!is_string($_SESSION['csrf'] ?? null)) $_SESSION['csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf'];
$acciones = ['personal_falta_preparar', 'personal_falta_crear', 'personal_falta_anular'];
$accion = is_string($_POST['accion'] ?? null) && in_array($_POST['accion'], $acciones, true) ? $_POST['accion'] : '';
$confirmacion = gestaloLeerDecision($accion, $idEmpresa, $csrf);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_personal_faltas'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_personal_faltas'][$idEmpresa]);
$buscar = $_GET['buscar'] ?? '';
$estado = $_GET['estado'] ?? '';
$desde = $_GET['desde'] ?? '';
$hasta = $_GET['hasta'] ?? '';
$parametros = ['empresa' => $idEmpresa];
if (($_GET['embed'] ?? null) === '1') $parametros['embed'] = '1';
$parametrosAcceso = $parametros;
$seleccion = null;
$datosFalta = null;
$personal = [];
$faltas = [];
try {
    if (!is_string($buscar) || !is_string($estado) || !is_string($desde) || !is_string($hasta)) {
        throw new InvalidArgumentException('Los filtros de faltas no son válidos.');
    }
    $parametros += ['buscar' => $buscar, 'estado' => $estado, 'desde' => $desde, 'hasta' => $hasta];
    if ($error === '') {
        $pdo = getGestaloPDO();
        if ($metodo === 'POST' && !$confirmacion['cancelada']) {
            if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
                http_response_code(403);
                throw new InvalidArgumentException('Solicitud no válida. Recarga la página e inténtalo de nuevo.');
            }
            if ($accion === 'personal_falta_preparar') {
                $idPersonal = filter_var($_POST['idPersonal'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                $periodo = $_POST['periodo'] ?? null;
                $motivo = $_POST['motivo'] ?? null;
                $inicio = $periodo === 'hoy' ? gmdate('Y-m-d') : ($_POST['fechaInicio'] ?? null);
                $fin = $periodo === 'hoy' ? $inicio : ($_POST['fechaFin'] ?? null);
                if ($idPersonal === false || !in_array($periodo, ['hoy', 'intervalo'], true)
                    || !is_string($inicio) || !is_string($fin) || !is_string($motivo)) {
                    throw new InvalidArgumentException('Selecciona una persona y el periodo de la falta.');
                }
                $datosFalta = ['idPersonal' => (string) $idPersonal] + gestaloValidarFechasFalta($inicio, $fin, $motivo);
                $seleccion = gestaloPrepararFaltaPersonal($pdo, $idEmpresa, $idPersonal, $datosFalta, null);
            } elseif (in_array($accion, ['personal_falta_crear', 'personal_falta_anular'], true)) {
                if (gestaloConfirmarProcesamiento($confirmacion, $pdo, $accion, $idEmpresa, $empresa['nombre_empresa'])) {
                    if ($accion === 'personal_falta_crear') {
                        gestaloRegistrarFaltaPersonal($pdo, $idEmpresa, (int) $confirmacion['datos']['idPersonal'],
                            $confirmacion['datos'], $confirmacion['antes']);
                        $_SESSION['gestalo_personal_faltas'][$idEmpresa] = 'La falta se registró y las tareas afectadas quedaron reasignadas o sin asignar.';
                    } else {
                        gestaloAnularFaltaPersonal($pdo, $idEmpresa, (int) $confirmacion['datos']['idFalta'], $confirmacion['antes']);
                        $_SESSION['gestalo_personal_faltas'][$idEmpresa] = 'La falta se anuló. Las tareas no se reasignan automáticamente.';
                    }
                    header('Location: faltas.php?' . http_build_query($parametros), true, 303);
                    exit;
                }
            } else {
                throw new InvalidArgumentException('La acción de faltas no es válida.');
            }
        }
        $personal = gestaloListarPersonal($pdo, $idEmpresa);
        $faltas = gestaloListarFaltasPersonal($pdo, $idEmpresa, trim($buscar), $estado, $desde, $hasta);
    }
} catch (InvalidArgumentException $e) {
    if (http_response_code() !== 403) http_response_code(400);
    $error = $e->getMessage();
} catch (DomainException $e) {
    http_response_code(409);
    $error = $e->getMessage();
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudieron consultar o registrar faltas: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudieron cargar o guardar las faltas. Inténtalo más tarde.';
}
if ($error !== '') $confirmacion['pendiente'] = null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Faltas | GESTALO</title>
    <link rel="icon" type="image/png" href="../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #edf2f5; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1180px; margin: auto; padding: 28px; background: #fff; border: 1px solid #dfe7ec; border-radius: 14px; }
        h1, h2 { margin-top: 0; }
        .migas, .ayuda { color: #587080; }
        fieldset { margin: 18px 0; padding: 18px; border: 1px solid #dfe7ec; border-radius: 10px; }
        legend, label { font-weight: 650; }
        label { display: block; margin-top: 12px; }
        input, select, textarea { width: 100%; margin-top: 7px; padding: 11px 12px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        input[type="search"] { border-style: dotted; }
        .periodo { display: flex; gap: 24px; }
        .periodo input { width: auto; }
        .fechas, .filtros { display: grid; gap: 12px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .filtros { grid-template-columns: repeat(4, minmax(0, 1fr)) auto; align-items: end; margin-bottom: 18px; }
        [hidden] { display: none !important; }
        button, .volver { display: inline-block; margin-top: 12px; padding: 11px 14px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; text-decoration: none; cursor: pointer; }
        .anular { background: #b52b2b; }
        input:focus, select:focus, textarea:focus, button:focus-visible, a:focus-visible { outline: 3px solid #77b8d5; outline-offset: 2px; }
        hr { margin: 24px 0; border: 0; border-top: 1px solid #dfe7ec; }
        .tabla-contenedor { overflow-x: auto; border: 1px solid #dfe7ec; border-radius: 10px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 13px 14px; border-bottom: 1px solid #dfe7ec; text-align: left; }
        th { background: #f1f5f7; }
        .error { padding: 12px; border-radius: 7px; background: #fff0ef; color: #8c241d; }
        @media (max-width: 760px) {
            body { padding: 12px; } main { padding: 18px; }
            .fechas, .filtros { grid-template-columns: 1fr; }
        }
    </style>
    <link rel="stylesheet" href="../../Nucleo/tablas.css">
    <script src="../../Nucleo/tablas.js" defer></script>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p class="migas">GESTALO › Personal</p>
    <h1>Faltas</h1>
    <p>Registra las faltas del personal de <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <p class="ayuda">Durante una falta no se pueden asignar tareas ni crear nuevos turnos para esas fechas. Los turnos existentes se conservan.</p>
    <?php if ($error !== ''): ?>
        <p class="error" role="alert"><?= $h($error) ?></p>
        <a class="volver" href="faltas.php?<?= $h(http_build_query($parametrosAcceso)) ?>">Volver a Faltas</a>
    <?php endif; ?>
    <?php if ($error === ''): ?>
        <?php if ($seleccion !== null): ?>
            <fieldset>
                <legend>Revisar tareas antes de registrar la falta</legend>
                <p><strong><?= $h(trim($seleccion['personal']['nombres'] . ' ' . $seleccion['personal']['apellidos'])) ?></strong>:
                    <?= $h($datosFalta['fechaInicio'] . ' al ' . $datosFalta['fechaFin']) ?></p>
                <form method="post">
                    <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                    <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                    <input type="hidden" name="accion" value="personal_falta_crear">
                    <?php foreach ($datosFalta as $campo => $valor): ?>
                        <input type="hidden" name="<?= $h($campo) ?>" value="<?= $h($valor) ?>">
                    <?php endforeach; ?>
                    <?php if (!$seleccion['tareas']): ?><p>No hay tareas activas en estas fechas.</p><?php endif; ?>
                    <?php foreach ($seleccion['tareas'] as $tarea): ?>
                        <?php $tituloTarea = trim((string) ($tarea['titulo'] ?? '')); ?>
                        <label><?= $h(($tituloTarea !== '' ? $tituloTarea . ' — ' : '') . $tarea['descripcion'] . ' — ' . substr($tarea['fechaYHora'], 0, 10)) ?>
                            <select name="asignaciones[<?= $h($tarea['idTarea']) ?>]" required>
                                <option value="">Selecciona un destino</option>
                                <option value="sin_asignar">Sin asignar</option>
                                <?php foreach ($personal as $persona): ?>
                                    <?php if ((int) $persona['idPersonal'] === (int) $datosFalta['idPersonal']) continue; ?>
                                    <option value="<?= $h($persona['idPersonal']) ?>"><?= $h(trim($persona['nombres'] . ' ' . $persona['apellidos'])) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    <?php endforeach; ?>
                    <button type="submit">Continuar y confirmar</button>
                    <a class="volver" href="faltas.php?<?= $h(http_build_query($parametros)) ?>">Cancelar</a>
                </form>
            </fieldset>
        <?php else: ?>
            <fieldset>
                <legend>Registrar falta</legend>
                <form method="post">
                    <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                    <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                    <input type="hidden" name="accion" value="personal_falta_preparar">
                    <label>Personal<select name="idPersonal" required>
                        <option value="">Selecciona una persona</option>
                        <?php foreach ($personal as $persona): ?>
                            <option value="<?= $h($persona['idPersonal']) ?>"><?= $h(trim($persona['nombres'] . ' ' . $persona['apellidos'] . ' — ' . $persona['numeroDocumento'])) ?></option>
                        <?php endforeach; ?>
                    </select></label>
                    <div class="periodo">
                        <label><input type="radio" name="periodo" value="hoy" checked> Por hoy</label>
                        <label><input type="radio" name="periodo" value="intervalo"> Por intervalo</label>
                    </div>
                    <p id="fechaHoy" class="ayuda">Hoy: <?= $h(gmdate('Y-m-d')) ?> (fecha UTC del sistema).</p>
                    <div class="fechas" id="intervaloFalta">
                        <label>Desde<input type="date" name="fechaInicio"></label>
                        <label>Hasta<input type="date" name="fechaFin"></label>
                    </div>
                    <label>Motivo (opcional)<textarea name="motivo" maxlength="500"></textarea></label>
                    <button type="submit">Revisar tareas</button>
                </form>
            </fieldset>
        <?php endif; ?>
        <hr>
        <h2>Faltas registradas</h2>
        <form method="get" class="filtros">
            <?php foreach ($parametros as $campo => $valor): ?><input type="hidden" name="<?= $h($campo) ?>" value="<?= $h($valor) ?>"><?php endforeach; ?>
            <label>Personal o motivo<input type="search" name="buscar" maxlength="100" value="<?= $h($buscar) ?>"></label>
            <label>Estado<select name="estado">
                <?php foreach (['' => 'Todas', 'registrada' => 'Registradas'] as $valor => $etiqueta): ?>
                    <option value="<?= $h($valor) ?>"<?= $estado === $valor ? ' selected' : '' ?>><?= $h($etiqueta) ?></option>
                <?php endforeach; ?>
            </select></label>
            <label>Desde<input type="date" name="desde" value="<?= $h($desde) ?>"></label>
            <label>Hasta<input type="date" name="hasta" value="<?= $h($hasta) ?>"></label>
            <button type="submit">Aplicar filtros</button>
        </form>
        <?php if ($faltas): ?>
            <div class="tabla-contenedor"><table>
                <thead><tr><th>Personal</th><th>Periodo</th><th>Motivo</th><th>Estado</th><th>Acciones</th></tr></thead>
                <tbody><?php foreach ($faltas as $falta):
                    $nombre = trim(($falta['nombres'] ?? '') . ' ' . ($falta['apellidos'] ?? ''));
                ?><tr>
                    <td><?= $h($nombre !== '' ? $nombre : 'Personal no disponible') ?></td>
                    <td><?= $h($falta['fechaInicio'] . ' al ' . $falta['fechaFin']) ?></td>
                    <td><?= $h($falta['motivo'] !== '' ? $falta['motivo'] : 'Sin motivo') ?></td>
                    <td><?= (int) $falta['eliminado'] === 1 ? 'ANULADA' : 'REGISTRADA' ?></td>
                    <td><?php if ((int) $falta['eliminado'] === 0): ?><form method="post">
                        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                        <input type="hidden" name="accion" value="personal_falta_anular">
                        <input type="hidden" name="idFalta" value="<?= $h($falta['idFalta']) ?>">
                        <button type="submit" class="anular">Anular falta</button>
                    </form><?php endif; ?></td>
                </tr><?php endforeach; ?></tbody>
            </table></div>
        <?php else: ?><p>No hay faltas que coincidan con los filtros.</p><?php endif; ?>
    <?php endif; ?>
    <p><a class="volver" href="../Situacion/situacion.php?<?= $h(http_build_query($parametrosAcceso)) ?>">Volver a Situación actual</a></p>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
<script>
(() => {
    const intervalo = document.getElementById('intervaloFalta');
    if (!intervalo) return;
    const actualizar = () => {
        const porIntervalo = document.querySelector('input[name="periodo"]:checked').value === 'intervalo';
        intervalo.hidden = !porIntervalo;
        document.getElementById('fechaHoy').hidden = porIntervalo;
        intervalo.querySelectorAll('input').forEach(campo => {
            campo.disabled = !porIntervalo;
            campo.required = porIntervalo;
        });
    };
    document.querySelectorAll('input[name="periodo"]').forEach(radio => radio.addEventListener('change', actualizar));
    actualizar();
})();
</script>
</body>
</html>
