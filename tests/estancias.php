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
