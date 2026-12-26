<?php
require_once __DIR__ . '/../../Nucleo/util/Compartidos/db.php';
require_once __DIR__ . '/../../Nucleo/util/Inventario/inventario.php';
require_once __DIR__ . '/../../Configuracion/util/interacciones.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
$idEmpresa = (int) $empresa['id_empresa'];
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit('Método no permitido.');
}
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$buscar = $_GET['buscar'] ?? '';
$categoriaEntrada = $_GET['idCategoria'] ?? '';
$ubicacion = $_GET['ubicacion'] ?? '';
$estado = $_GET['estado'] ?? '';
$error = '';
if (!is_string($buscar) || mb_strlen(trim($buscar), 'UTF-8') > 255
    || !is_string($categoriaEntrada)
    || ($categoriaEntrada !== '' && filter_var($categoriaEntrada, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false)
    || !is_string($ubicacion) || !in_array($ubicacion, ['', 'almacen', 'inmueble', 'sin_ubicacion'], true)
    || !is_string($estado) || !in_array($estado, ['', 'en_almacen', 'en_inmueble', 'en_mantenimiento', 'consumida', 'retirada', 'perdida'], true)) {
    http_response_code(400);
    $error = 'Los filtros de situación del inventario no son válidos.';
    $buscar = '';
    $categoriaEntrada = '';
    $ubicacion = '';
    $estado = '';
}
$buscar = trim($buscar);
$idCategoria = $categoriaEntrada === '' ? null : (int) $categoriaEntrada;
$parametros = [
    'empresa' => $idEmpresa,
    'buscar' => $buscar,
    'idCategoria' => $categoriaEntrada,
    'ubicacion' => $ubicacion,
    'estado' => $estado,
];
if (($_GET['embed'] ?? null) === '1') {
    $parametros['embed'] = '1';
}
$categorias = [];
$situacion = [];
$conteos = array_fill_keys([
    'en_almacen', 'en_inmueble', 'en_mantenimiento', 'consumida', 'retirada', 'perdida',
], 0);
$totalUnidades = 0;
if ($error === '') {
    try {
        $pdo = getGestaloPDO();
        $categorias = gestaloListarCategorias($pdo, $idEmpresa);
        $situacion = gestaloListarSituacionInventario(
            $pdo,
            $idEmpresa,
            $buscar,
            $idCategoria,
            $ubicacion,
            $estado
        );
        foreach ($situacion as $fila) {
            $cantidad = (int) $fila['cantidad'];
            $conteos[$fila['estado']] += $cantidad;
            $totalUnidades += $cantidad;
        }
    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        $error = $e->getMessage();
    } catch (PDOException | RuntimeException $e) {
        error_log('GESTALO: no se pudo consultar la situación del inventario: ' . $e->getMessage());
        http_response_code(503);
        $error = 'No se pudo cargar la situación del inventario. Inténtalo más tarde.';
    }
}
$estadoLabels = [
    'en_almacen' => 'En almacén',
    'en_inmueble' => 'En inmueble',
    'en_mantenimiento' => 'En mantenimiento',
    'consumida' => 'Consumida',
    'retirada' => 'Retirada',
    'perdida' => 'Pérdida',
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Situación del inventario | GESTALO</title>
    <link rel="icon" type="image/png" href="../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1250px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        .empresa { padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; }
        .empresa strong { display: block; margin-top: 2px; font-size: 1.2em; }
        .filtros { display: grid; grid-template-columns: minmax(200px, 2fr) minmax(170px, 1fr) minmax(170px, 1fr) minmax(170px, 1fr) auto; gap: 12px; align-items: end; margin: 20px 0; }
        label { display: block; font-weight: 600; }
        input, select { width: 100%; margin-top: 7px; padding: 10px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        input[type="search"] { border-style: dotted; }
        button { display: inline-block; padding: 10px 14px; border: 0; border-radius: 6px; background: #236d8e; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        .resumen { display: grid; grid-template-columns: repeat(7, minmax(100px, 1fr)); gap: 10px; margin: 20px 0; }
        .dato { padding: 14px; border: 1px solid #d8e0e5; border-radius: 8px; background: #f8fafb; }
        .dato span { display: block; color: #425563; font-size: .9em; }
        .dato strong { display: block; margin-top: 4px; font-size: 1.35em; }
        .tabla-contenedor { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px; border-bottom: 1px solid #d8e0e5; text-align: left; vertical-align: top; }
        th { background: #f3f6f8; }
        .nota, small { color: #425563; }
        .etiqueta { display: inline-block; margin: 4px 4px 0 0; padding: 3px 7px; border-radius: 12px; background: #edf1f3; color: #344b58; font-size: .82em; }
        .error { padding: 12px; border-radius: 7px; background: #fff0ef; color: #8c241d; }
        .vacio { padding: 14px; border-radius: 8px; background: #f3f6f8; }
        @media (max-width: 1050px) { .filtros { grid-template-columns: repeat(2, minmax(0, 1fr)); } .resumen { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 20px; } .filtros { grid-template-columns: 1fr; } .resumen { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    </style>
    <link rel="stylesheet" href="../../Nucleo/tablas.css">
    <script src="../../Nucleo/tablas.js" defer></script>
</head>
<body>
<main>
    <p>GESTALO › Inventario</p>
    <h1>Situación del inventario</h1>
    <p class="empresa">Unidades registradas en <strong><?= $h($empresa['nombre_empresa']) ?></strong>, agrupadas por artículo, ubicación, estado y vencimiento.</p>
    <p class="nota">La situación refleja las unidades registradas; no estima cantidades ni modifica ubicaciones. Los artículos sin unidades no aparecen. Los estados de consumo, retiro y pérdida se muestran por separado del stock ubicado.</p>
    <?php if ($error !== ''): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($error === ''): ?>
        <div class="resumen" aria-label="Conteo de unidades según filtros">
            <div class="dato"><span>Total filtrado</span><strong><?= $h(number_format($totalUnidades, 0, ',', '.')) ?></strong></div>
            <?php foreach ($estadoLabels as $estadoClave => $etiqueta): ?>
                <div class="dato"><span><?= $h($etiqueta) ?></span><strong><?= $h(number_format($conteos[$estadoClave], 0, ',', '.')) ?></strong></div>
            <?php endforeach; ?>
        </div>
        <form method="get" class="filtros">
            <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
            <?php if (isset($parametros['embed'])): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
            <label>Artículo, categoría o ubicación<input name="buscar" type="search" maxlength="255" value="<?= $h($buscar) ?>"></label>
            <label>Categoría<select name="idCategoria">
                <option value="">Todas</option>
                <?php foreach ($categorias as $categoria): ?>
                    <option value="<?= $h($categoria['idCategoria']) ?>"<?= (string) $categoria['idCategoria'] === $categoriaEntrada ? ' selected' : '' ?>>
                        <?= $h($categoria['nombreCategoria'] . ((int) $categoria['habilitado'] === 1 ? '' : ' — Inhabilitada')) ?>
                    </option>
                <?php endforeach; ?>
            </select></label>
            <label>Tipo de ubicación<select name="ubicacion">
                <?php foreach ([
                    '' => 'Todas',
                    'almacen' => 'Almacén',
                    'inmueble' => 'Inmueble',
                    'sin_ubicacion' => 'Sin ubicación actual',
                ] as $valor => $etiqueta): ?>
                    <option value="<?= $h($valor) ?>"<?= $ubicacion === $valor ? ' selected' : '' ?>><?= $h($etiqueta) ?></option>
                <?php endforeach; ?>
            </select></label>
            <label>Estado<select name="estado">
                <option value="">Todos</option>
                <?php foreach ($estadoLabels as $valor => $etiqueta): ?>
                    <option value="<?= $h($valor) ?>"<?= $estado === $valor ? ' selected' : '' ?>><?= $h($etiqueta) ?></option>
                <?php endforeach; ?>
            </select></label>
            <button type="submit">Actualizar situación</button>
        </form>
        <?php if ($situacion): ?>
            <div class="tabla-contenedor">
                <table>
                    <thead><tr><th>Artículo</th><th>Ubicación actual</th><th>Estado</th><th>Vencimiento</th><th>Unidades</th></tr></thead>
                    <tbody>
                    <?php foreach ($situacion as $fila):
                        if ($fila['tipoUbicacion'] === 'almacen') {
                            $ubicacionActual = $fila['etiquetaUbicacion'];
                            if ((int) $fila['almacenHabilitado'] !== 1) {
                                $ubicacionActual .= ' (inhabilitado)';
                            }
                        } elseif ($fila['tipoUbicacion'] === 'inmueble') {
                            $ubicacionActual = $fila['etiquetaUbicacion'];
                            if ((int) $fila['inmuebleEliminado'] === 1) {
                                $ubicacionActual .= ' (eliminado)';
                            } elseif ((int) $fila['inmuebleHabilitado'] !== 1) {
                                $ubicacionActual .= ' (inhabilitado)';
                            }
                        } else {
                            $ubicacionActual = 'Sin ubicación actual';
                        }
                        $fechaVencimiento = $fila['fechaVencimiento'] ?? null;
                        if ($fechaVencimiento === null) {
                            $vencimiento = (int) $fila['requiereVencimiento'] === 1
                                ? 'Sin fecha registrada' : 'No aplica';
                        } else {
                            $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $fechaVencimiento);
                            $vencimiento = $fecha === false ? (string) $fechaVencimiento : $fecha->format('d/m/Y');
                        }
                    ?>
                        <tr>
                            <td>
                                <?= $h($fila['nombreArticulo']) ?><br>
                                <small><?= $h($fila['nombreCategoria'] . ' — ' . gestaloEtiquetaTipoArticulo((string) $fila['tipoArticulo'])) ?></small>
                                <?php if ((int) $fila['articuloHabilitado'] !== 1): ?><br><span class="etiqueta">Artículo inhabilitado</span><?php endif; ?>
                                <?php if ((int) $fila['categoriaHabilitada'] !== 1): ?><br><span class="etiqueta">Categoría inhabilitada</span><?php endif; ?>
                            </td>
                            <td><?= $h($ubicacionActual) ?></td>
                            <td><?= $h(gestaloEtiquetaEstadoUnidadInventario((string) $fila['estado'])) ?></td>
                            <td><?= $h($vencimiento) ?></td>
                            <td><?= $h(number_format((int) $fila['cantidad'], 0, ',', '.')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="vacio">No hay unidades registradas que coincidan con los filtros. Los artículos de catálogo sin unidades no se muestran aquí.</p>
        <?php endif; ?>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones(null, ''); ?>
</body>
</html>
