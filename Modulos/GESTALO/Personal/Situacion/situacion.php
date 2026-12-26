<?php
require_once __DIR__ . '/../../Nucleo/util/Compartidos/db.php';
require_once __DIR__ . '/../../Nucleo/util/Compartidos/consultas.php';
require_once __DIR__ . '/../../Configuracion/util/tarea_personal.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
$idEmpresa = (int) $empresa['id_empresa'];
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit('Método no permitido.');
}
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
if (!is_string($_SESSION['csrf'] ?? null)) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf'];
$buscar = $_GET['buscar'] ?? '';
$estado = $_GET['estado'] ?? '';
$error = '';
if (!is_string($buscar) || mb_strlen(trim($buscar), 'UTF-8') > 100
    || !is_string($estado) || !in_array($estado, ['', 'ausente', 'en_turno', 'ocupado', 'sin_asignar', 'inhabilitado'], true)) {
    http_response_code(400);
    $error = 'Los filtros de situación del personal no son válidos.';
    $buscar = '';
    $estado = '';
}
$buscar = trim($buscar);
$parametros = ['empresa' => $idEmpresa, 'buscar' => $buscar, 'estado' => $estado];
if (($_GET['embed'] ?? null) === '1') {
    $parametros['embed'] = '1';
}
$situacion = [];
$reservas = [];
$alojamientos = [];
$inmuebles = [];
$conteos = ['ausente' => 0, 'en_turno' => 0, 'ocupado' => 0, 'sin_asignar' => 0, 'inhabilitado' => 0];
if ($error === '') {
    try {
        $pdo = getGestaloPDO();
        $situacion = gestaloListarSituacionPersonal($pdo, $idEmpresa, $buscar, $estado);
        $todo = gestaloListarSituacionPersonal($pdo, $idEmpresa);
        foreach ($todo as $persona) {
            $conteos[$persona['situacion']]++;
        }
        if ($situacion) {
            $reservas = gestaloListarReservas($pdo, $idEmpresa);
            $alojamientos = gestaloListarAlojamientos($pdo, $idEmpresa);
            $inmuebles = gestaloListarInmueblesNoEliminados($pdo, $idEmpresa, true);
        }
    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        $error = $e->getMessage();
    } catch (PDOException | RuntimeException $e) {
        error_log('GESTALO: no se pudo consultar la situación del personal: ' . $e->getMessage());
        http_response_code(503);
        $error = 'No se pudo cargar la situación del personal. Inténtalo más tarde.';
    }
}
$estadoLabels = [
    'ausente' => 'Ausente',
    'en_turno' => 'En turno',
    'ocupado' => 'Ocupado',
    'sin_asignar' => 'Sin asignar',
    'inhabilitado' => 'Inhabilitado',
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Situación actual del personal | GESTALO</title>
    <link rel="icon" type="image/png" href="../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #edf2f5; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1180px; margin: auto; padding: 28px; background: #fff; border: 1px solid #dfe7ec; border-radius: 14px; box-shadow: 0 8px 24px rgba(30,65,82,.08); }
        .migas { margin: 0 0 8px; color: #587080; }
        h1 { margin: 0; }
        .empresa { margin: 12px 0 20px; color: #587080; }
        .empresa strong { color: #1b2a35; }
        .resumen { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 12px; margin: 20px 0; }
        .dato { padding: 16px; border: 1px solid #dfe7ec; border-radius: 10px; background: #f8fafb; }
        .dato span { color: #587080; }
        .dato strong { display: block; margin-top: 4px; font-size: 1.65rem; }
        .filtros { display: grid; grid-template-columns: minmax(240px, 2fr) minmax(180px, 1fr) auto; gap: 12px; align-items: end; margin: 0 0 18px; padding: 16px; border: 1px solid #dfe7ec; border-radius: 10px; background: #fbfcfd; }
        label { display: block; color: #405663; font-weight: 650; }
        input, select { width: 100%; margin-top: 7px; padding: 11px 12px; border: 1px solid #aebdc6; border-radius: 7px; background: #fff; font: inherit; }
        input[type="search"] { border-style: dotted; }
        input:focus, select:focus, button:focus-visible { outline: 3px solid #77b8d5; outline-offset: 2px; }
        button { min-height: 42px; padding: 10px 14px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 650; cursor: pointer; }
        .tabla-contenedor { overflow-x: auto; border: 1px solid #dfe7ec; border-radius: 10px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 13px 14px; border-bottom: 1px solid #dfe7ec; text-align: left; overflow-wrap: anywhere; }
        th { background: #f1f5f7; color: #405663; }
        tbody tr:hover { background: #f7fafb; }
        tbody tr.acceso-personal { cursor: pointer; }
        tbody tr.acceso-personal:focus-visible { outline: 3px solid #77b8d5; outline-offset: -3px; }
        tbody tr:last-child td { border-bottom: 0; }
        .estado { display: inline-flex; align-items: center; min-height: 28px; padding: 4px 9px; border-radius: 999px; font-size: .88rem; font-weight: 700; }
        .estado-ausente { background: #fde2df; color: #9a2d25; }
        .estado-en-turno { background: #dcecf7; color: #23566e; }
        .estado-ocupado { background: #fdeed2; color: #7a5616; }
        .estado-sin-asignar { background: #dff1e5; color: #1f6635; }
        .estado-inhabilitado { background: #fde2df; color: #9a2d25; }
        .tareas { color: #405663; }
        .error { padding: 12px; border-radius: 7px; background: #fff0ef; color: #8c241d; }
        .vacio { padding: 14px; border-radius: 8px; background: #f3f6f8; }
        @media (max-width: 760px) {
            body { padding: 12px; }
            main { padding: 18px; }
            .resumen { grid-template-columns: 1fr; }
            .filtros { grid-template-columns: 1fr; }
            th, td { padding: 11px 10px; }
        }
    </style>
    <link rel="stylesheet" href="../../Nucleo/tablas.css">
    <script src="../../Nucleo/tablas.js" defer></script>
</head>
<body>
<main>
    <p class="migas">GESTALO › Mi personal</p>
    <h1>Situación actual del personal</h1>
    <p class="empresa">Personal activo de <strong><?= $h($empresa['nombre_empresa']) ?></strong>, según su habilitación y tareas pendientes o en proceso.</p>
    <?php if ($error !== ''): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($error === ''): ?>
        <section class="resumen" aria-label="Resumen del personal">
            <?php foreach ($estadoLabels as $clave => $etiqueta): ?>
                <article class="dato"><span><?= $h($etiqueta) ?></span><strong><?= $h((string) $conteos[$clave]) ?></strong></article>
            <?php endforeach; ?>
        </section>
        <form method="get" class="filtros">
            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
            <?php if (isset($parametros['embed'])): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
            <label>Nombre o documento<input name="buscar" type="search" maxlength="100" value="<?= $h($buscar) ?>"></label>
            <label>Situación<select name="estado">
                <option value="">Todas</option>
                <?php foreach ($estadoLabels as $clave => $etiqueta): ?>
                    <option value="<?= $h($clave) ?>"<?= $estado === $clave ? ' selected' : '' ?>><?= $h($etiqueta) ?></option>
                <?php endforeach; ?>
            </select></label>
            <button type="submit">Aplicar filtros</button>
        </form>
        <?php if ($situacion): ?>
            <p>Selecciona una persona para crear y asignarle una tarea.</p>
            <div class="tabla-contenedor">
                <table>
                    <thead><tr><th>Personal</th><th>Documento</th><th>Situación</th><th>Tareas activas</th></tr></thead>
                    <tbody>
                    <?php foreach ($situacion as $persona): ?>
                        <?php $situacionPersona = (string) $persona['situacion']; ?>
                        <tr class="acceso-personal abrir-tarea-personal" tabindex="0" role="button"
                            data-id="<?= $h($persona['idPersonal']) ?>"
                            data-nombre="<?= $h(trim($persona['nombres'] . ' ' . $persona['apellidos'])) ?>"
                            aria-label="Asignar tarea a <?= $h(trim($persona['nombres'] . ' ' . $persona['apellidos'])) ?>">
                            <td><?= $h(trim($persona['nombres'] . ' ' . $persona['apellidos'])) ?></td>
                            <td><?= $h($persona['tipoDocumento'] . ' ' . $persona['numeroDocumento']) ?></td>
                            <td><span class="estado estado-<?= $h(str_replace('_', '-', $situacionPersona)) ?>"><?= $h($estadoLabels[$situacionPersona]) ?></span>
                                <?php if ((int) $persona['faltaVigente'] === 1): ?><span>Falta registrada hoy</span><?php endif; ?>
                            </td>
                            <td class="tareas"><?= $h((string) $persona['tareasActivas']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php gestaloMostrarCrearTareaPersonal(
                $idEmpresa,
                $csrf,
                $reservas,
                $alojamientos,
                $inmuebles,
                '../Tareas/tareas.php?' . http_build_query(['empresa' => $idEmpresa, 'crear' => '1']
                    + (isset($parametros['embed']) ? ['embed' => '1'] : []))
            ); ?>
        <?php else: ?>
            <p class="vacio">No hay personal que coincida con los filtros seleccionados.</p>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
