<?php
require_once __DIR__ . '/../../../../Nucleo/util/Compartidos/db.php';
require_once __DIR__ . '/../../../../Nucleo/util/Propiedades/Alojamientos/consultas-alojamientos-gestion.php';
require_once __DIR__ . '/../../../util/interacciones-vista.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
$idEmpresa = (int) $empresa['id_empresa'];
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($metodo !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit('Método no permitido.');
}
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
if (!is_string($_SESSION['csrf'] ?? null)) $_SESSION['csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf'];
$parametros = ['empresa' => $idEmpresa] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : []);
$confirmacion = ['pendiente' => null, 'cancelada' => false];
$error = '';
$mensaje = $_SESSION['gestalo_alojamiento_gestionado'][$idEmpresa]
    ?? $_SESSION['gestalo_alojamiento_eliminado_lista'][$idEmpresa]
    ?? $_SESSION['gestalo_estado_alojamiento'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_alojamiento_gestionado'][$idEmpresa],
    $_SESSION['gestalo_alojamiento_eliminado_lista'][$idEmpresa], $_SESSION['gestalo_estado_alojamiento'][$idEmpresa]);
session_write_close();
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
if (!is_string($estado) || !in_array($estado, ['', 'habilitado', 'deshabilitado'], true)) {
    http_response_code(400);
    $error = 'El estado seleccionado no es válido.';
    $estado = '';
}
$filtros['estado'] = $estado;
$alojamientos = [];
if ($error === '') {
    try {
        $pdo = getGestaloPDO();
        $alojamientos = gestaloListarEstadosAlojamientos(
            $pdo, $idEmpresa, $filtros['filtroNombre'], $filtros['filtroInmueble'], null, false, $estado
        );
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
<main>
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
            <?php foreach (['' => 'Todos', 'habilitado' => 'Habilitados', 'deshabilitado' => 'Deshabilitados'] as $valor => $etiqueta): ?>
                <option value="<?= $h($valor) ?>"<?= $estado === $valor ? ' selected' : '' ?>><?= $h($etiqueta) ?></option>
            <?php endforeach; ?>
        </select></label>
        <button type="submit">Actualizar alojamientos</button>
    </form>
    <?php if ($error !== ''): ?>
        <p class="error" role="alert"><?= $h($error) ?></p>
    <?php elseif ($error === ''): ?>
        <div class="tabla-contenedor">
            <table>
                <thead><tr><th>Alojamiento</th><th>Inmueble</th><th>Disponibilidad</th><th>Estado</th><th>Acciones</th></tr></thead>
                <tbody>
                <?php foreach ($alojamientos as $alojamiento):
                    $id = (int) $alojamiento['idAlojamiento'];
                ?>
                    <tr>
                        <td><?= $h($alojamiento['nombreAlojamiento']) ?></td>
                        <td><?= $h($alojamiento['nombreInmueble']) ?></td>
                        <td><?= (int) $alojamiento['disponible'] === 1 ? 'Disponible' : 'No disponible' ?></td>
                        <td><?= (int) $alojamiento['habilitado'] === 1 ? 'Habilitado' : 'Deshabilitado' ?></td>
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
            $esUnidad = (int) $alojamiento['inmuebleEsAlojamiento'] === 1;
            $habilitado = (int) $alojamiento['habilitado'] === 1;
            $accionParametros = $parametros + ['origen' => 'listar'] + $filtros;
        ?>
            <dialog id="alojamiento-<?= $id ?>" aria-labelledby="titulo-<?= $id ?>">
                <h2 id="titulo-<?= $id ?>"><?= $h($alojamiento['nombreAlojamiento']) ?></h2>
                <p>Inmueble: <?= $h($alojamiento['nombreInmueble']) ?>.</p>
                <div class="acciones">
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
                    <form method="dialog"><button type="submit">Cerrar</button></form>
                </div>
            </dialog>
        <?php endforeach; ?>
        <noscript><p>Activa JavaScript para abrir las acciones de cada alojamiento.</p></noscript>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : '', filtrosCombo: false); ?>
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
