<?php
require_once __DIR__ . '/../../../Nucleo/util/Compartidos/db.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';
require_once gestaloDirectorioUtil() . '/BaseDatos/db.php';
require_once __DIR__ . '/../../../Nucleo/util/Compartidos/consultas.php';
require_once __DIR__ . '/../../../Nucleo/util/Confirmaciones/confirmaciones.php';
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
$fechaLocal = 'gestaloMostrarFechaReserva';
if (!is_string($_SESSION['csrf'] ?? null)) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf'];
$parametrosRegreso = gestaloParametrosRetornoListadoReservas($_GET, $idEmpresa);
$confirmacion = gestaloLeerDecision('reservas_cancelar', $idEmpresa, $csrf);
$error = $confirmacion['error'];
$mensaje = $_SESSION['gestalo_reserva_cancelada'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_reserva_cancelada'][$idEmpresa]);

$idEstancia = isset($_POST['idEstancia'])
    ? filter_var($_POST['idEstancia'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : null;
$seleccionada = null;
$cancelables = [];
$canceladas = [];
$ejecutarAccion = $confirmacion['aceptada'];

try {
    $pdo = getGestaloPDO();
    $reservas = gestaloListarReservas($pdo, $idEmpresa);
    $cancelables = array_values(array_filter($reservas, static fn(array $reserva): bool => gestaloReservaCancelable($reserva)));
    $canceladas = array_values(array_filter($reservas, static fn(array $reserva): bool => $reserva['estado'] === 'cancelada'));

    if ($metodo === 'POST' && !$confirmacion['aceptada'] && !$confirmacion['cancelada'] && $error === '') {
        $token = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
        if (!hash_equals($csrf, $token)) {
            http_response_code(403);
            $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
        } elseif ($idEstancia === false || $idEstancia === null) {
            http_response_code(400);
            $error = 'Selecciona una reserva válida para cancelar.';
        } else {
            $seleccionada = gestaloBuscarReserva($pdo, $idEmpresa, $idEstancia);
            if ($seleccionada === null) {
                http_response_code(404);
                $error = 'La reserva no existe o no pertenece a esta empresa.';
                $seleccionada = null;
            } elseif (!gestaloReservaCancelable($seleccionada)) {
                http_response_code(409);
                $error = 'Esta reserva ya no es cancelable. Se requiere una reserva sin check-in cuya salida prevista no haya pasado.';
                $seleccionada = null;
            } elseif (($_POST['paso'] ?? '') === 'cancelar') {
                $ejecutarAccion = gestaloConfirmarProcesamiento(
                    $confirmacion, $pdo, 'reservas_cancelar', $idEmpresa, $nombreEmpresa
                );
            } elseif (($_POST['paso'] ?? '') !== 'revisar') {
                throw new InvalidArgumentException('El paso de cancelación no es válido.');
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
            throw new InvalidArgumentException('La reserva confirmada no es válida.');
        }
        gestaloCancelarReserva($pdo, $idEmpresa, $idConfirmado, $confirmacion['datos'], $confirmacion['antes']);
        $_SESSION['gestalo_reserva_cancelada'][$idEmpresa] = 'La reserva se canceló correctamente.';
        header('Location: cancelar.php?' . http_build_query($parametrosRegreso), true, 303);
        exit;
    }
} catch (InvalidArgumentException | DomainException $e) {
    http_response_code($e instanceof DomainException ? 409 : 422);
    $error = $e->getMessage();
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudo cargar o cancelar la reserva: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudieron cargar o cancelar las reservas.';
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
    <title>Cancelar reserva | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1000px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; }
        .empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; color: #123f57; font-weight: 600; }
        .empresa strong { display: block; margin-top: 2px; font-size: 1.2em; }
        .filtro { display: grid; grid-template-columns: 1fr auto; gap: 8px; align-items: end; max-width: 680px; }
        label { display: block; margin-top: 12px; font-weight: 600; }
        input, select { width: 100%; margin-top: 7px; padding: 11px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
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
    <link rel="stylesheet" href="../../../Nucleo/tablas.css">
    <script src="../../../Nucleo/tablas.js" defer></script>
    <link rel="stylesheet" href="../../../Nucleo/accesos.css">
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p><a class="gestalo-volver" href="<?= $h('../Listar/listar.php?' . http_build_query($parametrosRegreso)) ?>">Volver a reservas</a></p>
    <p>Configuración › Mis reservas › Cancelar</p>
    <h1>Cancelar reserva</h1>
    <div class="empresa">Empresa<strong><?= $h($nombreEmpresa) ?></strong></div>
    <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($seleccionada === null): ?>
        <p>Se muestran reservas sin check-in cuya salida prevista aún no ha pasado. Cancelar conserva el historial y no procesa devoluciones.</p>
    <?php endif; ?>

    <?php if ($seleccionada === null && $cancelables === []): ?>
        <p class="sin-resultados">No hay reservas disponibles para cancelar.</p>
    <?php elseif ($seleccionada === null): ?>
        <div class="filtro">
            <label for="filtro-reservas">Filtrar reservas
                <input id="filtro-reservas" type="search" maxlength="100" autocomplete="off" placeholder="Huésped, alojamiento o fechas">
            </label>
            <button type="button" class="limpiar" id="limpiar-filtro" title="Borrar filtro" aria-label="Borrar filtro">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg>
            </button>
        </div>
        <div class="tabla-contenedor">
            <table>
                <thead><tr><th>Huésped</th><th>Alojamiento</th><th>Check-in previsto</th><th>Check-out previsto</th><th>Acción</th></tr></thead>
                <tbody id="filas-reservas">
                <?php foreach ($cancelables as $reserva):
                    $huesped = trim($reserva['nombres'] . ' ' . $reserva['apellidos']);
                    $huesped = $huesped !== '' ? $huesped : 'Huésped no disponible';
                    $entradaLocal = $fechaLocal($reserva['previstoCheckIn'], $reserva['zonaHoraria']);
                    $salidaLocal = $fechaLocal($reserva['previstoCheckOut'], $reserva['zonaHoraria']);
                    $busqueda = mb_strtolower($huesped . ' ' . $reserva['nombreAlojamiento'] . ' ' . $entradaLocal . ' ' . $salidaLocal, 'UTF-8');
                ?>
                    <tr data-busqueda="<?= $h($busqueda) ?>">
                        <td><?= $h($huesped) ?></td>
                        <td><?= $h($reserva['nombreAlojamiento']) ?></td>
                        <td><?= $h($entradaLocal) ?></td>
                        <td><?= $h($salidaLocal) ?></td>
                        <td>
                            <form method="post" action="cancelar.php?<?= $h(http_build_query($parametrosRegreso)) ?>">
                                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                                <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
                                <input type="hidden" name="idEstancia" value="<?= (int) $reserva['idEstancia'] ?>">
                                <input type="hidden" name="paso" value="revisar">
                                <button type="submit">Revisar cancelación</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p id="sin-coincidencias" class="sin-resultados" hidden>No hay reservas que coincidan con el filtro.</p>
        </div>
    <?php endif; ?>

    <?php if ($seleccionada !== null): ?>
        <section class="datos" aria-label="Reserva seleccionada">
            <h2>Reserva que se cancelará</h2>
            <dl>
                <div><dt>Huésped</dt><dd><?= $h(trim($seleccionada['nombres'] . ' ' . $seleccionada['apellidos']) ?: 'No disponible') ?></dd></div>
                <div><dt>Alojamiento</dt><dd><?= $h($seleccionada['nombreAlojamiento']) ?></dd></div>
                <div><dt>Check-in previsto</dt><dd><?= $h($fechaLocal($seleccionada['previstoCheckIn'], $seleccionada['zonaHoraria'])) ?></dd></div>
                <div><dt>Check-out previsto</dt><dd><?= $h($fechaLocal($seleccionada['previstoCheckOut'], $seleccionada['zonaHoraria'])) ?></dd></div>
                <div><dt>Total de la reserva</dt><dd><?= $h(($seleccionada['monedaReserva'] ?? '') . ' ' . ($seleccionada['totalReserva'] ?? 'No registrado')) ?></dd></div>
            </dl>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
                <input type="hidden" name="idEstancia" value="<?= (int) $seleccionada['idEstancia'] ?>">
                <input type="hidden" name="paso" value="cancelar">
                <label for="modalidadCancelacion">¿Cuánto se cobrará?</label>
                <select name="modalidadCancelacion" id="modalidadCancelacion" required>
                    <option value="">Selecciona una opción</option>
                    <?php foreach (['gratuita' => 'No cobrar nada', 'total' => 'Cobrar el importe completo', 'monto' => 'Elegir una cantidad específica', 'porcentaje' => 'Calcular según un porcentaje'] as $valor => $etiqueta): ?>
                        <option value="<?= $h($valor) ?>" <?= ($_POST['modalidadCancelacion'] ?? '') === $valor ? 'selected' : '' ?>><?= $h($etiqueta) ?></option>
                    <?php endforeach; ?>
                </select>
                <div id="campoValorCancelacion">
                    <label for="valorCancelacion">Monto o porcentaje</label>
                    <input id="valorCancelacion" name="valorCancelacion" inputmode="decimal" value="<?= $h(is_string($_POST['valorCancelacion'] ?? null) ? $_POST['valorCancelacion'] : '') ?>">
                </div>
                <div id="campoEstadoCobro">
                    <label for="estadoCobro">Estado del cobro</label>
                    <select id="estadoCobro" name="estadoCobro">
                        <option value="">Selecciona una opción</option>
                        <option value="pendiente" <?= ($_POST['estadoCobro'] ?? '') === 'pendiente' ? 'selected' : '' ?>>Pendiente de cobro</option>
                        <option value="cobrado" <?= ($_POST['estadoCobro'] ?? '') === 'cobrado' ? 'selected' : '' ?>>Ya cobrado fuera del sistema</option>
                    </select>
                </div>
                <p>No se realizará ningún cobro ni devolución automática. Según las preferencias de la empresa, la cancelación puede guardarse sin una confirmación adicional.</p>
                <button type="submit">Cancelar reserva</button>
            </form>
        </section>
    <?php endif; ?>
    <?php if ($canceladas): ?>
        <section aria-label="Historial de cancelaciones">
            <h2>Historial de cancelaciones</h2>
            <div class="tabla-contenedor">
                <table>
                    <thead><tr><th>Huésped</th><th>Alojamiento</th><th>Entrada prevista</th><th>Modalidad</th><th>Cargo</th><th>Estado del cobro</th></tr></thead>
                    <tbody>
                    <?php foreach ($canceladas as $cancelada): ?>
                        <tr>
                            <td><?= $h(trim($cancelada['nombres'] . ' ' . $cancelada['apellidos'])) ?></td>
                            <td><?= $h($cancelada['nombreAlojamiento']) ?></td>
                            <td><?= $h($fechaLocal($cancelada['previstoCheckIn'], $cancelada['zonaHoraria'])) ?></td>
                            <td><?= $h($cancelada['modalidadCancelacion'] ?? 'No registrada') ?><?= $cancelada['modalidadCancelacion'] === 'porcentaje' ? ' (' . $h($cancelada['valorCancelacion']) . ' %)' : '' ?></td>
                            <td><?= $cancelada['montoCancelacion'] === null ? 'No registrado' : $h($cancelada['monedaReserva'] . ' ' . $cancelada['montoCancelacion']) ?></td>
                            <td><?= $h($cancelada['estadoCobroCancelacion'] ?? ($cancelada['modalidadCancelacion'] === 'gratuita' ? 'No se cobra' : 'No registrado')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $mensaje); ?>
<?php gestaloNotificarCambioMenu($idEmpresa, $mensaje !== ''); ?>
<script>
    const modalidad = document.getElementById('modalidadCancelacion');
    if (modalidad) {
        const valor = document.getElementById('campoValorCancelacion');
        const estadoCobro = document.getElementById('campoEstadoCobro');
        const actualizarCobro = () => {
            valor.hidden = !['monto', 'porcentaje'].includes(modalidad.value);
            estadoCobro.hidden = !['total', 'monto', 'porcentaje'].includes(modalidad.value);
            valor.querySelector('input').disabled = valor.hidden;
            estadoCobro.querySelector('select').disabled = estadoCobro.hidden;
        };
        modalidad.addEventListener('change', actualizarCobro);
        actualizarCobro();
    }
    const filtro = document.getElementById('filtro-reservas');
    const limpiar = document.getElementById('limpiar-filtro');
    const filas = Array.from(document.querySelectorAll('#filas-reservas tr'));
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
