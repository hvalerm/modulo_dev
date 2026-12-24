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
$confirmacion = gestaloLeerDecision('almacen_crear', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_almacen_mensaje'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_almacen_mensaje'][$idEmpresa]);
$datos = [
    'nombreAlmacen' => is_string($_POST['nombreAlmacen'] ?? null) ? $_POST['nombreAlmacen'] : '',
    'direccion' => is_string($_POST['direccion'] ?? null) ? $_POST['direccion'] : '',
    'idInmueble' => is_string($_POST['idInmueble'] ?? null) ? $_POST['idInmueble'] : '',
];
$esInmueble = ($_POST['esInmueble'] ?? null) === '1';
$inmuebles = [];
try {
    $inmuebles = gestaloListarInmuebles(getGestaloPDO(), $idEmpresa);
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudieron cargar los inmuebles para el almacén: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudieron cargar los inmuebles. Inténtalo más tarde.';
}
if ($metodo === 'POST' && !$confirmacion['cancelada'] && $error === '') {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
        http_response_code(403);
        $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
    } elseif (!isset($_POST['actualizarVista'])) {
        try {
            $pdo = getGestaloPDO();
            if (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'almacen_crear', $idEmpresa, $empresa['nombre_empresa'])) {
                $datosConfirmados = $confirmacion['datos'];
                gestaloCrearAlmacen($pdo, $idEmpresa, $datosConfirmados['nombreAlmacen'], $datosConfirmados['direccion'],
                    $datosConfirmados['idInmueble'] === null ? null : (int) $datosConfirmados['idInmueble']);
                $_SESSION['gestalo_almacen_mensaje'][$idEmpresa] = 'El almacén se creó correctamente.';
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
            error_log('GESTALO: no se pudo crear el almacén: ' . $e->getMessage());
            http_response_code(503);
            $error = 'No se pudo crear el almacén. Inténtalo más tarde.';
        }
    }
}
$inmuebleSeleccionado = null;
if ($esInmueble) {
    foreach ($inmuebles as $inmueble) {
        if ((string) $inmueble['idInmueble'] === $datos['idInmueble']) {
            $inmuebleSeleccionado = $inmueble;
            break;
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
    <title>Crear almacén | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 850px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; }
        .empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; font-weight: 600; }
        .empresa strong { font-size: 1.2em; }
        label { display: block; margin-top: 16px; font-weight: 600; }
        input, textarea, select { width: 100%; margin-top: 7px; padding: 11px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        .opcion-inmueble { display: flex; align-items: center; gap: 9px; }
        .opcion-inmueble input { width: auto; margin: 0; }
        .datos-ubicacion p { margin: 16px 0 0; overflow-wrap: anywhere; }
        button, .boton { display: inline-block; margin-top: 22px; padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; }
        .boton-volver { margin-top: 0; padding: 9px 13px; border: 1px solid #97b7c6; background: #f0f7fa; color: #17536c; }
        .boton-volver:hover { background: #dceef5; border-color: #236d8e; }
        .boton-volver:focus-visible { outline: 3px solid #236d8e; outline-offset: 3px; }
        .aviso { margin-top: 18px; padding: 12px; border-radius: 7px; }
        .error { background: #fff0ef; color: #8c241d; }
        .ayuda { color: #425563; }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 20px; } }
    </style>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p>GESTALO › Configuración › Inventario › Almacenes</p>
    <h1>Crear almacén</h1>
    <p class="empresa">Registrando un almacén para <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php if ($mensaje !== ''): ?><p role="status"><?= $h($mensaje) ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($confirmacion['cancelada']): ?><p role="status">Acción cancelada. No se realizaron cambios.</p><?php endif; ?>
    <p><a class="boton boton-volver" href="../Listar/listar.php?<?= $h(http_build_query($parametrosLista)) ?>">Volver a almacenes</a></p>
    <form method="post">
        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
        <?php if (isset($parametrosLista['embed'])): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
        <label class="opcion-inmueble" for="esInmueble">
            <input id="esInmueble" type="checkbox" name="esInmueble" value="1"<?= $esInmueble ? ' checked' : '' ?>>
            El almacén es un inmueble
        </label>
        <div id="almacen-independiente"<?= $esInmueble ? ' hidden' : '' ?>>
            <p><strong>Ubicación:</strong> Almacén independiente</p>
            <label for="nombreAlmacen">Nombre del almacén</label>
            <input id="nombreAlmacen" name="nombreAlmacen" maxlength="100" value="<?= $h($datos['nombreAlmacen']) ?>"<?= $esInmueble ? ' disabled' : ' required' ?>>
            <label for="direccion">Dirección (opcional)</label>
            <input id="direccion" name="direccion" maxlength="255" value="<?= $h($datos['direccion']) ?>"<?= $esInmueble ? ' disabled' : '' ?>>
        </div>
        <div id="almacen-inmueble"<?= $esInmueble ? '' : ' hidden' ?>>
            <label for="idInmueble">Inmueble como almacén</label>
            <select id="idInmueble" name="idInmueble"<?= $esInmueble ? ' required' : ' disabled' ?>>
                <option value="">Selecciona un inmueble</option>
                <?php foreach ($inmuebles as $inmueble): ?>
                    <option value="<?= $h($inmueble['idInmueble']) ?>"
                        data-nombre="<?= $h($inmueble['nombreInmueble']) ?>"
                        data-direccion="<?= $h($inmueble['direccionInmueble']) ?>"<?= (string) $inmueble['idInmueble'] === $datos['idInmueble'] ? ' selected' : '' ?>>
                        <?= $h($inmueble['nombreInmueble'] . ((int) $inmueble['habilitado'] === 1 ? '' : ' — Inhabilitado')) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <div class="datos-ubicacion" id="datos-inmueble"<?= $inmuebleSeleccionado === null ? ' hidden' : '' ?> aria-live="polite">
                <p><strong>Ubicación:</strong> En inmueble</p>
                <p><strong>Nombre del almacén:</strong> <span id="nombre-inmueble"><?= $h($inmuebleSeleccionado['nombreInmueble'] ?? '') ?></span></p>
                <p><strong>Dirección:</strong> <span id="direccion-inmueble"><?= $h($inmuebleSeleccionado['direccionInmueble'] ?? '') ?></span></p>
            </div>
        </div>
        <noscript><button type="submit" name="actualizarVista" value="1" formnovalidate>Actualizar selección</button></noscript>
        <button type="submit">Crear almacén</button>
    </form>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
<script>
(() => {
    const opcion = document.getElementById('esInmueble');
    const independiente = document.getElementById('almacen-independiente');
    const inmueble = document.getElementById('almacen-inmueble');
    const nombre = document.getElementById('nombreAlmacen');
    const direccion = document.getElementById('direccion');
    const selector = document.getElementById('idInmueble');
    const detalles = document.getElementById('datos-inmueble');
    const nombreInmueble = document.getElementById('nombre-inmueble');
    const direccionInmueble = document.getElementById('direccion-inmueble');
    function actualizar() {
        const seleccionado = selector.selectedOptions[0];
        independiente.hidden = opcion.checked;
        inmueble.hidden = !opcion.checked;
        nombre.disabled = opcion.checked;
        nombre.required = !opcion.checked;
        direccion.disabled = opcion.checked;
        selector.disabled = !opcion.checked;
        selector.required = opcion.checked;
        detalles.hidden = !opcion.checked || !selector.value;
        nombreInmueble.textContent = selector.value ? seleccionado.dataset.nombre : '';
        direccionInmueble.textContent = selector.value ? seleccionado.dataset.direccion : '';
    }
    opcion.addEventListener('change', actualizar);
    selector.addEventListener('change', actualizar);
    actualizar();
})();
</script>
</body>
</html>
