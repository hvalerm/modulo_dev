<?php
require_once __DIR__ . '/../../../Nucleo/util/db.php';
require_once __DIR__ . '/../../util/interacciones.php';
require_once __DIR__ . '/../../util/pestanas_plataformas.php';
require_once __DIR__ . '/../../util/moneda.php';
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
$confirmacion = gestaloLeerDecision('plataforma_configurar', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_configuracion_plataforma'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_configuracion_plataforma'][$idEmpresa]);
$flujoActivo = ($_GET['flujo'] ?? null) === '1' || ($_POST['flujo'] ?? null) === '1';
$colaPlataformas = is_array($_SESSION['gestalo_configuracion_plataformas'][$idEmpresa] ?? null)
    ? $_SESSION['gestalo_configuracion_plataformas'][$idEmpresa]
    : [];

function gestaloAvanzarConfiguracionPlataformas(int $idEmpresa, int $idPlataforma, bool $embed): void
{
    $cola = $_SESSION['gestalo_configuracion_plataformas'][$idEmpresa] ?? [];
    if (!$cola || (int) $cola[0] !== $idPlataforma) {
        throw new DomainException('El recorrido de configuración cambió. Vuelve a iniciarlo.');
    }
    array_shift($cola);
    $parametros = ['empresa' => $idEmpresa];
    if ($embed) $parametros['embed'] = '1';
    if ($cola) {
        $_SESSION['gestalo_configuracion_plataformas'][$idEmpresa] = $cola;
        $parametros['idPlataforma'] = (int) $cola[0];
        $parametros['flujo'] = '1';
        header('Location: configurar.php?' . http_build_query($parametros), true, 303);
    } else {
        $origen = $_SESSION['gestalo_origen_configuracion_plataformas'][$idEmpresa] ?? 'elegir';
        unset($_SESSION['gestalo_configuracion_plataformas'][$idEmpresa]);
        unset($_SESSION['gestalo_origen_configuracion_plataformas'][$idEmpresa]);
        $mensajeFinal = 'Recorrido finalizado. Puedes configurar las plataformas pendientes cuando quieras.';
        if ($origen === 'configurar') {
            $_SESSION['gestalo_configuracion_plataforma'][$idEmpresa] = $mensajeFinal;
            header('Location: configurar.php?' . http_build_query($parametros), true, 303);
        } else {
            $_SESSION['gestalo_plataformas'][$idEmpresa] = $mensajeFinal;
            header('Location: ../Elegir/elegir.php?' . http_build_query($parametros), true, 303);
        }
    }
    exit;
}

$accion = $metodo === 'POST' && is_string($_POST['accion'] ?? null) ? $_POST['accion'] : '';
$valorId = $metodo === 'POST' ? ($_POST['idPlataforma'] ?? null) : ($_GET['idPlataforma'] ?? null);
$idPlataforma = $valorId === null ? null : filter_var($valorId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$opciones = [];
$actual = null;
$soloLectura = false;
$datos = [];
$monedas = [];
$monedaSugerida = '';
$pendientes = [];
try {
    if ($error === '' && ($idPlataforma === false || ($metodo === 'POST' && $idPlataforma === null && $accion !== 'pendientes'))) {
        throw new InvalidArgumentException('Selecciona una plataforma válida.');
    }
    if ($metodo === 'POST' && $error === ''
        && (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf']))) {
        http_response_code(403);
        $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
    }
    if ($error === '' && $accion === 'omitir' && $flujoActivo && $idPlataforma !== null && $idPlataforma !== false) {
        gestaloAvanzarConfiguracionPlataformas($idEmpresa, $idPlataforma, ($_GET['embed'] ?? null) === '1');
    }
    $pdo = getGestaloPDO();
    $opciones = gestaloPlataformasHabilitadas($pdo, $idEmpresa);
    if ($error === '' && !$flujoActivo) {
        $pendientes = gestaloPlataformasConfiguracionPendiente($pdo, $idEmpresa, $opciones);
    }
    if ($error === '' && $accion === 'pendientes' && !$flujoActivo) {
        if ($pendientes) {
            $_SESSION['gestalo_configuracion_plataformas'][$idEmpresa] = $pendientes;
            $_SESSION['gestalo_origen_configuracion_plataformas'][$idEmpresa] = 'configurar';
            $parametros = ['empresa' => $idEmpresa, 'idPlataforma' => $pendientes[0], 'flujo' => '1'];
            if (($_GET['embed'] ?? null) === '1') $parametros['embed'] = '1';
            header('Location: configurar.php?' . http_build_query($parametros), true, 303);
            exit;
        }
        $mensaje = 'No hay plataformas pendientes de configuración.';
    }
    if ($error === '' && $flujoActivo && ($idPlataforma === null || !$colaPlataformas
        || (int) $colaPlataformas[0] !== $idPlataforma)) {
        throw new DomainException('El recorrido de configuración cambió. Vuelve a iniciarlo.');
    }
    if ($error === '' && $idPlataforma !== null && $idPlataforma !== false) {
        $actual = gestaloDatosConfiguracionPlataforma($pdo, $idEmpresa, $idPlataforma);
        $soloLectura = gestaloEsPlataformaDirecta($actual['plataforma']['nombrePlataforma']);
        $monedas = gestaloMonedas();
        $datos = $actual['configuracion'] ?? [];
        if ($metodo === 'GET' && !$soloLectura) {
            $monedaSugerida = gestaloMonedaPreferida($pdo, $idEmpresa) ?? '';
            if ($actual['configuracion'] === null) {
                $datos['moneda'] = $monedaSugerida;
            }
        }
        if ($metodo === 'POST' && !$soloLectura) {
            foreach (['modalidadCobro', 'porcentaje', 'monto', 'moneda', 'frecuenciaCobro', 'metodoPagoCargo', 'referenciaPagoExterna', 'vigenteDesde', 'vigenteHasta', 'condiciones'] as $campo) {
                $datos[$campo] = is_string($_POST[$campo] ?? null) ? $_POST[$campo] : '';
            }
        }
        if ($metodo === 'POST' && !$confirmacion['cancelada']) {
            gestaloExigirPlataformaConfigurable($actual['plataforma']);
            if (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'plataforma_configurar', $idEmpresa, $empresa['nombre_empresa'], $actual)) {
                gestaloGuardarConfiguracionPlataforma($pdo, $idEmpresa, $idPlataforma, $_POST, $confirmacion['antes']);
                $_SESSION['gestalo_configuracion_plataforma'][$idEmpresa] = $confirmacion['sinCambios']
                    ? 'No hay cambios que guardar.' : 'La configuración se guardó correctamente.';
                $parametros = ['empresa' => $idEmpresa, 'idPlataforma' => $idPlataforma];
                if (($_GET['embed'] ?? null) === '1') $parametros['embed'] = '1';
                if ($flujoActivo) {
                    unset($_SESSION['gestalo_configuracion_plataforma'][$idEmpresa]);
                    gestaloAvanzarConfiguracionPlataformas($idEmpresa, $idPlataforma, ($_GET['embed'] ?? null) === '1');
                }
                header('Location: configurar.php?' . http_build_query($parametros), true, 303);
                exit;
            }
        }
    }
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    $error = $e->getMessage();
} catch (DomainException $e) {
    http_response_code(409);
    $error = $e->getMessage();
} catch (PDOException $e) {
    error_log('GESTALO: no se pudo cargar o guardar la configuración de plataforma: ' . $e->getMessage());
    if (($e->errorInfo[1] ?? null) === 3819 && str_contains($e->getMessage(), 'chk_configuracion_modalidad')
        && ($datos['modalidadCobro'] ?? '') === 'suscripcion' && ($datos['vigenteDesde'] ?? '') === '') {
        http_response_code(409);
        $error = 'La base de datos aún exige una fecha de inicio para las suscripciones. Contacta al administrador para actualizar esta restricción.';
    } else {
        http_response_code(503);
        $error = 'No se pudo cargar o guardar la configuración. Inténtalo más tarde.';
    }
} catch (RuntimeException $e) {
    error_log('GESTALO: no se pudo cargar o guardar la configuración de plataforma: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudo cargar o guardar la configuración. Inténtalo más tarde.';
}
if ($error !== '') $confirmacion['pendiente'] = null;
$valor = static fn(string $campo): string => is_string($datos[$campo] ?? null) ? $datos[$campo] : '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mis plataformas | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 850px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; }
        .contexto-empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; color: #123f57; font-weight: 600; overflow-wrap: anywhere; }
        .contexto-empresa strong { font-size: 1.2em; }
        label { display: block; margin-top: 12px; font-weight: 600; }
        input, select, textarea { width: 100%; margin-top: 7px; padding: 11px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        textarea { min-height: 90px; resize: vertical; }
        #form-configurar[inert] { opacity: .6; }
        button { margin-top: 22px; padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        .error { margin-top: 18px; padding: 12px; border-radius: 7px; background: #fff0ef; color: #8c241d; }
        fieldset { border: 0; margin: 0; padding: 0; min-width: 0; }
        .gestalo-flujo-superior { display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 16px; }
        .gestalo-flujo-superior h1 { margin: 0; }
        .gestalo-flujo-superior button { margin: 0; }
        .gestalo-flujo-superior .gestalo-omitir { background: #526977; }
        .gestalo-mensaje-bienvenida { margin: 18px 0; padding: 16px 18px; border: 1px solid #b8d9e8; border-radius: 10px; background: linear-gradient(135deg, #edf8fc, #f7fbef); color: #184a60; font-size: 1.05em; line-height: 1.5; }
        .gestalo-mensaje-bienvenida strong { display: block; margin-bottom: 4px; color: #236d8e; }
        .filtro-plataforma { display: flex; gap: 8px; align-items: end; }
        .filtro-plataforma input { flex: 1; min-width: 0; }
        .filtro-plataforma button { flex-shrink: 0; margin: 0; padding: 11px; background: #b52b2b; }
        .filtro-plataforma svg { display: block; width: 22px; height: 22px; }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 20px; } }
    </style>
    <link rel="stylesheet" href="../../../Nucleo/pestanas.css">
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p>Configuración › Mis plataformas</p>
    <div class="gestalo-flujo-superior">
        <h1>Mis plataformas</h1>
        <?php if ($flujoActivo && $idPlataforma !== null && $idPlataforma !== false): ?>
            <form method="post">
                <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                <input type="hidden" name="idPlataforma" value="<?= $h($idPlataforma) ?>">
                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                <input type="hidden" name="flujo" value="1">
                <button class="gestalo-omitir" type="submit" name="accion" value="omitir">Omitir por ahora</button>
            </form>
        <?php elseif (!$flujoActivo && $pendientes): ?>
            <form method="post">
                <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                <button type="submit" name="accion" value="pendientes">Configurar plataformas pendientes</button>
            </form>
        <?php endif; ?>
    </div>
    <?php if ($flujoActivo): ?>
        <p class="gestalo-mensaje-bienvenida"><strong>¡Tus plataformas ya están guardadas!</strong> Puedes configurarlas ahora y aprovechar cada oportunidad con tranquilidad. Si prefieres hacerlo después, también estará esperando por ti.</p>
    <?php endif; ?>
    <p class="contexto-empresa">Configurando plataformas de empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php gestaloMostrarPestanasPlataformas(
        $idEmpresa,
        ($_GET['embed'] ?? null) === '1',
        'configurar',
        $flujoActivo && $idPlataforma !== null && $idPlataforma !== false
            && $colaPlataformas && (int) $colaPlataformas[0] === $idPlataforma
    ); ?>
    <?php if ($error !== ''): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if (!$flujoActivo): ?>
    <form method="get">
        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
        <?php if (($_GET['embed'] ?? null) === '1'): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
        <div id="controles-filtro-plataforma" hidden>
            <label for="filtro-plataforma">Filtrar plataformas seleccionadas</label>
            <div class="filtro-plataforma">
                <input id="filtro-plataforma" type="search" autocomplete="off" aria-controls="seleccionar-plataforma" aria-describedby="resultado-filtro-plataforma">
                <button id="limpiar-filtro-plataforma" type="button" title="Borrar filtro" aria-label="Borrar filtro de plataformas">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg>
                </button>
            </div>
            <p id="resultado-filtro-plataforma" role="status" aria-live="polite"></p>
        </div>
        <label for="seleccionar-plataforma">Plataforma seleccionada</label>
        <select id="seleccionar-plataforma" name="idPlataforma" required>
            <option value="">Selecciona una plataforma</option>
            <?php foreach ($opciones as $opcion): ?>
                <option value="<?= $h($opcion['idPlataforma']) ?>"<?= (int) $opcion['idPlataforma'] === $idPlataforma ? ' selected' : '' ?>><?= $h($opcion['nombrePlataforma']) ?></option>
            <?php endforeach; ?>
        </select>
        <noscript><button type="submit">Cargar plataforma</button></noscript>
    </form>
    <?php endif; ?>
    <?php if ($actual !== null): ?>
        <?php
        $nombrePlataforma = $actual['plataforma']['nombrePlataforma'];
        $ejemplosReferencia = 'Ej1: factura de ' . $nombrePlataforma . ' 123 | Ej2: pago de '
            . $nombrePlataforma . ' 456 | Ej3: transferencia 789';
        ?>
        <h2><?= $h($actual['plataforma']['nombrePlataforma']) ?></h2>
        <?php if ($soloLectura): ?>
            <p>La configuración de Directo es de solo lectura.</p>
            <?php if ($actual['configuracion'] === null): ?><p>Directo no tiene configuración registrada. Contacta al administrador.</p><?php endif; ?>
        <?php endif; ?>
        <form id="form-configurar" method="post" data-gestalo-edicion-pendiente="<?= $metodo === 'POST' ? '1' : '0' ?>">
            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
            <input type="hidden" name="idPlataforma" value="<?= $h($idPlataforma) ?>">
            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
            <?php if ($flujoActivo): ?><input type="hidden" name="flujo" value="1"><?php endif; ?>
            <fieldset<?= $soloLectura ? ' disabled' : '' ?>>
            <label for="modalidadCobro">Modalidad de cobro</label>
            <select id="modalidadCobro" name="modalidadCobro" required>
                <option value=""><?= $soloLectura ? 'Sin configurar' : 'Selecciona una modalidad' ?></option>
                <?php foreach (['porcentaje' => 'Porcentaje', 'suscripcion' => 'Suscripción', 'monto_fijo' => 'Monto fijo', 'gratuito' => 'Gratuito'] as $codigo => $nombre): ?>
                    <option value="<?= $h($codigo) ?>"<?= $valor('modalidadCobro') === $codigo ? ' selected' : '' ?>><?= $h($nombre) ?></option>
                <?php endforeach; ?>
            </select>
            <div id="campo-porcentaje">
                <label for="porcentaje">Porcentaje</label>
                <input id="porcentaje" name="porcentaje" type="number" min="0.0001" max="100" step="0.0001" value="<?= $h($valor('porcentaje')) ?>">
            </div>
            <div id="campos-monto">
                <label for="monto">Monto</label>
                <input id="monto" name="monto" type="number" min="0.01" max="99999999999.99" step="0.01" value="<?= $h($valor('monto')) ?>">
                <?php gestaloSelectorMoneda('moneda', 'moneda', $valor('moneda'), $monedas,
                    vacio: $soloLectura ? 'No aplica' : 'Selecciona una moneda', monedaSugerida: $monedaSugerida); ?>
            </div>
            <div id="campo-frecuencia">
                <label for="frecuenciaCobro">Frecuencia de cobro</label>
                <select id="frecuenciaCobro" name="frecuenciaCobro">
                    <option value=""><?= $soloLectura ? 'No aplica' : 'Selecciona una frecuencia' ?></option>
                    <?php foreach (['por_reserva' => 'Por reserva', 'mensual' => 'Mensual', 'anual' => 'Anual'] as $codigo => $nombre): ?>
                        <option value="<?= $h($codigo) ?>"<?= $valor('frecuenciaCobro') === $codigo ? ' selected' : '' ?>><?= $h($nombre) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <p>Porcentaje y monto fijo: por reserva. Suscripción: mensual o anual. Gratuito: sin frecuencia.</p>
            <div id="campos-pago">
                <label for="metodoPagoCargo">Método de pago del cargo (opcional)</label>
                <select id="metodoPagoCargo" name="metodoPagoCargo">
                    <option value="">Sin especificar</option>
                    <?php foreach (gestaloMetodosPagoCargo() as $codigo => $nombre): ?>
                        <option value="<?= $h($codigo) ?>"<?= $valor('metodoPagoCargo') === $codigo ? ' selected' : '' ?>><?= $h($nombre) ?></option>
                    <?php endforeach; ?>
                </select>
                <label for="referenciaPagoExterna">Referencia de pago externa (opcional)</label>
                <input id="referenciaPagoExterna" name="referenciaPagoExterna" type="text" maxlength="120" placeholder="<?= $h($ejemplosReferencia) ?>" value="<?= $h($valor('referenciaPagoExterna')) ?>" aria-describedby="ayuda-referencia ejemplos-referencia">
                <p id="ayuda-referencia">Identificador de un acuerdo, factura o pago asociado a la plataforma. Es solo informativo y no realiza pagos. No ingreses números de tarjeta ni CVV.</p>
                <p id="ejemplos-referencia">Ejemplos ficticios, no formatos oficiales: <?= $h($ejemplosReferencia) ?>.</p>
            </div>
            <div id="campos-vigencia"<?= $valor('modalidadCobro') !== 'suscripcion' ? ' hidden' : '' ?>>
                <label for="vigenteDesde">Vigente desde (opcional)</label>
                <input id="vigenteDesde" name="vigenteDesde" type="date" min="1000-01-01" value="<?= $h($valor('vigenteDesde')) ?>">
                <label for="vigenteHasta">Vigente hasta (opcional)</label>
                <input id="vigenteHasta" name="vigenteHasta" type="date" min="1000-01-01" value="<?= $h($valor('vigenteHasta')) ?>">
            </div>
            <noscript><p>Para porcentaje o gratuito, deja la moneda sin seleccionar. Para editar las fechas opcionales, guarda primero la modalidad Suscripción y vuelve a cargar la plataforma.</p></noscript>
            <label for="condiciones">Condiciones</label>
            <textarea id="condiciones" name="condiciones" maxlength="500"><?= $h($valor('condiciones')) ?></textarea>
            <button type="submit">Guardar configuración</button>
            </fieldset>
        </form>
    <?php elseif (!$opciones && $error === ''): ?>
        <p>Esta empresa no tiene plataformas habilitadas. Elígelas primero.</p>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
<script>
(() => {
    const principal = document.querySelector('main');
    const cachePermitida = <?= $metodo === 'GET' && !$flujoActivo && $error === '' && $confirmacion['pendiente'] === null ? 'true' : 'false' ?>;
    const paginas = new Map();
    let urlActual = new URL(window.location.href);
    let secuencia = 0;
    let filtroActual = '';
    if (cachePermitida) paginas.set(urlActual.searchParams.get('idPlataforma') || '', principal.innerHTML);

    const activarCampos = () => {
        const modalidad = document.getElementById('modalidadCobro');
        if (!modalidad || modalidad.matches(':disabled')) return;
        const frecuencia = document.getElementById('frecuenciaCobro');
        const porcentajes = document.getElementById('campo-porcentaje');
        const montos = document.getElementById('campos-monto');
        const moneda = document.getElementById('moneda');
        const campoFrecuencia = document.getElementById('campo-frecuencia');
        const camposPago = document.getElementById('campos-pago');
        const camposVigencia = document.getElementById('campos-vigencia');
        const opciones = { porcentaje: ['por_reserva'], monto_fijo: ['por_reserva'], suscripcion: ['mensual', 'anual'], gratuito: [] };
        const actualizar = () => {
            const tipo = modalidad.value;
            const permitidas = opciones[tipo] || [];
            porcentajes.hidden = tipo !== 'porcentaje';
            montos.hidden = tipo !== 'monto_fijo' && tipo !== 'suscripcion';
            if (!montos.hidden && moneda.value === '' && !moneda.dataset.modificada) {
                moneda.value = moneda.dataset.monedaSugerida;
            }
            campoFrecuencia.hidden = tipo === 'gratuito' || tipo === '';
            camposPago.hidden = tipo === 'gratuito' || tipo === '';
            camposVigencia.hidden = tipo !== 'suscripcion';
            porcentajes.querySelectorAll('input').forEach(campo => { campo.disabled = porcentajes.hidden; campo.required = !porcentajes.hidden; });
            montos.querySelectorAll('input, select').forEach(campo => {
                campo.disabled = montos.hidden;
                campo.required = !montos.hidden && campo.type !== 'search';
            });
            if (!montos.hidden) window.gestaloIniciarFiltrosMoneda(montos);
            frecuencia.disabled = campoFrecuencia.hidden;
            camposPago.querySelectorAll('input, select').forEach(campo => { campo.disabled = camposPago.hidden; });
            frecuencia.required = !campoFrecuencia.hidden;
            Array.from(frecuencia.options).forEach(opcion => {
                if (opcion.value !== '') {
                    opcion.hidden = !permitidas.includes(opcion.value);
                    opcion.disabled = opcion.hidden;
                }
            });
            if (!permitidas.includes(frecuencia.value)) frecuencia.value = permitidas.length === 1 ? permitidas[0] : '';
        };
        modalidad.addEventListener('change', actualizar);
        moneda.addEventListener('change', () => { moneda.dataset.modificada = '1'; });
        actualizar();
    };

    const activar = () => {
        const selector = document.getElementById('seleccionar-plataforma');
        if (selector) {
            const controlesFiltro = document.getElementById('controles-filtro-plataforma');
            const filtro = document.getElementById('filtro-plataforma');
            const resultado = document.getElementById('resultado-filtro-plataforma');
            const limpiar = document.getElementById('limpiar-filtro-plataforma');
            const plataformaCargada = selector.value;
            controlesFiltro.hidden = false;
            const normalizar = texto => texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
            const textoSeleccionado = selector.selectedOptions[0]?.textContent || '';
            if (filtroActual && (!plataformaCargada
                || !normalizar(textoSeleccionado).includes(normalizar(filtroActual.trim())))) filtroActual = '';
            filtro.value = filtroActual;
            filtro.addEventListener('input', () => { filtroActual = filtro.value; });
            window.gestaloFiltrarCombo(filtro, selector, undefined, {
                conservarSeleccion: true,
                alFiltrar: cantidad => {
                    resultado.textContent = cantidad === 1
                        ? '1 plataforma coincide con el filtro y se seleccionó automáticamente.'
                        : `${cantidad} plataformas coinciden con el filtro.`;
                    if (cantidad !== 1 && selector.value !== '') resultado.textContent += ' La selección actual se conserva.';
                },
            });
            if (filtroActual !== '') filtro.dispatchEvent(new Event('input'));
            limpiar.addEventListener('click', () => {
                filtro.value = '';
                filtro.dispatchEvent(new Event('input', { bubbles: true }));
                filtro.focus();
            });
            selector.addEventListener('change', () => {
                if (selector.value === '' || selector.value === plataformaCargada) return;
                const configurar = document.getElementById('form-configurar');
                const modificado = configurar && (
                    configurar.dataset.gestaloEdicionPendiente === '1'
                    || (configurar.dataset.gestaloEstadoInicial !== undefined
                        && new URLSearchParams(new FormData(configurar)).toString() !== configurar.dataset.gestaloEstadoInicial)
                );
                if (modificado && !window.confirm('Hay cambios sin guardar. ¿Deseas descartarlos y cambiar de plataforma?')) {
                    filtro.value = '';
                    filtro.dispatchEvent(new Event('input'));
                    selector.value = plataformaCargada;
                }
            });
            if (!cachePermitida) {
                selector.addEventListener('change', () => {
                    if (selector.value !== '' && selector.value !== plataformaCargada) selector.form.requestSubmit();
                });
            } else {
                const aviso = document.createElement('p');
                aviso.textContent = 'Las plataformas consultadas se conservan temporalmente. Actualiza los datos para ver cambios de otra sesión.';
                const boton = document.createElement('button');
                boton.type = 'button';
                boton.textContent = 'Actualizar datos';
                boton.addEventListener('click', () => window.location.reload());
                const error = document.createElement('p');
                error.className = 'error';
                error.setAttribute('role', 'alert');
                error.hidden = true;
                const progreso = document.createElement('p');
                progreso.setAttribute('role', 'status');
                progreso.textContent = 'Cargando plataforma...';
                progreso.hidden = true;
                selector.form.append(aviso, boton, progreso, error);
                selector.addEventListener('change', async () => {
                    if (selector.value === '' || selector.value === plataformaCargada) return;
                    const destino = new URL(selector.form.action);
                    destino.search = new URLSearchParams(new FormData(selector.form)).toString();
                    const configurar = document.getElementById('form-configurar');
                    if (configurar) configurar.inert = true;
                    selector.disabled = true;
                    filtro.disabled = true;
                    limpiar.disabled = true;
                    progreso.hidden = false;
                    error.hidden = true;
                    const solicitud = ++secuencia;
                    try {
                        await cargar(destino, true, solicitud);
                    } catch (fallo) {
                        if (solicitud !== secuencia) return;
                        console.error('GESTALO: no se pudo cargar la plataforma.', fallo);
                        selector.disabled = false;
                        filtro.disabled = false;
                        limpiar.disabled = false;
                        if (configurar) configurar.inert = false;
                        progreso.hidden = true;
                        filtro.value = '';
                        filtro.dispatchEvent(new Event('input'));
                        selector.value = plataformaCargada;
                        error.textContent = 'No se pudo cargar la plataforma. Inténtalo de nuevo o actualiza los datos.';
                        error.hidden = false;
                    }
                });
            }
        }
        activarCampos();
        const formularioConfiguracion = document.getElementById('form-configurar');
        if (formularioConfiguracion) {
            formularioConfiguracion.dataset.gestaloEstadoInicial = new URLSearchParams(new FormData(formularioConfiguracion)).toString();
        }
    };

    const cargar = async (destino, agregarHistorial, solicitud) => {
        const clave = destino.searchParams.get('idPlataforma') || '';
        if (!paginas.has(clave)) {
            const respuesta = await fetch(destino, { credentials: 'same-origin', cache: 'no-store' });
            if (!respuesta.ok) throw new Error('Respuesta HTTP ' + respuesta.status);
            const pagina = new DOMParser().parseFromString(await respuesta.text(), 'text/html');
            const contenido = pagina.querySelector('main');
            if (!contenido || contenido.querySelector('.error') || !contenido.querySelector('#seleccionar-plataforma')) {
                throw new Error('La respuesta no contiene una configuración válida.');
            }
            if (solicitud !== secuencia) return;
            paginas.set(clave, contenido.innerHTML);
        }
        if (solicitud !== secuencia) return;
        principal.innerHTML = paginas.get(clave);
        urlActual = destino;
        if (agregarHistorial) window.history.pushState(null, '', destino);
        activar();
    };

    if (cachePermitida) {
        window.addEventListener('popstate', async () => {
            const solicitud = ++secuencia;
            try {
                await cargar(new URL(window.location.href), false, solicitud);
            } catch (fallo) {
                if (solicitud !== secuencia) return;
                console.error('GESTALO: no se pudo restaurar la plataforma.', fallo);
                window.location.reload();
            }
        });
        window.addEventListener('pagehide', () => { paginas.clear(); secuencia++; });
    }
    activar();
})();
</script>
</body>
</html>
