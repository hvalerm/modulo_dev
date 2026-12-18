<?php
require_once __DIR__ . '/mysql_prueba.php';
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/confirmaciones.php';

function comprobarReservaMysql(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

$pdo = crearBaseTemporalPrueba();
$pdo->exec('INSERT INTO empresas VALUES (1), (2)');
$pdo->exec("INSERT INTO inmuebles (idInmueble,idEmpresa,nombreInmueble,zonaHoraria) VALUES (1,1,'Casa','America/Lima')");
$pdo->exec("INSERT INTO alojamientos (idAlojamiento,idEmpresa,idInmueble,nombreAlojamiento,tipoMoneda,precio,disponible,habilitado)
    VALUES (1,1,1,'Cuarto','PEN',20.00,1,1)");
$pdo->exec("INSERT INTO huespedes (idHuesped,idEmpresa,nombres,apellidos) VALUES (1,1,'Ana','Prueba')");
$pdo->exec("INSERT INTO estancias (idEstancia,idEmpresa,idAlojamiento,idHuespedTitular,previstoCheckIn,previstoCheckOut,estado,precioNoche,monedaReserva,totalReserva)
    VALUES (1,1,1,1,'2027-01-10 20:00:00','2027-01-12 16:00:00','reservada',10.00,'PEN',20.00)");
$pdo->exec("INSERT INTO estancias_noches VALUES (1,1,'2027-01-10',10.00),(1,1,'2027-01-11',10.00)");
$datos = [
    'previstoCheckIn' => '2027-01-10 20:00:00', 'previstoCheckOut' => '2027-01-14 16:00:00',
    'checkIn' => null, 'checkOut' => null, 'opcionTarifa' => 'actual', 'precioManual' => '',
];
$_POST = $datos + ['idEstancia' => '1'];
foreach (['previstoCheckIn', 'previstoCheckOut', 'checkIn', 'checkOut'] as $campo) {
    $_POST[$campo] = gestaloFechaEstanciaLocal($datos[$campo], 'America/Lima', 'Y-m-d\TH:i') ?? '';
}
$preparada = gestaloDatosConfirmacion($pdo, 'estancias_modificar', 1, 'Empresa');
gestaloModificarEstancia($pdo, 1, 1, $datos, $preparada['antes']);
$actual = gestaloBuscarEstancia($pdo, 1, 1);
comprobarReservaMysql($actual['totalReserva'] === '60.00' && $actual['precioNoche'] === '20.00',
    'MySQL no conservó la tarifa de las noches anteriores.');
$noches = $pdo->query('SELECT fecha, precioNoche FROM vw_gestalo_estancias_noches ORDER BY fecha')->fetchAll(PDO::FETCH_ASSOC);
comprobarReservaMysql(array_column($noches, 'precioNoche') === ['10.00', '10.00', '20.00', '20.00'],
    'MySQL no guardó el desglose esperado.');
comprobarReservaMysql(gestaloBuscarEstancia($pdo, 2, 1) === null, 'Se permite acceder a una estancia de otra empresa.');
$pdo->exec("ALTER TABLE huespedes ADD tipoDocumento VARCHAR(60) NOT NULL DEFAULT 'DNI',
    ADD numeroDocumento VARCHAR(30) NOT NULL DEFAULT '123', ADD fechaNacimiento DATE NULL,
    ADD nacionalidad VARCHAR(50) NULL, ADD telefono VARCHAR(30) NULL, ADD correo VARCHAR(254) NULL,
    ADD direccion VARCHAR(255) NULL, ADD vetado BOOLEAN NOT NULL DEFAULT 0");
$pdo->exec('CREATE OR REPLACE VIEW vw_gestalo_huespedes AS SELECT idHuesped,idEmpresa,nombres,apellidos,tipoDocumento,numeroDocumento,fechaNacimiento,nacionalidad,telefono,correo,direccion,vetado FROM huespedes');
$entrada = new DateTimeImmutable('+40 days', new DateTimeZone('America/Lima'));
$formulario = [
    'fechaEntrada' => $entrada->format('Y-m-d'), 'fechaSalida' => $entrada->modify('+2 days')->format('Y-m-d'),
    'tipoHuesped' => 'existente', 'idHuesped' => '1', 'estadoVetado' => '0',
];
$preparada = gestaloDatosReserva($pdo, 1, 1, $formulario);
$idNueva = gestaloGuardarReserva($pdo, 1, 1, $formulario, $preparada);
$stmt = $pdo->prepare('SELECT COUNT(*) FROM vw_gestalo_estancias_noches WHERE idEmpresa=1 AND idEstancia=? AND precioNoche=20.00');
$stmt->execute([$idNueva]);
comprobarReservaMysql($idNueva > 1 && (int) $stmt->fetchColumn() === 2,
    'La reserva en MySQL no guardó las noches con la tarifa confirmada.');
echo "Reservas MySQL: OK\n";
