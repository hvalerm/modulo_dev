<?php
require_once __DIR__ . '/../../Nucleo/util/Compartidos/db.php';
require_once __DIR__ . '/../../Nucleo/util/Personal/Acceso/personal_acceso.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';

header('Referrer-Policy: no-referrer');
gestaloIniciarSesionPersonal();
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($metodo, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Método no permitido.');
}
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$empresaEntrada = $metodo === 'POST' ? ($_POST['empresa'] ?? '') : ($_GET['empresa'] ?? '');
$idEmpresa = null;
$tokenEmpresa = null;
$correoEntrada = $metodo === 'POST' ? ($_POST['correo'] ?? '') : ($_GET['correo'] ?? '');
$correo = is_string($correoEntrada) ? trim($correoEntrada) : '';
if ($metodo === 'GET' && strlen($correo) > 254) $correo = '';
$error = '';
if (!is_string($_SESSION['csrf'] ?? null)) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf'];
$esEnlace = isset($_GET['personal']) || isset($_GET['token']) || isset($_GET['expira']) || isset($_GET['idPersonal']);
$esVistaPersonal = array_key_exists('vista', $_GET);
$tokenVista = null;

try {
    if ($esVistaPersonal) {
        if ($esEnlace || !is_string($_GET['vista'])) {
            throw new InvalidArgumentException('El enlace de acceso no es válido. Solicita un enlace válido a Administrador o Anfitrión.');
        }
        $datosVista = gestaloLeerTokenVistaPersonal($_GET['vista']);
        if ($datosVista === null) {
            throw new InvalidArgumentException('El enlace de acceso no es válido. Solicita un enlace válido a Administrador o Anfitrión.');
        }
        $tokenVista = $_GET['vista'];
        $idEmpresa = $datosVista['empresa'];
        if ($metodo === 'GET') $correo = $datosVista['correo'];
    } elseif (!$esEnlace) {
        $idEmpresa = gestaloLeerEmpresaPortal($empresaEntrada);
    }
    if (!$esEnlace && ($idEmpresa === false || $idEmpresa === null)) {
        throw new InvalidArgumentException('El enlace de acceso no incluye una empresa válida. Solicita un enlace válido a Administrador o Anfitrión.');
    }
    if (!$esEnlace && !$esVistaPersonal && $metodo === 'GET' && array_key_exists('correo', $_GET)
        && ($correo === '' || filter_var($correo, FILTER_VALIDATE_EMAIL) === false)) {
        throw new InvalidArgumentException('El correo del enlace no es válido. Solicita un enlace válido a Administrador o Anfitrión.');
    }
    if (!$esEnlace && !$esVistaPersonal) {
        $tokenEmpresa = gestaloCrearTokenEmpresaPortal($idEmpresa);
        if ($metodo === 'GET' && is_string($empresaEntrada) && ctype_digit($empresaEntrada)) {
            $parametrosAcceso = $_GET;
            $parametrosAcceso['empresa'] = $tokenEmpresa;
            header('Location: acceso.php?' . http_build_query($parametrosAcceso), true, 303);
            exit;
        }
    }
    if ($esEnlace) gestaloClaveCifradoPersonal();
    $pdo = getGestaloPDO();
    $tokenEnlace = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
    $personalEnlace = is_string($_GET['personal'] ?? null) ? $_GET['personal'] : '';
    $expiraEnlace = filter_var($_GET['expira'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($esEnlace) {
        $personaEnlace = gestaloValidarEnlaceTemporalPersonal(
            $pdo,
            is_string($_GET['empresa'] ?? null) ? $_GET['empresa'] : '',
            $personalEnlace,
            $expiraEnlace === false ? 0 : (int) $expiraEnlace,
            $tokenEnlace
        );
        if ($personaEnlace !== null) {
            $tokenEmpresa = gestaloCrearTokenEmpresaPortal((int) $personaEnlace['idEmpresa']);
            gestaloIniciarSesionAutenticadaPersonal($personaEnlace);
            header('Location: clave.php?' . http_build_query(['empresa' => $tokenEmpresa]), true, 303);
            exit;
        }
        http_response_code(410);
        $error = 'El enlace de acceso no es válido, expiró o ya no corresponde a una contraseña temporal vigente.';
    }
    if (!$esEnlace && $idEmpresa !== false && $idEmpresa !== null) {
        $actual = gestaloSesionPersonalActual($pdo);
        if ($actual !== null && gestaloSesionCoincideConAccesoPersonal($actual, (int) $idEmpresa, $correo)) {
            $destino = (int) $actual['debeCambiarPwd'] === 1 ? 'clave.php' : 'solicitudes.php';
            $tokenEmpresa = $tokenEmpresa ?? gestaloCrearTokenEmpresaPortal((int) $idEmpresa);
            header('Location: ' . $destino . '?' . http_build_query(['empresa' => $tokenEmpresa]), true, 303);
            exit;
        }
    }
    if ($metodo === 'POST' && !$esEnlace) {
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
            http_response_code(403);
            $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
        } elseif ($idEmpresa === false || $idEmpresa === null
            || !is_string($_POST['clave'] ?? null) || $correo === '') {
            http_response_code(400);
            $error = 'Completa el correo y la contraseña.';
        } elseif (strlen($correo) > 254 || filter_var($correo, FILTER_VALIDATE_EMAIL) === false) {
            http_response_code(401);
            $error = 'El correo, la contraseña o la empresa no coinciden, o el acceso está inhabilitado.';
        } else {
            $clave = $_POST['clave'];
            $claveKey = hash('sha256', $idEmpresa . "\0" . mb_strtolower($correo, 'UTF-8'));
            $fallos = $_SESSION['gestalo_fallos_acceso_personal'][$claveKey] ?? ['cantidad' => 0, 'hasta' => 0];
            if ((int) ($fallos['hasta'] ?? 0) > time()) {
                http_response_code(429);
                $error = 'No se pudo iniciar sesión. Espera unos minutos antes de volver a intentarlo.';
            } else {
                $persona = gestaloAutenticarPersonal($pdo, (int) $idEmpresa, $correo, $clave);
                if ($persona === null) {
                    $fallos['cantidad'] = (int) ($fallos['cantidad'] ?? 0) + 1;
                    if ($fallos['cantidad'] >= 5) {
                        $fallos = ['cantidad' => 0, 'hasta' => time() + 300];
                    }
                    $_SESSION['gestalo_fallos_acceso_personal'][$claveKey] = $fallos;
                    http_response_code((int) $fallos['hasta'] > time() ? 429 : 401);
                    $error = (int) $fallos['hasta'] > time()
                        ? 'No se pudo iniciar sesión. Espera unos minutos antes de volver a intentarlo.'
                        : 'El correo, la contraseña o la empresa no coinciden, o el acceso está inhabilitado.';
                } else {
                    $tokenEmpresa = $tokenEmpresa ?? gestaloCrearTokenEmpresaPortal((int) $idEmpresa);
                    unset($_SESSION['gestalo_fallos_acceso_personal'][$claveKey]);
                    gestaloIniciarSesionAutenticadaPersonal($persona);
                    $destino = (int) $persona['debeCambiarPwd'] === 1 ? 'clave.php' : 'solicitudes.php';
                    header('Location: ' . $destino . '?' . http_build_query(['empresa' => $tokenEmpresa]), true, 303);
                    exit;
                }
            }
        }
    }
} catch (InvalidArgumentException $e) {
    http_response_code(422);
    $error = $e->getMessage();
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudo autenticar al personal: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudo validar el acceso. Inténtalo más tarde.';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Portal del personal | GESTALO</title>
    <link rel="icon" type="image/png" href="../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #edf2f5; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 560px; margin: 6vh auto; padding: 28px; background: #fff; border: 1px solid #dfe7ec; border-radius: 14px; box-shadow: 0 8px 24px rgba(30,65,82,.08); }
        h1 { margin-top: 0; }
        p { line-height: 1.5; }
        label { display: block; margin-top: 16px; font-weight: 650; }
        input { width: 100%; margin-top: 7px; padding: 11px 12px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        input:focus, button:focus-visible { outline: 3px solid #77b8d5; outline-offset: 2px; }
        button { margin-top: 22px; min-height: 42px; padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 650; cursor: pointer; }
        .ayuda { color: #587080; font-size: .92rem; }
        .error { padding: 12px; border-radius: 7px; background: #fff0ef; color: #8c241d; }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 20px; } button { width: 100%; } }
    </style>
</head>
<body>
<main>
    <h1>Portal de solicitudes</h1>
    <p>Ingresa con el correo registrado en tu ficha de personal. Si tienes una contraseña temporal, el sistema te pedirá cambiarla antes de continuar.</p>
    <?php if ($error !== ''): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if (!$esEnlace && ($tokenEmpresa !== null || $tokenVista !== null)): ?>
    <form method="post" action="acceso.php?<?= $h(http_build_query($tokenVista === null ? ['empresa' => $tokenEmpresa] : ['vista' => $tokenVista])) ?>">
        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
        <?php if ($tokenVista === null): ?><input type="hidden" name="empresa" value="<?= $h($tokenEmpresa) ?>"><?php endif; ?>
        <label for="correo">Correo
            <input id="correo" name="correo" type="email" maxlength="254" autocomplete="username" required value="<?= $h($correo) ?>">
        </label>
        <label for="clave">Contraseña
            <input id="clave" name="clave" type="password" maxlength="1024" autocomplete="current-password" required>
        </label>
        <button type="submit">Iniciar sesión</button>
    </form>
    <?php endif; ?>
    <p class="ayuda">Si no tienes acceso o no recuerdas tu contraseña, comunícate con Administrador o Anfitrión de la empresa.</p>
</main>
</body>
</html>
