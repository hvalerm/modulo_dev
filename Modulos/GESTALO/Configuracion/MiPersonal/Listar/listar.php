<?php
require_once __DIR__ . '/../../../Nucleo/util/db.php';
require_once __DIR__ . '/../../util/interacciones.php';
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
if (!is_string($_SESSION['csrf'] ?? null)) $_SESSION['csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf'];
$confirmacion = gestaloLeerDecision('personal_restaurar', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_personal_restaurado'][$idEmpresa]
    ?? $_SESSION['gestalo_personal_eliminado'][$idEmpresa]
    ?? $_SESSION['gestalo_personal_estado'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_personal_restaurado'][$idEmpresa],
    $_SESSION['gestalo_personal_eliminado'][$idEmpresa], $_SESSION['gestalo_personal_estado'][$idEmpresa]);
$parametros = ['empresa' => $idEmpresa] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : []);
$filtros = [];
foreach (['buscar' => 100, 'documento' => 30] as $campo => $limite) {
    $valor = $_GET[$campo] ?? '';
    if (!is_string($valor) || mb_strlen(trim($valor), 'UTF-8') > $limite) {
        http_response_code(400);
        $error = 'Los filtros de personal no son válidos.';
        $valor = '';
    }
    $filtros[$campo] = trim($valor);
}
$estado = $_GET['estado'] ?? '';
if (!is_string($estado) || !in_array($estado, ['', 'habilitado', 'inhabilitado', 'eliminado'], true)) {
    http_response_code(400);
    $error = 'El estado seleccionado no es válido.';
    $estado = '';
}
$filtros['estado'] = $estado;
if ($confirmacion['cancelada'] && $error === '') {
    $_SESSION['gestalo_personal_restaurado'][$idEmpresa] = 'Acción cancelada. No se realizaron cambios.';
    header('Location: listar.php?' . http_build_query($parametros + $filtros), true, 303);
    exit;
}
$personal = [];
if ($error === '') {
    try {
        $pdo = getGestaloPDO();
        if ($metodo === 'POST' && !$confirmacion['cancelada']) {
            $token = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
            $idPersonal = filter_var($_POST['idPersonal'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!hash_equals($csrf, $token)) {
                http_response_code(403);
                throw new InvalidArgumentException('Solicitud no válida. Recarga la página e inténtalo de nuevo.');
            }
            if ($idPersonal === false) throw new InvalidArgumentException('El personal indicado no es válido.');
            if (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'personal_restaurar', $idEmpresa, $empresa['nombre_empresa'])) {
                gestaloRestaurarPersonal($pdo, $idEmpresa, $idPersonal, $confirmacion['antes']);
                $_SESSION['gestalo_personal_restaurado'][$idEmpresa] = 'El personal se restauró. Las asignaciones actuales de tareas se conservaron.';
                header('Location: listar.php?' . http_build_query($parametros + $filtros), true, 303);
                exit;
            }
        }
        $personal = gestaloListarPersonal($pdo, $idEmpresa, $filtros['buscar'], $filtros['documento'], true, $estado);
    } catch (InvalidArgumentException $e) {
        if (http_response_code() < 400) http_response_code(400);
        $error = $e->getMessage();
    } catch (DomainException $e) {
        http_response_code(409);
        $error = $e->getMessage();
    } catch (PDOException | RuntimeException $e) {
        error_log('GESTALO: no se pudo listar o restaurar el personal: ' . $e->getMessage());
        http_response_code(503);
        $error = 'No se pudo cargar o restaurar el personal. Inténtalo más tarde.';
    }
}
if ($error !== '') $confirmacion['pendiente'] = null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mi personal | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1100px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        .empresa { padding: 16px 18px; border-left: 5px solid #236d8e; background: #e8f3fa; }
        .empresa strong { display: block; margin-top: 2px; font-size: 1.2em; }
        .filtros { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 12px; align-items: end; margin: 20px 0; }
        label { display: block; font-weight: 600; }
        input, select { width: 100%; margin-top: 7px; padding: 10px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        .tabla-contenedor { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px; border-bottom: 1px solid #d8e0e5; text-align: left; overflow-wrap: anywhere; }
        th { background: #f3f6f8; }
        tbody tr { cursor: pointer; }
        button, .boton { display: inline-block; padding: 10px; border: 0; border-radius: 6px; background: #236d8e; color: #fff; font: inherit; text-decoration: none; cursor: pointer; }
        .error { color: #8c241d; }
        dialog { max-width: 600px; width: calc(100% - 32px); padding: 24px; border: 0; border-radius: 12px; }
        dialog::backdrop { background: rgba(0,0,0,.6); }
        dialog .acciones { display: flex; gap: 10px; flex-wrap: wrap; }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 20px; } }
    </style>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p>Configuración › Mi personal</p>
    <h1>Personal registrado</h1>
    <p class="empresa">Empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong></p>
    <p><a class="boton" href="<?= $h('../Crear/crear.php?' . http_build_query($parametros)) ?>">Crear personal</a></p>
    <form method="get" class="filtros">
        <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
        <?php if (isset($parametros['embed'])): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
        <label>Nombre<input name="buscar" type="search" maxlength="100" value="<?= $h($filtros['buscar']) ?>"></label>
        <label>Documento<input name="documento" type="search" maxlength="30" value="<?= $h($filtros['documento']) ?>"></label>
        <label>Estado<select name="estado">
            <?php foreach (['' => 'Todos', 'habilitado' => 'Habilitados', 'inhabilitado' => 'Inhabilitados', 'eliminado' => 'Eliminados'] as $valor => $etiqueta): ?>
                <option value="<?= $h($valor) ?>"<?= $estado === $valor ? ' selected' : '' ?>><?= $h($etiqueta) ?></option>
            <?php endforeach; ?>
        </select></label>
        <button type="submit">Actualizar personal</button>
    </form>
    <?php if ($error !== ''): ?>
        <p class="error" role="alert"><?= $h($error) ?></p>
    <?php else: ?>
        <div class="tabla-contenedor">
            <table>
                <thead><tr><th>Personal</th><th>Tipo de documento</th><th>Documento</th><th>Estado</th><th>Acciones</th></tr></thead>
                <tbody>
                <?php foreach ($personal as $persona):
                    $id = (int) $persona['idPersonal'];
                    $nombre = trim($persona['nombres'] . ' ' . $persona['apellidos']);
                    $eliminado = (int) $persona['eliminado'] === 1;
                    $habilitado = (int) $persona['habilitado'] === 1;
                ?>
                    <tr>
                        <td><?= $h($nombre) ?></td>
                        <td><?= $h($persona['tipoDocumento']) ?></td>
                        <td><?= $h($persona['numeroDocumento']) ?></td>
                        <td><?= $eliminado ? 'Eliminado' : ($habilitado ? 'Habilitado' : 'Inhabilitado') ?></td>
                        <td><button type="button" data-dialogo="personal-<?= $id ?>" aria-label="<?= $h('Acciones para ' . $nombre) ?>">Seleccionar</button></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$personal): ?><tr><td colspan="5">No hay personal para estos filtros.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php foreach ($personal as $persona):
            $id = (int) $persona['idPersonal'];
            $nombre = trim($persona['nombres'] . ' ' . $persona['apellidos']);
            $eliminado = (int) $persona['eliminado'] === 1;
            $habilitado = (int) $persona['habilitado'] === 1;
            $accionParametros = $parametros + ['origen' => 'listar'] + $filtros;
        ?>
            <dialog id="personal-<?= $id ?>" aria-labelledby="titulo-<?= $id ?>">
                <h2 id="titulo-<?= $id ?>"><?= $h($nombre) ?></h2>
                <p>Estado: <?= $eliminado ? 'Eliminado' : ($habilitado ? 'Habilitado' : 'Inhabilitado') ?>.</p>
                <?php if ($eliminado): ?><p>Al restaurar se conservan las asignaciones actuales de tareas.</p><?php endif; ?>
                <div class="acciones">
                    <?php if ($eliminado): ?>
                        <form method="post" action="<?= $h('listar.php?' . http_build_query($parametros + $filtros)) ?>">
                            <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
                            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                            <input type="hidden" name="idPersonal" value="<?= $id ?>">
                            <button type="submit">Restaurar</button>
                        </form>
                    <?php else: ?>
                        <form method="post" action="<?= $h('../Habilitar/habilitar.php?' . http_build_query($accionParametros)) ?>">
                            <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
                            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                            <input type="hidden" name="idPersonal" value="<?= $id ?>">
                            <input type="hidden" name="habilitado" value="<?= $habilitado ? '0' : '1' ?>">
                            <button type="submit"><?= $habilitado ? 'Inhabilitar' : 'Habilitar' ?></button>
                        </form>
                        <a class="boton" href="<?= $h('../Actualizar/actualizar.php?' . http_build_query($parametros + ['idPersonal' => $id])) ?>">Actualizar datos</a>
                        <form method="post" action="<?= $h('../Eliminar/eliminar.php?' . http_build_query($accionParametros)) ?>">
                            <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
                            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                            <input type="hidden" name="idPersonal" value="<?= $id ?>">
                            <button type="submit" name="paso" value="iniciar">Eliminar</button>
                        </form>
                    <?php endif; ?>
                    <form method="dialog"><button type="submit">Cerrar</button></form>
                </div>
            </dialog>
        <?php endforeach; ?>
        <noscript><p>Activa JavaScript para abrir las acciones de cada persona.</p></noscript>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
<?php gestaloMostrarFiltroResultadosCargados(); ?>
<script>
    document.querySelectorAll('[data-dialogo]').forEach(boton => boton.addEventListener('click', () => {
        document.getElementById(boton.dataset.dialogo).showModal();
    }));
    document.querySelectorAll('tbody tr').forEach(fila => fila.addEventListener('click', evento => {
        if (!evento.target.closest('button')) fila.querySelector('[data-dialogo]')?.click();
    }));
</script>
</body>
</html>
