<?php
require_once __DIR__ . '/../../../../Nucleo/util/db.php';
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
$confirmacion = gestaloLeerDecision('alojamiento_eliminar', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$parametros = ['empresa' => $idEmpresa] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : []);
$desdeListado = ($_GET['origen'] ?? null) === 'listar';
if ($desdeListado) {
    $parametros['origen'] = 'listar';
    foreach (['filtroNombre', 'filtroInmueble', 'estado'] as $campo) {
        if (isset($_GET[$campo])) $parametros[$campo] = $_GET[$campo];
    }
}
$idAlojamiento = filter_var($_POST['idAlojamiento'] ?? $_GET['idAlojamiento'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($error === '' && ($idAlojamiento === false || (isset($_GET['idAlojamiento'])
    && filter_var($_GET['idAlojamiento'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== $idAlojamiento))) {
    http_response_code(400);
    $error = 'El alojamiento indicado no es válido o no corresponde a esta página.';
}
$mensaje = '';
$alojamiento = null;
$inmueble = null;
if ($error === '') {
    try {
        $pdo = getGestaloPDO();
        $alojamiento = gestaloBuscarDatosAlojamiento($pdo, $idEmpresa, $idAlojamiento);
        if ($alojamiento === null) {
            throw new DomainException('El alojamiento no existe, fue eliminado, pertenece a un inmueble eliminado o no pertenece a esta empresa.');
        }
        $inmueble = gestaloBuscarInmueble($pdo, $idEmpresa, (int) $alojamiento['idInmueble']);
        if ($inmueble === null) {
            throw new DomainException('El inmueble asignado no existe, fue eliminado o no pertenece a esta empresa.');
        }
        if ($metodo === 'POST' && !$confirmacion['cancelada']) {
            $token = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
            if (!hash_equals($csrf, $token)) {
                http_response_code(403);
                $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
            } elseif (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'alojamiento_eliminar', $idEmpresa, $empresa['nombre_empresa'])) {
                gestaloEliminarAlojamiento($pdo, $idEmpresa, (int) $confirmacion['datos']['idInmueble'], $idAlojamiento, $confirmacion['antes']);
                $mensaje = 'El alojamiento se eliminó lógicamente. El inmueble y los demás alojamientos se conservaron.';
                $_SESSION['gestalo_alojamiento_eliminado_lista'][$idEmpresa] = $mensaje;
                header('Location: ' . ($desdeListado ? '../Listar/listar.php?' : 'eliminar.php?') . http_build_query($parametros), true, 303);
                exit;
            }
        }
    } catch (DomainException $e) {
        http_response_code($metodo === 'GET' ? 404 : 409);
        $error = $e->getMessage();
    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        $error = $e->getMessage();
    } catch (PDOException | RuntimeException $e) {
        error_log('GESTALO: no se pudo procesar la eliminación del alojamiento: ' . $e->getMessage());
        http_response_code(503);
        $error = 'No se pudo procesar la eliminación del alojamiento. Inténtalo más tarde.';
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
    <title>Eliminar alojamiento | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1050px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; }
        h1 { margin-top: 0; }
        .contexto-empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; color: #123f57; font-size: 1.05rem; font-weight: 600; line-height: 1.5; overflow-wrap: anywhere; }
        .contexto-empresa strong { font-size: 1.2em; font-weight: 800; }
        .datos-y-inmueble { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 28px; }
        dt { margin-top: 15px; font-weight: 700; }
        dd { margin: 6px 0 0; overflow-wrap: anywhere; }
        button { padding: 11px 16px; border: 0; border-radius: 7px; background: #b52b2b; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        button:hover { filter: brightness(.9); }
        button:focus-visible, a:focus-visible { outline: 3px solid #123f57; outline-offset: 3px; }
        a { color: #236d8e; }
        .eliminar-alojamiento { margin-top: 25px; padding-top: 20px; border-top: 1px solid #dce4e8; }
        .error { padding: 12px; border-radius: 7px; background: #fff0ef; color: #8c241d; }
        @media (max-width: 800px) { .datos-y-inmueble { grid-template-columns: minmax(0, 1fr); } }
        @media (max-width: 560px) { body { padding: 12px; } main { padding: 20px; } }
    </style>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <h1>Eliminar alojamiento</h1>
    <p class="contexto-empresa">Eliminando alojamiento de empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <p><a href="<?= $h(($desdeListado ? '../Listar/listar.php?' : 'eliminar.php?') . http_build_query($parametros)) ?>">Volver a los alojamientos</a></p>
    <?php if ($error !== ''): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($alojamiento !== null && $inmueble !== null): ?>
        <div class="datos-y-inmueble">
            <section aria-labelledby="titulo-datos">
                <h2 id="titulo-datos">Datos del alojamiento</h2>
                <dl>
                    <dt>Nombre</dt><dd><?= $h($alojamiento['nombreAlojamiento']) ?></dd>
                    <dt>Disponible</dt><dd><?= (int) $alojamiento['disponible'] === 1 ? 'Sí' : 'No' ?></dd>
                    <dt>Habilitado</dt><dd><?= (int) $alojamiento['habilitado'] === 1 ? 'Sí' : 'No' ?></dd>
                </dl>
            </section>
            <section aria-labelledby="titulo-inmueble">
                <h2 id="titulo-inmueble">Inmueble asignado</h2>
                <dl>
                    <dt>Nombre</dt><dd><?= $h($inmueble['nombreInmueble']) ?></dd>
                    <dt>Dirección</dt><dd><?= $h($inmueble['direccionInmueble']) ?></dd>
                    <dt>Zona horaria</dt><dd><?= $h($inmueble['zonaHoraria']) ?></dd>
                    <dt>Habilitado</dt><dd><?= (int) $inmueble['habilitado'] === 1 ? 'Sí' : 'No' ?></dd>
                </dl>
            </section>
        </div>
        <?php if ((int) $inmueble['esAlojamiento'] === 1): ?>
            <p>Este alojamiento representa el inmueble completo y no se elimina por separado.</p>
            <p><a href="<?= $h('../../Inmuebles/Eliminar/detalle.php?' . http_build_query($parametros
                + ['idInmueble' => (int) $inmueble['idInmueble']])) ?>">Gestionar eliminación del inmueble completo</a></p>
        <?php elseif ($error === ''): ?>
            <form method="post" class="eliminar-alojamiento">
                <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                <input type="hidden" name="tipo" value="alojamiento">
                <input type="hidden" name="idInmueble" value="<?= $h($alojamiento['idInmueble']) ?>">
                <input type="hidden" name="idAlojamiento" value="<?= $h($idAlojamiento) ?>">
                <p>La eliminación es lógica. El inmueble, los demás alojamientos y los registros relacionados se conservarán.</p>
                <button type="submit">Eliminar alojamiento</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
</body>
</html>
