<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Compartidos/consultas.php';
require_once __DIR__ . '/mysql_prueba.php';

function comprobar(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

$pdo = crearBaseTemporalPrueba();
$pdo->exec('INSERT INTO empresas VALUES (1), (2)');
$pdo->exec("INSERT INTO inmuebles (idInmueble, idEmpresa, nombreInmueble, zonaHoraria, habilitado, eliminado) VALUES
    (1, 1, 'Casa A', 'America/Lima', 1, 0), (2, 1, 'Casa deshabilitada', 'America/Lima', 0, 0),
    (3, 2, 'Otra empresa', 'America/Lima', 1, 0)");
$pdo->exec("INSERT INTO alojamientos (idAlojamiento, idEmpresa, idInmueble, nombreAlojamiento, disponible, habilitado, eliminado) VALUES
    (1, 1, 1, 'Cuarto disponible', 1, 1, 0), (2, 1, 1, 'Cuarto ocupado', 0, 1, 0),
    (3, 1, 1, 'Cuarto deshabilitado', 1, 0, 0), (4, 1, 2, 'Casa deshabilitada', 1, 1, 0),
    (5, 2, 3, 'Otra empresa', 1, 1, 0), (6, 1, 1, 'Cuarto eliminado', 1, 1, 1)");
$pdo->exec("INSERT INTO modulos VALUES (1, 'GESTALO'), (2, 'gestalo')");
$pdo->exec("INSERT INTO empresas_modulos VALUES (1, 1, 1, '9999-12-31'), (2, 1, 0, '9999-12-31'), (3, 2, 1, '9999-12-31'), (4, 1, 1, '2000-01-01')");

comprobar(gestaloModuloHabilitado($pdo, 1), 'No reconoce el modulo habilitado.');
comprobar(!gestaloModuloHabilitado($pdo, 2), 'Acepta un modulo deshabilitado.');
comprobar(!gestaloModuloHabilitado($pdo, 3), 'La comparacion del nombre no es exacta.');
comprobar(!gestaloModuloHabilitado($pdo, 4), 'Acepta una licencia de modulo expirada.');

$idInmueble = gestaloCrearInmueble($pdo, 1, ' Casa nueva ', ' Calle 1 ', 'America/Guayaquil', '15:00', '11:00');
$stmt = $pdo->prepare('SELECT idEmpresa, nombreInmueble, direccionInmueble, zonaHoraria, habilitado, eliminado FROM inmuebles WHERE idInmueble = ?');
$stmt->execute([$idInmueble]);
$nuevoInmueble = $stmt->fetch(PDO::FETCH_ASSOC);
comprobar($nuevoInmueble === [
    'idEmpresa' => 1,
    'nombreInmueble' => 'Casa nueva',
    'direccionInmueble' => 'Calle 1',
    'zonaHoraria' => 'America/Guayaquil',
    'habilitado' => 1,
    'eliminado' => 0,
], 'No guarda el inmueble con la empresa y valores esperados.');
$idInmuebleInhabilitado = gestaloCrearInmueble($pdo, 1, 'Casa inhabilitada', 'Calle 2', 'America/Lima', '15:00', '11:00', false);
$stmt = $pdo->prepare('SELECT habilitado FROM inmuebles WHERE idInmueble = ?');
$stmt->execute([$idInmuebleInhabilitado]);
comprobar((int) $stmt->fetchColumn() === 0, 'No conserva el estado inhabilitado del inmueble.');
$inmueblesEmpresa = gestaloListarInmuebles($pdo, 1);
comprobar(count($inmueblesEmpresa) === 4, 'El listado no limita los inmuebles a la empresa solicitada.');
$inmueblesFiltrados = gestaloListarInmuebles($pdo, 1, 'Casa nueva', '', 'America/Guayaquil');
comprobar(count($inmueblesFiltrados) === 1 && (int) $inmueblesFiltrados[0]['idInmueble'] === $idInmueble,
    'Los filtros de inmueble no combinan nombre y zona horaria.');
comprobar(count(gestaloListarInmuebles($pdo, 2)) === 1, 'No lista el inmueble de la empresa indicada.');
try {
    gestaloCrearInmueble($pdo, 1, 'Casa nueva', 'Otra dirección', 'America/Lima', '15:00', '11:00');
    throw new RuntimeException('Acepta un nombre de inmueble duplicado para la misma empresa.');
} catch (DomainException $e) {
    comprobar($e->getMessage() === 'Ese nombre de inmueble ya está en uso. Ingresa otro.',
        'El mensaje de inmueble duplicado es incorrecto.');
}
gestaloCrearInmueble($pdo, 2, 'Casa nueva', 'Dirección distinta', 'America/Lima', '15:00', '11:00');
$descripcionAlojamiento = str_repeat('á', 2500);
$idAlojamiento = gestaloCrearAlojamiento($pdo, 1, $idInmueble, 'Habitación de prueba', false, false, ' ' . $descripcionAlojamiento . ' ', 'PEN', '120.00');
$stmt = $pdo->prepare('SELECT idEmpresa, idInmueble, nombreAlojamiento, disponible, habilitado, tipoMoneda, precio, descripcion FROM alojamientos WHERE idAlojamiento = ?');
$stmt->execute([$idAlojamiento]);
comprobar($stmt->fetch(PDO::FETCH_ASSOC) === [
    'idEmpresa' => 1,
    'idInmueble' => $idInmueble,
    'nombreAlojamiento' => 'Habitación de prueba',
    'disponible' => 0,
    'habilitado' => 0,
    'tipoMoneda' => 'PEN', 'precio' => '120.00', 'descripcion' => $descripcionAlojamiento,
], 'No guarda el alojamiento con su inmueble, empresa, casillas o descripcion de 2500 caracteres.');
$cambios = instantaneaPrueba($pdo);
try {
    gestaloCrearAlojamiento($pdo, 1, $idInmueble, 'Descripcion invalida', true, true, $descripcionAlojamiento . 'á', 'PEN', '120.00');
    throw new RuntimeException('Acepta una descripcion de mas de 2500 caracteres.');
} catch (InvalidArgumentException $e) {
    comprobar(instantaneaPrueba($pdo) === $cambios && !$pdo->inTransaction(),
        'La descripcion invalida escribe datos o deja abierta la transaccion.');
}
comprobar(count(gestaloListarInmueblesNoEliminados($pdo, 1)) === 4,
    'El selector no limita los inmuebles a la empresa.');
comprobar(gestaloBuscarInmueble($pdo, 2, $idInmueble) === null,
    'Permite buscar un inmueble perteneciente a otra empresa.');
try {
    gestaloCrearAlojamiento($pdo, 2, $idInmueble, 'Habitación ajena', true, true, '', 'PEN', '120.00');
    throw new RuntimeException('Acepta asignar un inmueble de otra empresa.');
} catch (DomainException $e) {
    comprobar($e->getMessage() === 'El inmueble no existe o no pertenece a esta empresa.',
        'El rechazo de inmueble ajeno no es claro.');
}
foreach ([
    [1, '', 'Direccion', 'America/Lima'],
    [1, 'Nombre', '', 'America/Lima'],
    [1, 'Nombre', 'Direccion', 'Zona/Invalida'],
    [3, 'Nombre', 'Direccion', 'America/Lima'],
] as [$empresa, $nombre, $direccion, $zona]) {
    try {
        gestaloCrearInmueble($pdo, $empresa, $nombre, $direccion, $zona, '15:00', '11:00');
        throw new RuntimeException('Acepta datos de inmueble o empresa no validos.');
    } catch (InvalidArgumentException | DomainException $e) {
    }
}
try {
    gestaloListarInmuebles($pdo, 1, str_repeat('a', 101));
    throw new RuntimeException('Acepta un filtro de nombre demasiado largo.');
} catch (InvalidArgumentException $e) {
}

$listas = gestaloListasMenu(gestaloListarAlojamientos($pdo, 1), null, []);
comprobar(count($listas['disponibles']) === 1 && count($listas['ocupados']) === 1, 'La casa mixta no aparece en ambas listas.');
comprobar($listas['disponibles'][0][1][0][0] === 'Cuarto disponible', 'La lista disponible contiene un cuarto incorrecto.');
foreach (['disponibles', 'ocupados'] as $tipo) {
    comprobar(!empty($listas[$tipo][0][4]), 'El inmueble no tiene icono.');
    comprobar($listas[$tipo][0][1][0][4] === GESTALO_ICONO_CALENDARIO, 'El acceso al alojamiento no tiene el icono de calendario.');
}
comprobar(count($listas['disponibles'][0][1]) === 1 && count($listas['ocupados'][0][1]) === 1, 'Incluye cuartos deshabilitados, eliminados o de otra empresa.');
comprobar(str_contains($listas['ocupados'][0][1][0][2], 'calendario.php?id=2'), 'El acceso no apunta al calendario correcto.');
comprobar(gestaloBuscarAlojamiento($pdo, 1, 5) === null, 'Permite consultar un alojamiento de otra empresa.');
comprobar(gestaloBuscarAlojamiento($pdo, 1, 3) === null, 'Permite consultar un alojamiento deshabilitado.');

$pdo->exec("INSERT INTO reservas (idEstancia, idEmpresa, idAlojamiento, estado, previstoCheckIn, previstoCheckOut) VALUES
    (1, 1, 1, 'reservada', '2027-01-02 05:00:00', '2027-01-04 05:00:00'),
    (2, 1, 1, 'cancelada', '2027-01-05 05:00:00', '2027-01-06 05:00:00'),
    (3, 2, 1, 'reservada', '2027-01-07 05:00:00', '2027-01-08 05:00:00')");
$reservas = gestaloReservasCalendario($pdo, 1, 1, new DateTimeZone('America/Lima'));
comprobar($reservas === [['inicio' => '2027-01-02', 'fin' => '2027-01-04',
    'inicioUTC' => strtotime('2027-01-02 05:00:00 UTC'), 'finUTC' => strtotime('2027-01-04 05:00:00 UTC')]],
    'No respeta zona, empresa o estados de reserva.');
$pdo->exec("INSERT INTO reservas (idEstancia, idEmpresa, idAlojamiento, estado, checkIn, checkOut) VALUES (4, 1, 1, 'en curso', NULL, NULL)");
try {
    gestaloReservasCalendario($pdo, 1, 1, new DateTimeZone('America/Lima'));
    throw new RuntimeException('Acepta una reserva activa sin fechas.');
} catch (UnexpectedValueException $e) {
    comprobar(str_contains($e->getMessage(), 'fechas'), 'Error inesperado al validar fechas.');
}

gestaloCambiarHabilitadoInmueble($pdo, 1, 1, false);
comprobar((int) gestaloBuscarInmueble($pdo, 1, 1)['habilitado'] === 0,
    'No deshabilita el inmueble seleccionado.');
comprobar((int) gestaloBuscarInmueble($pdo, 2, 3)['habilitado'] === 1,
    'El cambio afecta a un inmueble de otra empresa.');
gestaloCambiarHabilitadoInmueble($pdo, 1, 1, true);
gestaloCambiarHabilitadoInmueble($pdo, 1, 1, true);
comprobar((int) gestaloBuscarInmueble($pdo, 1, 1)['habilitado'] === 1,
    'Habilitar o repetir la acción no conserva el estado solicitado.');
$pdo->exec('UPDATE inmuebles SET eliminado = 1 WHERE idInmueble = 2');
foreach ([[1, 3], [1, 999], [1, 2]] as [$empresaCambio, $inmuebleCambio]) {
    try {
        gestaloCambiarHabilitadoInmueble($pdo, $empresaCambio, $inmuebleCambio, false);
        throw new RuntimeException('Permite cambiar un inmueble ajeno, inexistente o eliminado.');
    } catch (DomainException $e) {
        comprobar((int) gestaloBuscarInmueble($pdo, 2, 3)['habilitado'] === 1,
            'El rechazo de un cambio afecta a otra empresa.');
    }
}
$estados = gestaloListarEstadosAlojamientos($pdo, 1);
comprobar(count($estados) === 4 && !in_array(4, array_column($estados, 'idAlojamiento'), true)
    && !in_array(6, array_column($estados, 'idAlojamiento'), true),
    'La tabla incluye eliminados, alojamientos de inmuebles eliminados o excluye deshabilitados.');
comprobar(gestaloBuscarInmueble($pdo, 1, 2) === null
    && !in_array(2, array_column(gestaloListarInmuebles($pdo, 1), 'idInmueble'), true)
    && gestaloListarInmuebles($pdo, 1, 'Casa deshabilitada') === [],
    'Permite cargar un inmueble eliminado, incluso usando filtros.');
comprobar(gestaloBuscarDatosAlojamiento($pdo, 1, 6) === null
    && gestaloBuscarDatosAlojamiento($pdo, 1, 4) === null
    && gestaloListarEstadosAlojamientos($pdo, 1, 'Cuarto eliminado') === []
    && gestaloListarEstadosAlojamientos($pdo, 1, '', '', 2) === [],
    'Permite cargar un alojamiento eliminado o de un inmueble eliminado.');
$filtrados = gestaloListarEstadosAlojamientos($pdo, 1, 'ocupado', 'Casa A');
comprobar(count($filtrados) === 1 && (int) $filtrados[0]['idAlojamiento'] === 2,
    'Los filtros de nombre e inmueble no se combinan correctamente.');
comprobar(count(gestaloListarEstadosAlojamientos($pdo, 2)) === 1,
    'La tabla de alojamientos no respeta la empresa seleccionada.');
gestaloCambiarHabilitadoAlojamiento($pdo, 1, 2, false);
$stmt = $pdo->query('SELECT habilitado, disponible FROM alojamientos WHERE idAlojamiento = 2');
comprobar($stmt->fetch(PDO::FETCH_ASSOC) === ['habilitado' => 0, 'disponible' => 0],
    'Deshabilitar no cambia el alojamiento correcto o modifica su disponibilidad.');
gestaloCambiarHabilitadoAlojamiento($pdo, 1, 2, true);
gestaloCambiarHabilitadoAlojamiento($pdo, 1, 2, true);
comprobar((int) $pdo->query('SELECT habilitado FROM alojamientos WHERE idAlojamiento = 2')->fetchColumn() === 1,
    'Habilitar o repetir la acción no conserva el estado solicitado.');
comprobar((int) $pdo->query('SELECT habilitado FROM alojamientos WHERE idAlojamiento = 1')->fetchColumn() === 1,
    'Cambiar una fila afecta a otro alojamiento de la empresa.');
foreach ([5, 999, 6] as $alojamientoCambio) {
    try {
        gestaloCambiarHabilitadoAlojamiento($pdo, 1, $alojamientoCambio, false);
        throw new RuntimeException('Permite cambiar un alojamiento ajeno, inexistente o eliminado.');
    } catch (DomainException $e) {
        comprobar((int) $pdo->query('SELECT habilitado FROM alojamientos WHERE idAlojamiento = 5')->fetchColumn() === 1,
            'El rechazo de una acción afecta a otra empresa.');
    }
}
try {
    gestaloListarEstadosAlojamientos($pdo, 1, str_repeat('a', 101));
    throw new RuntimeException('Acepta un filtro de alojamiento demasiado largo.');
} catch (InvalidArgumentException $e) {
}
$asignados = gestaloListarEstadosAlojamientos($pdo, 1, '', '', 1);
comprobar(array_column($asignados, 'idAlojamiento') === [3, 1, 2],
    'La tabla del inmueble no incluye sus alojamientos o mezcla asignaciones.');
comprobar(gestaloListarEstadosAlojamientos($pdo, 2, '', '', 1) === [],
    'La tabla del inmueble permite consultar alojamientos de otra empresa.');

$antes = gestaloBuscarInmueble($pdo, 1, $idInmueble);
foreach ([' CASA A ', 'Casa deshabilitada'] as $duplicado) {
    try {
        gestaloActualizarInmueble($pdo, 1, $idInmueble, $duplicado, 'No guardar', 'America/Lima', '15:00', '11:00');
        throw new RuntimeException('Editar permite duplicar un nombre existente o eliminado.');
    } catch (DomainException $e) {
        comprobar($e->getMessage() === 'Ese nombre de inmueble ya está en uso. Ingresa otro.',
            'Editar no informa el nombre duplicado.');
        comprobar(!$pdo->inTransaction() && gestaloBuscarInmueble($pdo, 1, $idInmueble) === $antes,
            'Rechazar el nombre duplicado modifica datos o deja abierta la transaccion.');
    }
}
gestaloActualizarInmueble($pdo, 1, $idInmueble, ' Casa nueva ', ' Nueva dirección ', 'Europe/Madrid', '15:00', '11:00');
comprobar(gestaloBuscarInmueble($pdo, 1, $idInmueble) === array_replace($antes, [
    'direccionInmueble' => 'Nueva dirección', 'zonaHoraria' => 'Europe/Madrid',
]), 'No permite conservar el nombre propio o no guarda los datos editados.');
$alojamientosAntes = $pdo->query('SELECT * FROM alojamientos ORDER BY idAlojamiento')->fetchAll(PDO::FETCH_ASSOC);
$otraEmpresaAntes = gestaloBuscarInmueble($pdo, 2, 3);
gestaloActualizarInmueble($pdo, 1, $idInmuebleInhabilitado, 'Otra empresa', 'Calle editada', 'America/Lima', '15:00', '11:00');
comprobar(gestaloBuscarInmueble($pdo, 1, $idInmuebleInhabilitado)['nombreInmueble'] === 'Otra empresa'
    && (int) gestaloBuscarInmueble($pdo, 1, $idInmuebleInhabilitado)['habilitado'] === 0
    && gestaloBuscarInmueble($pdo, 2, 3) === $otraEmpresaAntes
    && $pdo->query('SELECT * FROM alojamientos ORDER BY idAlojamiento')->fetchAll(PDO::FETCH_ASSOC) === $alojamientosAntes,
    'Editar mezcla empresas, altera estados/asignaciones o rechaza un nombre de otra empresa.');
foreach ([3, 999, 2] as $idRechazado) {
    try {
        gestaloActualizarInmueble($pdo, 1, $idRechazado, 'Intento', 'Dirección', 'America/Lima', '15:00', '11:00');
        throw new RuntimeException('Permite editar un inmueble ajeno, inexistente o eliminado.');
    } catch (DomainException $e) {
        comprobar(!$pdo->inTransaction(), 'Editar un inmueble no valido deja una transaccion abierta.');
    }
}
foreach ([
    ['', 'Dirección', 'America/Lima'],
    ['Nombre', '', 'America/Lima'],
    ['Nombre', 'Dirección', 'Zona/Invalida'],
    [str_repeat('á', 101), 'Dirección', 'America/Lima'],
    ['Nombre', str_repeat('a', 256), 'America/Lima'],
] as [$nombre, $direccion, $zona]) {
    $antes = gestaloBuscarInmueble($pdo, 1, $idInmueble);
    try {
        gestaloActualizarInmueble($pdo, 1, $idInmueble, $nombre, $direccion, $zona, '15:00', '11:00');
        throw new RuntimeException('Editar acepta campos vacios, largos o zona horaria invalida.');
    } catch (InvalidArgumentException $e) {
        comprobar(gestaloBuscarInmueble($pdo, 1, $idInmueble) === $antes,
            'La validacion fallida cambia los datos del inmueble.');
    }
}
$datosAlojamiento = gestaloBuscarDatosAlojamiento($pdo, 1, 3);
comprobar($datosAlojamiento !== null && (int) $datosAlojamiento['habilitado'] === 0,
    'La edicion no permite consultar un alojamiento deshabilitado.');
comprobar(gestaloBuscarDatosAlojamiento($pdo, 2, 3) === null,
    'La consulta de datos de alojamiento mezcla empresas.');
$otrosAntes = $pdo->query('SELECT * FROM alojamientos WHERE idAlojamiento <> 3 ORDER BY idAlojamiento')->fetchAll(PDO::FETCH_ASSOC);
$inmueblesAntes = $pdo->query('SELECT * FROM inmuebles ORDER BY idInmueble')->fetchAll(PDO::FETCH_ASSOC);
$descripcionEditada = str_repeat('á', 2500);
gestaloActualizarAlojamiento($pdo, 1, 3, $idInmuebleInhabilitado, ' Habitación editada ', false, false, ' ' . $descripcionEditada . ' ');
$datosEditados = gestaloBuscarDatosAlojamiento($pdo, 1, 3);
comprobar((int) $datosEditados['idInmueble'] === $idInmuebleInhabilitado
    && $datosEditados['nombreAlojamiento'] === 'Habitación editada'
    && $datosEditados['descripcion'] === $descripcionEditada
    && (int) $datosEditados['disponible'] === 0 && (int) $datosEditados['habilitado'] === 0
    && (int) $datosEditados['eliminado'] === 0,
    'Editar no guarda nombre, inmueble y casillas con sus valores correctos.');
comprobar(array_column(gestaloListarEstadosAlojamientos($pdo, 1, '', '', $idInmuebleInhabilitado), 'idAlojamiento') === [3]
    && !in_array(3, array_column(gestaloListarEstadosAlojamientos($pdo, 1, '', '', 1), 'idAlojamiento'), true),
    'La tabla no refleja el cambio de inmueble del alojamiento.');
gestaloActualizarAlojamiento($pdo, 1, 3, $idInmuebleInhabilitado, 'Habitación editada', false, false);
comprobar(gestaloBuscarDatosAlojamiento($pdo, 1, 3)['descripcion'] === $descripcionEditada,
    'Una llamada sin descripcion borra la informacion existente.');
gestaloActualizarAlojamiento($pdo, 1, 3, 1, 'Habitación editada', true, true, '');
$datosEditados = gestaloBuscarDatosAlojamiento($pdo, 1, 3);
comprobar((int) $datosEditados['disponible'] === 1 && (int) $datosEditados['habilitado'] === 1
    && (int) $datosEditados['idInmueble'] === 1,
    'Editar no restaura las casillas o falla al guardar sin cambios.');
comprobar($datosEditados['descripcion'] === '', 'No permite vaciar la descripcion opcional.');
comprobar($otrosAntes === $pdo->query('SELECT * FROM alojamientos WHERE idAlojamiento <> 3 ORDER BY idAlojamiento')->fetchAll(PDO::FETCH_ASSOC)
    && $inmueblesAntes === $pdo->query('SELECT * FROM inmuebles ORDER BY idInmueble')->fetchAll(PDO::FETCH_ASSOC),
    'Editar un alojamiento altera otras filas, empresas o inmuebles.');
$todosAntes = $pdo->query('SELECT * FROM alojamientos ORDER BY idAlojamiento')->fetchAll(PDO::FETCH_ASSOC);
try {
    gestaloActualizarAlojamiento($pdo, 1, 3, 1, 'No guardar', false, false, $descripcionEditada . 'á');
    throw new RuntimeException('Editar acepta una descripcion de mas de 2500 caracteres.');
} catch (InvalidArgumentException $e) {
    comprobar(!$pdo->inTransaction()
        && $todosAntes === $pdo->query('SELECT * FROM alojamientos ORDER BY idAlojamiento')->fetchAll(PDO::FETCH_ASSOC),
        'La descripcion invalida modifica datos o deja abierta la transaccion.');
}
foreach ([[5, 1], [6, 1], [999, 1], [3, 3], [3, 2], [3, 999]] as [$idEditar, $idDestino]) {
    try {
        gestaloActualizarAlojamiento($pdo, 1, $idEditar, $idDestino, 'No guardar', false, false);
        throw new RuntimeException('Editar acepta un alojamiento o inmueble ajeno, inexistente o eliminado.');
    } catch (DomainException $e) {
        comprobar(!$pdo->inTransaction()
            && $todosAntes === $pdo->query('SELECT * FROM alojamientos ORDER BY idAlojamiento')->fetchAll(PDO::FETCH_ASSOC),
            'El rechazo de la edicion cambia datos o deja abierta la transaccion.');
    }
}
foreach ([[3, 1, ''], [3, 1, str_repeat('á', 101)], [0, 1, 'Nombre'], [3, 0, 'Nombre']] as [$idEditar, $idDestino, $nombreEditar]) {
    try {
        gestaloActualizarAlojamiento($pdo, 1, $idEditar, $idDestino, $nombreEditar, true, true);
        throw new RuntimeException('Editar acepta campos vacios, largos o identificadores invalidos.');
    } catch (InvalidArgumentException $e) {
        comprobar($todosAntes === $pdo->query('SELECT * FROM alojamientos ORDER BY idAlojamiento')->fetchAll(PDO::FETCH_ASSOC),
            'La validacion fallida de alojamiento modifica datos.');
    }
}
$normal = gestaloCrearInmueble($pdo, 1, 'Normal para unidad', 'Calle', 'America/Lima', '15:00', '11:00');
$normalAlojamiento = gestaloCrearAlojamiento($pdo, 1, $normal, 'Cuarto normal', true, true, '', 'PEN', '120.00');
comprobar(gestaloBuscarDatosAlojamiento($pdo, 1, $normalAlojamiento)['descripcion'] === '',
    'Crear sin descripcion no conserva el valor vacio permitido.');
$descripcion = str_repeat('á', 2500);
$unidad = gestaloCrearInmueble($pdo, 1, 'Unidad completa', 'Calle', 'America/Lima', '15:00', '11:00', true, [
    'nombre' => ' Casa completa ', 'tipoMoneda' => 'PEN', 'precio' => '120.00', 'descripcion' => $descripcion, 'disponible' => false, 'habilitado' => false,
]);
$filas = gestaloListarEstadosAlojamientos($pdo, 1, '', '', $unidad);
comprobar((int) gestaloBuscarInmueble($pdo, 1, $unidad)['esAlojamiento'] === 1
    && count($filas) === 1 && $filas[0]['nombreAlojamiento'] === 'Unidad completa'
    && $filas[0]['descripcion'] === $descripcion && (int) $filas[0]['disponible'] === 0
    && (int) $filas[0]['habilitado'] === 0, 'No crea la unidad con un único alojamiento y sus datos.');
$idUnico = (int) $filas[0]['idAlojamiento'];
$antesUnidad = $pdo->query('SELECT * FROM alojamientos ORDER BY idAlojamiento')->fetchAll(PDO::FETCH_ASSOC);
foreach ([
    fn() => gestaloCrearAlojamiento($pdo, 1, $unidad, 'Segundo', true, true, '', 'PEN', '120.00'),
    fn() => gestaloActualizarAlojamiento($pdo, 1, $idUnico, $normal, 'Trasladado', true, true),
    fn() => gestaloActualizarAlojamiento($pdo, 1, $normalAlojamiento, $unidad, 'Añadido', true, true),
] as $accion) {
    try {
        $accion();
        throw new RuntimeException('Permite separar o ampliar la unidad.');
    } catch (DomainException $e) {
        comprobar(!$pdo->inTransaction()
            && $antesUnidad === $pdo->query('SELECT * FROM alojamientos ORDER BY idAlojamiento')->fetchAll(PDO::FETCH_ASSOC),
            'El rechazo de la asignacion modifica los alojamientos.');
    }
}
gestaloActualizarAlojamiento($pdo, 1, $idUnico, $unidad, 'Unidad completa', true, false);
comprobar(gestaloBuscarDatosAlojamiento($pdo, 1, $idUnico)['descripcion'] === $descripcion,
    'Editar la unidad en el mismo inmueble pierde su descripcion.');
try {
    gestaloActualizarAlojamiento($pdo, 1, $idUnico, $unidad, 'Nombre distinto', true, false);
    throw new RuntimeException('Permite renombrar el alojamiento unico por separado.');
} catch (DomainException $e) {
    comprobar(gestaloBuscarDatosAlojamiento($pdo, 1, $idUnico)['nombreAlojamiento'] === 'Unidad completa',
        'El rechazo de un nombre distinto modifica el alojamiento.');
}
$antesInmuebles = (int) $pdo->query('SELECT COUNT(*) FROM inmuebles')->fetchColumn();
$edicion = ['nombre' => 'Unidad conjunta editada', 'tipoMoneda' => 'PEN', 'precio' => '120.00', 'descripcion' => 'Nueva descripcion',
    'disponible' => false, 'habilitado' => true];
$confirmados = gestaloDatosEdicionInmueble($pdo, 1, $unidad);
gestaloActualizarInmueble($pdo, 1, $unidad, 'Inmueble editado', 'Nueva calle', 'Europe/Madrid', '15:00', '11:00', $edicion, $confirmados);
$actualizada = gestaloDatosEdicionInmueble($pdo, 1, $unidad);
comprobar($actualizada['inmueble']['nombreInmueble'] === 'Inmueble editado'
    && $actualizada['alojamiento']['nombreAlojamiento'] === 'Inmueble editado'
    && (int) $actualizada['inmueble']['esAlojamiento'] === 1
    && (int) $actualizada['alojamiento']['idAlojamiento'] === $idUnico
    && $actualizada['alojamiento']['descripcion'] === 'Nueva descripcion'
    && (int) $actualizada['alojamiento']['disponible'] === 0
    && (int) $actualizada['alojamiento']['habilitado'] === 1,
    'La edicion conjunta no actualiza ambos registros conservando su tipo y asignacion.');
$pdo->exec("UPDATE alojamientos SET descripcion = 'Cambio concurrente' WHERE idAlojamiento = $idUnico");
$concurrente = gestaloDatosEdicionInmueble($pdo, 1, $unidad);
try {
    gestaloActualizarInmueble($pdo, 1, $unidad, 'No guardar', 'Calle', 'America/Lima', '15:00', '11:00', $edicion, $actualizada);
    throw new RuntimeException('Sobrescribe un cambio posterior a la confirmacion.');
} catch (DomainException $e) {
    comprobar($concurrente === gestaloDatosEdicionInmueble($pdo, 1, $unidad),
        'El rechazo por concurrencia modifica la unidad.');
}
$pdo->exec("CREATE TRIGGER fallar_edicion BEFORE UPDATE ON alojamientos FOR EACH ROW
    BEGIN IF NEW.nombreAlojamiento = 'Falla edicion' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Fallo de edicion'; END IF; END");
try {
    gestaloActualizarInmueble($pdo, 1, $unidad, 'Falla edicion', 'Calle', 'America/Lima', '15:00', '11:00',
        array_replace($edicion, ['nombre' => 'Falla edicion']), $concurrente);
    throw new RuntimeException('No fuerza el fallo de la edicion del alojamiento.');
} catch (PDOException $e) {
    comprobar(!$pdo->inTransaction() && $concurrente === gestaloDatosEdicionInmueble($pdo, 1, $unidad),
        'Un fallo del alojamiento deja guardado el inmueble.');
}
$antesAlojamientos = (int) $pdo->query('SELECT COUNT(*) FROM alojamientos')->fetchColumn();
try {
    gestaloCrearInmueble($pdo, 1, 'Descripcion invalida', 'Calle', 'America/Lima', '15:00', '11:00', true, [
        'nombre' => 'Unidad', 'tipoMoneda' => 'PEN', 'precio' => '120.00', 'descripcion' => $descripcion . 'á', 'disponible' => true, 'habilitado' => true,
    ]);
    throw new RuntimeException('Acepta mas de 2500 caracteres en la descripcion.');
} catch (InvalidArgumentException $e) {
    comprobar((int) $pdo->query('SELECT COUNT(*) FROM inmuebles')->fetchColumn() === $antesInmuebles,
        'La descripcion invalida crea un inmueble.');
}
$pdo->exec("CREATE TRIGGER fallar_unidad BEFORE INSERT ON alojamientos FOR EACH ROW
    BEGIN IF NEW.nombreAlojamiento = 'Falla unidad' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Fallo de prueba'; END IF; END");
try {
    gestaloCrearInmueble($pdo, 1, 'Falla unidad', 'Calle', 'America/Lima', '15:00', '11:00', true, [
        'nombre' => 'Falla unidad', 'tipoMoneda' => 'PEN', 'precio' => '120.00', 'descripcion' => '', 'disponible' => true, 'habilitado' => true,
    ]);
    throw new RuntimeException('No se fuerza el fallo del alojamiento.');
} catch (PDOException $e) {
    comprobar(!$pdo->inTransaction()
        && (int) $pdo->query('SELECT COUNT(*) FROM inmuebles')->fetchColumn() === $antesInmuebles
        && (int) $pdo->query('SELECT COUNT(*) FROM alojamientos')->fetchColumn() === $antesAlojamientos,
        'Un fallo del alojamiento deja creado el inmueble o una transaccion abierta.');
}
foreach (['-0.01', '1.001', '100000000000', '1e2', '', 'NaN'] as $precioInvalido) {
    $cambios = instantaneaPrueba($pdo);
    try {
        gestaloCrearAlojamiento($pdo, 1, $normal, 'No guardar tarifa', true, true, '', 'PEN', $precioInvalido);
        throw new RuntimeException('Acepta un precio invalido: ' . $precioInvalido);
    } catch (InvalidArgumentException $e) {
        comprobar(!$pdo->inTransaction() && instantaneaPrueba($pdo) === $cambios,
            'El precio invalido modifica datos.');
    }
}
$estadoTarifa = gestaloDatosEdicionInmueble($pdo, 1, $unidad);
$unicoTarifa = $estadoTarifa['alojamiento'];
gestaloActualizarInmueble($pdo, 1, $unidad, $estadoTarifa['inmueble']['nombreInmueble'],
    $estadoTarifa['inmueble']['direccionInmueble'], $estadoTarifa['inmueble']['zonaHoraria'], '15:00', '11:00', [
        'nombre' => $unicoTarifa['nombreAlojamiento'], 'descripcion' => $unicoTarifa['descripcion'],
        'disponible' => (bool) $unicoTarifa['disponible'], 'habilitado' => (bool) $unicoTarifa['habilitado'],
        'tipoMoneda' => 'USD', 'precio' => '99999999999.99',
    ], $estadoTarifa);
$unicoTarifa = gestaloDatosEdicionInmueble($pdo, 1, $unidad)['alojamiento'];
comprobar($unicoTarifa['tipoMoneda'] === 'USD' && $unicoTarifa['precio'] === '99999999999.99',
    'Editar el inmueble no conserva moneda y precio maximo con precision exacta.');
gestaloActualizarAlojamiento($pdo, 1, $normalAlojamiento, $normal, 'Cuarto normal', true, true, '', 'JPY', '0');
$tarifaCero = gestaloBuscarDatosAlojamiento($pdo, 1, $normalAlojamiento);
comprobar($tarifaCero['tipoMoneda'] === 'JPY' && $tarifaCero['precio'] === '0.00',
    'Editar alojamiento no admite precio cero con la moneda seleccionada.');
echo "Pruebas de consultas y aislamiento: correctas.\n";
