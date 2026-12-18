<?php
function crearBaseTemporalPrueba(bool $sinEstructura = false): PDO
{
    $puerto = filter_var(getenv('GESTALO_TEST_DB_PORT'), FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 65535],
    ]);
    $usuario = getenv('GESTALO_TEST_DB_USER');
    $password = getenv('GESTALO_TEST_DB_PASS');
    if ($puerto === false || $usuario === false || $usuario === '' || $password === false || $password === '') {
        throw new RuntimeException('Configura GESTALO_TEST_DB_PORT, GESTALO_TEST_DB_USER y GESTALO_TEST_DB_PASS para MySQL de prueba.');
    }
    $pdo = new PDO('mysql:host=127.0.0.1;port=' . $puerto . ';charset=utf8mb4', $usuario, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $base = 'gestalo_test_fixture_' . bin2hex(random_bytes(12));
    $pdo->exec('CREATE DATABASE `' . $base . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci');
    register_shutdown_function(static function () use ($pdo, $base): void {
        try {
            $pdo->exec('DROP DATABASE `' . $base . '`');
        } catch (PDOException $e) {
            error_log('GESTALO: no se pudo retirar la base temporal ' . $base . ': ' . $e->getMessage());
        }
    });
    $pdo->exec('USE `' . $base . '`');
    $pdo->exec("SET time_zone = '+00:00'");
    if ($sinEstructura) {
        return $pdo;
    }
    $pdo->exec('CREATE TABLE modulos (idModulo INT PRIMARY KEY, nombreModulo VARCHAR(100) NOT NULL)');
    $pdo->exec('CREATE TABLE empresas_modulos (idEmpresa INT, idModulo INT, habilitado BOOLEAN, licenciaExpira DATE)');
    $pdo->exec('CREATE TABLE empresas (idEmpresa INT PRIMARY KEY)');
    $pdo->exec('CREATE TABLE configuracion_empresa (idEmpresa INT PRIMARY KEY, confirmarAcciones BOOLEAN NOT NULL DEFAULT 1 CHECK (confirmarAcciones IN (0, 1)))');
    $pdo->exec("CREATE TABLE inmuebles (idInmueble INT PRIMARY KEY AUTO_INCREMENT, idEmpresa INT NOT NULL, nombreInmueble VARCHAR(100) NOT NULL, direccionInmueble VARCHAR(255) NOT NULL DEFAULT '', zonaHoraria VARCHAR(64) NOT NULL, horaEntrada TIME DEFAULT '15:00:00', horaSalida TIME DEFAULT '11:00:00', habilitado BOOLEAN DEFAULT 1, eliminado BOOLEAN DEFAULT 0, esAlojamiento BOOLEAN NOT NULL DEFAULT 0, fechaEliminacion DATETIME(6) NULL)");
    $pdo->exec("CREATE TABLE alojamientos (idAlojamiento INT PRIMARY KEY AUTO_INCREMENT, idEmpresa INT NOT NULL, idInmueble INT NOT NULL, nombreAlojamiento VARCHAR(100) NOT NULL, disponible BOOLEAN, habilitado BOOLEAN, eliminado BOOLEAN DEFAULT 0, descripcion VARCHAR(2500) NOT NULL DEFAULT '', tipoMoneda CHAR(3) NOT NULL DEFAULT 'PEN', precio DECIMAL(13,2) NOT NULL DEFAULT 0, fechaEliminacion DATETIME(6) NULL)");
    $pdo->exec("CREATE TABLE estancias (idEstancia INT PRIMARY KEY AUTO_INCREMENT, idEmpresa INT, idAlojamiento INT, idHuespedTitular INT, previstoCheckIn DATETIME, previstoCheckOut DATETIME, checkIn DATETIME, checkOut DATETIME, estado VARCHAR(20), precioNoche DECIMAL(13,2), monedaReserva CHAR(3), totalReserva DECIMAL(15,2), modalidadCancelacion VARCHAR(20), valorCancelacion DECIMAL(15,2), montoCancelacion DECIMAL(15,2), estadoCobroCancelacion VARCHAR(20))");
    $pdo->exec('CREATE TABLE estancias_noches (idEmpresa INT NOT NULL, idEstancia INT NOT NULL, fecha DATE NOT NULL, precioNoche DECIMAL(13,2) NOT NULL, PRIMARY KEY (idEmpresa, idEstancia, fecha))');
    $pdo->exec('CREATE TABLE huespedes (idHuesped INT PRIMARY KEY, idEmpresa INT NOT NULL, nombres VARCHAR(100) NOT NULL, apellidos VARCHAR(100) NOT NULL)');
    $pdo->exec('CREATE TABLE plataformas (idPlataforma INT PRIMARY KEY AUTO_INCREMENT, nombrePlataforma VARCHAR(50) NOT NULL)');
    $pdo->exec('CREATE TABLE empresas_plataformas (idEmpresa INT NOT NULL, idPlataforma INT NOT NULL, habilitado BOOLEAN NOT NULL DEFAULT 1, PRIMARY KEY (idEmpresa, idPlataforma), FOREIGN KEY (idEmpresa) REFERENCES empresas (idEmpresa), FOREIGN KEY (idPlataforma) REFERENCES plataformas (idPlataforma))');
    $pdo->exec("CREATE TABLE empresas_plataformas_configuracion (idConfiguracion INT AUTO_INCREMENT PRIMARY KEY, idEmpresa INT NOT NULL, idPlataforma INT NOT NULL, modalidadCobro ENUM('porcentaje','suscripcion','monto_fijo','gratuito') NOT NULL, porcentaje DECIMAL(7,4), monto DECIMAL(13,2), moneda CHAR(3), frecuenciaCobro ENUM('por_reserva','mensual','anual'), metodoPagoCargo ENUM('descuento_liquidacion','cargo_automatico_tarjeta','transferencia_manual','otro'), referenciaPagoExterna VARCHAR(120), vigenteDesde DATE, vigenteHasta DATE, condiciones VARCHAR(500), CHECK (modalidadCobro <> 'gratuito' OR (metodoPagoCargo IS NULL AND referenciaPagoExterna IS NULL)), FOREIGN KEY (idEmpresa,idPlataforma) REFERENCES empresas_plataformas (idEmpresa,idPlataforma))");
    $pdo->exec('CREATE VIEW vw_gestalo_empresas AS SELECT idEmpresa FROM empresas');
    $pdo->exec('CREATE VIEW vw_gestalo_configuracion_empresa AS SELECT idEmpresa, confirmarAcciones FROM configuracion_empresa');
    $pdo->exec('CREATE VIEW vw_gestalo_modulos AS SELECT em.idEmpresa, em.habilitado, em.licenciaExpira, m.nombreModulo FROM empresas_modulos em INNER JOIN modulos m ON m.idModulo = em.idModulo');
    $pdo->exec('CREATE VIEW vw_gestalo_inmuebles AS SELECT idInmueble, idEmpresa, nombreInmueble, direccionInmueble, zonaHoraria, horaEntrada, horaSalida, habilitado, esAlojamiento, eliminado, fechaEliminacion FROM inmuebles');
    $pdo->exec('CREATE VIEW vw_gestalo_alojamientos AS SELECT idAlojamiento, idEmpresa, idInmueble, nombreAlojamiento, tipoMoneda, precio, disponible, habilitado, descripcion, eliminado, fechaEliminacion FROM alojamientos');
    $pdo->exec('CREATE VIEW vw_gestalo_estancias AS SELECT idEstancia, idEmpresa, idAlojamiento, idHuespedTitular, previstoCheckIn, previstoCheckOut, checkIn, checkOut, precioNoche, monedaReserva, totalReserva, modalidadCancelacion, valorCancelacion, montoCancelacion, estadoCobroCancelacion, estado FROM estancias');
    $pdo->exec('CREATE VIEW vw_gestalo_estancias_noches AS SELECT idEmpresa, idEstancia, fecha, precioNoche FROM estancias_noches');
    $pdo->exec('CREATE VIEW vw_gestalo_huespedes AS SELECT idHuesped, idEmpresa, nombres, apellidos FROM huespedes');
    $pdo->exec('CREATE VIEW vw_gestalo_plataformas AS SELECT idPlataforma, nombrePlataforma FROM plataformas');
    $pdo->exec('CREATE VIEW vw_gestalo_empresas_plataformas AS SELECT idEmpresa, idPlataforma, habilitado FROM empresas_plataformas');
    $pdo->exec('CREATE VIEW vw_gestalo_empresas_plataformas_configuracion AS SELECT idConfiguracion, idEmpresa, idPlataforma, modalidadCobro, porcentaje, monto, moneda, frecuenciaCobro, metodoPagoCargo, referenciaPagoExterna, vigenteDesde, vigenteHasta, condiciones FROM empresas_plataformas_configuracion');
    $pdo->exec('CREATE PROCEDURE sp_gestalo_bloquear_plataformas() SELECT idPlataforma, nombrePlataforma FROM plataformas ORDER BY idPlataforma FOR UPDATE');
    $pdo->exec('CREATE PROCEDURE sp_gestalo_bloquear_empresa(IN p_idEmpresa INT) SELECT idEmpresa FROM empresas WHERE idEmpresa = p_idEmpresa FOR UPDATE');
    $pdo->exec("CREATE PROCEDURE sp_gestalo_guardar_confirmaciones_empresa(IN p_idEmpresa INT, IN p_confirmarAcciones BOOLEAN) BEGIN IF p_idEmpresa IS NULL OR p_idEmpresa < 1 OR p_confirmarAcciones IS NULL OR p_confirmarAcciones NOT IN (0, 1) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La configuracion de confirmaciones no es valida.'; END IF; INSERT INTO configuracion_empresa (idEmpresa, confirmarAcciones) VALUES (p_idEmpresa, p_confirmarAcciones) ON DUPLICATE KEY UPDATE confirmarAcciones = p_confirmarAcciones; END");
    return $pdo;
}

function instantaneaPrueba(PDO $pdo): array
{
    return [
        $pdo->query('SELECT * FROM inmuebles ORDER BY idInmueble')->fetchAll(PDO::FETCH_ASSOC),
        $pdo->query('SELECT * FROM alojamientos ORDER BY idAlojamiento')->fetchAll(PDO::FETCH_ASSOC),
    ];
}
