<?php
require_once __DIR__ . '/../../../Nucleo/util/db.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';
require_once gestaloDirectorioUtil() . '/BaseDatos/db.php';
require_once __DIR__ . '/../../../Nucleo/util/consultas.php';
require_once __DIR__ . '/../../util/interacciones.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
$idEmpresa = (int) $empresa['id_empresa'];
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
if (!is_string($_SESSION['csrf'] ?? null)) $_SESSION['csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf'];
$mensaje = $_SESSION['gestalo_reserva_anulada'][$idEmpresa]
    ?? $_SESSION['gestalo_reserva_revertida'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_reserva_anulada'][$idEmpresa], $_SESSION['gestalo_reserva_revertida'][$idEmpresa]);
$filtros = ['vista' => 'todas', 'buscar' => '', 'estado' => '', 'desde' => '', 'hasta' => '', 'pagina' => 1];
$resultado = ['reservas' => [], 'total' => 0, 'pagina' => 1, 'paginas' => 1, 'sinSalida' => 0];
$error = '';
$paginaSolicitada = 1;
$ahora = new DateTimeImmutable('now', new DateTimeZone('UTC'));
$historial = ($_GET['historial'] ?? null) === '1';
try {
    $entrada = $_GET;
    if ($historial) $entrada['vista'] = 'anteriores';
    $filtros = gestaloValidarFiltrosListadoReservas($entrada);
    $paginaSolicitada = $filtros['pagina'];
    $resultado = gestaloListarReservasPaginadas(getGestaloPDO(), $idEmpresa, $filtros, 25, $ahora);
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    $error = $e->getMessage();
} catch (DomainException $e) {
    error_log('GESTALO: no se pudieron clasificar las reservas: ' . $e->getMessage());
    http_response_code(503);
    $error = $e->getMessage();
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudieron listar las reservas: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudieron cargar las reservas. Inténtalo más tarde.';
}
$vista = $filtros['vista'];
$parametros = ['empresa' => $idEmpresa]
    + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : [])
    + ($historial ? ['historial' => '1'] : [])
    + $filtros;
$reservas = $resultado['reservas'];
$total = $resultado['total'];
$pagina = $resultado['pagina'];
$paginas = $resultado['paginas'];
$sinSalida = $resultado['sinSalida'];
$filtrosAplicados = $filtros['buscar'] !== '' || $filtros['estado'] !== ''
    || $filtros['desde'] !== '' || $filtros['hasta'] !== '';
session_write_close();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $historial ? 'Historial de reservas' : 'Mis reservas' ?> | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1100px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        .empresa { padding: 16px 18px; border-left: 5px solid #236d8e; background: #e8f3fa; }
        .empresa strong { display: block; margin-top: 2px; font-size: 1.2em; }
        .pestanas { margin: 20px 0; }
        .filtros { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 12px; margin: 18px 0; align-items: end; }
        label { display: block; font-weight: 600; }
        .filtros input, .filtros select { display: block; width: 100%; padding: 9px; margin-top: 6px; border: 1px solid #aebdc6; border-radius: 6px; font: inherit; }
        .filtros input[type="search"] { border-style: dotted; }
        .filtros-acciones { display: flex; gap: 10px; align-items: center; }
        button, .boton { display: inline-block; padding: 10px 14px; border: 0; border-radius: 6px; background: #236d8e; color: #fff; font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; }
        .boton-secundario { color: #17668a; background: #e8f3fa; }
        .tabla-contenedor { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px; border-bottom: 1px solid #d8e0e5; text-align: left; overflow-wrap: anywhere; }
        th { background: #f3f6f8; }
        #dialogo-anular-reserva { position: fixed; inset: 0; width: 100vw; height: 100vh; height: 100dvh; max-width: none; max-height: none; margin: 0; padding: 0; border: 0; background: transparent; overflow: hidden; }
        #dialogo-anular-reserva::backdrop { background: transparent; }
        #dialogo-anular-reserva iframe { display: block; width: 100%; height: 100%; border: 0; background: transparent; }
        tr[data-reserva-url] { cursor: pointer; }
        tr[data-reserva-url]:hover { background: #e8f3fa; }
        .error { color: #8c241d; }
        .acciones { min-width: 180px; }
        .acciones-rapidas { display: flex; flex-wrap: wrap; gap: 7px; margin-bottom: 8px; }
        .acciones-rapidas form { margin: 0; }
        .accion-acceso { display: inline-flex; align-items: center; min-height: 36px; padding: 8px 10px; border: 1px solid #a8c8d6; border-radius: 7px; background: #edf7fb; color: #175c78; font-size: .92rem; font-weight: 700; text-decoration: none; }
        .accion-acceso:hover { border-color: #77aabd; background: #dcecf3; }
        .accion-acceso:focus-visible { outline: 3px solid #77b8d5; outline-offset: 2px; }
        .accion-confirmar { border-color: #236d8e; background: #236d8e; color: #fff; }
        .accion-confirmar:hover { background: #175c78; }
        .acciones details { position: relative; }
        .acciones summary { display: inline-flex; align-items: center; min-height: 36px; padding: 7px 10px; border: 1px solid #d8e0e5; border-radius: 7px; background: #f8fafb; color: #405663; cursor: pointer; font-weight: 700; list-style: none; }
        .acciones summary::-webkit-details-marker { display: none; }
        .acciones summary::before { content: "i"; display: inline-grid; width: 19px; height: 19px; margin-right: 7px; place-items: center; border-radius: 50%; background: #dcecf3; color: #17668a; font-family: Georgia, serif; font-size: .78rem; }
        .acciones details[open] summary { border-color: #77aabd; background: #edf7fb; color: #17668a; }
        .acciones-contenido { min-width: 230px; max-width: 300px; margin-top: 7px; padding: 12px; border: 1px solid #d8e0e5; border-radius: 8px; background: #fff; box-shadow: 0 5px 14px rgba(30,65,82,.12); }
        .acciones-contenido h3 { margin: 0 0 8px; color: #405663; font-size: .95rem; }
        .acciones-contenido p { margin: 8px 0; }
        .acciones-contenido a, .acciones-contenido button { display: inline-block; margin: 4px 0; padding: 8px 10px; }
        .acciones-contenido form { margin: 4px 0; }
        .paginacion { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin: 18px 0; }
        .paginacion .accion-acceso { min-height: 42px; }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 20px; } .paginacion { align-items: flex-start; flex-direction: column; } .paginacion > span:empty { display: none; } }
    </style>
    <link rel="stylesheet" href="../../../Nucleo/pestanas.css">
    <link rel="stylesheet" href="../../../Nucleo/tablas.css">
    <script src="../../../Nucleo/tablas.js" defer></script>
</head>
<body>
<main>
    <p><?= $historial ? 'Reservas › Historial' : 'Configuración › Mis reservas' ?></p>
    <h1><?= $historial ? 'Historial de reservas' : 'Mis reservas' ?></h1>
    <p class="empresa">Empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong></p>
    <p><?= $historial ? 'Consulta las reservas anteriores y selecciona una para modificar sus fechas.' : 'Consulta y filtra las reservas de la empresa.' ?> Las fechas se muestran según la zona horaria del inmueble; si no hay fechas reales, se usan las previstas.</p>
    <?php if ($historial): ?><p id="error-anular-reserva" class="error" role="alert" hidden></p><?php endif; ?>
    <?php if (!$historial): ?>
    <nav class="pestanas" aria-label="Vistas de reservas">
        <?php foreach (['todas' => 'Todas', 'actuales' => 'Actuales', 'futuras' => 'Futuras', 'anteriores' => 'Anteriores'] as $clave => $etiqueta): ?>
            <?php $parametrosPestana = $parametros; $parametrosPestana['vista'] = $clave; $parametrosPestana['pagina'] = 1; ?>
            <a href="<?= $h('../Listar/listar.php?' . http_build_query($parametrosPestana)) ?>"<?= $vista === $clave ? ' aria-current="page"' : '' ?>><?= $h($etiqueta) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <p class="error" role="alert"><?= $h($error) ?></p>
    <?php else: ?>
        <p>Los filtros buscan en todas las reservas de esta vista, no solo en la página actual. Cada página muestra hasta 25 resultados.</p>
        <form method="get" action="../Listar/listar.php" class="filtros">
            <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
            <?php if (($_GET['embed'] ?? null) === '1'): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
            <?php if ($historial): ?><input type="hidden" name="historial" value="1"><?php endif; ?>
            <input type="hidden" name="vista" value="<?= $h($vista) ?>">
            <label for="buscar">Buscar huésped, alojamiento o inmueble
                <input id="buscar" name="buscar" type="search" maxlength="100" value="<?= $h($filtros['buscar']) ?>" autocomplete="off">
            </label>
            <label for="estado">Estado
                <select id="estado" name="estado"><option value="">Todos</option>
                <?php foreach (['reservada', 'en curso', 'finalizada', 'cancelada', 'anulada'] as $estado): ?>
                    <option value="<?= $h($estado) ?>"<?= $filtros['estado'] === $estado ? ' selected' : '' ?>><?= $h($estado) ?></option>
                <?php endforeach; ?>
                </select>
            </label>
            <label for="desde">Ingreso desde
                <input id="desde" name="desde" type="date" value="<?= $h($filtros['desde']) ?>">
            </label>
            <label for="hasta">Ingreso hasta
                <input id="hasta" name="hasta" type="date" value="<?= $h($filtros['hasta']) ?>">
            </label>
            <div class="filtros-acciones">
                <button type="submit">Aplicar filtros</button>
                <a class="boton boton-secundario" href="<?= $h('../Listar/listar.php?' . http_build_query(
                    ['empresa' => $idEmpresa]
                    + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : [])
                    + ($historial ? ['historial' => '1'] : [])
                    + ['vista' => $vista]
                )) ?>">Limpiar</a>
            </div>
        </form>
        <?php if ($vista === 'anteriores' && $sinSalida > 0): ?>
            <p><?= $sinSalida ?> reserva(s) sin fecha de salida no se pueden clasificar como anteriores.</p>
        <?php endif; ?>
        <?php if ($pagina !== $paginaSolicitada): ?>
            <p role="status">Los resultados cambiaron; se muestra la última página disponible.</p>
        <?php endif; ?>
        <p role="status">
            <?php if ($total === 0): ?>
                <?= $filtrosAplicados ? 'No hay reservas que coincidan con estos filtros.' : 'No hay reservas en esta vista.' ?>
            <?php else: ?>
                Mostrando <?= ($pagina - 1) * 25 + 1 ?>–<?= min($pagina * 25, $total) ?> de <?= $total ?> reservas.
            <?php endif; ?>
        </p>
        <?php if ($reservas !== []): ?>
        <div class="tabla-contenedor">
            <table>
                <thead><tr><th>Huésped</th><th>Alojamiento</th><th>Estado</th><th>Ingreso</th><th>Salida</th><th>Acciones</th></tr></thead>
                <tbody>
                <?php foreach ($reservas as $reserva):
                    $id = (int) $reserva['idEstancia'];
                    $nombre = trim($reserva['nombres'] . ' ' . $reserva['apellidos']) ?: 'Huésped no disponible';
                    $ingreso = $reserva['checkIn'] ?? $reserva['previstoCheckIn'];
                    $salida = $reserva['checkOut'] ?? $reserva['previstoCheckOut'];
                    $salidaPrevista = $reserva['estado'] === 'reservada'
                        ? gestaloFechaSqlReserva($reserva['previstoCheckOut']) : null;
                    $fueraDeFecha = $salidaPrevista !== null && $salidaPrevista < $ahora;
                    $estadoMostrar = $historial ? ucfirst($reserva['estado']) : $reserva['estado'];
                    $acciones = gestaloAccionesListadoReserva($reserva, $ahora);
                    $parametrosAccion = array_merge($parametros, ['idEstancia' => $id]);
                ?>
                    <tr<?= $historial ? ' data-reserva-url="' . $h('../Modificar/modificar.php?' . http_build_query($parametrosAccion)) . '"' : '' ?>>
                        <td><?= $h($nombre) ?></td>
                        <td><?= $h($reserva['nombreAlojamiento']) ?></td>
                        <td><?= $h($estadoMostrar) ?><?= $fueraDeFecha ? ' (Fuera de fecha)' : '' ?></td>
                        <td><?= $h(gestaloMostrarFechaReserva($ingreso, $reserva['zonaHoraria'])) ?></td>
                        <td><?= $h(gestaloMostrarFechaReserva($salida, $reserva['zonaHoraria'])) ?></td>
                        <td class="acciones">
                            <?php if ($historial): ?>
                                <a class="accion-acceso" href="<?= $h('../Modificar/modificar.php?' . http_build_query($parametrosAccion)) ?>" aria-label="<?= $h('Modificar fechas de la reserva de ' . $nombre . ' en ' . $reserva['nombreAlojamiento']) ?>">Modificar</a>
                            <?php endif; ?>
                            <?php if (in_array(true, $acciones, true)): ?>
                                <?php if ((!$historial && ($acciones['modificar'] || $acciones['confirmar'])) || $acciones['cancelar'] || ($historial && ($acciones['anular'] || $acciones['revertir']))): ?>
                                    <div class="acciones-rapidas" aria-label="Accesos principales">
                                        <?php if (!$historial && $acciones['modificar']): ?>
                                            <a class="accion-acceso" href="<?= $h('../Modificar/modificar.php?' . http_build_query($parametrosAccion)) ?>">Modificar</a>
                                        <?php endif; ?>
                                        <?php if (!$historial && $acciones['confirmar']): ?>
                                            <a class="accion-acceso accion-confirmar" href="<?= $h('../Confirmar/confirmar.php?' . http_build_query($parametrosAccion)) ?>">Confirmar</a>
                                        <?php endif; ?>
                                        <?php if ($acciones['cancelar']): ?>
                                            <form method="post" action="<?= $h('../Cancelar/cancelar.php?' . http_build_query($parametros)) ?>">
                                                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                                                <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
                                                <input type="hidden" name="idEstancia" value="<?= $id ?>">
                                                <input type="hidden" name="paso" value="revisar">
                                                <button type="submit" class="accion-acceso">Revisar cancelación</button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if ($historial && $acciones['revertir']): ?>
                                            <a class="accion-acceso" href="<?= $h('../Revertir/revertir.php?' . http_build_query($parametrosAccion)) ?>">Revertir anulación</a>
                                        <?php endif; ?>
                                        <?php if ($historial && $acciones['anular']): ?>
                                            <form data-anular-reserva method="post" action="<?= $h('../Anular/anular.php?' . http_build_query($parametros)) ?>">
                                                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                                                <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
                                                <input type="hidden" name="idEstancia" value="<?= $id ?>">
                                                <button type="submit" class="accion-acceso">Anular</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                <?php if (!$historial): ?>
                                <details>
                                    <summary>Información de acciones</summary>
                                    <div class="acciones-contenido">
                                        <h3>Acciones disponibles</h3>
                                        <?php if ($acciones['confirmar']): ?><p>Confirmar registra las fechas previstas como entrada y salida y cambia el estado a «en curso».</p><?php endif; ?>
                                        <?php if ($acciones['cancelar']): ?><p>Revisar cancelación permite registrar un cargo; no realiza cobros ni devoluciones automáticos.</p><?php endif; ?>
                                        <?php if ($acciones['anular']): ?><p>Anular conserva el registro y deja de contar la reserva como ocupación activa.</p><?php endif; ?>
                                        <?php if ($acciones['revertir']): ?><p>Revertir permite recuperar el estado anterior de la reserva anulada.</p><?php endif; ?>
                                        <?php if (in_array(true, $acciones, true)): ?><p>Según las preferencias de la empresa, algunas acciones pueden ejecutarse sin confirmación adicional.</p><?php endif; ?>
                                        <?php if ($acciones['revertir']): ?>
                                            <p><a class="accion-acceso" href="<?= $h('../Revertir/revertir.php?' . http_build_query($parametrosAccion)) ?>">Revertir anulación</a></p>
                                        <?php endif; ?>
                                        <?php if ($acciones['anular']): ?>
                                            <form method="post" action="<?= $h('../Anular/anular.php?' . http_build_query($parametros)) ?>">
                                                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                                                <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
                                                <input type="hidden" name="idEstancia" value="<?= $id ?>">
                                                <button type="submit">Anular</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </details>
                                <?php endif; ?>
                            <?php elseif (!$historial): ?>
                                <span>No hay acciones disponibles.</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
        <?php if ($paginas > 1): ?>
            <nav class="paginacion" aria-label="Paginación de reservas">
                <?php if ($pagina > 1): ?>
                    <?php $parametrosAnterior = $parametros; $parametrosAnterior['pagina'] = $pagina - 1; ?>
                    <a class="accion-acceso" rel="prev" href="<?= $h('../Listar/listar.php?' . http_build_query($parametrosAnterior)) ?>">Página anterior</a>
                <?php else: ?><span></span><?php endif; ?>
                <span>Página <?= $pagina ?> de <?= $paginas ?></span>
                <?php if ($pagina < $paginas): ?>
                    <?php $parametrosSiguiente = $parametros; $parametrosSiguiente['pagina'] = $pagina + 1; ?>
                    <a class="accion-acceso" rel="next" href="<?= $h('../Listar/listar.php?' . http_build_query($parametrosSiguiente)) ?>">Página siguiente</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones(null, $mensaje); ?>
<?php gestaloNotificarCambioMenu($idEmpresa, $mensaje !== ''); ?>
<?php if ($historial): ?>
<dialog id="dialogo-anular-reserva" aria-label="Confirmar anulación">
    <iframe name="marco-anular-reserva" title="Confirmar anulación" src="about:blank"></iframe>
</dialog>
<script>
    document.querySelectorAll('tr[data-reserva-url]').forEach(fila => {
        fila.addEventListener('click', evento => {
            if (evento.target.closest('a, button, input, select, textarea, details') || window.getSelection().toString()) return;
            window.location.href = fila.dataset.reservaUrl;
        });
    });
</script>
<script>
(() => {
    const dialogoAnular = document.getElementById('dialogo-anular-reserva');
    const marcoAnular = document.querySelector('iframe[name="marco-anular-reserva"]');
    if (dialogoAnular && marcoAnular && typeof dialogoAnular.showModal === 'function') {
        document.querySelectorAll('form[data-anular-reserva]').forEach(formulario => {
            formulario.addEventListener('submit', evento => {
                evento.preventDefault();
                const destino = new URL(formulario.action, window.location.href);
                destino.searchParams.set('modalAnular', '1');
                formulario.action = destino.href;
                formulario.target = marcoAnular.name;
                dialogoAnular.showModal();
                formulario.submit();
            });
        });
        dialogoAnular.addEventListener('cancel', evento => evento.preventDefault());
        dialogoAnular.addEventListener('close', () => { marcoAnular.src = 'about:blank'; });
        window.addEventListener('message', evento => {
            if (evento.origin !== window.location.origin || evento.source !== marcoAnular.contentWindow
                || !evento.data || evento.data.tipo !== 'gestalo-anular-reserva'
                || !['cancelada', 'completada', 'error'].includes(evento.data.resultado)) return;
            dialogoAnular.close();
            if (evento.data.resultado === 'completada') {
                window.location.reload();
            } else if (evento.data.resultado === 'error') {
                const aviso = document.getElementById('error-anular-reserva');
                aviso.textContent = evento.data.mensaje || 'No se pudo anular la reserva. Actualiza el Historial e inténtalo de nuevo.';
                aviso.hidden = false;
            }
        });
    }
})();
</script>
<?php endif; ?>
</body>
</html>
