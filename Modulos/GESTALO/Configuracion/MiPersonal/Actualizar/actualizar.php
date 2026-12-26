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
$csrf = $_SESSION['csrf'];
$confirmacion = gestaloLeerDecision('personal_actualizar', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_personal_actualizado'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_personal_actualizado'][$idEmpresa]);
$parametrosNavegacion = ['empresa' => $idEmpresa];
if (($_GET['embed'] ?? null) === '1') {
    $parametrosNavegacion['embed'] = '1';
}
$entradaId = $metodo === 'POST' ? ($_POST['idPersonal'] ?? null) : ($_GET['idPersonal'] ?? null);
$idPersonal = $entradaId === null ? null : filter_var($entradaId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (($idPersonal === false || ($metodo === 'POST' && $idPersonal === null)) && $error === '') {
    http_response_code(400);
    $error = 'El personal indicado no es válido.';
}

$opciones = [];
$persona = null;
$datos = [];
try {
    $pdo = getGestaloPDO();
    $opciones = gestaloListarPersonal($pdo, $idEmpresa);
    if ($idPersonal !== null && $idPersonal !== false) {
        $persona = gestaloBuscarDatosPersonal($pdo, $idEmpresa, $idPersonal);
        if ($persona === null && $error === '') {
            http_response_code(404);
            $error = 'El personal no existe, fue eliminado o no pertenece a esta empresa.';
        }
    }
    if ($persona !== null) {
        $datos = $persona;
        foreach (array_keys($persona) as $campo) {
            if ($metodo === 'POST' && array_key_exists($campo, $_POST)
                && (is_string($_POST[$campo]) || $_POST[$campo] === null)) {
                $datos[$campo] = $_POST[$campo] ?? '';
            }
        }
    }
    if ($metodo === 'POST' && $persona !== null && !$confirmacion['cancelada'] && $error === '') {
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
            http_response_code(403);
            $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
        } elseif (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'personal_actualizar', $idEmpresa, $empresa['nombre_empresa'])) {
            $cambio = gestaloActualizarPersonal($pdo, $idEmpresa, $idPersonal, $confirmacion['datos'], $confirmacion['antes']);
            $_SESSION['gestalo_personal_actualizado'][$idEmpresa] = $cambio
                ? 'Los datos del personal se guardaron correctamente.' : 'No hay cambios que guardar.';
            $parametros = ['empresa' => $idEmpresa, 'idPersonal' => $idPersonal];
            if (($_GET['embed'] ?? null) === '1') {
                $parametros['embed'] = '1';
            }
            header('Location: actualizar.php?' . http_build_query($parametros), true, 303);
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
    error_log('GESTALO: no se pudo cargar o actualizar el personal: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudieron cargar o guardar los datos del personal.';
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
    <title>Actualizar datos del personal | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../img/SIM.png">
    <link rel="stylesheet" href="../../../Nucleo/accesos.css">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #edf2f5; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 900px; margin: auto; padding: 28px; background: #fff; border: 1px solid #dfe7ec; border-radius: 14px; box-shadow: 0 8px 24px rgba(30,65,82,.08); }
        .migas { margin: 0 0 8px; color: #587080; }
        h1 { margin: 0; }
        .contexto-empresa { margin: 12px 0 20px; padding: 14px 16px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; color: #123f57; }
        .contexto-empresa strong { font-size: 1.2em; }
        fieldset { margin: 18px 0 0; padding: 18px; border: 1px solid #dfe7ec; border-radius: 10px; }
        legend { padding: 0 8px; color: #405663; font-weight: 750; }
        .cuadricula { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
        label { display: block; font-weight: 650; }
        input, textarea, select { width: 100%; margin-top: 7px; padding: 11px 12px; border: 1px solid #aebdc6; border-radius: 7px; background: #fff; font: inherit; }
        input:focus, textarea:focus, select:focus, button:focus-visible, a:focus-visible { outline: 3px solid #77b8d5; outline-offset: 2px; }
        textarea { min-height: 90px; resize: vertical; }
        .ayuda { display: block; margin-top: 6px; color: #587080; font-size: .88rem; font-weight: 400; }
        .obligatorio { color: #9a2d25; }
        .acciones { display: flex; align-items: center; gap: 10px; margin-top: 22px; }
        button, .boton { display: inline-block; min-height: 42px; padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 650; text-decoration: none; cursor: pointer; }
        .boton-secundario { background: #fff; border: 1px solid #aebdc6; color: #23566e; }
        .aviso { margin-top: 18px; padding: 12px; border-radius: 7px; } .error { background: #fff0ef; color: #8c241d; }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 18px; } .cuadricula { grid-template-columns: 1fr; } fieldset { padding: 14px; } .acciones { align-items: stretch; flex-direction: column; } .acciones .boton, .acciones button { text-align: center; } }
    </style>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p class="migas"><a class="gestalo-volver" href="<?= $h('../Listar/listar.php?' . http_build_query($parametrosNavegacion)) ?>">Volver a Mi personal</a></p>
    <h1>Actualizar datos del personal</h1>
    <p class="contexto-empresa">Actualizando personal de <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <fieldset>
        <legend>Seleccionar personal</legend>
        <form method="get">
            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
            <?php if (($_GET['embed'] ?? null) === '1'): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
            <label for="idPersonal">Persona a actualizar
                <select id="idPersonal" name="idPersonal" required>
                    <option value="">Selecciona una persona</option>
                    <?php foreach ($opciones as $opcion): ?>
                        <option value="<?= $h($opcion['idPersonal']) ?>" <?= (int) $opcion['idPersonal'] === (int) $idPersonal ? 'selected' : '' ?>>
                            <?= $h(trim($opcion['apellidos'] . ', ' . $opcion['nombres'] . ' — ' . $opcion['tipoDocumento'] . ' ' . $opcion['numeroDocumento'])) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <span class="ayuda">Solo se muestran las personas habilitadas e inhabilitadas de esta empresa.</span>
            </label>
            <noscript><button type="submit">Cargar personal</button></noscript>
        </form>
    </fieldset>
    <?php if ($persona !== null): ?>
        <form method="post">
            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
            <input type="hidden" name="idPersonal" value="<?= $h($idPersonal) ?>">
            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
            <fieldset>
                <legend>Datos básicos</legend>
                <div class="cuadricula">
                    <label>Nombres <span class="obligatorio" aria-hidden="true">*</span><input name="nombres" maxlength="100" required value="<?= $h($datos['nombres']) ?>"></label>
                    <label>Apellidos <span class="obligatorio" aria-hidden="true">*</span><input name="apellidos" maxlength="100" required value="<?= $h($datos['apellidos']) ?>"></label>
                </div>
            </fieldset>
            <fieldset>
                <legend>Documento de identidad</legend>
                <?php gestaloCamposDocumento($datos['tipoDocumento'] ?? '', $datos['numeroDocumento'], $persona['tipoDocumento']); ?>
            </fieldset>
            <fieldset>
                <legend>Datos adicionales</legend>
                <div class="cuadricula">
                    <?php gestaloCamposNacionalidadNacimiento($datos['nacionalidad'] ?? null, $datos['fechaNacimiento'] ?? '', $persona['nacionalidad']); ?>
                    <label>Teléfono<input name="telefono" maxlength="30" value="<?= $h($datos['telefono']) ?>"></label>
                    <label>Correo<input name="correo" type="email" maxlength="254" value="<?= $h($datos['correo']) ?>"></label>
                </div>
                <label>Dirección<textarea name="direccion" maxlength="255"><?= $h($datos['direccion']) ?></textarea></label>
            </fieldset>
            <div class="acciones">
                <button type="submit">Guardar datos</button>
                <a class="boton boton-secundario" href="<?= $h('../Listar/listar.php?' . http_build_query($parametrosNavegacion)) ?>">Cancelar y volver</a>
            </div>
        </form>
    <?php elseif (!$opciones && $error === ''): ?>
        <p>Esta empresa no tiene personal para editar.</p>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
<script>
    const selectorPersonal = document.getElementById('idPersonal');
    selectorPersonal.addEventListener('change', () => {
        if (selectorPersonal.value !== '') selectorPersonal.form.requestSubmit();
    });
</script>
</body>
</html>
