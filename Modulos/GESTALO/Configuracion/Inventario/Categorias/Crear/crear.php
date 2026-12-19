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
$confirmacion = gestaloLeerDecision('categoria_crear', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_categoria_mensaje'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_categoria_mensaje'][$idEmpresa]);
$datos = [
    'nombreCategoria' => is_string($_POST['nombreCategoria'] ?? null) ? $_POST['nombreCategoria'] : '',
    'tipoArticulo' => is_string($_POST['tipoArticulo'] ?? null) ? $_POST['tipoArticulo'] : 'consumible',
];

if ($metodo === 'POST' && !$confirmacion['cancelada'] && $error === '') {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
        http_response_code(403);
        $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
    } else {
        try {
            $pdo = getGestaloPDO();
            if (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'categoria_crear', $idEmpresa, $empresa['nombre_empresa'])) {
                $datosConfirmados = $confirmacion['datos'];
                gestaloCrearCategoria(
                    $pdo,
                    $idEmpresa,
                    $datosConfirmados['nombreCategoria'],
                    $datosConfirmados['tipoArticulo']
                );
                $_SESSION['gestalo_categoria_mensaje'][$idEmpresa] = 'La categoría se creó correctamente.';
                $parametros = ['empresa' => $idEmpresa];
                if (($_GET['embed'] ?? null) === '1') {
                    $parametros['embed'] = '1';
                }
                header('Location: ../Listar/listar.php?' . http_build_query($parametros), true, 303);
                exit;
            }
        } catch (InvalidArgumentException $e) {
            http_response_code(422);
            $error = $e->getMessage();
        } catch (DomainException $e) {
            http_response_code(409);
            $error = $e->getMessage();
        } catch (PDOException | RuntimeException $e) {
            error_log('GESTALO: no se pudo crear la categoría: ' . $e->getMessage());
            http_response_code(503);
            $error = 'No se pudo crear la categoría. Inténtalo más tarde.';
        }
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
    <title>Crear categoría | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 760px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; }
        .empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; font-weight: 600; }
        .empresa strong { font-size: 1.2em; }
        label { display: block; margin-top: 16px; font-weight: 600; }
        input, select { width: 100%; margin-top: 7px; padding: 11px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        button, .boton { display: inline-block; margin-top: 22px; padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; }
        .aviso { margin-top: 18px; padding: 12px; border-radius: 7px; }
        .error { background: #fff0ef; color: #8c241d; }
        .ayuda { color: #425563; }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 20px; } }
    </style>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p>GESTALO › Configuración › Inventario › Categorías</p>
    <h1>Crear categoría</h1>
    <p class="empresa">Creando una categoría para <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($confirmacion['cancelada']): ?><p role="status">Acción cancelada. No se realizaron cambios.</p><?php endif; ?>
    <p><a href="../Listar/listar.php?<?= $h(http_build_query(['empresa' => $idEmpresa] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : []))) ?>">Volver a categorías</a></p>
    <form method="post">
        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
        <?php if (($_GET['embed'] ?? null) === '1'): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
        <label for="nombreCategoria">Nombre de la categoría</label>
        <input id="nombreCategoria" name="nombreCategoria" maxlength="100" required value="<?= $h($datos['nombreCategoria']) ?>">
        <label for="tipoArticulo">Tipo de artículos</label>
        <select id="tipoArticulo" name="tipoArticulo" required>
            <option value="consumible"<?= $datos['tipoArticulo'] === 'consumible' ? ' selected' : '' ?>>Consumibles — se agotan con el uso, como detergente</option>
            <option value="duradero"<?= $datos['tipoArticulo'] === 'duradero' ? ' selected' : '' ?>>Duraderos — se conservan y reutilizan, como aspiradoras</option>
        </select>
        <p class="ayuda">El tipo ayuda a organizar los artículos y orientar su seguimiento. No se registran aquí existencias ni costos.</p>
        <button type="submit">Crear categoría</button>
    </form>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
</body>
</html>
