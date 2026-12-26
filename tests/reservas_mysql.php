<?php
require_once __DIR__ . '/mysql_prueba.php';
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Confirmaciones/confirmaciones.php';

function comprobarReservaMysql(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

$pdo = crearBaseTemporalPrueba();
$pdo->exec('ALTER TABLE reservas ADD UNIQUE KEY uq_reservas_empresa_id (idEmpresa, idEstancia)');
$pdo->exec('CREATE TABLE estancias_acompanantes (
    idEmpresa INT NOT NULL, idEstancia INT NOT NULL, idHuesped INT NOT NULL,
    PRIMARY KEY (idEmpresa, idEstancia, idHuesped),
    FOREIGN KEY (idEmpresa, idEstancia) REFERENCES reservas (idEmpresa, idEstancia)
) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE estancias_cargos_extra (
    idCargoExtra INT NOT NULL AUTO_INCREMENT PRIMARY KEY, idEmpresa INT NOT NULL, idEstancia INT NOT NULL,
    importeNoche DECIMAL(13,2) NOT NULL CHECK (importeNoche > 0), descripcion VARCHAR(255) NULL,
    UNIQUE KEY (idEmpresa, idEstancia, idCargoExtra),
    FOREIGN KEY (idEmpresa, idEstancia) REFERENCES reservas (idEmpresa, idEstancia)
) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE estancias_cargos_extra_noches (
    idEmpresa INT NOT NULL, idEstancia INT NOT NULL, idCargoExtra INT NOT NULL, fecha DATE NOT NULL,
    PRIMARY KEY (idEmpresa, idEstancia, idCargoExtra, fecha),
    FOREIGN KEY (idEmpresa, idEstancia, idCargoExtra) REFERENCES estancias_cargos_extra (idEmpresa, idEstancia, idCargoExtra),
    FOREIGN KEY (idEmpresa, idEstancia, fecha) REFERENCES reservas_noches (idEmpresa, idEstancia, fecha)
) ENGINE=InnoDB');
$pdo->exec('CREATE VIEW vw_gestalo_estancias_acompanantes AS SELECT idEmpresa, idEstancia, idHuesped FROM estancias_acompanantes');
$pdo->exec('CREATE VIEW vw_gestalo_estancias_cargos_extra AS SELECT idCargoExtra, idEmpresa, idEstancia, importeNoche, descripcion FROM estancias_cargos_extra');
$pdo->exec('CREATE VIEW vw_gestalo_estancias_cargos_extra_noches AS SELECT idEmpresa, idEstancia, idCargoExtra, fecha FROM estancias_cargos_extra_noches');
$pdo->exec('INSERT INTO empresas VALUES (1), (2)');
$pdo->exec("INSERT INTO inmuebles (idInmueble,idEmpresa,nombreInmueble,zonaHoraria) VALUES (1,1,'Casa','America/Lima')");
$pdo->exec("INSERT INTO alojamientos (idAlojamiento,idEmpresa,idInmueble,nombreAlojamiento,tipoMoneda,precio,disponible,habilitado)
    VALUES (1,1,1,'Cuarto','PEN',20.00,1,1)");
$pdo->exec("INSERT INTO huespedes (idHuesped,idEmpresa,nombres,apellidos) VALUES (1,1,'Ana','Prueba')");
$pdo->exec("INSERT INTO reservas (idEstancia,idEmpresa,idAlojamiento,idHuespedTitular,previstoCheckIn,previstoCheckOut,estado,precioNoche,monedaReserva,totalReserva)
    VALUES (1,1,1,1,'2027-01-10 20:00:00','2027-01-12 16:00:00','reservada',10.00,'PEN',20.00)");
$pdo->exec("INSERT INTO reservas_noches VALUES (1,1,'2027-01-10',10.00),(1,1,'2027-01-11',10.00)");
$datos = [
    'previstoCheckIn' => '2027-01-10 20:00:00', 'previstoCheckOut' => '2027-01-14 16:00:00',
    'checkIn' => null, 'checkOut' => null, 'opcionTarifa' => 'actual', 'precioManual' => '',
];
$_POST = $datos + ['idEstancia' => '1'];
foreach (['previstoCheckIn', 'previstoCheckOut', 'checkIn', 'checkOut'] as $campo) {
    $_POST[$campo] = gestaloFechaReservaLocal($datos[$campo], 'America/Lima', 'Y-m-d\TH:i') ?? '';
}
$preparada = gestaloDatosConfirmacion($pdo, 'reservas_modificar', 1, 'Empresa');
gestaloModificarReserva($pdo, 1, 1, $datos, $preparada['antes']);
$actual = gestaloBuscarReserva($pdo, 1, 1);
comprobarReservaMysql($actual['totalReserva'] === '60.00' && $actual['precioNoche'] === '20.00',
    'MySQL no conservó la tarifa de las noches anteriores.');
$noches = $pdo->query('SELECT fecha, precioNoche FROM vw_gestalo_estancias_noches ORDER BY fecha')->fetchAll(PDO::FETCH_ASSOC);
comprobarReservaMysql(array_column($noches, 'precioNoche') === ['10.00', '10.00', '20.00', '20.00'],
    'MySQL no guardó el desglose esperado.');
comprobarReservaMysql(gestaloBuscarReserva($pdo, 2, 1) === null, 'Se permite acceder a una reserva de otra empresa.');
$pdo->exec("ALTER TABLE huespedes MODIFY idHuesped INT NOT NULL AUTO_INCREMENT,
    ADD tipoDocumento VARCHAR(60) NOT NULL DEFAULT 'DNI',
    ADD numeroDocumento VARCHAR(30) NOT NULL DEFAULT '123', ADD fechaNacimiento DATE NULL,
    ADD nacionalidad VARCHAR(50) NULL, ADD telefono VARCHAR(30) NULL, ADD correo VARCHAR(254) NULL,
    ADD direccion VARCHAR(255) NULL, ADD vetado BOOLEAN NOT NULL DEFAULT 0");
$pdo->exec('CREATE OR REPLACE VIEW vw_gestalo_huespedes AS SELECT idHuesped,idEmpresa,nombres,apellidos,tipoDocumento,numeroDocumento,fechaNacimiento,nacionalidad,telefono,correo,direccion,vetado FROM huespedes');
$entrada = new DateTimeImmutable('+40 days', new DateTimeZone('America/Lima'));
$formulario = [
    'fechaEntrada' => $entrada->format('Y-m-d'), 'fechaSalida' => $entrada->modify('+2 days')->format('Y-m-d'),
    'tipoHuesped' => 'existente', 'idHuesped' => '1', 'estadoVetado' => '0',
    'acompanantes' => [[
        'tipo' => 'nuevo', 'nombres' => 'Rosa', 'apellidos' => 'Ejemplo', 'tipoDocumento' => 'DNI - Perú',
        'numeroDocumento' => '9998', 'fechaNacimiento' => '', 'nacionalidad' => '',
        'telefono' => '', 'correo' => '', 'direccion' => '',
    ]],
    'cargosExtra' => [[
        'importe' => '3.00', 'descripcion' => 'Cochera',
        'noches' => [$entrada->format('Y-m-d'), $entrada->modify('+1 day')->format('Y-m-d')],
    ]],
];
$preparada = gestaloDatosReserva($pdo, 1, 1, $formulario);
$idNueva = gestaloGuardarReserva($pdo, 1, 1, $formulario, $preparada);
$stmt = $pdo->prepare('SELECT COUNT(*) FROM vw_gestalo_estancias_noches WHERE idEmpresa=1 AND idEstancia=? AND precioNoche=20.00');
$stmt->execute([$idNueva]);
comprobarReservaMysql($idNueva > 1 && (int) $stmt->fetchColumn() === 2,
    'La reserva en MySQL no guardó las noches con la tarifa confirmada.');
comprobarReservaMysql(gestaloBuscarReserva($pdo, 1, $idNueva)['totalReserva'] === '46.00'
    && count(gestaloAcompanantesReserva($pdo, 1, $idNueva)) === 1
    && count(gestaloCargosExtraReserva($pdo, 1, $idNueva)[0]['noches']) === 2,
    'MySQL no guardó el acompañante, el cargo y el total esperados.');
echo "Reservas MySQL: OK\n";
