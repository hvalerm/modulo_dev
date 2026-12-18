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
$parametros = ['empresa' => $idEmpresa] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : []);
$vista = $_GET['vista'] ?? 'todas';
$estancias = [];
$actuales = [];
$anteriores = [];
$sinSalida = 0;
$erroresVista = ['actuales' => '', 'anteriores' => ''];
$error = '';
$ahora = new DateTimeImmutable('now', new DateTimeZone('UTC'));
if (!is_string($vista) || !in_array($vista, ['todas', 'actuales', 'anteriores'], true)) {
    http_response_code(400);
    $error = 'La vista de estancias solicitada no es válida.';
    $vista = 'todas';
} else {
    try {
        $estancias = gestaloListarEstancias(getGestaloPDO(), $idEmpresa);
        foreach ($estancias as &$estancia) {
            $ingreso = $estancia['checkIn'] ?? $estancia['previstoCheckIn'];
            try {
                $estancia['diaIngreso'] = gestaloFechaEstanciaLocal($ingreso, $estancia['zonaHoraria'], 'Y-m-d') ?? '';
            } catch (DomainException $e) {
                error_log('GESTALO: no se pudo filtrar la fecha de ingreso: ' . $e->getMessage());
                $estancia['diaIngreso'] = '';
            }
        }
        unset($estancia);
        try {
            $actuales = array_fill_keys(array_column(gestaloEstanciasActuales($estancias, $ahora), 'idEstancia'), true);
        } catch (DomainException $e) {
            error_log('GESTALO: no se pudieron clasificar las estancias actuales: ' . $e->getMessage());
            $erroresVista['actuales'] = 'No se pudieron cargar las estancias actuales. Contacta al administrador.';
        }
        try {
            $historial = gestaloEstanciasAnteriores($estancias, $ahora);
            foreach ($historial['estancias'] as $estancia) {
                gestaloFechaEstanciaLocal($estancia['checkIn'] ?? $estancia['previstoCheckIn'], $estancia['zonaHoraria']);
                gestaloFechaEstanciaLocal($estancia['checkOut'] ?? $estancia['previstoCheckOut'], $estancia['zonaHoraria']);
            }
            $anteriores = array_fill_keys(array_column($historial['estancias'], 'idEstancia'), true);
            $sinSalida = $historial['sinSalida'];
        } catch (DomainException $e) {
            error_log('GESTALO: no se pudieron clasificar las estancias anteriores: ' . $e->getMessage());
            $erroresVista['anteriores'] = 'No se pudieron cargar las estancias anteriores. Contacta al administrador.';
        }
    } catch (PDOException | RuntimeException $e) {
        error_log('GESTALO: no se pudieron listar las estancias: ' . $e->getMessage());
        http_response_code(503);
        $error = 'No se pudieron cargar las estancias. Inténtalo más tarde.';
    }
}
if ($error === '' && ($erroresVista[$vista] ?? '') !== '') {
    http_response_code(503);
}
session_write_close();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mis estancias | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1100px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        .empresa { padding: 16px 18px; border-left: 5px solid #236d8e; background: #e8f3fa; }
        .empresa strong { display: block; margin-top: 2px; font-size: 1.2em; }
        .pestanas { display: flex; flex-wrap: wrap; gap: 8px; margin: 20px 0; border-bottom: 1px solid #aebdc6; }
        .pestanas a { padding: 10px 14px; color: #17668a; text-decoration: none; border-bottom: 3px solid transparent; }
        .pestanas a[aria-current="page"] { border-color: #236d8e; color: #1b2a35; font-weight: 700; }
        .filtros { display: flex; gap: 12px; flex-wrap: wrap; margin: 18px 0; }
        label { display: block; font-weight: 600; }
        .filtros input, .filtros select { display: block; padding: 9px; margin-top: 6px; border: 1px dotted #aebdc6; font: inherit; }
        .tabla-contenedor { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px; border-bottom: 1px solid #d8e0e5; text-align: left; overflow-wrap: anywhere; }
        th { background: #f3f6f8; }
        .abrir { border: 0; padding: 0; background: none; color: #17668a; text-decoration: underline; font: inherit; cursor: pointer; text-align: left; }
        tbody tr { cursor: pointer; }
        .error { color: #8c241d; }
        dialog { max-width: 600px; width: calc(100% - 32px); padding: 24px; border: 0; border-radius: 12px; }
        dialog::backdrop { background: rgba(0,0,0,.6); }
        dialog .acciones { display: flex; gap: 10px; flex-wrap: wrap; }
        dialog a, dialog button { display: inline-block; padding: 10px; border: 0; border-radius: 6px; background: #236d8e; color: #fff; font: inherit; text-decoration: none; cursor: pointer; }
        @media (max-width: 650px) { body { padding: 12px; } main { padding: 20px; } }
    </style>
</head>
<body>
<main>
    <p>Configuración › Mis estancias</p>
    <h1>Mis estancias</h1>
    <p class="empresa">Empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong></p>
    <p>Consulta todas las reservas y estancias, las que están en curso ahora o las cuya fecha de salida ya pasó.</p>
    <nav class="pestanas" aria-label="Vistas de estancias">
        <?php foreach (['todas' => 'Todas', 'actuales' => 'Actuales', 'anteriores' => 'Anteriores'] as $clave => $etiqueta): ?>
            <a data-vista="<?= $h($clave) ?>" href="<?= $h('../Listar/listar.php?' . http_build_query($parametros + ['vista' => $clave])) ?>"<?= $vista === $clave ? ' aria-current="page"' : '' ?>><?= $h($etiqueta) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if ($error !== ''): ?>
        <p class="error" role="alert"><?= $h($error) ?></p>
    <?php else: ?>
        <?php foreach ($erroresVista as $clave => $mensaje): ?>
            <p id="error-<?= $h($clave) ?>" class="error" role="alert"<?= $vista !== $clave || $mensaje === '' ? ' hidden' : '' ?>><?= $h($mensaje) ?></p>
        <?php endforeach; ?>
        <p id="aviso-anteriores"<?= $vista !== 'anteriores' || $sinSalida === 0 || $erroresVista['anteriores'] !== '' ? ' hidden' : '' ?>><?= $sinSalida ?> estancia(s) sin fecha de salida no se pueden clasificar.</p>
        <div id="listado"<?= ($erroresVista[$vista] ?? '') !== '' ? ' hidden' : '' ?>>
        <p>Selecciona una estancia para ver sus acciones. Las fechas corresponden a la zona del inmueble; se muestran las reales cuando existen y, de lo contrario, las previstas.</p>
        <div class="filtros">
            <label>Buscar huésped o alojamiento<input id="buscar" type="search" autocomplete="off"></label>
            <label>Estado<select id="estado"><option value="">Todos</option>
                <?php foreach (['reservada', 'en curso', 'finalizada', 'cancelada', 'anulada'] as $estado): ?>
                    <option value="<?= $h($estado) ?>"><?= $h($estado) ?></option>
                <?php endforeach; ?>
            </select></label>
            <label>Ingreso desde<input id="desde" type="date"></label>
            <label>Ingreso hasta<input id="hasta" type="date"></label>
        </div>
        <?php $totalVista = $vista === 'actuales' ? count($actuales) : ($vista === 'anteriores' ? count($anteriores) : count($estancias)); ?>
        <p id="resultados" role="status"><?= $totalVista ?> estancias.</p>
        <p id="sin-estancias"<?= $totalVista > 0 ? ' hidden' : '' ?>>No hay estancias en esta vista.</p>
        <div class="tabla-contenedor">
            <table>
                <thead><tr><th>Huésped</th><th>Alojamiento</th><th>Estado</th><th>Ingreso</th><th>Salida</th></tr></thead>
                <tbody>
                <?php foreach ($estancias as $estancia):
                    $id = (int) $estancia['idEstancia'];
                    $nombre = trim($estancia['nombres'] . ' ' . $estancia['apellidos']) ?: 'Huésped no disponible';
                    $ingreso = $estancia['checkIn'] ?? $estancia['previstoCheckIn'];
                    $salida = $estancia['checkOut'] ?? $estancia['previstoCheckOut'];
                    $entradaConfirmada = gestaloFechaSqlEstancia($estancia['checkIn']);
                    $salidaFecha = gestaloFechaSqlEstancia($salida);
                    $busqueda = $nombre . ' ' . $estancia['nombreAlojamiento'] . ' ' . ($estancia['nombreInmueble'] ?? '');
                ?>
                    <tr data-busqueda="<?= $h($busqueda) ?>" data-estado="<?= $h($estancia['estado']) ?>" data-ingreso="<?= $h($estancia['diaIngreso']) ?>"
                        data-entrada-utc="<?= $entradaConfirmada === null ? '' : $entradaConfirmada->getTimestamp() ?>"
                        data-salida-utc="<?= $salidaFecha === null ? '' : $salidaFecha->getTimestamp() ?>"<?= ($vista === 'actuales' && !isset($actuales[$id])) || ($vista === 'anteriores' && !isset($anteriores[$id])) ? ' hidden' : '' ?>>
                        <td><button class="abrir" type="button" data-dialogo="estancia-<?= $id ?>"><?= $h($nombre) ?></button></td>
                        <td><?= $h($estancia['nombreAlojamiento']) ?></td>
                        <td><?= $h($estancia['estado']) ?></td>
                        <td><?= $h(gestaloMostrarFechaEstancia($ingreso, $estancia['zonaHoraria'])) ?></td>
                        <td><?= $h(gestaloMostrarFechaEstancia($salida, $estancia['zonaHoraria'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        </div>
        <?php foreach ($estancias as $estancia):
            $id = (int) $estancia['idEstancia'];
            $nombre = trim($estancia['nombres'] . ' ' . $estancia['apellidos']) ?: 'Huésped no disponible';
            $acciones = gestaloAccionesListadoEstancia($estancia, $ahora);
        ?>
            <dialog id="estancia-<?= $id ?>" aria-labelledby="titulo-<?= $id ?>">
                <h2 id="titulo-<?= $id ?>"><?= $h($nombre) ?> · <?= $h($estancia['nombreAlojamiento']) ?></h2>
                <p>Estado: <?= $h($estancia['estado']) ?>.</p>
                <?php if ($acciones['confirmar']): ?><p>Confirmar registra las fechas previstas como entrada y salida y cambia el estado a «en curso».</p><?php endif; ?>
                <?php if ($acciones['cancelar']): ?><p>Cancelar permite registrar un cargo; no realiza cobros ni devoluciones automáticos.</p><?php endif; ?>
                <?php if ($acciones['anular']): ?><p>Anular conserva el registro y deja de contar la estancia como ocupación activa.</p><?php endif; ?>
                <?php if (in_array(true, $acciones, true)): ?><p>Según las preferencias de la empresa, algunas acciones pueden ejecutarse sin una confirmación adicional.</p><?php endif; ?>
                <?php if (!in_array(true, $acciones, true)): ?><p>No hay acciones disponibles para esta estancia.</p><?php endif; ?>
                <div class="acciones">
                    <?php if ($acciones['modificar']): ?>
                        <a href="<?= $h('../Modificar/modificar.php?' . http_build_query($parametros + ['idEstancia' => $id])) ?>">Modificar</a>
                    <?php endif; ?>
                    <?php if ($acciones['confirmar']): ?>
                        <a href="<?= $h('../Confirmar/confirmar.php?' . http_build_query($parametros + ['idEstancia' => $id])) ?>">Confirmar</a>
                    <?php endif; ?>
                    <?php if ($acciones['anular']): ?>
                        <form method="post" action="<?= $h('../Anular/anular.php?' . http_build_query($parametros)) ?>">
                            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                            <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
                            <input type="hidden" name="idEstancia" value="<?= $id ?>">
                            <button type="submit">Anular</button>
                        </form>
                    <?php endif; ?>
                    <?php if ($acciones['cancelar']): ?>
                        <form method="post" action="<?= $h('../Cancelar/cancelar.php?' . http_build_query($parametros)) ?>">
                            <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                            <input type="hidden" name="empresa" value="<?= $idEmpresa ?>">
                            <input type="hidden" name="idEstancia" value="<?= $id ?>">
                            <input type="hidden" name="paso" value="revisar">
                            <button type="submit">Cancelar reserva</button>
                        </form>
                    <?php endif; ?>
                    <form method="dialog"><button type="submit">Cerrar</button></form>
                </div>
            </dialog>
        <?php endforeach; ?>
        <noscript><p>Activa JavaScript para filtrar y abrir las acciones de cada estancia.</p></noscript>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones(null); ?>
<script>
    const filas = Array.from(document.querySelectorAll('tbody tr'));
    const buscar = document.getElementById('buscar');
    const estado = document.getElementById('estado');
    const desde = document.getElementById('desde');
    const hasta = document.getElementById('hasta');
    const resultados = document.getElementById('resultados');
    const listado = document.getElementById('listado');
    const sinEstancias = document.getElementById('sin-estancias');
    const avisoAnteriores = document.getElementById('aviso-anteriores');
    const pestanas = Array.from(document.querySelectorAll('.pestanas [data-vista]'));
    let vista = document.querySelector('.pestanas [aria-current="page"]').dataset.vista;
    const diferenciaReloj = <?= $ahora->getTimestamp() ?> * 1000 - Date.now();
    const normalizar = valor => valor.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
    function filtrar() {
        let visibles = 0;
        let total = 0;
        const ahora = Date.now() + diferenciaReloj;
        for (const fila of filas) {
            const entrada = fila.dataset.entradaUtc;
            const salida = fila.dataset.salidaUtc;
            const pertenece = vista === 'todas'
                || (vista === 'actuales' && fila.dataset.estado === 'en curso' && entrada !== '' && salida !== ''
                    && Number(entrada) * 1000 <= ahora && ahora < Number(salida) * 1000)
                || (vista === 'anteriores' && salida !== '' && Number(salida) * 1000 < ahora);
            const fecha = fila.dataset.ingreso;
            if (pertenece) total++;
            fila.hidden = !pertenece || !normalizar(fila.dataset.busqueda).includes(normalizar(buscar.value.trim()))
                || (estado.value !== '' && fila.dataset.estado !== estado.value)
                || (desde.value !== '' && (!fecha || fecha < desde.value))
                || (hasta.value !== '' && (!fecha || fecha > hasta.value));
            if (!fila.hidden) visibles++;
        }
        resultados.textContent = visibles + ' de ' + total + ' estancias.';
        sinEstancias.hidden = total !== 0;
    }
    if (buscar) {
        function cambiarVista(nuevaVista) {
            vista = nuevaVista;
            pestanas.forEach(pestana => {
                if (pestana.dataset.vista === vista) pestana.setAttribute('aria-current', 'page');
                else pestana.removeAttribute('aria-current');
            });
            let hayError = false;
            for (const nombre of ['actuales', 'anteriores']) {
                const aviso = document.getElementById('error-' + nombre);
                aviso.hidden = nombre !== vista || aviso.textContent.trim() === '';
                if (!aviso.hidden) hayError = true;
            }
            listado.hidden = hayError;
            avisoAnteriores.hidden = vista !== 'anteriores' || hayError || <?= $sinSalida ?> === 0;
            filtrar();
        }
        pestanas.forEach(pestana => pestana.addEventListener('click', evento => {
            if (evento.button !== 0 || evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.altKey) return;
            evento.preventDefault();
            history.pushState(null, '', pestana.href);
            cambiarVista(pestana.dataset.vista);
        }));
        window.addEventListener('popstate', () => {
            const url = new URL(window.location.href);
            const solicitada = url.pathname.endsWith('/Anteriores/anteriores.php')
                ? 'anteriores' : (url.searchParams.get('vista') || 'todas');
            const pestana = pestanas.find(elemento => elemento.dataset.vista === solicitada);
            if (pestana) cambiarVista(solicitada);
            else window.location.reload();
        });
        [buscar, estado, desde, hasta].forEach(campo => campo.addEventListener('input', filtrar));
        window.addEventListener('focus', filtrar);
        window.setInterval(filtrar, 60000);
        document.querySelectorAll('[data-dialogo]').forEach(boton => boton.addEventListener('click', () => {
            document.getElementById(boton.dataset.dialogo).showModal();
        }));
        filas.forEach(fila => fila.addEventListener('click', evento => {
            if (!evento.target.closest('button')) fila.querySelector('[data-dialogo]').click();
        }));
    }
</script>
</body>
</html>
