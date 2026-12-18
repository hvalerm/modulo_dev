<?php
require_once __DIR__ . '/../../../../Nucleo/util/db.php';
require_once __DIR__ . '/../../../../Nucleo/util/consultas.php';
require_once __DIR__ . '/../../../util/interacciones.php';
require_once __DIR__ . '/../../../util/tarifa.php';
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
$confirmacion = gestaloLeerDecision('alojamiento_actualizar', $idEmpresa, $_SESSION['csrf']);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_alojamiento_actualizado'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_alojamiento_actualizado'][$idEmpresa]);
$idGet = isset($_GET['idAlojamiento'])
    ? filter_var($_GET['idAlojamiento'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : null;
$idAlojamiento = $idGet;
if ($metodo === 'POST') {
    $idAlojamiento = filter_var($_POST['idAlojamiento'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $token = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
    if (!hash_equals($_SESSION['csrf'], $token)) {
        http_response_code(403);
        $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
    } elseif ($idAlojamiento === false || ($idGet !== null && $idGet !== $idAlojamiento)) {
        http_response_code(400);
        $error = 'El alojamiento indicado no es válido.';
    }
} elseif ($idAlojamiento === false) {
    http_response_code(400);
    $error = 'El alojamiento indicado no es válido.';
}

$opcionesAlojamientos = [];
$inmuebles = [];
$alojamiento = null;
$asignados = [];
$nombre = '';
$descripcion = '';
$tipoMoneda = '';
$precio = '';
$idInmueble = null;
$disponible = false;
$habilitado = false;
try {
    $pdo = getGestaloPDO();
    if ($error === '' && $idAlojamiento !== null) {
        $alojamiento = gestaloBuscarDatosAlojamiento($pdo, $idEmpresa, $idAlojamiento);
        if ($alojamiento === null || (int) $alojamiento['eliminado'] !== 0) {
            http_response_code(404);
            $error = 'El alojamiento no existe, fue eliminado o no pertenece a esta empresa.';
            $alojamiento = null;
        }
        if ($alojamiento !== null) {
            $nombre = $metodo === 'POST'
                ? (is_string($_POST['nombreAlojamiento'] ?? null) ? $_POST['nombreAlojamiento'] : '')
                : $alojamiento['nombreAlojamiento'];
            $descripcion = $metodo === 'POST' && array_key_exists('descripcionAlojamiento', $_POST)
                ? (is_string($_POST['descripcionAlojamiento']) ? $_POST['descripcionAlojamiento'] : '')
                : $alojamiento['descripcion'];
            $tipoMoneda = $metodo === 'POST' ? (is_string($_POST['tipoMoneda'] ?? null) ? $_POST['tipoMoneda'] : '') : $alojamiento['tipoMoneda'];
            $precio = $metodo === 'POST' ? (is_string($_POST['precio'] ?? null) ? $_POST['precio'] : '') : $alojamiento['precio'];
            $idInmueble = $metodo === 'POST'
                ? filter_var($_POST['idInmueble'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                : (int) $alojamiento['idInmueble'];
            $disponible = $metodo === 'POST' ? ($_POST['disponible'] ?? null) === '1' : (int) $alojamiento['disponible'] === 1;
            $habilitado = $metodo === 'POST' ? ($_POST['habilitado'] ?? null) === '1' : (int) $alojamiento['habilitado'] === 1;
            if ($metodo === 'POST' && !$confirmacion['cancelada']) {
                $checkboxesValidos = (!array_key_exists('disponible', $_POST) || $_POST['disponible'] === '1')
                    && (!array_key_exists('habilitado', $_POST) || $_POST['habilitado'] === '1');
                if (!$checkboxesValidos) {
                    http_response_code(400);
                    $error = 'Las opciones de disponible y habilitado no son válidas.';
                } elseif ($idInmueble === false) {
                    http_response_code(422);
                    $error = 'Selecciona un inmueble válido para el alojamiento.';
                } else {
                    try {
                        if (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'alojamiento_actualizar', $idEmpresa, $empresa['nombre_empresa'])) {
                            if (!$confirmacion['sinCambios']) {
                                gestaloActualizarAlojamiento($pdo, $idEmpresa, $idAlojamiento, $idInmueble, $nombre, $disponible, $habilitado, $descripcion, $tipoMoneda, $precio);
                            }
                            $mensaje = $confirmacion['sinCambios'] ? 'No hay cambios que guardar.' : 'Los datos del alojamiento se guardaron correctamente.';
                            $_SESSION['gestalo_alojamiento_actualizado'][$idEmpresa] = $mensaje;
                            $parametros = ['empresa' => $idEmpresa, 'idAlojamiento' => $idAlojamiento];
                            if (($_GET['embed'] ?? null) === '1') {
                                $parametros['embed'] = '1';
                            }
                            header('Location: actualizar.php?' . http_build_query($parametros), true, 303);
                            exit;
                        }
                    } catch (InvalidArgumentException $e) {
                        http_response_code(422);
                        $error = $e->getMessage();
                    } catch (DomainException $e) {
                        http_response_code(409);
                        $error = $e->getMessage();
                    }
                }
            }
            $asignados = gestaloListarEstadosAlojamientos($pdo, $idEmpresa, '', '', (int) $alojamiento['idInmueble']);
        }
    }
    $opcionesAlojamientos = array_filter(
        gestaloListarEstadosAlojamientos($pdo, $idEmpresa),
        static fn(array $registro): bool => (int) $registro['eliminado'] === 0
    );
    $inmuebles = gestaloListarInmueblesNoEliminados($pdo, $idEmpresa);
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudo actualizar o cargar el alojamiento: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudieron cargar o guardar los datos. Inténtalo más tarde.';
    $alojamiento = null;
    $mensaje = '';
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
    <title>Actualizar datos de alojamiento | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1050px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; }
        h1 { margin-top: 0; }
        .contexto-empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; color: #123f57; font-size: 1.05rem; font-weight: 600; line-height: 1.5; overflow-wrap: anywhere; }
        .contexto-empresa strong { font-size: 1.2em; font-weight: 800; }
        label { display: block; margin: 16px 0 7px; font-weight: 600; }
        input, select, textarea { width: 100%; min-width: 0; padding: 11px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        textarea { resize: vertical; }
        input[type=checkbox] { width: auto; margin: 0; }
        .check { display: flex; align-items: center; gap: 9px; }
        button { padding: 11px 16px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; cursor: pointer; }
        button:hover { filter: brightness(.9); }
        .seleccion { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 28px; margin: 24px 0; }
        .seleccion button, .guardar { margin-top: 16px; }
        .campo { display: flex; gap: 8px; align-items: center; }
        .limpiar { flex-shrink: 0; display: flex; align-items: center; padding: 11px; background: #b52b2b; }
        .limpiar svg { width: 22px; height: 22px; }
        .tabla-contenedor { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; text-align: left; }
        th, td { padding: 10px; border-bottom: 1px solid #dce4e8; }
        th { background: #f5f8fa; }
        .seleccionado { background: #e8f3fa; }
        .aviso { padding: 12px; border-radius: 7px; }
        .error { background: #fff0ef; color: #8c241d; }
        .exito { background: #eaf6ed; color: #245c31; }
        @media (max-width: 700px) { .seleccion { grid-template-columns: 1fr; } body { padding: 12px; } main { padding: 20px; } }
    </style>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <h1>Actualizar datos de alojamiento</h1>
    <p><a href="<?= $h('../Listar/listar.php?' . http_build_query(['empresa' => $idEmpresa] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : []))) ?>">Volver a los alojamientos</a></p>
    <p>Un alojamiento que ya tiene reservas no se puede cambiar a otro inmueble, aunque sus reservas se hayan cancelado o anulado.</p>
    <p class="contexto-empresa">Actualizando alojamiento de empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <div class="seleccion">
        <form method="get" id="seleccionarAlojamiento">
            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
            <?php if (($_GET['embed'] ?? null) === '1'): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
            <label for="filtroAlojamiento">Filtrar nombres de alojamientos</label>
            <input id="filtroAlojamiento" type="search" maxlength="100" aria-controls="idAlojamiento" autocomplete="off">
            <label for="idAlojamiento">Alojamiento</label>
            <select id="idAlojamiento" name="idAlojamiento" required>
                <option value="">Selecciona un alojamiento</option>
                <?php foreach ($opcionesAlojamientos as $opcion): ?>
                    <option value="<?= $h($opcion['idAlojamiento']) ?>" data-nombre="<?= $h($opcion['nombreAlojamiento']) ?>"
                        <?= (int) $opcion['idAlojamiento'] === $idAlojamiento ? 'selected' : '' ?>><?= $h($opcion['nombreAlojamiento'] . ' — ' . $opcion['nombreInmueble']) ?></option>
                <?php endforeach; ?>
            </select>
            <noscript><button type="submit">Cargar alojamiento</button></noscript>
            <?php if (!$opcionesAlojamientos && $error === ''): ?><p>Esta empresa no tiene alojamientos para editar.</p><?php endif; ?>
        </form>
        <section aria-labelledby="tituloAlojamientos">
            <h2 id="tituloAlojamientos">Alojamientos del mismo inmueble</h2>
            <?php if ($alojamiento === null): ?>
                <p>Selecciona un alojamiento para consultar los del mismo inmueble.</p>
            <?php else: ?>
                <p>Inmueble actualmente asignado: <strong><?= $h($alojamiento['nombreInmueble']) ?></strong>.</p>
                <div class="tabla-contenedor">
                    <table>
                        <caption><?= $h($alojamiento['nombreInmueble']) ?></caption>
                        <thead><tr><th>Nombre</th><th>Disponible</th><th>Estado</th></tr></thead>
                        <tbody>
                        <?php foreach ($asignados as $registro): ?>
                            <tr<?= (int) $registro['idAlojamiento'] === $idAlojamiento ? ' class="seleccionado"' : '' ?>>
                                <td><?= $h($registro['nombreAlojamiento']) ?></td>
                                <td><?= (int) $registro['disponible'] === 1 ? 'Sí' : 'No' ?></td>
                                <td><?= (int) $registro['eliminado'] !== 0 ? 'Eliminado' : ((int) $registro['habilitado'] === 1 ? 'Habilitado' : 'Deshabilitado') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$asignados): ?><tr><td colspan="3">Este inmueble no tiene alojamientos asignados.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>
    <?php if ($alojamiento !== null): ?>
        <form method="post" id="editarAlojamiento">
            <h2>Datos de <?= $h($alojamiento['nombreAlojamiento']) ?></h2>
            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
            <input type="hidden" name="idAlojamiento" value="<?= $h($idAlojamiento) ?>">
            <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
            <label for="nombreAlojamiento">Nombre del alojamiento</label>
            <div class="campo">
                <input id="nombreAlojamiento" name="nombreAlojamiento" type="text" maxlength="100" required value="<?= $h($nombre) ?>" <?= (int) $alojamiento['inmuebleEsAlojamiento'] === 1 ? 'readonly' : '' ?>>
                <?php if ((int) $alojamiento['inmuebleEsAlojamiento'] !== 1): ?>
                <button type="button" class="limpiar" data-limpiar="nombreAlojamiento" title="Borrar contenido: Nombre del alojamiento" aria-label="Borrar contenido: Nombre del alojamiento">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg>
                </button>
                <?php endif; ?>
            </div>
            <?php if ((int) $alojamiento['inmuebleEsAlojamiento'] === 1): ?><p>Para cambiar este nombre, actualiza el inmueble.</p><?php endif; ?>
            <label for="descripcionAlojamiento">Descripción del alojamiento</label>
            <div class="campo">
                <textarea id="descripcionAlojamiento" name="descripcionAlojamiento" rows="4" maxlength="2500"
                    aria-describedby="descripcionAyuda"><?= $h($descripcion) ?></textarea>
                <button type="button" class="limpiar" data-limpiar="descripcionAlojamiento" title="Borrar contenido: Descripción del alojamiento" aria-label="Borrar contenido: Descripción del alojamiento">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg>
                </button>
            </div>
            <p id="descripcionAyuda">Información del alojamiento (opcional, hasta 2500 caracteres).</p>
            <?php gestaloCamposTarifa($tipoMoneda, $precio); ?>
            <label for="idInmueble">Inmueble asignado</label>
            <select id="idInmueble" name="idInmueble" required>
                <option value="">Selecciona un inmueble</option>
                <?php foreach ($inmuebles as $inmueble): ?>
                    <option value="<?= $h($inmueble['idInmueble']) ?>" <?= (int) $inmueble['idInmueble'] === $idInmueble ? 'selected' : '' ?>><?= $h($inmueble['nombreInmueble']) ?><?= (int) $inmueble['habilitado'] === 1 ? '' : ' (Inhabilitado)' ?></option>
                <?php endforeach; ?>
            </select>
            <label class="check" for="disponible"><input id="disponible" name="disponible" type="checkbox" value="1" <?= $disponible ? 'checked' : '' ?>>Disponible</label>
            <label class="check" for="habilitado"><input id="habilitado" name="habilitado" type="checkbox" value="1" <?= $habilitado ? 'checked' : '' ?>>Habilitado</label>
            <button type="submit" class="guardar">Guardar datos</button>
        </form>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
<?php gestaloNotificarCambioMenu($idEmpresa, $mensaje !== ''); ?>
<script>
    const combo = document.getElementById('idAlojamiento');
    const opciones = Array.from(combo.options, opcion => opcion.cloneNode(true));
    const normalizar = texto => texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
    document.getElementById('filtroAlojamiento').addEventListener('input', evento => {
        const filtro = normalizar(evento.target.value.trim());
        const seleccionado = combo.value;
        combo.replaceChildren(...opciones.filter(opcion => opcion.value === '' || normalizar(opcion.dataset.nombre).includes(filtro))
            .map(opcion => opcion.cloneNode(true)));
        combo.value = Array.from(combo.options).some(opcion => opcion.value === seleccionado) ? seleccionado : '';
    });
    combo.addEventListener('change', () => {
        if (combo.value !== '') document.getElementById('seleccionarAlojamiento').requestSubmit();
    });
    document.querySelectorAll('[data-limpiar]').forEach(boton => {
        boton.addEventListener('click', () => {
            const campo = document.getElementById(boton.dataset.limpiar);
            campo.value = '';
            campo.dispatchEvent(new Event('input', { bubbles: true }));
            campo.focus();
        });
    });
</script>
</body>
</html>
