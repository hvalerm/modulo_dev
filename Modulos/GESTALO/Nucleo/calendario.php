<?php
require_once __DIR__ . '/util/db.php';
require_once gestaloDirectorioUtil() . '/Seguridad/verificar.php';
require_once gestaloDirectorioUtil() . '/Seguridad/modulos.php';
require_once gestaloDirectorioUtil() . '/BaseDatos/db.php';
require_once __DIR__ . '/util/consultas.php';
require_once __DIR__ . '/../Configuracion/util/interacciones.php';
require_once __DIR__ . '/../Configuracion/util/documento.php';
require_once __DIR__ . '/../Configuracion/util/nacionalidad.php';

requerirSesion();
$empresa = empresaModulo('GESTALO');
header('Cache-Control: no-store');
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$filtroAcompanante = static function (string $campo, string $etiqueta, string $combo) use ($h): void {
    ?>
    <label data-etiqueta-filtro="<?= $h($campo) ?>"><?= $h($etiqueta) ?></label>
    <div class="gestalo-filtro-combo">
        <input type="search" data-filtro="<?= $h($campo) ?>" autocomplete="off">
        <button type="button" class="gestalo-limpiar-combo" data-limpiar-filtro="<?= $h($campo) ?>" title="Borrar filtro" aria-label="<?= $h('Borrar filtro: ' . $combo) ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg>
        </button>
    </div>
    <?php
};
$idEmpresa = (int) $empresa['id_empresa'];
$idAlojamiento = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($metodo, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Método no permitido.');
}
if (!is_string($_SESSION['csrf'] ?? null)) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf'];
$confirmacion = gestaloLeerDecision('reserva_crear', $idEmpresa, $csrf);
$alojamiento = null;
$reservas = [];
$huespedes = [];
$hoy = '';
$datosCargados = false;
$error = $confirmacion['error'];
$exito = $_SESSION['gestalo_reserva_creada'][$idEmpresa] ?? '';
unset($_SESSION['gestalo_reserva_creada'][$idEmpresa]);

try {
    if (!$idAlojamiento) {
        http_response_code(400);
        $error = 'El alojamiento indicado no es válido.';
    } else {
        $pdo = getGestaloPDO();
        $alojamiento = gestaloBuscarAlojamiento($pdo, $idEmpresa, $idAlojamiento);
        if ($alojamiento === null) {
            http_response_code(404);
            $error = 'El alojamiento no existe o no está disponible para tu empresa.';
        } elseif (!in_array($alojamiento['zonaHoraria'], DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            throw new UnexpectedValueException('Zona horaria del inmueble no valida.');
        } elseif (!in_array((string) $alojamiento['disponible'], ['0', '1'], true)) {
            throw new UnexpectedValueException('Disponibilidad de alojamiento no valida.');
        } else {
            $zona = new DateTimeZone($alojamiento['zonaHoraria']);
            $hoy = (new DateTimeImmutable('now', $zona))->format('Y-m-d');
            $reservas = gestaloReservasCalendario($pdo, $idEmpresa, $idAlojamiento, $zona);
            $huespedes = gestaloListarHuespedes($pdo, $idEmpresa);
            $datosCargados = true;
            if ($metodo === 'POST' && !$confirmacion['cancelada'] && $error === '') {
                if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
                    http_response_code(403);
                    throw new InvalidArgumentException('Solicitud no válida. Recarga la página e inténtalo de nuevo.');
                }
                if (filter_var($_POST['idAlojamiento'] ?? null, FILTER_VALIDATE_INT) !== $idAlojamiento) {
                    http_response_code(400);
                    throw new InvalidArgumentException('El alojamiento enviado no coincide con el seleccionado.');
                }
                if (($_POST['controlCompleto'] ?? null) !== '1') {
                    throw new InvalidArgumentException('No se recibieron todos los datos de la reserva. Reduce la cantidad de selecciones o contacta al administrador.');
                }
                if (gestaloConfirmarProcesamiento($confirmacion, $pdo, 'reserva_crear', $idEmpresa, $empresa['nombre_empresa'])) {
                    gestaloGuardarReserva($pdo, $idEmpresa, $idAlojamiento, $confirmacion['datos'], $confirmacion['antes']);
                    $_SESSION['gestalo_reserva_creada'][$idEmpresa] = 'La reserva se guardó correctamente.';
                    $parametros = ['id' => $idAlojamiento, 'empresa' => $idEmpresa];
                    if (($_GET['embed'] ?? null) === '1') $parametros['embed'] = '1';
                    header('Location: calendario.php?' . http_build_query($parametros), true, 303);
                    exit;
                }
            }
        }
    }
} catch (InvalidArgumentException | DomainException $e) {
    if (http_response_code() < 400) http_response_code($e instanceof DomainException ? 409 : 422);
    $error = $e->getMessage();
} catch (PDOException | RuntimeException | UnexpectedValueException $e) {
    error_log('GESTALO: no se pudo cargar el calendario: ' . $e->getMessage());
    http_response_code(503);
    $error = 'No se pudo cargar el calendario. Inténtalo más tarde.';
}
if ($error !== '') $confirmacion['pendiente'] = null;
$campos = ['fechaEntrada', 'fechaSalida', 'tipoHuesped', 'idHuesped', 'estadoVetado',
    'nombres', 'apellidos', 'tipoDocumento', 'numeroDocumento', 'fechaNacimiento', 'nacionalidad', 'telefono', 'correo', 'direccion',
    'alcanceTarifa', 'precioTarifa'];
$datos = [];
foreach ($campos as $campo) {
    $datos[$campo] = is_string($_POST[$campo] ?? null) ? $_POST[$campo] : '';
}
if ($datos['tipoHuesped'] === '') $datos['tipoHuesped'] = 'existente';
if ($datos['alcanceTarifa'] === '') $datos['alcanceTarifa'] = 'actual';
$precioVisual = in_array($datos['alcanceTarifa'], ['reserva', 'alojamiento'], true)
    ? $datos['precioTarifa'] : ($alojamiento['precio'] ?? '');
$acompanantesEntrada = is_array($_POST['acompanantes'] ?? null) ? array_values($_POST['acompanantes']) : [];
$cargosEntrada = is_array($_POST['cargosExtra'] ?? null) ? array_values($_POST['cargosExtra']) : [];
$horariosDisponibles = is_string($alojamiento['horaEntrada'] ?? null) && is_string($alojamiento['horaSalida'] ?? null);
session_write_close();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Calendario | GESTALO</title>
    <link rel="icon" type="image/png" href="../img/SIM.png">
    <link rel="stylesheet" href="calendario.css">
    <link rel="stylesheet" href="accesos.css">
</head>
<body>
<main class="panel"<?= $confirmacion['pendiente'] !== null ? ' inert' : '' ?>>
    <p><a class="gestalo-volver" href="<?= $h('listar.php?' . http_build_query(['empresa' => $idEmpresa] + (($_GET['embed'] ?? null) === '1' ? ['embed' => '1'] : []))) ?>">Volver a Reservar</a></p>
    <?php if (!$datosCargados): ?>
        <h1>Calendario</h1>
        <p class="aviso error" role="alert"><?= $h($error) ?></p>
    <?php else: ?>
        <p class="seccion">GESTALO › Alojamiento</p>
        <h1><?= $h($alojamiento['nombreAlojamiento']) ?></h1>
        <p class="descripcion"><?= $h($alojamiento['nombreInmueble']) ?> · Estado configurado:
            <?= (string) $alojamiento['disponible'] === '1' ? 'Disponible' : 'Ocupado' ?></p>
        <h2>Calendario de reservas</h2>
        <?php if ($error !== ''): ?><p class="aviso error" role="alert"><?= $h($error) ?></p><?php endif; ?>
        <p>Selecciona dos fechas en cualquier orden: la primera cronológicamente será la entrada prevista y la segunda, la salida prevista. La noche de salida no se cobra como noche de reserva.</p>
        <p>Las noches reservadas o en uso aparecen en negro y no se pueden seleccionar. Una fecha clara no garantiza por sí sola la disponibilidad: los horarios también pueden impedir la reserva y se comprueban al guardarla.</p>
        <div id="calendario" class="calendario"
             data-hoy="<?= $h($hoy) ?>"
             data-hora-entrada="<?= $h($alojamiento['horaEntrada'] ?? '') ?>"
             data-hora-salida="<?= $h($alojamiento['horaSalida'] ?? '') ?>"
             data-zona-horaria="<?= $h($alojamiento['zonaHoraria']) ?>"
             data-precio="<?= $h($precioVisual) ?>"
             data-moneda="<?= $h($alojamiento['tipoMoneda']) ?>"
             data-reservas="<?= $h(json_encode($reservas, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR)) ?>">
            <div class="controles">
                <button type="button" id="mes-anterior" aria-label="Mes anterior">‹</button>
                <h3 id="mes-actual" aria-live="polite"></h3>
                <button type="button" id="mes-siguiente" aria-label="Mes siguiente">›</button>
            </div>
            <div class="semana" aria-hidden="true">
                <span>Lu</span><span>Ma</span><span>Mi</span><span>Ju</span><span>Vi</span><span>Sá</span><span>Do</span>
            </div>
            <div class="dias" id="dias"></div>
            <p class="leyenda"><strong>Fondo negro: noche reservada o en uso, no seleccionable</strong> · Fondo claro: sin noche reservada</p>
            <p id="seleccion" class="seleccion" aria-live="polite">Selecciona una fecha.</p>
            <p id="mensaje" class="aviso error" role="alert" hidden></p>
            <button type="button" id="limpiar">Limpiar selección</button>
        </div>
        <?php if (!$horariosDisponibles): ?>
            <p class="aviso error">Antes de guardar una reserva, configura los horarios de entrada y salida en Configuración › Mis inmuebles › Actualizar datos.</p>
        <?php else: ?>
            <p>Entrada prevista: <?= $h(substr($alojamiento['horaEntrada'], 0, 5)) ?> · Salida prevista: <?= $h(substr($alojamiento['horaSalida'], 0, 5)) ?> · <?= $h($alojamiento['zonaHoraria']) ?></p>
            <p>Precio por noche: <span id="precioPorNoche"><?= $h($alojamiento['tipoMoneda'] . ' ' . $precioVisual) ?></span>.
                <button type="button" id="cambiarPrecio">Cambiar precio</button></p>
            <p id="totalReserva" aria-live="polite">Selecciona las fechas para calcular el total.</p>
            <form method="post" id="formularioReserva">
                <input type="hidden" name="empresa" value="<?= $h($idEmpresa) ?>">
                <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
                <input type="hidden" name="idAlojamiento" value="<?= $h($idAlojamiento) ?>">
                <input type="hidden" id="alcanceTarifa" name="alcanceTarifa" value="<?= $h($datos['alcanceTarifa']) ?>">
                <input type="hidden" id="precioTarifa" name="precioTarifa" value="<?= $h($datos['precioTarifa']) ?>">
                <input type="hidden" id="fechaEntrada" name="fechaEntrada" value="<?= $h($datos['fechaEntrada']) ?>">
                <input type="hidden" id="fechaSalida" name="fechaSalida" value="<?= $h($datos['fechaSalida']) ?>">
                <h2>Huésped titular</h2>
                <p>Elige un huésped existente o registra uno nuevo junto con la reserva.</p>
                <label><input type="radio" name="tipoHuesped" value="existente" <?= $datos['tipoHuesped'] === 'existente' ? 'checked' : '' ?>> Seleccionar huésped</label>
                <label><input type="radio" name="tipoHuesped" value="nuevo" <?= $datos['tipoHuesped'] === 'nuevo' ? 'checked' : '' ?>> Crear huésped</label>
                <div id="huespedExistente">
                    <label for="buscarHuesped">Filtrar por nombre o documento</label>
                    <input type="search" id="buscarHuesped" autocomplete="off" aria-controls="idHuesped">
                    <label for="idHuesped">Huésped</label>
                    <select id="idHuesped" name="idHuesped" required>
                        <option value="">Selecciona un huésped</option>
                        <?php foreach ($huespedes as $huesped): ?>
                            <option value="<?= $h($huesped['idHuesped']) ?>" data-nombre="<?= $h(trim($huesped['nombres'] . ' ' . $huesped['apellidos'])) ?>" data-vetado="<?= $h((int) $huesped['vetado']) ?>" <?= $datos['idHuesped'] === (string) $huesped['idHuesped'] ? 'selected' : '' ?>><?= $h($huesped['nombres'] . ' ' . $huesped['apellidos'] . ' — ' . $huesped['tipoDocumento'] . ' ' . $huesped['numeroDocumento'] . ((int) $huesped['vetado'] === 1 ? ' — VETADO' : '')) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" id="estadoVetado" name="estadoVetado" value="<?= $h($datos['estadoVetado']) ?>">
                    <p id="avisoVetado" class="aviso error advertencia-vetado" role="alert" hidden>Huésped vetado: estás registrando una reserva para una persona marcada como vetada.</p>
                </div>
                <div id="huespedNuevo">
                    <label>Nombres<input name="nombres" maxlength="100" required value="<?= $h($datos['nombres']) ?>"></label>
                    <label>Apellidos<input name="apellidos" maxlength="100" required value="<?= $h($datos['apellidos']) ?>"></label>
                    <?php gestaloCamposDocumento($datos['tipoDocumento'], $datos['numeroDocumento']); ?>
                    <?php gestaloCamposNacionalidadNacimiento($datos['nacionalidad'], $datos['fechaNacimiento']); ?>
                    <label>Teléfono (opcional)<input name="telefono" type="tel" maxlength="30" placeholder="+51 999 123 456" value="<?= $h($datos['telefono']) ?>"><span class="ayuda">Si lo indicas, incluye + y el código de país.</span></label>
                    <label>Correo<input name="correo" type="email" maxlength="254" value="<?= $h($datos['correo']) ?>"></label>
                    <label>Dirección<textarea name="direccion" maxlength="255"><?= $h($datos['direccion']) ?></textarea></label>
                </div>
                <section aria-labelledby="tituloAcompanantes">
                    <h2 id="tituloAcompanantes">Acompañantes opcionales</h2>
                    <p>Agrega huéspedes existentes o registra nuevos. El titular no debe repetirse.</p>
                    <div id="acompanantes" data-valores="<?= $h(json_encode($acompanantesEntrada, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR)) ?>"></div>
                    <button type="button" id="agregarAcompanante">Agregar acompañante</button>
                </section>
                <section aria-labelledby="tituloCargos">
                    <h2 id="tituloCargos">Cargos extra opcionales</h2>
                    <p>Agrega cada importe por noche y selecciona las noches a las que se aplica, por ejemplo, el uso de cochera.</p>
                    <div id="cargosExtra" data-valores="<?= $h(json_encode($cargosEntrada, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR)) ?>"></div>
                    <button type="button" id="agregarCargo">Agregar cargo extra</button>
                    <p id="avisoNochesCargos" class="aviso error" role="status" hidden></p>
                </section>
                <input type="hidden" name="controlCompleto" value="1">
                <section class="revision-reserva" aria-labelledby="tituloRevisionReserva">
                    <h3 id="tituloRevisionReserva">Revisa la reserva antes de guardar</h3>
                    <dl>
                        <div><dt>Alojamiento</dt><dd><?= $h($alojamiento['nombreAlojamiento']) ?></dd></div>
                        <div><dt>Entrada y salida previstas</dt><dd id="resumenFechas">Selecciona las fechas en el calendario.</dd></div>
                        <div><dt>Huésped titular</dt><dd id="resumenHuesped">Selecciona un huésped o completa los datos del nuevo.</dd></div>
                        <div><dt>Precio por noche</dt><dd id="resumenPrecio"><?= $h($alojamiento['tipoMoneda'] . ' ' . $precioVisual) ?></dd></div>
                        <div><dt>Noches y total estimado</dt><dd id="resumenTotal">Selecciona las fechas para calcular el total.</dd></div>
                        <div><dt>Aplicación del precio</dt><dd id="resumenAplicacion">Precio actual del alojamiento; no cambia reservas existentes.</dd></div>
                    </dl>
                    <p class="nota">El total estimado incluye los cargos extra seleccionados. No incluye impuestos; GESTALO aún no calcula el IGV.</p>
                    <p id="resumenAdvertencia" class="aviso error advertencia-vetado" role="alert" hidden>Este huésped está marcado como vetado. Revisa antes de continuar.</p>
                    <p>Al continuar, GESTALO volverá a comprobar disponibilidad y precio. Si las confirmaciones de la empresa están activadas, podrás revisar los datos verificados antes de guardar.</p>
                    <p id="anuncioResumen" class="solo-lectores" role="status" aria-live="polite" aria-atomic="true"></p>
                </section>
                <button type="submit" class="guardar-reserva">Guardar reserva</button>
            </form>
            <template id="plantillaAcompanante">
                <fieldset>
                    <legend>Acompañante</legend>
                    <label>Tipo
                        <select data-campo="tipo"><option value="existente">Huésped existente</option><option value="nuevo">Huésped nuevo</option></select>
                    </label>
                    <div data-existente>
                        <?php $filtroAcompanante('idHuesped', 'Filtrar por nombre o documento', 'Huésped'); ?>
                        <label>Huésped
                            <select data-campo="idHuesped" required>
                                <option value="">Selecciona un huésped</option>
                                <?php foreach ($huespedes as $huesped): ?>
                                    <option value="<?= $h($huesped['idHuesped']) ?>" data-vetado="<?= $h((int) $huesped['vetado']) ?>"><?= $h($huesped['nombres'] . ' ' . $huesped['apellidos'] . ' — ' . $huesped['tipoDocumento'] . ' ' . $huesped['numeroDocumento'] . ((int) $huesped['vetado'] === 1 ? ' — VETADO' : '')) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <input type="hidden" data-campo="estadoVetado">
                        <p class="aviso error" data-aviso-vetado role="alert" hidden>Este acompañante está marcado como vetado.</p>
                    </div>
                    <div data-nuevo>
                        <label>Nombres<input data-campo="nombres" maxlength="100" required></label>
                        <label>Apellidos<input data-campo="apellidos" maxlength="100" required></label>
                        <?php $filtroAcompanante('tipoDocumento', 'Filtrar documentos por sigla o país', 'Tipo de documento'); ?>
                        <label>Tipo de documento<select data-campo="tipoDocumento" required>
                            <option value="">Selecciona una opción</option>
                            <?php foreach (gestaloTiposDocumento() as $tipo => $nombre): ?>
                                <option value="<?= $h($tipo) ?>" data-busqueda="<?= $h($nombre) ?>"><?= $h($tipo . ' — ' . $nombre) ?></option>
                            <?php endforeach; ?>
                        </select></label>
                        <label>Número de documento<input data-campo="numeroDocumento" maxlength="30" required></label>
                        <label>Fecha de nacimiento<input type="date" data-campo="fechaNacimiento"></label>
                        <?php $filtroAcompanante('nacionalidad', 'Filtrar por nacionalidad o país', 'Nacionalidad'); ?>
                        <label>Nacionalidad<select data-campo="nacionalidad">
                            <option value="">Sin especificar</option>
                            <?php foreach (array_keys(gestaloNacionalidades()) as $nacionalidad): ?>
                                <option value="<?= $h($nacionalidad) ?>"><?= $h($nacionalidad) ?></option>
                            <?php endforeach; ?>
                        </select></label>
                        <label>Teléfono (opcional)<input data-campo="telefono" type="tel" maxlength="30" placeholder="+51 999 123 456"><span class="ayuda">Si lo indicas, incluye + y el código de país.</span></label>
                        <label>Correo<input type="email" data-campo="correo" maxlength="254"></label>
                        <label>Dirección<textarea data-campo="direccion" maxlength="255"></textarea></label>
                    </div>
                    <button type="button" data-quitar>Quitar acompañante</button>
                </fieldset>
            </template>
            <template id="plantillaCargo">
                <fieldset>
                    <legend>Cargo extra</legend>
                    <label>Importe por noche (<?= $h($alojamiento['tipoMoneda']) ?>)
                        <input data-campo="importe" inputmode="decimal" maxlength="14" pattern="[0-9]{1,11}([.,][0-9]{1,2})?" required>
                    </label>
                    <label>Descripción opcional<input data-campo="descripcion" maxlength="255"></label>
                    <fieldset><legend>Noches a las que se aplica</legend><div data-noches></div></fieldset>
                    <button type="button" data-quitar>Quitar cargo</button>
                </fieldset>
            </template>
            <dialog id="dialogoPrecio" aria-labelledby="tituloPrecio">
                <form id="formularioPrecio">
                    <h2 id="tituloPrecio">Cambiar precio por noche</h2>
                    <label for="nuevoPrecio">Nuevo precio (<?= $h($alojamiento['tipoMoneda']) ?>)</label>
                    <input id="nuevoPrecio" type="text" inputmode="decimal" maxlength="14"
                           pattern="[0-9]{1,11}([.,][0-9]{1,2})?" required>
                    <fieldset>
                        <legend>¿A qué se aplicará el precio?</legend>
                        <label><input type="radio" name="aplicacionPrecio" value="reserva" checked> Solo esta reserva</label>
                        <label><input type="radio" name="aplicacionPrecio" value="alojamiento"> Esta reserva y el precio del alojamiento para futuras reservas</label>
                    </fieldset>
                    <p>El precio del alojamiento solo cambiará al guardar la reserva. Las reservas existentes conservarán su precio.</p>
                    <div class="acciones-precio">
                        <button type="submit">Aplicar</button>
                        <button type="button" id="cancelarPrecio">Cancelar</button>
                    </div>
                </form>
            </dialog>
        <?php endif; ?>
        <noscript><p class="aviso error">Activa JavaScript para usar el calendario.</p></noscript>
        <script src="calendario.js" defer></script>
    <?php endif; ?>
</main>
<?php gestaloMostrarInteracciones($confirmacion, $exito); ?>
<?php gestaloNotificarCambioMenu($idEmpresa, $exito !== ''); ?>
<?php if ($horariosDisponibles): ?><script src="reserva.js" defer></script><?php endif; ?>
</body>
</html>
