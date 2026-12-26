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
$confirmacion = gestaloLeerDecision('huesped_actualizar', $idEmpresa, $_SESSION['csrf']);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_huesped_actualizado'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_huesped_actualizado'][$idEmpresa]);
$idGet = isset($_GET['idHuesped']) ? filter_var($_GET['idHuesped'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : null;
$idHuesped = $metodo === 'POST'
    ? filter_var($_POST['idHuesped'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : $idGet;

$opciones = [];
$huesped = null;
$datos = [];
$pdo = null;
try {
    $pdo = getGestaloPDO();
    $opciones = gestaloListarHuespedes($pdo, $idEmpresa);
    if ($idHuesped !== null && $idHuesped !== false) {
        $huesped = gestaloBuscarHuesped($pdo, $idEmpresa, $idHuesped);
        if ($huesped === null) {
            http_response_code(404);
            $error = 'El huésped no existe o no pertenece a esta empresa.';
        }
    }
    if ($huesped !== null) {
        $datos = $huesped;
        foreach (['nombres', 'apellidos', 'tipoDocumento', 'numeroDocumento',
                  'fechaNacimiento', 'nacionalidad', 'telefono', 'correo', 'direccion'] as $campo) {
            if ($metodo === 'POST' && is_string($_POST[$campo] ?? null)) {
                $datos[$campo] = $_POST[$campo];
            }
        }
    }
    if ($metodo === 'POST' && $huesped !== null && !$confirmacion['cancelada'] && $error === '') {
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
            http_response_code(403);
            $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
        } else {
            if (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'huesped_actualizar', $idEmpresa, $empresa['nombre_empresa'])) {
                if (!$confirmacion['sinCambios']) {
                    $datosValidados = gestaloValidarDatosHuesped(
                        $idEmpresa,
                        is_string($_POST['nombres'] ?? null) ? $_POST['nombres'] : '',
                        is_string($_POST['apellidos'] ?? null) ? $_POST['apellidos'] : '',
                        is_string($_POST['tipoDocumento'] ?? null) ? $_POST['tipoDocumento'] : '',
                        is_string($_POST['numeroDocumento'] ?? null) ? $_POST['numeroDocumento'] : '',
                        is_string($_POST['fechaNacimiento'] ?? null) ? $_POST['fechaNacimiento'] : null,
                        is_string($_POST['nacionalidad'] ?? null) ? $_POST['nacionalidad'] : null,
                        is_string($_POST['telefono'] ?? null) ? $_POST['telefono'] : null,
                        is_string($_POST['correo'] ?? null) ? $_POST['correo'] : null,
                        is_string($_POST['direccion'] ?? null) ? $_POST['direccion'] : null,
                        $huesped['tipoDocumento'],
                        $huesped['nacionalidad']
                    );
                    gestaloActualizarHuesped($pdo, $idEmpresa, $idHuesped, $datosValidados);
                }
                $_SESSION['gestalo_huesped_actualizado'][$idEmpresa] = $confirmacion['sinCambios'] ? 'No hay cambios que guardar.' : 'Los datos del huésped se guardaron correctamente.';
                $parametros = ['empresa' => $idEmpresa, 'idHuesped' => $idHuesped];
                if (($_GET['embed'] ?? null) === '1') $parametros['embed'] = '1';
                header('Location: actualizar.php?' . http_build_query($parametros), true, 303);
                exit;
            }
        }
    }
} catch (InvalidArgumentException | DomainException $e) {
    http_response_code(422);
    $error = $e->getMessage();
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudo cargar o actualizar el huésped: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudieron cargar o guardar los datos del huésped.';
}
if ($error !== '') $confirmacion['pendiente'] = null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Actualizar datos de huésped | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; } body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 850px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; }
        .contexto-empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; color: #123f57; font-weight: 600; }
        .contexto-empresa strong { font-size: 1.2em; } .cuadricula { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
        label { display: block; margin-top: 12px; font-weight: 600; } input, textarea, select { width: 100%; margin-top: 7px; padding: 11px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        textarea { min-height: 90px; resize: vertical; } button { margin-top: 22px; padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        .aviso { margin-top: 18px; padding: 12px; border-radius: 7px; } .error { background: #fff0ef; color: #8c241d; }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 20px; } .cuadricula { grid-template-columns: 1fr; } }
    </style>
    <link rel="stylesheet" href="../../../Nucleo/accesos.css">
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p><a class="gestalo-volver" href="<?= $h('../Listar/listar.php?' . http_build_query(['empresa' => $idEmpresa] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : []))) ?>">Volver a huéspedes</a></p>
    <h1>Actualizar datos de huésped</h1>
    <p class="contexto-empresa">Actualizando huésped de empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <form method="get">
        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
        <?php if (($_GET['embed'] ?? null) === '1'): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
        <label for="idHuesped">Huésped</label>
        <select id="idHuesped" name="idHuesped" required>
            <option value="">Selecciona un huésped</option>
            <?php foreach ($opciones as $opcion): ?>
                <option value="<?= $h($opcion['idHuesped']) ?>" <?= (int) $opcion['idHuesped'] === (int) $idHuesped ? 'selected' : '' ?>>
                    <?= $h(trim($opcion['apellidos'] . ', ' . $opcion['nombres'] . ' — ' . $opcion['tipoDocumento'] . ' ' . $opcion['numeroDocumento'])) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <noscript><button type="submit">Cargar huésped</button></noscript>
    </form>
    <?php if ($huesped !== null): ?>
        <form method="post">
            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
            <input type="hidden" name="idHuesped" value="<?= $h($idHuesped) ?>">
            <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
            <div class="cuadricula">
                <label>Nombres<input name="nombres" maxlength="100" required value="<?= $h($datos['nombres']) ?>"></label>
                <label>Apellidos<input name="apellidos" maxlength="100" required value="<?= $h($datos['apellidos']) ?>"></label>
                <?php gestaloCamposDocumento($datos['tipoDocumento'] ?? '', $datos['numeroDocumento'], $huesped['tipoDocumento']); ?>
                <?php gestaloCamposNacionalidadNacimiento($datos['nacionalidad'] ?? null, $datos['fechaNacimiento'], $huesped['nacionalidad']); ?>
                <label>Teléfono (opcional)<input name="telefono" type="tel" maxlength="30" placeholder="+51 999 123 456" value="<?= $h($datos['telefono']) ?>"><span class="ayuda">Si lo indicas, incluye + y el código de país.</span></label>
                <label>Correo<input name="correo" type="email" maxlength="254" value="<?= $h($datos['correo']) ?>"></label>
            </div>
            <label>Dirección<textarea name="direccion" maxlength="255"><?= $h($datos['direccion']) ?></textarea></label>
            <button type="submit">Guardar datos</button>
        </form>
    <?php elseif (!$opciones && $error === ''): ?>
        <p>Esta empresa no tiene huéspedes para editar.</p>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $mensaje); ?>
<script>
    const selectorHuesped = document.getElementById('idHuesped');
    selectorHuesped.addEventListener('change', () => {
        if (selectorHuesped.value !== '') selectorHuesped.form.requestSubmit();
    });
</script>
</body>
</html>
