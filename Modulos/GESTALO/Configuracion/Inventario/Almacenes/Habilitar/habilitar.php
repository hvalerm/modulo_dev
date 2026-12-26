<?php
require_once __DIR__ . '/../../../../Nucleo/util/Compartidos/db.php';
require_once __DIR__ . '/../../../../Nucleo/util/Inventario/inventario.php';
require_once __DIR__ . '/../../../../Configuracion/util/interacciones.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
$idEmpresa = (int) $empresa['id_empresa'];
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Método no permitido.');
}
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
if (!is_string($_SESSION['csrf'] ?? null)) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf'];
$confirmacion = gestaloLeerDecision('almacen_habilitar', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$buscar = $_GET['buscar'] ?? '';
$estadoFiltro = $_GET['estado'] ?? '';
if (!is_string($buscar) || mb_strlen(trim($buscar), 'UTF-8') > 255
    || !is_string($estadoFiltro) || !in_array($estadoFiltro, ['', 'habilitado', 'inhabilitado'], true)) {
    http_response_code(400);
    $error = 'Los filtros de almacenes no son válidos.';
    $buscar = '';
    $estadoFiltro = '';
}
$buscar = trim($buscar);
$parametros = ['empresa' => $idEmpresa, 'buscar' => $buscar, 'estado' => $estadoFiltro];
if (($_GET['embed'] ?? null) === '1') {
    $parametros['embed'] = '1';
}
$idAlmacen = filter_var($_POST['idAlmacen'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$almacen = null;
if ($idAlmacen === false && $error === '') {
    http_response_code(400);
    $error = 'El almacén indicado no es válido.';
}
if ($confirmacion['cancelada'] && $error === '') {
    $_SESSION['gestalo_almacen_mensaje'][$idEmpresa] = 'Acción cancelada. No se realizaron cambios.';
    header('Location: ../Listar/listar.php?' . http_build_query($parametros), true, 303);
    exit;
}
if ($error === '' && (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf']))) {
    http_response_code(403);
    $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
}
if ($error === '') {
    try {
        $pdo = getGestaloPDO();
        $almacen = gestaloBuscarAlmacen($pdo, $idEmpresa, $idAlmacen);
        if ($almacen === null) {
            http_response_code(404);
            throw new DomainException('El almacén no existe o no pertenece a esta empresa.');
        }
        if (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'almacen_habilitar', $idEmpresa, $empresa['nombre_empresa'])) {
            $datosConfirmados = $confirmacion['datos'];
            $cambio = gestaloCambiarHabilitadoAlmacen(
                $pdo,
                $idEmpresa,
                $idAlmacen,
                $datosConfirmados['habilitado'] === '1',
                $confirmacion['antes']
            );
            $_SESSION['gestalo_almacen_mensaje'][$idEmpresa] = $cambio
                ? ($datosConfirmados['habilitado'] === '1' ? 'El almacén se habilitó.' : 'El almacén se inhabilitó.')
                : 'El almacén ya tenía ese estado.';
            header('Location: ../Listar/listar.php?' . http_build_query($parametros), true, 303);
            exit;
        }
    } catch (InvalidArgumentException $e) {
        http_response_code(422);
        $error = $e->getMessage();
    } catch (DomainException $e) {
        if (http_response_code() < 400) {
            http_response_code(409);
        }
        $error = $e->getMessage();
    } catch (PDOException | RuntimeException $e) {
        error_log('GESTALO: no se pudo cambiar el estado del almacén: ' . $e->getMessage());
        http_response_code(503);
        $error = 'No se pudo cambiar el estado del almacén. Inténtalo más tarde.';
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
    <title>Estado del almacén | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 760px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; }
        .empresa { padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; }
        .empresa strong { display: block; margin-top: 2px; font-size: 1.2em; }
        .aviso { padding: 12px; border-radius: 7px; background: #fff0ef; color: #8c241d; }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 20px; } }
    </style>
    <link rel="stylesheet" href="../../../../Nucleo/accesos.css">
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p>GESTALO › Configuración › Inventario › Almacenes</p>
    <h1><?= $almacen === null ? 'Cambiar estado' : ($almacen['habilitado'] === '1' ? 'Inhabilitar almacén' : 'Habilitar almacén') ?></h1>
    <p class="empresa">Administrando almacenes de <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php if ($almacen !== null): ?>
        <p><strong>Almacén:</strong> <?= $h($almacen['nombreAlmacen']) ?></p>
        <p><strong>Dirección:</strong> <?= $h($almacen['direccion'] !== '' ? $almacen['direccion'] : 'Sin dirección registrada') ?></p>
        <p><strong>Estado:</strong> <?= $almacen['habilitado'] === '1' ? 'Habilitado' : 'Inhabilitado' ?></p>
        <p>Las compras, unidades y movimientos asociados se conservan.</p>
    <?php endif; ?>
    <?php if ($error !== ''): ?><p class="aviso" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <p><a class="gestalo-volver" href="../Listar/listar.php?<?= $h(http_build_query($parametros)) ?>">Volver a almacenes</a></p>
</main>
<?php gestaloMostrarInteracciones($confirmacion); ?>
</body>
</html>
