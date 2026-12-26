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
$confirmacion = gestaloLeerDecision('almacen_actualizar', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$entradaId = $metodo === 'POST' ? ($_POST['idAlmacen'] ?? null) : ($_GET['idAlmacen'] ?? null);
$idAlmacen = $entradaId === null ? null : filter_var($entradaId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (($idAlmacen === false || ($metodo === 'POST' && $idAlmacen === null)) && $error === '') {
    http_response_code(400);
    $error = 'El almacén indicado no es válido.';
}
$buscar = $_GET['buscar'] ?? '';
$estado = $_GET['estado'] ?? '';
if (!is_string($buscar) || mb_strlen(trim($buscar), 'UTF-8') > 255
    || !is_string($estado) || !in_array($estado, ['', 'habilitado', 'inhabilitado'], true)) {
    http_response_code(400);
    $error = 'Los filtros de almacenes no son válidos.';
    $buscar = '';
    $estado = '';
}
$buscar = trim($buscar);
$parametrosRegreso = ['empresa' => $idEmpresa, 'buscar' => $buscar, 'estado' => $estado];
if (($_GET['embed'] ?? null) === '1') {
    $parametrosRegreso['embed'] = '1';
}
$almacenes = [];
$inmuebles = [];
$almacen = null;
$datos = ['nombreAlmacen' => '', 'direccion' => ''];
try {
    $pdo = getGestaloPDO();
    $almacenes = gestaloListarAlmacenes($pdo, $idEmpresa);
    $inmuebles = gestaloListarInmuebles($pdo, $idEmpresa);
    if ($idAlmacen !== null && $idAlmacen !== false) {
        $almacen = gestaloBuscarAlmacen($pdo, $idEmpresa, $idAlmacen);
        if ($almacen === null && $error === '') {
            http_response_code(404);
            $error = 'El almacén no existe o no pertenece a esta empresa.';
        }
    }
    if ($almacen !== null) {
        $datos = $almacen;
        if ($metodo === 'POST') {
            foreach (['nombreAlmacen', 'direccion', 'idInmueble'] as $campo) {
                if (is_string($_POST[$campo] ?? null)) {
                    $datos[$campo] = $_POST[$campo];
                }
            }
        }
    }
    if ($metodo === 'POST' && $almacen !== null && !$confirmacion['cancelada'] && $error === '') {
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
            http_response_code(403);
            $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
        } elseif (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'almacen_actualizar', $idEmpresa, $empresa['nombre_empresa'])) {
            $datosConfirmados = $confirmacion['datos'];
            $cambio = gestaloActualizarAlmacen(
                $pdo,
                $idEmpresa,
                $idAlmacen,
                $datosConfirmados['nombreAlmacen'],
                $datosConfirmados['direccion'],
                $confirmacion['antes'],
                $datosConfirmados['idInmueble'] === null ? null : (int) $datosConfirmados['idInmueble']
            );
            $_SESSION['gestalo_almacen_mensaje'][$idEmpresa] = $cambio
                ? 'Los datos del almacén se actualizaron correctamente.' : 'No hay cambios que guardar.';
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
    error_log('GESTALO: no se pudo cargar o actualizar el almacén: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudo cargar o actualizar el almacén. Inténtalo más tarde.';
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
    <title>Actualizar almacén | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 850px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; }
        .empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; font-weight: 600; }
        .empresa strong { font-size: 1.2em; }
        label { display: block; margin-top: 16px; font-weight: 600; }
        input, select { width: 100%; margin-top: 7px; padding: 11px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        input[type="search"] { border-style: dotted; }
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
    <p>GESTALO › Configuración › Inventario › Almacenes</p>
    <h1>Actualizar almacén</h1>
    <p class="empresa">Editando almacenes de <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($confirmacion['cancelada']): ?><p role="status">Acción cancelada. No se realizaron cambios.</p><?php endif; ?>
    <p><a class="gestalo-volver" href="../Listar/listar.php?<?= $h(http_build_query($parametrosRegreso)) ?>">Volver a almacenes</a></p>
    <form method="get">
        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
        <?php if (isset($parametrosRegreso['embed'])): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
        <?php if ($buscar !== ''): ?><input type="hidden" name="buscar" value="<?= $h($buscar) ?>"><?php endif; ?>
        <?php if ($estado !== ''): ?><input type="hidden" name="estado" value="<?= $h($estado) ?>"><?php endif; ?>
        <label for="idAlmacen">Almacén</label>
        <select id="idAlmacen" name="idAlmacen" required>
            <option value="">Selecciona un almacén</option>
            <?php foreach ($almacenes as $opcion): ?>
                <option value="<?= $h($opcion['idAlmacen']) ?>"<?= (int) $opcion['idAlmacen'] === (int) $idAlmacen ? ' selected' : '' ?>>
                    <?= $h($opcion['nombreAlmacen'] . ((int) $opcion['habilitado'] === 1 ? '' : ' — Inhabilitado')) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <noscript><button type="submit">Cargar almacén</button></noscript>
    </form>
    <?php if ($almacen !== null): ?>
        <form method="post">
            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
            <input type="hidden" name="idAlmacen" value="<?= $h($idAlmacen) ?>">
            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
            <label for="idInmueble">Ubicación</label>
            <select id="idInmueble" name="idInmueble">
                <option value="">Almacén independiente</option>
                <?php if (($almacen['idInmueble'] ?? null) !== null
                    && !in_array((string) $almacen['idInmueble'], array_map('strval', array_column($inmuebles, 'idInmueble')), true)): ?>
                    <option value="<?= $h($almacen['idInmueble']) ?>"<?= (string) $almacen['idInmueble'] === (string) ($datos['idInmueble'] ?? '') ? ' selected' : '' ?>>Conservar ubicación actual no disponible</option>
                <?php endif; ?>
                <?php foreach ($inmuebles as $inmueble): ?>
                    <option value="<?= $h($inmueble['idInmueble']) ?>"<?= (string) $inmueble['idInmueble'] === (string) ($datos['idInmueble'] ?? '') ? ' selected' : '' ?>>
                        <?= $h($inmueble['nombreInmueble'] . ((int) $inmueble['habilitado'] === 1 ? '' : ' — Inhabilitado')) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <label for="nombreAlmacen">Nombre del almacén independiente</label>
            <input id="nombreAlmacen" name="nombreAlmacen" maxlength="100" value="<?= $h($datos['nombreAlmacen']) ?>">
            <label for="direccion">Dirección (opcional)</label>
            <input id="direccion" name="direccion" maxlength="255" value="<?= $h($datos['direccion']) ?>">
            <p class="ayuda">El inmueble y su almacén forman una sola ubicación. La primera asociación incluye el historial anterior; después no podrá cambiarse si existen unidades, compras o movimientos. Los registros históricos no se modifican.</p>
            <button type="submit">Guardar cambios</button>
        </form>
    <?php elseif (!$almacenes && $error === ''): ?>
        <p>Esta empresa todavía no tiene almacenes.</p>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion); ?>
<script>
    const selectorAlmacen = document.getElementById('idAlmacen');
    selectorAlmacen.addEventListener('change', () => {
        if (selectorAlmacen.value !== '') selectorAlmacen.form.requestSubmit();
    });
</script>
</body>
</html>
