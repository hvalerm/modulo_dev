<?php
require_once __DIR__ . '/../../../../Nucleo/util/db.php';
require_once __DIR__ . '/../../../../Nucleo/util/consultas.php';
require_once __DIR__ . '/../../../util/interacciones.php';
require_once __DIR__ . '/../../../util/tarifa.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
$idEmpresa = (int) $empresa['id_empresa'];
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($metodo !== 'GET' && $metodo !== 'POST') {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Método no permitido.');
}

$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
if (!is_string($_SESSION['csrf'] ?? null)) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf'];
$confirmacion = gestaloLeerDecision('inmueble_crear', $idEmpresa, $csrf);
$gastosFijosFormulario = is_array($_POST['gastosFijos'] ?? null) ? $_POST['gastosFijos'] : [];
$gastosPersonalizadosFormulario = is_array($_POST['gastosPersonalizados'] ?? null) ? $_POST['gastosPersonalizados'] : [];
$nombre = is_string($_POST['nombreInmueble'] ?? null) ? $_POST['nombreInmueble'] : '';
$direccion = is_string($_POST['direccionInmueble'] ?? null) ? $_POST['direccionInmueble'] : '';
$zonaHoraria = is_string($_POST['zonaHoraria'] ?? null) ? $_POST['zonaHoraria'] : 'America/Lima';
$horaEntrada = is_string($_POST['horaEntrada'] ?? null) ? $_POST['horaEntrada'] : '';
$horaSalida = is_string($_POST['horaSalida'] ?? null) ? $_POST['horaSalida'] : '';
$habilitado = $metodo !== 'POST' || ($_POST['habilitado'] ?? null) === '1';
$habilitadoValido = !array_key_exists('habilitado', $_POST) || $_POST['habilitado'] === '1';
$esAlojamiento = ($_POST['esAlojamiento'] ?? null) === '1';
$descripcionAlojamiento = is_string($_POST['descripcionAlojamiento'] ?? null) ? $_POST['descripcionAlojamiento'] : '';
$tipoMonedaAlojamiento = is_string($_POST['tipoMonedaAlojamiento'] ?? null) ? $_POST['tipoMonedaAlojamiento'] : '';
$precioAlojamiento = is_string($_POST['precioAlojamiento'] ?? null) ? $_POST['precioAlojamiento'] : '';
$disponibleAlojamiento = !$esAlojamiento || ($_POST['disponibleAlojamiento'] ?? null) === '1';
$habilitadoAlojamiento = !$esAlojamiento || ($_POST['habilitadoAlojamiento'] ?? null) === '1';
foreach (['esAlojamiento', 'disponibleAlojamiento', 'habilitadoAlojamiento'] as $campo) {
    $habilitadoValido = $habilitadoValido && (!array_key_exists($campo, $_POST) || $_POST[$campo] === '1');
}
$error = $confirmacion['error'];
$monedaPreferida = null;
try {
    $monedaPreferida = gestaloMonedaPreferida(getGestaloPDO(), $idEmpresa);
    if ($metodo === 'GET') {
        $tipoMonedaAlojamiento = $monedaPreferida ?? '';
    }
} catch (PDOException | RuntimeException $e) {
    error_log('GESTALO: no se pudo cargar la moneda preferida: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudo cargar la moneda preferida. Inténtalo más tarde.';
}
$creacionRealizada = false;
$filtros = [];
$filtrosValidos = true;
$errorFiltro = '';
foreach ([
    'filtroNombre' => 100,
    'filtroDireccion' => 255,
    'filtroZonaHoraria' => 64,
] as $campo => $limite) {
    $valor = $_GET[$campo] ?? '';
    if (!is_string($valor)) {
        http_response_code(400);
        $filtrosValidos = false;
        $errorFiltro = 'Los filtros de inmuebles no son válidos.';
        $valor = '';
    } elseif (mb_strlen(trim($valor), 'UTF-8') > $limite) {
        http_response_code(400);
        $filtrosValidos = false;
        $errorFiltro = 'Uno de los filtros de inmuebles supera el límite permitido.';
        $valor = '';
    }
    $filtros[$campo] = trim($valor);
}

if ($metodo === 'POST' && !$confirmacion['cancelada'] && $error === '') {
    $token = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
    if (!hash_equals($csrf, $token)) {
        http_response_code(403);
        $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
    } elseif (!$habilitadoValido) {
        http_response_code(400);
        $error = 'Las opciones del inmueble o del alojamiento no son válidas.';
    } else {
        try {
            if (gestaloConfirmarProcesamiento($confirmacion, getGestaloPDO(), 'inmueble_crear', $idEmpresa, $empresa['nombre_empresa'])) {
                $gastos = gestaloGastosFijosDesdeFormulario(
                    $_POST['gastosFijos'] ?? [], $_POST['gastosPersonalizados'] ?? []
                );
                $idInmueble = gestaloCrearInmueble(
                    getGestaloPDO(),
                    $idEmpresa,
                    $nombre,
                    $direccion,
                    $zonaHoraria,
                    $horaEntrada,
                    $horaSalida,
                    $habilitado,
                    $esAlojamiento ? [
                        'descripcion' => $descripcionAlojamiento,
                        'tipoMoneda' => $tipoMonedaAlojamiento, 'precio' => $precioAlojamiento,
                        'disponible' => $disponibleAlojamiento, 'habilitado' => $habilitadoAlojamiento,
                    ] : null,
                    (int) ($_SESSION['usuario_id'] ?? 0),
                    $gastos
                );
                $creacionRealizada = true;
                $_SESSION['gestalo_inmueble_creado_id'] = $idInmueble;
                $_SESSION['gestalo_inmueble_recien_creado'][$idEmpresa] = $idInmueble;
                $parametros = ['empresa' => $idEmpresa, 'idInmueble' => $idInmueble];
                if (($_GET['embed'] ?? null) === '1') {
                    $parametros['embed'] = '1';
                }
                header('Location: detalle.php?' . http_build_query($parametros), true, 303);
                exit;
            }
        } catch (InvalidArgumentException | DomainException $e) {
            http_response_code(422);
            $error = $e->getMessage();
        } catch (PDOException | RuntimeException $e) {
            error_log('GESTALO: no se pudo crear el inmueble: ' . $e->getMessage());
            http_response_code(503);
            $error = $creacionRealizada
                ? 'El inmueble se creó, pero no se pudieron cargar sus datos. Actualiza la página.'
                : 'No se pudo crear el inmueble. Inténtalo más tarde o contacta al administrador.';
        }
    }
}

$zonasHorarias = DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC);
$inmuebles = [];
$errorTabla = $errorFiltro;
if ($filtrosValidos) {
    try {
        $inmuebles = gestaloListarInmuebles(
            getGestaloPDO(),
            $idEmpresa,
            $filtros['filtroNombre'],
            $filtros['filtroDireccion'],
            $filtros['filtroZonaHoraria']
        );
    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        $errorTabla = $e->getMessage();
    } catch (PDOException | RuntimeException $e) {
        error_log('GESTALO: no se pudo cargar la tabla de inmuebles: ' . $e->getMessage());
        http_response_code(503);
        $errorTabla = 'No se pudieron cargar los inmuebles. Inténtalo más tarde.';
    }
}
if ($error !== '' || $errorTabla !== '') {
    $confirmacion['pendiente'] = null;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Crear inmueble | GESTALO</title>
    <link rel="icon" type="image/png" href="../../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; background: #f2f5f7; color: #1b2a35; font: 16px 'Segoe UI', Roboto, Arial, sans-serif; }
        main { max-width: 720px; margin: 0 auto; padding: 28px; background: #fff; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        h1 { margin: 0 0 8px; }
        p { color: #526977; }
        .contexto-empresa { margin: 18px 0; padding: 16px 18px; border-left: 5px solid #236d8e; border-radius: 8px; background: #e8f3fa; color: #123f57; font-size: 1.05rem; font-weight: 600; line-height: 1.5; overflow-wrap: anywhere; }
        .contexto-empresa strong { font-size: 1.2em; font-weight: 800; }
        label { display: block; margin-top: 18px; font-weight: 600; }
        input, select, textarea { display: block; width: 100%; min-width: 0; margin-top: 7px; padding: 11px 12px; border: 1px solid #aebdc6; border-radius: 7px; font: inherit; }
        textarea { resize: vertical; }
        #camposAlojamiento { display: none; min-width: 0; margin-top: 24px; padding: 18px; border: 1px solid #aebdc6; border-radius: 7px; }
        form:has(#esAlojamiento:checked) #camposAlojamiento { display: block; }
        legend { font-weight: 600; }
        input[type=checkbox] { width: auto; margin: 0; }
        .check { display: flex; align-items: center; gap: 9px; }
        .gastos-fijos { margin: 24px 0; padding: 18px; border: 1px solid #aebdc6; border-radius: 7px; }
        .gasto-fila { display: grid; grid-template-columns: minmax(160px, 1fr) minmax(130px, 1fr) minmax(150px, 1fr) minmax(90px, .7fr); gap: 12px; align-items: end; }
        .gasto-fila label { margin-top: 12px; }
        .gasto-campos { display: contents; }
        .gasto-campos[hidden] { display: none; }
        .gasto-personalizado { margin-top: 16px; padding-top: 8px; border-top: 1px solid #dce4e8; }
        .gasto-personalizado button { margin-top: 10px; background: #8c241d; }
        button { margin-top: 24px; padding: 11px 18px; border: 0; border-radius: 7px; background: #236d8e; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        button:hover { background: #1a5874; }
        .aviso { margin-top: 18px; padding: 12px; border-radius: 7px; }
        .error { background: #fff0ef; color: #8c241d; }
        .separador { margin: 32px 0; border: 0; border-top: 2px solid #aebdc6; }
        section { margin-top: 32px; }
        .filtros { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; align-items: end; }
        .filtros label { margin-top: 4px; }
        .filtros button { margin-top: 4px; }
        .tabla-contenedor { margin-top: 18px; overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; text-align: left; }
        th, td { padding: 11px 12px; border-bottom: 1px solid #dce4e8; vertical-align: top; }
        th { background: #f5f8fa; }
        @media (max-width: 720px) { .gasto-fila { grid-template-columns: 1fr; gap: 0; } }
        @media (max-width: 560px) { body { padding: 12px; } main { padding: 20px; } }
    </style>
    <link rel="stylesheet" href="../../../../Nucleo/tablas.css">
    <script src="../../../../Nucleo/tablas.js" defer></script>
</head>
<body>
<main<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p>GESTALO › Configuración › Inmuebles</p>
    <h1>Crear inmueble</h1>
    <p class="contexto-empresa">Creando inmueble a empresa <strong><?= $h($empresa['nombre_empresa']) ?></strong>.</p>
    <?php if ($error !== ''): ?>
        <p class="aviso error" role="alert"><?= $h($error) ?></p>
    <?php endif; ?>
    <form method="post">
        <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
        <label for="nombreInmueble">Nombre del inmueble</label>
        <input id="nombreInmueble" name="nombreInmueble" type="text" maxlength="100" required
               autocomplete="organization" value="<?= $h($nombre) ?>">
        <label for="direccionInmueble">Dirección del inmueble</label>
        <input id="direccionInmueble" name="direccionInmueble" type="text" maxlength="255" required
               autocomplete="street-address" value="<?= $h($direccion) ?>">
        <?php
        $campoGasto = static function (string $prefijo, array $valores, bool $personalizado, bool $nuevo = false) use ($h, $metodo, $monedaPreferida): void {
            $valor = static fn(string $campo): string => is_string($valores[$campo] ?? null)
                ? $valores[$campo]
                : ($campo === 'moneda' && ($metodo === 'GET' || $nuevo) ? ($monedaPreferida ?? '') : '');
            if ($personalizado):
                ?>
                <label>Nombre del gasto
                    <input name="<?= $h($prefijo) ?>[nombre]" maxlength="100" required value="<?= $h($valor('nombre')) ?>">
                </label>
            <?php endif; ?>
            <label>Monto mensual
                <input name="<?= $h($prefijo) ?>[importe]" type="number" min="0" max="99999999999.99" step="0.01"
                       inputmode="decimal" <?= $personalizado ? 'required' : '' ?> value="<?= $h($valor('importe')) ?>">
            </label>
            <label>Moneda
                <select name="<?= $h($prefijo) ?>[moneda]" <?= $personalizado ? 'required' : '' ?>>
                    <option value="">Selecciona una moneda</option>
                    <?php foreach (gestaloMonedas() as $codigo => $moneda): ?>
                        <option value="<?= $h($codigo) ?>" <?= $codigo === $valor('moneda') ? 'selected' : '' ?>><?= $h($codigo . ' - ' . $moneda['simbolo'] . ' - ' . $moneda['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Día de pago
                <input name="<?= $h($prefijo) ?>[diaCobro]" type="number" min="1" max="31" step="1"
                       <?= $personalizado ? 'required' : '' ?> value="<?= $h($valor('diaCobro')) ?>">
            </label>
            <?php
        };
        ?>
        <fieldset class="gastos-fijos">
            <legend>Gastos fijos mensuales</legend>
            <p>Selecciona los gastos que corresponden al inmueble. El día de pago es informativo.</p>
            <?php foreach (['alquiler' => 'Es alquilado', 'mantenimiento' => 'Mantenimiento', 'administracion' => 'Administración'] as $tipo => $etiqueta):
                $gasto = is_array($gastosFijosFormulario[$tipo] ?? null) ? $gastosFijosFormulario[$tipo] : [];
                ?>
                <div class="gasto-fila gasto-fijo">
                    <label class="check"><input type="checkbox" name="gastosFijos[<?= $h($tipo) ?>][activo]" value="1"
                        <?= ($gasto['activo'] ?? null) === '1' ? 'checked' : '' ?>> <?= $h($etiqueta) ?></label>
                    <div class="gasto-campos"><?php $campoGasto('gastosFijos[' . $tipo . ']', $gasto, false); ?></div>
                </div>
            <?php endforeach; ?>
            <div id="gastos-personalizados">
                <?php foreach ($gastosPersonalizadosFormulario as $indice => $gasto):
                    if (!is_array($gasto) || !is_numeric($indice)) { continue; } ?>
                    <div class="gasto-personalizado">
                        <div class="gasto-fila"><?php $campoGasto('gastosPersonalizados[' . $indice . ']', $gasto, true); ?></div>
                        <button type="button" class="quitar-gasto">Quitar gasto</button>
                    </div>
                <?php endforeach; ?>
            </div>
            <button type="button" id="agregar-gasto">+ Agregar otro gasto fijo</button>
            <noscript><p>Activa JavaScript para agregar gastos personalizados.</p></noscript>
            <template id="plantilla-gasto">
                <div class="gasto-personalizado">
                    <div class="gasto-fila"><?php $campoGasto('gastosPersonalizados[__INDEX__]', [], true, true); ?></div>
                    <button type="button" class="quitar-gasto">Quitar gasto</button>
                </div>
            </template>
        </fieldset>
        <input type="hidden" name="gastosCompletos" value="1">
        <label for="zonaHoraria">Zona horaria</label>
        <input id="zonaHoraria" name="zonaHoraria" type="text" list="zonasHorarias" maxlength="64" required
               placeholder="Ej.: America/Guayaquil" value="<?= $h($zonaHoraria) ?>">
        <label for="horaEntrada">Hora de entrada</label>
        <input id="horaEntrada" name="horaEntrada" type="time" required value="<?= $h(substr($horaEntrada, 0, 5)) ?>">
        <label for="horaSalida">Hora de salida</label>
        <input id="horaSalida" name="horaSalida" type="time" required value="<?= $h(substr($horaSalida, 0, 5)) ?>">
        <p>Los horarios corresponden a la zona horaria del inmueble.</p>
        <label class="check" for="habilitado">
            <input id="habilitado" name="habilitado" type="checkbox" value="1" <?= $habilitado ? 'checked' : '' ?>>
            Habilitado
        </label>
        <label class="check" for="esAlojamiento">
            <input id="esAlojamiento" name="esAlojamiento" type="checkbox" value="1"
                   aria-controls="camposAlojamiento" <?= $esAlojamiento ? 'checked' : '' ?>>
            Es también un alojamiento
        </label>
        <fieldset id="camposAlojamiento">
            <legend>Alojamiento del inmueble completo</legend>
            <p>El inmueble completo se alquila como una sola unidad. Su alojamiento tendrá el mismo nombre.</p>
            <label for="descripcionAlojamiento">Descripción del alojamiento</label>
            <textarea id="descripcionAlojamiento" name="descripcionAlojamiento" maxlength="2500" rows="4"><?= $h($descripcionAlojamiento) ?></textarea>
            <?php gestaloCamposTarifa($tipoMonedaAlojamiento, $precioAlojamiento, 'Alojamiento', false, false); ?>
            <label class="check" for="disponibleAlojamiento">
                <input id="disponibleAlojamiento" name="disponibleAlojamiento" type="checkbox" value="1" <?= $disponibleAlojamiento ? 'checked' : '' ?>>
                Disponible
            </label>
            <label class="check" for="habilitadoAlojamiento">
                <input id="habilitadoAlojamiento" name="habilitadoAlojamiento" type="checkbox" value="1" <?= $habilitadoAlojamiento ? 'checked' : '' ?>>
                Habilitado del alojamiento
            </label>
        </fieldset>
        <datalist id="zonasHorarias">
            <?php foreach ($zonasHorarias as $zona): ?>
                <option value="<?= $h($zona) ?>"></option>
            <?php endforeach; ?>
        </datalist>
        <button type="submit">Crear inmueble</button>
    </form>
    <hr class="separador">
    <section aria-labelledby="tituloInmuebles">
        <h2 id="tituloInmuebles">Inmuebles registrados de <?= $h($empresa['nombre_empresa']) ?></h2>
        <p>Filtra los registros y selecciona Actualizar inmuebles para recargar la tabla.</p>
        <?php if ($errorTabla !== ''): ?>
            <p class="aviso error" role="alert"><?= $h($errorTabla) ?></p>
        <?php else: ?>
            <form method="get" class="filtros">
                <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                <?php if (($_GET['embed'] ?? null) === '1'): ?>
                    <input type="hidden" name="embed" value="1">
                <?php endif; ?>
                <label for="filtroNombre">Nombre
                    <input id="filtroNombre" name="filtroNombre" type="search" maxlength="100"
                           value="<?= $h($filtros['filtroNombre']) ?>">
                </label>
                <label for="filtroDireccion">Dirección
                    <input id="filtroDireccion" name="filtroDireccion" type="search" maxlength="255"
                           value="<?= $h($filtros['filtroDireccion']) ?>">
                </label>
                <label for="filtroZonaHoraria">Zona horaria
                    <input id="filtroZonaHoraria" name="filtroZonaHoraria" type="search" list="zonasHorarias"
                           maxlength="64" value="<?= $h($filtros['filtroZonaHoraria']) ?>">
                </label>
                <button type="submit">Actualizar inmuebles</button>
            </form>
            <?php if (!$inmuebles): ?>
                <p class="aviso"><?= array_filter($filtros, static fn(string $filtro): bool => $filtro !== '')
                    ? 'No hay inmuebles que coincidan con los filtros.'
                    : 'Esta empresa todavía no tiene inmuebles registrados.' ?></p>
            <?php else: ?>
                <div class="tabla-contenedor">
                    <table>
                        <thead>
                        <tr><th>Nombre</th><th>Dirección</th><th>Zona horaria</th><th>Estado</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($inmuebles as $inmueble): ?>
                            <?php
                            $estado = (int) $inmueble['eliminado'] === 1
                                ? 'Eliminado'
                                : ((int) $inmueble['habilitado'] === 1 ? 'Habilitado' : 'Inhabilitado');
                            ?>
                            <tr>
                                <td><?= $h($inmueble['nombreInmueble']) ?></td>
                                <td><?= $h($inmueble['direccionInmueble']) ?></td>
                                <td><?= $h($inmueble['zonaHoraria']) ?></td>
                                <td><?= $h($estado) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</main>
<script>
(() => {
    document.querySelectorAll('.gasto-fijo').forEach(fila => {
        const check = fila.querySelector('input[type=checkbox]');
        const campos = fila.querySelector('.gasto-campos');
        const actualizarGasto = () => {
            campos.hidden = !check.checked;
            campos.querySelectorAll('input, select').forEach(campo => {
                campo.disabled = !check.checked;
                campo.required = check.checked;
            });
        };
        check.addEventListener('change', actualizarGasto);
        actualizarGasto();
    });
    const listaGastos = document.getElementById('gastos-personalizados');
    let siguienteGasto = <?= json_encode(count($gastosPersonalizadosFormulario) ? max(array_map('intval', array_keys($gastosPersonalizadosFormulario))) + 1 : 0) ?>;
    document.getElementById('agregar-gasto').addEventListener('click', () => {
        const plantilla = document.getElementById('plantilla-gasto').innerHTML.replaceAll('__INDEX__', String(siguienteGasto++));
        listaGastos.insertAdjacentHTML('beforeend', plantilla);
    });
    listaGastos.addEventListener('click', evento => {
        if (evento.target.matches('.quitar-gasto')) evento.target.closest('.gasto-personalizado').remove();
    });
    const esAlojamiento = document.getElementById('esAlojamiento');
    const campos = document.getElementById('camposAlojamiento');
    const actualizar = () => {
        campos.style.display = esAlojamiento.checked ? 'block' : 'none';
        campos.disabled = !esAlojamiento.checked;
        document.getElementById('tipoMonedaAlojamiento').required = esAlojamiento.checked;
        document.getElementById('precioAlojamiento').required = esAlojamiento.checked;
    };
    esAlojamiento.addEventListener('change', actualizar);
    actualizar();
})();
</script>
<?php gestaloMostrarInteracciones($confirmacion); ?>
<?php gestaloMostrarFiltroResultadosCargados(); ?>
</body>
</html>
