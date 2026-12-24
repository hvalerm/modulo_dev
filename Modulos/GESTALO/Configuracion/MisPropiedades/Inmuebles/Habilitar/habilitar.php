<?php
require_once __DIR__ . '/../../../../Nucleo/util/db.php';
require_once __DIR__ . '/../../../../Nucleo/util/consultas.php';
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
$confirmacion = gestaloLeerDecision('inmueble_habilitar', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_estado_inmueble'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_estado_inmueble'][$idEmpresa]);
$filtros = [];
foreach (['filtroNombre' => 100, 'filtroDireccion' => 255, 'filtroZonaHoraria' => 64] as $campo => $limite) {
    $valor = $_GET[$campo] ?? '';
    if (!is_string($valor) || mb_strlen(trim($valor), 'UTF-8') > $limite) {
        http_response_code(400);
        $error = 'Los filtros de inmuebles no son válidos.';
        $valor = '';
    }
    $filtros[$campo] = trim($valor);
}
$desdeListado = ($_GET['origen'] ?? null) === 'listar';
$parametrosListado = ['empresa' => $idEmpresa] + $filtros;
if (($_GET['embed'] ?? null) === '1') $parametrosListado['embed'] = '1';
if ($desdeListado) {
    $estadoListado = $_GET['estado'] ?? '';
    if (!is_string($estadoListado) || !in_array($estadoListado, ['', 'habilitado', 'deshabilitado', 'eliminado'], true)) {
        http_response_code(400);
        $error = 'El estado seleccionado no es válido.';
    } else {
        $parametrosListado['estado'] = $estadoListado;
    }
}
if ($desdeListado && $confirmacion['cancelada'] && $error === '') {
    header('Location: ../Listar/listar.php?' . http_build_query($parametrosListado), true, 303);
    exit;
}

if ($metodo === 'POST' && !$confirmacion['cancelada'] && $error === '') {
    $token = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
    $idInmueble = filter_var($_POST['idInmueble'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $estado = $_POST['habilitado'] ?? null;
    if (!hash_equals($csrf, $token)) {
        http_response_code(403);
        $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
    } elseif ($idInmueble === false || !in_array($estado, ['0', '1'], true)) {
        http_response_code(400);
        $error = 'El inmueble o la acción indicada no son válidos.';
    } elseif ($error === '') {
        try {
            if (gestaloConfirmarProcesamiento($confirmacion, getGestaloPDO(), 'inmueble_habilitar', $idEmpresa, $empresa['nombre_empresa'])) {
                if (!$confirmacion['sinCambios']) {
                    gestaloCambiarHabilitadoInmueble(getGestaloPDO(), $idEmpresa, $idInmueble, $estado === '1');
                }
                $mensaje = $estado === '1' ? 'El inmueble se habilitó correctamente.' : 'El inmueble se deshabilitó correctamente.';
                if ($confirmacion['sinCambios']) {
                    $mensaje = 'No hay cambios que guardar.';
                }
                $_SESSION['gestalo_estado_inmueble'][$idEmpresa] = $mensaje;
                $ruta = $desdeListado ? '../Listar/listar.php' : 'habilitar.php';
                header('Location: ' . $ruta . '?' . http_build_query($parametrosListado), true, 303);
                exit;
            }
        } catch (DomainException $e) {
            http_response_code(404);
            $error = $e->getMessage();
        } catch (InvalidArgumentException $e) {
            http_response_code(400);
            $error = $e->getMessage();
        } catch (PDOException | RuntimeException $e) {
            error_log('GESTALO: no se pudo cambiar el estado del inmueble: ' . $e->getMessage());
            http_response_code(503);
            $error = 'No se pudo cambiar el estado del inmueble. Inténtalo más tarde.';
        }
    }
}

$inmuebles = [];
$errorTabla = '';
if ($error === '') {
    try {
        $inmuebles = gestaloListarInmuebles(
            getGestaloPDO(), $idEmpresa, $filtros['filtroNombre'], $filtros['filtroDireccion'], $filtros['filtroZonaHoraria']
        );
    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        $errorTabla = $e->getMessage();
    } catch (PDOException | RuntimeException $e) {
        error_log('GESTALO: no se pudo cargar la tabla de estados de inmuebles: ' . $e->getMessage());
        http_response_code(503);
        $errorTabla = 'No se pudieron cargar los inmuebles. Inténtalo más tarde.';
    }
}
if ($error !== '' || $errorTabla !== '') {
    $confirmacion['pendiente'] = null;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Habilitar/Deshabilitar inmuebles | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1000px; margin: 0 auto; padding: 28px; background: #fff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        h1 { margin: 0 0 8px; }
        p { color: #526977; }
        .contexto-empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; color: #123f57; font-size: 1.05rem; font-weight: 600; line-height: 1.5; overflow-wrap: anywhere; }
        .contexto-empresa strong { font-size: 1.2em; font-weight: 800; }
        label { font-weight: 600; }
        input { width: 100%; margin-top: 7px; padding: 11px 12px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        button { padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        button:hover { filter: brightness(.9); }
        .habilitar { background: #24743b; }
        .deshabilitar { background: #b52b2b; }
        .filtros { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; align-items: end; margin-top: 24px; }
        .tabla-contenedor { margin-top: 18px; overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; text-align: left; }
        th, td { padding: 11px 12px; border-bottom: 1px solid #dce4e8; vertical-align: top; }
        th { background: #f5f8fa; }
        td form { margin-top: 8px; }
        .aviso { padding: 12px; border-radius: 7px; }
        .error { background: #fff0ef; color: #8c241d; }
        .exito { background: #eaf6ed; color: #245c31; }
        @media (max-width: 560px) { body { padding: 12px; } main { padding: 20px; } }
    </style>
    <link rel="stylesheet" href="../../../../Nucleo/tablas.css">
    <script src="../../../../Nucleo/tablas.js" defer></script>
    <link rel="stylesheet" href="../../../../Nucleo/accesos.css">
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <h1>Habilitar/Deshabilitar inmuebles</h1>
    <p class="contexto-empresa">Realizando cambios a empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php if ($desdeListado): ?><p><a class="gestalo-volver" href="<?= $h('../Listar/listar.php?' . http_build_query($parametrosListado)) ?>">Volver a los inmuebles</a></p><?php endif; ?>
    <?php if ($error !== ''): ?>
        <p class="aviso error" role="alert"><?= $h($error) ?></p>
    <?php endif; ?>
    <form method="get" class="filtros">
        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
        <?php if (($_GET['embed'] ?? null) === '1'): ?>
            <input type="hidden" name="embed" value="1">
        <?php endif; ?>
        <label for="filtroNombre">Nombre
            <input id="filtroNombre" name="filtroNombre" type="search" maxlength="100" value="<?= $h($filtros['filtroNombre']) ?>">
        </label>
        <label for="filtroDireccion">Dirección
            <input id="filtroDireccion" name="filtroDireccion" type="search" maxlength="255" value="<?= $h($filtros['filtroDireccion']) ?>">
        </label>
        <label for="filtroZonaHoraria">Zona horaria
            <input id="filtroZonaHoraria" name="filtroZonaHoraria" type="search" maxlength="64" value="<?= $h($filtros['filtroZonaHoraria']) ?>">
        </label>
        <button type="submit">Actualizar inmuebles</button>
    </form>
    <?php if ($errorTabla !== ''): ?>
        <p class="aviso error" role="alert"><?= $h($errorTabla) ?></p>
    <?php elseif ($error === ''): ?>
        <div class="tabla-contenedor">
            <table>
                <thead>
                    <tr><th>Nombre</th><th>Dirección</th><th>Zona horaria</th><th>Habilitado/Deshabilitado</th></tr>
                </thead>
                <tbody>
                <?php foreach ($inmuebles as $inmueble): ?>
                    <?php $habilitado = (int) $inmueble['habilitado'] === 1; ?>
                    <tr>
                        <td><?= $h($inmueble['nombreInmueble']) ?></td>
                        <td><?= $h($inmueble['direccionInmueble']) ?></td>
                        <td><?= $h($inmueble['zonaHoraria']) ?></td>
                        <td>
                            <?php if ((int) $inmueble['eliminado'] !== 0): ?>
                                Eliminado
                            <?php else: ?>
                                <?= $habilitado ? 'Habilitado' : 'Deshabilitado' ?>
                                <form method="post">
                                    <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                                    <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                                    <input type="hidden" name="idInmueble" value="<?= $h($inmueble['idInmueble']) ?>">
                                    <input type="hidden" name="habilitado" value="<?= $habilitado ? '0' : '1' ?>">
                                    <button type="submit" class="<?= $habilitado ? 'deshabilitar' : 'habilitar' ?>"
                                            aria-label="<?= $h(($habilitado ? 'Deshabilitar ' : 'Habilitar ') . $inmueble['nombreInmueble']) ?>">
                                        <?= $habilitado ? 'Deshabilitar' : 'Habilitar' ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$inmuebles): ?>
                    <tr><td colspan="4">No hay inmuebles que mostrar para esta empresa y estos filtros.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
<?php gestaloNotificarCambioMenu($idEmpresa, $mensaje !== ''); ?>
<?php gestaloMostrarFiltroResultadosCargados(); ?>
</body>
</html>
