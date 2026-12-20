<?php
require_once __DIR__ . '/../../Nucleo/util/db.php';
require_once __DIR__ . '/../../Nucleo/util/consultas.php';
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
$pestana = $_GET['pestana'] ?? 'personal';
$buscar = $_GET['buscar'] ?? '';
$desde = $_GET['desde'] ?? '';
$hasta = $_GET['hasta'] ?? '';
$error = '';
if (!is_string($pestana) || !in_array($pestana, ['personal', 'tareas', 'vacaciones', 'turnos', 'faltas'], true)
    || !is_string($buscar) || mb_strlen(trim($buscar), 'UTF-8') > 100
    || !is_string($desde) || ($desde !== '' && !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $desde))
    || !is_string($hasta) || ($hasta !== '' && !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $hasta))
    || ($desde !== '' && $hasta !== '' && $hasta < $desde)) {
    http_response_code(400);
    $error = 'Los filtros del historial no son válidos.';
    $pestana = 'personal';
    $buscar = '';
    $desde = '';
    $hasta = '';
}
$buscar = trim($buscar);
$parametros = ['empresa' => $idEmpresa, 'pestana' => $pestana, 'buscar' => $buscar, 'desde' => $desde, 'hasta' => $hasta];
if (($_GET['embed'] ?? null) === '1') {
    $parametros['embed'] = '1';
}
$historial = [];
if ($error === '') {
    try {
        $historial = gestaloListarHistorialPersonal(getGestaloPDO(), $idEmpresa, $pestana, $buscar, $desde, $hasta);
    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        $error = $e->getMessage();
    } catch (PDOException | RuntimeException $e) {
        error_log('GESTALO: no se pudo consultar el historial personal: ' . $e->getMessage());
        http_response_code(503);
        $error = 'No se pudo cargar el historial. Inténtalo más tarde.';
    }
}
$pestanas = [
    'personal' => 'Personal',
    'tareas' => 'Tareas',
    'vacaciones' => 'Vacaciones',
    'turnos' => 'Turnos',
    'faltas' => 'Faltas',
];
$operaciones = [
    'INSERT' => 'Creado',
    'UPDATE' => 'Actualizado',
    'DELETE' => 'Eliminado',
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Historial | GESTALO</title>
    <link rel="icon" type="image/png" href="../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #edf2f5; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1180px; margin: auto; padding: 28px; background: #fff; border: 1px solid #dfe7ec; border-radius: 14px; box-shadow: 0 8px 24px rgba(30,65,82,.08); }
        .migas { margin: 0 0 8px; color: #587080; }
        h1 { margin: 0; }
        .empresa { margin: 12px 0 20px; color: #587080; }
        .empresa strong { color: #1b2a35; }
        .pestanas { display: flex; gap: 8px; margin: 18px 0 0; border-bottom: 1px solid #dfe7ec; }
        .pestanas a { margin-bottom: -1px; padding: 11px 16px; border: 1px solid transparent; border-bottom: 0; border-radius: 8px 8px 0 0; color: #405663; font-weight: 700; text-decoration: none; }
        .pestanas a.activa { border-color: #dfe7ec; background: #fff; color: #236d8e; }
        .filtros { display: grid; grid-template-columns: minmax(220px, 2fr) minmax(150px, 1fr) minmax(150px, 1fr) auto; gap: 12px; align-items: end; margin: 18px 0; padding: 16px; border: 1px solid #dfe7ec; border-radius: 10px; background: #fbfcfd; }
        label { display: block; color: #405663; font-weight: 650; }
        input { width: 100%; margin-top: 7px; padding: 11px 12px; border: 1px solid #aebdc6; border-radius: 7px; background: #fff; font: inherit; }
        input[type="search"] { border-style: dotted; }
        input:focus, button:focus-visible, a:focus-visible { outline: 3px solid #77b8d5; outline-offset: 2px; }
        button { min-height: 42px; padding: 10px 14px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 650; cursor: pointer; }
        .lista { display: grid; gap: 10px; }
        article { display: grid; grid-template-columns: 180px minmax(110px, 150px) 1fr; gap: 14px; align-items: start; padding: 16px; border: 1px solid #dfe7ec; border-radius: 10px; background: #fbfcfd; }
        time { color: #587080; }
        .operacion { display: inline-flex; width: fit-content; min-height: 28px; align-items: center; padding: 4px 9px; border-radius: 999px; background: #dcecf7; color: #23566e; font-size: .88rem; font-weight: 700; }
        .operacion.actualizado { background: #dff1e5; color: #1f6635; }
        .operacion.eliminado { background: #fde2df; color: #9a2d25; }
        dl { display: grid; grid-template-columns: minmax(120px, 180px) 1fr; gap: 4px 12px; margin: 0; }
        dt { color: #405663; font-weight: 700; }
        dd { margin: 0; overflow-wrap: anywhere; }
        .vacio, .error { padding: 12px; border-radius: 7px; }
        .vacio { background: #f3f6f8; }
        .error { background: #fff0ef; color: #8c241d; }
        @media (max-width: 760px) {
            body { padding: 12px; }
            main { padding: 18px; }
            .pestanas { overflow-x: auto; }
            .filtros { grid-template-columns: 1fr; }
            article { grid-template-columns: 1fr; }
            dl { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<main>
    <p class="migas">GESTALO › Mi personal</p>
    <h1>Historial</h1>
    <p class="empresa">Cambios registrados de <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <nav class="pestanas" aria-label="Categorías del historial">
        <?php foreach ($pestanas as $clave => $etiqueta): ?>
            <?php $ruta = $parametros; $ruta['pestana'] = $clave; ?>
            <a class="<?= $pestana === $clave ? 'activa' : '' ?>" href="historial.php?<?= $h(http_build_query($ruta)) ?>">
                <?= $h($etiqueta) ?>
            </a>
        <?php endforeach; ?>
    </nav>
    <form method="get" class="filtros">
        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
        <input type="hidden" name="pestana" value="<?= $h($pestana) ?>">
        <?php if (isset($parametros['embed'])): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
        <label>Buscar nombre, documento o dato<input name="buscar" type="search" maxlength="100" value="<?= $h($buscar) ?>"></label>
        <label>Desde<input name="desde" type="date" value="<?= $h($desde) ?>"></label>
        <label>Hasta<input name="hasta" type="date" value="<?= $h($hasta) ?>"></label>
        <button type="submit">Aplicar filtros</button>
    </form>
    <?php if ($error !== ''): ?><p class="error" role="alert"><?= $h($error) ?></p>
    <?php elseif (!$historial): ?>
        <p class="vacio">No hay movimientos registrados para estos filtros.</p>
    <?php else: ?>
        <section class="lista" aria-label="Movimientos de <?= $h($pestanas[$pestana]) ?>">
            <?php foreach ($historial as $registro):
                $claseOperacion = strtolower($operaciones[$registro['operacion']] ?? $registro['operacion']);
                $datos = $registro['datosNuevos'] ?? $registro['datosAnteriores'] ?? [];
                if (!is_array($datos)) $datos = [];
            ?>
                <article>
                    <time datetime="<?= $h($registro['fecha']) ?>"><?= $h($registro['fecha']) ?></time>
                    <span class="operacion <?= $h($claseOperacion) ?>">
                        <?= $h($operaciones[$registro['operacion']] ?? $registro['operacion']) ?>
                    </span>
                    <dl>
                        <?php foreach ($datos as $campo => $valor):
                            if ($valor === null) $valor = 'Sin dato';
                            if (is_array($valor)) $valor = json_encode($valor, JSON_UNESCAPED_UNICODE);
                            $etiquetas = [
                                'idPersonal' => 'Personal (ID)',
                                'nombres' => 'Nombres',
                                'apellidos' => 'Apellidos',
                                'tipoDocumento' => 'Documento',
                                'numeroDocumento' => 'Número',
                                'habilitado' => 'Habilitado',
                                'eliminado' => 'Eliminado',
                                'idTarea' => 'Tarea (ID)',
                                'descripcion' => 'Descripción',
                                'estado' => 'Estado',
                                'idVacacion' => 'Vacación (ID)',
                                'fechaInicio' => 'Desde',
                                'fechaFin' => 'Hasta',
                                'motivo' => 'Motivo',
                                'comentarioRevision' => 'Comentario',
                            ];
                        ?>
                            <dt><?= $h($etiquetas[$campo] ?? ucfirst($campo)) ?></dt>
                            <dd><?= $h((string) $valor) ?></dd>
                        <?php endforeach; ?>
                        <?php if (!$datos): ?>
                            <dt>Movimiento</dt><dd>Registro de auditoría sin datos visibles.</dd>
                        <?php endif; ?>
                    </dl>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
</main>
</body>
</html>
