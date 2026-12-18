<?php
require_once __DIR__ . '/../../../Nucleo/util/db.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';
require_once gestaloDirectorioUtil() . '/BaseDatos/db.php';
require_once __DIR__ . '/../../../Nucleo/util/consultas.php';
require_once __DIR__ . '/../../../Nucleo/util/confirmaciones.php';
require_once __DIR__ . '/../../util/interacciones.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
$idEmpresa = (int) $empresa['id_empresa'];
$nombreEmpresa = (string) ($empresa['nombre_empresa'] ?? 'Empresa');
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($metodo, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Método no permitido.');
}
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
if (!is_string($_SESSION['csrf'] ?? null)) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf'];
$confirmacion = gestaloLeerDecision('estancias_anular', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_estancia_anulada'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_estancia_anulada'][$idEmpresa]);

$idEstancia = isset($_POST['idEstancia'])
    ? filter_var($_POST['idEstancia'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : null;
$seleccionada = null;
$anulables = [];
$ejecutarAccion = $confirmacion['aceptada'];

try {
    $pdo = getGestaloPDO();
    $anulables = array_values(array_filter(
        gestaloListarEstancias($pdo, $idEmpresa),
        static fn(array $estancia): bool => gestaloEstanciaAnulable($estancia)
    ));

    if ($metodo === 'POST' && !$confirmacion['aceptada'] && !$confirmacion['cancelada'] && $error === '') {
        $token = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
        if (!hash_equals($csrf, $token)) {
            http_response_code(403);
            $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
        } elseif ($idEstancia === false || $idEstancia === null) {
            http_response_code(400);
            $error = 'Selecciona una estancia válida para anular.';
        } else {
            $seleccionada = gestaloBuscarEstancia($pdo, $idEmpresa, $idEstancia);
            if ($seleccionada === null) {
                http_response_code(404);
                $error = 'La estancia no existe o no pertenece a esta empresa.';
                $seleccionada = null;
            } elseif (!gestaloEstanciaAnulable($seleccionada)) {
                http_response_code(409);
                $error = 'Esta estancia ya no se puede anular. Solo se permiten estancias en curso o finalizadas.';
                $seleccionada = null;
            } else {
                $ejecutarAccion = gestaloConfirmarProcesamiento(
                    $confirmacion, $pdo, 'estancias_anular', $idEmpresa, $nombreEmpresa
                );
            }
        }
    }
    if ($ejecutarAccion) {
        $idConfirmado = filter_var(
            $confirmacion['datos']['idEstancia'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($idConfirmado === false) {
            throw new InvalidArgumentException('La estancia confirmada no es válida.');
        }
        gestaloCambiarEstadoEstancia($pdo, $idEmpresa, $idConfirmado, 'anulada');
        $_SESSION['gestalo_estancia_anulada'][$idEmpresa] = 'La estancia se anuló correctamente.';
        $parametros = ['empresa' => $idEmpresa];
        if (($_GET['embed'] ?? null) === '1') {
            $parametros['embed'] = '1';
        }
        header('Location: anular.php?' . http_build_query($parametros), true, 303);
        exit;
    }
} catch (InvalidArgumentException | DomainException $e) {
    http_response_code($e instanceof DomainException ? 409 : 422);
    $error = $e->getMessage();
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudo cargar o anular la estancia: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudieron cargar o anular las estancias.';
    $seleccionada = null;
}
if ($error !== '') {
    $confirmacion['pendiente'] = null;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Anular estancia | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1000px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; }
        .empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; color: #123f57; font-weight: 600; }
        .empresa strong { display: block; margin-top: 2px; font-size: 1.2em; }
        .filtro { display: grid; grid-template-columns: 1fr auto; gap: 8px; align-items: end; max-width: 680px; }
        label { display: block; margin-top: 12px; font-weight: 600; }
        input { width: 100%; margin-top: 7px; padding: 11px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        button { padding: 10px 15px; border: 0; border-radius: 7px; background: #b52b2b; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        .limpiar { margin: 0 0 1px; width: 44px; height: 44px; padding: 0; background: #526977; }
        .limpiar svg { width: 22px; height: 22px; }
        .tabla-contenedor { overflow-x: auto; margin-top: 18px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px; border-bottom: 1px solid #d8e0e5; text-align: left; vertical-align: middle; }
        th { background: #f3f6f8; }
        .aviso { margin-top: 18px; padding: 12px; border-radius: 7px; }
        .error { background: #fff0ef; color: #8c241d; }
        .sin-resultados { padding: 18px; border-radius: 8px; background: #f7f9fa; }
        .datos { margin: 18px 0; padding: 16px; border-radius: 8px; background: #f7f9fa; }
        .datos dl { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px 18px; margin: 0; }
        .datos dt { font-weight: 700; } .datos dd { margin: 0; }
        @media (max-width: 650px) {
            body { padding: 12px; } main { padding: 20px; }
            th, td { padding: 9px; } .datos dl { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p><a href="<?= $h('../Listar/listar.php?' . http_build_query(['empresa' => $idEmpresa] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : []))) ?>">Volver a estancias</a></p>
    <p>Configuración › Mis estancias › Anular</p>
    <h1>Anular estancia</h1>
    <div class="empresa">Empresa<strong><?= $h($nombreEmpresa) ?></strong></div>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <p>Esta acción cambia el estado de una estancia en curso o finalizada a «anulada». El registro se conserva y deja de contar como ocupación activa.</p>
    <p>Según las preferencias de la empresa, la anulación puede ejecutarse sin una confirmación adicional.</p>

    <?php if ($anulables === []): ?>
        <p class="sin-resultados">No hay estancias en curso o finalizadas que se puedan anular.</p>
    <?php else: ?>
        <div class="filtro">
            <label for="filtro-estancias">Filtrar estancias
                <input id="filtro-estancias" type="search" maxlength="100" autocomplete="off" placeholder="Huésped, alojamiento, estado o fechas">
            </label>
            <button type="button" class="limpiar" id="limpiar-filtro" title="Borrar filtro" aria-label="Borrar filtro">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg>
            </button>
        </div>
        <div class="tabla-contenedor">
            <table>
                <thead><tr><th>Huésped</th><th>Alojamiento</th><th>Estado</th><th>Check-in real</th><th>Check-out real</th><th>Acción</th></tr></thead>
                <tbody id="filas-estancias">
                <?php foreach ($anulables as $estancia):
                    $huesped = trim($estancia['nombres'] . ' ' . $estancia['apellidos']);
                    $huesped = $huesped !== '' ? $huesped : 'Huésped no disponible';
                    $checkIn = gestaloMostrarFechaEstancia($estancia['checkIn'], $estancia['zonaHoraria'], 'No registrado');
                    $checkOut = gestaloMostrarFechaEstancia($estancia['checkOut'], $estancia['zonaHoraria'], 'En curso');
                    $busqueda = mb_strtolower($huesped . ' ' . $estancia['nombreAlojamiento'] . ' ' . $estancia['estado'] . ' ' . $checkIn . ' ' . $checkOut, 'UTF-8');
                ?>
                    <tr data-busqueda="<?= $h($busqueda) ?>">
                        <td><?= $h($huesped) ?></td>
                        <td><?= $h($estancia['nombreAlojamiento']) ?></td>
                        <td><?= $h($estancia['estado']) ?></td>
                        <td><?= $h($checkIn) ?></td>
                        <td><?= $h($checkOut) ?></td>
                        <td>
                            <form method="post" action="anular.php<?= ($_GET['embed'] ?? null) === '1' ? '?empresa=' . $idEmpresa . '&embed=1' : '?empresa=' . $idEmpresa ?>">
                                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                                <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
                                <input type="hidden" name="idEstancia" value="<?= (int) $estancia['idEstancia'] ?>">
                                <button type="submit">Anular estancia</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p id="sin-coincidencias" class="sin-resultados" hidden>No hay estancias que coincidan con el filtro.</p>
        </div>
    <?php endif; ?>

    <?php if ($seleccionada !== null): ?>
        <section class="datos" aria-label="Estancia seleccionada">
            <h2>Estancia que se anulará</h2>
            <dl>
                <div><dt>Huésped</dt><dd><?= $h(trim($seleccionada['nombres'] . ' ' . $seleccionada['apellidos']) ?: 'No disponible') ?></dd></div>
                <div><dt>Alojamiento</dt><dd><?= $h($seleccionada['nombreAlojamiento']) ?></dd></div>
                <div><dt>Estado</dt><dd><?= $h($seleccionada['estado']) ?></dd></div>
                <div><dt>Check-in real</dt><dd><?= $h(gestaloMostrarFechaEstancia($seleccionada['checkIn'], $seleccionada['zonaHoraria'], 'No registrado')) ?></dd></div>
                <div><dt>Check-out real</dt><dd><?= $h(gestaloMostrarFechaEstancia($seleccionada['checkOut'], $seleccionada['zonaHoraria'], 'Aún no registrado')) ?></dd></div>
            </dl>
        </section>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $mensaje); ?>
<?php gestaloNotificarCambioMenu($idEmpresa, $mensaje !== ''); ?>
<script>
    const filtro = document.getElementById('filtro-estancias');
    const limpiar = document.getElementById('limpiar-filtro');
    const filas = Array.from(document.querySelectorAll('#filas-estancias tr'));
    const avisoSinCoincidencias = document.getElementById('sin-coincidencias');
    if (filtro && limpiar) {
        const normalizar = texto => texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
        const filtrar = () => {
            const valor = normalizar(filtro.value.trim());
            let visibles = 0;
            for (const fila of filas) {
                const mostrar = normalizar(fila.dataset.busqueda || '').includes(valor);
                fila.hidden = !mostrar;
                if (mostrar) visibles++;
            }
            avisoSinCoincidencias.hidden = visibles !== 0;
        };
        filtro.addEventListener('input', filtrar);
        limpiar.addEventListener('click', () => {
            filtro.value = '';
            filtrar();
            filtro.focus();
        });
    }
</script>
</body>
</html>
