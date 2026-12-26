<?php
require_once __DIR__ . '/../../../Nucleo/util/Compartidos/db.php';
require_once __DIR__ . '/../../../Nucleo/util/Compartidos/consultas.php';
require_once __DIR__ . '/../../util/interacciones.php';
require_once __DIR__ . '/../../util/documento.php';
require_once __DIR__ . '/../../util/nacionalidad.php';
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
$confirmacion = gestaloLeerDecision('huesped_crear', $idEmpresa, $_SESSION['csrf']);
$popupReserva = ($_GET['popup'] ?? null) === 'reserva';
$flujoPopup = $_GET['flujo'] ?? '';
if ($popupReserva && (!is_string($flujoPopup) || !preg_match('/\A[a-f0-9]{32}\z/', $flujoPopup))) {
    http_response_code(400);
    exit('No se pudo identificar la ventana de creación. Ábrela nuevamente desde la reserva.');
}
$creacionPopup = $popupReserva ? ($_SESSION['gestalo_huesped_popup'][$idEmpresa][$flujoPopup] ?? null) : null;
if ($popupReserva && $metodo === 'GET') {
    unset($_SESSION['gestalo_huesped_popup'][$idEmpresa][$flujoPopup]);
}
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_huesped_creado'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_huesped_creado'][$idEmpresa]);
$campos = ['nombres', 'apellidos', 'tipoDocumento', 'numeroDocumento',
    'fechaNacimiento', 'nacionalidad', 'telefono', 'correo', 'direccion'];
$datos = [];
foreach ($campos as $campo) {
    $datos[$campo] = is_string($_POST[$campo] ?? null) ? $_POST[$campo] : '';
}

if ($metodo === 'POST' && !$confirmacion['cancelada'] && $error === '') {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
        http_response_code(403);
        $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
    } else {
        try {
            $pdo = getGestaloPDO();
            if (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'huesped_crear', $idEmpresa, $empresa['nombre_empresa'])) {
                if (!$confirmacion['sinCambios']) {
                    $datosValidados = gestaloValidarDatosHuesped(
                        $idEmpresa, $datos['nombres'], $datos['apellidos'], $datos['tipoDocumento'],
                        $datos['numeroDocumento'], $datos['fechaNacimiento'],
                        $datos['nacionalidad'], $datos['telefono'], $datos['correo'], $datos['direccion']
                    );
                    $idCreado = gestaloCrearHuesped($pdo, $idEmpresa, $datosValidados);
                }
                $parametros = ['empresa' => $idEmpresa];
                if (($_GET['embed'] ?? null) === '1') {
                    $parametros['embed'] = '1';
                }
                if ($popupReserva && !$confirmacion['sinCambios']) {
                    $_SESSION['gestalo_huesped_popup'][$idEmpresa][$flujoPopup] = [
                        'id' => $idCreado, 'nombres' => $datosValidados['nombres'],
                        'apellidos' => $datosValidados['apellidos'], 'tipoDocumento' => $datosValidados['tipoDocumento'],
                        'numeroDocumento' => $datosValidados['numeroDocumento'],
                    ];
                    $parametros['popup'] = 'reserva';
                    $parametros['flujo'] = $flujoPopup;
                } else {
                    $_SESSION['gestalo_huesped_creado'][$idEmpresa] = 'El huésped se creó correctamente.';
                }
                header('Location: crear.php?' . http_build_query($parametros), true, 303);
                exit;
            }
        } catch (InvalidArgumentException $e) {
            http_response_code(422);
            $error = $e->getMessage();
        } catch (DomainException $e) {
            http_response_code(409);
            $error = $e->getMessage();
        } catch (PDOException | RuntimeException $e) {
            error_log('GESTALO: no se pudo crear el huésped: ' . $e->getMessage());
            http_response_code(503);
            $error = 'No se pudo crear el huésped. Inténtalo más tarde.';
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
    <title>Crear huésped | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 850px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; }
        .contexto-empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; color: #123f57; font-size: 1.05rem; font-weight: 600; }
        .contexto-empresa strong { font-size: 1.2em; }
        .cuadricula { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
        label { display: block; margin-top: 12px; font-weight: 600; }
        input, textarea { width: 100%; margin-top: 7px; padding: 11px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        textarea { min-height: 90px; resize: vertical; }
        button { margin-top: 22px; padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        .aviso { margin-top: 18px; padding: 12px; border-radius: 7px; }
        .error { background: #fff0ef; color: #8c241d; }
        .popup-acciones { display: flex; gap: 12px; flex-wrap: wrap; }
        .popup-acciones .guardar { background: #24743b; }
        .popup-acciones .retroceder { background: #b52b2b; }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 20px; } .cuadricula { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p>GESTALO › Configuración › Mis huéspedes</p>
    <h1>Crear huésped</h1>
    <p class="contexto-empresa">Creando huésped para empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <form method="post">
        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
        <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
        <div class="cuadricula">
            <label>Nombres<input name="nombres" maxlength="100" required value="<?= $h($datos['nombres']) ?>"></label>
            <label>Apellidos<input name="apellidos" maxlength="100" required value="<?= $h($datos['apellidos']) ?>"></label>
            <?php gestaloCamposDocumento($datos['tipoDocumento'], $datos['numeroDocumento']); ?>
            <?php gestaloCamposNacionalidadNacimiento($datos['nacionalidad'], $datos['fechaNacimiento']); ?>
            <label>Teléfono (opcional)<input name="telefono" type="tel" maxlength="30" placeholder="+51 999 123 456" value="<?= $h($datos['telefono']) ?>"><span class="ayuda">Si lo indicas, incluye + y el código de país.</span></label>
            <label>Correo<input name="correo" type="email" maxlength="254" value="<?= $h($datos['correo']) ?>"></label>
        </div>
        <label>Dirección<textarea name="direccion" maxlength="255"><?= $h($datos['direccion']) ?></textarea></label>
        <?php if ($popupReserva): ?>
            <div class="popup-acciones"><button class="guardar" type="submit">Guardar</button><button class="retroceder" type="button" id="retroceder-popup">Retroceder</button></div>
        <?php else: ?>
            <button type="submit">Crear huésped</button>
        <?php endif; ?>
    </form>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $mensaje); ?>
<?php if ($popupReserva): ?>
<?php if ($metodo === 'GET' && is_array($creacionPopup)): ?>
<script type="application/json" id="huesped-creado"><?= json_encode($creacionPopup, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
<?php endif; ?>
<script>
document.getElementById('retroceder-popup').addEventListener('click', () => {
    window.parent.postMessage({tipo: 'gestalo-huesped-retroceder', empresa: <?= $idEmpresa ?>, flujo: <?= json_encode($flujoPopup, JSON_THROW_ON_ERROR) ?>}, window.location.origin);
});
const creado = document.getElementById('huesped-creado');
if (creado) {
    window.parent.postMessage({tipo: 'gestalo-huesped-creado', empresa: <?= $idEmpresa ?>, flujo: <?= json_encode($flujoPopup, JSON_THROW_ON_ERROR) ?>, huesped: JSON.parse(creado.textContent)}, window.location.origin);
}
</script>
<?php endif; ?>
</body>
</html>
