<?php
require_once __DIR__ . '/util/Compartidos/db.php';
require_once __DIR__ . '/util/Compartidos/Menu/consultas-menu-opciones.php';
require_once __DIR__ . '/util/Propiedades/Inmuebles/consultas-inmuebles-listados.php';
require_once __DIR__ . '/util/Propiedades/Alojamientos/consultas-alojamientos-gestion.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
$idEmpresa = (int) $empresa['id_empresa'];
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$inmuebles = [];
$error = '';
session_write_close();
try {
    $inmuebles = gestaloListarInmueblesNoEliminados(getGestaloPDO(), $idEmpresa, true);
    $gruposTipo = ['inmuebles' => [], 'alojamientos' => []];
    foreach ($inmuebles as $inmueble) {
        $grupo = (int) $inmueble['esAlojamiento'] === 1 ? 'alojamientos' : 'inmuebles';
        $gruposTipo[$grupo][] = $inmueble;
    }
    $alojamientosUnicos = $gruposTipo['alojamientos']
        ? gestaloAlojamientosUnicosMenu(gestaloListarAlojamientos(getGestaloPDO(), $idEmpresa)) : [];
} catch (PDOException | RuntimeException | UnexpectedValueException $e) {
    error_log('GESTALO: no se pudieron listar los inmuebles: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudieron cargar los inmuebles. Inténtalo más tarde.';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reservar alojamiento | GESTALO</title>
    <link rel="icon" type="image/png" href="../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 720px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        .tabla-contenedor { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px; border-bottom: 1px solid #d8e0e5; text-align: left; overflow-wrap: anywhere; }
        th { background: #f3f6f8; }
        tbody tr { position: relative; cursor: pointer; }
        tbody tr:hover { background: #e8f3fa; }
        tbody tr:focus-within { outline: 2px solid #236d8e; outline-offset: -2px; }
        tbody a { color: inherit; text-decoration: none; }
        tbody a:focus-visible { outline: none; }
        tbody a::after { content: ''; position: absolute; inset: 0; }
        .error { color: #8c241d; }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 20px; } }
    </style>
    <link rel="stylesheet" href="./tablas.css">
    <script src="./tablas.js" defer></script>
</head>
<body>
<main>
    <p>Empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong></p>
    <h1>Reservar alojamiento</h1>
    <p>Elige un inmueble y después un alojamiento para consultar su calendario y registrar una reserva.</p>
    <p>En el menú, «Disponible para hoy» puede incluir alojamientos con una reserva en curso. Consulta el calendario para comprobar las fechas. «Check-in» incluye también reservas futuras.</p>
    <?php if ($error !== ''): ?>
        <p class="error" role="alert"><?= $h($error) ?></p>
    <?php elseif (!$inmuebles): ?>
        <p>No hay inmuebles habilitados. Puedes revisarlos en Configuración › Mis inmuebles.</p>
    <?php else: ?>
        <p>Si el inmueble se alquila completo, accederás directamente a su calendario.</p>
        <div class="tabla-contenedor">
            <?php foreach ([
                'inmuebles' => 'Inmuebles',
                'alojamientos' => 'Inmuebles-Alojamientos',
            ] as $grupoTipo => $tituloGrupo): ?>
            <?php if ($gruposTipo[$grupoTipo] !== []): ?>
            <h2><?= $h($tituloGrupo) ?></h2>
            <table>
                <thead><tr><th>Inmueble</th><th>Tipo</th></tr></thead>
                <tbody>
                <?php foreach ($gruposTipo[$grupoTipo] as $inmueble):
                    $idInmueble = (int) $inmueble['idInmueble'];
                    $idUnico = $alojamientosUnicos[$idInmueble] ?? null;
                    $unico = (int) $inmueble['esAlojamiento'] === 1;
                    $url = ($unico && $idUnico !== null ? 'calendario.php' : 'inmueble.php') . '?' . http_build_query([
                        'id' => $unico && $idUnico !== null ? $idUnico : $idInmueble,
                        'empresa' => $idEmpresa,
                    ] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : []));
                ?>
                    <tr>
                        <td><a href="<?= $h($url) ?>"><?= $h($inmueble['nombreInmueble']) ?></a></td>
                        <td><?= (int) $inmueble['esAlojamiento'] === 1 ? 'También es alojamiento' : 'Inmueble' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
