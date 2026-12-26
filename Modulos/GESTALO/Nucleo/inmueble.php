<?php
require_once __DIR__ . '/util/Compartidos/db.php';
require_once __DIR__ . '/util/Compartidos/consultas.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
$idEmpresa = (int) $empresa['id_empresa'];
$idInmueble = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$inmueble = null;
$alojamientos = [];
$error = '';
if ($idInmueble === false) {
    http_response_code(400);
    $error = 'El inmueble indicado no es válido.';
} else {
    try {
        $pdo = getGestaloPDO();
        $inmueble = gestaloBuscarInmueble($pdo, $idEmpresa, $idInmueble);
        if ($inmueble === null || (int) $inmueble['eliminado'] !== 0 || (int) $inmueble['habilitado'] !== 1) {
            http_response_code(404);
            $error = 'El inmueble no existe o no está disponible.';
        } else {
            $alojamientos = array_filter(
                gestaloListarAlojamientos($pdo, $idEmpresa),
                static fn(array $alojamiento): bool => (int) $alojamiento['idInmueble'] === $idInmueble
            );
            if ((int) $inmueble['esAlojamiento'] === 1) {
                if (count($alojamientos) === 0) {
                    http_response_code(404);
                    $error = 'El alojamiento de este inmueble no está habilitado o no está disponible.';
                } elseif (count($alojamientos) !== 1) {
                    throw new UnexpectedValueException('El inmueble tiene varios alojamientos únicos habilitados.');
                } else {
                    $unico = reset($alojamientos);
                    $parametros = ['id' => (int) $unico['idAlojamiento'], 'empresa' => $idEmpresa];
                    if (($_GET['embed'] ?? null) === '1') $parametros['embed'] = '1';
                    header('Location: calendario.php?' . http_build_query($parametros), true, 303);
                    exit;
                }
            }
        }
    } catch (PDOException | RuntimeException | UnexpectedValueException $e) {
        error_log('GESTALO: no se pudieron cargar los alojamientos del inmueble: ' . $e->getMessage());
        http_response_code(503);
        $error = 'No se pudieron cargar los alojamientos. Inténtalo más tarde.';
    }
}
session_write_close();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Inmueble | GESTALO</title>
    <link rel="icon" type="image/png" href="../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 720px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        h1 { overflow-wrap: anywhere; }
        ul { padding: 0; list-style: none; }
        li { margin: 12px 0; }
        a { display: block; padding: 14px; border-radius: 7px; background: #e8f3fa; color: #123f57; text-decoration: none; overflow-wrap: anywhere; }
        a:hover { background: #d5eaf7; }
        .error { color: #8c241d; }
    </style>
    <link rel="stylesheet" href="accesos.css">
</head>
<body>
<main>
    <p><a class="gestalo-volver" href="<?= $h('listar.php?' . http_build_query(['empresa' => $idEmpresa] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : []))) ?>">Volver a Reservar</a></p>
    <?php if ($error !== ''): ?>
        <p class="error" role="alert"><?= $h($error) ?></p>
    <?php else: ?>
        <p>Empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong></p>
        <h1><?= $h($inmueble['nombreInmueble']) ?></h1>
        <?php if ((int) $inmueble['esAlojamiento'] === 1): ?>
            <p>Este inmueble también es un alojamiento.</p>
        <?php endif; ?>
        <h2>Alojamientos</h2>
        <?php if (!$alojamientos): ?>
            <p>Este inmueble no tiene alojamientos habilitados. Puedes revisarlos en Configuración › Mis alojamientos.</p>
        <?php else: ?>
            <p>Selecciona un alojamiento para consultar sus fechas y registrar una reserva.</p>
            <ul>
                <?php foreach ($alojamientos as $alojamiento): ?>
                    <?php $url = 'calendario.php?' . http_build_query([
                        'id' => (int) $alojamiento['idAlojamiento'],
                        'empresa' => $idEmpresa,
                    ] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : [])); ?>
                    <li><a href="<?= $h($url) ?>"><?= $h($alojamiento['nombreAlojamiento']) ?></a></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
