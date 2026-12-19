<?php
require_once __DIR__ . '/../../../../Nucleo/util/db.php';
require_once __DIR__ . '/../../../../Nucleo/util/inventario.php';
require_once __DIR__ . '/../../../../Configuracion/util/interacciones.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
$idEmpresa = (int) $empresa['id_empresa'];
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
if (!is_string($_SESSION['csrf'] ?? null)) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf'];
$mensaje = $_SESSION['gestalo_categoria_mensaje'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_categoria_mensaje'][$idEmpresa]);
$buscar = $_GET['buscar'] ?? '';
$estado = $_GET['estado'] ?? '';
$error = '';
if (!is_string($buscar) || mb_strlen(trim($buscar), 'UTF-8') > 100
    || !is_string($estado) || !in_array($estado, ['', 'habilitada', 'inhabilitada'], true)) {
    http_response_code(400);
    $error = 'Los filtros de categorías no son válidos.';
    $buscar = '';
    $estado = '';
}
$buscar = trim($buscar);
$categorias = [];
if ($error === '') {
    try {
        $categorias = gestaloListarCategorias(getGestaloPDO(), $idEmpresa, $buscar, $estado);
    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        $error = $e->getMessage();
    } catch (PDOException | RuntimeException $e) {
        error_log('GESTALO: no se pudieron listar las categorías: ' . $e->getMessage());
        http_response_code(503);
        $error = 'No se pudieron cargar las categorías. Inténtalo más tarde.';
    }
}
$parametros = ['empresa' => $idEmpresa];
if (($_GET['embed'] ?? null) === '1') {
    $parametros['embed'] = '1';
}
$parametrosFiltro = $parametros + ['buscar' => $buscar, 'estado' => $estado];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Categorías de inventario | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1100px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        .empresa { padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; }
        .empresa strong { display: block; margin-top: 2px; font-size: 1.2em; }
        .filtros { display: grid; grid-template-columns: minmax(180px, 2fr) minmax(150px, 1fr) auto; gap: 12px; align-items: end; margin: 20px 0; }
        label { display: block; font-weight: 600; }
        input, select { width: 100%; margin-top: 7px; padding: 10px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        input[type="search"] { border-style: dotted; }
        button, .boton { display: inline-block; padding: 10px 14px; border: 0; border-radius: 6px; background: #236d8e; color: #fff; font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; }
        .deshabilitar { background: #b52b2b; } .habilitar { background: #24743b; }
        .tabla-contenedor { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px; border-bottom: 1px solid #d8e0e5; text-align: left; }
        th { background: #f3f6f8; }
        td form { display: inline; }
        .error { padding: 12px; border-radius: 7px; background: #fff0ef; color: #8c241d; }
        .nota { color: #425563; }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 20px; } .filtros { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<main>
    <p>GESTALO › Configuración › Inventario</p>
    <h1>Categorías de artículos</h1>
    <p class="empresa">Organiza los artículos de <strong><?= $h($empresa['nombre_empresa']) ?></strong> por su uso.</p>
    <p class="nota">Consumibles se agotan con el uso, como detergente. Duraderos son equipos o bienes que se conservan, como una aspiradora.</p>
    <?php if ($mensaje !== ''): ?><p role="status"><?= $h($mensaje) ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <p><a class="boton" href="<?= $h('../Crear/crear.php?' . http_build_query($parametros)) ?>">Crear categoría</a></p>
    <form method="get" class="filtros">
        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
        <?php if (isset($parametros['embed'])): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
        <label>Nombre<input name="buscar" type="search" maxlength="100" value="<?= $h($buscar) ?>"></label>
        <label>Estado<select name="estado">
            <?php foreach (['' => 'Todas', 'habilitada' => 'Habilitadas', 'inhabilitada' => 'Inhabilitadas'] as $valor => $etiqueta): ?>
                <option value="<?= $h($valor) ?>"<?= $estado === $valor ? ' selected' : '' ?>><?= $h($etiqueta) ?></option>
            <?php endforeach; ?>
        </select></label>
        <button type="submit">Actualizar categorías</button>
    </form>
    <?php if ($error === ''): ?>
        <div class="tabla-contenedor">
            <table>
                <thead><tr><th>Categoría</th><th>Tipo de artículo</th><th>Artículos asociados</th><th>Estado</th><th>Acciones</th></tr></thead>
                <tbody>
                <?php foreach ($categorias as $categoria):
                    $id = (int) $categoria['idCategoria'];
                    $habilitada = (int) $categoria['habilitado'] === 1;
                    $accionParametros = $parametrosFiltro + ['idCategoria' => $id];
                ?>
                    <tr>
                        <td><?= $h($categoria['nombreCategoria']) ?></td>
                        <td><?= $h(gestaloEtiquetaTipoArticulo((string) $categoria['tipoArticulo'])) ?></td>
                        <td><?= $h($categoria['cantidadArticulos']) ?></td>
                        <td><?= $habilitada ? 'Habilitada' : 'Inhabilitada' ?></td>
                        <td>
                            <a class="boton" href="<?= $h('../Actualizar/actualizar.php?' . http_build_query($accionParametros)) ?>">Editar</a>
                            <form method="post" action="<?= $h('../Habilitar/habilitar.php?' . http_build_query($parametrosFiltro)) ?>">
                                <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                                <input type="hidden" name="idCategoria" value="<?= $h($id) ?>">
                                <input type="hidden" name="habilitado" value="<?= $habilitada ? '0' : '1' ?>">
                                <button type="submit" class="<?= $habilitada ? 'deshabilitar' : 'habilitar' ?>">
                                    <?= $habilitada ? 'Inhabilitar' : 'Habilitar' ?>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$categorias): ?><tr><td colspan="5">No hay categorías que coincidan con los filtros.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones(null, $error === '' ? $mensaje : ''); ?>
</body>
</html>
