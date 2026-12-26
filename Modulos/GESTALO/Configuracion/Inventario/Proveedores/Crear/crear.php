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
$confirmacion = gestaloLeerDecision('proveedor_crear', $idEmpresa, $csrf);
$popupCompras = ($_GET['popup'] ?? null) === 'compras';
$flujoPopup = $_GET['flujo'] ?? '';
if ($popupCompras && (!is_string($flujoPopup) || !preg_match('/\A[a-f0-9]{32}\z/', $flujoPopup))) {
    http_response_code(400);
    exit('No se pudo identificar la ventana de creación. Ábrela nuevamente desde Compras.');
}
$creacionPopup = $popupCompras ? ($_SESSION['gestalo_proveedor_popup'][$idEmpresa][$flujoPopup] ?? null) : null;
if ($popupCompras && $metodo === 'GET') {
    unset($_SESSION['gestalo_proveedor_popup'][$idEmpresa][$flujoPopup]);
}
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_proveedor_mensaje'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_proveedor_mensaje'][$idEmpresa]);
$datos = [
    'nombreProveedor' => is_string($_POST['nombreProveedor'] ?? null) ? $_POST['nombreProveedor'] : '',
    'identificacionFiscal' => is_string($_POST['identificacionFiscal'] ?? null) ? $_POST['identificacionFiscal'] : '',
    'correo' => is_string($_POST['correo'] ?? null) ? $_POST['correo'] : '',
    'telefono' => is_string($_POST['telefono'] ?? null) ? $_POST['telefono'] : '',
];
if ($metodo === 'POST' && !$confirmacion['cancelada'] && $error === '') {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
        http_response_code(403);
        $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
    } else {
        try {
            $pdo = getGestaloPDO();
            if (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'proveedor_crear', $idEmpresa, $empresa['nombre_empresa'])) {
                $datosConfirmados = $confirmacion['datos'];
                $idCreado = gestaloCrearProveedor(
                    $pdo,
                    $idEmpresa,
                    $datosConfirmados['nombreProveedor'],
                    $datosConfirmados['identificacionFiscal'],
                    $datosConfirmados['correo'],
                    $datosConfirmados['telefono']
                );
                $parametros = ['empresa' => $idEmpresa];
                if (($_GET['embed'] ?? null) === '1') {
                    $parametros['embed'] = '1';
                }
                if ($popupCompras) {
                    $_SESSION['gestalo_proveedor_popup'][$idEmpresa][$flujoPopup] = [
                        'id' => $idCreado, 'nombre' => $datosConfirmados['nombreProveedor'],
                    ];
                    $parametros['popup'] = 'compras';
                    $parametros['flujo'] = $flujoPopup;
                    header('Location: crear.php?' . http_build_query($parametros), true, 303);
                } else {
                    $_SESSION['gestalo_proveedor_mensaje'][$idEmpresa] = 'El proveedor se creó correctamente.';
                    header('Location: ../Listar/listar.php?' . http_build_query($parametros), true, 303);
                }
                exit;
            }
        } catch (InvalidArgumentException $e) {
            http_response_code(422);
            $error = $e->getMessage();
        } catch (DomainException $e) {
            http_response_code(409);
            $error = $e->getMessage();
        } catch (PDOException | RuntimeException $e) {
            error_log('GESTALO: no se pudo crear el proveedor: ' . $e->getMessage());
            http_response_code(503);
            $error = 'No se pudo crear el proveedor. Inténtalo más tarde.';
        }
    }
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
    <title>Crear proveedor | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 850px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; }
        .empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; font-weight: 600; }
        .empresa strong { font-size: 1.2em; }
        label { display: block; margin-top: 16px; font-weight: 600; }
        input { width: 100%; margin-top: 7px; padding: 11px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        button, .boton { display: inline-block; margin-top: 22px; padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; }
        .boton-volver { margin-top: 0; padding: 9px 13px; border: 1px solid #97b7c6; background: #f0f7fa; color: #17536c; }
        .boton-volver:hover { background: #dceef5; border-color: #236d8e; }
        .boton-volver:focus-visible { outline: 3px solid #236d8e; outline-offset: 3px; }
        .aviso { margin-top: 18px; padding: 12px; border-radius: 7px; }
        .error { background: #fff0ef; color: #8c241d; }
        .ayuda { color: #425563; }
        .popup-acciones { display: flex; gap: 12px; flex-wrap: wrap; }
        .popup-acciones .guardar { background: #24743b; }
        .popup-acciones .cancelar { background: #b52b2b; }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 20px; } }
    </style>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p>GESTALO › Configuración › Inventario › Proveedores</p>
    <h1>Crear proveedor</h1>
    <p class="empresa">Registrando un proveedor para <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php if ($mensaje !== ''): ?><p role="status"><?= $h($mensaje) ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($confirmacion['cancelada']): ?><p role="status">Acción cancelada. No se realizaron cambios.</p><?php endif; ?>
    <?php if (!$popupCompras): ?><p><a class="boton boton-volver" href="../Listar/listar.php?<?= $h(http_build_query($parametrosLista)) ?>">Volver a proveedores</a></p><?php endif; ?>
    <form method="post">
        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
        <?php if (isset($parametrosLista['embed'])): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
        <label for="nombreProveedor">Nombre del proveedor</label>
        <input id="nombreProveedor" name="nombreProveedor" maxlength="150" required value="<?= $h($datos['nombreProveedor']) ?>">
        <label for="identificacionFiscal">Identificación fiscal (opcional)</label>
        <input id="identificacionFiscal" name="identificacionFiscal" maxlength="40" value="<?= $h($datos['identificacionFiscal']) ?>">
        <label for="correo">Correo (opcional)</label>
        <input id="correo" name="correo" type="email" maxlength="254" autocomplete="email" value="<?= $h($datos['correo']) ?>">
        <label for="telefono">Teléfono (opcional)</label>
        <input id="telefono" name="telefono" type="tel" maxlength="30" autocomplete="tel" value="<?= $h($datos['telefono']) ?>">
        <p class="ayuda">Los datos de contacto te ayudan a reconocer y localizar a quienes abastecen a tu empresa. Las compras se administrarán en otro acceso.</p>
        <?php if ($popupCompras): ?>
            <div class="popup-acciones"><button class="guardar" type="submit">Guardar</button><button class="cancelar" type="button" id="cancelar-popup">Cancelar</button></div>
        <?php else: ?>
            <button type="submit">Crear proveedor</button>
        <?php endif; ?>
    </form>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
<?php if ($popupCompras): ?>
<?php if ($metodo === 'GET' && is_array($creacionPopup)
    && is_int($creacionPopup['id'] ?? null) && $creacionPopup['id'] > 0
    && is_string($creacionPopup['nombre'] ?? null) && $creacionPopup['nombre'] !== ''): ?>
<div id="proveedor-creado" hidden data-id="<?= $h($creacionPopup['id']) ?>" data-nombre="<?= $h($creacionPopup['nombre']) ?>"></div>
<?php endif; ?>
<script>
document.getElementById('cancelar-popup').addEventListener('click', () => {
    window.parent.postMessage({tipo: 'gestalo-proveedor-cancelar', empresa: <?= $idEmpresa ?>}, window.location.origin);
});
const proveedorCreado = document.getElementById('proveedor-creado');
if (proveedorCreado) {
    window.parent.postMessage({
        tipo: 'gestalo-proveedor-creado', empresa: <?= $idEmpresa ?>,
        id: Number(proveedorCreado.dataset.id), nombre: proveedorCreado.dataset.nombre,
    }, window.location.origin);
}
</script>
<?php endif; ?>
</body>
</html>
