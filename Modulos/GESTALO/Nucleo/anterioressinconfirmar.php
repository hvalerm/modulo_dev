<?php
require_once __DIR__ . '/util/Compartidos/db.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';
require_once gestaloDirectorioUtil() . '/BaseDatos/db.php';
require_once __DIR__ . '/util/Reservas/Consultas/reservas-consulta-listado.php';
require_once __DIR__ . '/util/Reservas/Consultas/reservas-fechas.php';
require_once __DIR__ . '/util/Reservas/Consultas/reservas-operaciones-estancia.php';
require_once __DIR__ . '/util/Confirmaciones/confirmaciones-decision.php';
require_once __DIR__ . '/../Configuracion/util/interacciones-vista.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
$idEmpresa = (int) $empresa['id_empresa'];
$nombreEmpresa = (string) $empresa['nombre_empresa'];
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($metodo, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Método no permitido.');
}
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
if (!is_string($_SESSION['csrf'] ?? null)) $_SESSION['csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf'];
$decision = gestaloLeerDecision('reservas_validar_estancia', $idEmpresa, $csrf);
$error = $decision['error'];
$mensaje = $_SESSION['gestalo_estancia_validada'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_estancia_validada'][$idEmpresa]);
if ($metodo === 'GET') session_write_close();
$parametros = ['empresa' => $idEmpresa] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : []);
$reservas = [];
try {
    $pdo = getGestaloPDO();
    if ($metodo === 'POST' && !$decision['cancelada'] && $error === '') {
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
            http_response_code(403);
            throw new InvalidArgumentException('Solicitud no válida. Recarga la página e inténtalo de nuevo.');
        }
        require_once __DIR__ . '/util/Confirmaciones/confirmaciones.php';
        if (gestaloConfirmarProcesamiento($decision, $pdo, 'reservas_validar_estancia', $idEmpresa, $nombreEmpresa, null, true)) {
            gestaloValidarEstanciaAnterior($pdo, $idEmpresa, (int) $decision['datos']['idEstancia'], $decision['antes']);
            $_SESSION['gestalo_estancia_validada'][$idEmpresa] = 'La estancia se validó: entrada y salida registradas, estado finalizada e importe completo declarado pagado.';
            header('Location: anterioressinconfirmar.php?' . http_build_query($parametros), true, 303);
            exit;
        }
    }
    $ahora = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $reservas = array_values(array_filter(
        gestaloListarReservasPanel($pdo, $idEmpresa, 'reservada'),
        static fn(array $reserva): bool => gestaloReservaAnteriorSinConfirmar($reserva, $ahora)
    ));
} catch (InvalidArgumentException | DomainException $e) {
    if (http_response_code() !== 403) http_response_code($e instanceof DomainException ? 409 : 422);
    $error = $e->getMessage();
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudieron cargar o validar las estancias anteriores: ' . $e->getMessage());
    http_response_code(503);
    $error = $e instanceof PDOException ? gestaloMensajeErrorInterfazReservas($e) : gestaloMensajeErrorConexionReservas($e);
}
if ($error !== '') $decision['pendiente'] = null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Anteriores sin confirmar | GESTALO</title>
    <link rel="icon" type="image/png" href="../img/SIM.png">
    <link rel="stylesheet" href="accesos.css">
    <link rel="stylesheet" href="tablas.css">
    <script src="tablas.js" defer></script>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', sans-serif; }
        main { max-width: 1150px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; box-shadow: 0 2px 8px #1b2a3510; }
        h1 { margin-bottom: 8px; } h2 { font-size: 1.15rem; }
        .empresa, .ayuda { margin: 20px 0; padding: 18px; border-radius: 8px; background: #e8f3fa; }
        .empresa { border-left: 5px solid #236d8e; } .empresa strong { display: block; margin-top: 4px; font-size: 1.2rem; }
        .ayuda p { margin: 8px 0; line-height: 1.6; }
        .filtro { display: flex; align-items: end; gap: 10px; margin: 20px 0; }
        label { flex: 1; max-width: 650px; font-weight: 600; }
        input { display: block; width: 100%; margin-top: 8px; padding: 12px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        button { padding: 12px 16px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        button:hover { background: #19536c; } button:focus-visible, input:focus-visible { outline: 3px solid #e5a321; outline-offset: 3px; }
        .limpiar { background: #526977; }
        .tabla-contenedor { overflow-x: auto; border: 1px solid #d8e0e5; border-radius: 10px; }
        table { width: 100%; border-collapse: collapse; } th, td { padding: 14px; border-bottom: 1px solid #d8e0e5; text-align: left; vertical-align: middle; }
        th { background: #f3f6f8; } td small { display: block; margin-top: 5px; color: #526977; }
        .estado { display: inline-block; padding: 6px 10px; border-radius: 20px; background: #fff3d6; color: #694800; font-weight: 600; }
        .sin-resultados { padding: 20px; background: #f7f9fa; border-radius: 8px; }
        .error { padding: 14px; background: #fff0ef; color: #8c241d; border-radius: 7px; }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 20px; } .filtro { flex-wrap: wrap; } label { flex-basis: 100%; } th, td { padding: 10px; } }
    </style>
</head>
<body>
<main<?= $decision['pendiente'] !== null ? ' inert' : '' ?>>
    <a class="gestalo-volver" href="<?= $h('../Configuracion/Reservas/Listar/listar.php?' . http_build_query($parametros)) ?>">← Volver a reservas</a>
    <h1>Anteriores sin confirmar</h1>
    <p>Revisa las estancias cuyo periodo previsto terminó y que aún no tienen entrada ni salida registradas.</p>
    <div class="empresa">Empresa<strong><?= $h($nombreEmpresa) ?></strong></div>
    <?php if ($error !== ''): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <section class="ayuda" aria-label="Cómo validar una estancia">
        <h2>¿Qué significa validar la estancia?</h2>
        <p>Confirmas que el huésped se alojó y pagó el importe completo de las noches y cargos previstos. Se usarán las fechas previstas como check-in y check-out, y la reserva quedará <strong>finalizada</strong>.</p>
        <p>Antes de guardar se mostrará un resumen. No se realiza un cobro automático. Si las fechas, los cargos o el pago no son correctos, no valides la estancia.</p>
    </section>
    <?php if ($reservas !== []): ?>
        <div class="filtro">
            <label for="filtro-reservas">Buscar huésped, alojamiento o inmueble
                <input type="search" id="filtro-reservas" autocomplete="off" placeholder="Escribe para filtrar las reservas">
            </label>
            <button type="button" class="limpiar" id="limpiar-filtro">Limpiar filtro</button>
        </div>
        <p><strong><?= count($reservas) ?></strong> reservas pendientes de validar</p>
        <div class="tabla-contenedor">
            <table>
                <thead><tr><th>Huésped</th><th>Alojamiento</th><th>Entrada prevista</th><th>Salida prevista</th><th>Importe previsto</th><th>Situación</th><th>Acción</th></tr></thead>
                <tbody id="filas-reservas">
                <?php foreach ($reservas as $reserva):
                    $huesped = trim($reserva['nombres'] . ' ' . $reserva['apellidos']) ?: 'Huésped no disponible';
                ?>
                    <tr data-busqueda="<?= $h($huesped . ' ' . $reserva['nombreAlojamiento'] . ' ' . $reserva['nombreInmueble']) ?>">
                        <td><?= $h($huesped) ?></td>
                        <td><?= $h($reserva['nombreAlojamiento']) ?><small><?= $h($reserva['nombreInmueble']) ?></small></td>
                        <td><?= $h(gestaloMostrarFechaReserva($reserva['previstoCheckIn'], $reserva['zonaHoraria'])) ?></td>
                        <td><?= $h(gestaloMostrarFechaReserva($reserva['previstoCheckOut'], $reserva['zonaHoraria'])) ?></td>
                        <td><?= $reserva['totalReserva'] === null ? 'No registrado' : $h($reserva['monedaReserva'] . ' ' . $reserva['totalReserva']) ?></td>
                        <td><span class="estado">Sin confirmar</span></td>
                        <td>
                            <form method="post">
                                <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
                                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                                <input type="hidden" name="idEstancia" value="<?= (int) $reserva['idEstancia'] ?>">
                                <button type="submit">Validar la estancia</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="sin-resultados" id="sin-coincidencias" role="status" hidden>No hay reservas que coincidan con el filtro.</p>
    <?php elseif ($error === ''): ?>
        <p class="sin-resultados">No hay reservas anteriores sin confirmar. Las estancias ya validadas se pueden consultar en Historial.</p>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($decision, $mensaje); gestaloNotificarCambioMenu($idEmpresa, $mensaje !== ''); ?>
<script>
    const filtro = document.getElementById('filtro-reservas');
    if (filtro) {
        const filas = Array.from(document.querySelectorAll('#filas-reservas tr'));
        const normalizar = texto => texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
        const filtrar = () => {
            const valor = normalizar(filtro.value.trim());
            for (const fila of filas) fila.hidden = !normalizar(fila.dataset.busqueda).includes(valor);
            document.getElementById('sin-coincidencias').hidden = filas.some(fila => !fila.hidden);
        };
        filtro.addEventListener('input', filtrar);
        document.getElementById('limpiar-filtro').addEventListener('click', () => {
            filtro.value = '';
            filtrar();
            filtro.focus();
        });
    }
</script>
</body>
</html>
