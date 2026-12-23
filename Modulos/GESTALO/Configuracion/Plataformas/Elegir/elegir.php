<?php
require_once __DIR__ . '/../../../Nucleo/util/db.php';
require_once __DIR__ . '/../../util/interacciones.php';
require_once __DIR__ . '/../../util/pestanas_plataformas.php';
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
$accion = ($_GET['recargar'] ?? null) === '1' ? 'plataformas_recargar' : 'plataformas_elegir';
$confirmacion = gestaloLeerDecision($accion, $idEmpresa, $csrf);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_plataformas'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_plataformas'][$idEmpresa]);

if ($metodo === 'POST' && !$confirmacion['cancelada'] && $error === '') {
    $token = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
    if (!hash_equals($csrf, $token)) {
        http_response_code(403);
        $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
    } else {
        try {
            $pdo = getGestaloPDO();
            if (gestaloConfirmarProcesamiento($confirmacion, $pdo, $accion, $idEmpresa, $empresa['nombre_empresa'])) {
                if ($accion === 'plataformas_recargar') {
                    $_SESSION['gestalo_plataformas'][$idEmpresa] = 'Se cargó la selección guardada.';
                    $parametros = ['empresa' => $idEmpresa];
                    if (($_GET['embed'] ?? null) === '1') $parametros['embed'] = '1';
                    header('Location: elegir.php?' . http_build_query($parametros), true, 303);
                    exit;
                }
                gestaloGuardarPlataformas($pdo, $idEmpresa, $_POST['plataformas'], $confirmacion['antes']);
                $recientes = gestaloPlataformasRecienSeleccionadas($confirmacion['antes'], $_POST['plataformas']);
                $_SESSION['gestalo_plataformas'][$idEmpresa] = $confirmacion['sinCambios']
                    ? 'No hay cambios que guardar.' : 'Las plataformas se guardaron correctamente.';
                $parametros = ['empresa' => $idEmpresa];
                if (($_GET['embed'] ?? null) === '1') {
                    $parametros['embed'] = '1';
                }
                if ($recientes) {
                    $_SESSION['gestalo_configuracion_plataformas'][$idEmpresa] = $recientes;
                    unset($_SESSION['gestalo_origen_configuracion_plataformas'][$idEmpresa]);
                    $parametros['idPlataforma'] = $recientes[0];
                    $parametros['flujo'] = '1';
                    header('Location: ../Configurar/configurar.php?' . http_build_query($parametros), true, 303);
                    exit;
                }
                header('Location: elegir.php?' . http_build_query($parametros), true, 303);
                exit;
            }
        } catch (InvalidArgumentException $e) {
            http_response_code(400);
            $error = $e->getMessage();
        } catch (DomainException $e) {
            http_response_code(409);
            $error = $e->getMessage();
        } catch (PDOException | RuntimeException $e) {
            error_log('GESTALO: no se pudieron guardar las plataformas: ' . $e->getMessage());
            http_response_code(503);
            $error = 'No se pudieron guardar las plataformas. Inténtalo más tarde.';
        }
    }
}

$plataformas = [];
$seleccion = [];
$confirmarAcciones = true;
try {
    $pdo = getGestaloPDO();
    $confirmarAcciones = gestaloConfirmacionesHabilitadas($pdo, $idEmpresa);
    $plataformas = gestaloListarPlataformas($pdo, $idEmpresa);
    if ($metodo === 'POST' && $error === '') {
        $seleccion = gestaloCompletarSeleccionPlataformas(
            gestaloValidarPlataformas($_POST['plataformas'] ?? [], $plataformas), $plataformas
        );
    } else {
        foreach ($plataformas as $plataforma) {
            if ($plataforma['habilitado'] === 1) {
                $seleccion[] = $plataforma['idPlataforma'];
            }
        }
    }
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    $error = $e->getMessage();
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudo cargar el catálogo de plataformas: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudieron cargar las plataformas. Inténtalo más tarde.';
}
if ($error !== '') {
    $confirmacion['pendiente'] = null;
}
$parametrosFormulario = ['empresa' => $idEmpresa];
if (($_GET['embed'] ?? null) === '1') $parametrosFormulario['embed'] = '1';
$urlGuardar = 'elegir.php?' . http_build_query($parametrosFormulario);
$urlRecargar = 'elegir.php?' . http_build_query($parametrosFormulario + ['recargar' => '1']);
$filtro = $accion === 'plataformas_recargar' && is_string($_POST['filtro_plataformas'] ?? null)
    ? $_POST['filtro_plataformas'] : '';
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
        main { max-width: 800px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        h1 { margin: 0 0 8px; }
        p { color: #526977; }
        .contexto-empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; color: #123f57; font-weight: 600; overflow-wrap: anywhere; }
        .contexto-empresa strong { font-size: 1.2em; font-weight: 800; }
        fieldset { border: 1px solid #dce4e8; border-radius: 8px; padding: 16px; }
        legend { font-weight: 600; }
        .opcion { display: block; padding: 8px 0; overflow-wrap: anywhere; }
        .opcion[hidden] { display: none; }
        .cabecera-plataformas { display: flex; flex-wrap: wrap; align-items: flex-start; gap: 8px 16px; }
        .seleccion-general { flex: 1 1 240px; min-width: 0; }
        .seleccion-general label { display: block; padding: 8px 0; font-weight: 700; }
        .seleccion-general p { margin: 0 0 8px; font-size: .9em; }
        .separador-plataformas { border: 0; border-top: 1px solid #dce4e8; margin: 12px 0; }
        .filtro-etiqueta { display: block; margin: 0 0 7px; font-weight: 600; }
        .filtro-plataformas { display: flex; gap: 8px; margin-bottom: 18px; }
        .filtro-plataformas input { flex: 1; min-width: 0; padding: 11px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        .filtro-plataformas button { margin: 0; padding: 11px; background: #b52b2b; }
        .filtro-plataformas svg { display: block; width: 22px; height: 22px; }
        input[type=checkbox] { width: 18px; height: 18px; vertical-align: middle; margin-right: 8px; }
        button { margin-top: 20px; padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        .guardar-superior { margin: 0 0 20px; }
        .guardar-principal { display: inline-flex; align-items: center; justify-content: center; gap: 10px; min-height: 52px; padding: 14px 20px; border-radius: 9px; background: #175c78; box-shadow: 0 3px 8px rgba(23, 92, 120, .22); font-size: 1.05rem; font-weight: 750; }
        .guardar-principal:hover { background: #104a62; box-shadow: 0 5px 12px rgba(23, 92, 120, .3); transform: translateY(-1px); filter: none; }
        .guardar-principal svg { width: 21px; height: 21px; flex: 0 0 auto; }
        .cargar-guardadas { margin: 0 0 0 auto; background: #526977; }
        button:hover { filter: brightness(.9); }
        .error { padding: 12px; border-radius: 7px; background: #fff0ef; color: #8c241d; }
        @media (max-width: 560px) {
            body { padding: 12px; }
            main { padding: 20px; }
            .guardar-principal { width: 100%; }
        }
    </style>
    <link rel="stylesheet" href="../../../Nucleo/pestanas.css">
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p>Configuración › Mis plataformas</p>
    <h1>Mis plataformas</h1>
    <p class="contexto-empresa">Realizando cambios a empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php gestaloMostrarPestanasPlataformas($idEmpresa, ($_GET['embed'] ?? null) === '1', 'seleccionar'); ?>
    <p>Selecciona las plataformas que utiliza esta empresa.</p>
    <?php if ($error !== ''): ?>
        <p class="error" role="alert"><?= $h($error) ?></p>
    <?php elseif (!$plataformas): ?>
        <p>No hay plataformas disponibles. Contacta al administrador.</p>
    <?php else: ?>
        <form id="form-elegir" method="post" action="<?= $h($urlGuardar) ?>">
            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
            <button type="submit" class="guardar-principal guardar-superior">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                    <path d="m5 12 4 4L19 6"></path>
                </svg>
                <span>Guardar plataformas</span>
            </button>
            <div id="controles-filtro" hidden>
                <label class="filtro-etiqueta" for="filtro-plataformas">Filtrar plataformas</label>
                <div class="filtro-plataformas">
                    <input id="filtro-plataformas" name="filtro_plataformas" type="search" maxlength="50" autocomplete="off" aria-controls="lista-plataformas" value="<?= $h($filtro) ?>">
                    <button id="limpiar-filtro-plataformas" type="button" title="Borrar filtro" aria-label="Borrar filtro">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg>
                    </button>
                </div>
            </div>
            <fieldset>
                <legend>Plataformas disponibles</legend>
                <div class="cabecera-plataformas">
                    <div id="seleccion-general" class="seleccion-general" hidden>
                        <label for="seleccionar-todas"><input id="seleccionar-todas" type="checkbox" aria-controls="lista-plataformas" aria-describedby="ayuda-seleccion-general">Seleccionar todas las plataformas</label>
                        <p id="ayuda-seleccion-general">Incluye las plataformas ocultas por el filtro; Directo no se modifica. <span id="estado-seleccion-general" role="status"></span></p>
                    </div>
                    <button class="cargar-guardadas" type="submit" formaction="<?= $h($urlRecargar) ?>">Cargar selección guardada</button>
                </div>
                <hr class="separador-plataformas">
                <div id="lista-plataformas">
                <?php foreach ($plataformas as $plataforma): ?>
                    <label class="opcion">
                        <input type="checkbox" name="plataformas[]" value="<?= $h($plataforma['idPlataforma']) ?>" data-guardada="<?= $plataforma['habilitado'] === 1 ? '1' : '0' ?>"<?= in_array($plataforma['idPlataforma'], $seleccion, true) ? ' checked' : '' ?><?= gestaloEsPlataformaDirecta($plataforma['nombrePlataforma']) ? ' disabled' : '' ?>>
                        <span class="nombre-plataforma"><?= $h($plataforma['nombrePlataforma']) ?></span>
                        <?php if (gestaloEsPlataformaDirecta($plataforma['nombrePlataforma'])): ?> (selección no modificable)<?php endif; ?>
                    </label>
                <?php endforeach; ?>
                </div>
                <p id="sin-resultados-plataformas" role="status" hidden>No hay plataformas que coincidan con el filtro.</p>
            </fieldset>
            <button type="submit" class="guardar-principal">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                    <path d="m5 12 4 4L19 6"></path>
                </svg>
                <span>Guardar plataformas</span>
            </button>
        </form>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
<?php if ($error === '' && $plataformas && $confirmarAcciones): ?>
    <dialog id="dialogo-recarga-local" class="gestalo-dialogo" aria-labelledby="titulo-recarga-local" aria-describedby="pregunta-recarga-local">
        <h2 id="titulo-recarga-local">Cargar selección guardada</h2>
        <p id="pregunta-recarga-local">¿Deseas descartar los cambios sin guardar y cargar la selección guardada al abrir esta página?</p>
        <p>Si la selección cambió en otra sesión, actualiza la página para consultar los datos más recientes.</p>
        <dl>
            <dt>Plataformas seleccionadas</dt>
            <dd>Anterior: <span id="seleccion-actual-local"></span><br>Nueva: <span id="seleccion-guardada-local"></span></dd>
        </dl>
        <div class="decisiones">
            <button type="button" value="aceptar">Aceptar</button>
            <button type="button" value="cancelar" autofocus>Cancelar</button>
        </div>
    </dialog>
    <div id="aviso-recarga-local" class="gestalo-notificacion" role="status" aria-live="polite" hidden></div>
<?php endif; ?>
<script>
    const filtroPlataformas = document.getElementById('filtro-plataformas');
    if (filtroPlataformas) {
        const opcionesPlataformas = Array.from(document.querySelectorAll('#lista-plataformas .opcion'));
        const casillasEditables = Array.from(document.querySelectorAll('#lista-plataformas input[type="checkbox"]:not(:disabled)'));
        const casillasPlataformas = Array.from(document.querySelectorAll('#lista-plataformas input[type="checkbox"]'));
        const seleccionarTodas = document.getElementById('seleccionar-todas');
        const estadoSeleccion = document.getElementById('estado-seleccion-general');
        const sinResultados = document.getElementById('sin-resultados-plataformas');
        const normalizar = texto => texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
        const actualizarSeleccionGeneral = () => {
            const seleccionadas = casillasEditables.filter(casilla => casilla.checked).length;
            seleccionarTodas.disabled = casillasEditables.length === 0;
            seleccionarTodas.checked = casillasEditables.length > 0 && seleccionadas === casillasEditables.length;
            seleccionarTodas.indeterminate = seleccionadas > 0 && seleccionadas < casillasEditables.length;
            estadoSeleccion.textContent = casillasEditables.length === 0 ? 'No hay plataformas modificables.'
                : seleccionarTodas.checked ? 'Todas seleccionadas.'
                : seleccionarTodas.indeterminate ? 'Selección parcial.' : 'Ninguna seleccionada.';
        };
        seleccionarTodas.addEventListener('change', () => {
            casillasEditables.forEach(casilla => { casilla.checked = seleccionarTodas.checked; });
            actualizarSeleccionGeneral();
        });
        casillasEditables.forEach(casilla => casilla.addEventListener('change', actualizarSeleccionGeneral));
        const formularioElegir = document.getElementById('form-elegir');
        const botonRecargar = formularioElegir.querySelector('.cargar-guardadas');
        const dialogoRecarga = document.getElementById('dialogo-recarga-local');
        const avisoRecarga = document.getElementById('aviso-recarga-local');
        if (dialogoRecarga && typeof dialogoRecarga.showModal === 'function') {
            const nombresSeleccion = condicion => casillasPlataformas.filter(condicion)
                .map(casilla => casilla.closest('.opcion').querySelector('.nombre-plataforma').textContent.trim())
                .join(', ') || 'Ninguna';
            let cerrandoRecarga = false;
            const cerrarRecarga = aceptar => {
                if (cerrandoRecarga) return;
                cerrandoRecarga = true;
                dialogoRecarga.querySelectorAll('button').forEach(boton => { boton.disabled = true; });
                let terminado = false;
                const terminar = () => {
                    if (terminado) return;
                    terminado = true;
                    dialogoRecarga.removeEventListener('animationend', alTerminarAnimacion);
                    dialogoRecarga.close();
                    dialogoRecarga.classList.remove('cerrando');
                    dialogoRecarga.querySelectorAll('button').forEach(boton => { boton.disabled = false; });
                    cerrandoRecarga = false;
                    if (aceptar) {
                        casillasEditables.forEach(casilla => { casilla.checked = casilla.dataset.guardada === '1'; });
                        actualizarSeleccionGeneral();
                    }
                    document.querySelectorAll('.gestalo-notificacion:not(.gestalo-procesando):not(#aviso-recarga-local)')
                        .forEach(aviso => aviso.remove());
                    avisoRecarga.hidden = true;
                    avisoRecarga.textContent = aceptar ? 'Se cargó la selección guardada.' : 'Acción cancelada. No se realizaron cambios.';
                    avisoRecarga.classList.toggle('cancelada', !aceptar);
                    void avisoRecarga.offsetWidth;
                    avisoRecarga.hidden = false;
                };
                const alTerminarAnimacion = evento => {
                    if (evento.target === dialogoRecarga && evento.animationName === 'gestalo-cerrar') terminar();
                };
                dialogoRecarga.addEventListener('animationend', alTerminarAnimacion);
                dialogoRecarga.classList.add('cerrando');
                setTimeout(terminar, 1000);
            };
            formularioElegir.addEventListener('submit', evento => {
                if (evento.submitter !== botonRecargar) return;
                evento.preventDefault();
                document.getElementById('seleccion-actual-local').textContent = nombresSeleccion(casilla => casilla.checked);
                document.getElementById('seleccion-guardada-local').textContent = nombresSeleccion(casilla => casilla.dataset.guardada === '1');
                dialogoRecarga.showModal();
                dialogoRecarga.querySelector('[value="cancelar"]').focus();
            });
            dialogoRecarga.querySelector('[value="aceptar"]').addEventListener('click', () => cerrarRecarga(true));
            dialogoRecarga.querySelector('[value="cancelar"]').addEventListener('click', () => cerrarRecarga(false));
            dialogoRecarga.addEventListener('cancel', evento => {
                evento.preventDefault();
                cerrarRecarga(false);
            });
        }
        actualizarSeleccionGeneral();
        document.getElementById('seleccion-general').hidden = false;
        document.getElementById('controles-filtro').hidden = false;
        filtroPlataformas.addEventListener('input', () => {
            const texto = normalizar(filtroPlataformas.value.trim());
            let visibles = 0;
            opcionesPlataformas.forEach(opcion => {
                opcion.hidden = !normalizar(opcion.querySelector('.nombre-plataforma').textContent).includes(texto);
                if (!opcion.hidden) visibles++;
            });
            sinResultados.hidden = visibles !== 0;
        });
        filtroPlataformas.dispatchEvent(new Event('input'));
        filtroPlataformas.addEventListener('keydown', evento => {
            if (evento.key === 'Enter') evento.preventDefault();
        });
        document.getElementById('limpiar-filtro-plataformas').addEventListener('click', () => {
            filtroPlataformas.value = '';
            filtroPlataformas.dispatchEvent(new Event('input', { bubbles: true }));
            filtroPlataformas.focus();
        });
    }
</script>
</body>
</html>
