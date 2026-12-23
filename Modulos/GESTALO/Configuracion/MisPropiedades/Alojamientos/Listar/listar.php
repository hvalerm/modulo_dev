<?php
require_once __DIR__ . '/../../../../Nucleo/util/db.php';
require_once __DIR__ . '/../../../util/interacciones.php';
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
$parametros = ['empresa' => $idEmpresa] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : []);
$operacion = $_GET['operacion'] ?? '';
$error = '';
if (!is_string($operacion) || !in_array($operacion, ['', 'restaurar', 'trasladar', 'decidir'], true)
    || ($metodo === 'POST' && $operacion === '')) {
    http_response_code(400);
    $error = 'La operación indicada no es válida.';
    $operacion = '';
}
$accion = $operacion === 'trasladar' ? 'alojamiento_trasladar_eliminado' : 'alojamiento_restaurar';
$confirmacion = gestaloLeerDecision($accion, $idEmpresa, $csrf);
if ($confirmacion['error'] !== '') $error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_alojamiento_gestionado'][$idEmpresa]
    ?? $_SESSION['gestalo_alojamiento_eliminado_lista'][$idEmpresa]
    ?? $_SESSION['gestalo_estado_alojamiento'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_alojamiento_gestionado'][$idEmpresa],
    $_SESSION['gestalo_alojamiento_eliminado_lista'][$idEmpresa], $_SESSION['gestalo_estado_alojamiento'][$idEmpresa]);
$filtros = [];
foreach (['filtroNombre', 'filtroInmueble'] as $campo) {
    $valor = $_GET[$campo] ?? '';
    if (!is_string($valor) || mb_strlen(trim($valor), 'UTF-8') > 100) {
        http_response_code(400);
        $error = 'Los filtros de alojamientos no son válidos.';
        $valor = '';
    }
    $filtros[$campo] = trim($valor);
}
$estado = $_GET['estado'] ?? '';
if (!is_string($estado) || !in_array($estado, ['', 'habilitado', 'deshabilitado', 'eliminado'], true)) {
    http_response_code(400);
    $error = 'El estado seleccionado no es válido.';
    $estado = '';
}
$filtros['estado'] = $estado;
if ($confirmacion['cancelada'] && $error === '') {
    $_SESSION['gestalo_alojamiento_gestionado'][$idEmpresa] = 'Acción cancelada. No se realizaron cambios.';
    header('Location: listar.php?' . http_build_query($parametros + $filtros), true, 303);
    exit;
}
$preguntaToken = $_GET['pregunta'] ?? '';
$pregunta = null;
if (!is_string($preguntaToken) || ($preguntaToken !== '' && !preg_match('/\A[a-f0-9]{64}\z/', $preguntaToken))) {
    http_response_code(400);
    $error = 'La decisión de restauración no es válida.';
    $preguntaToken = '';
}
if ($preguntaToken !== '') {
    $pregunta = $_SESSION['gestalo_traslados_alojamiento'][$preguntaToken] ?? null;
    if (!is_array($pregunta) || $pregunta['empresa'] !== $idEmpresa || $pregunta['expira'] < time()) {
        if (is_array($pregunta) && $pregunta['empresa'] === $idEmpresa && $pregunta['expira'] < time()) {
            unset($_SESSION['gestalo_traslados_alojamiento'][$preguntaToken]);
        }
        http_response_code(409);
        $error = 'La decisión de restauración expiró o ya fue utilizada. Puedes restaurar el alojamiento desde el listado.';
        $pregunta = null;
    }
}
$alojamientos = [];
$destinos = [];
if ($error === '') {
    try {
        $pdo = getGestaloPDO();
        if ($metodo === 'POST' && !$confirmacion['cancelada']) {
            $token = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
            if (!hash_equals($csrf, $token)) {
                http_response_code(403);
                throw new InvalidArgumentException('Solicitud no válida. Recarga la página e inténtalo de nuevo.');
            }
            if ($operacion === 'decidir') {
                $respuesta = $_POST['respuesta'] ?? null;
                if ($pregunta === null || !in_array($respuesta, ['aceptar', 'cancelar'], true)) {
                    throw new InvalidArgumentException('La decisión de restauración no es válida.');
                }
                if ($respuesta === 'aceptar') {
                    gestaloRestaurarAlojamiento($pdo, $idEmpresa, (int) $pregunta['antes']['alojamiento']['idAlojamiento'], $pregunta['antes']);
                }
                unset($_SESSION['gestalo_traslados_alojamiento'][$preguntaToken]);
                $_SESSION['gestalo_alojamiento_gestionado'][$idEmpresa] = $respuesta === 'aceptar'
                    ? 'El alojamiento se trasladó y restauró correctamente.'
                    : 'El alojamiento se trasladó y continúa eliminado.';
                header('Location: listar.php?' . http_build_query($parametros + $filtros), true, 303);
                exit;
            }
            if (gestaloConfirmarProcesamiento($confirmacion, $pdo, $accion, $idEmpresa, $empresa['nombre_empresa'])) {
                $datos = $confirmacion['datos'];
                if ($operacion === 'restaurar') {
                    gestaloRestaurarAlojamiento($pdo, $idEmpresa, (int) $datos['idAlojamiento'], $confirmacion['antes']);
                    $_SESSION['gestalo_alojamiento_gestionado'][$idEmpresa] = 'El alojamiento se restauró correctamente.';
                    header('Location: listar.php?' . http_build_query($parametros + $filtros), true, 303);
                    exit;
                }
                foreach ($_SESSION['gestalo_traslados_alojamiento'] ?? [] as $clave => $registro) {
                    if ($registro['expira'] < time()) unset($_SESSION['gestalo_traslados_alojamiento'][$clave]);
                }
                if (count($_SESSION['gestalo_traslados_alojamiento'] ?? []) >= 20) {
                    throw new DomainException('Hay demasiadas decisiones de traslado pendientes. Resuelve alguna o espera unos minutos.');
                }
                $nuevoToken = bin2hex(random_bytes(32));
                $antes = gestaloTrasladarAlojamientoEliminado(
                    $pdo, $idEmpresa, (int) $datos['idAlojamiento'], (int) $datos['idDestino'], $confirmacion['antes']
                );
                $_SESSION['gestalo_traslados_alojamiento'][$nuevoToken] = [
                    'empresa' => $idEmpresa, 'antes' => $antes, 'expira' => time() + 600,
                ];
                header('Location: listar.php?' . http_build_query($parametros + $filtros + ['pregunta' => $nuevoToken]), true, 303);
                exit;
            }
        }
        $alojamientos = gestaloListarEstadosAlojamientos(
            $pdo, $idEmpresa, $filtros['filtroNombre'], $filtros['filtroInmueble'], null, true, $estado
        );
        if (array_filter($alojamientos, static fn(array $a): bool => (int) $a['inmuebleEliminado'] === 1
            && (int) $a['eliminado'] === 1 && (int) $a['inmuebleEsAlojamiento'] === 0 && (int) $a['tieneReservas'] === 0)) {
            $destinos = array_values(array_filter(gestaloListarInmueblesNoEliminados($pdo, $idEmpresa),
                static fn(array $i): bool => (int) $i['esAlojamiento'] === 0));
        }
    } catch (InvalidArgumentException $e) {
        if (http_response_code() < 400) http_response_code(400);
        $error = $e->getMessage();
    } catch (DomainException $e) {
        http_response_code(409);
        $error = $e->getMessage();
    } catch (PDOException | RuntimeException $e) {
        error_log('GESTALO: no se pudieron gestionar los alojamientos: ' . $e->getMessage());
        http_response_code(503);
        $error = 'No se pudieron cargar o gestionar los alojamientos. Inténtalo más tarde.';
    }
}
if ($error !== '') $confirmacion['pendiente'] = null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Alojamientos | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../../img/SIM.png">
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
        .boton-crear-alojamiento { display: inline-flex; align-items: center; gap: 10px; min-height: 52px; padding: 14px 20px; border-radius: 9px; background: #175c78; box-shadow: 0 3px 8px rgba(23, 92, 120, .22); font-size: 1.05rem; font-weight: 750; white-space: nowrap; }
        .boton-crear-alojamiento:hover { background: #104a62; box-shadow: 0 5px 12px rgba(23, 92, 120, .3); transform: translateY(-1px); }
        .boton-crear-alojamiento svg { width: 21px; height: 21px; flex: 0 0 auto; }
        .error { color: #8c241d; }
        dialog { max-width: 600px; width: calc(100% - 32px); padding: 24px; border: 0; border-radius: 12px; }
        dialog::backdrop { background: rgba(0,0,0,.6); }
        dialog .acciones { display: flex; gap: 10px; flex-wrap: wrap; }
        @media (max-width: 650px) {
            body { padding: 12px; }
            main { padding: 20px; }
            .boton-crear-alojamiento { width: 100%; justify-content: center; }
        }
    </style>
    <link rel="stylesheet" href="../../../../Nucleo/tablas.css">
    <script src="../../../../Nucleo/tablas.js" defer></script>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null || $pregunta !== null ? ' inert' : '' ?>>
    <p>Configuración › Mis alojamientos</p>
    <h1>Alojamientos registrados</h1>
    <p class="empresa">Empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong></p>
    <p><a class="boton boton-crear-alojamiento" href="<?= $h('../Crear/crear.php?' . http_build_query($parametros)) ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true" focusable="false">
            <path d="M12 5v14M5 12h14"></path>
        </svg>
        <span>Crear alojamiento</span>
    </a></p>
    <form method="get" class="filtros">
        <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
        <?php if (isset($parametros['embed'])): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
        <label>Nombre<input name="filtroNombre" type="search" maxlength="100" value="<?= $h($filtros['filtroNombre']) ?>"></label>
        <label>Inmueble<input name="filtroInmueble" type="search" maxlength="100" value="<?= $h($filtros['filtroInmueble']) ?>"></label>
        <label>Estado<select name="estado">
            <?php foreach (['' => 'Todos', 'habilitado' => 'Habilitados', 'deshabilitado' => 'Deshabilitados', 'eliminado' => 'Eliminados'] as $valor => $etiqueta): ?>
                <option value="<?= $h($valor) ?>"<?= $estado === $valor ? ' selected' : '' ?>><?= $h($etiqueta) ?></option>
            <?php endforeach; ?>
        </select></label>
        <button type="submit">Actualizar alojamientos</button>
    </form>
    <?php if ($error !== '' && $pregunta === null): ?>
        <p class="error" role="alert"><?= $h($error) ?></p>
    <?php elseif ($error === ''): ?>
        <div class="tabla-contenedor">
            <table>
                <thead><tr><th>Alojamiento</th><th>Inmueble</th><th>Disponibilidad</th><th>Estado</th><th>Acciones</th></tr></thead>
                <tbody>
                <?php foreach ($alojamientos as $alojamiento):
                    $id = (int) $alojamiento['idAlojamiento'];
                    $eliminado = (int) $alojamiento['eliminado'] === 1;
                    $inmuebleEliminado = (int) $alojamiento['inmuebleEliminado'] === 1;
                ?>
                    <tr>
                        <td><?= $h($alojamiento['nombreAlojamiento']) ?></td>
                        <td><?= $h($alojamiento['nombreInmueble']) ?><?= $inmuebleEliminado ? ' (eliminado)' : '' ?></td>
                        <td><?= (int) $alojamiento['disponible'] === 1 ? 'Disponible' : 'No disponible' ?></td>
                        <td><?= $eliminado ? 'Eliminado' : ($inmuebleEliminado ? 'Inmueble eliminado' : ((int) $alojamiento['habilitado'] === 1 ? 'Habilitado' : 'Deshabilitado')) ?></td>
                        <td><button type="button" data-dialogo="alojamiento-<?= $id ?>" aria-label="<?= $h('Acciones para ' . $alojamiento['nombreAlojamiento']) ?>">Seleccionar</button></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$alojamientos): ?><tr><td colspan="5">No hay alojamientos para estos filtros.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php foreach ($alojamientos as $alojamiento):
            $id = (int) $alojamiento['idAlojamiento'];
            $idInmueble = (int) $alojamiento['idInmueble'];
            $eliminado = (int) $alojamiento['eliminado'] === 1;
            $inmuebleEliminado = (int) $alojamiento['inmuebleEliminado'] === 1;
            $esUnidad = (int) $alojamiento['inmuebleEsAlojamiento'] === 1;
            $tieneReservas = (int) $alojamiento['tieneReservas'] === 1;
            $habilitado = (int) $alojamiento['habilitado'] === 1;
            $accionParametros = $parametros + ['origen' => 'listar'] + $filtros;
        ?>
            <dialog id="alojamiento-<?= $id ?>" aria-labelledby="titulo-<?= $id ?>">
                <h2 id="titulo-<?= $id ?>"><?= $h($alojamiento['nombreAlojamiento']) ?></h2>
                <p>Inmueble: <?= $h($alojamiento['nombreInmueble']) ?><?= $inmuebleEliminado ? ' (eliminado)' : '' ?>.</p>
                <div class="acciones">
                    <?php if ($inmuebleEliminado): ?>
                        <p>Este alojamiento pertenece a un inmueble eliminado. Puedes restaurar el inmueble desde Inmuebles<?= $esUnidad ? '; el inmueble y su alojamiento son indivisibles' : ($eliminado && !$tieneReservas ? ', o trasladar el alojamiento a otro inmueble' : '') ?>.</p>
                        <a class="boton" href="<?= $h('../../Inmuebles/Listar/listar.php?' . http_build_query($parametros + ['filtroNombre' => $alojamiento['nombreInmueble'], 'estado' => 'eliminado'])) ?>">Ir a inmuebles</a>
                        <?php if (!$esUnidad && $eliminado && $tieneReservas): ?>
                            <p>No se puede trasladar porque ya tiene reservas, incluso si fueron canceladas o anuladas.</p>
                        <?php elseif (!$esUnidad && $eliminado && $destinos): ?>
                            <form method="post" action="<?= $h('listar.php?' . http_build_query($parametros + $filtros + ['operacion' => 'trasladar'])) ?>">
                                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                                <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
                                <input type="hidden" name="idAlojamiento" value="<?= $id ?>">
                                <label>Inmueble destino<select name="idDestino" required>
                                    <option value="">Selecciona un inmueble</option>
                                    <?php foreach ($destinos as $destino): ?>
                                        <option value="<?= (int) $destino['idInmueble'] ?>"><?= $h($destino['nombreInmueble']) ?><?= (int) $destino['habilitado'] === 0 ? ' (deshabilitado)' : '' ?></option>
                                    <?php endforeach; ?>
                                </select></label>
                                <button type="submit">Trasladar alojamiento</button>
                            </form>
                        <?php elseif (!$esUnidad && !$eliminado): ?>
                            <p>El alojamiento no figura eliminado. Contacta al administrador para revisar sus datos antes de trasladarlo.</p>
                        <?php elseif (!$esUnidad): ?>
                            <p>No hay inmuebles disponibles para el traslado.</p>
                        <?php endif; ?>
                    <?php elseif ($eliminado): ?>
                        <form method="post" action="<?= $h('listar.php?' . http_build_query($parametros + $filtros + ['operacion' => 'restaurar'])) ?>">
                            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                            <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
                            <input type="hidden" name="idAlojamiento" value="<?= $id ?>">
                            <button type="submit">Restaurar</button>
                        </form>
                    <?php else: ?>
                        <form method="post" action="<?= $h('../Habilitar/habilitar.php?' . http_build_query($accionParametros)) ?>">
                            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                            <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
                            <input type="hidden" name="idAlojamiento" value="<?= $id ?>">
                            <input type="hidden" name="habilitado" value="<?= $habilitado ? '0' : '1' ?>">
                            <button type="submit"><?= $habilitado ? 'Deshabilitar' : 'Habilitar' ?></button>
                        </form>
                        <a class="boton" href="<?= $h('../Actualizar/actualizar.php?' . http_build_query($parametros + ['idAlojamiento' => $id])) ?>">Actualizar datos</a>
                        <?php if ($esUnidad): ?>
                            <a class="boton" href="<?= $h('../../Inmuebles/Eliminar/detalle.php?' . http_build_query($parametros + ['origen' => 'listar', 'idInmueble' => $idInmueble])) ?>">Eliminar inmueble completo</a>
                        <?php else: ?>
                            <form method="post" action="<?= $h('../Eliminar/detalle.php?' . http_build_query($accionParametros + ['idAlojamiento' => $id])) ?>">
                                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                                <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
                                <input type="hidden" name="tipo" value="alojamiento">
                                <input type="hidden" name="idInmueble" value="<?= $idInmueble ?>">
                                <input type="hidden" name="idAlojamiento" value="<?= $id ?>">
                                <button type="submit">Eliminar</button>
                            </form>
                        <?php endif; ?>
                    <?php endif; ?>
                    <form method="dialog"><button type="submit">Cerrar</button></form>
                </div>
            </dialog>
        <?php endforeach; ?>
        <noscript><p>Activa JavaScript para abrir las acciones de cada alojamiento.</p></noscript>
    <?php endif; ?>
</main>
<?php if ($pregunta !== null && $confirmacion['pendiente'] === null): ?>
    <div class="gestalo-modal-fondo">
        <dialog open class="gestalo-dialogo" aria-modal="true" aria-labelledby="pregunta-titulo">
            <h2 id="pregunta-titulo">Alojamiento trasladado</h2>
            <p>Se trasladó <?= $h($pregunta['antes']['alojamiento']['nombreAlojamiento']) ?> a <?= $h($pregunta['antes']['alojamiento']['nombreInmueble']) ?>. ¿Deseas restaurarlo ahora?</p>
            <p>Si eliges no, permanecerá eliminado y podrás restaurarlo más adelante.</p>
            <?php if ($error !== ''): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif; ?>
            <form method="post" action="<?= $h('listar.php?' . http_build_query($parametros + $filtros + ['operacion' => 'decidir', 'pregunta' => $preguntaToken])) ?>">
                <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                <div class="decisiones">
                    <button type="submit" name="respuesta" value="aceptar">Sí, restaurar</button>
                    <button type="submit" name="respuesta" value="cancelar" autofocus>No, mantener eliminado</button>
                </div>
            </form>
        </dialog>
    </div>
<?php endif; ?>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : ''); ?>
<?php gestaloNotificarCambioMenu($idEmpresa, $mensaje !== ''); ?>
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
