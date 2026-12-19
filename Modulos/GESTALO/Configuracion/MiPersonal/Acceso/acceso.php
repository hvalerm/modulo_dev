<?php
require_once __DIR__ . '/../../../Nucleo/util/db.php';
require_once __DIR__ . '/../../../Nucleo/util/consultas.php';
require_once __DIR__ . '/../../../Nucleo/util/personal_acceso.php';
require_once __DIR__ . '/../../../Nucleo/util/confirmaciones.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
$idEmpresa = (int) $empresa['id_empresa'];
$idCuenta = (int) ($_SESSION['usuario_id'] ?? 0);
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
$parametros = ['empresa' => $idEmpresa];
$idEntrada = $metodo === 'POST' ? ($_POST['idPersonal'] ?? null) : ($_GET['idPersonal'] ?? null);
$idPersonal = $idEntrada === null ? null
    : filter_var($idEntrada, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$error = '';
$mensaje = $_SESSION['gestalo_personal_acceso_mensaje'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_personal_acceso_mensaje'][$idEmpresa]);
$persona = null;
$opciones = [];

try {
    if (!cuentaPuedeAdministrarConfirmacionesGestalo(getPDO(), $idCuenta, $idEmpresa)) {
        http_response_code(403);
        exit('Solo Administrador y Anfitrión pueden configurar el acceso del personal.');
    }
    $pdo = getGestaloPDO();
    $opciones = gestaloListarPersonal($pdo, $idEmpresa);
    if ($idPersonal === false || ($metodo === 'POST' && $idPersonal === null)) {
        http_response_code(400);
        $error = 'Selecciona una persona válida.';
    } elseif ($idPersonal !== null) {
        $persona = gestaloBuscarDatosPersonal($pdo, $idEmpresa, (int) $idPersonal);
        if ($persona === null) {
            http_response_code(404);
            $error = 'El personal no existe, fue eliminado o no pertenece a esta empresa.';
        }
    }
    if ($metodo === 'POST' && $error === '') {
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
            http_response_code(403);
            $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
        } elseif (!is_string($_POST['claveTemporal'] ?? null)
            || !is_string($_POST['confirmarClave'] ?? null)) {
            http_response_code(400);
            $error = 'Las contraseñas indicadas no son válidas.';
        } else {
            gestaloEstablecerClaveTemporalPersonal(
                $pdo,
                $idEmpresa,
                (int) $idPersonal,
                $_POST['claveTemporal'],
                $_POST['confirmarClave']
            );
            $_SESSION['gestalo_personal_acceso_mensaje'][$idEmpresa] =
                'Se configuró una contraseña temporal. La persona deberá cambiarla al primer acceso.';
            header('Location: acceso.php?' . http_build_query($parametros + ['idPersonal' => $idPersonal]), true, 303);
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
    error_log('GESTALO: no se pudo configurar el acceso del personal: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudo configurar el acceso. Inténtalo más tarde.';
}
$urlPortal = '../../../Personal/Solicitudes/acceso.php?' . http_build_query(['empresa' => $idEmpresa]);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Acceso del personal | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #edf2f5; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 760px; margin: auto; padding: 28px; background: #fff; border: 1px solid #dfe7ec; border-radius: 14px; box-shadow: 0 8px 24px rgba(30,65,82,.08); }
        h1 { margin: 0; }
        .contexto { margin: 12px 0 20px; padding: 14px 16px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; }
        label { display: block; margin-top: 16px; font-weight: 650; }
        input, select { width: 100%; margin-top: 7px; padding: 11px 12px; border: 1px solid #aebdc6; border-radius: 7px; background: #fff; font: inherit; }
        input:focus, select:focus, button:focus-visible, a:focus-visible { outline: 3px solid #77b8d5; outline-offset: 2px; }
        .ayuda { display: block; margin-top: 6px; color: #587080; font-size: .9rem; font-weight: 400; }
        .acciones { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 22px; }
        button, .boton { display: inline-block; min-height: 42px; padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 650; text-decoration: none; cursor: pointer; }
        .secundario { background: #fff; border: 1px solid #aebdc6; color: #23566e; }
        .aviso { margin-top: 18px; padding: 12px; border-radius: 7px; background: #e7f4e9; color: #245c32; }
        .error { background: #fff0ef; color: #8c241d; }
        code { overflow-wrap: anywhere; }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 18px; } .acciones { flex-direction: column; } .acciones > * { text-align: center; } }
    </style>
</head>
<body>
<main>
    <p><a href="../Listar/listar.php?<?= $h(http_build_query($parametros)) ?>">GESTALO › Configuración › Mi personal</a></p>
    <h1>Acceso a solicitudes</h1>
    <p class="contexto">Configura el acceso de <strong><?= $h($empresa['nombre_empresa']) ?></strong>. El personal solo podrá presentar y consultar sus solicitudes; no podrá resolverlas ni modificar existencias.</p>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($mensaje !== ''): ?><p class="aviso" role="status"><?= $h($mensaje) ?></p><?php endif; ?>
    <label for="idPersonal">Persona
        <select id="idPersonal" name="idPersonal" form="seleccionar" required>
            <option value="">Selecciona personal habilitado o inhabilitado</option>
            <?php foreach ($opciones as $opcion): ?>
                <option value="<?= $h($opcion['idPersonal']) ?>"<?= (string) $opcion['idPersonal'] === (string) $idPersonal ? ' selected' : '' ?>>
                    <?= $h($opcion['apellidos'] . ', ' . $opcion['nombres'] . ' — ' . $opcion['tipoDocumento'] . ' ' . $opcion['numeroDocumento']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <form id="seleccionar" method="get">
        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
        <noscript><button type="submit">Cargar persona</button></noscript>
    </form>
    <?php if ($persona !== null): ?>
        <p>Correo para iniciar sesión: <strong><?= $h($persona['correo'] ?? 'No registrado') ?></strong></p>
        <?php if (is_string($persona['correo']) && $persona['correo'] !== ''): ?>
            <form method="post">
                <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                <input type="hidden" name="idPersonal" value="<?= $h($idPersonal) ?>">
                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                <label for="claveTemporal">Contraseña temporal
                    <input id="claveTemporal" name="claveTemporal" type="password" minlength="12" maxlength="72" autocomplete="new-password" required>
                    <span class="ayuda">Usa al menos 12 caracteres. La contraseña se guarda como hash y no se vuelve a mostrar.</span>
                </label>
                <label for="confirmarClave">Repite la contraseña temporal
                    <input id="confirmarClave" name="confirmarClave" type="password" minlength="12" maxlength="72" autocomplete="new-password" required>
                </label>
                <div class="acciones"><button type="submit">Definir contraseña temporal</button></div>
            </form>
        <?php else: ?>
            <p class="aviso error">Registra primero un correo único en los datos de esta persona.</p>
        <?php endif; ?>
    <?php endif; ?>
    <p>Comparte con el personal este acceso: <a href="<?= $h($urlPortal) ?>">Portal de solicitudes</a></p>
    <div class="acciones"><a class="boton secundario" href="../Listar/listar.php?<?= $h(http_build_query($parametros)) ?>">Volver al personal</a></div>
</main>
<script>
    document.getElementById('idPersonal').addEventListener('change', event => {
        if (event.target.value) document.getElementById('seleccionar').requestSubmit();
    });
</script>
</body>
</html>
