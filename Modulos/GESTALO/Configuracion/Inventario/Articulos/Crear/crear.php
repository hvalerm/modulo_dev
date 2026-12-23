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
$confirmacion = gestaloLeerDecision('articulo_crear', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_articulo_mensaje'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_articulo_mensaje'][$idEmpresa]);
$volverOperaciones = ($_GET['return'] ?? null) === 'operaciones';
$datos = [
    'idCategoria' => is_string($_POST['idCategoria'] ?? null) ? $_POST['idCategoria'] : '',
    'nombreArticulo' => is_string($_POST['nombreArticulo'] ?? null) ? $_POST['nombreArticulo'] : '',
    'descripcion' => is_string($_POST['descripcion'] ?? null) ? $_POST['descripcion'] : '',
    'requiereVencimiento' => ($_POST['requiereVencimiento'] ?? null) === '1',
];
$categorias = [];
try {
    $pdo = getGestaloPDO();
    $categorias = array_values(array_filter(
        gestaloListarCategorias($pdo, $idEmpresa),
        static fn(array $categoria): bool => (int) $categoria['habilitado'] === 1
    ));
    if ($metodo === 'POST' && !$confirmacion['cancelada'] && $error === '') {
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
            http_response_code(403);
            $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
        } elseif (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'articulo_crear', $idEmpresa, $empresa['nombre_empresa'])) {
            $datosConfirmados = $confirmacion['datos'];
            gestaloCrearArticulo(
                $pdo,
                $idEmpresa,
                (int) $datosConfirmados['idCategoria'],
                $datosConfirmados['nombreArticulo'],
                $datosConfirmados['descripcion'],
                $datosConfirmados['requiereVencimiento']
            );
            $_SESSION['gestalo_articulo_mensaje'][$idEmpresa] = 'El artículo se creó correctamente.';
            $parametros = ['empresa' => $idEmpresa];
            if (($_GET['embed'] ?? null) === '1') {
                $parametros['embed'] = '1';
            }
            if ($volverOperaciones) {
                $_SESSION['gestalo_movimiento_mensaje'][$idEmpresa] = 'El artículo se creó correctamente. Ya puedes ordenar una compra para registrar sus unidades.';
                header('Location: ../../../../Inventario/RegistrarMovimiento/registrarmovimiento.php?' . http_build_query($parametros), true, 303);
            } else {
                header('Location: ../Listar/listar.php?' . http_build_query($parametros), true, 303);
            }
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
    error_log('GESTALO: no se pudo cargar o crear el artículo: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudo cargar o crear el artículo. Inténtalo más tarde.';
}
if ($error !== '') {
    $confirmacion['pendiente'] = null;
}
$parametrosLista = ['empresa' => $idEmpresa];
if (($_GET['embed'] ?? null) === '1') {
    $parametrosLista['embed'] = '1';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Crear artículo | GESTALO</title>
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
        button, .boton { display: inline-block; margin-top: 22px; padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; }
        button:disabled { opacity: .6; cursor: not-allowed; }
        .aviso { margin-top: 18px; padding: 12px; border-radius: 7px; }
        .error { background: #fff0ef; color: #8c241d; }
        .ayuda { color: #425563; }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 20px; } }
    </style>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p>GESTALO › Configuración › Inventario › Artículos</p>
    <h1>Crear artículo</h1>
    <p class="empresa">Registrando un artículo para <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($confirmacion['cancelada']): ?><p role="status">Acción cancelada. No se realizaron cambios.</p><?php endif; ?>
    <p>
        <?php if ($volverOperaciones): ?>
            <a href="../../../../Inventario/RegistrarMovimiento/registrarmovimiento.php?<?= $h(http_build_query($parametrosLista)) ?>">Volver a operaciones</a>
        <?php else: ?>
            <a href="../Listar/listar.php?<?= $h(http_build_query($parametrosLista)) ?>">Volver a artículos</a>
        <?php endif; ?>
    </p>
    <?php if (!$categorias): ?>
        <p>No hay categorías habilitadas. Habilita una categoría o crea una antes de registrar artículos.</p>
        <p><a class="boton" href="../../Categorias/Listar/listar.php?<?= $h(http_build_query($parametrosLista)) ?>">Administrar categorías</a></p>
    <?php else: ?>
        <form method="post">
            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
            <?php if (isset($parametrosLista['embed'])): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
            <?php if ($volverOperaciones): ?><input type="hidden" name="return" value="operaciones"><?php endif; ?>
            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
            <label for="idCategoria">Categoría</label>
            <select id="idCategoria" name="idCategoria" required>
                <option value="">Selecciona una categoría habilitada</option>
                <?php foreach ($categorias as $categoria): ?>
                    <option value="<?= $h($categoria['idCategoria']) ?>"<?= (string) $categoria['idCategoria'] === $datos['idCategoria'] ? ' selected' : '' ?>>
                        <?= $h($categoria['nombreCategoria'] . ' — ' . gestaloEtiquetaTipoArticulo((string) $categoria['tipoArticulo'])) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <label for="nombreArticulo">Nombre del artículo</label>
            <input id="nombreArticulo" name="nombreArticulo" maxlength="150" required value="<?= $h($datos['nombreArticulo']) ?>">
            <label for="descripcion">Descripción (opcional)</label>
            <textarea id="descripcion" name="descripcion" maxlength="1000"><?= $h($datos['descripcion']) ?></textarea>
            <label class="check">
                <input type="checkbox" name="requiereVencimiento" value="1"<?= $datos['requiereVencimiento'] ? ' checked' : '' ?>>
                <span>Este artículo requiere registrar fecha de vencimiento al recibirlo (por ejemplo, productos de limpieza o alimentos).</span>
            </label>
            <p class="ayuda">Los artículos no registran aquí precio ni existencias; el inventario se controlará después mediante recepciones y movimientos.</p>
            <button type="submit">Crear artículo</button>
        </form>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
</body>
</html>
