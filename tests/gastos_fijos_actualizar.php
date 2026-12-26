<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Confirmaciones/confirmaciones.php';

class ConsultaGastoActualizacionSimulada extends PDOStatement
{
    private array $filas = [];
    public function __construct(private ConexionGastoActualizacionSimulada $conexion, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        if (str_contains($this->sql, 'FROM vw_gestalo_inmuebles')) {
            $this->filas = [['idInmueble' => 12, 'idEmpresa' => 1, 'nombreInmueble' => 'Casa',
                'direccionInmueble' => 'Calle 1', 'zonaHoraria' => 'America/Lima',
                'horaEntrada' => '15:00:00', 'horaSalida' => '11:00:00',
                'habilitado' => 1, 'esAlojamiento' => 0, 'eliminado' => 0]];
        } elseif (str_contains($this->sql, 'sp_gestalo_gastos_mensuales_listar')) {
            if ($this->conexion->falloLectura) {
                throw new PDOException('No se pudieron consultar los gastos.');
            }
            $this->filas = $this->conexion->gastos;
        } elseif (str_contains($this->sql, 'sp_gestalo_gastos_mensuales_historial_cargos')) {
            $this->filas = $this->conexion->cargos;
        } elseif (str_contains($this->sql, 'sp_gestalo_gastos_mensuales_guardar')) {
            $this->conexion->parametros = $params;
        } elseif (str_contains($this->sql, 'sp_gestalo_actualizar_inmueble_con_gastos')) {
            $this->conexion->parametrosLote = $params;
        }
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return array_shift($this->filas) ?? false;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->filas; }
    public function fetchColumn(int $column = 0): mixed
    {
        if (str_contains($this->sql, 'SELECT 1 FROM vw_gestalo_inmuebles')) return false;
        return str_contains($this->sql, 'vw_gestalo_configuracion_empresa') ? $this->conexion->confirmaciones : 1;
    }
    public function closeCursor(): bool { return true; }
}

class ConexionGastoActualizacionSimulada extends PDO
{
    public array $gastos = [[
        'idGasto' => 5, 'tipoGasto' => 'alquiler', 'nombreGasto' => 'Alquiler',
        'configurado' => 1, 'importe' => '10.00', 'moneda' => 'PEN', 'diaCobro' => 1,
        'habilitado' => 1, 'versionActual' => 2,
    ]];
    public array $cargos = [];
    public ?array $parametros = null;
    public ?array $parametrosLote = null;
    public int $confirmaciones = 1;
    public bool $transaccion = false;
    public bool $falloLectura = false;
    public function __construct() {}
    public function inTransaction(): bool { return $this->transaccion; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new ConsultaGastoActualizacionSimulada($this, $query);
    }
}

$pdo = new ConexionGastoActualizacionSimulada();
$_SESSION = ['usuario_id' => 9, 'csrf' => 'token'];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['accion' => 'gasto_mensual', 'accionGasto' => 'actualizar', 'idInmueble' => '12',
    'idGasto' => '5', 'revision' => '2', 'gastoActivo' => '1', 'importe' => '12.5', 'moneda' => 'PEN', 'diaCobro' => '31'];
$postValido = $_POST;
$otroFormulario = array_replace($postValido, ['importe' => '15.00']);
$preparado = gestaloPrepararGestionGasto($pdo, 1, 9, 'Empresa', $otroFormulario);
if ($preparado['datos']['importe'] !== '15.00' || $_POST !== $postValido) {
    throw new RuntimeException('Preparar un formulario explícito no debe modificar ni usar los datos de otro formulario.');
}
unset($_POST['gastoActivo']);
try {
    gestaloPrepararGestionGasto($pdo, 1, 9, 'Empresa');
    throw new RuntimeException('No debe guardarse un gasto fijo con la casilla desmarcada.');
} catch (InvalidArgumentException $e) {
    // Esperado.
}
$_POST = $postValido;
$estado = gestaloLeerDecision('gasto_mensual', 1, 'token');
if (gestaloConfirmarProcesamiento($estado, $pdo, 'gasto_mensual', 1, 'Empresa')) {
    throw new RuntimeException('La actualización debe pedir confirmación.');
}
$_POST = ['empresa' => '1', 'csrf' => 'token', 'gestalo_token' => $estado['pendiente']['token'],
    'gestalo_decision' => 'aceptar', 'accion' => 'gasto_mensual'];
$aceptada = gestaloLeerDecision('gasto_mensual', 1, 'token');
if (!gestaloConfirmarProcesamiento($aceptada, $pdo, 'gasto_mensual', 1, 'Empresa')) {
    throw new RuntimeException('No se pudo confirmar el gasto.');
}
gestaloGuardarGestionGasto($pdo, 1, 9, $aceptada);
if (array_slice($pdo->parametros, 0, 10) !== [1, 9, 12, 5, 'actualizar', 2, null, '12.50', 'PEN', 31]) {
    throw new RuntimeException('El procedimiento no recibió la configuración confirmada.');
}

$_POST = ['accion' => 'gasto_mensual', 'accionGasto' => 'actualizar', 'idInmueble' => '12',
    'idGasto' => '5', 'revision' => '2', 'gastoActivo' => '1', 'importe' => '010.0', 'moneda' => 'PEN', 'diaCobro' => '01'];
$sinCambios = gestaloPrepararGestionGasto($pdo, 1, 9, 'Empresa');
if (!$sinCambios['sinCambios'] || !str_contains(end($sinCambios['detalles'])['nuevo'], 'no se modificará')) {
    throw new RuntimeException('Guardar valores equivalentes debe conservar el cargo actual.');
}
$pdo->confirmaciones = 0;
$estado = gestaloLeerDecision('gasto_mensual', 1, 'token');
if (!gestaloConfirmarProcesamiento($estado, $pdo, 'gasto_mensual', 1, 'Empresa') || !$estado['sinCambios']) {
    throw new RuntimeException('El guardado sin confirmación debe respetar que no hay cambios.');
}
$pdo->confirmaciones = 1;
$estado = gestaloLeerDecision('gasto_mensual', 1, 'token');
if (gestaloConfirmarProcesamiento($estado, $pdo, 'gasto_mensual', 1, 'Empresa')
    || !$estado['pendiente']['sinCambios']) {
    throw new RuntimeException('La confirmación debe indicar que no hay cambios.');
}
$_POST = ['empresa' => '1', 'csrf' => 'token', 'gestalo_token' => $estado['pendiente']['token'],
    'gestalo_decision' => 'aceptar', 'accion' => 'gasto_mensual'];
$aceptada = gestaloLeerDecision('gasto_mensual', 1, 'token');
if (!gestaloConfirmarProcesamiento($aceptada, $pdo, 'gasto_mensual', 1, 'Empresa') || !$aceptada['sinCambios']) {
    throw new RuntimeException('La confirmación no conservó la ausencia de cambios.');
}
$pdo->parametros = null;
if (gestaloGuardarGestionGasto($pdo, 1, 9, $aceptada) || $pdo->parametros !== null) {
    throw new RuntimeException('Un gasto sin cambios no debe modificar el cargo ni llamar al procedimiento.');
}
$_POST['importe'] = '10.01';
if (gestaloPrepararGestionGasto($pdo, 1, 9, 'Empresa')['sinCambios']) {
    throw new RuntimeException('Un importe distinto debe guardarse.');
}
$pdo->gastos[0]['configurado'] = 0;
$pdo->gastos[0]['habilitado'] = 0;
$pdo->gastos[0]['versionActual'] = 0;
$_POST['importe'] = '10.00';
$_POST['revision'] = '0';
if (gestaloPrepararGestionGasto($pdo, 1, 9, 'Empresa')['sinCambios']) {
    throw new RuntimeException('Activar un gasto sin configurar debe guardarse.');
}
$activacion = gestaloPrepararLoteGastos($pdo, 1, 9, 12, 'Empresa', [[
    'accionGasto' => 'actualizar', 'idGasto' => '5', 'revision' => '0', 'gastoActivo' => '1',
    'importe' => '10.00', 'moneda' => 'PEN', 'diaCobro' => '1',
]]);
$operacionesActivacion = gestaloOperacionesLoteGastos($activacion);
if (count($operacionesActivacion) !== 1 || $operacionesActivacion[0]['accion'] !== 'actualizar'
    || $operacionesActivacion[0]['idGasto'] !== 5 || $operacionesActivacion[0]['revisionEsperada'] !== 0
    || $operacionesActivacion[0]['importe'] !== '10.00') {
    throw new RuntimeException('El lote debe incluir la activación del gasto fijo sin configurar.');
}
$activacionCero = gestaloPrepararLoteGastos($pdo, 1, 9, 12, 'Empresa', [[
    'accionGasto' => 'actualizar', 'idGasto' => '5', 'revision' => '0', 'gastoActivo' => '1',
    'importe' => '0', 'moneda' => 'PEN', 'diaCobro' => '31',
]]);
if (gestaloOperacionesLoteGastos($activacionCero)[0]['importe'] !== '0.00') {
    throw new RuntimeException('La activación conjunta debe admitir un importe igual a cero.');
}
$pdo->gastos[0]['configurado'] = 1;
$pdo->gastos[0]['habilitado'] = 1;
$pdo->gastos[0]['versionActual'] = 2;
$_POST['revision'] = '2';
$pdo->gastos[0]['tipoGasto'] = 'personalizado';
$pdo->gastos[0]['nombreGasto'] = 'Internet';
$_POST['nombre'] = ' Internet ';
if (!gestaloPrepararGestionGasto($pdo, 1, 9, 'Empresa')['sinCambios']) {
    throw new RuntimeException('El nombre personalizado equivalente no debe modificar el gasto.');
}
$_POST['nombre'] = 'Telefonía';
if (gestaloPrepararGestionGasto($pdo, 1, 9, 'Empresa')['sinCambios']) {
    throw new RuntimeException('Un nombre personalizado distinto debe guardarse.');
}
$pdo->gastos[0]['tipoGasto'] = 'alquiler';
$pdo->gastos[0]['nombreGasto'] = 'Alquiler';

$fecha = new DateTimeImmutable('now', new DateTimeZone('America/Lima'));
$pdo->cargos = [['periodoAnio' => $fecha->format('Y'), 'periodoMes' => $fecha->format('n'),
    'versionCargo' => 3, 'estado' => 'vigente', 'importe' => '10.00', 'moneda' => 'PEN',
    'zonaHoraria' => 'America/Bogota']];
$_POST = ['accion' => 'gasto_mensual', 'accionGasto' => 'deshabilitar', 'idInmueble' => '12',
    'idGasto' => '5', 'revision' => '2', 'periodoCargo' => $fecha->format('Y-m'),
    'versionCargo' => '3', 'decisionCargo' => 'mantener'];
$preparada = gestaloPrepararGestionGasto($pdo, 1, 9, 'Empresa');
$lote = gestaloPrepararLoteGastos($pdo, 1, 9, 12, 'Empresa', [array_diff_key($_POST, ['idInmueble' => true, 'accion' => true])]);
$operaciones = gestaloOperacionesLoteGastos($lote);
if ($operaciones[0]['cargoEsperado']['zonaPeriodoConfirmado'] !== 'America/Lima'
    || $operaciones[0]['cargoEsperado']['zonaCargoHoraria'] !== 'America/Bogota'
    || $operaciones[0]['cargoEsperado']['versionCargo'] !== 3) {
    throw new RuntimeException('El lote debe preservar el periodo y la versión y zona históricas del cargo.');
}
try {
    gestaloPrepararLoteGastos($pdo, 1, 9, 12, 'Empresa', array_fill(0, 2, array_diff_key($_POST, ['idInmueble' => true, 'accion' => true])));
    throw new RuntimeException('El lote no debe admitir gastos duplicados.');
} catch (InvalidArgumentException $e) {
    // Esperado.
}
gestaloGuardarGestionGasto($pdo, 1, 9, $preparada);
if ($pdo->parametros[13] !== 'mantener' || $pdo->parametros[7] !== null) {
    throw new RuntimeException('La decisión sobre el cargo no se conservó.');
}
foreach ([
    ['revision' => '1'],
    ['versionCargo' => '2'],
    ['periodoCargo' => '2000-01'],
    ['decisionCargo' => 'crear'],
    ['accionGasto' => 'eliminar_personalizado'],
    ['gastoActivo' => '1'],
] as $cambio) {
    $original = $_POST;
    $_POST = array_replace($_POST, $cambio);
    try {
        gestaloPrepararGestionGasto($pdo, 1, 9, 'Empresa');
        throw new RuntimeException('Se aceptó una acción o estado de gasto inválido.');
    } catch (DomainException | InvalidArgumentException $e) {
        // Esperado.
    }
    $_POST = $original;
}
$pdo->cargos = [];
$_POST['versionCargo'] = 'ausente';
$_POST['decisionCargo'] = 'sin_cargo';
$preparada = gestaloPrepararGestionGasto($pdo, 1, 9, 'Empresa');
if ($preparada['datos']['decisionCargo'] !== 'sin_cargo' || $preparada['antes']['cargo'] !== null) {
    throw new RuntimeException('No se respetó la decisión de no crear un cargo.');
}
$_POST = ['accion' => 'gasto_mensual', 'accionGasto' => 'crear_personalizado', 'idInmueble' => '12',
    'nombre' => 'Internet', 'importe' => '0', 'moneda' => 'PEN', 'diaCobro' => '15'];
$preparada = gestaloPrepararGestionGasto($pdo, 1, 9, 'Empresa');
gestaloGuardarGestionGasto($pdo, 1, 9, $preparada);
if ($pdo->parametros[3] !== null || $pdo->parametros[5] !== null
    || $pdo->parametros[6] !== 'Internet' || $pdo->parametros[7] !== '0.00') {
    throw new RuntimeException('No se creó correctamente el gasto personalizado.');
}
$pdo->gastos[0]['tipoGasto'] = 'personalizado';
$pdo->gastos[0]['nombreGasto'] = 'Internet';
$pdo->confirmaciones = 0;
$_POST = ['accion' => 'gasto_mensual', 'accionGasto' => 'eliminar_personalizado', 'idInmueble' => '12',
    'idGasto' => '5', 'revision' => '2', 'periodoCargo' => $fecha->format('Y-m'),
    'versionCargo' => 'ausente', 'decisionCargo' => 'sin_cargo'];
$estado = gestaloLeerDecision('gasto_mensual', 1, 'token');
if (gestaloConfirmarProcesamiento($estado, $pdo, 'gasto_mensual', 1, 'Empresa')
    || !in_array('Acción irreversible', array_column($estado['pendiente']['detalles'], 'etiqueta'), true)) {
    throw new RuntimeException('Eliminar un gasto debe advertir y exigir confirmación incluso si está desactivada.');
}
$eliminacionLote = array_diff_key($_POST, ['idInmueble' => true, 'accion' => true]);
$_POST = ['idInmueble' => '12', 'nombreInmueble' => 'Casa', 'direccionInmueble' => 'Calle 1',
    'zonaHoraria' => 'America/Lima', 'horaEntrada' => '15:00', 'horaSalida' => '11:00',
    'gastosLote' => json_encode([$eliminacionLote])];
$estado = gestaloLeerDecision('inmueble_actualizar', 1, 'token');
if (gestaloConfirmarProcesamiento($estado, $pdo, 'inmueble_actualizar', 1, 'Empresa')
    || !in_array('Acción irreversible', array_column($estado['pendiente']['detalles'], 'etiqueta'), true)) {
    throw new RuntimeException('Eliminar un gasto en el lote debe exigir la misma advertencia.');
}
$pdo->gastos[0]['tipoGasto'] = 'alquiler';
$pdo->gastos[0]['nombreGasto'] = 'Alquiler';
$pdo->gastos[0]['habilitado'] = 0;
$_POST = ['accion' => 'gasto_mensual', 'accionGasto' => 'reactivar', 'idInmueble' => '12',
    'idGasto' => '5', 'revision' => '2', 'gastoActivo' => '1', 'importe' => '10', 'moneda' => 'PEN', 'diaCobro' => '1'];
$preparada = gestaloPrepararGestionGasto($pdo, 1, 9, 'Empresa');
if ($preparada['datos']['accionGasto'] !== 'reactivar' || $preparada['sinCambios']) {
    throw new RuntimeException('No se preparó la reactivación del gasto.');
}
$pdo->confirmaciones = 0;
$estado = gestaloLeerDecision('gasto_mensual', 1, 'token');
if (gestaloConfirmarProcesamiento($estado, $pdo, 'gasto_mensual', 1, 'Empresa')
    || $estado['pendiente'] === null) {
    throw new RuntimeException('La reactivación siempre debe pedir confirmación.');
}

$pdo->gastos[0]['habilitado'] = 1;
$pdo->confirmaciones = 1;
$formulariosLote = [
    ['accionGasto' => 'actualizar', 'idGasto' => '5', 'revision' => '2', 'gastoActivo' => '1',
        'importe' => '12.50', 'moneda' => 'PEN', 'diaCobro' => '1'],
    ['accionGasto' => 'crear_personalizado', 'nombre' => 'Internet',
        'importe' => '20.00', 'moneda' => 'PEN', 'diaCobro' => '15'],
];
$_POST = ['accion' => 'inmueble_actualizar', 'idInmueble' => '12',
    'nombreInmueble' => 'Casa nueva', 'direccionInmueble' => 'Calle 1', 'zonaHoraria' => 'America/Lima',
    'horaEntrada' => '15:00', 'horaSalida' => '11:00', 'gastosLote' => json_encode($formulariosLote)];
$estado = gestaloLeerDecision('inmueble_actualizar', 1, 'token');
if (gestaloConfirmarProcesamiento($estado, $pdo, 'inmueble_actualizar', 1, 'Empresa')) {
    throw new RuntimeException('La actualización conjunta debe solicitar confirmación.');
}
$detalles = $estado['pendiente']['detalles'];
if (count(array_filter($detalles, static fn(array $detalle): bool => ($detalle['etiqueta'] ?? '') === 'Cambio pendiente — Gasto')) !== 2) {
    throw new RuntimeException('La confirmación debe mostrar ambos gastos pendientes.');
}
if (!in_array(['etiqueta' => 'Gasto fijo guardado — Alquiler',
    'nuevo' => '10.00 PEN al mes; día de pago 1; activo'], $detalles, true)) {
    throw new RuntimeException('La confirmación debe distinguir el gasto guardado del cambio pendiente.');
}
$_POST = ['empresa' => '1', 'csrf' => 'token', 'gestalo_token' => $estado['pendiente']['token'],
    'gestalo_decision' => 'aceptar'];
$estado = gestaloLeerDecision('inmueble_actualizar', 1, 'token');
if (!gestaloConfirmarProcesamiento($estado, $pdo, 'inmueble_actualizar', 1, 'Empresa')) {
    throw new RuntimeException('No se pudo confirmar la actualización conjunta.');
}
gestaloActualizarInmuebleConGastos($pdo, 1, 12, 9, 'Casa nueva', 'Calle 1',
    'America/Lima', '15:00', '11:00', null, $estado['antes']);
$parametros = $pdo->parametrosLote;
$snapshot = json_decode($parametros[3], true, 64, JSON_THROW_ON_ERROR);
$operaciones = json_decode($parametros[15], true, 64, JSON_THROW_ON_ERROR);
if (count($parametros) !== 16 || array_slice($parametros, 0, 3) !== [1, 9, 12]
    || $snapshot['inmueble']['nombreInmueble'] !== 'Casa' || $snapshot['alojamiento'] !== null
    || $parametros[4] !== 'Casa nueva' || count($operaciones) !== 2
    || $operaciones[0]['accion'] !== 'actualizar' || $operaciones[0]['importe'] !== '12.50'
    || $operaciones[1]['accion'] !== 'crear_personalizado' || $operaciones[1]['nombrePersonalizado'] !== 'Internet') {
    throw new RuntimeException('El procedimiento de lote no recibió el inmueble y ambos gastos confirmados.');
}
$conAlojamiento = $estado['antes'];
$conAlojamiento['inmueble']['esAlojamiento'] = 1;
$conAlojamiento['alojamiento'] = [
    'idAlojamiento' => 42, 'nombreAlojamiento' => 'Casa', 'tipoMoneda' => 'PEN', 'precio' => '50.00',
    'disponible' => 1, 'habilitado' => 1, 'descripcion' => 'Anterior', 'eliminado' => 0,
];
gestaloActualizarInmuebleConGastos($pdo, 1, 12, 9, 'Casa nueva', 'Calle 1',
    'America/Lima', '15:00', '11:00', ['descripcion' => 'Nueva', 'tipoMoneda' => 'USD',
        'precio' => '75', 'disponible' => true, 'habilitado' => false], $conAlojamiento);
$snapshotAlojamiento = json_decode($pdo->parametrosLote[3], true, 64, JSON_THROW_ON_ERROR);
if ($snapshotAlojamiento['alojamiento']['idAlojamiento'] !== 42
    || $snapshotAlojamiento['alojamiento']['precio'] !== '50.00'
    || array_slice($pdo->parametrosLote, 10, 5) !== ['USD', '75.00', 'Nueva', 1, 0]) {
    throw new RuntimeException('El alojamiento único debe incluirse en la misma operación y snapshot.');
}
$pdo->transaccion = true;
try {
    gestaloActualizarInmuebleConGastos($pdo, 1, 12, 9, 'Casa nueva', 'Calle 1',
        'America/Lima', '15:00', '11:00', null, $estado['antes']);
    throw new RuntimeException('No debe usarse una conexión con transacción activa para el lote.');
} catch (InvalidArgumentException $e) {
    // Esperado.
}
$pdo->transaccion = false;
$gastosOriginales = $pdo->gastos;
$pdo->gastos[] = ['idGasto' => 7, 'tipoGasto' => 'mantenimiento', 'nombreGasto' => 'Mantenimiento',
    'configurado' => 1, 'importe' => '35.00', 'moneda' => 'USD', 'diaCobro' => 8,
    'habilitado' => 0, 'versionActual' => 3];
$pdo->gastos[] = ['idGasto' => 8, 'tipoGasto' => 'administracion', 'nombreGasto' => 'Administracion',
    'configurado' => 0, 'importe' => null, 'moneda' => null, 'diaCobro' => null,
    'habilitado' => 0, 'versionActual' => 0];
$pdo->gastos[] = ['idGasto' => 6, 'tipoGasto' => 'personalizado', 'nombreGasto' => '<Internet>',
    'configurado' => 1, 'importe' => '0.00', 'moneda' => 'PEN', 'diaCobro' => 4,
    'habilitado' => 1, 'versionActual' => 1];
$_POST = ['idInmueble' => '12', 'nombreInmueble' => 'Casa', 'direccionInmueble' => 'Calle 1',
    'zonaHoraria' => 'America/Lima', 'horaEntrada' => '15:00', 'horaSalida' => '11:00'];
$preparada = gestaloDatosConfirmacion($pdo, 'inmueble_actualizar', 1, 'Empresa');
if (!$preparada['sinCambios']
    || !in_array(['etiqueta' => 'Gasto fijo guardado — Mantenimiento',
        'nuevo' => '35.00 USD al mes; día de pago 8; deshabilitado'], $preparada['detalles'], true)
    || !in_array(['etiqueta' => 'Gasto fijo guardado — <Internet>',
        'nuevo' => '0.00 PEN al mes; día de pago 4; activo'], $preparada['detalles'], true)
    || count(array_filter($preparada['detalles'], static fn(array $detalle): bool =>
        str_starts_with($detalle['etiqueta'], 'Gasto fijo guardado — '))) !== 3) {
    throw new RuntimeException('Deben mostrarse todos los gastos configurados, incluso deshabilitados y con importe cero.');
}
$estado = gestaloLeerDecision('inmueble_actualizar', 1, 'token');
gestaloConfirmarProcesamiento($estado, $pdo, 'inmueble_actualizar', 1, 'Empresa');
require_once __DIR__ . '/../Modulos/GESTALO/Configuracion/util/interacciones.php';
ob_start();
gestaloMostrarInteracciones($estado);
$popup = ob_get_clean();
if (!str_contains($popup, 'Gasto fijo guardado — &lt;Internet&gt;')
    || !str_contains($popup, '35.00 USD al mes; día de pago 8; deshabilitado')) {
    throw new RuntimeException('El popup debe mostrar los gastos guardados y escapar sus nombres.');
}
$pdo->gastos[1]['importe'] = '36.00';
$_POST = ['empresa' => '1', 'csrf' => 'token', 'gestalo_token' => $estado['pendiente']['token'],
    'gestalo_decision' => 'aceptar'];
$aceptada = gestaloLeerDecision('inmueble_actualizar', 1, 'token');
try {
    gestaloConfirmarProcesamiento($aceptada, $pdo, 'inmueble_actualizar', 1, 'Empresa');
    throw new RuntimeException('Un gasto mostrado que cambió debe exigir una nueva confirmación.');
} catch (DomainException $e) {
    // Esperado.
}
$_POST = ['idInmueble' => '12', 'nombreInmueble' => 'Casa', 'direccionInmueble' => 'Calle 1',
    'zonaHoraria' => 'America/Lima', 'horaEntrada' => '15:00', 'horaSalida' => '11:00'];
$pdo->gastos = [$pdo->gastos[2]];
$vacia = gestaloDatosConfirmacion($pdo, 'inmueble_actualizar', 1, 'Empresa');
if (!in_array(['etiqueta' => 'Gastos fijos guardados', 'nuevo' => 'No hay gastos fijos configurados.'], $vacia['detalles'], true)) {
    throw new RuntimeException('Debe indicarse cuando no hay gastos configurados.');
}
$pdo->falloLectura = true;
try {
    gestaloDatosConfirmacion($pdo, 'inmueble_actualizar', 1, 'Empresa');
    throw new RuntimeException('Un error al consultar gastos no debe presentarse como una lista vacía.');
} catch (PDOException $e) {
    // Esperado.
}
$pdo->falloLectura = false;
$pdo->gastos = $gastosOriginales;
$_POST = ['idInmueble' => '12', 'nombreInmueble' => 'Casa', 'direccionInmueble' => 'Calle 1',
    'zonaHoraria' => 'America/Lima', 'horaEntrada' => '15:00', 'horaSalida' => '11:00',
    'gastosLote' => json_encode([array_replace($formulariosLote[0], ['importe' => '10.00'])])];
$sinCambiosConjunto = gestaloDatosConfirmacion($pdo, 'inmueble_actualizar', 1, 'Empresa');
if (!$sinCambiosConjunto['sinCambios'] || gestaloOperacionesLoteGastos($sinCambiosConjunto['antes']['gastosLote']) !== []
    || count(array_filter($sinCambiosConjunto['detalles'], static fn(array $detalle): bool =>
        str_starts_with($detalle['etiqueta'], 'Cambio pendiente — '))) !== 0) {
    throw new RuntimeException('Una edición conjunta equivalente no debe generar operaciones de gasto.');
}
$pdo->gastos[0]['habilitado'] = 0;
$_POST['gastosLote'] = json_encode([array_replace($formulariosLote[0], ['accionGasto' => 'reactivar'])]);
$reactivacion = gestaloDatosConfirmacion($pdo, 'inmueble_actualizar', 1, 'Empresa');
if (!$reactivacion['confirmacionObligatoria']) {
    throw new RuntimeException('La reactivación conjunta debe exigir confirmación.');
}
$pdo->gastos[0]['habilitado'] = 1;
$_POST['gastosLote'] = '{}';
try {
    gestaloDatosConfirmacion($pdo, 'inmueble_actualizar', 1, 'Empresa');
    throw new RuntimeException('Un objeto JSON no debe aceptarse como lista de gastos.');
} catch (InvalidArgumentException $e) {
    // Esperado.
}

require_once __DIR__ . '/../Modulos/GESTALO/Configuracion/util/moneda.php';
$inmueble = ['nombreInmueble' => 'Casa'];
$idEmpresa = 1;
$idInmueble = 12;
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$pdo->gastos[0]['habilitado'] = 1;
$gastosMensuales = $pdo->gastos;
$gastosMensuales[] = ['idGasto' => 7, 'tipoGasto' => 'mantenimiento', 'nombreGasto' => 'Mantenimiento',
    'configurado' => 1, 'importe' => '35.00', 'moneda' => 'PEN', 'diaCobro' => 8,
    'habilitado' => 0, 'versionActual' => 3];
$gastosMensuales[] = ['idGasto' => 8, 'tipoGasto' => 'administracion', 'nombreGasto' => 'Administracion',
    'configurado' => 0, 'importe' => null, 'moneda' => null, 'diaCobro' => null,
    'habilitado' => 0, 'versionActual' => 0];
$gastosMensuales[] = ['idGasto' => 6, 'tipoGasto' => 'personalizado', 'nombreGasto' => '<Internet>',
    'configurado' => 1, 'importe' => '20.00', 'moneda' => 'PEN', 'diaCobro' => 4,
    'habilitado' => 1, 'versionActual' => 1];
$cargosActuales = [5 => null, 6 => ['versionCargo' => '1', 'estado' => 'vigente',
    'importe' => '20.00', 'moneda' => 'PEN']];
$fechaGastos = $fecha;
$accionInteraccion = 'inmueble_actualizar';
$monedaPreferida = 'PEN';
$errorGastos = '';
$urlRecargaGastos = 'actualizar.php?empresa=1&idInmueble=12&embed=1#gastos-mensuales';
$_POST = [];
ob_start();
require __DIR__ . '/../Modulos/GESTALO/Configuracion/MisPropiedades/Inmuebles/Actualizar/gastos.php';
$html = ob_get_clean();
$dom = new DOMDocument();
@$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
$xpath = new DOMXPath($dom);
if ($xpath->query('//form//form')->length !== 0
    || $xpath->query('//form[contains(@class,"gasto-fijo")]//input[@class="gasto-activo"]')->length !== 3
    || $xpath->query('//input[@class="gasto-activo" and @checked]')->length !== 1
    || $xpath->query('//input[@class="gasto-activo" and @checked and @aria-controls="campos-gasto-5"]')->length !== 1
    || $xpath->query('//input[@class="gasto-activo" and not(@checked) and @aria-controls="campos-gasto-7"]')->length !== 1
    || $xpath->query('//input[@class="gasto-activo" and not(@checked) and @aria-controls="campos-gasto-8"]')->length !== 1
    || $xpath->query('//form[input[@name="idGasto" and @value="8"]]//button[not(ancestor::noscript) and @name="accionGasto"]')->length !== 0
    || $xpath->query('//form[input[@name="idGasto" and @value="8"]]//noscript/button[@name="accionGasto" and @value="actualizar"]')->length !== 1
    || $xpath->query('//form[input[@name="idGasto" and @value="5"]]//button[@name="accionGasto" and @value="actualizar"]')->length !== 1
    || $xpath->query('//form[input[@name="idGasto" and @value="7"]]//button[@name="accionGasto" and @value="reactivar"]')->length !== 1
    || $xpath->query('//button[@id="agregar-gasto" and @type="button"]')->length !== 1
    || $xpath->query('//select[@name="decisionCargo"]/option[@value="sin_cargo"]')->length !== 1
    || $xpath->query('//select[@name="decisionCargo"]/option[@value="mantener"]')->length !== 1
    || $xpath->query('//button[@value="eliminar_personalizado"]')->length !== 1
    || !str_contains($html, '&lt;Internet&gt;')) {
    throw new RuntimeException('El formulario no muestra las decisiones y gastos de forma segura.');
}
$_POST = ['idGasto' => '7', 'revision' => '2', 'accionGasto' => 'reactivar', 'importe' => '36', 'moneda' => 'PEN', 'diaCobro' => '9'];
$accionInteraccion = 'gasto_mensual';
$confirmacion = ['cancelada' => false];
$errorGastos = 'Revisa los datos.';
ob_start();
require __DIR__ . '/../Modulos/GESTALO/Configuracion/MisPropiedades/Inmuebles/Actualizar/gastos.php';
$htmlError = ob_get_clean();
$domError = new DOMDocument();
@$domError->loadHTML('<?xml encoding="UTF-8">' . $htmlError);
$xpathError = new DOMXPath($domError);
if ($xpathError->query('//input[@class="gasto-activo" and @checked and @aria-controls="campos-gasto-7"]')->length !== 1
    || $xpathError->query('//*[@id="campos-gasto-7"]//input[@name="importe" and @value="36"]')->length !== 1
    || $xpathError->query('//a[@href="actualizar.php?empresa=1&idInmueble=12&embed=1#gastos-mensuales"]')->length !== 1
    || $xpathError->query('//form[@data-cambios-pendientes="1" and input[@name="idGasto" and @value="7"]]/input[@name="revision" and @value="2"]')->length !== 1
    || $xpathError->query('//form[input[@name="idGasto" and @value="5"]]/input[@name="revision" and @value="2"]')->length !== 1) {
    throw new RuntimeException('La reactivación con error debe conservar la casilla y los datos introducidos.');
}
$confirmacion['cancelada'] = true;
$errorGastos = '';
ob_start();
require __DIR__ . '/../Modulos/GESTALO/Configuracion/MisPropiedades/Inmuebles/Actualizar/gastos.php';
$htmlCancelado = ob_get_clean();
$domCancelado = new DOMDocument();
@$domCancelado->loadHTML('<?xml encoding="UTF-8">' . $htmlCancelado);
$xpathCancelado = new DOMXPath($domCancelado);
if ($xpathCancelado->query('//input[@class="gasto-activo" and not(@checked) and @aria-controls="campos-gasto-7"]')->length !== 1
    || $xpathCancelado->query('//form[@data-cambios-pendientes="1" and input[@name="idGasto" and @value="7"]]/input[@name="revision" and @value="2"]')->length !== 1) {
    throw new RuntimeException('Al cancelar, la casilla debe reflejar nuevamente el estado guardado.');
}
$_POST = ['accionGasto' => 'crear_personalizado', 'nombre' => 'Internet', 'importe' => '20'];
$confirmacion = ['cancelada' => false, 'pendiente' => null];
$errorGastos = 'Revisa los datos.';
ob_start();
require __DIR__ . '/../Modulos/GESTALO/Configuracion/MisPropiedades/Inmuebles/Actualizar/gastos.php';
$domNuevo = new DOMDocument();
@$domNuevo->loadHTML('<?xml encoding="UTF-8">' . ob_get_clean());
$xpathNuevo = new DOMXPath($domNuevo);
if ($xpathNuevo->query('//*[@id="nuevo-gasto"]/form[@data-cambios-pendientes="1"]//input[@name="nombre" and @value="Internet"]')->length !== 1
    || $xpathNuevo->query('//*[@id="gastos-personalizados"]//form[@data-cambios-pendientes]')->length !== 0) {
    throw new RuntimeException('El borrador restaurado debe quedar protegido sin marcar otros gastos.');
}
$_POST = ['idGasto' => '6', 'revision' => '0', 'accionGasto' => 'actualizar',
    'nombre' => 'Internet nuevo', 'importe' => '21', 'moneda' => 'PEN', 'diaCobro' => '4'];
ob_start();
require __DIR__ . '/../Modulos/GESTALO/Configuracion/MisPropiedades/Inmuebles/Actualizar/gastos.php';
$domPersonalizado = new DOMDocument();
@$domPersonalizado->loadHTML('<?xml encoding="UTF-8">' . ob_get_clean());
$xpathPersonalizado = new DOMXPath($domPersonalizado);
if ($xpathPersonalizado->query('//*[@id="gastos-personalizados"]//form[@data-cambios-pendientes="1" and input[@name="revision" and @value="0"]]//input[@name="nombre" and @value="Internet nuevo"]')->length !== 1
    || $xpathPersonalizado->query('//*[@id="nuevo-gasto"]/form[@data-cambios-pendientes]')->length !== 0) {
    throw new RuntimeException('El gasto personalizado restaurado debe conservar sus datos y revisión.');
}
$confirmacion['pendiente'] = ['token' => 'confirmacion'];
ob_start();
require __DIR__ . '/../Modulos/GESTALO/Configuracion/MisPropiedades/Inmuebles/Actualizar/gastos.php';
$htmlPendiente = ob_get_clean();
if (str_contains($htmlPendiente, 'data-cambios-pendientes="1"')) {
    throw new RuntimeException('La confirmación pendiente no debe provocar avisos de salida.');
}
echo "Actualización individual de gastos validada con PDO simulado. Sin BD.\n";
