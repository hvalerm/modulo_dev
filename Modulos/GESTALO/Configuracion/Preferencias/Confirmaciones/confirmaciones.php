<?php
require_once __DIR__ . '/../../../Nucleo/util/db.php';
require_once __DIR__ . '/../../../Nucleo/util/confirmaciones.php';
require_once __DIR__ . '/../../../Nucleo/util/personal_acceso.php';
require_once __DIR__ . '/../../util/interacciones.php';
require_once __DIR__ . '/../../util/moneda.php';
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
        body { margin: 0; padding: 32px 24px 48px; background: #f2f5f7; color: #1b2a35; font: 16px/1.5 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1040px; margin: auto; }
        .ruta { margin: 0 0 12px; color: #526977; font-size: .88rem; font-weight: 600; }
        .encabezado { display: flex; align-items: flex-end; justify-content: space-between; gap: 24px; margin-bottom: 24px; }
        h1, h2, p { margin: 0; }
        h1 { color: #173a4d; font-size: clamp(1.85rem, 3vw, 2.4rem); line-height: 1.15; letter-spacing: -.025em; }
        .introduccion { max-width: 570px; margin-top: 8px; color: #526977; }
        .contexto-empresa { flex: 0 1 300px; min-width: 0; padding: 12px 16px; border-left: 4px solid #236d8e; border-radius: 8px; background: #e5f1f7; color: #123f57; overflow-wrap: anywhere; }
        .contexto-empresa span { display: block; font-size: .78rem; font-weight: 600; }
        .contexto-empresa strong { display: block; font-size: 1.05rem; }
        .tarjeta { min-width: 0; border: 1px solid #d5e0e6; border-radius: 14px; background: #fff; box-shadow: 0 4px 16px rgba(28, 62, 80, .05); }
        .tarjeta-contenido { padding: 24px; }
        .tarjeta-cabecera { display: flex; align-items: flex-start; gap: 14px; margin-bottom: 22px; }
        .icono { display: grid; flex: 0 0 44px; width: 44px; height: 44px; place-items: center; border-radius: 11px; background: #e8f4f8; color: #236d8e; }
        .icono svg { width: 22px; height: 22px; }
        h2 { color: #173a4d; font-size: 1.18rem; line-height: 1.3; }
        .descripcion { margin-top: 5px; color: #526977; font-size: .92rem; }
        fieldset { min-width: 0; margin: 0; padding: 0; border: 0; }
        legend, .etiqueta { display: block; margin-bottom: 8px; color: #263f4c; font-weight: 700; }
        select, input[type=search] { display: block; width: 100%; min-width: 0; min-height: 46px; padding: 10px 12px; border: 1px solid #aebfc8; border-radius: 8px; background: #fff; color: #1b2a35; font: inherit; }
        select:focus-visible, input:focus-visible, button:focus-visible { outline: 3px solid #81bcd4; outline-offset: 3px; }
        input[type=radio], input[type=checkbox] { flex: 0 0 auto; width: 18px; height: 18px; margin: 2px 0 0; accent-color: #236d8e; }
        .grupo-empresas { margin-top: 22px; }
        .ayuda { color: #526977; font-size: .88rem; }
        .filtro-empresas { margin-top: 14px; }
        .filtro-empresas[hidden], .empresa-opcion[hidden] { display: none; }
        .filtro-empresas-fila { display: flex; gap: 8px; }
        .filtro-empresas-fila input { flex: 1 1 auto; }
        #filtroEmpresas { border-style: dotted; }
        #filtroEmpresas:focus { outline: 2px dashed #000; outline-offset: 2px; }
        .filtro-empresas-fila .limpiar-empresas { display: grid; flex: 0 0 46px; width: 46px; min-height: 46px; padding: 10px; place-items: center; border: 1px solid #aebfc8; background: #fff; color: #405e6c; }
        .filtro-empresas-fila .limpiar-empresas:hover:not(:disabled) { background: #e8f4f8; }
        .limpiar-empresas svg { width: 20px; height: 20px; }
        .estado-filtro-empresas { margin-top: 6px; }
        .lista-empresas { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr)); gap: 8px; margin-top: 12px; }
        .empresa-opcion { display: flex; align-items: flex-start; gap: 10px; min-width: 0; padding: 11px 12px; border: 1px solid #dbe5e9; border-radius: 8px; color: #263f4c; font-weight: 600; overflow-wrap: anywhere; cursor: pointer; }
        .empresa-opcion:has(input:checked) { border-color: #8abacb; background: #f1f8fb; }
        .rejilla { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; margin-top: 18px; }
        .opciones { display: grid; gap: 9px; }
        .opcion { display: flex; align-items: flex-start; gap: 10px; padding: 12px; border: 1px solid #dbe5e9; border-radius: 9px; cursor: pointer; }
        .opcion:has(input:checked) { border-color: #8abacb; background: #f1f8fb; }
        .opcion strong, .opcion small { display: block; }
        .opcion strong { color: #263f4c; }
        .opcion small { margin-top: 2px; color: #526977; font-size: .85rem; }
        .nota { margin-top: 15px; padding: 12px 14px; border-left: 3px solid #8bb9ca; border-radius: 4px 8px 8px 4px; background: #f3f8fa; color: #405e6c; font-size: .88rem; }
        .acciones { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 16px 24px; border-top: 1px solid #e4ecef; }
        .acciones-general { margin-top: 18px; padding: 0; border: 0; }
        button { flex: 0 0 auto; min-height: 44px; padding: 10px 18px; border: 0; border-radius: 8px; background: #236d8e; color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
        button:hover:not(:disabled) { background: #194f69; }
        button:disabled { opacity: .55; cursor: not-allowed; }
        .aviso { margin-bottom: 18px; padding: 13px 16px; border-radius: 8px; }
        .error { background: #fff0ef; color: #8c241d; }
        .advertencia { background: #fff7dd; color: #755b12; }
        .exito { background: #eaf6ed; color: #245c31; }
        @media (max-width: 700px) {
            body { padding: 20px 14px 32px; }
            .encabezado { display: block; }
            .contexto-empresa { margin-top: 18px; }
            .rejilla { grid-template-columns: 1fr; }
            .tarjeta-contenido { padding: 20px; }
            .acciones { align-items: stretch; flex-direction: column; padding: 16px 20px; }
            .acciones-general { padding: 0; }
            button { width: 100%; }
        }
    </style>
</head>
<body>
<main>
    <p class="ruta">Configuración › Preferencias</p>
    <header class="encabezado">
        <div>
            <h1>Preferencias</h1>
            <p class="introduccion">Personaliza las opciones que te ayudan a gestionar tu empresa con claridad y seguridad.</p>
        </div>
        <div class="contexto-empresa">
            <span>Empresa seleccionada</span>
            <strong><?= $h($empresa['nombre_empresa']) ?></strong>
        </div>
    </header>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($mensaje !== ''): ?><p class="aviso exito" role="status"><?= $h($mensaje) ?></p><?php endif; ?>
    <?php if ($advertencia !== ''): ?><p class="aviso advertencia" role="status"><?= $h($advertencia) ?></p><?php endif; ?>
    <form method="post" class="tarjeta">
        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
        <input type="hidden" name="guardarMoneda" value="1">
        <fieldset <?= !$configuracionDisponible ? 'disabled' : '' ?>>
            <div class="tarjeta-contenido">
                <div class="tarjeta-cabecera">
                    <span class="icono" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M15 8.5c-.6-.7-1.6-1-3-1-1.7 0-3 .8-3 2s1.2 1.8 3 2.1 3 1 3 2.3-1.3 2.1-3 2.1c-1.4 0-2.5-.4-3.2-1.2M12 5.5v13"/></svg></span>
                    <div>
                        <h2>Moneda sugerida</h2>
                        <p class="descripcion">Ahorra tiempo al registrar importes: la moneda aparecerá seleccionada, pero podrás cambiarla en cada formulario.</p>
                    </div>
                </div>
                <?php gestaloSelectorMoneda('monedaPreferida', 'monedaPreferida', $monedaPreferida ?? '',
                    $catalogoMonedas ?? [], etiqueta: 'Moneda preferida', vacio: 'Sin preferencia', descripcion: 'ayudaMoneda'); ?>
                <p id="ayudaMoneda" class="nota">Esta preferencia no convierte importes ni modifica registros existentes.</p>
                <fieldset class="grupo-empresas">
                    <legend>Aplicar a las empresas</legend>
                    <p class="ayuda">Selecciona una o varias empresas que administras.</p>
                    <div id="controlesFiltroEmpresas" class="filtro-empresas" hidden>
                        <label class="etiqueta" for="filtroEmpresas">Filtrar empresas por nombre</label>
                        <div class="filtro-empresas-fila">
                            <input id="filtroEmpresas" type="search" autocomplete="off" aria-controls="listaEmpresas" aria-describedby="estadoFiltroEmpresas">
                            <button id="limpiarFiltroEmpresas" class="limpiar-empresas" type="button" title="Borrar filtro" aria-label="Borrar filtro de empresas">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg>
                            </button>
                        </div>
                        <p id="estadoFiltroEmpresas" class="ayuda estado-filtro-empresas" role="status" aria-live="polite"></p>
                    </div>
                    <div id="listaEmpresas" class="lista-empresas">
                    <?php foreach ($empresasMoneda as $empresaMoneda): ?>
                        <label class="empresa-opcion"><input type="checkbox" name="empresasMoneda[]" value="<?= $h($empresaMoneda['id_empresa']) ?>"
                            <?= (int) $empresaMoneda['id_empresa'] === $idEmpresa ? 'checked' : '' ?>><span><?= $h($empresaMoneda['nombre_empresa']) ?></span></label>
                    <?php endforeach; ?>
                    </div>
                </fieldset>
            </div>
            <div class="acciones">
                <p class="ayuda">Solo se actualizarán las empresas seleccionadas.</p>
                <button type="submit">Guardar moneda sugerida</button>
            </div>
        </fieldset>
    </form>
    <form method="post">
        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
        <div class="rejilla">
            <section class="tarjeta" aria-labelledby="tituloConfirmaciones">
                <div class="tarjeta-contenido">
                    <div class="tarjeta-cabecera">
                        <span class="icono" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 4.5 6v5.5c0 4.6 3.1 7.8 7.5 9.5 4.4-1.7 7.5-4.9 7.5-9.5V6L12 3Z"/><path d="m9 12 2 2 4-4"/></svg></span>
                        <div>
                            <h2 id="tituloConfirmaciones">Confirmaciones</h2>
                            <p class="descripcion">Decide si quieres revisar las acciones antes de ejecutarlas.</p>
                        </div>
                    </div>
                    <fieldset>
                        <legend>Mostrar confirmaciones</legend>
                        <div class="opciones">
                            <label class="opcion"><input type="radio" name="confirmarAcciones" value="1" <?= $confirmarAcciones ? 'checked' : '' ?> <?= !$configuracionDisponible ? 'disabled' : '' ?>><span><strong>Activadas</strong><small>Revisar antes de realizar una acción.</small></span></label>
                            <label class="opcion"><input type="radio" name="confirmarAcciones" value="0" <?= !$confirmarAcciones ? 'checked' : '' ?> <?= !$configuracionDisponible ? 'disabled' : '' ?>><span><strong>Desactivadas</strong><small>Omitir las confirmaciones opcionales.</small></span></label>
                        </div>
                    </fieldset>
                    <p class="nota">Las validaciones y permisos se mantienen. Los diálogos que necesitan datos para completar una acción seguirán apareciendo.</p>
                </div>
            </section>
            <section class="tarjeta" aria-labelledby="tituloEnlaces">
                <div class="tarjeta-contenido">
                    <div class="tarjeta-cabecera">
                        <span class="icono" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span>
                        <div>
                            <h2 id="tituloEnlaces">Enlaces del personal</h2>
                            <p class="descripcion">Define cuánto tiempo estarán disponibles los enlaces temporales.</p>
                        </div>
                    </div>
                    <label class="etiqueta" for="vigenciaEnlacePersonal">Vigencia del enlace</label>
                    <select id="vigenciaEnlacePersonal" name="vigenciaEnlacePersonal" aria-describedby="ayudaEnlace" <?= !$configuracionDisponible ? 'disabled' : '' ?>>
                        <?php foreach ([24 => '24 horas', 48 => '48 horas', 72 => '72 horas', 168 => '7 días'] as $horas => $etiqueta): ?>
                            <option value="<?= $horas ?>" <?= $vigenciaEnlacePersonal === $horas ? 'selected' : '' ?>><?= $h($etiqueta) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p id="ayudaEnlace" class="nota">El enlace queda inválido al cambiar la contraseña temporal.</p>
                </div>
            </section>
        </div>
        <div class="acciones acciones-general">
            <p class="ayuda">Este botón guarda las opciones de confirmación y enlaces de la empresa seleccionada.</p>
            <button type="submit" <?= !$configuracionDisponible ? 'disabled' : '' ?>>Guardar estas preferencias</button>
        </div>
    </form>
</main>
<?php gestaloMostrarScriptFiltrarCombo(); ?>
<script id="script-filtro-empresas">
(() => {
    const controles = document.getElementById('controlesFiltroEmpresas');
    const filtro = document.getElementById('filtroEmpresas');
    const limpiar = document.getElementById('limpiarFiltroEmpresas');
    const estado = document.getElementById('estadoFiltroEmpresas');
    const opciones = Array.from(document.querySelectorAll('#listaEmpresas .empresa-opcion'));
    const normalizar = texto => texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
    const filtrar = () => {
        const busqueda = normalizar(filtro.value.trim());
        let visibles = 0;
        opciones.forEach(opcion => {
            opcion.hidden = !normalizar(opcion.querySelector('span').textContent).includes(busqueda);
            if (!opcion.hidden) visibles++;
        });
        estado.textContent = visibles === 0
            ? 'No hay empresas que coincidan. Las empresas seleccionadas se mantienen.'
            : `${visibles} ${visibles === 1 ? 'empresa coincide' : 'empresas coinciden'}. Las empresas seleccionadas se mantienen, aunque no estén visibles.`;
    };
    filtro.addEventListener('input', filtrar);
    filtro.addEventListener('keydown', evento => {
        if (evento.key === 'Enter') evento.preventDefault();
    });
    limpiar.addEventListener('click', () => {
        filtro.value = '';
        filtrar();
        filtro.focus();
    });
    controles.hidden = false;
    filtrar();
})();
</script>
</body>
</html>
