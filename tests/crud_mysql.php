<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/eliminaciones.php';
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/plataformas.php';

$puerto = filter_var(getenv('GESTALO_TEST_MYSQL_PORT'), FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => 65535],
]);
$base = getenv('GESTALO_TEST_MYSQL_DB');
$usuario = getenv('GESTALO_TEST_MYSQL_USER');
$password = getenv('GESTALO_TEST_MYSQL_PASS');
if ($puerto === false || !is_string($base) || !preg_match('/\Agestalo_test_[a-f0-9]+\z/', $base)
    || !is_string($usuario) || $usuario === '' || !is_string($password) || $password === '') {
    throw new RuntimeException('Configura una base MySQL aislada gestalo_test_ para ejecutar esta prueba.');
}
$dsn = 'mysql:host=127.0.0.1;port=' . $puerto . ';dbname=' . $base . ';charset=utf8mb4';
$opciones = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false];
$pdo = new PDO($dsn, $usuario, $password, $opciones);

function verificarCrudMysql(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

foreach ([
    'SELECT * FROM inmuebles',
    "INSERT INTO inmuebles (idEmpresa, nombreInmueble, direccionInmueble, zonaHoraria) VALUES (1, 'Directo', 'Calle', 'America/Lima')",
    'UPDATE inmuebles SET habilitado = 0 WHERE idEmpresa = 1',
    'DELETE FROM inmuebles WHERE idEmpresa = 1',
    'SELECT * FROM alojamientos',
    "INSERT INTO alojamientos (idEmpresa, idInmueble, nombreAlojamiento, tipoMoneda, precio) VALUES (1, 1, 'Directo', 'PEN', 1)",
    'UPDATE alojamientos SET habilitado = 0 WHERE idEmpresa = 1',
    'DELETE FROM alojamientos WHERE idEmpresa = 1',
    'SELECT * FROM empresas',
    'UPDATE empresas SET idEmpresa = 1 WHERE idEmpresa = 1',
    'SELECT * FROM plataformas',
    'SELECT * FROM empresas_plataformas',
    'UPDATE empresas_plataformas SET habilitado = 0 WHERE idEmpresa = 1',
    'SELECT * FROM empresas_plataformas_configuracion',
] as $sql) {
    try {
        $pdo->exec($sql);
        throw new RuntimeException('La cuenta de prueba tiene acceso directo a una tabla.');
    } catch (PDOException $e) {
        verificarCrudMysql((int) ($e->errorInfo[1] ?? 0) === 1142, 'Error inesperado al comprobar permisos.');
    }
}
verificarCrudMysql(gestaloModuloHabilitado($pdo, 1), 'No consulta la habilitacion mediante la vista.');
$catalogo = gestaloListarPlataformas($pdo, 1);
verificarCrudMysql(count($catalogo) >= 2, 'Faltan plataformas para la prueba.');
$elegidas = [(string) $catalogo[0]['idPlataforma'], (string) $catalogo[1]['idPlataforma']];
gestaloGuardarPlataformas($pdo, 1, $elegidas, $catalogo);
$guardadas = gestaloListarPlataformas($pdo, 1);
verificarCrudMysql($guardadas[0]['habilitado'] === 1 && $guardadas[1]['habilitado'] === 1,
    'No guarda plataformas mediante las vistas y procedimientos.');
$idPlataforma = (int) $guardadas[0]['idPlataforma'];
$configuracion = ['modalidadCobro' => 'suscripcion', 'monto' => '15.00', 'moneda' => 'PEN',
    'frecuenciaCobro' => 'mensual', 'vigenteDesde' => '2026-01-01'];
$antesConfiguracion = gestaloDatosConfiguracionPlataforma($pdo, 1, $idPlataforma);
gestaloGuardarConfiguracionPlataforma($pdo, 1, $idPlataforma, $configuracion, $antesConfiguracion);
$configurada = gestaloDatosConfiguracionPlataforma($pdo, 1, $idPlataforma);
verificarCrudMysql($configurada['configuracion']['frecuenciaCobro'] === 'mensual',
    'No guarda la configuración mediante vistas con la cuenta limitada.');
gestaloGuardarConfiguracionPlataforma($pdo, 1, $idPlataforma, ['modalidadCobro' => 'gratuito'], $configurada);
verificarCrudMysql(gestaloDatosConfiguracionPlataforma($pdo, 1, $idPlataforma)['configuracion']['frecuenciaCobro'] === null,
    'No actualiza la configuración mediante la vista.');
gestaloGuardarPlataformas($pdo, 1, [], $guardadas);
verificarCrudMysql(gestaloListarPlataformas($pdo, 1)[0]['habilitado'] === 0,
    'No desmarca plataformas con la cuenta limitada.');

$origen = gestaloCrearInmueble($pdo, 1, 'Casa prueba', 'Calle 1', 'America/Lima', '15:00', '11:00');
$destino = gestaloCrearInmueble($pdo, 1, 'Casa destino', 'Calle 2', 'America/Lima', '15:00', '11:00');
$alojamiento = gestaloCrearAlojamiento($pdo, 1, $origen, 'Cuarto', true, true, '', 'PEN', '100.00');
verificarCrudMysql($origen > 0 && $alojamiento > 0, 'No devuelve los identificadores creados por las vistas.');
verificarCrudMysql(count(gestaloListarInmuebles($pdo, 1)) === 2, 'No lista los inmuebles de la empresa.');
verificarCrudMysql(count(gestaloListarInmueblesNoEliminados($pdo, 1)) === 2
    && count(gestaloListarEstadosAlojamientos($pdo, 1)) === 1
    && count(gestaloListarAlojamientos($pdo, 1)) === 1, 'No lista inmuebles o alojamientos mediante las vistas.');
verificarCrudMysql(gestaloBuscarInmueble($pdo, 2, $origen) === null, 'Expone inmuebles de otra empresa.');

$confirmados = gestaloDatosEdicionInmueble($pdo, 1, $origen);
gestaloActualizarInmueble($pdo, 1, $origen, 'Casa editada', 'Calle 3', 'America/Lima', '15:00', '11:00', null, $confirmados);
gestaloCambiarHabilitadoInmueble($pdo, 1, $origen, false);
gestaloCambiarHabilitadoInmueble($pdo, 1, $origen, false);
verificarCrudMysql((int) gestaloBuscarInmueble($pdo, 1, $origen)['habilitado'] === 0, 'No cambia el estado del inmueble.');
gestaloActualizarAlojamiento($pdo, 1, $alojamiento, $destino, 'Cuarto editado', true, false, 'Descripcion', 'USD', '12.30');
gestaloCambiarHabilitadoAlojamiento($pdo, 1, $alojamiento, true);
gestaloCambiarHabilitadoAlojamiento($pdo, 1, $alojamiento, true);
$datos = gestaloBuscarDatosAlojamiento($pdo, 1, $alojamiento);
verificarCrudMysql($datos !== null && (int) $datos['idInmueble'] === $destino
    && $datos['precio'] === '12.30' && (int) $datos['habilitado'] === 1,
    'No actualiza el alojamiento mediante la vista.');

$preparados = gestaloPrepararEliminacionAlojamiento($pdo, 1, $destino, $alojamiento);
gestaloEliminarAlojamiento($pdo, 1, $destino, $alojamiento, $preparados);
verificarCrudMysql(gestaloBuscarDatosAlojamiento($pdo, 1, $alojamiento) === null, 'No elimina logicamente el alojamiento.');
gestaloEliminarInmueble($pdo, 1, $origen, 'solo');
verificarCrudMysql(gestaloBuscarInmueble($pdo, 1, $origen) === null, 'No elimina logicamente el inmueble.');

$unidadDatos = ['nombre' => 'Alojamiento completo', 'descripcion' => '', 'tipoMoneda' => 'PEN',
    'precio' => '25.00', 'disponible' => true, 'habilitado' => true];
$unidad = gestaloCrearInmueble($pdo, 1, 'Unidad completa', 'Calle 4', 'America/Lima', '15:00', '11:00', true, $unidadDatos);
$unidadAntes = gestaloDatosEdicionInmueble($pdo, 1, $unidad);
$unidadDatos['nombre'] = 'Unidad editada';
gestaloActualizarInmueble($pdo, 1, $unidad, 'Unidad actualizada', 'Calle 5', 'America/Lima', '15:00', '11:00', $unidadDatos, $unidadAntes);
$unidadActual = gestaloDatosEdicionInmueble($pdo, 1, $unidad);
verificarCrudMysql($unidadActual['alojamiento']['nombreAlojamiento'] === 'Unidad actualizada',
    'No actualiza conjuntamente el inmueble y su alojamiento.');
gestaloEliminarInmueble($pdo, 1, $unidad, 'todos', null, gestaloPrepararEliminacionInmueble($pdo, 1, $unidad, 'todos'));
verificarCrudMysql(gestaloBuscarDatosAlojamiento($pdo, 1, (int) $unidadActual['alojamiento']['idAlojamiento']) === null,
    'No elimina conjuntamente el inmueble y su alojamiento.');

$pdo->beginTransaction();
gestaloBloquearEmpresa($pdo, 1);
$otra = new PDO($dsn, $usuario, $password, $opciones);
$otra->exec('SET innodb_lock_wait_timeout = 1');
$otra->beginTransaction();
try {
    gestaloBloquearEmpresa($otra, 1);
    throw new RuntimeException('El procedimiento no mantiene el bloqueo de la empresa.');
} catch (PDOException $e) {
    verificarCrudMysql((int) ($e->errorInfo[1] ?? 0) === 1205, 'Error inesperado al comprobar el bloqueo.');
} finally {
    $otra->rollBack();
    $pdo->rollBack();
}

echo "CRUD, permisos y bloqueo con MySQL: correctos.\n";
