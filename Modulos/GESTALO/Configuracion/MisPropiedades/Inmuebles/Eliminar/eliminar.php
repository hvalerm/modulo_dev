<?php
require_once __DIR__ . '/../../../../Nucleo/util/db.php';
require_once __DIR__ . '/../../../util/interacciones.php';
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
$parametros = ['empresa' => $idEmpresa] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : []);
$mensaje = $_SESSION['gestalo_inmueble_eliminado'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_inmueble_eliminado'][$idEmpresa]);
$error = '';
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
$inmuebles = [];
if ($error === '') {
    try {
        $inmuebles = gestaloListarInmuebles(getGestaloPDO(), $idEmpresa, $filtros['filtroNombre'], $filtros['filtroDireccion'], $filtros['filtroZonaHoraria']);
    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        $error = $e->getMessage();
    } catch (PDOException | RuntimeException $e) {
        error_log('GESTALO: no se pudieron cargar los inmuebles para eliminar: ' . $e->getMessage());
        http_response_code(503);
        $error = 'No se pudieron cargar los inmuebles. Inténtalo más tarde.';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Eliminar inmuebles | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1050px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; }
        h1 { margin-top: 0; }
        .contexto-empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; color: #123f57; font-size: 1.05rem; font-weight: 600; line-height: 1.5; overflow-wrap: anywhere; }
        .contexto-empresa strong { font-size: 1.2em; font-weight: 800; }
        .filtros { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; align-items: end; }
        label { font-weight: 600; }
        input { width: 100%; margin-top: 7px; padding: 11px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        button { padding: 11px 16px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; cursor: pointer; }
        a { color: #236d8e; }
        .tabla-contenedor { margin-top: 20px; overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; text-align: left; }
        th, td { padding: 11px; border-bottom: 1px solid #dce4e8; vertical-align: top; }
        th { background: #f5f8fa; }
        .error { padding: 12px; border-radius: 7px; background: #fff0ef; color: #8c241d; }
        @media (max-width: 560px) { body { padding: 12px; } main { padding: 20px; } }
    </style>
    <link rel="stylesheet" href="../../../../Nucleo/tablas.css">
    <script src="../../../../Nucleo/tablas.js" defer></script>
</head>
<body>
<main>
    <h1>Eliminar inmuebles</h1>
    <p class="contexto-empresa">Eliminando inmuebles de empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <p>Selecciona un inmueble para consultar sus datos y decidir cómo eliminarlo.</p>
    <form method="get" class="filtros">
        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
        <?php if (isset($parametros['embed'])): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
        <label for="filtroNombre">Nombre<input id="filtroNombre" name="filtroNombre" type="search" maxlength="100" value="<?= $h($filtros['filtroNombre']) ?>"></label>
        <label for="filtroDireccion">Dirección<input id="filtroDireccion" name="filtroDireccion" type="search" maxlength="255" value="<?= $h($filtros['filtroDireccion']) ?>"></label>
        <label for="filtroZonaHoraria">Zona horaria<input id="filtroZonaHoraria" name="filtroZonaHoraria" type="search" maxlength="64" value="<?= $h($filtros['filtroZonaHoraria']) ?>"></label>
        <button type="submit">Actualizar inmuebles</button>
    </form>
    <?php if ($error !== ''): ?><p class="error" role="alert"><?= $h($error) ?></p><?php else: ?>
        <div class="tabla-contenedor">
            <table>
                <thead><tr><th>Nombre</th><th>Dirección</th><th>Zona horaria</th><th>Estado</th><th>Seleccionar</th></tr></thead>
                <tbody>
                <?php foreach ($inmuebles as $inmueble): ?>
                    <tr>
                        <td><?= $h($inmueble['nombreInmueble']) ?></td>
                        <td><?= $h($inmueble['direccionInmueble']) ?></td>
                        <td><?= $h($inmueble['zonaHoraria']) ?></td>
                        <td><?= (int) $inmueble['eliminado'] !== 0 ? 'Eliminado' : ((int) $inmueble['habilitado'] === 1 ? 'Habilitado' : 'Deshabilitado') ?></td>
                        <td><?php if ((int) $inmueble['eliminado'] === 0): ?>
                            <a href="<?= $h('detalle.php?' . http_build_query($parametros + ['idInmueble' => $inmueble['idInmueble']])) ?>" aria-label="<?= $h('Seleccionar ' . $inmueble['nombreInmueble']) ?>">Seleccionar</a>
                        <?php else: ?>Ya eliminado<?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$inmuebles): ?><tr><td colspan="5">No hay inmuebles que mostrar para esta empresa y estos filtros.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones(null, $error === '' ? $mensaje : ''); ?>
<?php gestaloMostrarFiltroResultadosCargados(); ?>
</body>
</html>
