<?php
require_once __DIR__ . '/../../../Nucleo/util/db.php';
require_once __DIR__ . '/../../../Nucleo/util/personal_acceso.php';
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
        $personal = gestaloListarPersonal($pdo, $idEmpresa, $filtros['buscar'], $filtros['documento'], true, $estado, true);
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
$enlacesVistaPersonal = [];
$errorEnlacesVista = '';
try {
    foreach ($personal as $persona) {
        $correo = is_string($persona['correo'] ?? null) ? trim($persona['correo']) : '';
        if (strlen($correo) <= 254 && filter_var($correo, FILTER_VALIDATE_EMAIL) !== false) {
            $enlacesVistaPersonal[(int) $persona['idPersonal']] =
                '../../../Personal/Solicitudes/acceso.php?' . http_build_query([
                    'vista' => gestaloCrearTokenVistaPersonal($idEmpresa, $correo),
                ]);
        }
    }
} catch (InvalidArgumentException | RuntimeException | JsonException $e) {
    error_log('GESTALO: no se pudieron generar los enlaces de vista del personal: ' . $e->getMessage());
    $enlacesVistaPersonal = [];
    $errorEnlacesVista = 'No se pudo preparar el enlace cifrado. Comunícate con el administrador del sistema.';
}
$totales = [
    'habilitado' => 0,
    'inhabilitado' => 0,
    'eliminado' => 0,
];
foreach ($personal as $persona) {
    if ((int) $persona['eliminado'] === 1) {
        $totales['eliminado']++;
    } elseif ((int) $persona['habilitado'] === 1) {
        $totales['habilitado']++;
    } else {
        $totales['inhabilitado']++;
    }
}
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
        body { margin: 0; padding: 24px; background: #edf2f5; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1180px; margin: auto; padding: 28px; background: #fff; border: 1px solid #dfe7ec; border-radius: 14px; box-shadow: 0 8px 24px rgba(30,65,82,.08); }
        .migas { margin: 0 0 8px; color: #587080; }
        h1 { margin: 0; }
        .encabezado { display: flex; align-items: flex-start; justify-content: space-between; gap: 20px; }
        .empresa { margin: 12px 0 0; color: #587080; }
        .empresa strong { color: #1b2a35; }
        .descripcion { max-width: 680px; margin: 10px 0 0; color: #587080; line-height: 1.45; }
        .resumen { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin: 22px 0; }
        .resumen a { min-width: 0; padding: 16px; border: 1px solid #dfe7ec; border-radius: 10px; background: #f8fafb; color: inherit; text-decoration: none; transition: border-color .15s ease, background .15s ease, transform .15s ease; }
        .resumen a:hover { border-color: #77aabd; background: #eff7fa; transform: translateY(-1px); }
        .resumen a.activo { border: 2px solid #236d8e; background: #edf7fb; }
        .resumen strong { display: block; margin-top: 4px; font-size: 1.65rem; }
        .resumen span { color: #587080; }
        .separador-resumen { margin: 32px 0 18px; border: 0; border-top: 1px solid #dfe7ec; }
        .filtros { display: grid; grid-template-columns: minmax(180px, 2fr) minmax(160px, 1fr) minmax(150px, 1fr) auto; gap: 12px; align-items: end; margin: 0 0 18px; padding: 16px; border: 1px solid #dfe7ec; border-radius: 10px; background: #fbfcfd; }
            .filtros .acciones-filtro { display: flex; gap: 8px; }
            .limpiar-filtros { min-height: 42px; padding: 10px 12px; border: 1px solid #aebdc6; border-radius: 7px; background: #fff; color: #23566e; font-weight: 650; text-decoration: none; text-align: center; }
        label { display: block; color: #405663; font-weight: 650; }
        input, select { width: 100%; margin-top: 7px; padding: 11px 12px; border: 1px solid #aebdc6; border-radius: 7px; background: #fff; font: inherit; }
        input:focus, select:focus, button:focus-visible, a:focus-visible { outline: 3px solid #77b8d5; outline-offset: 2px; }
        .tabla-contenedor { overflow-x: auto; border: 1px solid #dfe7ec; border-radius: 10px; }
            .resultado-cabecera { display: flex; justify-content: space-between; align-items: baseline; gap: 12px; margin: 0 0 10px; }
            .resultado-cabecera h2 { margin: 0; font-size: 1.05rem; }
            .resultado-cabecera span { color: #587080; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 13px 14px; border-bottom: 1px solid #dfe7ec; text-align: left; overflow-wrap: anywhere; }
        th { background: #f1f5f7; color: #405663; }
        tbody tr { cursor: pointer; transition: background .15s ease; }
        tbody tr:hover { background: #f7fafb; }
            tbody tr:focus-visible { outline: 3px solid #77b8d5; outline-offset: -3px; background: #edf7fb; }
        tbody tr:last-child td { border-bottom: 0; }
            .persona-nombre { display: block; font-weight: 700; }
            .persona-documento { color: #587080; font-size: .92rem; }
            .estado-vacio { margin: 0; padding: 28px 18px; text-align: center; color: #587080; }
            .estado-vacio strong { display: block; margin-bottom: 5px; color: #405663; }
        .estado { display: inline-flex; align-items: center; min-height: 28px; padding: 4px 9px; border-radius: 999px; font-size: .88rem; font-weight: 700; }
        .estado-habilitado { background: #dff1e5; color: #1f6635; }
        .estado-inhabilitado { background: #fde2df; color: #9a2d25; }
        .estado-eliminado { background: #e8ecef; color: #4c5d66; }
        button, .boton { display: inline-block; min-height: 42px; padding: 10px 14px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 650; text-decoration: none; cursor: pointer; }
        .boton-crear-personal { display: inline-flex; align-items: center; gap: 10px; min-height: 52px; padding: 14px 20px; border-radius: 9px; background: #175c78; box-shadow: 0 3px 8px rgba(23, 92, 120, .22); font-size: 1.05rem; font-weight: 750; white-space: nowrap; }
        .boton-crear-personal:hover { background: #104a62; box-shadow: 0 5px 12px rgba(23, 92, 120, .3); transform: translateY(-1px); }
        .boton-crear-personal svg { width: 21px; height: 21px; flex: 0 0 auto; }
        button:disabled { opacity: .55; cursor: not-allowed; }
        label[data-enlace-manual][hidden] { display: none; }
        .boton-secundario { background: #fff; border: 1px solid #aebdc6; color: #23566e; }
        .error { color: #8c241d; }
        dialog { max-width: 620px; width: calc(100% - 32px); padding: 24px; border: 0; border-radius: 12px; box-shadow: 0 20px 50px rgba(20,44,55,.28); }
        dialog::backdrop { background: rgba(20,44,55,.58); }
        dialog .acciones { display: flex; gap: 10px; flex-wrap: wrap; }
        dialog h2 { margin: 0 0 8px; }
        .dialogo-estado { margin: 0 0 18px; }
        .acciones-titulo { margin: 18px 0 10px; color: #405663; }
        .acciones form { margin: 0; }
        .accion-inhabilitar { background: #b52b2b; }
        .accion-habilitar { background: #24743b; }
        .accion-eliminar { background: #b52b2b; }
        @media (max-width: 760px) {
            body { padding: 12px; }
            main { padding: 18px; }
            .encabezado { align-items: stretch; flex-direction: column; }
            .encabezado .boton { text-align: center; }
            .encabezado .boton-crear-personal { justify-content: center; }
            .resumen { grid-template-columns: 1fr; }
            .filtros { grid-template-columns: 1fr; }
            .filtros .acciones-filtro { align-items: stretch; }
            .filtros .acciones-filtro > * { flex: 1; }
            .resultado-cabecera { align-items: flex-start; flex-direction: column; }
            th, td { padding: 11px 10px; }
            .tabla-contenedor { border: 0; overflow: visible; }
            table, tbody, tr, td { display: block; width: 100%; }
            thead { display: none; }
            tbody { display: grid; gap: 10px; }
            tbody tr { border: 1px solid #dfe7ec; border-radius: 10px; background: #fff; }
            tbody tr td { border: 0; border-bottom: 1px solid #edf1f3; }
            tbody tr td:last-child { border-bottom: 0; }
            tbody tr td:not(:first-child):before { content: attr(data-etiqueta) ": "; display: inline-block; min-width: 110px; color: #587080; font-weight: 650; }
        }
    </style>
    <link rel="stylesheet" href="../../../Nucleo/tablas.css">
    <script src="../../../Nucleo/tablas.js" defer></script>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p class="migas">GESTALO › Configuración › Mi personal</p>
    <div class="encabezado">
        <div>
            <h1>Personal registrado</h1>
            <p class="empresa">Empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong></p>
            <p class="descripcion">Consulta quién está habilitado, quién necesita revisión y quién fue eliminado. Selecciona una persona para actualizar sus datos o gestionar su acceso.</p>
        </div>
        <a class="boton boton-crear-personal" href="<?= $h('../Crear/crear.php?' . http_build_query($parametros)) ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true" focusable="false">
                <path d="M12 5v14M5 12h14"></path>
            </svg>
            <span>Crear personal</span>
        </a>
    </div>
    <section class="resumen" aria-label="Resumen del personal">
        <?php foreach (['habilitado' => 'Habilitado', 'inhabilitado' => 'Inhabilitado', 'eliminado' => 'Eliminado'] as $valor => $etiqueta): ?>
            <a class="<?= $estado === $valor ? 'activo' : '' ?>" href="listar.php?<?= $h(http_build_query($parametros + ['estado' => $valor])) ?>" aria-label="Filtrar personal <?= strtolower($etiqueta) ?>">
                <span><?= $etiqueta ?></span><strong><?= $totales[$valor] ?></strong>
            </a>
        <?php endforeach; ?>
    </section>
    <hr class="separador-resumen">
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
        <div class="acciones-filtro">
            <button type="submit">Aplicar filtros</button>
            <?php if ($filtros['buscar'] !== '' || $filtros['documento'] !== '' || $estado !== ''): ?>
                <a class="limpiar-filtros" href="listar.php?<?= $h(http_build_query($parametros)) ?>">Limpiar</a>
            <?php endif; ?>
        </div>
    </form>
    <?php if ($error !== ''): ?>
        <p class="error" role="alert"><?= $h($error) ?></p>
    <?php else: ?>
        <div class="resultado-cabecera">
            <h2>Personal encontrado</h2>
            <span><?= count($personal) ?> <?= count($personal) === 1 ? 'persona' : 'personas' ?></span>
        </div>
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
                    <tr tabindex="0" role="button" aria-label="<?= $h('Gestionar a ' . $nombre) ?>" data-dialogo="personal-<?= $id ?>">
                        <td data-etiqueta="Personal"><span class="persona-nombre"><?= $h($nombre) ?></span></td>
                        <td data-etiqueta="Tipo de documento"><?= $h($persona['tipoDocumento']) ?></td>
                        <td data-etiqueta="Documento"><span class="persona-documento"><?= $h($persona['numeroDocumento']) ?></span></td>
                        <td data-etiqueta="Estado">
                            <span class="estado <?= $eliminado ? 'estado-eliminado' : ($habilitado ? 'estado-habilitado' : 'estado-inhabilitado') ?>">
                                <?= $eliminado ? 'Eliminado' : ($habilitado ? 'Habilitado' : 'Inhabilitado') ?>
                            </span>
                        </td>
                        <td data-etiqueta="Acciones"><button type="button" class="boton-secundario" data-dialogo="personal-<?= $id ?>" aria-label="<?= $h('Ver acciones para ' . $nombre) ?>">Gestionar</button></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$personal): ?>
                    <tr><td colspan="5" class="estado-vacio"><strong>No se encontró personal</strong>Prueba otro nombre, documento o estado.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php foreach ($personal as $persona):
            $id = (int) $persona['idPersonal'];
            $nombre = trim($persona['nombres'] . ' ' . $persona['apellidos']);
            $eliminado = (int) $persona['eliminado'] === 1;
            $habilitado = (int) $persona['habilitado'] === 1;
            $accionParametros = $parametros + ['origen' => 'listar'] + $filtros;
            $correo = is_string($persona['correo'] ?? null) ? trim($persona['correo']) : '';
            $correoValido = strlen($correo) <= 254 && filter_var($correo, FILTER_VALIDATE_EMAIL) !== false;
            $urlVistaPersonal = $enlacesVistaPersonal[$id] ?? '';
        ?>
            <dialog id="personal-<?= $id ?>" aria-labelledby="titulo-<?= $id ?>">
                <h2 id="titulo-<?= $id ?>"><?= $h($nombre) ?></h2>
                <p class="dialogo-estado">Estado actual:
                    <span class="estado <?= $eliminado ? 'estado-eliminado' : ($habilitado ? 'estado-habilitado' : 'estado-inhabilitado') ?>">
                        <?= $eliminado ? 'Eliminado' : ($habilitado ? 'Habilitado' : 'Inhabilitado') ?>
                    </span>
                </p>
                <?php if ($eliminado): ?><p>Al restaurar se conservan las asignaciones actuales de tareas.</p><?php endif; ?>
                <h3 class="acciones-titulo">Acciones disponibles</h3>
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
                            <button type="submit" class="<?= $habilitado ? 'accion-inhabilitar' : 'accion-habilitar' ?>"><?= $habilitado ? 'Inhabilitar' : 'Habilitar' ?></button>
                        </form>
                        <a class="boton" href="<?= $h('../Actualizar/actualizar.php?' . http_build_query($parametros + ['idPersonal' => $id])) ?>">Actualizar datos</a>
                        <a class="boton" href="<?= $h('../Acceso/acceso.php?' . http_build_query($parametros + ['idPersonal' => $id])) ?>">Configurar acceso</a>
                        <form method="post" action="<?= $h('../Eliminar/eliminar.php?' . http_build_query($accionParametros)) ?>">
                            <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
                            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                            <input type="hidden" name="idPersonal" value="<?= $id ?>">
                            <button type="submit" name="paso" value="iniciar" class="accion-eliminar">Eliminar</button>
                        </form>
                    <?php endif; ?>
                    <button type="button" data-copiar-vista-personal="<?= $h($urlVistaPersonal) ?>"<?= $urlVistaPersonal !== '' ? '' : ' disabled' ?>>Copiar enlace de vista de personal</button>
                    <form method="dialog"><button type="submit">Cerrar</button></form>
                </div>
                <?php if ($urlVistaPersonal !== ''): ?>
                    <p>El enlace protege la empresa y el correo, y no contiene la contraseña. Compártelo solo con esta persona. Para ingresar debe estar habilitada y tener acceso configurado.</p>
                    <p data-estado-vista-personal role="status" aria-live="polite"></p>
                    <label data-enlace-manual hidden>Enlace para copiar
                        <input type="text" readonly>
                    </label>
                <?php elseif ($correoValido): ?>
                    <p class="error" role="alert"><?= $h($errorEnlacesVista) ?></p>
                <?php else: ?>
                    <p>Registra un correo válido en los datos de esta persona para copiar su enlace.</p>
                <?php endif; ?>
            </dialog>
        <?php endforeach; ?>
        <noscript><p>Activa JavaScript para abrir las acciones de cada persona.</p></noscript>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
<?php gestaloMostrarFiltroResultadosCargados(); ?>
<script>
    document.querySelectorAll('[data-dialogo]').forEach(boton => boton.addEventListener('click', () => {
        const dialogo = document.getElementById(boton.dataset.dialogo);
        dialogo.showModal();
    }));
    document.querySelectorAll('tbody tr').forEach(fila => fila.addEventListener('click', evento => {
        if (!evento.target.closest('button')) fila.querySelector('[data-dialogo]')?.click();
    }));
    document.querySelectorAll('tbody tr[tabindex]').forEach(fila => fila.addEventListener('keydown', evento => {
        if (evento.key === 'Enter' || evento.key === ' ') {
            evento.preventDefault();
            fila.querySelector('[data-dialogo]')?.click();
        }
    }));
    document.querySelectorAll('[data-copiar-vista-personal]:not([disabled])').forEach(boton => {
        boton.addEventListener('click', async () => {
            const dialogo = boton.closest('dialog');
            const estado = dialogo.querySelector('[data-estado-vista-personal]');
            const manual = dialogo.querySelector('[data-enlace-manual]');
            const campo = manual.querySelector('input');
            campo.value = new URL(boton.dataset.copiarVistaPersonal, window.location.href).href;
            try {
                await navigator.clipboard.writeText(campo.value);
                manual.hidden = true;
                estado.textContent = 'Enlace de la vista de personal copiado.';
            } catch (error) {
                manual.hidden = false;
                campo.select();
                estado.textContent = 'No se pudo copiar. Selecciona y copia el enlace manualmente.';
            }
        });
    });
</script>
</body>
</html>
