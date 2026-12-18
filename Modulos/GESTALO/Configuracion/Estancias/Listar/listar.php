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
$estancias = [];
$error = '';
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
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudieron listar las estancias: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudieron cargar las estancias. Inténtalo más tarde.';
}
$ahora = new DateTimeImmutable('now', new DateTimeZone('UTC'));
session_write_close();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Listar estancias | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 1100px; margin: auto; padding: 28px; background: #fff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        .empresa { padding: 16px 18px; border-left: 5px solid #236d8e; background: #e8f3fa; }
        .empresa strong { display: block; margin-top: 2px; font-size: 1.2em; }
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
    <p>Configuración › Mis estancias › Listar</p>
    <h1>Estancias registradas</h1>
    <p class="empresa">Empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong></p>
    <?php if ($error !== ''): ?>
        <p class="error" role="alert"><?= $h($error) ?></p>
    <?php elseif (!$estancias): ?>
        <p>No hay estancias registradas.</p>
    <?php else: ?>
        <p>Selecciona una estancia para ver las acciones disponibles. Las fechas corresponden a la zona del inmueble.</p>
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
        <p id="resultados" role="status"><?= count($estancias) ?> estancias.</p>
        <div class="tabla-contenedor">
            <table>
                <thead><tr><th>Huésped</th><th>Alojamiento</th><th>Estado</th><th>Ingreso</th><th>Salida</th></tr></thead>
                <tbody>
                <?php foreach ($estancias as $estancia):
                    $id = (int) $estancia['idEstancia'];
                    $nombre = trim($estancia['nombres'] . ' ' . $estancia['apellidos']) ?: 'Huésped no disponible';
                    $ingreso = $estancia['checkIn'] ?? $estancia['previstoCheckIn'];
                    $salida = $estancia['checkOut'] ?? $estancia['previstoCheckOut'];
                    $busqueda = $nombre . ' ' . $estancia['nombreAlojamiento'] . ' ' . ($estancia['nombreInmueble'] ?? '');
                ?>
                    <tr data-busqueda="<?= $h($busqueda) ?>" data-estado="<?= $h($estancia['estado']) ?>" data-ingreso="<?= $h($estancia['diaIngreso']) ?>">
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
        <?php foreach ($estancias as $estancia):
            $id = (int) $estancia['idEstancia'];
            $nombre = trim($estancia['nombres'] . ' ' . $estancia['apellidos']) ?: 'Huésped no disponible';
            $acciones = gestaloAccionesListadoEstancia($estancia, $ahora);
        ?>
            <dialog id="estancia-<?= $id ?>" aria-labelledby="titulo-<?= $id ?>">
                <h2 id="titulo-<?= $id ?>"><?= $h($nombre) ?> · <?= $h($estancia['nombreAlojamiento']) ?></h2>
                <p>Estado: <?= $h($estancia['estado']) ?>.</p>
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
    const normalizar = valor => valor.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
    function filtrar() {
        let visibles = 0;
        for (const fila of filas) {
            const fecha = fila.dataset.ingreso;
            fila.hidden = !normalizar(fila.dataset.busqueda).includes(normalizar(buscar.value.trim()))
                || (estado.value !== '' && fila.dataset.estado !== estado.value)
                || (desde.value !== '' && (!fecha || fecha < desde.value))
                || (hasta.value !== '' && (!fecha || fecha > hasta.value));
            if (!fila.hidden) visibles++;
        }
        resultados.textContent = visibles + ' de ' + filas.length + ' estancias.';
    }
    if (buscar) {
        [buscar, estado, desde, hasta].forEach(campo => campo.addEventListener('input', filtrar));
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
