<?php
require_once __DIR__ . '/../../../../Nucleo/util/Compartidos/db.php';
require_once __DIR__ . '/../../../../Nucleo/util/Compartidos/consultas.php';
require_once __DIR__ . '/../../../util/interacciones.php';
require_once __DIR__ . '/../../../util/tarifa.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
$idEmpresa = (int) $empresa['id_empresa'];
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
$confirmacion = gestaloLeerDecision('alojamiento_crear', $idEmpresa, $csrf);
$nombre = is_string($_POST['nombreAlojamiento'] ?? null) ? $_POST['nombreAlojamiento'] : '';
$descripcion = is_string($_POST['descripcionAlojamiento'] ?? null) ? $_POST['descripcionAlojamiento'] : '';
$tipoMoneda = is_string($_POST['tipoMoneda'] ?? null) ? $_POST['tipoMoneda'] : '';
$precio = is_string($_POST['precio'] ?? null) ? $_POST['precio'] : '';
$idInmuebleRaw = $metodo === 'POST' ? ($_POST['idInmueble'] ?? null) : ($_GET['idInmueble'] ?? null);
$idInmueble = $idInmuebleRaw === null || $idInmuebleRaw === ''
    ? null
    : filter_var($idInmuebleRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$disponible = $metodo !== 'POST' || ($_POST['disponible'] ?? null) === '1';
$habilitado = $metodo !== 'POST' || ($_POST['habilitado'] ?? null) === '1';
$checkboxesValidos = (!array_key_exists('disponible', $_POST) || $_POST['disponible'] === '1')
    && (!array_key_exists('habilitado', $_POST) || $_POST['habilitado'] === '1');
$error = $confirmacion['error'];
$exito = '';
$alojamientoCreado = false;
$nombreInmuebleCreado = '';
$nuevo = $metodo === 'GET' && ($_GET['nuevo'] ?? null) === '1';
if ($metodo === 'GET' && isset($_GET['nuevo']) && !$nuevo) {
    http_response_code(400);
    $error = 'La solicitud de nuevo alojamiento no es válida.';
}

if ($idInmueble === false) {
    http_response_code(400);
    $error = 'Selecciona un inmueble válido.';
}
if ($metodo === 'POST' && !$confirmacion['cancelada'] && $error === '') {
    $token = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
    if (!hash_equals($csrf, $token)) {
        http_response_code(403);
        $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
    } elseif (!$checkboxesValidos) {
        http_response_code(400);
        $error = 'Las opciones de disponible y habilitado no son válidas.';
    } elseif ($idInmueble === null || $idInmueble === false) {
        http_response_code(400);
        $error = 'Selecciona un inmueble para el alojamiento.';
    } else {
        try {
            $pdo = getGestaloPDO();
            if (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'alojamiento_crear', $idEmpresa, $empresa['nombre_empresa'])) {
                gestaloCrearAlojamiento($pdo, $idEmpresa, $idInmueble, $nombre, $disponible, $habilitado, $descripcion, $tipoMoneda, $precio);
                $nombre = trim($nombre);
                $descripcion = trim($descripcion);
                $precio = gestaloValidarPrecio($precio);
                $alojamientoCreado = true;
                $_SESSION['gestalo_alojamiento_formulario'][$idEmpresa] = [
                    'idInmueble' => $idInmueble,
                    'nombre' => $nombre,
                    'descripcion' => $descripcion,
                    'tipoMoneda' => $tipoMoneda, 'precio' => $precio,
                    'disponible' => $disponible,
                    'habilitado' => $habilitado,
                ];
                $_SESSION['gestalo_alojamiento_creado_aviso'][$idEmpresa] = $idInmueble;
                $parametros = ['empresa' => $idEmpresa, 'idInmueble' => $idInmueble];
                if (($_GET['embed'] ?? null) === '1') {
                    $parametros['embed'] = '1';
                }
                header('Location: crear.php?' . http_build_query($parametros), true, 303);
                exit;
            }
        } catch (InvalidArgumentException | DomainException $e) {
            http_response_code(422);
            $error = $e->getMessage();
        } catch (PDOException | RuntimeException $e) {
            error_log('GESTALO: no se pudo crear el alojamiento: ' . $e->getMessage());
            http_response_code(503);
            $error = 'No se pudo crear el alojamiento. Inténtalo más tarde o contacta al administrador.';
        }
    }
}

$inmuebles = [];
$errorInmuebles = '';
try {
    $inmuebles = gestaloListarInmueblesNoEliminados(getGestaloPDO(), $idEmpresa);
    if ($metodo === 'GET') {
        $tipoMoneda = gestaloMonedaPreferida(getGestaloPDO(), $idEmpresa) ?? '';
    }
    foreach ($inmuebles as $inmuebleLista) {
        if ((int) $inmuebleLista['idInmueble'] === $idInmueble && (int) $inmuebleLista['esAlojamiento'] === 1) {
            http_response_code(409);
            $error = 'Este inmueble se alquila completo y ya tiene su único alojamiento. No admite otros alojamientos.';
        }
    }
    $inmuebles = array_values(array_filter($inmuebles,
        static fn(array $inmueble): bool => (int) $inmueble['esAlojamiento'] === 0));
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudieron cargar inmuebles para el alojamiento: ' . $e->getMessage());
    http_response_code(503);
    $errorInmuebles = 'No se pudieron cargar los inmuebles. Inténtalo más tarde.';
}

if ($idInmueble !== null && $idInmueble !== false && $error === '') {
    $seleccionValida = false;
    foreach ($inmuebles as $inmuebleLista) {
        if ((int) $inmuebleLista['idInmueble'] === $idInmueble) {
            $seleccionValida = true;
            break;
        }
    }
    if (!$seleccionValida) {
        http_response_code(404);
        $error = 'El inmueble seleccionado no existe o no pertenece a esta empresa.';
    }
}
if ($error !== '' || $errorInmuebles !== '') {
    $confirmacion['pendiente'] = null;
    $alojamientoCreado = false;
} else {
    $guardado = $_SESSION['gestalo_alojamiento_formulario'][$idEmpresa] ?? null;
    if ($metodo === 'GET' && is_array($guardado) && $guardado['idInmueble'] === $idInmueble
        && !isset($guardado['tipoMoneda'], $guardado['precio']) && !$nuevo) {
        http_response_code(409);
        $error = 'El formulario anterior no incluía moneda y precio. Completa estos campos para crear un nuevo alojamiento.';
        unset($_SESSION['gestalo_alojamiento_formulario'][$idEmpresa]);
        $guardado = null;
    }
    if ($metodo === 'GET' && is_array($guardado) && $guardado['idInmueble'] === $idInmueble) {
        $disponible = $guardado['disponible'];
        $habilitado = $guardado['habilitado'];
        if ($nuevo) {
            unset($_SESSION['gestalo_alojamiento_formulario'][$idEmpresa]);
            unset($_SESSION['gestalo_alojamiento_creado_aviso'][$idEmpresa]);
        } else {
            $nombre = $guardado['nombre'];
            $descripcion = $guardado['descripcion'] ?? '';
            $tipoMoneda = $guardado['tipoMoneda'];
            $precio = $guardado['precio'];
            $alojamientoCreado = true;
            if (($_SESSION['gestalo_alojamiento_creado_aviso'][$idEmpresa] ?? null) === $idInmueble) {
                $exito = 'El alojamiento se creó correctamente.';
                unset($_SESSION['gestalo_alojamiento_creado_aviso'][$idEmpresa]);
            }
        }
    }
    foreach ($inmuebles as $inmuebleLista) {
        if ((int) $inmuebleLista['idInmueble'] === $idInmueble
            && ($_SESSION['gestalo_inmueble_recien_creado'][$idEmpresa] ?? null) === $idInmueble) {
            $nombreInmuebleCreado = $inmuebleLista['nombreInmueble'];
            break;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Crear alojamiento | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 720px; margin: 0 auto; padding: 28px; background: #fff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        h1 { margin: 0 0 8px; }
        p { color: #526977; }
        .contexto-empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; color: #123f57; font-size: 1.05rem; font-weight: 600; line-height: 1.5; overflow-wrap: anywhere; }
        .contexto-empresa strong { font-size: 1.2em; font-weight: 800; }
        label { display: block; margin-top: 18px; font-weight: 600; }
        input, select, textarea { display: block; width: 100%; margin-top: 7px; padding: 11px 12px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        textarea { resize: vertical; }
        input[type=checkbox] { width: auto; margin: 0; }
        .check { display: flex; align-items: center; gap: 9px; }
        button, .boton { display: inline-block; margin-top: 24px; padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; }
        button:hover, .boton:hover { background: #1a5874; }
        button:disabled { background: #aebdc6; color: #fff; cursor: not-allowed; }
        input:disabled, textarea:disabled { background: #f2f5f7; color: #526977; }
        .acciones { display: flex; flex-wrap: wrap; gap: 12px; }
        .aviso { margin-top: 18px; padding: 12px; border-radius: 7px; }
        .error { background: #fff0ef; color: #8c241d; }
        .exito { background: #eaf6ed; color: #245c31; }
        .separador { margin: 32px 0; border: 0; border-top: 2px solid #aebdc6; }
        @media (max-width: 560px) { body { padding: 12px; } main { padding: 20px; } }
    </style>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p>GESTALO › Configuración › Alojamientos</p>
    <h1>Crear alojamiento</h1>
    <p class="contexto-empresa">Creando alojamiento a empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php if ($nombreInmuebleCreado !== ''): ?>
        <p class="aviso exito">Inmueble creado: <strong><?= $h($nombreInmuebleCreado) ?></strong>.</p>
    <?php endif; ?>
    <?php if ($alojamientoCreado): ?>
        <p class="aviso exito" role="status">Alojamiento creado: <strong><?= $h($nombre) ?></strong>. Selecciona Nuevo alojamiento para crear otro.</p>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <p class="aviso error" role="alert"><?= $h($error) ?></p>
    <?php endif; ?>
    <?php if ($errorInmuebles !== ''): ?>
        <p class="aviso error" role="alert"><?= $h($errorInmuebles) ?></p>
    <?php endif; ?>
    <?php if ($inmuebles): ?>
        <form id="crearAlojamientoFormulario" method="post">
            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
            <label for="idInmueble">Inmueble</label>
            <select id="idInmueble" name="idInmueble" required>
                <option value="">Selecciona un inmueble</option>
                <?php foreach ($inmuebles as $inmuebleLista): ?>
                    <option value="<?= $h($inmuebleLista['idInmueble']) ?>"
                        <?= (int) $inmuebleLista['idInmueble'] === $idInmueble ? 'selected' : '' ?>>
                        <?= $h($inmuebleLista['nombreInmueble']) ?>
                        <?= (int) $inmuebleLista['habilitado'] === 1 ? '' : '(Inhabilitado)' ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <label for="nombreAlojamiento">Nombre del alojamiento</label>
            <input id="nombreAlojamiento" name="nombreAlojamiento" type="text" maxlength="100" required
                   value="<?= $h($nombre) ?>" <?= $alojamientoCreado ? 'disabled' : '' ?>>
            <label for="descripcionAlojamiento">Descripción del alojamiento</label>
            <textarea id="descripcionAlojamiento" name="descripcionAlojamiento" rows="4" maxlength="2500"
                aria-describedby="descripcionAyuda" <?= $alojamientoCreado ? 'disabled' : '' ?>><?= $h($descripcion) ?></textarea>
            <p id="descripcionAyuda">Información del alojamiento (opcional, hasta 2500 caracteres).</p>
            <?php gestaloCamposTarifa($tipoMoneda, $precio, '', $alojamientoCreado); ?>
            <label class="check" for="disponible">
                <input id="disponible" name="disponible" type="checkbox" value="1" <?= $disponible ? 'checked' : '' ?>>
                Disponible
            </label>
            <label class="check" for="habilitado">
                <input id="habilitado" name="habilitado" type="checkbox" value="1" <?= $habilitado ? 'checked' : '' ?>>
                Habilitado
            </label>
            <div class="acciones">
                <button id="crearAlojamiento" type="submit" <?= $alojamientoCreado ? 'disabled' : '' ?>>Crear alojamiento</button>
                <button id="nuevoAlojamiento" type="submit" form="nuevoAlojamientoFormulario"
                    <?= $alojamientoCreado ? '' : 'disabled' ?>>Nuevo alojamiento</button>
            </div>
        </form>
        <form id="nuevoAlojamientoFormulario" method="get">
            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
            <input type="hidden" name="idInmueble" value="<?= $h($idInmueble) ?>">
            <input type="hidden" name="nuevo" value="1">
            <?php if (($_GET['embed'] ?? null) === '1'): ?>
                <input type="hidden" name="embed" value="1">
            <?php endif; ?>
        </form>
        <hr class="separador">
    <?php else: ?>
        <p class="aviso">Esta empresa todavía no tiene inmuebles disponibles para asignar.</p>
        <a class="boton" href="<?= $h('../../Inmuebles/Crear/crear.php?' . http_build_query([
            'empresa' => $idEmpresa,
        ] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : []))) ?>">Crear inmueble</a>
    <?php endif; ?>
</main>
<script>
(() => {
    const nombre = document.getElementById('nombreAlojamiento');
    const crear = document.getElementById('crearAlojamiento');
    const formulario = document.getElementById('crearAlojamientoFormulario');
    if (!nombre || !crear || !formulario) return;
    const actualizar = () => {
        crear.disabled = nombre.disabled || nombre.value.trim() === '';
    };
    nombre.addEventListener('input', actualizar);
    formulario.addEventListener('submit', (evento) => {
        actualizar();
        if (crear.disabled) evento.preventDefault();
    });
    actualizar();
})();
</script>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $exito : ''); ?>
<?php if ($exito !== '' && ($_GET['embed'] ?? null) === '1'): ?>
<script>window.parent.postMessage({tipo: 'gestalo-propiedades-actualizadas', empresa: <?= $idEmpresa ?>}, window.location.origin);</script>
<?php endif; ?>
</body>
</html>
