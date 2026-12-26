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
$confirmacion = gestaloLeerDecision('articulo_crear', $idEmpresa, $csrf);
$popupAcciones = ($_GET['popup'] ?? null) === 'acciones';
$creacionPopup = $popupAcciones ? ($_SESSION['gestalo_articulo_popup'][$idEmpresa] ?? null) : null;
if ($popupAcciones && $metodo === 'GET') {
    unset($_SESSION['gestalo_articulo_popup'][$idEmpresa]);
}
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_articulo_mensaje'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_articulo_mensaje'][$idEmpresa]);
$volverOperaciones = ($_GET['return'] ?? null) === 'operaciones';
$datos = [
    'idCategoria' => is_string($_POST['idCategoria'] ?? null) ? $_POST['idCategoria']
        : ($popupAcciones && is_string($_GET['idCategoria'] ?? null) ? $_GET['idCategoria'] : ''),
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
            $idCreado = gestaloCrearArticulo(
                $pdo,
                $idEmpresa,
                (int) $datosConfirmados['idCategoria'],
                $datosConfirmados['nombreArticulo'],
                $datosConfirmados['descripcion'],
                $datosConfirmados['requiereVencimiento']
            );
            $parametros = ['empresa' => $idEmpresa];
            if (($_GET['embed'] ?? null) === '1') {
                $parametros['embed'] = '1';
            }
            if ($popupAcciones) {
                $_SESSION['gestalo_articulo_popup'][$idEmpresa] = [
                    'categoria' => (int) $datosConfirmados['idCategoria'], 'articulo' => $idCreado,
                ];
                $_SESSION['gestalo_movimiento_mensaje'][$idEmpresa] = 'El artículo se creó correctamente. Ya puedes ordenar una compra para registrar sus unidades.';
                $parametros['popup'] = 'acciones';
                header('Location: crear.php?' . http_build_query($parametros), true, 303);
            } elseif ($volverOperaciones) {
                $_SESSION['gestalo_articulo_mensaje'][$idEmpresa] = 'El artículo se creó correctamente.';
                $_SESSION['gestalo_movimiento_mensaje'][$idEmpresa] = 'El artículo se creó correctamente. Ya puedes ordenar una compra para registrar sus unidades.';
                header('Location: ../../../../Inventario/RegistrarMovimiento/registrarmovimiento.php?' . http_build_query($parametros), true, 303);
            } else {
                $_SESSION['gestalo_articulo_mensaje'][$idEmpresa] = 'El artículo se creó correctamente.';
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
        .boton-volver { margin-top: 0; padding: 9px 13px; border: 1px solid #97b7c6; background: #f0f7fa; color: #17536c; }
        .boton-volver:hover { background: #dceef5; border-color: #236d8e; }
        .boton-volver:focus-visible { outline: 3px solid #236d8e; outline-offset: 3px; }
        .selector-categoria { display: flex; gap: 8px; align-items: end; }
        .selector-categoria select { flex: 1; min-width: 0; }
        .crear-categoria { display: inline-flex; flex: 0 0 43px; width: 43px; height: 43px; align-items: center; justify-content: center; border: 1px solid #176283; border-radius: 8px; background: #e8f4f9; color: #17536c; font-size: 1.65rem; line-height: 1; font-weight: 600; text-decoration: none; }
        .crear-categoria:hover { background: #d3ebf5; }
        .crear-categoria:focus-visible { outline: 3px solid #236d8e; outline-offset: 3px; }
        .dialogo-categoria { width: min(760px, calc(100% - 24px)); max-width: none; height: min(800px, calc(100dvh - 24px)); max-height: none; padding: 0; border: 0; border-radius: 12px; box-shadow: 0 16px 48px #102d3b66; }
        .dialogo-categoria::backdrop { background: #102d3bb3; }
        .dialogo-categoria-encabezado { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 18px; border-bottom: 1px solid #d8e0e5; }
        .dialogo-categoria-encabezado h2 { margin: 0; font-size: 1.1rem; }
        .dialogo-categoria-encabezado button { margin: 0; padding: 5px 10px; background: #e8f0f3; color: #244b5d; font-size: 1.25rem; }
        .dialogo-categoria iframe { display: block; width: 100%; height: calc(100% - 58px); border: 0; }
        button:disabled { opacity: .6; cursor: not-allowed; }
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
    <p>GESTALO › Configuración › Inventario › Artículos</p>
    <h1>Crear artículo</h1>
    <p class="empresa">Registrando un artículo para <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($confirmacion['cancelada']): ?><p role="status">Acción cancelada. No se realizaron cambios.</p><?php endif; ?>
    <?php if (!$popupAcciones): ?><p>
        <?php if ($volverOperaciones): ?>
            <a class="boton boton-volver" href="../../../../Inventario/RegistrarMovimiento/registrarmovimiento.php?<?= $h(http_build_query($parametrosLista)) ?>">Volver a operaciones</a>
        <?php else: ?>
            <a class="boton boton-volver" href="../Listar/listar.php?<?= $h(http_build_query($parametrosLista)) ?>">Volver a artículos</a>
        <?php endif; ?>
    </p><?php endif; ?>
    <?php if (!$categorias): ?>
        <p id="sin-categorias">No hay categorías habilitadas. Habilita una categoría o crea una antes de registrar artículos.</p>
        <p><a class="boton" href="../../Categorias/Listar/listar.php?<?= $h(http_build_query($parametrosLista)) ?>">Administrar categorías</a></p>
    <?php endif; ?>
        <form method="post">
            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
            <?php if (isset($parametrosLista['embed'])): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
            <?php if ($volverOperaciones): ?><input type="hidden" name="return" value="operaciones"><?php endif; ?>
            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
            <label for="idCategoria">Categoría</label>
            <div class="selector-categoria">
            <select id="idCategoria" name="idCategoria" required>
                <option value="">Selecciona una categoría habilitada</option>
                <?php foreach ($categorias as $categoria): ?>
                    <option value="<?= $h($categoria['idCategoria']) ?>"<?= (string) $categoria['idCategoria'] === $datos['idCategoria'] ? ' selected' : '' ?>>
                        <?= $h($categoria['nombreCategoria'] . ' — ' . gestaloEtiquetaTipoArticulo((string) $categoria['tipoArticulo'])) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <a class="crear-categoria" id="crear-categoria" aria-label="Crear categoría" title="Crear categoría" target="_blank" rel="noopener" href="../../Categorias/Crear/crear.php?<?= $h(http_build_query($parametrosLista)) ?>">+</a>
            </div>
            <p class="ayuda" id="estado-categoria" role="status"></p>
            <noscript><p class="ayuda">La categoría se creará en otra pestaña. Para actualizar la lista debes recargar esta página; copia antes los datos que hayas escrito.</p></noscript>
            <label for="nombreArticulo">Nombre del artículo</label>
            <input id="nombreArticulo" name="nombreArticulo" maxlength="150" required value="<?= $h($datos['nombreArticulo']) ?>">
            <label for="descripcion">Descripción (opcional)</label>
            <textarea id="descripcion" name="descripcion" maxlength="1000"><?= $h($datos['descripcion']) ?></textarea>
            <label class="check">
                <input type="checkbox" name="requiereVencimiento" value="1"<?= $datos['requiereVencimiento'] ? ' checked' : '' ?>>
                <span>Este artículo requiere registrar fecha de vencimiento al recibirlo (por ejemplo, productos de limpieza o alimentos).</span>
            </label>
            <p class="ayuda">Los artículos no registran aquí precio ni existencias; el inventario se controlará después mediante recepciones y movimientos.</p>
            <?php if ($popupAcciones): ?>
                <div class="popup-acciones"><button class="guardar" type="submit">Guardar</button><button class="cancelar" type="button" id="cancelar-popup">Cancelar</button></div>
            <?php else: ?>
                <button type="submit">Crear artículo</button>
            <?php endif; ?>
        </form>
    <dialog class="dialogo-categoria" id="dialogo-categoria" aria-labelledby="titulo-dialogo-categoria" data-empresa="<?= $h($idEmpresa) ?>">
        <div class="dialogo-categoria-encabezado"><h2 id="titulo-dialogo-categoria">Crear categoría</h2><button type="button" id="cerrar-dialogo-categoria" aria-label="Cerrar ventana">×</button></div>
        <iframe id="formulario-categoria" title="Formulario para crear categoría"></iframe>
    </dialog>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
<script>
(() => {
    const enlace = document.getElementById('crear-categoria');
    const dialogo = document.getElementById('dialogo-categoria');
    const marco = document.getElementById('formulario-categoria');
    const selector = document.getElementById('idCategoria');
    const estado = document.getElementById('estado-categoria');
    enlace.addEventListener('click', evento => {
        if (typeof dialogo.showModal !== 'function' || typeof window.crypto?.getRandomValues !== 'function') {
            estado.textContent = 'Se abrirá otra pestaña. Para actualizar las categorías tendrás que recargar; copia antes los datos que hayas escrito.';
            return;
        }
        evento.preventDefault();
        const destino = new URL(enlace.href, window.location.href);
        destino.searchParams.set('popup', 'articulo');
        const flujo = Array.from(window.crypto.getRandomValues(new Uint8Array(16)),
            byte => byte.toString(16).padStart(2, '0')).join('');
        destino.searchParams.set('flujo', flujo);
        marco.src = destino.href;
        dialogo.showModal();
    });
    document.getElementById('cerrar-dialogo-categoria').addEventListener('click', () => dialogo.close());
    dialogo.addEventListener('close', () => marco.removeAttribute('src'));
    window.addEventListener('message', evento => {
        if (evento.origin !== window.location.origin || evento.source !== marco.contentWindow
            || !evento.data || String(evento.data.empresa) !== dialogo.dataset.empresa) return;
        if (evento.data.tipo === 'gestalo-categoria-articulo-cancelar') {
            dialogo.close();
            return;
        }
        if (evento.data.tipo !== 'gestalo-categoria-articulo-creada'
            || !Number.isSafeInteger(evento.data.id) || evento.data.id < 1
            || typeof evento.data.nombre !== 'string' || !evento.data.nombre.trim()
            || !['consumible', 'duradero'].includes(evento.data.tipoArticulo)) return;
        const valor = String(evento.data.id);
        let opcion = Array.from(selector.options).find(item => item.value === valor);
        if (!opcion) {
            opcion = document.createElement('option');
            opcion.value = valor;
            selector.appendChild(opcion);
        }
        opcion.textContent = evento.data.nombre + ' — ' + (evento.data.tipoArticulo === 'consumible' ? 'Consumible' : 'Duradero');
        selector.value = valor;
        const aviso = document.getElementById('sin-categorias');
        if (aviso) aviso.hidden = true;
        estado.textContent = 'Categoría creada y seleccionada. Los datos del artículo se conservan.';
        dialogo.close();
    });
})();
</script>
<?php if ($popupAcciones): ?>
<script>
document.getElementById('cancelar-popup').addEventListener('click', () => {
    window.parent.postMessage({tipo: 'gestalo-popup-cancelar', empresa: <?= $idEmpresa ?>}, window.location.origin);
});
<?php if ($metodo === 'GET' && is_array($creacionPopup)
    && is_int($creacionPopup['categoria'] ?? null) && $creacionPopup['categoria'] > 0
    && is_int($creacionPopup['articulo'] ?? null) && $creacionPopup['articulo'] > 0): ?>
window.parent.postMessage({tipo: 'gestalo-popup-creado', empresa: <?= $idEmpresa ?>, categoria: <?= $creacionPopup['categoria'] ?>, articulo: <?= $creacionPopup['articulo'] ?>}, window.location.origin);
<?php endif; ?>
</script>
<?php endif; ?>
</body>
</html>
