<?php
require_once __DIR__ . '/../../../Nucleo/util/db.php';
require_once __DIR__ . '/../../../Nucleo/util/confirmaciones.php';
require_once __DIR__ . '/../../../Nucleo/util/personal_acceso.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';
require_once gestaloDirectorioUtil() . '/BaseDatos/db.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
$idEmpresa = (int) $empresa['id_empresa'];
try {
    if (!cuentaPuedeAdministrarConfirmacionesGestalo(getPDO(), (int) $_SESSION['usuario_id'], $idEmpresa)) {
        http_response_code(403);
        exit('Solo Administrador y Anfitrion pueden cambiar esta preferencia.');
    }
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudo validar el cargo para configurar confirmaciones: ' . $e->getMessage());
    http_response_code(503);
    exit('No se pudo validar el permiso. Inténtalo más tarde.');
}

$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($metodo !== 'GET' && $metodo !== 'POST') {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Método no permitido.');
}
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
if (!is_string($_SESSION['csrf'] ?? null)) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf'];
$error = '';
$configuracionDisponible = true;
$vigenciaEnlacePersonal = 48;
$monedaPreferida = null;
$empresasMoneda = [];
$mensaje = $_SESSION['gestalo_preferencia_confirmaciones'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_preferencia_confirmaciones'][$idEmpresa]);
$advertencia = $_SESSION['gestalo_preferencia_vigencia'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_preferencia_vigencia'][$idEmpresa]);
$parametros = ['empresa' => $idEmpresa];
if (($_GET['embed'] ?? null) === '1') {
    $parametros['embed'] = '1';
}

try {
    $pdo = getGestaloPDO();
    $confirmarAcciones = gestaloConfirmacionesHabilitadas($pdo, $idEmpresa);
    $vigenciaEnlacePersonal = gestaloVigenciaEnlacePersonal($pdo, $idEmpresa);
    $monedaPreferida = gestaloMonedaPreferida($pdo, $idEmpresa);
    $catalogoMonedas = gestaloMonedas();
    $central = getPDO();
    $modulo = $central->prepare(
        "SELECT 1 FROM empresas_modulos em INNER JOIN modulos m ON m.idModulo = em.idModulo
         WHERE em.idEmpresa = ? AND m.nombreModulo = 'GESTALO' AND em.habilitado = 1
           AND DATE(em.licenciaExpira) >= CURRENT_DATE"
    );
    foreach (empresasHabilitadasCuenta($central, (int) $_SESSION['usuario_id']) as $empresaDisponible) {
        $idDisponible = (int) $empresaDisponible['id_empresa'];
        if (!cuentaPuedeAdministrarConfirmacionesGestalo($central, (int) $_SESSION['usuario_id'], $idDisponible)) {
            continue;
        }
        $modulo->execute([$idDisponible]);
        $vigente = $modulo->fetchColumn() !== false;
        $modulo->closeCursor();
        if ($vigente) {
            $empresasMoneda[] = $empresaDisponible;
        }
    }
    if ($metodo === 'POST' && isset($_POST['guardarMoneda'])) {
        if (array_diff(array_keys($_POST), ['empresa', 'csrf', 'guardarMoneda', 'monedaPreferida', 'empresasMoneda'])
            || $_POST['guardarMoneda'] !== '1') {
            http_response_code(400);
            throw new InvalidArgumentException('La solicitud contiene datos no válidos.');
        }
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
            http_response_code(403);
            throw new InvalidArgumentException('Solicitud no válida. Recarga la página e inténtalo de nuevo.');
        }
        $moneda = $_POST['monedaPreferida'] ?? null;
        $seleccion = $_POST['empresasMoneda'] ?? null;
        if (!is_string($moneda) || !is_array($seleccion) || $seleccion === []) {
            http_response_code(400);
            throw new InvalidArgumentException('Selecciona una moneda y al menos una empresa.');
        }
        $ids = [];
        foreach ($seleccion as $id) {
            $idValidado = is_string($id) ? filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
            if ($idValidado === false) {
                http_response_code(400);
                throw new InvalidArgumentException('La selección de empresas no es válida.');
            }
            $ids[] = $idValidado;
        }
        gestaloGuardarMonedaPreferidaEmpresas(
            $central, $pdo, (int) $_SESSION['usuario_id'], $ids, $moneda === '' ? null : $moneda
        );
        $_SESSION['gestalo_preferencia_confirmaciones'][$idEmpresa] = 'La moneda preferida se guardó para las empresas seleccionadas.';
        header('Location: confirmaciones.php?' . http_build_query($parametros), true, 303);
        exit;
    }
    if ($metodo === 'POST') {
        if (array_diff(array_keys($_POST), ['empresa', 'csrf', 'confirmarAcciones', 'vigenciaEnlacePersonal'])) {
            http_response_code(400);
            throw new InvalidArgumentException('La solicitud contiene datos no válidos.');
        }
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
            http_response_code(403);
            throw new InvalidArgumentException('Solicitud no válida. Recarga la página e inténtalo de nuevo.');
        }
        $valor = $_POST['confirmarAcciones'] ?? null;
        if (!is_string($valor) || !in_array($valor, ['0', '1'], true)) {
            http_response_code(400);
            throw new InvalidArgumentException('Selecciona si deseas mostrar las confirmaciones.');
        }
        $horas = filter_var($_POST['vigenciaEnlacePersonal'] ?? null, FILTER_VALIDATE_INT);
        if ($horas === false || !in_array((int) $horas, [24, 48, 72, 168], true)) {
            http_response_code(400);
            throw new InvalidArgumentException('Selecciona una vigencia válida para los enlaces temporales.');
        }
        try {
            gestaloGuardarPreferenciaConfirmaciones($pdo, $idEmpresa, $valor === '1');
        } catch (PDOException | RuntimeException $e) {
            error_log('GESTALO: no se pudo guardar la preferencia de confirmaciones: ' . $e->getMessage());
            http_response_code(503);
            throw new RuntimeException('No se pudo guardar la preferencia de confirmaciones. Inténtalo más tarde.');
        }
        try {
            gestaloGuardarVigenciaEnlacePersonal($pdo, $idEmpresa, (int) $horas);
        } catch (InvalidArgumentException $e) {
            throw $e;
        } catch (RuntimeException $e) {
            error_log('GESTALO: no se pudo guardar la vigencia del enlace personal: ' . $e->getMessage());
            $_SESSION['gestalo_preferencia_confirmaciones'][$idEmpresa] = 'La preferencia de confirmaciones se guardó.';
            $_SESSION['gestalo_preferencia_vigencia'][$idEmpresa] = 'La vigencia de los enlaces temporales no se pudo guardar. Inténtalo más tarde.';
            header('Location: confirmaciones.php?' . http_build_query($parametros), true, 303);
            exit;
        }
        $_SESSION['gestalo_preferencia_confirmaciones'][$idEmpresa] = 'La preferencia de confirmaciones se guardó.';
        header('Location: confirmaciones.php?' . http_build_query($parametros), true, 303);
        exit;
    }
} catch (InvalidArgumentException | DomainException $e) {
    http_response_code(400);
    $error = $e->getMessage();
} catch (GestaloMonedaResultadoIncierto $e) {
    error_log('GESTALO: resultado incierto al guardar moneda preferida: ' . $e->getMessage());
    http_response_code(503);
    $error = $e->getMessage();
    $configuracionDisponible = false;
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudo cargar o guardar la preferencia de confirmaciones: ' . $e->getMessage());
    http_response_code(503);
    $error = $metodo === 'POST'
        ? 'No se pudo guardar la preferencia. Inténtalo más tarde.'
        : 'No se pudo cargar la preferencia. Inténtalo más tarde.';
    $confirmarAcciones = true;
    $configuracionDisponible = false;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Preferencias | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 720px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        h1 { margin-top: 0; }
        p { color: #526977; }
        .contexto-empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; color: #123f57; font-weight: 600; }
        .contexto-empresa strong { font-size: 1.2em; }
        fieldset { margin: 24px 0; padding: 18px; border: 1px solid #aebdc6; border-radius: 8px; }
        legend { font-weight: 700; }
        label { display: flex; align-items: flex-start; gap: 10px; margin: 12px 0; font-weight: 600; }
        input[type=radio] { flex: 0 0 auto; margin: 3px 0 0; }
        button { margin-top: 10px; padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        .aviso { margin-top: 18px; padding: 12px; border-radius: 7px; }
        .error { background: #fff0ef; color: #8c241d; }
        .advertencia { background: #fff7dd; color: #755b12; }
        .exito { background: #eaf6ed; color: #245c31; }
        @media (max-width: 560px) { body { padding: 12px; } main { padding: 20px; } }
    </style>
</head>
<body>
<main>
    <p>Configuración › Preferencias</p>
    <h1>Preferencias</h1>
    <p class="contexto-empresa">Preferencias de empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($mensaje !== ''): ?><p class="aviso exito" role="status"><?= $h($mensaje) ?></p><?php endif; ?>
    <?php if ($advertencia !== ''): ?><p class="aviso advertencia" role="status"><?= $h($advertencia) ?></p><?php endif; ?>
    <form method="post">
        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
        <input type="hidden" name="guardarMoneda" value="1">
        <fieldset <?= !$configuracionDisponible ? 'disabled' : '' ?>>
            <legend>Moneda sugerida</legend>
            <p>Se selecciona automáticamente en los formularios nuevos. Puedes cambiarla en cada registro; no convierte importes existentes.</p>
            <label for="monedaPreferida">Moneda preferida</label>
            <select id="monedaPreferida" name="monedaPreferida">
                <option value="">Sin preferencia</option>
                <?php foreach ($catalogoMonedas ?? [] as $codigo => $moneda): ?>
                    <option value="<?= $h($codigo) ?>" <?= $codigo === $monedaPreferida ? 'selected' : '' ?>><?= $h($codigo . ' - ' . $moneda['simbolo'] . ' - ' . $moneda['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
            <p>Aplicar a:</p>
            <?php foreach ($empresasMoneda as $empresaMoneda): ?>
                <label><input type="checkbox" name="empresasMoneda[]" value="<?= $h($empresaMoneda['id_empresa']) ?>"
                    <?= (int) $empresaMoneda['id_empresa'] === $idEmpresa ? 'checked' : '' ?>><?= $h($empresaMoneda['nombre_empresa']) ?></label>
            <?php endforeach; ?>
            <button type="submit">Guardar moneda sugerida</button>
        </fieldset>
    </form>
    <p>Al desactivar esta opción, las acciones se ejecutarán sin pedir confirmación. Las validaciones y los permisos siguen aplicándose. Los diálogos que necesitan datos para completar una acción, como reasignar tareas o elegir un inmueble destino, seguirán apareciendo.</p>
    <form method="post">
        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
        <fieldset>
            <legend>Mostrar popup de confirmación antes de las acciones</legend>
            <label><input type="radio" name="confirmarAcciones" value="1" <?= $confirmarAcciones ? 'checked' : '' ?> <?= !$configuracionDisponible ? 'disabled' : '' ?>>Activado</label>
            <label><input type="radio" name="confirmarAcciones" value="0" <?= !$confirmarAcciones ? 'checked' : '' ?> <?= !$configuracionDisponible ? 'disabled' : '' ?>>Desactivado</label>
        </fieldset>
        <fieldset>
            <legend>Vigencia de los enlaces temporales del personal</legend>
            <label for="vigenciaEnlacePersonal">Tiempo válido del enlace para cambiar la contraseña temporal</label>
            <select id="vigenciaEnlacePersonal" name="vigenciaEnlacePersonal" <?= !$configuracionDisponible ? 'disabled' : '' ?>>
                <?php foreach ([24 => '24 horas', 48 => '48 horas', 72 => '72 horas', 168 => '7 días'] as $horas => $etiqueta): ?>
                    <option value="<?= $horas ?>" <?= $vigenciaEnlacePersonal === $horas ? 'selected' : '' ?>><?= $h($etiqueta) ?></option>
                <?php endforeach; ?>
            </select>
            <p>El enlace queda inválido al cambiar la contraseña temporal.</p>
        </fieldset>
        <button type="submit" <?= !$configuracionDisponible ? 'disabled' : '' ?>>Guardar preferencia</button>
    </form>
</main>
</body>
</html>
