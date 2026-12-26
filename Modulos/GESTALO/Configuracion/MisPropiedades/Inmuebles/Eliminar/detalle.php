<?php
require_once __DIR__ . '/../../../../Nucleo/util/Compartidos/db.php';
require_once __DIR__ . '/../../../util/interacciones.php';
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
$confirmacion = gestaloLeerDecision('inmueble_eliminar', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$parametros = ['empresa' => $idEmpresa] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : []);
$desdeListado = ($_GET['origen'] ?? null) === 'listar';
if ($desdeListado) $parametros['origen'] = 'listar';
$idInmueble = filter_var($_POST['idInmueble'] ?? $_GET['idInmueble'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($error === '' && ($idInmueble === false || (isset($_GET['idInmueble'])
    && filter_var($_GET['idInmueble'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== $idInmueble))) {
    http_response_code(400);
    $error = 'El inmueble indicado no es válido o no corresponde a esta página.';
}
$mensaje = $idInmueble !== false ? ($_SESSION['gestalo_alojamiento_eliminado'][$idEmpresa][$idInmueble] ?? '') : '';
if ($idInmueble !== false) {
    unset($_SESSION['gestalo_alojamiento_eliminado'][$idEmpresa][$idInmueble]);
}
$inmueble = null;
$alojamientos = [];
$seleccionEliminacion = null;
$operacionRealizada = false;
if ($error === '') {
    try {
        $pdo = getGestaloPDO();
        $inmueble = gestaloBuscarInmueble($pdo, $idEmpresa, $idInmueble);
        if ($inmueble === null || (int) $inmueble['eliminado'] !== 0) {
            throw new DomainException('El inmueble no existe o no está disponible.');
        }
        $alojamientos = gestaloListarEstadosAlojamientos($pdo, $idEmpresa, '', '', $idInmueble);
        if ($metodo === 'POST' && !$confirmacion['cancelada']) {
            $token = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
            if (!hash_equals($csrf, $token)) {
                http_response_code(403);
                $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
            } elseif ((int) $inmueble['eliminado'] !== 0) {
                throw new DomainException('Este inmueble ya fue eliminado.');
            } else {
                if (($_POST['tipo'] ?? null) === 'inmueble' && !isset($_POST['modo']) && (int) $inmueble['esAlojamiento'] === 1) {
                    $_POST['modo'] = 'todos';
                }
                if (($_POST['tipo'] ?? null) === 'inmueble' && !isset($_POST['modo'])) {
                    $preparacion = gestaloPrepararEliminacionInmueble($pdo, $idEmpresa, $idInmueble, 'todos');
                    if ($preparacion['alojamientos']) {
                        $destinos = array_values(array_filter(gestaloListarInmueblesNoEliminados($pdo, $idEmpresa),
                            static fn(array $destino): bool => (int) $destino['idInmueble'] !== $idInmueble
                                && (int) $destino['esAlojamiento'] === 0));
                        $seleccionEliminacion = [
                            'empresa' => $idEmpresa, 'idInmueble' => $idInmueble, 'nombre' => $inmueble['nombreInmueble'],
                            'cantidad' => count($preparacion['alojamientos']), 'destinos' => $destinos,
                        ];
                    } else {
                        $_POST['modo'] = 'solo';
                    }
                }
                if (($_POST['tipo'] ?? null) === 'inmueble' && ($_POST['modo'] ?? null) === 'cancelar') {
                    $confirmacion['cancelada'] = true;
                } elseif ($seleccionEliminacion === null
                    && gestaloConfirmarProcesamiento($confirmacion, $pdo, 'inmueble_eliminar', $idEmpresa, $empresa['nombre_empresa'])) {
                    $datos = $confirmacion['datos'];
                    if ($datos['tipo'] === 'alojamiento') {
                        gestaloEliminarAlojamiento($pdo, $idEmpresa, $idInmueble, (int) $datos['idAlojamiento'], $confirmacion['antes']);
                        $mensaje = 'El alojamiento se eliminó lógicamente. El inmueble y los demás alojamientos se conservaron.';
                    } else {
                        gestaloEliminarInmueble($pdo, $idEmpresa, $idInmueble, $datos['modo'],
                            isset($datos['idDestino']) ? (int) $datos['idDestino'] : null, $confirmacion['antes']);
                        $mensaje = $datos['modo'] === 'trasladar'
                            ? 'Los alojamientos se trasladaron a ' . $confirmacion['antes']['destino']['nombreInmueble'] . ' y el inmueble de origen se eliminó lógicamente.'
                            : 'El inmueble y sus alojamientos no eliminados se eliminaron lógicamente.';
                    }
                    $operacionRealizada = true;
                    if ($datos['tipo'] === 'alojamiento') {
                        $_SESSION['gestalo_alojamiento_eliminado'][$idEmpresa][$idInmueble] = $mensaje;
                        $ruta = 'detalle.php?' . http_build_query($parametros + ['idInmueble' => $idInmueble]);
                    } else {
                        $_SESSION['gestalo_inmueble_eliminado'][$idEmpresa] = $mensaje;
                        $ruta = '../Listar/listar.php?' . http_build_query($parametros);
                    }
                    header('Location: ' . $ruta, true, 303);
                    exit;
                }
            }
        }
    } catch (DomainException $e) {
        http_response_code($metodo === 'GET' ? 404 : 409);
        $error = $e->getMessage();
    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        $error = $e->getMessage();
    } catch (PDOException | RuntimeException $e) {
        error_log('GESTALO: no se pudo procesar la eliminación: ' . $e->getMessage());
        http_response_code(503);
        $error = $operacionRealizada
            ? 'La eliminación se realizó, pero no se pudieron cargar los datos. Actualiza la página.'
            : 'No se pudo procesar la eliminación. Inténtalo más tarde.';
    }
}
if ($error !== '') {
    $confirmacion['pendiente'] = null;
    $seleccionEliminacion = null;
}
$mostrarAcciones = $error === '' && $inmueble !== null && (int) $inmueble['eliminado'] === 0;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Eliminar inmueble | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1150px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; }
        h1 { margin-top: 0; }
        .contexto-empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; color: #123f57; font-size: 1.05rem; font-weight: 600; line-height: 1.5; overflow-wrap: anywhere; }
        .contexto-empresa strong { font-size: 1.2em; font-weight: 800; }
        .datos-y-alojamientos { display: grid; grid-template-columns: minmax(0, .8fr) minmax(0, 1.2fr); gap: 28px; }
        dt { margin-top: 15px; font-weight: 700; }
        dd { margin: 6px 0 0; overflow-wrap: anywhere; }
        .tabla-contenedor { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; text-align: left; }
        th, td { padding: 11px; border-bottom: 1px solid #dce4e8; vertical-align: top; }
        th { background: #f5f8fa; }
        button { padding: 11px 16px; border: 0; border-radius: 7px; background: #b52b2b; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        button:hover { filter: brightness(.9); }
        button:focus-visible, a:focus-visible { outline: 3px solid #123f57; outline-offset: 3px; }
        a { color: #236d8e; }
        .eliminar-inmueble { margin-top: 25px; padding-top: 20px; border-top: 1px solid #dce4e8; }
        .error { padding: 12px; border-radius: 7px; background: #fff0ef; color: #8c241d; }
        @media (max-width: 800px) { .datos-y-alojamientos { grid-template-columns: minmax(0, 1fr); } }
        @media (max-width: 560px) { body { padding: 12px; } main { padding: 20px; } }
    </style>
    <link rel="stylesheet" href="../../../../Nucleo/tablas.css">
    <script src="../../../../Nucleo/tablas.js" defer></script>
    <link rel="stylesheet" href="../../../../Nucleo/accesos.css">
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null || $seleccionEliminacion !== null ? ' inert' : '' ?>>
    <h1>Eliminar inmueble</h1>
    <p class="contexto-empresa">Eliminando inmueble de empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <p><a class="gestalo-volver" href="<?= $h('../Listar/listar.php?' . http_build_query($parametros)) ?>">Volver a los inmuebles</a></p>
    <?php if ($error !== ''): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($inmueble !== null): ?>
        <div class="datos-y-alojamientos">
            <section aria-labelledby="titulo-datos">
                <h2 id="titulo-datos">Datos del inmueble</h2>
                <dl>
                    <dt>ID</dt><dd><?= $h($inmueble['idInmueble']) ?></dd>
                    <dt>Nombre</dt><dd><?= $h($inmueble['nombreInmueble']) ?></dd>
                    <dt>Dirección</dt><dd><?= $h($inmueble['direccionInmueble']) ?></dd>
                    <dt>Zona horaria</dt><dd><?= $h($inmueble['zonaHoraria']) ?></dd>
                    <dt>Habilitado</dt><dd><?= (int) $inmueble['habilitado'] === 1 ? 'Sí' : 'No' ?></dd>
                    <dt>Estado</dt><dd><?= (int) $inmueble['eliminado'] !== 0 ? 'Eliminado' : 'No eliminado' ?></dd>
                </dl>
            </section>
            <section aria-labelledby="titulo-alojamientos">
                <h2 id="titulo-alojamientos">Alojamientos asignados</h2>
                <div class="tabla-contenedor">
                    <table>
                        <thead><tr><th>Nombre</th><th>Disponible</th><th>Habilitado</th><th>Estado</th><th>Eliminar</th></tr></thead>
                        <tbody>
                        <?php foreach ($alojamientos as $alojamiento): ?>
                            <tr>
                                <td><?= $h($alojamiento['nombreAlojamiento']) ?></td>
                                <td><?= (int) $alojamiento['disponible'] === 1 ? 'Sí' : 'No' ?></td>
                                <td><?= (int) $alojamiento['habilitado'] === 1 ? 'Sí' : 'No' ?></td>
                                <td><?= (int) $alojamiento['eliminado'] !== 0 ? 'Eliminado' : 'No eliminado' ?></td>
                                <td><?php if ((int) $inmueble['esAlojamiento'] === 1): ?>Se elimina con el inmueble
                                <?php elseif ($mostrarAcciones && (int) $alojamiento['eliminado'] === 0): ?>
                                    <form method="post">
                                        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                                        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                                        <input type="hidden" name="tipo" value="alojamiento">
                                        <input type="hidden" name="idInmueble" value="<?= $h($idInmueble) ?>">
                                        <input type="hidden" name="idAlojamiento" value="<?= $h($alojamiento['idAlojamiento']) ?>">
                                        <button type="submit" aria-label="<?= $h('Eliminar ' . $alojamiento['nombreAlojamiento']) ?>">Eliminar</button>
                                    </form>
                                <?php else: ?><?= (int) $alojamiento['eliminado'] !== 0 ? 'Ya eliminado' : 'No disponible' ?><?php endif; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$alojamientos): ?><tr><td colspan="5">No hay alojamientos asignados a este inmueble.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
        <?php if ($mostrarAcciones): ?>
            <form method="post" class="eliminar-inmueble">
                <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                <input type="hidden" name="tipo" value="inmueble">
                <input type="hidden" name="idInmueble" value="<?= $h($idInmueble) ?>">
                <?php if ((int) $inmueble['esAlojamiento'] === 1): ?>
                    <input type="hidden" name="modo" value="todos">
                    <p>El inmueble completo y su alojamiento se eliminarán juntos como una sola unidad.</p>
                <?php endif; ?>
                <p>La eliminación es lógica. Los registros históricos ya eliminados se conservan y no se trasladan.</p>
                <button type="submit">Eliminar inmueble</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : '', $seleccionEliminacion); ?>
<?php gestaloNotificarCambioMenu($idEmpresa, $mensaje !== ''); ?>
</body>
</html>
