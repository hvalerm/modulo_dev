<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/estancias.php';

function comprobarEstancia(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

function probarConsultasEstancias(PDO $pdo): void
{
    $pdo->exec("INSERT INTO estancias (idEstancia, idEmpresa, idAlojamiento, idHuespedTitular, previstoCheckIn, previstoCheckOut, estado)
        VALUES (1, 1, 999, 999, '2027-01-02 05:00:00', '2027-01-04 05:00:00', 'reservada'),
               (2, 2, 999, 999, '2027-01-03 05:00:00', '2027-01-05 05:00:00', 'reservada')");
    $listado = gestaloListarEstancias($pdo, 1);
    $detalle = gestaloBuscarEstancia($pdo, 1, 1);
    comprobarEstancia(count($listado) === 1 && (int) $listado[0]['idEstancia'] === 1, 'El listado no limita las estancias a la empresa.');
    foreach ([$listado[0], $detalle] as $fila) {
        comprobarEstancia(is_array($fila), 'No se encontró la estancia.');
        comprobarEstancia($fila['nombreAlojamiento'] === 'Alojamiento no disponible', 'El nombre alternativo no es correcto.');
        comprobarEstancia($fila['nombres'] === '' && $fila['apellidos'] === '', 'Los datos alternativos del huésped no son correctos.');
    }
    comprobarEstancia(gestaloBuscarEstancia($pdo, 1, 2) === null, 'La búsqueda permite acceder a otra empresa.');
}

$sqlite = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$sqlite->exec('CREATE TABLE estancias (idEstancia INTEGER, idEmpresa INTEGER, idAlojamiento INTEGER, idHuespedTitular INTEGER, previstoCheckIn TEXT, previstoCheckOut TEXT, checkIn TEXT, checkOut TEXT, estado TEXT, precioNoche TEXT, monedaReserva TEXT, totalReserva TEXT, modalidadCancelacion TEXT, valorCancelacion TEXT, montoCancelacion TEXT, estadoCobroCancelacion TEXT, "Alojamiento no disponible" TEXT DEFAULT \'incorrecto\', "" TEXT DEFAULT \'incorrecto\')');
$sqlite->exec('CREATE VIEW vw_gestalo_estancias AS SELECT * FROM estancias');
$sqlite->exec('CREATE TABLE vw_gestalo_alojamientos (idEmpresa INTEGER, idAlojamiento INTEGER, idInmueble INTEGER, nombreAlojamiento TEXT, eliminado INTEGER)');
$sqlite->exec('CREATE TABLE vw_gestalo_inmuebles (idEmpresa INTEGER, idInmueble INTEGER, nombreInmueble TEXT, zonaHoraria TEXT, eliminado INTEGER)');
$sqlite->exec('CREATE TABLE vw_gestalo_huespedes (idEmpresa INTEGER, idHuesped INTEGER, nombres TEXT, apellidos TEXT)');
probarConsultasEstancias($sqlite);
$sqlite->exec("INSERT INTO vw_gestalo_alojamientos VALUES (1, 999, 9, 'Casa Azul', 0)");
$sqlite->exec("INSERT INTO vw_gestalo_inmuebles VALUES (1, 9, 'Casa', 'America/Lima', 0)");
$sqlite->exec("INSERT INTO vw_gestalo_huespedes VALUES (999, 1, 'Ana', 'Perez')");
$sqlite->exec("INSERT INTO estancias
    (idEstancia, idEmpresa, idAlojamiento, idHuespedTitular, previstoCheckIn, previstoCheckOut, checkIn, checkOut, estado)
    VALUES (3, 1, 999, 999, '2027-01-03 10:00:00', '2027-01-03 18:00:00', '2027-01-03 10:00:00', '2027-01-03 18:00:00', 'en curso'),
           (4, 1, 999, 999, '2027-01-01 05:00:00', '2027-01-02 20:00:00', '2027-01-01 05:00:00', '2027-01-02 23:00:00', 'finalizada'),
           (5, 1, 999, 999, '2027-01-04 05:00:00', NULL, NULL, NULL, 'reservada')");
$ahoraListado = new DateTimeImmutable('2027-01-03 12:00:00', new DateTimeZone('UTC'));
$paginaUno = gestaloListarEstanciasPaginadas($sqlite, 1, ['vista' => 'todas', 'pagina' => '1'], 2, $ahoraListado);
$paginaDos = gestaloListarEstanciasPaginadas($sqlite, 1, ['vista' => 'todas', 'pagina' => '2'], 2, $ahoraListado);
comprobarEstancia($paginaUno['total'] === 4 && count($paginaUno['estancias']) === 2
    && $paginaUno['pagina'] === 1 && count($paginaDos['estancias']) === 2,
    'La paginación no devuelve todos los resultados en páginas separadas.');
$filtradas = gestaloListarEstanciasPaginadas(
    $sqlite,
    1,
    ['vista' => 'todas', 'buscar' => 'Casa', 'estado' => 'reservada'],
    25,
    $ahoraListado
);
comprobarEstancia($filtradas['total'] === 2, 'La búsqueda y el estado no se aplican antes de paginar.');
$ingresoLocal = gestaloListarEstanciasPaginadas(
    $sqlite,
    1,
    ['vista' => 'todas', 'desde' => '2027-01-02', 'hasta' => '2027-01-02'],
    25,
    $ahoraListado
);
comprobarEstancia($ingresoLocal['total'] === 1 && (int) $ingresoLocal['estancias'][0]['idEstancia'] === 1,
    'El filtro de ingreso no respeta el día local del inmueble.');
$sqlite->exec("INSERT INTO vw_gestalo_alojamientos VALUES (1, 1000, 10, 'Casa Isla', 0)");
$sqlite->exec("INSERT INTO vw_gestalo_inmuebles VALUES (1, 10, 'Isla', 'Pacific/Apia', 0)");
$sqlite->exec("INSERT INTO vw_gestalo_huespedes VALUES (1000, 1, 'Kai', 'Lani')");
$sqlite->exec("INSERT INTO estancias
    (idEstancia, idEmpresa, idAlojamiento, idHuespedTitular, previstoCheckIn, previstoCheckOut, estado)
    VALUES (6, 1, 1000, 1000, '2011-12-30 10:00:00', '2027-02-01 10:00:00', 'reservada')");
$diaLocalInexistente = gestaloListarEstanciasPaginadas(
    $sqlite,
    1,
    ['vista' => 'todas', 'desde' => '2011-12-30', 'hasta' => '2011-12-30'],
    25,
    $ahoraListado
);
comprobarEstancia($diaLocalInexistente['total'] === 0,
    'El filtro de fecha incluye registros del día siguiente cuando un día civil no existió en la zona horaria.');
$actualesListado = gestaloListarEstanciasPaginadas(
    $sqlite,
    1,
    ['vista' => 'actuales'],
    25,
    $ahoraListado
);
comprobarEstancia($actualesListado['total'] === 1 && (int) $actualesListado['estancias'][0]['idEstancia'] === 3,
    'La pestaña Actuales no conserva el intervalo confirmado.');
$anterioresListado = gestaloListarEstanciasPaginadas(
    $sqlite,
    1,
    ['vista' => 'anteriores'],
    25,
    $ahoraListado
);
comprobarEstancia($anterioresListado['total'] === 1 && $anterioresListado['sinSalida'] === 1
    && (int) $anterioresListado['estancias'][0]['idEstancia'] === 4,
    'La pestaña Anteriores no clasifica salidas reales/previsibles y estancias sin salida.');

$error = new PDOException('Unknown column');
$error->errorInfo = ['42S22', 1054, 'Unknown column'];
$mensaje = gestaloMensajeErrorInterfazEstancias($error);
comprobarEstancia(!str_contains($mensaje, 'desactualizada') && !str_contains($mensaje, '.sql'), 'El error 1054 atribuye una causa no verificada.');

if (getenv('GESTALO_TEST_DB_PORT') && getenv('GESTALO_TEST_DB_USER') && getenv('GESTALO_TEST_DB_PASS')) {
    require_once __DIR__ . '/mysql_prueba.php';
    $mysql = crearBaseTemporalPrueba();
    $mysql->exec("SET SESSION sql_mode = 'ANSI_QUOTES'");
    probarConsultasEstancias($mysql);
    echo "Estancias MySQL con ANSI_QUOTES: OK\n";
} else {
    echo "Estancias MySQL con ANSI_QUOTES: omitidas (falta configurar MySQL de prueba).\n";
}
echo "Estancias SQLite y diagnóstico: OK\n";
