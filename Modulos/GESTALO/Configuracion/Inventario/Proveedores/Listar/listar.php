<?php
require_once __DIR__ . '/../../../../Nucleo/util/Compartidos/db.php';
require_once __DIR__ . '/../../../../Nucleo/util/Inventario/inventario-proveedores.php';
require_once __DIR__ . '/../../../../Configuracion/util/interacciones-vista.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
$idEmpresa = (int) $empresa['id_empresa'];
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
if (!is_string($_SESSION['csrf'] ?? null)) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf'];
$mensaje = $_SESSION['gestalo_proveedor_mensaje'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_proveedor_mensaje'][$idEmpresa]);
session_write_close();
$buscar = $_GET['buscar'] ?? '';
$estado = $_GET['estado'] ?? '';
$error = '';
if (!is_string($buscar) || mb_strlen(trim($buscar), 'UTF-8') > 254
    || !is_string($estado) || !in_array($estado, ['', 'habilitado', 'inhabilitado'], true)) {
    http_response_code(400);
    $error = 'Los filtros de proveedores no son válidos.';
    $buscar = '';
    $estado = '';
}
$buscar = trim($buscar);
$proveedores = [];
$parametros = ['empresa' => $idEmpresa];
if (($_GET['embed'] ?? null) === '1') {
    $parametros['embed'] = '1';
}
if ($error === '') {
    try {
        $proveedores = gestaloListarProveedores(getGestaloPDO(), $idEmpresa, $buscar, $estado);
    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        $error = $e->getMessage();
    } catch (PDOException | RuntimeException $e) {
        error_log('GESTALO: no se pudieron listar los proveedores: ' . $e->getMessage());
        http_response_code(503);
        $error = 'No se pudieron cargar los proveedores. Inténtalo más tarde.';
    }
}
$parametrosFiltro = $parametros + ['buscar' => $buscar, 'estado' => $estado];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Proveedores de inventario | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1200px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        .empresa { padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; }
        .empresa strong { display: block; margin-top: 2px; font-size: 1.2em; }
        .filtros { display: grid; grid-template-columns: minmax(180px, 2fr) minmax(150px, 1fr) auto; gap: 12px; align-items: end; margin: 20px 0; }
        label { display: block; font-weight: 600; }
        input, select { width: 100%; margin-top: 7px; padding: 10px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        input[type="search"] { border-style: dotted; }
        button, .boton { display: inline-block; padding: 10px 14px; border: 0; border-radius: 6px; background: #236d8e; color: #fff; font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; }
        .boton-crear-proveedor { display: inline-flex; align-items: center; justify-content: center; gap: 10px; min-height: 52px; padding: 14px 20px; border-radius: 9px; background: #175c78; box-shadow: 0 3px 8px rgba(23, 92, 120, .22); font-size: 1.05rem; font-weight: 750; transition: background .15s ease, box-shadow .15s ease, transform .15s ease; }
        .boton-crear-proveedor:hover { background: #104a62; box-shadow: 0 5px 12px rgba(23, 92, 120, .3); transform: translateY(-1px); }
        .boton-crear-proveedor svg { width: 21px; height: 21px; flex: 0 0 auto; }
        .deshabilitar { background: #b52b2b; } .habilitar { background: #24743b; }
        .tabla-contenedor { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px; border-bottom: 1px solid #d8e0e5; text-align: left; vertical-align: top; }
        th { background: #f3f6f8; }
        td form { display: inline; }
        .error { padding: 12px; border-radius: 7px; background: #fff0ef; color: #8c241d; }
        .nota, small { color: #425563; }
        @media (max-width: 760px) {
            body { padding: 12px; }
            main { padding: 20px; }
            .filtros { grid-template-columns: 1fr; }
            .boton-crear-proveedor { width: 100%; }
        }
    </style>
    <link rel="stylesheet" href="../../../../Nucleo/tablas.css">
    <script src="../../../../Nucleo/tablas.js" defer></script>
</head>
<body>
<main>
    <p>GESTALO › Configuración › Inventario</p>
    <h1>Proveedores</h1>
    <p class="empresa">Contactos de abastecimiento de <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <p class="nota">Inhabilitar un proveedor conserva sus datos y las compras que ya lo referencian. Los datos de contacto son opcionales.</p>
    <?php if ($mensaje !== ''): ?><p role="status"><?= $h($mensaje) ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <p><a class="boton boton-crear-proveedor" href="../Crear/crear.php?<?= $h(http_build_query($parametros)) ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true" focusable="false">
            <path d="M12 5v14M5 12h14"></path>
        </svg>
        <span>Crear proveedor</span>
    </a></p>
    <form method="get" class="filtros">
        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
        <?php if (isset($parametros['embed'])): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
        <label>Nombre o datos de contacto<input name="buscar" type="search" maxlength="254" value="<?= $h($buscar) ?>"></label>
        <label>Estado<select name="estado">
            <?php foreach (['' => 'Todos', 'habilitado' => 'Habilitados', 'inhabilitado' => 'Inhabilitados'] as $valor => $etiqueta): ?>
                <option value="<?= $h($valor) ?>"<?= $estado === $valor ? ' selected' : '' ?>><?= $h($etiqueta) ?></option>
            <?php endforeach; ?>
        </select></label>
        <button type="submit">Actualizar proveedores</button>
    </form>
    <?php if ($error === ''): ?>
        <div class="tabla-contenedor">
            <table>
                <thead><tr><th>Proveedor</th><th>Identificación fiscal</th><th>Correo</th><th>Teléfono</th><th>Estado</th><th>Acciones</th></tr></thead>
                <tbody>
                <?php foreach ($proveedores as $proveedor):
                    $id = (int) $proveedor['idProveedor'];
                    $habilitado = (int) $proveedor['habilitado'] === 1;
                    $accionParametros = $parametrosFiltro + ['idProveedor' => $id];
                ?>
                    <tr>
                        <td><?= $h($proveedor['nombreProveedor']) ?></td>
                        <td><?= ($proveedor['identificacionFiscal'] ?? '') !== '' ? $h($proveedor['identificacionFiscal']) : 'No registrada' ?></td>
                        <td><?= ($proveedor['correo'] ?? '') !== '' ? $h($proveedor['correo']) : 'No registrado' ?></td>
                        <td><?= ($proveedor['telefono'] ?? '') !== '' ? $h($proveedor['telefono']) : 'No registrado' ?></td>
                        <td><?= $habilitado ? 'Habilitado' : 'Inhabilitado' ?></td>
                        <td>
                            <a class="boton" href="../Actualizar/actualizar.php?<?= $h(http_build_query($accionParametros)) ?>">Editar</a>
                            <form method="post" action="../Habilitar/habilitar.php?<?= $h(http_build_query($parametrosFiltro)) ?>">
                                <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                                <input type="hidden" name="idProveedor" value="<?= $h($id) ?>">
                                <input type="hidden" name="habilitado" value="<?= $habilitado ? '0' : '1' ?>">
                                <button type="submit" class="<?= $habilitado ? 'deshabilitar' : 'habilitar' ?>">
                                    <?= $habilitado ? 'Inhabilitar' : 'Habilitar' ?>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$proveedores): ?><tr><td colspan="6">No hay proveedores que coincidan con los filtros.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones(null, $error === '' ? $mensaje : '', filtrosCombo: false); ?>
</body>
</html>
