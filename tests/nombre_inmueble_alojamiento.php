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
        } elseif ($query === 'CALL sp_gestalo_gastos_mensuales_listar(?, ?, ?)') {
            $query = 'SELECT NULL AS configurado WHERE ? IS NULL AND ? IS NULL AND ? IS NULL AND 1 = 0';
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
$pdo->exec('CREATE TABLE vw_gestalo_estancias (idEmpresa INTEGER, idAlojamiento INTEGER, estado TEXT)');
$pdo->exec("INSERT INTO vw_gestalo_inmuebles VALUES (1, 1, 'Casa', 'Calle', 'America/Lima', 1, 1, 0, '15:00:00', '11:00:00'), (2, 1, 'Edificio', 'Calle', 'America/Lima', 1, 0, 0, '15:00:00', '11:00:00')");
$pdo->exec("INSERT INTO vw_gestalo_alojamientos VALUES (1, 1, 1, 'Casa', 1, 1, '', 'PEN', '10.00', 0), (2, 1, 2, 'Habitación', 1, 1, '', 'PEN', '10.00', 0)");

$idVacio = gestaloCrearInmueble($pdo, 1, 'Sin habitaciones', 'Calle', 'America/Lima', '15:00', '11:00');
$idDeshabilitado = gestaloCrearInmueble($pdo, 1, 'No habilitado', 'Calle', 'America/Lima', '15:00', '11:00', false);
$pdo->exec("INSERT INTO vw_gestalo_inmuebles VALUES
    (100, 2, 'Empresa ajena', 'Calle', 'America/Lima', 1, 0, 0, '15:00:00', '11:00:00'),
    (101, 1, 'Eliminado', 'Calle', 'America/Lima', 1, 0, 1, '15:00:00', '11:00:00')");
$listado = gestaloListarInmueblesNoEliminados($pdo, 1, true);
comprobarNombreUnidad(array_column($listado, 'nombreInmueble') === ['Casa', 'Edificio', 'Sin habitaciones']
    && (int) $listado[0]['esAlojamiento'] === 1 && (int) $listado[1]['esAlojamiento'] === 0,
    'El listado no limita y ordena los inmuebles habilitados de la empresa o pierde su tipo.');
comprobarNombreUnidad(count(gestaloListarInmueblesNoEliminados($pdo, 1)) === 4,
    'El listado administrativo dejó de incluir inmuebles deshabilitados.');
$listadoAdministrativo = gestaloListarInmuebles($pdo, 1);
comprobarNombreUnidad(array_column($listadoAdministrativo, 'nombreInmueble') === ['Casa', 'Edificio', 'No habilitado', 'Sin habitaciones']
    && (int) $listadoAdministrativo[2]['habilitado'] === 0,
    'Listar inmuebles no incluye deshabilitados o incluye registros eliminados o ajenos.');
comprobarNombreUnidad(array_column(gestaloListarInmuebles($pdo, 1, '', '', '', true), 'nombreInmueble')
    === ['Casa', 'Edificio', 'Eliminado', 'No habilitado', 'Sin habitaciones']
    && array_column(gestaloListarInmuebles($pdo, 1, '', '', '', true, 'eliminado'), 'nombreInmueble') === ['Eliminado']
    && array_column(gestaloListarInmuebles($pdo, 1, '', '', '', true, 'deshabilitado'), 'nombreInmueble') === ['No habilitado']
    && array_column(gestaloListarInmuebles($pdo, 1, 'Casa', '', '', true, 'habilitado'), 'nombreInmueble') === ['Casa'],
    'Los filtros administrativos de inmuebles no respetan empresa, texto o estado.');
$construirMenu = require __DIR__ . '/../Modulos/GESTALO/menuLateral.php';
$menuConfiguracion = $construirMenu(['idModulo' => 1, 'nombreModulo' => 'GESTALO', 'idEmpresa' => 1], '');
$menuPrincipalReservas = $menuConfiguracion['principal'][2][1];
comprobarNombreUnidad($menuPrincipalReservas[0] === 'Reservas',
    'El menú principal debe llamarse Reservas.');
$menuPropiedades = $menuConfiguracion['principal'][2][1][1];
comprobarNombreUnidad($menuPropiedades[0][0] === 'Reservar'
    && str_starts_with($menuPropiedades[0][2], '../Modulos/GESTALO/Nucleo/listar.php?empresa=')
    && $menuPropiedades[0][3] === 'listar',
    'Reservar debe conservar el acceso y la clave del listado.');
comprobarNombreUnidad($menuPropiedades[1][0] === 'Disponible para hoy'
    && $menuPropiedades[2] === '-'
    && !in_array('confirmar', array_column($menuPropiedades, 3), true)
    && $menuPropiedades[1][1] === null && str_contains($menuPropiedades[1][2], 'Nucleo/disponibles.php')
    && $menuPropiedades[3][0] === 'Check-in' && $menuPropiedades[3][1] === null
    && str_contains($menuPropiedades[3][2], 'Nucleo/reservas.php?estado=pendiente')
    && $menuPropiedades[4][0] === 'Check-out' && str_contains($menuPropiedades[4][2], 'estado=checkout')
    && $menuPropiedades[5][0] === 'En curso' && $menuPropiedades[5][1] === null
    && str_contains($menuPropiedades[5][2], 'Nucleo/reservas.php?estado=confirmada')
    && $menuPropiedades[6] === '-' && $menuPropiedades[7][0] === 'Historial'
    && $menuPropiedades[8][0] === 'Anulados' && $menuPropiedades[8][1] === null
    && str_contains($menuPropiedades[8][2], 'Configuracion/Reservas/Listar/listar.php?estado=anulada')
    && $menuPropiedades[9][0] === 'Cancelados' && $menuPropiedades[9][1] === null
    && str_contains($menuPropiedades[9][2], 'Configuracion/Reservas/Listar/listar.php?estado=cancelada')
    && count($menuPropiedades) === 10,
    'Reservas debe ofrecer accesos directos a disponibilidad, pendientes, en curso, anulados y cancelados.');
comprobarNombreUnidad(!in_array('exportar-datos', array_column($menuConfiguracion['configuracion'][1], 3), true),
    'Configuración de GESTALO no debe incluir Exportar datos.');
$ultimoAcceso = end($menuConfiguracion['configuracion'][1]);
comprobarNombreUnidad($ultimoAcceso[0] === 'Preferencias' && $ultimoAcceso[1] === null
    && $ultimoAcceso[3] === 'preferencias'
    && $ultimoAcceso[2] === '../Modulos/GESTALO/Configuracion/Preferencias/Confirmaciones/confirmaciones.php'
    && is_file(__DIR__ . '/../' . substr($ultimoAcceso[2], 3)),
    'Preferencias debe ser el último acceso directo a la página de confirmaciones.');
$accesoListar = $menuConfiguracion['configuracion'][1][0];
comprobarNombreUnidad($accesoListar[0] === 'Mis inmuebles' && $accesoListar[1] === null && $accesoListar[3] === 'inmuebles'
    && $accesoListar[2] === '../Modulos/GESTALO/Configuracion/MisPropiedades/Inmuebles/Listar/listar.php'
    && is_file(__DIR__ . '/../' . substr($accesoListar[2], 3))
    && str_contains(file_get_contents(__DIR__ . '/../' . substr($accesoListar[2], 3)), 'Configuración › Mis inmuebles'),
    'Inmuebles no es un acceso directo al listado administrativo.');
$accesoListarAlojamientos = $menuConfiguracion['configuracion'][1][1];
comprobarNombreUnidad($accesoListarAlojamientos[0] === 'Mis alojamientos' && $accesoListarAlojamientos[1] === null
    && $accesoListarAlojamientos[3] === 'alojamientos'
    && $accesoListarAlojamientos[2] === '../Modulos/GESTALO/Configuracion/MisPropiedades/Alojamientos/Listar/listar.php'
    && is_file(__DIR__ . '/../' . substr($accesoListarAlojamientos[2], 3))
    && str_contains(file_get_contents(__DIR__ . '/../' . substr($accesoListarAlojamientos[2], 3)), 'Configuración › Mis alojamientos'),
    'Alojamientos no es un acceso directo al listado administrativo.');
$accesoListarPersonal = $menuConfiguracion['configuracion'][1][2];
comprobarNombreUnidad($accesoListarPersonal[0] === 'Mi Personal' && $accesoListarPersonal[1] === null
    && $accesoListarPersonal[3] === 'personal'
    && $accesoListarPersonal[2] === '../Modulos/GESTALO/Configuracion/MiPersonal/Listar/listar.php'
    && is_file(__DIR__ . '/../' . substr($accesoListarPersonal[2], 3)),
    'Mi personal no es un acceso directo al listado administrativo.');
$accesoListarHuespedes = $menuConfiguracion['configuracion'][1][3];
comprobarNombreUnidad($accesoListarHuespedes[0] === 'Mis huéspedes' && $accesoListarHuespedes[1] === null
    && $accesoListarHuespedes[3] === 'huesped'
    && $accesoListarHuespedes[2] === '../Modulos/GESTALO/Configuracion/MisHuespedes/Listar/listar.php'
    && is_file(__DIR__ . '/../' . substr($accesoListarHuespedes[2], 3)),
    'Mis huéspedes no es un acceso directo al listado administrativo.');
$accesoListarReservas = $menuConfiguracion['configuracion'][1][4];
comprobarNombreUnidad($accesoListarReservas[0] === 'Mis reservas' && $accesoListarReservas[1] === null
    && $accesoListarReservas[3] === 'reservas'
    && $accesoListarReservas[2] === '../Modulos/GESTALO/Configuracion/Reservas/Listar/listar.php'
    && is_file(__DIR__ . '/../' . substr($accesoListarReservas[2], 3)),
    'Mis reservas debe abrir directamente el listado.');
$accesoPlataformas = $menuConfiguracion['configuracion'][1][5];
comprobarNombreUnidad($accesoPlataformas[0] === 'Mis plataformas' && $accesoPlataformas[1] === null
    && $accesoPlataformas[3] === 'plataformas'
    && $accesoPlataformas[2] === '../Modulos/GESTALO/Configuracion/Plataformas/Elegir/elegir.php'
    && is_file(__DIR__ . '/../' . substr($accesoPlataformas[2], 3)),
    'Mis plataformas debe abrir directamente Seleccionar.');
$pdo->exec("INSERT INTO vw_gestalo_alojamientos VALUES
    (201, 1, 2, 'Deshabilitado', 0, 0, '', 'PEN', '10.00', 0),
    (202, 1, $idDeshabilitado, 'Inmueble deshabilitado', 1, 1, '', 'PEN', '10.00', 0),
    (203, 1, 2, 'Eliminado', 1, 1, '', 'PEN', '10.00', 1),
    (204, 2, 100, 'Ajeno', 1, 1, '', 'PEN', '10.00', 0),
    (205, 1, 101, 'Inmueble eliminado', 1, 1, '', 'PEN', '10.00', 0)");
$listadoAlojamientos = gestaloListarEstadosAlojamientos($pdo, 1);
comprobarNombreUnidad(array_column($listadoAlojamientos, 'nombreAlojamiento')
    === ['Casa', 'Deshabilitado', 'Habitación', 'Inmueble deshabilitado']
    && (int) $listadoAlojamientos[1]['habilitado'] === 0
    && (int) $listadoAlojamientos[1]['disponible'] === 0,
    'Listar alojamientos excluye deshabilitados o incluye registros ajenos o eliminados.');
$pdo->exec('DELETE FROM vw_gestalo_alojamientos WHERE idAlojamiento IN (201, 202, 203, 204, 205)');

$pdo->exec("INSERT INTO vw_gestalo_inmuebles VALUES
    (102, 1, 'Unidad eliminada', 'Calle', 'America/Lima', 1, 1, 1, '15:00:00', '11:00:00')");
$pdo->exec("INSERT INTO vw_gestalo_alojamientos VALUES
    (201, 1, 101, 'Para trasladar', 0, 0, '', 'PEN', '10.00', 1),
    (202, 1, 2, 'Para restaurar', 1, 0, '', 'PEN', '10.00', 1),
    (203, 1, 102, 'Unidad eliminada', 1, 1, '', 'PEN', '10.00', 1),
    (204, 1, 101, 'Cambio concurrente', 1, 1, '', 'PEN', '10.00', 1),
    (205, 2, 100, 'Ajeno eliminado', 1, 1, '', 'PEN', '10.00', 1),
    (206, 1, 1, 'Unidad duplicada', 1, 1, '', 'PEN', '10.00', 1)");
$todosAlojamientos = gestaloListarEstadosAlojamientos($pdo, 1, '', '', null, true, 'eliminado');
comprobarNombreUnidad(count($todosAlojamientos) === 5
    && count(gestaloListarEstadosAlojamientos($pdo, 1, 'trasladar', 'Eliminado', null, true, 'eliminado')) === 1
    && count(gestaloListarEstadosAlojamientos($pdo, 1, '', '', null, true, 'habilitado')) === 2
    && !in_array(201, array_column(gestaloListarEstadosAlojamientos($pdo, 1), 'idAlojamiento')),
    'El listado administrativo de alojamientos no respeta filtros, eliminados o empresa.');
$_SESSION = ['csrf' => str_repeat('d', 64)];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['empresa' => '1', 'csrf' => $_SESSION['csrf'], 'idAlojamiento' => '202'];
$confirmacionAlojamiento = gestaloLeerDecision('alojamiento_restaurar', 1, $_SESSION['csrf']);
comprobarNombreUnidad(!gestaloConfirmarProcesamiento($confirmacionAlojamiento, $pdo, 'alojamiento_restaurar', 1, 'Empresa'),
    'Restaurar alojamiento debe pedir confirmación por defecto.');
$_POST = ['empresa' => '1', 'csrf' => $_SESSION['csrf'], 'gestalo_token' => $confirmacionAlojamiento['pendiente']['token'], 'gestalo_decision' => 'cancelar'];
comprobarNombreUnidad(gestaloLeerDecision('alojamiento_restaurar', 1, $_SESSION['csrf'])['cancelada']
    && (int) $pdo->query('SELECT eliminado FROM vw_gestalo_alojamientos WHERE idAlojamiento=202')->fetchColumn() === 1,
    'Cancelar debe conservar el alojamiento eliminado.');
$pdo->exec('INSERT INTO vw_gestalo_configuracion_empresa VALUES (1, 0)');
$_POST = ['empresa' => '1', 'csrf' => $_SESSION['csrf'], 'idAlojamiento' => '202'];
$confirmacionAlojamiento = gestaloLeerDecision('alojamiento_restaurar', 1, $_SESSION['csrf']);
comprobarNombreUnidad(gestaloConfirmarProcesamiento($confirmacionAlojamiento, $pdo, 'alojamiento_restaurar', 1, 'Empresa')
    && $confirmacionAlojamiento['pendiente'] === null, 'No se omite la confirmación desactivada.');
gestaloRestaurarAlojamiento($pdo, 1, 202, $confirmacionAlojamiento['antes']);
comprobarNombreUnidad((int) $pdo->query('SELECT eliminado FROM vw_gestalo_alojamientos WHERE idAlojamiento=202')->fetchColumn() === 0
    && (int) $pdo->query('SELECT habilitado FROM vw_gestalo_alojamientos WHERE idAlojamiento=202')->fetchColumn() === 0,
    'Restaurar debe conservar el estado del alojamiento.');
foreach ([[201, null], [201, 1], [201, 100], [201, 101], [203, 2], [205, 2], [206, null]] as [$idPrueba, $destinoPrueba]) {
    try {
        gestaloPrepararGestionAlojamientoEliminado($pdo, 1, $idPrueba, $destinoPrueba);
        throw new RuntimeException('Se aceptó una restauración o traslado inválido.');
    } catch (DomainException | InvalidArgumentException $e) {
        comprobarNombreUnidad($e->getMessage() !== '', 'No se informó el rechazo.');
    }
}
$pdo->exec("INSERT INTO vw_gestalo_estancias VALUES (1, 201, 'cancelada'), (1, 2, 'anulada')");
comprobarNombreUnidad((int) gestaloListarEstadosAlojamientos($pdo, 1, 'Para trasladar', '', null, true)[0]['tieneReservas'] === 1,
    'El listado debe identificar las reservas canceladas de un alojamiento eliminado.');
foreach ([
    fn() => gestaloPrepararGestionAlojamientoEliminado($pdo, 1, 201, 2),
    fn() => gestaloActualizarAlojamiento($pdo, 1, 2, $idVacio, 'Habitación', true, true),
    fn() => gestaloPrepararEliminacionInmueble($pdo, 1, 2, 'trasladar', $idVacio),
] as $operacionConReserva) {
    try {
        $operacionConReserva();
        throw new RuntimeException('Se permitió trasladar un alojamiento con reservas.');
    } catch (DomainException $e) {
        comprobarNombreUnidad(str_contains($e->getMessage(), 'reservas') && !$pdo->inTransaction(),
            'No se informó la reserva o quedó abierta la transacción.');
    }
}
gestaloActualizarAlojamiento($pdo, 1, 2, 2, 'Habitación', true, true);
comprobarNombreUnidad(gestaloPrepararEliminacionInmueble($pdo, 1, 2, 'todos')['alojamientos'] !== [],
    'La regla de traslado no debe impedir actualizar ni eliminar lógicamente sin trasladar.');
$pdo->exec('DELETE FROM vw_gestalo_estancias');
$pdo->exec("INSERT INTO vw_gestalo_estancias VALUES (2, 201, 'reservada')");
$pdo->exec('DELETE FROM vw_gestalo_configuracion_empresa');
$_POST = ['empresa' => '1', 'csrf' => $_SESSION['csrf'], 'idAlojamiento' => '201', 'idDestino' => '2'];
$confirmacionAlojamiento = gestaloLeerDecision('alojamiento_trasladar_eliminado', 1, $_SESSION['csrf']);
comprobarNombreUnidad(!gestaloConfirmarProcesamiento($confirmacionAlojamiento, $pdo, 'alojamiento_trasladar_eliminado', 1, 'Empresa'),
    'El traslado debe pedir confirmación por defecto.');
$_POST = ['empresa' => '1', 'csrf' => $_SESSION['csrf'], 'gestalo_token' => $confirmacionAlojamiento['pendiente']['token'], 'gestalo_decision' => 'cancelar'];
comprobarNombreUnidad(gestaloLeerDecision('alojamiento_trasladar_eliminado', 1, $_SESSION['csrf'])['cancelada']
    && (int) $pdo->query('SELECT idInmueble FROM vw_gestalo_alojamientos WHERE idAlojamiento=201')->fetchColumn() === 101,
    'Cancelar el traslado no debe modificar la asignación.');
$pdo->exec('INSERT INTO vw_gestalo_configuracion_empresa VALUES (1, 0)');
$_POST = ['empresa' => '1', 'csrf' => $_SESSION['csrf'], 'idAlojamiento' => '201', 'idDestino' => '2'];
$confirmacionAlojamiento = gestaloLeerDecision('alojamiento_trasladar_eliminado', 1, $_SESSION['csrf']);
comprobarNombreUnidad(gestaloConfirmarProcesamiento($confirmacionAlojamiento, $pdo, 'alojamiento_trasladar_eliminado', 1, 'Empresa'),
    'No se prepara el traslado sin confirmación.');
$despuesTraslado = gestaloTrasladarAlojamientoEliminado($pdo, 1, 201, 2, $confirmacionAlojamiento['antes']);
comprobarNombreUnidad((int) $pdo->query('SELECT idInmueble FROM vw_gestalo_alojamientos WHERE idAlojamiento=201')->fetchColumn() === 2
    && (int) $pdo->query('SELECT eliminado FROM vw_gestalo_alojamientos WHERE idAlojamiento=201')->fetchColumn() === 1,
    'El traslado debe dejar el alojamiento eliminado hasta la decisión posterior.');
$pdo->exec("UPDATE vw_gestalo_alojamientos SET nombreAlojamiento='Modificado' WHERE idAlojamiento=201");
try {
    gestaloRestaurarAlojamiento($pdo, 1, 201, $despuesTraslado);
    throw new RuntimeException('Se aceptó restaurar datos obsoletos.');
} catch (DomainException $e) {
    comprobarNombreUnidad(!$pdo->inTransaction()
        && (int) $pdo->query('SELECT eliminado FROM vw_gestalo_alojamientos WHERE idAlojamiento=201')->fetchColumn() === 1,
        'Una restauración obsoleta no debe escribir.');
}
gestaloRestaurarAlojamiento($pdo, 1, 201, gestaloPrepararGestionAlojamientoEliminado($pdo, 1, 201));
comprobarNombreUnidad((int) $pdo->query('SELECT eliminado FROM vw_gestalo_alojamientos WHERE idAlojamiento=201')->fetchColumn() === 0
    && (int) $pdo->query('SELECT habilitado FROM vw_gestalo_alojamientos WHERE idAlojamiento=201')->fetchColumn() === 0,
    'La restauración posterior al traslado no conserva el estado.');
$trasladoObsoleto = gestaloPrepararGestionAlojamientoEliminado($pdo, 1, 204, 2);
$pdo->exec("UPDATE vw_gestalo_inmuebles SET nombreInmueble='Destino cambiado' WHERE idInmueble=2");
try {
    gestaloTrasladarAlojamientoEliminado($pdo, 1, 204, 2, $trasladoObsoleto);
    throw new RuntimeException('Se aceptó un traslado con destino modificado.');
} catch (DomainException $e) {
    comprobarNombreUnidad(!$pdo->inTransaction()
        && (int) $pdo->query('SELECT idInmueble FROM vw_gestalo_alojamientos WHERE idAlojamiento=204')->fetchColumn() === 101,
        'Un traslado obsoleto no debe modificar la asignación.');
}
$pdo->exec("UPDATE vw_gestalo_inmuebles SET nombreInmueble='Edificio' WHERE idInmueble=2");
$trasladoConReservaNueva = gestaloPrepararGestionAlojamientoEliminado($pdo, 1, 204, 2);
$pdo->exec("INSERT INTO vw_gestalo_estancias VALUES (1, 204, 'reservada')");
try {
    gestaloTrasladarAlojamientoEliminado($pdo, 1, 204, 2, $trasladoConReservaNueva);
    throw new RuntimeException('Se aceptó el traslado tras aparecer una reserva.');
} catch (DomainException $e) {
    comprobarNombreUnidad(str_contains($e->getMessage(), 'reservas') && !$pdo->inTransaction()
        && (int) $pdo->query('SELECT idInmueble FROM vw_gestalo_alojamientos WHERE idAlojamiento=204')->fetchColumn() === 101,
        'Una reserva nueva debe bloquear el traslado y revertir la transacción.');
}
$pdo->exec('DELETE FROM vw_gestalo_estancias');
$trasladoFallido = gestaloPrepararGestionAlojamientoEliminado($pdo, 1, 204, 2);
$pdo->exec("CREATE TRIGGER fallo_traslado BEFORE UPDATE OF idInmueble ON vw_gestalo_alojamientos
    BEGIN SELECT RAISE(ABORT, 'Fallo de prueba'); END");
try {
    gestaloTrasladarAlojamientoEliminado($pdo, 1, 204, 2, $trasladoFallido);
    throw new RuntimeException('No se provocó el fallo de traslado.');
} catch (PDOException $e) {
    comprobarNombreUnidad(!$pdo->inTransaction()
        && (int) $pdo->query('SELECT idInmueble FROM vw_gestalo_alojamientos WHERE idAlojamiento=204')->fetchColumn() === 101,
        'Un fallo de traslado debe revertir la transacción.');
}
$pdo->exec('DROP TRIGGER fallo_traslado');
$pdo->exec('DELETE FROM vw_gestalo_estancias');
$pdo->exec('DELETE FROM vw_gestalo_alojamientos WHERE idAlojamiento IN (201, 202, 203, 204, 205, 206)');
$pdo->exec('DELETE FROM vw_gestalo_inmuebles WHERE idInmueble=102');
$pdo->exec('DELETE FROM vw_gestalo_configuracion_empresa');

$restauracion = new PdoUnidadPrueba('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$restauracion->exec('CREATE TABLE vw_gestalo_empresas (idEmpresa INTEGER PRIMARY KEY)');
$restauracion->exec('CREATE TABLE vw_gestalo_configuracion_empresa (idEmpresa INTEGER, confirmarAcciones INTEGER)');
$restauracion->exec('CREATE TABLE vw_gestalo_inmuebles (idInmueble INTEGER PRIMARY KEY, idEmpresa INTEGER, nombreInmueble TEXT, habilitado INTEGER, esAlojamiento INTEGER, eliminado INTEGER)');
$restauracion->exec('CREATE TABLE vw_gestalo_alojamientos (idAlojamiento INTEGER PRIMARY KEY, idEmpresa INTEGER, idInmueble INTEGER, nombreAlojamiento TEXT, disponible INTEGER, habilitado INTEGER, eliminado INTEGER)');
$restauracion->exec("INSERT INTO vw_gestalo_empresas VALUES (1), (2)");
$restauracion->exec("INSERT INTO vw_gestalo_inmuebles VALUES
    (1,1,'Origen',0,0,1), (2,1,'Destino',1,0,0), (3,1,'Completo',1,1,1),
    (4,1,'Sin alojamiento',1,1,1), (5,2,'Ajeno',1,0,1), (6,1,'Sin confirmación',1,0,1)");
$restauracion->exec("INSERT INTO vw_gestalo_alojamientos VALUES
    (1,1,1,'Historico individual',0,0,1), (2,1,1,'Eliminado con inmueble',1,1,1),
    (3,1,2,'Trasladado',1,1,0), (4,1,3,'Completo',1,1,1),
    (5,2,5,'Ajeno',1,1,1)");
$_SESSION = ['csrf' => str_repeat('c', 64)];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['empresa' => '1', 'csrf' => $_SESSION['csrf'], 'idInmueble' => '1'];
$decisionRestaurar = gestaloLeerDecision('inmueble_restaurar', 1, $_SESSION['csrf']);
comprobarNombreUnidad(!gestaloConfirmarProcesamiento($decisionRestaurar, $restauracion, 'inmueble_restaurar', 1, 'Empresa')
    && (int) $restauracion->query('SELECT eliminado FROM vw_gestalo_inmuebles WHERE idInmueble=1')->fetchColumn() === 1,
    'Preparar la restauración no solicita confirmación o escribe antes de aceptarla.');
$_POST = ['empresa' => '1', 'csrf' => $_SESSION['csrf'], 'gestalo_token' => $decisionRestaurar['pendiente']['token'], 'gestalo_decision' => 'cancelar'];
$canceladaRestaurar = gestaloLeerDecision('inmueble_restaurar', 1, $_SESSION['csrf']);
comprobarNombreUnidad($canceladaRestaurar['cancelada']
    && (int) $restauracion->query('SELECT eliminado FROM vw_gestalo_inmuebles WHERE idInmueble=1')->fetchColumn() === 1,
    'Cancelar la restauración no conserva el inmueble eliminado.');
$_POST = ['empresa' => '1', 'csrf' => $_SESSION['csrf'], 'idInmueble' => '1'];
$decisionRestaurar = gestaloLeerDecision('inmueble_restaurar', 1, $_SESSION['csrf']);
comprobarNombreUnidad(!gestaloConfirmarProcesamiento($decisionRestaurar, $restauracion, 'inmueble_restaurar', 1, 'Empresa'),
    'No se solicita confirmación al volver a intentar la restauración.');
$_POST = ['empresa' => '1', 'csrf' => $_SESSION['csrf'], 'gestalo_token' => $decisionRestaurar['pendiente']['token'], 'gestalo_decision' => 'aceptar'];
$decisionRestaurar = gestaloLeerDecision('inmueble_restaurar', 1, $_SESSION['csrf']);
comprobarNombreUnidad(gestaloConfirmarProcesamiento($decisionRestaurar, $restauracion, 'inmueble_restaurar', 1, 'Empresa'),
    'No acepta la restauración confirmada.');
gestaloRestaurarInmueble($restauracion, 1, 1, $decisionRestaurar['antes']);
$recuperados = $restauracion->query('SELECT idAlojamiento, idInmueble, habilitado, eliminado FROM vw_gestalo_alojamientos ORDER BY idAlojamiento')->fetchAll(PDO::FETCH_ASSOC);
comprobarNombreUnidad((int) $restauracion->query('SELECT eliminado FROM vw_gestalo_inmuebles WHERE idInmueble=1')->fetchColumn() === 0
    && (int) $restauracion->query('SELECT habilitado FROM vw_gestalo_inmuebles WHERE idInmueble=1')->fetchColumn() === 0
    && (int) $recuperados[0]['eliminado'] === 0 && (int) $recuperados[0]['habilitado'] === 0
    && (int) $recuperados[1]['eliminado'] === 0 && (int) $recuperados[2]['idInmueble'] === 2
    && (int) $recuperados[4]['eliminado'] === 1,
    'La restauración no conserva estados, omite alojamientos históricos o cambia trasladados u otra empresa.');
$confirmadosRestauracion = gestaloPrepararRestauracionInmueble($restauracion, 1, 3);
$restauracion->exec("UPDATE vw_gestalo_alojamientos SET nombreAlojamiento='Cambio' WHERE idAlojamiento=4");
try {
    gestaloRestaurarInmueble($restauracion, 1, 3, $confirmadosRestauracion);
    throw new RuntimeException('Acepta datos de restauración modificados.');
} catch (DomainException $e) {
    comprobarNombreUnidad(!$restauracion->inTransaction()
        && (int) $restauracion->query('SELECT eliminado FROM vw_gestalo_inmuebles WHERE idInmueble=3')->fetchColumn() === 1,
        'Una restauración obsoleta modifica el inmueble o deja abierta la transacción.');
}
foreach ([4, 5, 999] as $invalido) {
    try {
        gestaloPrepararRestauracionInmueble($restauracion, 1, $invalido);
        throw new RuntimeException('Acepta restaurar un inmueble inválido o sin alojamiento único.');
    } catch (DomainException $e) {
        comprobarNombreUnidad($e->getMessage() !== '', 'No se informó el rechazo de restauración.');
    }
}
$confirmadosRestauracion = gestaloPrepararRestauracionInmueble($restauracion, 1, 3);
$restauracion->exec("CREATE TRIGGER fallo_restauracion BEFORE UPDATE ON vw_gestalo_alojamientos
    BEGIN SELECT RAISE(ABORT, 'Fallo de prueba'); END");
try {
    gestaloRestaurarInmueble($restauracion, 1, 3, $confirmadosRestauracion);
    throw new RuntimeException('No se provocó el fallo de restauración.');
} catch (PDOException $e) {
    comprobarNombreUnidad(!$restauracion->inTransaction()
        && (int) $restauracion->query('SELECT eliminado FROM vw_gestalo_inmuebles WHERE idInmueble=3')->fetchColumn() === 1,
        'El fallo de alojamiento no revierte la restauración del inmueble.');
}
$restauracion->exec('DROP TRIGGER fallo_restauracion');
gestaloRestaurarInmueble($restauracion, 1, 3, $confirmadosRestauracion);
comprobarNombreUnidad((int) $restauracion->query('SELECT eliminado FROM vw_gestalo_alojamientos WHERE idAlojamiento=4')->fetchColumn() === 0,
    'No se restaura el alojamiento único junto con su inmueble.');
$restauracion->exec('INSERT INTO vw_gestalo_configuracion_empresa VALUES (1, 0)');
$_POST = ['empresa' => '1', 'csrf' => $_SESSION['csrf'], 'idInmueble' => '6'];
$sinPopupRestaurar = gestaloLeerDecision('inmueble_restaurar', 1, $_SESSION['csrf']);
comprobarNombreUnidad(gestaloConfirmarProcesamiento($sinPopupRestaurar, $restauracion, 'inmueble_restaurar', 1, 'Empresa')
    && $sinPopupRestaurar['pendiente'] === null, 'No se omite la confirmación desactivada al restaurar.');
gestaloRestaurarInmueble($restauracion, 1, 6, $sinPopupRestaurar['antes']);
comprobarNombreUnidad((int) $restauracion->query('SELECT eliminado FROM vw_gestalo_inmuebles WHERE idInmueble=6')->fetchColumn() === 0,
    'No se restaura el inmueble con las confirmaciones desactivadas.');
$alojamientosMenu = gestaloListarAlojamientos($pdo, 1);
$menuInmuebles = gestaloInmueblesMenu(gestaloListarInmueblesNoEliminados($pdo, 1), 1, $alojamientosMenu);
comprobarNombreUnidad(array_column(array_filter($menuInmuebles, 'is_array'), 0)
        === ['Edificio', 'Sin habitaciones', 'Casa']
        && $menuInmuebles[2] === '-',
    'El menú de reservas no muestra primero los inmuebles y después los inmuebles-alojamientos.');
$casaMenu = array_values(array_filter($menuInmuebles, static fn(array $item): bool => $item[0] === 'Casa'));
comprobarNombreUnidad($casaMenu[0][1] === null && str_ends_with($casaMenu[0][2], 'calendario.php?id=1&empresa=1'),
    'El inmueble que es alojamiento no abre directamente su calendario.');
$listasMenu = gestaloListasMenu($alojamientosMenu, 1, []);
comprobarNombreUnidad($listasMenu['disponibles'][0][0] === 'Casa'
    && $listasMenu['disponibles'][0][1] === null
    && str_ends_with($listasMenu['disponibles'][0][2], 'calendario.php?id=1&empresa=1')
    && $listasMenu['disponibles'][1][1][0][0] === 'Habitación',
    'Disponibles no distingue el acceso directo del grupo de habitaciones.');
$menuVacio = array_values(array_filter($menuInmuebles, static fn(array $item): bool => $item[0] === 'Sin habitaciones'));
comprobarNombreUnidad(count($menuVacio) === 1 && $menuVacio[0][1] === []
    && $menuVacio[0][2] === null && $menuVacio[0][5] === 'No hay alojamientos habilitados.'
    && !array_intersect(['No habilitado', 'Empresa ajena', 'Eliminado'], array_column($menuInmuebles, 0)),
    'El menú no muestra el grupo vacío o incluye inmuebles excluidos.');
$edificioMenu = array_values(array_filter($menuInmuebles, static fn(array $item): bool => $item[0] === 'Edificio'))[0];
comprobarNombreUnidad($edificioMenu[2] === null && count($edificioMenu[1]) === 1
    && $edificioMenu[1][0][0] === 'Habitación'
    && str_ends_with($edificioMenu[1][0][2], 'calendario.php?id=2&empresa=1'),
    'El inmueble no despliega un acceso directo al calendario de su alojamiento.');
$multiUnidad = $alojamientosMenu[1];
$multiUnidad['idAlojamiento'] = 27;
$multiUnidad['nombreAlojamiento'] = 'Ocupado';
$multiUnidad['disponible'] = 0;
$menuMixto = gestaloInmueblesMenu([$listado[1]], 1, [$alojamientosMenu[1], $multiUnidad]);
comprobarNombreUnidad(count($menuMixto[0][1]) === 2
    && str_ends_with($menuMixto[0][1][1][2], 'calendario.php?id=27&empresa=1'),
    'El submenu no contiene alojamientos disponibles y ocupados.');
$menuMultiempresa = gestaloInmueblesMenu(gestaloListarInmueblesNoEliminados($pdo, 1), null, $alojamientosMenu);
comprobarNombreUnidad(!str_contains($menuMultiempresa[0][2], '&empresa=')
    && !str_contains($menuMultiempresa[1][1][0][2], '&empresa='),
    'El menú multiempresa no delega la empresa al anfitrión.');
$datosUnidadMenu = [
    'idInmueble' => 51, 'nombreInmueble' => 'Unidad', 'esAlojamiento' => 1,
    'idAlojamiento' => 73, 'nombreAlojamiento' => 'Unidad', 'disponible' => 1,
];
$menuUnidad = gestaloInmueblesMenu(
    [['idInmueble' => 51, 'nombreInmueble' => 'Unidad', 'esAlojamiento' => 1, 'habilitado' => 1]],
    1,
    [$datosUnidadMenu]
);
comprobarNombreUnidad(str_ends_with($menuUnidad[0][2], 'calendario.php?id=73&empresa=1'),
    'El enlace utiliza el identificador de inmueble en lugar del alojamiento.');
try {
    gestaloListasMenu([$datosUnidadMenu, array_replace($datosUnidadMenu, ['idAlojamiento' => 74, 'disponible' => 0])], null, []);
    throw new RuntimeException('Acepta varios alojamientos únicos habilitados.');
} catch (UnexpectedValueException $e) {
    comprobarNombreUnidad(str_contains($e->getMessage(), 'varios alojamientos'), 'No informa la inconsistencia de alojamientos.');
}
$pdo->exec('UPDATE vw_gestalo_alojamientos SET disponible=0 WHERE idAlojamiento=1');
$ocupados = gestaloListasMenu(gestaloListarAlojamientos($pdo, 1), 1, [])['ocupados'];
comprobarNombreUnidad(count($ocupados) === 1 && $ocupados[0][1] === null
    && str_ends_with($ocupados[0][2], 'calendario.php?id=1&empresa=1'),
    'Ocupados no abre directamente el calendario del alojamiento único.');
$pdo->exec('UPDATE vw_gestalo_alojamientos SET habilitado=0 WHERE idAlojamiento=1');
$unicosDeshabilitados = gestaloAlojamientosUnicosMenu(gestaloListarAlojamientos($pdo, 1));
comprobarNombreUnidad(!isset($unicosDeshabilitados[1]), 'Incluye un alojamiento único deshabilitado.');
$pdo->exec('UPDATE vw_gestalo_alojamientos SET habilitado=1, disponible=1 WHERE idAlojamiento=1');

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
$_SESSION = ['csrf' => str_repeat('c', 64), 'usuario_id' => 1];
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
$pdo->exec('CREATE TABLE reservas (idEstancia INTEGER, previstoCheckIn TEXT, previstoCheckOut TEXT)');
$pdo->exec("INSERT INTO reservas VALUES (1, '2026-12-20 15:00:00', '2026-12-21 11:00:00')");
gestaloActualizarInmueble($pdo, 1, $id, 'Casa actualizada', 'Calle', 'America/Lima', '16:30', '10:15', $unidad, $guardada);
$guardada = gestaloDatosEdicionInmueble($pdo, 1, $id);
comprobarNombreUnidad($guardada['inmueble']['nombreInmueble'] === 'Casa actualizada'
    && $guardada['alojamiento']['nombreAlojamiento'] === 'Casa actualizada'
    && $guardada['inmueble']['horaEntrada'] === '16:30:00'
    && $guardada['inmueble']['horaSalida'] === '10:15:00'
    && $pdo->query('SELECT previstoCheckIn FROM reservas WHERE idEstancia = 1')->fetchColumn() === '2026-12-20 15:00:00'
    && $pdo->query('SELECT previstoCheckOut FROM reservas WHERE idEstancia = 1')->fetchColumn() === '2026-12-21 11:00:00',
    'Editar no actualiza los horarios o modifica una reserva ya guardada.');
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
