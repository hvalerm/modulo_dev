<?php
require_once __DIR__ . '/mysql_prueba.php';

function comprobarMigracion(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

function ejecutarMigracion(PDO $pdo, string $archivo): void
{
    $sql = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Nucleo/util/' . $archivo);
    if ($sql === false) {
        throw new RuntimeException('No se pudo leer la migración ' . $archivo);
    }
    $sql = preg_replace('/^[ \t]*--[^\r\n]*(?:\r?\n|$)/m', '', $sql);
    foreach (explode(';', $sql) as $sentencia) {
        if (trim($sentencia) !== '') {
            $pdo->exec($sentencia);
        }
    }
}

$pdo = crearBaseTemporalPrueba(true);
$pdo->exec("CREATE TABLE inmuebles (
    idInmueble INT PRIMARY KEY, idEmpresa INT NOT NULL, nombreInmueble VARCHAR(100) NOT NULL,
    direccionInmueble VARCHAR(255) NOT NULL, zonaHoraria VARCHAR(64) NOT NULL,
    habilitado BOOLEAN NOT NULL DEFAULT 1, esAlojamiento BOOLEAN NOT NULL DEFAULT 0,
    eliminado BOOLEAN NOT NULL DEFAULT 0, fechaEliminacion DATETIME(6) NULL,
    UNIQUE KEY uq_inmuebles_empresa_id (idEmpresa, idInmueble)
) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE reservas (
    idEstancia INT PRIMARY KEY, idEmpresa INT NOT NULL, idAlojamiento INT NOT NULL,
    idHuespedTitular INT NOT NULL, previstoCheckIn DATETIME NULL, previstoCheckOut DATETIME NULL,
    checkIn DATETIME NULL, checkOut DATETIME NULL,
    estado ENUM('reservada','en curso','finalizada','cancelada','anulada') NOT NULL DEFAULT 'reservada',
    UNIQUE KEY uq_reservas_empresa_id (idEmpresa, idEstancia)
) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE logs_gestalo (
    idLog BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, idEmpresa INT, entidad VARCHAR(40),
    operacion ENUM('INSERT','UPDATE','DELETE'), datosAnteriores JSON, datosNuevos JSON
) ENGINE=InnoDB");
$pdo->exec('CREATE VIEW vw_gestalo_inmuebles AS SELECT * FROM inmuebles');
$pdo->exec('CREATE VIEW vw_gestalo_estancias AS SELECT * FROM reservas');
foreach (['inmuebles', 'reservas'] as $tabla) {
    foreach (['insert' => 'INSERT', 'update' => 'UPDATE', 'delete' => 'DELETE'] as $sufijo => $operacion) {
        $pdo->exec("CREATE TRIGGER trg_{$tabla}_{$sufijo} AFTER {$operacion} ON {$tabla}
            FOR EACH ROW INSERT INTO logs_gestalo (entidad, operacion) VALUES ('{$tabla}', '{$operacion}')");
    }
}
foreach ([
    'Migraciones/Propiedades/actualizar_horarios_inmuebles.sql',
    'Migraciones/Reservas/actualizar_reservas_importes.sql',
    'actualizar_reservas_noches.sql',
] as $migracion) {
    ejecutarMigracion($pdo, $migracion);
}
$pdo->exec("INSERT INTO vw_gestalo_inmuebles
    (idInmueble,idEmpresa,nombreInmueble,direccionInmueble,zonaHoraria,horaEntrada,horaSalida,habilitado,esAlojamiento,eliminado)
    VALUES (1,1,'Casa','Calle','America/Lima','15:00:00','11:00:00',1,0,0)");
$pdo->exec("INSERT INTO vw_gestalo_estancias
    (idEstancia,idEmpresa,idAlojamiento,idHuespedTitular,previstoCheckIn,previstoCheckOut,precioNoche,monedaReserva,totalReserva,estado)
    VALUES (1,1,1,1,'2027-01-01 20:00:00','2027-01-03 16:00:00',10.00,'PEN',20.00,'reservada')");
$pdo->exec("INSERT INTO vw_gestalo_estancias_noches VALUES (1,1,'2027-01-01',10.00),(1,1,'2027-01-02',10.00)");
$pdo->exec("DELETE FROM vw_gestalo_estancias_noches WHERE idEmpresa=1 AND idEstancia=1 AND fecha='2027-01-02'");
$pdo->exec("UPDATE vw_gestalo_estancias SET totalReserva=10.00 WHERE idEmpresa=1 AND idEstancia=1");
$pdo->exec("UPDATE vw_gestalo_estancias SET estado='cancelada', modalidadCancelacion='porcentaje',
    valorCancelacion=12.50, montoCancelacion=1.25, estadoCobroCancelacion='pendiente' WHERE idEmpresa=1 AND idEstancia=1");
comprobarMigracion((int) $pdo->query("SELECT COUNT(*) FROM logs_gestalo WHERE entidad='reservas_noches'")->fetchColumn() === 3,
    'Los cambios de noches no quedan en auditoría.');
$base = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
$usuario = 'gestalo_t_' . bin2hex(random_bytes(5));
$clave = bin2hex(random_bytes(24));
$pdo->exec("CREATE USER '$usuario'@'localhost' IDENTIFIED BY '$clave'");
register_shutdown_function(static function () use ($pdo, $usuario): void {
    try {
        $pdo->exec("DROP USER '$usuario'@'localhost'");
    } catch (PDOException $e) {
        error_log('GESTALO: no se pudo retirar el usuario temporal de prueba: ' . $e->getMessage());
    }
});
$pdo->exec("GRANT SELECT, INSERT, DELETE ON `$base`.vw_gestalo_estancias_noches TO '$usuario'@'localhost'");
$limitada = new PDO('mysql:host=127.0.0.1;port=' . getenv('GESTALO_TEST_DB_PORT') . ';dbname=' . $base,
    $usuario, $clave, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$limitada->beginTransaction();
$limitada->query('SELECT fecha FROM vw_gestalo_estancias_noches WHERE idEmpresa=1 AND idEstancia=1 FOR UPDATE')->fetchAll();
$limitada->exec("INSERT INTO vw_gestalo_estancias_noches VALUES (1,1,'2027-01-03',10)");
$limitada->exec("DELETE FROM vw_gestalo_estancias_noches WHERE idEmpresa=1 AND idEstancia=1 AND fecha='2027-01-03'");
$limitada->commit();
try {
    $limitada->query('SELECT * FROM reservas_noches');
    throw new RuntimeException('La cuenta limitada accede directamente a la tabla.');
} catch (PDOException $e) {
    comprobarMigracion((string) $e->getCode() === '42000', 'Error inesperado en los permisos de tabla.');
}
foreach ([
    "UPDATE vw_gestalo_inmuebles SET horaEntrada='15:00:01' WHERE idInmueble=1",
    "UPDATE vw_gestalo_estancias SET montoCancelacion=2 WHERE idEstancia=1",
    "INSERT INTO vw_gestalo_estancias_noches VALUES (2,1,'2027-01-04',10)",
    "INSERT INTO vw_gestalo_estancias_noches VALUES (1,1,'2027-01-04',-1)",
] as $sql) {
    try {
        $pdo->exec($sql);
        throw new RuntimeException('La migración aceptó datos inválidos.');
    } catch (PDOException $e) {
        comprobarMigracion(in_array((string) $e->getCode(), ['23000', 'HY000'], true),
            'Error inesperado al validar una restricción.');
    }
}
echo "Migraciones MySQL aisladas: OK\n";
