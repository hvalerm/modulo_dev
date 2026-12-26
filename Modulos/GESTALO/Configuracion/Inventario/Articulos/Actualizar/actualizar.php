<?php
require_once __DIR__ . '/../../../../Nucleo/util/Compartidos/db.php';
require_once __DIR__ . '/../../../../Nucleo/util/Inventario/inventario.php';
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
$confirmacion = gestaloLeerDecision('articulo_actualizar', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$entradaId = $metodo === 'POST' ? ($_POST['idArticulo'] ?? null) : ($_GET['idArticulo'] ?? null);
$idArticulo = $entradaId === null ? null : filter_var($entradaId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (($idArticulo === false || ($metodo === 'POST' && $idArticulo === null)) && $error === '') {
    http_response_code(400);
    $error = 'El artículo indicado no es válido.';
}
$buscar = $_GET['buscar'] ?? '';
$categoriaFiltro = $_GET['idCategoria'] ?? '';
$estadoFiltro = $_GET['estado'] ?? '';
if (!is_string($buscar) || mb_strlen(trim($buscar), 'UTF-8') > 150
    || !is_string($categoriaFiltro)
    || ($categoriaFiltro !== '' && filter_var($categoriaFiltro, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false)
    || !is_string($estadoFiltro) || !in_array($estadoFiltro, ['', 'habilitado', 'inhabilitado'], true)) {
    http_response_code(400);
    $error = 'Los filtros de artículos no son válidos.';
    $buscar = '';
    $categoriaFiltro = '';
    $estadoFiltro = '';
}
$buscar = trim($buscar);
$categoriaFiltroId = $categoriaFiltro === '' ? null : (int) $categoriaFiltro;
$parametrosRegreso = [
    'empresa' => $idEmpresa,
    'buscar' => $buscar,
    'idCategoria' => $categoriaFiltro,
    'estado' => $estadoFiltro,
];
if (($_GET['embed'] ?? null) === '1') {
    $parametrosRegreso['embed'] = '1';
}
$articulos = [];
$categorias = [];
$articulo = null;
$datos = [
    'idCategoria' => '',
    'nombreArticulo' => '',
    'descripcion' => '',
    'requiereVencimiento' => '0',
];
try {
    $pdo = getGestaloPDO();
    $articulos = gestaloListarArticulos($pdo, $idEmpresa);
    $categorias = gestaloListarCategorias($pdo, $idEmpresa);
    if ($idArticulo !== null && $idArticulo !== false) {
        $articulo = gestaloBuscarArticulo($pdo, $idEmpresa, $idArticulo);
        if ($articulo === null && $error === '') {
            http_response_code(404);
            $error = 'El artículo no existe o no pertenece a esta empresa.';
        }
    }
    if ($articulo !== null) {
        $datos = $articulo;
        if ($metodo === 'POST') {
            foreach (['idCategoria', 'nombreArticulo', 'descripcion'] as $campo) {
                if (is_string($_POST[$campo] ?? null)) {
                    $datos[$campo] = $_POST[$campo];
                }
            }
            $datos['requiereVencimiento'] = ($_POST['requiereVencimiento'] ?? null) === '1' ? '1' : '0';
        }
    }
    if ($metodo === 'POST' && $articulo !== null && !$confirmacion['cancelada'] && $error === '') {
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
            http_response_code(403);
            $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
        } elseif (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'articulo_actualizar', $idEmpresa, $empresa['nombre_empresa'])) {
            $datosConfirmados = $confirmacion['datos'];
            $cambio = gestaloActualizarArticulo(
                $pdo,
                $idEmpresa,
                $idArticulo,
                (int) $datosConfirmados['idCategoria'],
                $datosConfirmados['nombreArticulo'],
                $datosConfirmados['descripcion'],
                $datosConfirmados['requiereVencimiento'],
                $confirmacion['antes']
            );
            $_SESSION['gestalo_articulo_mensaje'][$idEmpresa] = $cambio
                ? 'Los datos del artículo se actualizaron correctamente.' : 'No hay cambios que guardar.';
            header('Location: ../Listar/listar.php?' . http_build_query($parametrosRegreso), true, 303);
            exit;
        }
    }
} catch (InvalidArgumentException $e) {
    http_response_code(422);
    $error = $e->getMessage();
} catch (DomainException $e) {
    http_response_code(409);
    $error = $e->getMessage();
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudo cargar o actualizar el artículo: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudo cargar o actualizar el artículo. Inténtalo más tarde.';
}
if ($error !== '') {
    $confirmacion['pendiente'] = null;
}
$categoriasDisponibles = $articulo === null ? [] : array_values(array_filter(
    $categorias,
    static fn(array $categoria): bool => (int) $categoria['habilitado'] === 1
        || (int) $categoria['idCategoria'] === (int) $articulo['idCategoria']
));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Actualizar artículo | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 850px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; }
        .empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; font-weight: 600; }
        .empresa strong { font-size: 1.2em; }
        label { display: block; margin-top: 16px; font-weight: 600; }
        input, select, textarea { width: 100%; margin-top: 7px; padding: 11px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        textarea { min-height: 100px; resize: vertical; }
        .check { display: flex; gap: 10px; align-items: flex-start; margin-top: 18px; font-weight: 400; }
        .check input { width: auto; margin: 4px 0 0; }
        button { display: inline-block; margin-top: 22px; padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; }
        .aviso { margin-top: 18px; padding: 12px; border-radius: 7px; }
        .error { background: #fff0ef; color: #8c241d; }
        .ayuda { color: #425563; }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 20px; } }
    </style>
    <link rel="stylesheet" href="../../../../Nucleo/accesos.css">
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p>GESTALO › Configuración › Inventario › Artículos</p>
    <h1>Actualizar artículo</h1>
    <p class="empresa">Editando artículos de <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($confirmacion['cancelada']): ?><p role="status">Acción cancelada. No se realizaron cambios.</p><?php endif; ?>
    <p><a class="gestalo-volver" href="../Listar/listar.php?<?= $h(http_build_query($parametrosRegreso)) ?>">Volver a artículos</a></p>
    <form method="get">
        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
        <?php if (isset($parametrosRegreso['embed'])): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
        <?php if ($buscar !== ''): ?><input type="hidden" name="buscar" value="<?= $h($buscar) ?>"><?php endif; ?>
        <?php if ($categoriaFiltro !== ''): ?><input type="hidden" name="idCategoria" value="<?= $h($categoriaFiltro) ?>"><?php endif; ?>
        <?php if ($estadoFiltro !== ''): ?><input type="hidden" name="estado" value="<?= $h($estadoFiltro) ?>"><?php endif; ?>
        <label for="idArticulo">Artículo</label>
        <select id="idArticulo" name="idArticulo" required>
            <option value="">Selecciona un artículo</option>
            <?php foreach ($articulos as $opcion): ?>
                <option value="<?= $h($opcion['idArticulo']) ?>"<?= (int) $opcion['idArticulo'] === (int) $idArticulo ? ' selected' : '' ?>>
                    <?= $h($opcion['nombreArticulo'] . ' — ' . $opcion['nombreCategoria']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <noscript><button type="submit">Cargar artículo</button></noscript>
    </form>
    <?php if ($articulo !== null): ?>
        <form method="post">
            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
            <input type="hidden" name="idArticulo" value="<?= $h($idArticulo) ?>">
            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
            <label for="idCategoria">Categoría</label>
            <select id="idCategoria" name="idCategoria" required>
                <?php foreach ($categoriasDisponibles as $opcion): ?>
                    <?php $actualInhabilitada = (int) $opcion['habilitado'] !== 1; ?>
                    <option value="<?= $h($opcion['idCategoria']) ?>"<?= (int) $opcion['idCategoria'] === (int) $datos['idCategoria'] ? ' selected' : '' ?>>
                        <?= $h($opcion['nombreCategoria'] . ' — ' . gestaloEtiquetaTipoArticulo((string) $opcion['tipoArticulo'])
                            . ($actualInhabilitada ? ' — Inhabilitada (conservar existente)' : '')) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if ((int) $articulo['categoriaHabilitada'] !== 1): ?>
                <p class="ayuda">La categoría actual está inhabilitada. Puedes conservarla para este artículo o elegir otra categoría habilitada.</p>
            <?php endif; ?>
            <label for="nombreArticulo">Nombre del artículo</label>
            <input id="nombreArticulo" name="nombreArticulo" maxlength="150" required value="<?= $h($datos['nombreArticulo']) ?>">
            <label for="descripcion">Descripción (opcional)</label>
            <textarea id="descripcion" name="descripcion" maxlength="1000"><?= $h($datos['descripcion']) ?></textarea>
            <label class="check">
                <input type="checkbox" name="requiereVencimiento" value="1"<?= $datos['requiereVencimiento'] === '1' ? ' checked' : '' ?>>
                <span>Este artículo requiere registrar fecha de vencimiento al recibirlo.</span>
            </label>
            <p class="ayuda">La clasificación Consumible o Duradero se determina por la categoría seleccionada.</p>
            <button type="submit">Guardar cambios</button>
        </form>
    <?php elseif (!$articulos && $error === ''): ?>
        <p>Esta empresa todavía no tiene artículos.</p>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion); ?>
<script>
    const selectorArticulo = document.getElementById('idArticulo');
    selectorArticulo.addEventListener('change', () => {
        if (selectorArticulo.value !== '') selectorArticulo.form.requestSubmit();
    });
</script>
</body>
</html>
