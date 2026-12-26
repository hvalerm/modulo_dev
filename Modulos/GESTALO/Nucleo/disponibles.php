<?php
require_once __DIR__ . '/util/Compartidos/db.php';
require_once __DIR__ . '/util/Compartidos/Menu/consultas-menu-opciones.php';
require_once __DIR__ . '/util/Propiedades/Alojamientos/consultas-alojamientos-gestion.php';
require_once __DIR__ . '/util/Reservas/Consultas/reservas-consulta-listado.php';
require_once __DIR__ . '/util/Reservas/Consultas/reservas-fechas.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
$idEmpresa = (int) $empresa['id_empresa'];
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$grupos = [];
$error = '';
session_write_close();
try {
    $pdo = getGestaloPDO();
    $grupos = gestaloDisponibilidadPorAlojamiento(
        gestaloListarAlojamientosDisponibilidad($pdo, $idEmpresa),
        gestaloListarIngresosDisponibilidad($pdo, $idEmpresa)
    );
} catch (PDOException | RuntimeException | DomainException | UnexpectedValueException $e) {
    error_log('GESTALO: no se pudo consultar la disponibilidad: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudo consultar la disponibilidad. Inténtalo más tarde.';
}
$enlace = static fn(array $alojamiento): string => 'calendario.php?' . http_build_query([
    'id' => (int) $alojamiento['idAlojamiento'], 'empresa' => $idEmpresa,
] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : []));
$dias = static fn(array $alojamiento): string => $alojamiento['diasHastaIngreso'] === null
    ? 'Sin próximo ingreso registrado' : $alojamiento['diasHastaIngreso'] . ' días hasta el próximo ingreso';
$fecha = static fn(array $alojamiento): string => $alojamiento['proximoIngreso'] === null
    ? 'No registrado' : (new DateTimeImmutable($alojamiento['proximoIngreso']))->format('d/m/Y');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Disponible para hoy | GESTALO</title>
    <link rel="icon" type="image/png" href="../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', sans-serif; }
        main { max-width: 1000px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; }
        .aviso { padding: 14px; background: #e8f3fa; border-left: 4px solid #236d8e; }
        .grupo-tabla { margin: 20px 0; padding: 18px; border: 1px solid #aebdc6; border-radius: 12px; }
        .grupo-tabla h2 { margin-top: 0; }
        .tabla { overflow-x: auto; } table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px; border-bottom: 1px solid #d8e0e5; text-align: left; }
        th { background: #f3f6f8; } tbody tr { position: relative; cursor: pointer; }
        tbody tr:hover, tbody tr:focus-within { background: #e8f3fa; }
        tbody tr:focus-within { outline: 2px solid #236d8e; outline-offset: -2px; }
        tbody a { color: inherit; font-weight: 700; text-decoration: none; } tbody a::after { content: ''; position: absolute; inset: 0; }
        .tarjeta { display: block; padding: 20px; margin: 16px 0; border: 1px solid #aebdc6; border-radius: 10px; color: inherit; text-decoration: none; }
        .tarjeta[hidden] { display: none; }
        .tarjeta:hover, .tarjeta:focus-visible { background: #e8f3fa; }
        .tarjeta strong, .tarjeta span { display: block; margin: 5px 0; }
        .filtro-inmuebles label { display: block; font-weight: 600; }
        .filtro-inmuebles input { width: min(100%, 400px); margin-top: 7px; padding: 10px; border: 1px dotted #aebdc6; border-radius: 7px; font: inherit; }
        .filtro-inmuebles input:focus { outline: 2px dashed #000; outline-offset: 2px; }
        .filtro-inmuebles p { color: #526977; }
        .error { color: #8c241d; }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 18px; } .grupo-tabla { padding: 12px; } }
    </style>
    <link rel="stylesheet" href="./tablas.css">
    <script src="./tablas.js" defer></script>
</head>
<body>
<main>
    <p>Empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong></p>
    <h1>Disponible para hoy</h1>
    <p class="aviso">Este filtro no garantiza que el alojamiento esté libre ahora: puede tener una reserva en curso. Consulta el calendario antes de reservar. Los días indicados se cuentan desde hoy hasta el próximo ingreso registrado.</p>
    <?php if ($error !== ''): ?>
        <p class="error" role="alert"><?= $h($error) ?></p>
    <?php elseif ($grupos === []): ?>
        <p>No hay alojamientos disponibles para hoy.</p>
    <?php else: ?>
        <div id="filtroInmuebles" class="filtro-inmuebles" hidden>
            <label for="buscarInmueble">Filtrar inmuebles por nombre</label>
            <input id="buscarInmueble" type="search" autocomplete="off" aria-describedby="resultadoFiltroInmuebles">
            <p id="resultadoFiltroInmuebles" role="status" aria-live="polite"></p>
        </div>
        <?php foreach ($grupos as $alojamientos): $primero = $alojamientos[0]; ?>
            <?php if ((int) $primero['esAlojamiento'] === 1): ?>
                <a class="tarjeta" data-nombre-inmueble="<?= $h($primero['nombreInmueble']) ?>" href="<?= $h($enlace($primero)) ?>">
                    <strong><?= $h($primero['nombreInmueble']) ?></strong>
                    <span>Precio por noche: <?= $h($primero['tipoMoneda'] . ' ' . $primero['precio']) ?></span>
                    <span><?= $h($dias($primero)) ?></span>
                    <span>Próximo check-in: <?= $h($fecha($primero)) ?></span>
                </a>
            <?php else: ?>
                <section class="grupo-tabla" data-nombre-inmueble="<?= $h($primero['nombreInmueble']) ?>">
                    <h2><?= $h($primero['nombreInmueble']) ?></h2>
                    <div class="tabla"><table>
                        <thead><tr><th>Alojamiento</th><th>Precio por noche</th><th>Días hasta ingreso</th><th>Próximo check-in</th></tr></thead>
                        <tbody>
                        <?php foreach ($alojamientos as $alojamiento): ?>
                            <tr>
                                <td><a href="<?= $h($enlace($alojamiento)) ?>"><?= $h($alojamiento['nombreAlojamiento']) ?></a></td>
                                <td><?= $h($alojamiento['tipoMoneda'] . ' ' . $alojamiento['precio']) ?></td>
                                <td><?= $h($dias($alojamiento)) ?></td>
                                <td><?= $h($fecha($alojamiento)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table></div>
                </section>
            <?php endif; ?>
        <?php endforeach; ?>
    <?php endif; ?>
</main>
<?php if ($error === '' && $grupos !== []): ?><script src="reservas-filtro.js" defer></script><?php endif; ?>
</body>
</html>
