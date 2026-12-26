<?php
require_once __DIR__ . '/../../Nucleo/util/Compartidos/db.php';
require_once __DIR__ . '/../../Nucleo/util/Compartidos/consultas.php';
require_once __DIR__ . '/../../Nucleo/util/Compartidos/eliminaciones.php';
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
$accionesValidas = ['personal_turno_crear', 'personal_turno_actualizar', 'personal_turno_anular'];
$accion = is_string($_POST['accion'] ?? null) && in_array($_POST['accion'], $accionesValidas, true)
    ? $_POST['accion'] : '';
$confirmacion = gestaloLeerDecision($accion !== '' ? $accion : 'personal_turno_crear', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_personal_turnos'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_personal_turnos'][$idEmpresa]);

$buscar = $_GET['buscar'] ?? '';
$estado = $_GET['estado'] ?? '';
$desde = $_GET['desde'] ?? '';
$hasta = $_GET['hasta'] ?? '';
if (!is_string($buscar) || mb_strlen(trim($buscar), 'UTF-8') > 100
    || !is_string($estado) || !in_array($estado, ['', 'pendiente', 'en curso', 'completado', 'anulado'], true)
    || !is_string($desde) || ($desde !== '' && !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $desde))
    || !is_string($hasta) || ($hasta !== '' && !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $hasta))
    || ($desde !== '' && $hasta !== '' && $hasta < $desde)) {
    http_response_code(400);
    $error = 'Los filtros de turnos no son válidos.';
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
                if ($accion === 'personal_turno_crear') {
                    gestaloCrearTurnoPersonal(
                        $pdo,
                        $idEmpresa,
                        (int) $confirmacion['datos']['idPersonal'],
                        $confirmacion['datos']['idAlojamiento'] === '' ? null : (int) $confirmacion['datos']['idAlojamiento'],
                        $confirmacion['datos']['inicio'],
                        $confirmacion['datos']['fin'],
                        $confirmacion['datos']['descripcion']
                    );
                    $_SESSION['gestalo_personal_turnos'][$idEmpresa] = 'El turno se creó correctamente.';
                } elseif ($accion === 'personal_turno_actualizar') {
                    gestaloActualizarTurnoPersonal(
                        $pdo,
                        $idEmpresa,
                        (int) $confirmacion['datos']['idTurno'],
                        (int) $confirmacion['datos']['idPersonal'],
                        $confirmacion['datos']['idAlojamiento'] === '' ? null : (int) $confirmacion['datos']['idAlojamiento'],
                        $confirmacion['datos']['inicio'],
                        $confirmacion['datos']['fin'],
                        $confirmacion['datos']['descripcion'],
                        $confirmacion['antes']
                    );
                    $_SESSION['gestalo_personal_turnos'][$idEmpresa] = 'El turno se actualizó correctamente.';
                } else {
                    gestaloAnularTurnoPersonal(
                        $pdo,
                        $idEmpresa,
                        (int) $confirmacion['datos']['idTurno'],
                        $confirmacion['antes']
                    );
                    $_SESSION['gestalo_personal_turnos'][$idEmpresa] = 'El turno se anuló.';
                }
                header('Location: turnos.php?' . http_build_query($parametros), true, 303);
                exit;
            }
        } catch (InvalidArgumentException $e) {
            http_response_code(400);
            $error = $e->getMessage();
        } catch (DomainException $e) {
            http_response_code(409);
            $error = $e->getMessage();
        } catch (PDOException | RuntimeException $e) {
            error_log('GESTALO: no se pudo actualizar un turno personal: ' . $e->getMessage());
            http_response_code(503);
            $error = 'No se pudo actualizar el turno. Inténtalo más tarde.';
        }
    }
}

$turnos = [];
$personal = [];
$alojamientos = [];
if ($error === '') {
    try {
        $pdo = getGestaloPDO();
        $turnos = gestaloListarTurnosPersonal($pdo, $idEmpresa, $buscar, $estado, $desde, $hasta);
        $personal = gestaloListarPersonal($pdo, $idEmpresa);
        $alojamientos = gestaloListarAlojamientos($pdo, $idEmpresa);
    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        $error = $e->getMessage();
    } catch (PDOException | RuntimeException $e) {
        error_log('GESTALO: no se pudieron listar los turnos personales: ' . $e->getMessage());
        http_response_code(503);
        $error = 'No se pudieron cargar los turnos. Inténtalo más tarde.';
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
    <title>Turnos | GESTALO</title>
    <link rel="icon" type="image/png" href="../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #edf2f5; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1180px; margin: auto; padding: 28px; background: #fff; border: 1px solid #dfe7ec; border-radius: 14px; box-shadow: 0 8px 24px rgba(30,65,82,.08); }
        .migas { margin: 0 0 8px; color: #587080; }
        h1 { margin: 0; }
        h2 { margin-top: 0; }
        hr { margin: 24px 0; border: 0; border-top: 1px solid #dfe7ec; }
        .empresa { margin: 12px 0 20px; color: #587080; }
        .empresa strong { color: #1b2a35; }
        fieldset { margin: 18px 0; padding: 18px; border: 1px solid #dfe7ec; border-radius: 10px; }
        legend { padding: 0 8px; color: #405663; font-weight: 750; }
        .cuadricula { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; align-items: end; }
        .filtros { display: grid; grid-template-columns: minmax(220px, 2fr) minmax(150px, 1fr) minmax(150px, 1fr) minmax(150px, 1fr) auto; gap: 12px; align-items: end; margin: 0 0 18px; padding: 16px; border: 1px solid #dfe7ec; border-radius: 10px; background: #fbfcfd; }
        label { display: block; color: #405663; font-weight: 650; }
        input, select, textarea { width: 100%; margin-top: 7px; padding: 11px 12px; border: 1px solid #aebdc6; border-radius: 7px; background: #fff; font: inherit; }
        textarea { min-height: 78px; resize: vertical; }
        input[type="search"] { border-style: dotted; }
        input:focus, select:focus, textarea:focus, button:focus-visible { outline: 3px solid #77b8d5; outline-offset: 2px; }
        button { min-height: 42px; padding: 10px 14px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 650; cursor: pointer; }
        .anular { background: #b52b2b; }
        .tabla-contenedor { overflow-x: auto; border: 1px solid #dfe7ec; border-radius: 10px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 13px 14px; border-bottom: 1px solid #dfe7ec; text-align: left; overflow-wrap: anywhere; vertical-align: top; }
        th { background: #f1f5f7; color: #405663; }
        tbody tr:hover { background: #f7fafb; }
        tbody tr:last-child td { border-bottom: 0; }
        .estado { display: inline-flex; align-items: center; min-height: 28px; padding: 4px 9px; border-radius: 999px; font-size: .88rem; font-weight: 700; }
        .estado-pendiente { background: #fdeed2; color: #7a5616; }
        .estado-en-curso { background: #dcecf7; color: #23566e; }
        .estado-completado { background: #dff1e5; color: #1f6635; }
        .estado-anulado, .estado-eliminado { background: #fde2df; color: #9a2d25; }
        .acciones-turno { display: grid; gap: 8px; min-width: 260px; }
        details { min-width: 260px; }
        details form { display: grid; gap: 8px; margin-top: 10px; }
        .vacio, .error { padding: 12px; border-radius: 7px; }
        .vacio { background: #f3f6f8; }
        .error { background: #fff0ef; color: #8c241d; }
        @media (max-width: 760px) {
            body { padding: 12px; }
            main { padding: 18px; }
            .cuadricula, .filtros { grid-template-columns: 1fr; }
            th, td { padding: 11px 10px; }
        }
    </style>
    <link rel="stylesheet" href="../../Nucleo/tablas.css">
    <script src="../../Nucleo/tablas.js" defer></script>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p class="migas">GESTALO › Mi personal</p>
    <h1>Turnos</h1>
    <p class="empresa">Programación de turnos de <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php if ($error !== ''): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($error === ''): ?>
        <fieldset>
            <legend>Crear turno</legend>
            <form method="post" class="cuadricula">
                <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                <input type="hidden" name="accion" value="personal_turno_crear">
                <label>Personal<select name="idPersonal" required>
                    <option value="">Selecciona una persona</option>
                    <?php foreach ($personal as $persona): ?>
                        <option value="<?= $h($persona['idPersonal']) ?>">
                            <?= $h(trim($persona['nombres'] . ' ' . $persona['apellidos'] . ' — ' . ((int) $persona['habilitado'] === 1 ? 'HABILITADO' : 'INHABILITADO'))) ?>
                        </option>
                    <?php endforeach; ?>
                </select></label>
                <label>Alojamiento<select name="idAlojamiento">
                    <option value="">General / sin alojamiento</option>
                    <?php foreach ($alojamientos as $alojamiento): ?>
                        <option value="<?= $h($alojamiento['idAlojamiento']) ?>">
                            <?= $h($alojamiento['nombreAlojamiento']) ?>
                        </option>
                    <?php endforeach; ?>
                </select></label>
                <label>Entrada<input name="inicio" type="datetime-local" required></label>
                <label>Salida<input name="fin" type="datetime-local" required></label>
                <label style="grid-column: 1 / -1;">Descripción<textarea name="descripcion" maxlength="255"></textarea></label>
                <button type="submit">Crear turno</button>
            </form>
        </fieldset>
        <hr>
        <h2>Turnos registrados</h2>
        <form method="get" class="filtros">
            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
            <?php if (isset($parametros['embed'])): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
            <label>Personal o descripción<input name="buscar" type="search" maxlength="100" value="<?= $h($buscar) ?>"></label>
            <label>Estado<select name="estado">
                <?php foreach (['' => 'Todos', 'pendiente' => 'Pendientes', 'en curso' => 'En curso', 'completado' => 'Completados', 'anulado' => 'Anulados'] as $clave => $etiqueta): ?>
                    <option value="<?= $h($clave) ?>"<?= $estado === $clave ? ' selected' : '' ?>><?= $h($etiqueta) ?></option>
                <?php endforeach; ?>
            </select></label>
            <label>Desde<input name="desde" type="date" value="<?= $h($desde) ?>"></label>
            <label>Hasta<input name="hasta" type="date" value="<?= $h($hasta) ?>"></label>
            <button type="submit">Aplicar filtros</button>
        </form>
        <?php if ($turnos): ?>
            <div class="tabla-contenedor">
                <table>
                    <thead><tr><th>Personal</th><th>Alojamiento</th><th>Entrada</th><th>Salida</th><th>Estado</th><th>Acciones</th></tr></thead>
                    <tbody>
                    <?php foreach ($turnos as $turno):
                        $estadoTurno = (int) $turno['eliminado'] === 1 ? 'eliminado' : $turno['estado'];
                        $modificable = (int) $turno['eliminado'] === 0 && !in_array($estadoTurno, ['completado', 'anulado'], true);
                        $nombre = trim(($turno['nombres'] ?? '') . ' ' . ($turno['apellidos'] ?? ''));
                    ?>
                        <tr>
                            <td><?= $h($nombre !== '' ? $nombre : 'Personal no disponible') ?></td>
                            <td><?= $h($turno['nombreAlojamiento'] ?: ($turno['idAlojamiento'] === null ? 'General' : 'Alojamiento no disponible')) ?></td>
                            <td><?= $h($turno['inicio']) ?></td>
                            <td><?= $h($turno['fin']) ?></td>
                            <td><span class="estado estado-<?= $h(str_replace(' ', '-', $estadoTurno)) ?>"><?= $h(ucfirst($estadoTurno)) ?></span>
                                <?php if ((int) $turno['tieneFalta'] === 1): ?><p>Falta registrada en este periodo. El turno se conserva.</p><?php endif; ?>
                            </td>
                            <td>
                                <?php if ($modificable): ?>
                                    <details>
                                        <summary>Actualizar turno</summary>
                                        <?php
                                            $entrada = preg_replace('/\.(\d+)$/', '', (string) $turno['inicio']);
                                            $entrada = str_replace(' ', 'T', $entrada);
                                            $salida = preg_replace('/\.(\d+)$/', '', (string) $turno['fin']);
                                            $salida = str_replace(' ', 'T', $salida);
                                        ?>
                                        <form method="post">
                                            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                                            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                                            <input type="hidden" name="accion" value="personal_turno_actualizar">
                                            <input type="hidden" name="idTurno" value="<?= $h($turno['idTurno']) ?>">
                                            <label>Personal<select name="idPersonal" required>
                                                <?php if (!in_array((string) $turno['idPersonal'], array_map('strval', array_column($personal, 'idPersonal')), true)): ?>
                                                    <option value="" selected disabled>Selecciona personal disponible</option>
                                                <?php endif; ?>
                                                <?php foreach ($personal as $persona): ?>
                                                    <option value="<?= $h($persona['idPersonal']) ?>"<?= (string) $persona['idPersonal'] === (string) $turno['idPersonal'] ? ' selected' : '' ?>>
                                                        <?= $h(trim($persona['nombres'] . ' ' . $persona['apellidos'])) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select></label>
                                            <label>Alojamiento<select name="idAlojamiento">
                                                <?php if ($turno['idAlojamiento'] !== null
                                                    && !in_array((string) $turno['idAlojamiento'], array_map('strval', array_column($alojamientos, 'idAlojamiento')), true)): ?>
                                                    <option value="<?= $h($turno['idAlojamiento']) ?>" selected>Alojamiento no disponible — selecciona otra opción si es necesario</option>
                                                <?php endif; ?>
                                                <option value="">General / sin alojamiento</option>
                                                <?php foreach ($alojamientos as $alojamiento): ?>
                                                    <option value="<?= $h($alojamiento['idAlojamiento']) ?>"<?= (string) $alojamiento['idAlojamiento'] === (string) ($turno['idAlojamiento'] ?? '') ? ' selected' : '' ?>>
                                                        <?= $h($alojamiento['nombreAlojamiento']) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select></label>
                                            <label>Entrada<input name="inicio" type="datetime-local" required value="<?= $h(substr($entrada, 0, 16)) ?>"></label>
                                            <label>Salida<input name="fin" type="datetime-local" required value="<?= $h(substr($salida, 0, 16)) ?>"></label>
                                            <label>Descripción<textarea name="descripcion" maxlength="255"><?= $h($turno['descripcion'] ?? '') ?></textarea></label>
                                            <button type="submit">Guardar turno</button>
                                        </form>
                                    </details>
                                    <form method="post" class="acciones-turno">
                                        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                                        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                                        <input type="hidden" name="idTurno" value="<?= $h($turno['idTurno']) ?>">
                                        <input type="hidden" name="accion" value="personal_turno_anular">
                                        <button type="submit" class="anular">Anular</button>
                                    </form>
                                <?php elseif ((int) $turno['eliminado'] === 1): ?>
                                    Eliminado
                                <?php else: ?>
                                    Completado
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="vacio">No hay turnos que coincidan con los filtros seleccionados.</p>
        <?php endif; ?>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
</body>
</html>
