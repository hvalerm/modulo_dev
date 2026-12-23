<?php
require_once __DIR__ . '/../../../../Nucleo/util/db.php';
require_once __DIR__ . '/../../../../Nucleo/util/inventario.php';
require_once __DIR__ . '/../../../../Configuracion/util/interacciones.php';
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
$confirmacion = gestaloLeerDecision('categoria_crear_sugeridas', $idEmpresa, $csrf);
$mensaje = $_SESSION['gestalo_categoria_mensaje'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_categoria_mensaje'][$idEmpresa]);
$buscar = $_GET['buscar'] ?? '';
$estado = $_GET['estado'] ?? '';
$error = $confirmacion['error'];
if (!is_string($buscar) || mb_strlen(trim($buscar), 'UTF-8') > 100
    || !is_string($estado) || !in_array($estado, ['', 'habilitada', 'inhabilitada'], true)) {
    http_response_code(400);
    $error = 'Los filtros de categorías no son válidos.';
    $buscar = '';
    $estado = '';
}
$buscar = trim($buscar);
$parametros = ['empresa' => $idEmpresa];
if (($_GET['embed'] ?? null) === '1') {
    $parametros['embed'] = '1';
}
$parametrosFiltro = $parametros + ['buscar' => $buscar, 'estado' => $estado];
$pdo = null;
if ($metodo === 'POST' && !$confirmacion['cancelada'] && $error === ''
    && ($confirmacion['aceptada'] || ($_POST['accion'] ?? null) === 'crear_categorias_sugeridas')) {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
        http_response_code(403);
        $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
    } else {
        try {
            $pdo = getGestaloPDO();
            if (gestaloConfirmarProcesamiento(
                $confirmacion,
                $pdo,
                'categoria_crear_sugeridas',
                $idEmpresa,
                (string) $empresa['nombre_empresa']
            )) {
                $cantidad = gestaloCrearCategoriasSugeridas(
                    $pdo,
                    $idEmpresa,
                    $confirmacion['datos']['categoriasSugeridas']
                );
                $_SESSION['gestalo_categoria_mensaje'][$idEmpresa] = 'Se crearon '
                    . $cantidad . ' categorías sugeridas.';
                header(
                    'Location: listar.php?' . http_build_query($parametrosFiltro),
                    true,
                    303
                );
                exit;
            }
        } catch (InvalidArgumentException $e) {
            http_response_code(422);
            $error = $e->getMessage();
        } catch (DomainException $e) {
            http_response_code(409);
            $error = $e->getMessage();
        } catch (PDOException | RuntimeException $e) {
            error_log('GESTALO: no se pudieron crear las categorías sugeridas: ' . $e->getMessage());
            http_response_code(503);
            $error = 'No se pudieron crear las categorías sugeridas. Inténtalo más tarde.';
        }
    }
}
$categorias = [];
$categoriasSugeridas = [];
if ($error === '' || in_array(http_response_code(), [409, 422], true)) {
    try {
        $pdo = $pdo ?? getGestaloPDO();
        $categorias = gestaloListarCategorias($pdo, $idEmpresa, $buscar, $estado);
        $categoriasSugeridas = gestaloListarCategoriasSugeridas($pdo, $idEmpresa);
    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        $error = $e->getMessage();
    } catch (PDOException | RuntimeException $e) {
        error_log('GESTALO: no se pudieron listar las categorías: ' . $e->getMessage());
        http_response_code(503);
        $error = 'No se pudieron cargar las categorías. Inténtalo más tarde.';
    }
}
$confirmacion['pendiente'] = $error === '' ? $confirmacion['pendiente'] : null;
$seleccionMarcada = $confirmacion['datos']['categoriasSugeridas']
    ?? ($_POST['categoriasSugeridas'] ?? []);
if (!is_array($seleccionMarcada)) {
    $seleccionMarcada = [];
}
$abrirSugerencias = $confirmacion['cancelada']
    || ($metodo === 'POST' && (
        ($_POST['accion'] ?? null) === 'crear_categorias_sugeridas'
        || isset($confirmacion['datos']['categoriasSugeridas'])
    ));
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
        .acciones-cabecera { display: flex; align-items: flex-start; gap: 10px; flex-wrap: wrap; margin: 20px 0; }
        .acciones-cabecera > p { margin: 0; }
        .boton-verde, .sugerencias-panel button { background: #24743b; }
        .accion-principal { display: inline-flex; align-items: center; justify-content: center; gap: 10px; min-height: 52px; padding: 14px 20px; border-radius: 9px; box-shadow: 0 3px 8px rgba(23, 92, 120, .22); font-size: 1.05rem; font-weight: 750; transition: background .15s ease, box-shadow .15s ease, transform .15s ease; }
        .acciones-cabecera > p .accion-principal { background: #175c78; }
        .sugerencias > .accion-principal { box-shadow: 0 3px 8px rgba(36, 116, 59, .22); }
        .acciones-cabecera .accion-principal:hover { transform: translateY(-1px); }
        .acciones-cabecera > p .accion-principal:hover { background: #104a62; box-shadow: 0 5px 12px rgba(23, 92, 120, .3); }
        .sugerencias > .accion-principal:hover { background: #1f6334; box-shadow: 0 5px 12px rgba(36, 116, 59, .3); }
        .accion-principal svg { width: 21px; height: 21px; flex: 0 0 auto; }
        .sugerencias { position: relative; }
        .sugerencias summary { list-style: none; }
        .sugerencias summary::-webkit-details-marker { display: none; }
        .sugerencias-panel { position: absolute; z-index: 20; top: calc(100% + 8px); right: 0; width: min(460px, calc(100vw - 48px)); max-height: min(70vh, 620px); overflow: auto; padding: 20px; border: 1px solid #cbd6dc; border-radius: 10px; background: #fff; box-shadow: 0 8px 28px rgba(0,0,0,.18); }
        .sugerencias-panel h2 { margin: 0 0 8px; font-size: 1.2em; }
        .sugerencias-panel h3 { margin: 18px 0 6px; font-size: 1em; }
        .sugerencias-panel .nota { margin-top: 0; }
        .sugerencias-panel fieldset { min-width: 0; max-width: 100%; overflow-wrap: anywhere; }
        .sugerencias-panel legend { max-width: 100%; }
        .sugerencia { display: flex; gap: 10px; align-items: flex-start; margin: 12px 0; }
        .sugerencia[hidden] { display: none; }
        .sugerencia input { flex: 0 0 auto; width: auto; margin: 4px 0 0; }
        .sugerencia label { min-width: 0; font-weight: 400; overflow-wrap: anywhere; }
        .sugerencia-seleccionar-todas { align-items: center; margin: 12px 0 16px; padding: 11px 12px; border: 1px solid #9bbfce; border-radius: 8px; background: #e8f3fa; color: #174e67; }
        .sugerencia-seleccionar-todas:focus-within { outline: 2px solid #236d8e; outline-offset: 2px; }
        .sugerencia-seleccionar-todas input { width: 18px; height: 18px; margin: 0; accent-color: #175c78; }
        .sugerencia-seleccionar-todas label { font-weight: 700; cursor: pointer; }
        .sugerencia strong { display: block; }
        .sugerencias-panel .botones-sugerencias { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 20px; }
        .sugerencias-panel .botones-sugerencias button { margin: 0; }
        .sugerencias-panel .botones-sugerencias .cerrar-sugerencias { display: inline-flex; align-items: center; gap: 6px; background: transparent; color: #175c78; text-decoration: underline; }
        .sugerencias-panel .botones-sugerencias .cerrar-sugerencias[hidden] { display: none; }
        .cerrar-sugerencias svg { width: 18px; height: 18px; flex: 0 0 auto; }
        .deshabilitar { background: #b52b2b; } .habilitar { background: #24743b; }
        .tabla-contenedor { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px; border-bottom: 1px solid #d8e0e5; text-align: left; }
        th { background: #f3f6f8; }
        td form { display: inline; }
        .error { padding: 12px; border-radius: 7px; background: #fff0ef; color: #8c241d; }
        .nota { color: #425563; }
        @media (max-width: 650px) {
            body { padding: 12px; }
            main { padding: 20px; }
            .filtros { grid-template-columns: 1fr; }
            .acciones-cabecera { align-items: stretch; flex-direction: column; }
            .acciones-cabecera > p, .acciones-cabecera .sugerencias { width: 100%; }
            .acciones-cabecera .accion-principal { width: 100%; }
            .sugerencias-panel { position: fixed; inset: 20% 12px auto; width: auto; max-height: 70vh; }
        }
    </style>
    <link rel="stylesheet" href="../../../../Nucleo/tablas.css">
    <script src="../../../../Nucleo/tablas.js" defer></script>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p>GESTALO › Configuración › Inventario</p>
    <h1>Categorías de artículos</h1>
    <p class="empresa">Organiza los artículos de <strong><?= $h($empresa['nombre_empresa']) ?></strong> por su uso.</p>
    <p class="nota">Consumibles se agotan con el uso, como detergente. Duraderos son equipos o bienes que se conservan, como una aspiradora.</p>
    <?php if ($mensaje !== ''): ?><p role="status"><?= $h($mensaje) ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <div class="acciones-cabecera">
        <p><a class="boton accion-principal" href="<?= $h('../Crear/crear.php?' . http_build_query($parametros)) ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true" focusable="false">
                <path d="M12 5v14M5 12h14"></path>
            </svg>
            <span>Crear categoría</span>
        </a></p>
        <?php if ($categoriasSugeridas): ?>
            <details class="sugerencias"<?= $abrirSugerencias ? ' open' : '' ?>>
                <summary class="boton boton-verde accion-principal">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true" focusable="false">
                        <path d="M12 5v14M5 12h14"></path>
                    </svg>
                    <span>Crear categorías sugeridas</span>
                </summary>
                <div class="sugerencias-panel" role="region" aria-labelledby="titulo-sugerencias">
                    <h2 id="titulo-sugerencias">Elige categorías para tu empresa</h2>
                    <p class="nota">Son recomendaciones opcionales. Se crearán únicamente las que marques; no se agregarán artículos ni existencias.</p>
                    <form method="post" action="<?= $h('listar.php?' . http_build_query($parametrosFiltro)) ?>">
                        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                        <input type="hidden" name="accion" value="crear_categorias_sugeridas">
                        <?php foreach (['consumible' => 'Para artículos consumibles', 'duradero' => 'Para artículos duraderos'] as $tipo => $tituloTipo): ?>
                            <?php
                            $sugerenciasTipo = array_filter(
                                $categoriasSugeridas,
                                static fn(array $categoria): bool => $categoria['tipoArticulo'] === $tipo
                            );
                            if (!$sugerenciasTipo) {
                                continue;
                            }
                            ?>
                            <fieldset class="grupo-sugerencias">
                                <legend><?= $h($tituloTipo) ?></legend>
                                <div class="sugerencia sugerencia-seleccionar-todas" hidden>
                                    <input id="seleccionar-todas-<?= $h($tipo) ?>" type="checkbox">
                                    <label for="seleccionar-todas-<?= $h($tipo) ?>">Seleccionar todas</label>
                                </div>
                                <?php foreach ($sugerenciasTipo as $clave => $categoria): ?>
                                    <div class="sugerencia">
                                        <input
                                            id="sugerencia-<?= $h($clave) ?>"
                                            type="checkbox"
                                            name="categoriasSugeridas[]"
                                            value="<?= $h($clave) ?>"
                                            <?= in_array($clave, $seleccionMarcada, true) ? 'checked' : '' ?>
                                        >
                                        <label for="sugerencia-<?= $h($clave) ?>">
                                            <strong><?= $h($categoria['nombreCategoria']) ?></strong>
                                            <?= $h($categoria['descripcion']) ?>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </fieldset>
                        <?php endforeach; ?>
                        <p class="nota">Selecciona al menos una categoría. Podrás agregar artículos después.</p>
                        <div class="botones-sugerencias">
                            <button type="submit">Crear seleccionadas</button>
                            <button type="button" class="cerrar-sugerencias" hidden>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false">
                                    <path d="M18 6 6 18M6 6l12 12"></path>
                                </svg>
                                Cerrar
                            </button>
                        </div>
                    </form>
                </div>
            </details>
        <?php endif; ?>
    </div>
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
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
<script>
    document.querySelectorAll('.grupo-sugerencias').forEach(grupo => {
        const control = grupo.querySelector('.sugerencia-seleccionar-todas');
        const seleccionarTodas = control.querySelector('input');
        const categorias = Array.from(grupo.querySelectorAll('input[name="categoriasSugeridas[]"]'));
        const actualizarSeleccion = () => {
            const cantidad = categorias.filter(categoria => categoria.checked).length;
            seleccionarTodas.checked = cantidad === categorias.length;
            seleccionarTodas.indeterminate = cantidad > 0 && cantidad < categorias.length;
        };
        seleccionarTodas.addEventListener('change', () => {
            categorias.forEach(categoria => { categoria.checked = seleccionarTodas.checked; });
            actualizarSeleccion();
        });
        categorias.forEach(categoria => categoria.addEventListener('change', actualizarSeleccion));
        actualizarSeleccion();
        control.hidden = false;
    });
    const panelSugerencias = document.querySelector('.sugerencias');
    if (panelSugerencias) {
        const cerrarSugerencias = panelSugerencias.querySelector('.cerrar-sugerencias');
        cerrarSugerencias.addEventListener('click', () => {
            panelSugerencias.open = false;
            panelSugerencias.querySelector('summary').focus();
        });
        cerrarSugerencias.hidden = false;
    }
</script>
</body>
</html>
