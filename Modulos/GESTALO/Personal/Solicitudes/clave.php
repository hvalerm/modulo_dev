<?php
require_once __DIR__ . '/../../Nucleo/util/Compartidos/db.php';
require_once __DIR__ . '/../../Nucleo/util/Personal/Acceso/personal_acceso.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';

gestaloIniciarSesionPersonal();
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($metodo, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Método no permitido.');
}
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$error = '';
$persona = null;
$idEmpresa = 0;
try {
    $pdo = getGestaloPDO();
    $persona = gestaloSesionPersonalActual($pdo);
    if ($persona === null) {
        $idEmpresa = gestaloLeerEmpresaPortal($_GET['empresa'] ?? $_POST['empresa'] ?? null);
        header('Location: acceso.php' . ($idEmpresa === null ? '' : '?' . http_build_query(['empresa' => gestaloCrearTokenEmpresaPortal($idEmpresa)])), true, 303);
        exit;
    }
    $idEmpresa = (int) $persona['idEmpresa'];
    $tokenEmpresa = gestaloCrearTokenEmpresaPortal($idEmpresa);
    if ($metodo === 'GET' && is_string($_GET['empresa'] ?? null) && ctype_digit($_GET['empresa'])) {
        $parametrosClave = $_GET;
        $parametrosClave['empresa'] = $tokenEmpresa;
        header('Location: clave.php?' . http_build_query($parametrosClave), true, 303);
        exit;
    }
    if (!is_string($_SESSION['csrf'] ?? null)) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    if ($metodo === 'POST') {
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
            http_response_code(403);
            $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
        } elseif (!is_string($_POST['claveActual'] ?? null)
            || !is_string($_POST['claveNueva'] ?? null)
            || !is_string($_POST['confirmarClave'] ?? null)) {
            http_response_code(400);
            $error = 'Las contraseñas indicadas no son válidas.';
        } else {
            gestaloCambiarClavePersonal(
                $pdo,
                $persona,
                $_POST['claveActual'],
                $_POST['claveNueva'],
                $_POST['confirmarClave']
            );
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            header('Location: solicitudes.php?' . http_build_query(['empresa' => $tokenEmpresa]), true, 303);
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
    error_log('GESTALO: no se pudo cambiar la contraseña del personal: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudo actualizar la contraseña. Inténtalo más tarde.';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cambiar contraseña | GESTALO</title>
    <link rel="icon" type="image/png" href="../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #edf2f5; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 600px; margin: 6vh auto; padding: 28px; background: #fff; border: 1px solid #dfe7ec; border-radius: 14px; box-shadow: 0 8px 24px rgba(30,65,82,.08); }
        h1 { margin-top: 0; }
        label { display: block; margin-top: 16px; font-weight: 650; }
        input { width: 100%; margin-top: 7px; padding: 11px 12px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        input:focus, button:focus-visible { outline: 3px solid #77b8d5; outline-offset: 2px; }
        button { margin-top: 22px; min-height: 42px; padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 650; cursor: pointer; }
        .ayuda { color: #587080; }
        .aviso { padding: 12px; border-radius: 7px; background: #e8f3fa; }
        .error { background: #fff0ef; color: #8c241d; }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 20px; } button { width: 100%; } }
    </style>
</head>
<body>
<main>
    <h1>Cambiar contraseña</h1>
    <?php if ($persona !== null && (int) $persona['debeCambiarPwd'] === 1): ?>
        <p class="aviso">La contraseña temporal debe cambiarse antes de presentar solicitudes.</p>
    <?php endif; ?>
    <p class="ayuda">Usa entre 12 y 72 bytes. La contraseña se guarda protegida y nunca se muestra al personal administrador.</p>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf'] ?? '') ?>">
        <?php if ($persona !== null && (int) $persona['debeCambiarPwd'] !== 1): ?>
            <label for="claveActual">Contraseña actual
                <input id="claveActual" name="claveActual" type="password" maxlength="1024" autocomplete="current-password" required>
            </label>
        <?php else: ?>
            <input type="hidden" name="claveActual" value="">
        <?php endif; ?>
        <label for="claveNueva">Contraseña nueva
            <input id="claveNueva" name="claveNueva" type="password" minlength="12" maxlength="72" autocomplete="new-password" required>
        </label>
        <label for="confirmarClave">Repite la contraseña nueva
            <input id="confirmarClave" name="confirmarClave" type="password" minlength="12" maxlength="72" autocomplete="new-password" required>
        </label>
        <button type="submit">Guardar contraseña</button>
    </form>
</main>
</body>
</html>
