<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Compartidos/consultas.php';
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Confirmaciones/confirmaciones.php';

class ConsultaGastosSimulada extends PDOStatement
{
    private int $secuencia = 0;
    public function __construct(private ConexionGastosSimulada $conexion, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        if (str_starts_with($this->sql, 'CALL sp_gestalo_crear_inmueble_con_gastos')) {
            $this->conexion->parametros = $params;
            if ($this->conexion->fallar) {
                throw new PDOException('Fallo simulado.');
            }
        }
        return true;
    }
    public function fetchColumn(int $column = 0): mixed
    {
        if (str_contains($this->sql, '@gestalo_nuevo_inmueble')) {
            return 42;
        }
        return str_contains($this->sql, 'sp_gestalo_bloquear_empresa')
            || str_contains($this->sql, 'FROM vw_gestalo_empresas')
            || str_contains($this->sql, 'FROM vw_gestalo_configuracion_empresa') ? 1 : false;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($this->columnCount() === 0) {
            throw new RuntimeException('No se puede leer una respuesta sin columnas.');
        }
        return [];
    }
    public function columnCount(): int { return $this->secuencia === 0 ? 1 : 0; }
    public function nextRowset(): bool
    {
        if (str_starts_with($this->sql, 'CALL sp_gestalo_crear_inmueble_con_gastos')
            && $this->secuencia++ === 0) {
            return true;
        }
        return false;
    }
    public function closeCursor(): bool { return true; }
}

class ConexionGastosSimulada extends PDO
{
    public bool $activa = false;
    public bool $confirmada = false;
    public bool $revertida = false;
    public bool $fallar = false;
    public ?array $parametros = null;
    public function __construct() {}
    public function beginTransaction(): bool { return $this->activa = true; }
    public function inTransaction(): bool { return $this->activa; }
    public function commit(): bool { $this->activa = false; return $this->confirmada = true; }
    public function rollBack(): bool { $this->activa = false; return $this->revertida = true; }
    public function getAttribute(int $attribute): mixed { return 'mysql'; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new ConsultaGastosSimulada($this, $query);
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        return new ConsultaGastosSimulada($this, $query);
    }
}

$gastos = gestaloValidarGastosFijos([[
    'tipo' => 'alquiler', 'nombre' => '', 'importe' => '0',
    'moneda' => 'PEN', 'diaCobro' => '31',
]]);
$_POST = [
    'nombreInmueble' => 'Casa', 'direccionInmueble' => 'Calle', 'zonaHoraria' => 'America/Lima',
    'horaEntrada' => '15:00', 'horaSalida' => '11:00', 'habilitado' => '1',
    'gastosCompletos' => '1',
    'gastosFijos' => ['alquiler' => ['activo' => '1', 'importe' => '0',
        'moneda' => 'PEN', 'diaCobro' => '31']],
];
$confirmacion = gestaloDatosConfirmacion(new ConexionGastosSimulada(), 'inmueble_crear', 1, 'Empresa');
$detalleGasto = end($confirmacion['detalles']);
if ($detalleGasto['etiqueta'] !== 'Alquiler' || $detalleGasto['nuevo'] !== '0.00 PEN al mes; día de pago 31'
    || $confirmacion['datos']['gastosFijos'] !== $_POST['gastosFijos']) {
    throw new RuntimeException('La confirmación no conserva ni muestra el gasto.');
}
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SESSION = ['csrf' => 'token-de-prueba'];
$estado = gestaloLeerDecision('inmueble_crear', 1, $_SESSION['csrf']);
$pdoConfirmacion = new ConexionGastosSimulada();
if (gestaloConfirmarProcesamiento($estado, $pdoConfirmacion, 'inmueble_crear', 1, 'Empresa')
    || $estado['pendiente'] === null) {
    throw new RuntimeException('El gasto no pasó por la confirmación.');
}
$_POST = ['empresa' => '1', 'csrf' => $_SESSION['csrf'], 'gestalo_decision' => 'aceptar',
    'gestalo_token' => $estado['pendiente']['token']];
$aceptada = gestaloLeerDecision('inmueble_crear', 1, $_SESSION['csrf']);
if (!gestaloConfirmarProcesamiento($aceptada, $pdoConfirmacion, 'inmueble_crear', 1, 'Empresa')
    || gestaloGastosFijosDesdeFormulario($_POST['gastosFijos'], $_POST['gastosPersonalizados']) !== $gastos) {
    throw new RuntimeException('La confirmación no restauró los gastos antes de guardar.');
}
$alojamiento = ['descripcion' => 'Casa', 'tipoMoneda' => 'PEN', 'precio' => '100',
    'disponible' => false, 'habilitado' => true];
$conexion = new ConexionGastosSimulada();
$id = gestaloCrearInmueble($conexion, 1, 'Casa', 'Calle', 'America/Lima',
    '15:00', '11:00', true, $alojamiento, 9, $gastos);
$parametros = $conexion->parametros;
$enviados = json_decode($parametros[15], true, 512, JSON_THROW_ON_ERROR);
if ($id !== 42 || !$conexion->confirmada || $parametros[1] !== 9
    || $parametros[9] !== 0 || $parametros[10] !== 1
    || $enviados[0]['tipoGasto'] !== 'alquiler' || $enviados[0]['importe'] !== '0.00') {
    throw new RuntimeException('El alta no conservó los datos de inmueble, alojamiento y gastos.');
}

$_POST['gastosFijos']['alquiler']['diaCobro'] = '01';
$confirmacion = gestaloDatosConfirmacion(new ConexionGastosSimulada(), 'inmueble_crear', 1, 'Empresa');
$detalleGasto = end($confirmacion['detalles']);
$gastosDia = gestaloGastosFijosDesdeFormulario($_POST['gastosFijos'], $_POST['gastosPersonalizados']);
$conexionDia = new ConexionGastosSimulada();
gestaloCrearInmueble($conexionDia, 1, 'Casa', 'Calle', 'America/Lima',
    '15:00', '11:00', true, null, 9, $gastosDia);
$enviadosDia = json_decode($conexionDia->parametros[15], true, 512, JSON_THROW_ON_ERROR);
if ($detalleGasto['nuevo'] !== '0.00 PEN al mes; día de pago 1' || $enviadosDia[0]['diaCobro'] !== 1) {
    throw new RuntimeException('El día con cero inicial no se confirmó ni se envió como entero.');
}

$fallida = new ConexionGastosSimulada();
$fallida->fallar = true;
try {
    gestaloCrearInmueble($fallida, 1, 'Casa', 'Calle', 'America/Lima',
        '15:00', '11:00', true, null, 9, $gastos);
    throw new RuntimeException('El fallo simulado no interrumpió el alta.');
} catch (PDOException $e) {
    if (!$fallida->revertida || $fallida->confirmada) {
        throw new RuntimeException('El fallo no revirtió la transacción simulada.', 0, $e);
    }
}
echo "Alta de gastos validada con conexión simulada. Sin BD.\n";
