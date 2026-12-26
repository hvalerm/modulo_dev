<?php
require_once __DIR__ . '/../../../../Nucleo/util/Compartidos/db.php';
require_once __DIR__ . '/../../../../Nucleo/util/Propiedades/Inmuebles/consultas-inmuebles-listados.php';
require_once __DIR__ . '/../../../../Nucleo/util/Propiedades/GastosFijos/gastos_fijos_gestion.php';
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
$confirmacion = ['pendiente' => null, 'cancelada' => false];
$error = '';
$mensaje = $_SESSION['gestalo_inmueble_eliminado'][$idEmpresa]
    ?? $_SESSION['gestalo_estado_inmueble'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_inmueble_eliminado'][$idEmpresa], $_SESSION['gestalo_estado_inmueble'][$idEmpresa]);
$idUsuario = (int) ($_SESSION['usuario_id'] ?? 0);
session_write_close();
$parametros = ['empresa' => $idEmpresa] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : []);
$filtros = [];
foreach (['filtroNombre' => 100, 'filtroDireccion' => 255, 'filtroZonaHoraria' => 64] as $campo => $limite) {
    $valor = $_GET[$campo] ?? '';
    if (!is_string($valor) || mb_strlen(trim($valor), 'UTF-8') > $limite) {
        http_response_code(400);
        $error = 'Los filtros de inmuebles no son válidos.';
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
$inmuebles = [];
$inmuebleGastos = null;
$gastos = [];
if ($error === '') {
    try {
        $pdo = getGestaloPDO();
        $inmuebles = gestaloListarInmuebles(
            $pdo, $idEmpresa, $filtros['filtroNombre'], $filtros['filtroDireccion'], $filtros['filtroZonaHoraria'], false, $estado
        );
        if (array_key_exists('gastos', $_GET)) {
            $idInmueble = filter_var($_GET['gastos'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($idInmueble === false) throw new InvalidArgumentException('El inmueble indicado no es válido.');
            $inmuebleGastos = gestaloBuscarInmueble($pdo, $idEmpresa, $idInmueble);
            if ($inmuebleGastos === null || (int) $inmuebleGastos['eliminado'] !== 0) {
                throw new DomainException('El inmueble no existe o ya no está disponible.');
            }
            $gastos = array_filter(
                gestaloListarGastosMensuales($pdo, $idEmpresa, $idUsuario, $idInmueble),
                static fn(array $gasto): bool => (int) $gasto['configurado'] === 1
            );
        }
    } catch (InvalidArgumentException $e) {
        if (http_response_code() < 400) http_response_code(400);
        $error = $e->getMessage();
    } catch (DomainException $e) {
        http_response_code(409);
        $error = $e->getMessage();
    } catch (PDOException | RuntimeException $e) {
        error_log('GESTALO: no se pudieron cargar los inmuebles o sus gastos: ' . $e->getMessage());
        http_response_code(503);
        $error = 'No se pudieron cargar los inmuebles o sus gastos. Inténtalo más tarde.';
    }
}
if ($error !== '') $confirmacion['pendiente'] = null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Inmuebles | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1100px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        .empresa { padding: 16px 18px; border-left: 5px solid #236d8e; background: #e8f3fa; }
        .empresa strong { display: block; margin-top: 2px; font-size: 1.2em; }
        .filtros { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 12px; align-items: end; margin: 20px 0; }
        label { display: block; font-weight: 600; }
        input, select { width: 100%; margin-top: 7px; padding: 10px; border: 1px dotted #aebdc6; border-radius: 7px; font: inherit; }
        .tabla-contenedor { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px; border-bottom: 1px solid #d8e0e5; text-align: left; overflow-wrap: anywhere; }
        th { background: #f3f6f8; }
        tbody tr { cursor: pointer; }
        button, .boton { display: inline-block; padding: 10px; border: 0; border-radius: 6px; background: #236d8e; color: #fff; font: inherit; text-decoration: none; cursor: pointer; }
        .seleccionar-inmueble { padding: 0; background: none; color: #175c78; font-weight: 600; text-align: left; text-decoration: underline; }
        .seleccionar-inmueble:focus-visible { outline: 3px solid #236d8e; outline-offset: 3px; }
        .boton-crear-inmueble { display: inline-flex; align-items: center; gap: 10px; min-height: 52px; padding: 14px 20px; border-radius: 9px; background: #175c78; box-shadow: 0 3px 8px rgba(23, 92, 120, .22); font-size: 1.05rem; font-weight: 750; white-space: nowrap; }
        .boton-crear-inmueble:hover { background: #104a62; box-shadow: 0 5px 12px rgba(23, 92, 120, .3); transform: translateY(-1px); }
        .boton-crear-inmueble svg { width: 21px; height: 21px; flex: 0 0 auto; }
        .error { color: #8c241d; }
        dialog { max-width: 600px; width: calc(100% - 32px); padding: 24px; border: 0; border-radius: 12px; }
        dialog::backdrop { background: rgba(0,0,0,.6); }
        dialog .acciones { display: flex; gap: 10px; flex-wrap: wrap; }
        @media (max-width: 650px) {
            body { padding: 12px; }
            main { padding: 20px; }
            .boton-crear-inmueble { width: 100%; justify-content: center; }
        }
    </style>
    <link rel="stylesheet" href="../../../../Nucleo/tablas.css">
    <script src="../../../../Nucleo/tablas.js" defer></script>
    <script src="gastos-posicion.js" defer></script>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p>Configuración › Mis inmuebles</p>
    <h1>Inmuebles registrados</h1>
    <p class="empresa">Empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong></p>
    <p>Selecciona un inmueble para gestionarlo o usa Ver para consultar sus gastos fijos.</p>
    <p><a class="boton boton-crear-inmueble" href="<?= $h('../Crear/crear.php?' . http_build_query($parametros)) ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true" focusable="false">
            <path d="M12 5v14M5 12h14"></path>
        </svg>
        <span>Crear inmueble</span>
    </a></p>
    <form method="get" class="filtros">
        <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
        <?php if (isset($parametros['embed'])): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
        <label>Nombre<input name="filtroNombre" type="search" maxlength="100" value="<?= $h($filtros['filtroNombre']) ?>"></label>
        <label>Dirección<input name="filtroDireccion" type="search" maxlength="255" value="<?= $h($filtros['filtroDireccion']) ?>"></label>
        <label>Zona horaria<input name="filtroZonaHoraria" type="search" maxlength="64" value="<?= $h($filtros['filtroZonaHoraria']) ?>"></label>
        <label>Estado<select name="estado">
            <?php foreach (['' => 'Todos', 'habilitado' => 'Habilitados', 'deshabilitado' => 'Deshabilitados'] as $valor => $etiqueta): ?>
                <option value="<?= $h($valor) ?>"<?= $estado === $valor ? ' selected' : '' ?>><?= $h($etiqueta) ?></option>
            <?php endforeach; ?>
        </select></label>
        <button type="submit">Actualizar inmuebles</button>
    </form>
    <?php if ($error !== ''): ?>
        <p class="error" role="alert"><?= $h($error) ?></p>
    <?php else: ?>
        <div class="tabla-contenedor">
            <table>
                <thead><tr><th>Inmueble</th><th>Dirección</th><th>Zona horaria</th><th>Estado</th><th>Gastos</th></tr></thead>
                <tbody>
                <?php foreach ($inmuebles as $inmueble):
                    $id = (int) $inmueble['idInmueble'];
                    $habilitado = (int) $inmueble['habilitado'] === 1;
                ?>
                    <tr data-dialogo="inmueble-<?= $id ?>">
                        <td><button type="button" class="seleccionar-inmueble" aria-label="<?= $h('Gestionar ' . $inmueble['nombreInmueble']) ?>"><?= $h($inmueble['nombreInmueble']) ?></button></td>
                        <td><?= $h($inmueble['direccionInmueble']) ?></td>
                        <td><?= $h($inmueble['zonaHoraria']) ?></td>
                        <td><?= $habilitado ? 'Habilitado' : 'Deshabilitado' ?></td>
                        <td><a class="boton" id="ver-gastos-<?= $id ?>" data-inmueble="<?= $id ?>" href="<?= $h('listar.php?' . http_build_query($parametros + $filtros + ['gastos' => $id])) ?>" aria-label="<?= $h('Ver gastos de ' . $inmueble['nombreInmueble']) ?>">Ver</a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$inmuebles): ?><tr><td colspan="5">No hay inmuebles para estos filtros.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php foreach ($inmuebles as $inmueble):
            $id = (int) $inmueble['idInmueble'];
            $habilitado = (int) $inmueble['habilitado'] === 1;
            $accionParametros = $parametros + ['origen' => 'listar'] + $filtros;
        ?>
            <dialog id="inmueble-<?= $id ?>" aria-labelledby="titulo-<?= $id ?>">
                <h2 id="titulo-<?= $id ?>"><?= $h($inmueble['nombreInmueble']) ?></h2>
                <p>Estado: <?= $habilitado ? 'Habilitado' : 'Deshabilitado' ?>.</p>
                <div class="acciones">
                        <form method="post" action="<?= $h('../Habilitar/habilitar.php?' . http_build_query($accionParametros)) ?>">
                            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                            <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
                            <input type="hidden" name="idInmueble" value="<?= $id ?>">
                            <input type="hidden" name="habilitado" value="<?= $habilitado ? '0' : '1' ?>">
                            <button type="submit"><?= $habilitado ? 'Deshabilitar' : 'Habilitar' ?></button>
                        </form>
                        <a class="boton" href="<?= $h('../Actualizar/actualizar.php?' . http_build_query($parametros + ['idInmueble' => $id])) ?>">Actualizar datos</a>
                        <form method="post" action="<?= $h('../Eliminar/detalle.php?' . http_build_query($accionParametros + ['idInmueble' => $id])) ?>">
                            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                            <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
                            <input type="hidden" name="idInmueble" value="<?= $id ?>">
                            <input type="hidden" name="tipo" value="inmueble">
                            <button type="submit">Eliminar</button>
                        </form>
                    <form method="dialog"><button type="submit">Cerrar</button></form>
                </div>
            </dialog>
        <?php endforeach; ?>
        <?php if ($inmuebleGastos !== null): ?>
            <dialog open id="gastos-inmueble" data-inmueble="<?= $idInmueble ?>" aria-labelledby="titulo-gastos">
                <h2 id="titulo-gastos">Gastos fijos de <?= $h($inmuebleGastos['nombreInmueble']) ?></h2>
                <?php if (!$gastos): ?>
                    <p>Este inmueble no tiene gastos fijos configurados.</p>
                <?php else: ?>
                    <dl>
                        <?php foreach ($gastos as $gasto): ?>
                            <dt><strong><?= $h($gasto['nombreGasto']) ?></strong></dt>
                            <dd><?= $h($gasto['importe']) ?> <?= $h($gasto['moneda']) ?> al mes;
                                día de pago <?= $h($gasto['diaCobro']) ?>;
                                <?= (int) $gasto['habilitado'] === 1 ? 'activo' : 'deshabilitado' ?></dd>
                        <?php endforeach; ?>
                    </dl>
                <?php endif; ?>
                <a class="boton" data-cerrar-gastos href="<?= $h('listar.php?' . http_build_query($parametros + $filtros) . '#ver-gastos-' . $idInmueble) ?>">Cerrar</a>
            </dialog>
        <?php endif; ?>
        <noscript><p>Activa JavaScript para abrir las acciones de cada inmueble.</p></noscript>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $error === '' ? $mensaje : '', filtrosCombo: false); ?>
<?php gestaloNotificarCambioMenu($idEmpresa, $mensaje !== ''); ?>
<?php gestaloMostrarFiltroResultadosCargados(); ?>
<script>
    document.querySelectorAll('tr[data-dialogo]').forEach(fila => {
        const abrir = () => document.getElementById(fila.dataset.dialogo).showModal();
        fila.querySelector('.seleccionar-inmueble').addEventListener('click', abrir);
        fila.addEventListener('click', evento => {
            if (!evento.target.closest('button, a, input, select')) abrir();
        });
    });
</script>
</body>
</html>
