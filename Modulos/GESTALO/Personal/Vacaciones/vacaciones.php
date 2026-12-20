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
$accionesValidas = ['personal_vacaciones_crear', 'personal_vacaciones_revisar', 'personal_vacaciones_anular'];
$accion = is_string($_POST['accion'] ?? null) && in_array($_POST['accion'], $accionesValidas, true)
    ? $_POST['accion'] : '';
$confirmacion = gestaloLeerDecision($accion !== '' ? $accion : 'personal_vacaciones_crear', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_personal_vacaciones'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_personal_vacaciones'][$idEmpresa]);

$buscar = $_GET['buscar'] ?? '';
$estado = $_GET['estado'] ?? '';
$desde = $_GET['desde'] ?? '';
$hasta = $_GET['hasta'] ?? '';
if (!is_string($buscar) || mb_strlen(trim($buscar), 'UTF-8') > 100
    || !is_string($estado) || !in_array($estado, ['', 'pendiente', 'aprobada', 'rechazada', 'anulada', 'finalizada', 'eliminada'], true)
    || !is_string($desde) || ($desde !== '' && !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $desde))
    || !is_string($hasta) || ($hasta !== '' && !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $hasta))
    || ($desde !== '' && $hasta !== '' && $hasta < $desde)) {
    http_response_code(400);
    $error = 'Los filtros de vacaciones no son válidos.';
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
                if ($accion === 'personal_vacaciones_crear') {
                    gestaloCrearVacacionPersonal(
                        $pdo,
                        $idEmpresa,
                        (int) $confirmacion['datos']['idPersonal'],
                        $confirmacion['datos']['fechaInicio'],
                        $confirmacion['datos']['fechaFin'],
                        $confirmacion['datos']['motivo']
                    );
                    $_SESSION['gestalo_personal_vacaciones'][$idEmpresa] = 'Las vacaciones quedaron registradas y autorizadas.';
                } elseif ($accion === 'personal_vacaciones_revisar') {
                    gestaloRevisarVacacionPersonal(
                        $pdo,
                        $idEmpresa,
                        (int) $confirmacion['datos']['idVacacion'],
                        $confirmacion['datos']['estado'],
                        $confirmacion['datos']['comentarioRevision'],
                        $confirmacion['antes']
                    );
                    $_SESSION['gestalo_personal_vacaciones'][$idEmpresa] = 'La solicitud anterior de vacaciones fue revisada.';
                } else {
                    gestaloAnularVacacionPersonal(
                        $pdo,
                        $idEmpresa,
                        (int) $confirmacion['datos']['idVacacion'],
                        $confirmacion['antes']
                    );
                    $_SESSION['gestalo_personal_vacaciones'][$idEmpresa] = 'Las vacaciones se anularon.';
                }
                header('Location: vacaciones.php?' . http_build_query($parametros), true, 303);
                exit;
            }
        } catch (InvalidArgumentException $e) {
            http_response_code(400);
            $error = $e->getMessage();
        } catch (DomainException $e) {
            http_response_code(409);
            $error = $e->getMessage();
        } catch (PDOException | RuntimeException $e) {
            error_log('GESTALO: no se pudieron guardar las vacaciones: ' . $e->getMessage());
            http_response_code(503);
            $error = 'No se pudieron actualizar las vacaciones. Inténtalo más tarde.';
        }
    }
}

$vacaciones = [];
$personal = [];
if ($error === '') {
    try {
        $pdo = getGestaloPDO();
        $vacaciones = gestaloListarVacacionesPersonal($pdo, $idEmpresa, $buscar, $estado, $desde, $hasta);
        $personal = gestaloListarPersonal($pdo, $idEmpresa);
    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        $error = $e->getMessage();
    } catch (PDOException | RuntimeException $e) {
        error_log('GESTALO: no se pudieron listar las vacaciones: ' . $e->getMessage());
        http_response_code(503);
        $error = 'No se pudieron cargar las vacaciones. Inténtalo más tarde.';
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
    <title>Vacaciones | GESTALO</title>
    <link rel="icon" type="image/png" href="../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #edf2f5; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1180px; margin: auto; padding: 28px; background: #fff; border: 1px solid #dfe7ec; border-radius: 14px; box-shadow: 0 8px 24px rgba(30,65,82,.08); }
        .migas { margin: 0 0 8px; color: #587080; }
        h1, h2 { margin-top: 0; }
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
        .rechazar, .anular { background: #b52b2b; }
        .aprobar { background: #24743b; }
        .tabla-contenedor { overflow-x: auto; border: 1px solid #dfe7ec; border-radius: 10px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 13px 14px; border-bottom: 1px solid #dfe7ec; text-align: left; overflow-wrap: anywhere; vertical-align: top; }
        th { background: #f1f5f7; color: #405663; }
        tbody tr:hover { background: #f7fafb; }
        tbody tr:last-child td { border-bottom: 0; }
        .estado { display: inline-flex; align-items: center; min-height: 28px; padding: 4px 9px; border-radius: 999px; font-size: .88rem; font-weight: 700; }
        .estado-pendiente { background: #fdeed2; color: #7a5616; }
        .estado-aprobada { background: #dff1e5; color: #1f6635; }
        .estado-rechazada, .estado-anulada { background: #fde2df; color: #9a2d25; }
        .estado-finalizada { background: #dcecf7; color: #23566e; }
        .estado-eliminada { background: #e8ecef; color: #4c5d66; }
        .acciones-vacacion { display: grid; gap: 8px; min-width: 240px; }
        .acciones-revision { display: flex; gap: 8px; flex-wrap: wrap; }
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
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p class="migas">GESTALO › Personal</p>
    <h1>Vacaciones</h1>
    <p class="empresa">Registro de vacaciones y disponibilidad del personal de <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php if ($error !== ''): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($error === ''): ?>
        <fieldset>
            <legend>Registrar vacaciones</legend>
            <p>Registra un periodo ya autorizado. Las vacaciones quedarán vigentes para esas fechas, sin una aprobación posterior.</p>
            <form method="post" class="cuadricula">
                <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                <input type="hidden" name="accion" value="personal_vacaciones_crear">
                <div>
                    <label for="filtroPersonal">Filtrar personal</label>
                    <input id="filtroPersonal" type="search" placeholder="Nombre, apellidos o documento" autocomplete="off" aria-controls="personalVacaciones">
                    <label for="personalVacaciones">Personal</label>
                    <select id="personalVacaciones" name="idPersonal" required>
                        <option value="">Selecciona una persona</option>
                        <?php foreach ($personal as $persona): ?>
                            <option value="<?= $h($persona['idPersonal']) ?>">
                                <?= $h(trim($persona['nombres'] . ' ' . $persona['apellidos'] . ' — ' . $persona['tipoDocumento'] . ' ' . $persona['numeroDocumento'])) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <label>Desde<input name="fechaInicio" type="date" required></label>
                <label>Hasta<input name="fechaFin" type="date" required></label>
                <label style="grid-column: 1 / -1;">Motivo<textarea name="motivo" maxlength="500"></textarea></label>
                <button type="submit">Registrar vacaciones</button>
            </form>
        </fieldset>
        <hr>
        <h2>Vacaciones registradas</h2>
        <form method="get" class="filtros">
            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
            <?php if (isset($parametros['embed'])): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
            <label>Personal o motivo<input name="buscar" type="search" maxlength="100" value="<?= $h($buscar) ?>"></label>
            <label>Estado<select name="estado">
                <?php foreach (['' => 'Todas', 'pendiente' => 'Pendientes anteriores', 'aprobada' => 'Registradas', 'rechazada' => 'Rechazadas', 'anulada' => 'Anuladas', 'finalizada' => 'Finalizadas', 'eliminada' => 'Eliminadas'] as $clave => $etiqueta): ?>
                    <option value="<?= $h($clave) ?>"<?= $estado === $clave ? ' selected' : '' ?>><?= $h($etiqueta) ?></option>
                <?php endforeach; ?>
            </select></label>
            <label>Desde<input name="desde" type="date" value="<?= $h($desde) ?>"></label>
            <label>Hasta<input name="hasta" type="date" value="<?= $h($hasta) ?>"></label>
            <button type="submit">Aplicar filtros</button>
        </form>
        <?php if ($vacaciones): ?>
            <div class="tabla-contenedor">
                <table>
                    <thead><tr><th>Personal</th><th>Periodo</th><th>Motivo</th><th>Estado</th><th>Acciones</th></tr></thead>
                    <tbody>
                    <?php foreach ($vacaciones as $vacacion):
                        $estadoVacacion = (int) $vacacion['eliminado'] === 1 ? 'eliminada' : $vacacion['estado'];
                        $pendiente = $estadoVacacion === 'pendiente';
                        $puedeAnular = in_array($estadoVacacion, ['pendiente', 'aprobada'], true);
                    ?>
                        <tr>
                            <td><?= $h(trim(($vacacion['nombres'] ?? '') . ' ' . ($vacacion['apellidos'] ?? ''))) ?></td>
                            <td><?= $h($vacacion['fechaInicio'] . ' al ' . $vacacion['fechaFin']) ?></td>
                            <td><?= $h($vacacion['motivo'] ?: 'Sin motivo') ?></td>
                            <td><span class="estado estado-<?= $h($estadoVacacion) ?>"><?= $h($estadoVacacion === 'aprobada' ? 'Registrada' : ucfirst($estadoVacacion)) ?></span></td>
                            <td>
                                <?php if ($pendiente): ?>
                                    <p>Solicitud anterior pendiente de revisión.</p>
                                    <form method="post" class="acciones-vacacion">
                                        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                                        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                                        <input type="hidden" name="accion" value="personal_vacaciones_revisar">
                                        <input type="hidden" name="idVacacion" value="<?= $h($vacacion['idVacacion']) ?>">
                                        <label>Comentario<textarea name="comentarioRevision" maxlength="500"></textarea></label>
                                        <div class="acciones-revision">
                                            <button type="submit" name="estado" value="aprobada" class="aprobar">Aprobar</button>
                                            <button type="submit" name="estado" value="rechazada" class="rechazar">Rechazar</button>
                                        </div>
                                    </form>
                                <?php elseif ($puedeAnular): ?>
                                    <form method="post">
                                        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                                        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                                        <input type="hidden" name="accion" value="personal_vacaciones_anular">
                                        <input type="hidden" name="idVacacion" value="<?= $h($vacacion['idVacacion']) ?>">
                                        <button type="submit" class="anular">Anular</button>
                                    </form>
                                <?php else: ?>
                                    <?= $h($vacacion['comentarioRevision'] ?: 'Sin comentario') ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="vacio">No hay vacaciones que coincidan con los filtros.</p>
        <?php endif; ?>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
<script>
(() => {
    const personal = document.getElementById('personalVacaciones');
    const filtro = document.getElementById('filtroPersonal');
    if (!personal || !filtro) return;
    const opciones = Array.from(personal.options, opcion => opcion.cloneNode(true));
    const normalizar = texto => texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
    filtro.addEventListener('input', () => {
        const seleccionado = personal.value;
        const texto = normalizar(filtro.value.trim());
        personal.replaceChildren(...opciones.filter(opcion => opcion.value === ''
            || opcion.value === seleccionado
            || normalizar(opcion.textContent).includes(texto))
            .map(opcion => opcion.cloneNode(true)));
        personal.value = seleccionado;
    });
})();
</script>
</body>
</html>
