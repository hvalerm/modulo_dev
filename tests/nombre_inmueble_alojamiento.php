<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/confirmaciones.php';

function comprobarNombreUnidad(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

class PdoUnidadPrueba extends PDO
{
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($query === 'CALL sp_gestalo_bloquear_empresa(?)') {
            $query = 'SELECT idEmpresa FROM vw_gestalo_empresas WHERE idEmpresa = ?';
        }
        return parent::prepare($query, $options);
    }
}

$pdo = new PdoUnidadPrueba('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE vw_gestalo_empresas (idEmpresa INTEGER)');
$pdo->exec('INSERT INTO vw_gestalo_empresas VALUES (1)');
$pdo->exec('CREATE TABLE vw_gestalo_configuracion_empresa (idEmpresa INTEGER, confirmarAcciones INTEGER)');
$pdo->exec('CREATE TABLE vw_gestalo_inmuebles (idInmueble INTEGER PRIMARY KEY, idEmpresa INTEGER, nombreInmueble TEXT, direccionInmueble TEXT, zonaHoraria TEXT, habilitado INTEGER, esAlojamiento INTEGER, eliminado INTEGER DEFAULT 0, horaEntrada TEXT, horaSalida TEXT)');
$pdo->exec('CREATE TABLE vw_gestalo_alojamientos (idAlojamiento INTEGER PRIMARY KEY, idEmpresa INTEGER, idInmueble INTEGER, nombreAlojamiento TEXT, disponible INTEGER, habilitado INTEGER, descripcion TEXT, tipoMoneda TEXT, precio TEXT, eliminado INTEGER DEFAULT 0)');
$pdo->exec("INSERT INTO vw_gestalo_inmuebles VALUES (1, 1, 'Casa', 'Calle', 'America/Lima', 1, 1, 0, '15:00:00', '11:00:00'), (2, 1, 'Edificio', 'Calle', 'America/Lima', 1, 0, 0, '15:00:00', '11:00:00')");
$pdo->exec("INSERT INTO vw_gestalo_alojamientos VALUES (1, 1, 1, 'Casa', 1, 1, '', 'PEN', '10.00', 0), (2, 1, 2, 'Habitación', 1, 1, '', 'PEN', '10.00', 0)");

$idVacio = gestaloCrearInmueble($pdo, 1, 'Sin habitaciones', 'Calle', 'America/Lima', '15:00', '11:00');
gestaloCrearInmueble($pdo, 1, 'No habilitado', 'Calle', 'America/Lima', '15:00', '11:00', false);
$pdo->exec("INSERT INTO vw_gestalo_inmuebles VALUES
    (100, 2, 'Empresa ajena', 'Calle', 'America/Lima', 1, 0, 0, '15:00:00', '11:00:00'),
    (101, 1, 'Eliminado', 'Calle', 'America/Lima', 1, 0, 1, '15:00:00', '11:00:00')");
$listado = gestaloListarInmueblesNoEliminados($pdo, 1, true);
comprobarNombreUnidad(array_column($listado, 'nombreInmueble') === ['Casa', 'Edificio', 'Sin habitaciones']
    && (int) $listado[0]['esAlojamiento'] === 1 && (int) $listado[1]['esAlojamiento'] === 0,
    'El listado no limita y ordena los inmuebles habilitados de la empresa o pierde su tipo.');
comprobarNombreUnidad(count(gestaloListarInmueblesNoEliminados($pdo, 1)) === 4,
    'El listado administrativo dejó de incluir inmuebles deshabilitados.');
$menuInmuebles = gestaloInmueblesMenu(gestaloListarInmueblesNoEliminados($pdo, 1), 1);
$menuVacio = array_values(array_filter($menuInmuebles, static fn(array $item): bool => $item[0] === 'Sin habitaciones'));
comprobarNombreUnidad(count($menuVacio) === 1 && str_contains($menuVacio[0][2], 'id=' . $idVacio . '&empresa=1')
    && !array_intersect(['No habilitado', 'Empresa ajena', 'Eliminado'], array_column($menuInmuebles, 0)),
    'El menú no incluye el inmueble vacío habilitado o incluye inmuebles excluidos.');
$menuMultiempresa = gestaloInmueblesMenu(gestaloListarInmueblesNoEliminados($pdo, 1));
comprobarNombreUnidad(!str_contains($menuMultiempresa[0][2], '&empresa='),
    'El menú multiempresa no delega la empresa al anfitrión.');

$_POST = ['nombreInmueble' => ' Casa nueva ', 'direccionInmueble' => 'Calle', 'zonaHoraria' => 'America/Lima', 'horaEntrada' => '15:00', 'horaSalida' => '11:00',
    'esAlojamiento' => '1', 'nombreAlojamiento' => 'Otro nombre', 'descripcionAlojamiento' => '',
    'tipoMonedaAlojamiento' => 'PEN', 'precioAlojamiento' => '10.00'];
$creacion = gestaloDatosConfirmacion($pdo, 'inmueble_crear', 1, 'Empresa');
comprobarNombreUnidad($creacion['datos']['nombreAlojamiento'] === 'Casa nueva'
    && $creacion['datos']['horaEntrada'] === '15:00:00'
    && $creacion['datos']['horaSalida'] === '11:00:00',
    'La confirmación de creación no usa el nombre normalizado del inmueble.');
$formulario = $_POST;
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SESSION = ['csrf' => str_repeat('c', 64)];
$estado = gestaloLeerDecision('inmueble_crear', 1, $_SESSION['csrf']);
comprobarNombreUnidad(!gestaloConfirmarProcesamiento($estado, $pdo, 'inmueble_crear', 1, 'Empresa'),
    'No solicita confirmación al crear el inmueble.');
$_POST = ['empresa' => '1', 'csrf' => $_SESSION['csrf'],
    'gestalo_token' => $estado['pendiente']['token'], 'gestalo_decision' => 'aceptar'];
$aceptada = gestaloLeerDecision('inmueble_crear', 1, $_SESSION['csrf']);
comprobarNombreUnidad(gestaloConfirmarProcesamiento($aceptada, $pdo, 'inmueble_crear', 1, 'Empresa')
    && $_POST['horaEntrada'] === '15:00:00' && $_POST['horaSalida'] === '11:00:00',
    'Aceptar no recupera los horarios validados.');
$pdo->exec('INSERT INTO vw_gestalo_configuracion_empresa VALUES (1, 0)');
$_POST = $formulario;
$estado = gestaloLeerDecision('inmueble_crear', 1, $_SESSION['csrf']);
comprobarNombreUnidad(gestaloConfirmarProcesamiento($estado, $pdo, 'inmueble_crear', 1, 'Empresa')
    && $estado['confirmacionOmitida'] && $estado['datos']['horaEntrada'] === '15:00:00',
    'No conserva los horarios cuando se omite la confirmación.');
$_POST = $formulario;
$_POST['horaSalida'] = '';
try {
    gestaloDatosConfirmacion($pdo, 'inmueble_crear', 1, 'Empresa');
    throw new RuntimeException('Acepta crear sin hora de salida.');
} catch (InvalidArgumentException $e) {
    comprobarNombreUnidad(str_contains($e->getMessage(), 'salida'), 'No indica que falta la hora de salida.');
}

$_POST = ['idInmueble' => '1', 'nombreInmueble' => 'Casa', 'direccionInmueble' => 'Calle',
    'zonaHoraria' => 'America/Lima', 'horaEntrada' => '15:00', 'horaSalida' => '11:00', 'descripcionAlojamiento' => '', 'tipoMonedaAlojamiento' => 'PEN',
    'precioAlojamiento' => '10.00', 'disponibleAlojamiento' => '1', 'habilitadoAlojamiento' => '1'];
$sinCambios = gestaloDatosConfirmacion($pdo, 'inmueble_actualizar', 1, 'Empresa');
comprobarNombreUnidad($sinCambios['sinCambios'], 'La edición sin cambios solicita una modificación.');
$_POST['nombreInmueble'] = 'Casa renovada';
$_POST['horaEntrada'] = '16:30';
$edicion = gestaloDatosConfirmacion($pdo, 'inmueble_actualizar', 1, 'Empresa');
$detalles = array_column($edicion['detalles'], null, 'etiqueta');
comprobarNombreUnidad(!$edicion['sinCambios'] && $edicion['datos']['nombreAlojamiento'] === 'Casa renovada'
    && $detalles['Hora de entrada']['anterior'] === '15:00:00'
    && $detalles['Hora de entrada']['nuevo'] === '16:30:00',
    'La confirmación de edición no sincroniza el nombre del alojamiento.');

$_POST = ['idAlojamiento' => '1', 'idInmueble' => '1', 'nombreAlojamiento' => 'Otro',
    'disponible' => '1', 'habilitado' => '1', 'descripcionAlojamiento' => '', 'tipoMoneda' => 'PEN', 'precio' => '10.00'];
try {
    gestaloDatosConfirmacion($pdo, 'alojamiento_actualizar', 1, 'Empresa');
    throw new RuntimeException('Permite renombrar el alojamiento único por separado.');
} catch (DomainException $e) {
    comprobarNombreUnidad(str_contains($e->getMessage(), 'nombre'), 'El rechazo no explica el problema.');
}
$_POST['idAlojamiento'] = '2';
$_POST['idInmueble'] = '2';
$normal = gestaloDatosConfirmacion($pdo, 'alojamiento_actualizar', 1, 'Empresa');
comprobarNombreUnidad($normal['datos']['nombreAlojamiento'] === 'Otro',
    'Impide renombrar un alojamiento ordinario.');

$unidad = ['descripcion' => '', 'tipoMoneda' => 'PEN', 'precio' => '10.00',
    'disponible' => true, 'habilitado' => true];
$id = gestaloCrearInmueble($pdo, 1, ' Casa creada ', 'Calle', 'America/Lima', '15:00', '11:00', true, $unidad);
$guardada = gestaloDatosEdicionInmueble($pdo, 1, $id);
comprobarNombreUnidad($guardada['inmueble']['nombreInmueble'] === 'Casa creada'
    && $guardada['alojamiento']['nombreAlojamiento'] === 'Casa creada'
    && $guardada['inmueble']['horaEntrada'] === '15:00:00'
    && $guardada['inmueble']['horaSalida'] === '11:00:00',
    'Crear no guarda el mismo nombre y los horarios en ambos registros.');
$pdo->exec('CREATE TABLE estancias (idEstancia INTEGER, previstoCheckIn TEXT, previstoCheckOut TEXT)');
$pdo->exec("INSERT INTO estancias VALUES (1, '2026-12-20 15:00:00', '2026-12-21 11:00:00')");
gestaloActualizarInmueble($pdo, 1, $id, 'Casa actualizada', 'Calle', 'America/Lima', '16:30', '10:15', $unidad, $guardada);
$guardada = gestaloDatosEdicionInmueble($pdo, 1, $id);
comprobarNombreUnidad($guardada['inmueble']['nombreInmueble'] === 'Casa actualizada'
    && $guardada['alojamiento']['nombreAlojamiento'] === 'Casa actualizada'
    && $guardada['inmueble']['horaEntrada'] === '16:30:00'
    && $guardada['inmueble']['horaSalida'] === '10:15:00'
    && $pdo->query('SELECT previstoCheckIn FROM estancias WHERE idEstancia = 1')->fetchColumn() === '2026-12-20 15:00:00'
    && $pdo->query('SELECT previstoCheckOut FROM estancias WHERE idEstancia = 1')->fetchColumn() === '2026-12-21 11:00:00',
    'Editar no actualiza los horarios o modifica una estancia ya guardada.');
foreach (['', '24:00', '12:60', '-01:00', '12:00:01'] as $horaInvalida) {
    try {
        gestaloActualizarInmueble($pdo, 1, $id, 'Casa actualizada', 'Calle', 'America/Lima', $horaInvalida, '11:00', $unidad, $guardada);
        throw new RuntimeException('Acepta una hora de entrada inválida.');
    } catch (InvalidArgumentException $e) {
        comprobarNombreUnidad(gestaloDatosEdicionInmueble($pdo, 1, $id) === $guardada,
            'Una hora inválida modificó el inmueble.');
    }
}
comprobarNombreUnidad(gestaloValidarHoraInmueble('00:00', 'entrada') === '00:00:00'
    && gestaloValidarHoraInmueble('23:59', 'salida') === '23:59:00',
    'No admite los extremos válidos del día.');
$pdo->exec('UPDATE vw_gestalo_inmuebles SET horaEntrada = NULL, horaSalida = NULL WHERE idInmueble = 2');
$sinHorarios = gestaloBuscarInmueble($pdo, 1, 2);
comprobarNombreUnidad($sinHorarios['horaEntrada'] === null && $sinHorarios['horaSalida'] === null,
    'No conserva los inmuebles anteriores sin horarios.');
gestaloActualizarInmueble($pdo, 1, 2, 'Edificio', 'Calle', 'America/Lima', '15:00', '11:00');
comprobarNombreUnidad(gestaloBuscarInmueble($pdo, 1, 2)['horaEntrada'] === '15:00:00',
    'No permite configurar horarios de un inmueble anterior.');
$plantilla = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Configuracion/MisPropiedades/Inmuebles/Actualizar/actualizar.php');
$inicioFormulario = strpos($plantilla, '<form method="post" id="editarInmueble">');
$finFormulario = $inicioFormulario === false ? false : strpos($plantilla, '</form>', $inicioFormulario);
comprobarNombreUnidad($inicioFormulario !== false && $finFormulario !== false,
    'No se encontró el formulario de edición de inmuebles.');
$formularioEdicion = substr($plantilla, $inicioFormulario, $finFormulario - $inicioFormulario);
comprobarNombreUnidad(str_contains($formularioEdicion, "'horaEntrada' => 'Hora de entrada'")
    && str_contains($formularioEdicion, "'horaSalida' => 'Hora de salida'")
    && str_contains($formularioEdicion, 'type="time" required'),
    'Los horarios obligatorios no están en el formulario de edición.');
try {
    gestaloActualizarAlojamiento($pdo, 1, (int) $guardada['alojamiento']['idAlojamiento'], $id, 'Otro', true, true);
    throw new RuntimeException('Permite guardar un nombre independiente para el alojamiento único.');
} catch (DomainException $e) {
    comprobarNombreUnidad(gestaloDatosEdicionInmueble($pdo, 1, $id) === $guardada,
        'El rechazo del nombre independiente modificó la unidad.');
}
$pdo->exec("CREATE TRIGGER fallar_nombre BEFORE UPDATE ON vw_gestalo_alojamientos
    WHEN NEW.nombreAlojamiento = 'Fallo' BEGIN SELECT RAISE(ABORT, 'Fallo de prueba'); END");
try {
    gestaloActualizarInmueble($pdo, 1, $id, 'Fallo', 'Calle', 'America/Lima', '15:00', '11:00', $unidad, $guardada);
    throw new RuntimeException('No se provocó el fallo de la actualización.');
} catch (PDOException $e) {
    comprobarNombreUnidad(!$pdo->inTransaction() && gestaloDatosEdicionInmueble($pdo, 1, $id) === $guardada,
        'Un fallo del alojamiento dejó modificado el inmueble.');
}

echo "Pruebas de nombres de inmuebles y alojamientos: correctas.\n";
