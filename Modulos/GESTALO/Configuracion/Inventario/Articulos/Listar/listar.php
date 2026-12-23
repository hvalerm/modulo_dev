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
$confirmacion = gestaloLeerDecision('articulo_crear_sugeridos', $idEmpresa, $csrf);
$mensaje = $_SESSION['gestalo_articulo_mensaje'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_articulo_mensaje'][$idEmpresa]);
$buscar = $_GET['buscar'] ?? '';
$categoriaEntrada = $_GET['idCategoria'] ?? '';
$estado = $_GET['estado'] ?? '';
$error = $confirmacion['error'];
if (!is_string($buscar) || mb_strlen(trim($buscar), 'UTF-8') > 150
    || !is_string($categoriaEntrada)
    || ($categoriaEntrada !== '' && filter_var($categoriaEntrada, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false)
    || !is_string($estado) || !in_array($estado, ['', 'habilitado', 'inhabilitado'], true)) {
    http_response_code(400);
    $error = 'Los filtros de artículos no son válidos.';
    $buscar = '';
    $categoriaEntrada = '';
    $estado = '';
}
$buscar = trim($buscar);
$idCategoriaFiltro = $categoriaEntrada === '' ? null : (int) $categoriaEntrada;
$categorias = [];
$articulos = [];
$articulosSugeridos = [];
$parametros = ['empresa' => $idEmpresa];
if (($_GET['embed'] ?? null) === '1') {
    $parametros['embed'] = '1';
}
$parametrosFiltro = $parametros + [
    'buscar' => $buscar,
    'idCategoria' => $categoriaEntrada,
    'estado' => $estado,
];
$pdo = null;
if ($metodo === 'POST' && !$confirmacion['cancelada'] && $error === ''
    && ($confirmacion['aceptada'] || ($_POST['accion'] ?? null) === 'crear_articulos_sugeridos')) {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
        http_response_code(403);
        $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
    } else {
        try {
            $pdo = getGestaloPDO();
            if (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'articulo_crear_sugeridos', $idEmpresa, (string) $empresa['nombre_empresa'])) {
                $cantidad = gestaloCrearArticulosSugeridos(
                    $pdo,
                    $idEmpresa,
                    $confirmacion['datos']['articulosSugeridos'],
                    $confirmacion['antes']
                );
                $_SESSION['gestalo_articulo_mensaje'][$idEmpresa] = 'Se crearon ' . $cantidad . ' artículos sugeridos.';
                header('Location: listar.php?' . http_build_query($parametrosFiltro), true, 303);
                exit;
            }
        } catch (InvalidArgumentException $e) {
            http_response_code(422);
            $error = $e->getMessage();
        } catch (DomainException $e) {
            http_response_code(409);
            $error = $e->getMessage();
        } catch (PDOException | RuntimeException $e) {
            error_log('GESTALO: no se pudieron crear los artículos sugeridos: ' . $e->getMessage());
            http_response_code(503);
            $error = 'No se pudieron crear los artículos sugeridos. Inténtalo más tarde.';
        }
    }
}
if ($error === '' || in_array(http_response_code(), [409, 422], true)) {
    try {
        $pdo = $pdo ?? getGestaloPDO();
        $categorias = gestaloListarCategorias($pdo, $idEmpresa);
        $articulos = gestaloListarArticulos($pdo, $idEmpresa, $buscar, $idCategoriaFiltro, $estado);
        $articulosSugeridos = gestaloListarArticulosSugeridos($pdo, $idEmpresa);
    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        $error = $e->getMessage();
    } catch (PDOException | RuntimeException $e) {
        error_log('GESTALO: no se pudieron listar los artículos: ' . $e->getMessage());
        http_response_code(503);
        $error = 'No se pudieron cargar los artículos. Inténtalo más tarde.';
    }
}
$confirmacion['pendiente'] = $error === '' ? $confirmacion['pendiente'] : null;
$seleccionMarcada = $confirmacion['datos']['articulosSugeridos'] ?? ($_POST['articulosSugeridos'] ?? []);
if (!is_array($seleccionMarcada)) {
    $seleccionMarcada = [];
}
$seleccionMarcada = array_values(array_filter($seleccionMarcada, 'is_string'));
$abrirSugerencias = $confirmacion['cancelada']
    || ($metodo === 'POST' && (($_POST['accion'] ?? null) === 'crear_articulos_sugeridos'
        || isset($confirmacion['datos']['articulosSugeridos'])));
$gruposSugeridos = [];
foreach ($articulosSugeridos as $clave => $articulo) {
    $id = $articulo['idCategoria'];
    $gruposSugeridos[$id]['nombre'] = $articulo['nombreCategoria'];
    $gruposSugeridos[$id]['articulos'][$clave] = $articulo;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Artículos de inventario | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1200px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        .empresa { padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; }
        .empresa strong { display: block; margin-top: 2px; font-size: 1.2em; }
        .filtros { display: grid; grid-template-columns: minmax(180px, 2fr) minmax(170px, 1fr) minmax(150px, 1fr) auto; gap: 12px; align-items: end; margin: 20px 0; }
        label { display: block; font-weight: 600; }
        input, select { width: 100%; margin-top: 7px; padding: 10px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        input[type="search"] { border-style: dotted; }
        button, .boton { display: inline-block; padding: 10px 14px; border: 0; border-radius: 6px; background: #236d8e; color: #fff; font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; }
        .boton-crear-articulo { display: inline-flex; align-items: center; justify-content: center; gap: 10px; min-height: 52px; padding: 14px 20px; border-radius: 9px; background: #175c78; box-shadow: 0 3px 8px rgba(23, 92, 120, .22); font-size: 1.05rem; font-weight: 750; transition: background .15s ease, box-shadow .15s ease, transform .15s ease; }
        .boton-crear-articulo:hover { background: #104a62; box-shadow: 0 5px 12px rgba(23, 92, 120, .3); transform: translateY(-1px); }
        .boton-crear-articulo svg { width: 21px; height: 21px; flex: 0 0 auto; }
        .acciones-cabecera { display: flex; align-items: flex-start; gap: 10px; flex-wrap: wrap; margin: 20px 0; }
        .acciones-cabecera > p { margin: 0; }
        .sugerencias { position: relative; }
        .sugerencias > summary { list-style: none; background: #24743b; }
        .sugerencias > summary::-webkit-details-marker { display: none; }
        .sugerencias > summary:hover { background: #1f6334; }
        .sugerencias-panel { position: absolute; z-index: 20; top: calc(100% + 8px); right: 0; width: min(460px, calc(100vw - 48px)); max-height: min(70vh, 620px); overflow: auto; padding: 20px; border: 1px solid #cbd6dc; border-radius: 10px; background: #fff; box-shadow: 0 8px 28px rgba(0,0,0,.18); overflow-wrap: anywhere; }
        .sugerencias-panel h2 { margin: 0 0 8px; font-size: 1.2em; }
        .sugerencias-panel .nota { margin-top: 0; }
        .grupo-sugerencias { min-width: 0; margin: 10px 0; border: 1px solid #cbd6dc; border-radius: 8px; }
        .grupo-sugerencias > summary { padding: 12px; font-weight: 700; cursor: pointer; }
        .grupo-contenido { padding: 0 12px 12px; }
        .sugerencia { display: flex; gap: 10px; align-items: flex-start; margin: 12px 0; }
        .sugerencia[hidden] { display: none; }
        .sugerencia input { flex: 0 0 auto; width: auto; margin: 4px 0 0; }
        .sugerencia label { min-width: 0; font-weight: 400; overflow-wrap: anywhere; }
        .sugerencia-seleccionar-todas { align-items: center; margin: 12px 0 16px; padding: 11px 12px; border: 1px solid #9bbfce; border-radius: 8px; background: #e8f3fa; color: #174e67; }
        .sugerencia-seleccionar-todas:focus-within { outline: 2px solid #236d8e; outline-offset: 2px; }
        .sugerencia-seleccionar-todas input { width: 18px; height: 18px; margin: 0; accent-color: #175c78; }
        .sugerencia-seleccionar-todas label { font-weight: 700; cursor: pointer; }
        .botones-sugerencias { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 20px; }
        .botones-sugerencias button[type="submit"] { background: #24743b; }
        .botones-sugerencias .cerrar-sugerencias { display: inline-flex; align-items: center; gap: 6px; background: transparent; color: #175c78; text-decoration: underline; }
        .botones-sugerencias .cerrar-sugerencias[hidden] { display: none; }
        .cerrar-sugerencias svg { width: 18px; height: 18px; flex: 0 0 auto; }
        .deshabilitar { background: #b52b2b; } .habilitar { background: #24743b; }
        .tabla-contenedor { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px; border-bottom: 1px solid #d8e0e5; text-align: left; vertical-align: top; }
        th { background: #f3f6f8; }
        td form { display: inline; }
        .error { padding: 12px; border-radius: 7px; background: #fff0ef; color: #8c241d; }
        .nota, small { color: #425563; }
        @media (max-width: 760px) {
            body { padding: 12px; }
            main { padding: 20px; }
            .filtros { grid-template-columns: 1fr; }
            .acciones-cabecera { align-items: stretch; flex-direction: column; }
            .acciones-cabecera > p, .acciones-cabecera .sugerencias { width: 100%; }
            .boton-crear-articulo { width: 100%; }
            .sugerencias-panel { position: fixed; inset: 20% 12px auto; width: auto; max-height: 70vh; }
        }
    </style>
    <link rel="stylesheet" href="../../../../Nucleo/tablas.css">
    <script src="../../../../Nucleo/tablas.js" defer></script>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p>GESTALO › Configuración › Inventario</p>
    <h1>Artículos</h1>
    <p class="empresa">Catálogo de artículos de <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <p class="nota">Aquí defines qué artículos se administran. Las existencias y ubicaciones se gestionarán en las operaciones de inventario.</p>
    <?php if ($mensaje !== ''): ?><p role="status"><?= $h($mensaje) ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <div class="acciones-cabecera">
    <p><a class="boton boton-crear-articulo" href="../Crear/crear.php?<?= $h(http_build_query($parametros)) ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true" focusable="false">
            <path d="M12 5v14M5 12h14"></path>
        </svg>
        <span>Crear artículo</span>
    </a></p>
    <?php if ($gruposSugeridos): ?>
        <details class="sugerencias"<?= $abrirSugerencias ? ' open' : '' ?>>
            <summary class="boton boton-crear-articulo">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M12 5v14M5 12h14"></path></svg>
                <span>Crear artículos sugeridos</span>
            </summary>
            <div class="sugerencias-panel" role="region" aria-labelledby="titulo-sugerencias">
                <h2 id="titulo-sugerencias">Elige artículos para tu empresa</h2>
                <p class="nota">Abre cada categoría y marca los artículos que necesitas. Se crean sin existencias ni requisito de vencimiento; puedes configurarlo después.</p>
                <form method="post" action="<?= $h('listar.php?' . http_build_query($parametrosFiltro)) ?>">
                    <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                    <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                    <input type="hidden" name="accion" value="crear_articulos_sugeridos">
                    <?php foreach ($gruposSugeridos as $idCategoria => $grupo): ?>
                        <?php $grupoMarcado = (bool) array_intersect(array_keys($grupo['articulos']), $seleccionMarcada); ?>
                        <details class="grupo-sugerencias"<?= $grupoMarcado ? ' open' : '' ?>>
                            <summary><?= $h($grupo['nombre']) ?></summary>
                            <div class="grupo-contenido">
                                <div class="sugerencia sugerencia-seleccionar-todas" hidden>
                                    <input id="seleccionar-todas-<?= $h($idCategoria) ?>" type="checkbox">
                                    <label for="seleccionar-todas-<?= $h($idCategoria) ?>">Seleccionar todos</label>
                                </div>
                                <?php foreach ($grupo['articulos'] as $clave => $articulo): ?>
                                    <div class="sugerencia">
                                        <input id="sugerencia-<?= $h($clave) ?>" type="checkbox" name="articulosSugeridos[]" value="<?= $h($clave) ?>"<?= in_array($clave, $seleccionMarcada, true) ? ' checked' : '' ?>>
                                        <label for="sugerencia-<?= $h($clave) ?>"><?= $h($articulo['nombreArticulo']) ?></label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </details>
                    <?php endforeach; ?>
                    <p class="nota">Selecciona al menos un artículo.</p>
                    <div class="botones-sugerencias">
                        <button type="submit">Crear seleccionados</button>
                        <button type="button" class="cerrar-sugerencias" hidden>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M18 6 6 18M6 6l12 12"></path></svg>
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
        <label>Nombre<input name="buscar" type="search" maxlength="150" value="<?= $h($buscar) ?>"></label>
        <label>Categoría<select name="idCategoria">
            <option value="">Todas</option>
            <?php foreach ($categorias as $categoria): ?>
                <option value="<?= $h($categoria['idCategoria']) ?>"<?= (int) $categoria['idCategoria'] === (int) $idCategoriaFiltro ? ' selected' : '' ?>>
                    <?= $h($categoria['nombreCategoria'] . ' — ' . gestaloEtiquetaTipoArticulo((string) $categoria['tipoArticulo'])
                        . ((int) $categoria['habilitado'] === 1 ? '' : ' — Inhabilitada')) ?>
                </option>
            <?php endforeach; ?>
        </select></label>
        <label>Estado<select name="estado">
            <?php foreach (['' => 'Todos', 'habilitado' => 'Habilitados', 'inhabilitado' => 'Inhabilitados'] as $valor => $etiqueta): ?>
                <option value="<?= $h($valor) ?>"<?= $estado === $valor ? ' selected' : '' ?>><?= $h($etiqueta) ?></option>
            <?php endforeach; ?>
        </select></label>
        <button type="submit">Actualizar artículos</button>
    </form>
    <?php if ($error === ''): ?>
        <div class="tabla-contenedor">
            <table>
                <thead><tr><th>Artículo</th><th>Categoría</th><th>Vencimiento</th><th>Estado</th><th>Acciones</th></tr></thead>
                <tbody>
                <?php foreach ($articulos as $articulo):
                    $id = (int) $articulo['idArticulo'];
                    $habilitado = (int) $articulo['habilitado'] === 1;
                    $categoriaActiva = (int) $articulo['categoriaHabilitada'] === 1;
                    $accionParametros = $parametrosFiltro + ['idArticulo' => $id];
                ?>
                    <tr>
                        <td>
                            <?= $h($articulo['nombreArticulo']) ?>
                            <?php if ((string) ($articulo['descripcion'] ?? '') !== ''): ?><br><small><?= $h($articulo['descripcion']) ?></small><?php endif; ?>
                        </td>
                        <td>
                            <?= $h($articulo['nombreCategoria'] . ' — ' . gestaloEtiquetaTipoArticulo((string) $articulo['tipoArticulo'])) ?>
                            <?php if (!$categoriaActiva): ?><br><small>Categoría inhabilitada</small><?php endif; ?>
                        </td>
                        <td><?= (int) $articulo['requiereVencimiento'] === 1 ? 'Sí' : 'No' ?></td>
                        <td><?= $habilitado ? 'Habilitado' : 'Inhabilitado' ?></td>
                        <td>
                            <a class="boton" href="../Actualizar/actualizar.php?<?= $h(http_build_query($accionParametros)) ?>">Editar</a>
                            <form method="post" action="../Habilitar/habilitar.php?<?= $h(http_build_query($parametrosFiltro)) ?>">
                                <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                                <input type="hidden" name="idArticulo" value="<?= $h($id) ?>">
                                <input type="hidden" name="habilitado" value="<?= $habilitado ? '0' : '1' ?>">
                                <button type="submit" class="<?= $habilitado ? 'deshabilitar' : 'habilitar' ?>">
                                    <?= $habilitado ? 'Inhabilitar' : 'Habilitar' ?>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$articulos): ?><tr><td colspan="5">No hay artículos que coincidan con los filtros.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
<script>
    document.querySelectorAll('.grupo-sugerencias').forEach(grupo => {
        const control = grupo.querySelector('.sugerencia-seleccionar-todas');
        const seleccionarTodos = control.querySelector('input');
        const articulos = Array.from(grupo.querySelectorAll('input[name="articulosSugeridos[]"]'));
        const actualizarSeleccion = () => {
            const cantidad = articulos.filter(articulo => articulo.checked).length;
            seleccionarTodos.checked = cantidad === articulos.length;
            seleccionarTodos.indeterminate = cantidad > 0 && cantidad < articulos.length;
        };
        seleccionarTodos.addEventListener('change', () => {
            articulos.forEach(articulo => { articulo.checked = seleccionarTodos.checked; });
            actualizarSeleccion();
        });
        articulos.forEach(articulo => articulo.addEventListener('change', actualizarSeleccion));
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
