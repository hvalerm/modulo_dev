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
$confirmacion = gestaloLeerDecision('categoria_actualizar', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$entradaId = $metodo === 'POST' ? ($_POST['idCategoria'] ?? null) : ($_GET['idCategoria'] ?? null);
$idCategoria = $entradaId === null ? null : filter_var($entradaId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (($idCategoria === false || ($metodo === 'POST' && $idCategoria === null)) && $error === '') {
    http_response_code(400);
    $error = 'La categoría indicada no es válida.';
}
$buscar = $_GET['buscar'] ?? '';
$estado = $_GET['estado'] ?? '';
if (!is_string($buscar) || mb_strlen(trim($buscar), 'UTF-8') > 100
    || !is_string($estado) || !in_array($estado, ['', 'habilitada', 'inhabilitada'], true)) {
    http_response_code(400);
    $error = 'Los filtros de categorías no son válidos.';
    $buscar = '';
    $estado = '';
}
$buscar = trim($buscar);
$opciones = [];
$categoria = null;
$datos = ['nombreCategoria' => '', 'tipoArticulo' => 'consumible'];
$parametrosRegreso = ['empresa' => $idEmpresa, 'buscar' => $buscar, 'estado' => $estado];
if (($_GET['embed'] ?? null) === '1') {
    $parametrosRegreso['embed'] = '1';
}
try {
    $pdo = getGestaloPDO();
    $opciones = gestaloListarCategorias($pdo, $idEmpresa);
    if ($idCategoria !== null && $idCategoria !== false) {
        $categoria = gestaloBuscarCategoria($pdo, $idEmpresa, $idCategoria);
        if ($categoria === null && $error === '') {
            http_response_code(404);
            $error = 'La categoría no existe o no pertenece a esta empresa.';
        }
    }
    if ($categoria !== null) {
        $datos = $categoria;
        if ($metodo === 'POST') {
            foreach (['nombreCategoria', 'tipoArticulo'] as $campo) {
                if (is_string($_POST[$campo] ?? null)) {
                    $datos[$campo] = $_POST[$campo];
                }
            }
        }
    }
    if ($metodo === 'POST' && $categoria !== null && !$confirmacion['cancelada'] && $error === '') {
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
            http_response_code(403);
            $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
        } elseif (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'categoria_actualizar', $idEmpresa, $empresa['nombre_empresa'])) {
            $datosConfirmados = $confirmacion['datos'];
            $cambio = gestaloActualizarCategoria(
                $pdo,
                $idEmpresa,
                $idCategoria,
                $datosConfirmados['nombreCategoria'],
                $datosConfirmados['tipoArticulo'],
                $confirmacion['antes']
            );
            $_SESSION['gestalo_categoria_mensaje'][$idEmpresa] = $cambio
                ? 'Los datos de la categoría se actualizaron correctamente.' : 'No hay cambios que guardar.';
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
    error_log('GESTALO: no se pudo cargar o actualizar la categoría: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudo cargar o actualizar la categoría. Inténtalo más tarde.';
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
    <title>Actualizar categoría | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 760px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; }
        .empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; font-weight: 600; }
        .empresa strong { font-size: 1.2em; }
        label { display: block; margin-top: 16px; font-weight: 600; }
        input, select { width: 100%; margin-top: 7px; padding: 11px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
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
    <p>GESTALO › Configuración › Inventario › Categorías</p>
    <h1>Actualizar categoría</h1>
    <p class="empresa">Editando categorías de <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($confirmacion['cancelada']): ?><p role="status">Acción cancelada. No se realizaron cambios.</p><?php endif; ?>
    <p><a class="gestalo-volver" href="../Listar/listar.php?<?= $h(http_build_query($parametrosRegreso)) ?>">Volver a categorías</a></p>
    <form method="get">
        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
        <?php if (isset($parametrosRegreso['embed'])): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
        <?php if ($buscar !== ''): ?><input type="hidden" name="buscar" value="<?= $h($buscar) ?>"><?php endif; ?>
        <?php if ($estado !== ''): ?><input type="hidden" name="estado" value="<?= $h($estado) ?>"><?php endif; ?>
        <label for="idCategoria">Categoría</label>
        <select id="idCategoria" name="idCategoria" required>
            <option value="">Selecciona una categoría</option>
            <?php foreach ($opciones as $opcion): ?>
                <option value="<?= $h($opcion['idCategoria']) ?>"<?= (int) $opcion['idCategoria'] === (int) $idCategoria ? ' selected' : '' ?>>
                    <?= $h($opcion['nombreCategoria'] . ' — ' . gestaloEtiquetaTipoArticulo((string) $opcion['tipoArticulo'])) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <noscript><button type="submit">Cargar categoría</button></noscript>
    </form>
    <?php if ($categoria !== null): ?>
        <form method="post">
            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
            <input type="hidden" name="idCategoria" value="<?= $h($idCategoria) ?>">
            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
            <label for="nombreCategoria">Nombre de la categoría</label>
            <input id="nombreCategoria" name="nombreCategoria" maxlength="100" required value="<?= $h($datos['nombreCategoria']) ?>">
            <label for="tipoArticulo">Tipo de artículos</label>
            <?php if ($categoria['cantidadArticulos'] > 0): ?>
                <input type="hidden" name="tipoArticulo" value="<?= $h($categoria['tipoArticulo']) ?>">
                <select id="tipoArticulo" disabled>
                    <option selected><?= $h(gestaloEtiquetaTipoArticulo($categoria['tipoArticulo'])) ?></option>
                </select>
                <p class="ayuda">El tipo se protege porque hay <?= $h($categoria['cantidadArticulos']) ?> artículo(s) asociado(s). Para usar otro tipo, crea una categoría nueva.</p>
            <?php else: ?>
                <select id="tipoArticulo" name="tipoArticulo" required>
                    <option value="consumible"<?= $datos['tipoArticulo'] === 'consumible' ? ' selected' : '' ?>>Consumibles — se agotan con el uso, como detergente</option>
                    <option value="duradero"<?= $datos['tipoArticulo'] === 'duradero' ? ' selected' : '' ?>>Duraderos — se conservan y reutilizan, como aspiradoras</option>
                </select>
                <p class="ayuda">El tipo puede cambiar mientras no haya artículos asociados.</p>
            <?php endif; ?>
            <button type="submit">Guardar cambios</button>
        </form>
    <?php elseif (!$opciones && $error === ''): ?>
        <p>Esta empresa todavía no tiene categorías.</p>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion); ?>
<script>
    const selectorCategoria = document.getElementById('idCategoria');
    selectorCategoria.addEventListener('change', () => {
        if (selectorCategoria.value !== '') selectorCategoria.form.requestSubmit();
    });
</script>
</body>
</html>
