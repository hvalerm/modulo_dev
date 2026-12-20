<?php
require_once __DIR__ . '/../../../../Nucleo/util/db.php';
require_once __DIR__ . '/../../../../Nucleo/util/consultas.php';
require_once __DIR__ . '/../../../util/interacciones.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
$idEmpresa = (int) $empresa['id_empresa'];
$idInmueble = filter_var($_GET['idInmueble'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$inmueble = null;
$alojamientoUnico = null;
$error = '';

if ($idInmueble === false) {
    http_response_code(400);
    $error = 'El inmueble indicado no es válido.';
} else {
    try {
        $inmueble = gestaloBuscarInmueble(getGestaloPDO(), $idEmpresa, $idInmueble);
        if ($inmueble === null) {
            http_response_code(404);
            $error = 'El inmueble no existe o no pertenece a esta empresa.';
        } elseif ((int) $inmueble['esAlojamiento'] === 1) {
            $alojamientos = gestaloListarEstadosAlojamientos(getGestaloPDO(), $idEmpresa, '', '', $idInmueble);
            if (count($alojamientos) !== 1) {
                throw new DomainException('El inmueble completo debe tener un único alojamiento. Revisa sus datos con el administrador.');
            }
            $alojamientoUnico = $alojamientos[0];
        }
    } catch (DomainException $e) {
        http_response_code(409);
        $error = $e->getMessage();
    } catch (PDOException | RuntimeException $e) {
        error_log('GESTALO: no se pudo cargar el detalle del inmueble: ' . $e->getMessage());
        http_response_code(503);
        $error = 'No se pudo cargar el inmueble. Inténtalo más tarde.';
    }
}

$creado = (int) ($_SESSION['gestalo_inmueble_creado_id'] ?? 0) === (int) $idInmueble;
if ($creado) {
    unset($_SESSION['gestalo_inmueble_creado_id']);
}
$urlNuevoInmueble = 'crear.php?' . http_build_query([
    'empresa' => $idEmpresa,
] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : []));
$urlAlojamiento = '../../Alojamientos/Crear/crear.php?' . http_build_query([
    'empresa' => $idEmpresa,
    'idInmueble' => (int) $idInmueble,
] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : []));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Inmueble | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 720px; margin: 0 auto; padding: 28px; background: #fff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        h1 { margin: 0 0 8px; }
        p { color: #526977; }
        .contexto-empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; color: #123f57; font-size: 1.05rem; font-weight: 600; line-height: 1.5; overflow-wrap: anywhere; }
        .contexto-empresa strong { font-size: 1.2em; font-weight: 800; }
        dl { display: grid; grid-template-columns: minmax(130px, .7fr) 1.3fr; gap: 12px; margin: 24px 0; }
        dt { font-weight: 600; }
        dd { margin: 0; overflow-wrap: anywhere; }
        .aviso { margin-top: 18px; padding: 12px; border-radius: 7px; }
        .error { background: #fff0ef; color: #8c241d; }
        .exito { background: #eaf6ed; color: #245c31; }
        .boton { display: inline-block; padding: 11px 18px; border-radius: 7px; background: #236d8e; color: #fff; font-weight: 600; text-decoration: none; }
        .boton:hover { background: #1a5874; }
        @media (max-width: 560px) { body { padding: 12px; } main { padding: 20px; } dl { grid-template-columns: 1fr; gap: 5px; } dd { margin-bottom: 12px; } }
    </style>
</head>
<body>
<main>
    <p class="contexto-empresa">Empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <h1>Datos del inmueble</h1>
    <?php if ($error !== ''): ?>
        <p class="aviso error" role="alert"><?= $h($error) ?></p>
    <?php elseif ($inmueble !== null): ?>
        <dl>
            <dt>ID</dt><dd><?= $h($inmueble['idInmueble']) ?></dd>
            <dt>Nombre</dt><dd><?= $h($inmueble['nombreInmueble']) ?></dd>
            <dt>Dirección</dt><dd><?= $h($inmueble['direccionInmueble']) ?></dd>
            <dt>Zona horaria</dt><dd><?= $h($inmueble['zonaHoraria']) ?></dd>
            <dt>Hora de entrada</dt><dd><?= $inmueble['horaEntrada'] === null ? 'Sin configurar' : $h(substr($inmueble['horaEntrada'], 0, 5)) ?></dd>
            <dt>Hora de salida</dt><dd><?= $inmueble['horaSalida'] === null ? 'Sin configurar' : $h(substr($inmueble['horaSalida'], 0, 5)) ?></dd>
            <dt>Habilitado</dt><dd><?= (int) $inmueble['habilitado'] === 1 ? 'Sí' : 'No' ?></dd>
            <dt>Es también un alojamiento</dt><dd><?= (int) $inmueble['esAlojamiento'] === 1 ? 'Sí' : 'No' ?></dd>
        </dl>
        <?php if ($alojamientoUnico !== null): ?>
            <h2>Alojamiento del inmueble completo</h2>
            <dl>
                <dt>Nombre</dt><dd><?= $h($alojamientoUnico['nombreAlojamiento']) ?></dd>
                <dt>Descripción</dt><dd><?= $h($alojamientoUnico['descripcion']) ?></dd>
                <dt>Disponible</dt><dd><?= (int) $alojamientoUnico['disponible'] === 1 ? 'Sí' : 'No' ?></dd>
                <dt>Habilitado</dt><dd><?= (int) $alojamientoUnico['habilitado'] === 1 ? 'Sí' : 'No' ?></dd>
            </dl>
            <p>El inmueble y su alojamiento forman una sola unidad; no admite otros alojamientos.</p>
        <?php elseif ((int) $inmueble['eliminado'] === 0): ?>
            <a class="boton" href="<?= $h($urlAlojamiento) ?>">Crear alojamiento para este inmueble</a>
        <?php endif; ?>
        <a class="boton" href="<?= $h($urlNuevoInmueble) ?>">Nuevo inmueble</a>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones(null, $creado && $error === '' ? 'El inmueble se creó correctamente.' : ''); ?>
<?php if ($creado && ($_GET['embed'] ?? null) === '1'): ?>
<script>window.parent.postMessage({tipo: 'gestalo-propiedades-actualizadas', empresa: <?= $idEmpresa ?>}, window.location.origin);</script>
<?php endif; ?>
</body>
</html>
