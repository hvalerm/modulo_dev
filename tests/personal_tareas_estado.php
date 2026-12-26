<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Solicitudes/solicitudes.php';

class ConsultaEstadoTareaSimulada extends PDOStatement
{
    private string $sql;
    private array $parametros = [];
    public function __construct(private PdoEstadoTareaSimulado $pdo, string $sql) { $this->sql = $sql; }
    public function execute(?array $params = null): bool
    {
        $this->parametros = $params ?? [];
        $this->pdo->consultas[] = [$this->sql, $this->parametros];
        if (str_starts_with($this->sql, 'UPDATE')) {
            $this->pdo->filasActualizadas = $this->pdo->conflicto ? 0 : 1;
            if (!$this->pdo->conflicto) $this->pdo->tarea['estado'] = $this->parametros[0];
        }
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($this->parametros[0] !== $this->pdo->empresa || $this->parametros[1] !== $this->pdo->personal
            || (isset($this->parametros[4]) && $this->parametros[4] !== $this->pdo->tarea['idTarea'])) {
            return [];
        }
        return [$this->pdo->tarea];
    }
    public function fetchColumn(int $column = 0): mixed
    {
        return str_contains($this->sql, 'vw_gestalo_personal_tarea_instrucciones') && $this->pdo->tieneInstrucciones
            ? 40 : false;
    }
    public function rowCount(): int { return $this->pdo->filasActualizadas; }
}

class PdoEstadoTareaSimulado extends PDO
{
    public array $consultas = [];
    public int $empresa = 1;
    public int $personal = 7;
    public bool $activa = false;
    public bool $conflicto = false;
    public bool $tieneInstrucciones = false;
    public int $filasActualizadas = 0;
    public int $commits = 0;
    public int $rollbacks = 0;
    public array $tarea = [
        'idTarea' => 12, 'idEstancia' => null, 'fechaYHora' => '2026-12-20 00:00:00',
        'titulo' => 'Preparación', 'descripcion' => 'Preparar habitación', 'prioridad' => 2, 'tipoDestino' => 'alojamiento',
        'idDestino' => 4, 'estado' => 'pendiente', 'nombreAlojamiento' => 'Habitación',
        'nombreInmueble' => 'Casa', 'esAlojamiento' => 0, 'zonaHoraria' => 'America/Lima',
    ];
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new ConsultaEstadoTareaSimulada($this, $query);
    }
    public function getAttribute(int $attribute): mixed { return 'mysql'; }
    public function beginTransaction(): bool { $this->activa = true; return true; }
    public function inTransaction(): bool { return $this->activa; }
    public function commit(): bool { $this->activa = false; $this->commits++; return true; }
    public function rollBack(): bool { $this->activa = false; $this->rollbacks++; return true; }
}

function comprobarEstadoTarea(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}

$ahora = new DateTimeImmutable('2026-12-21 01:00:00', new DateTimeZone('UTC'));
$pdo = new PdoEstadoTareaSimulado();
$confirmada = $pdo->tarea;
gestaloCambiarEstadoTareaPortal($pdo, 1, 7, $confirmada, 'completada', $ahora);
comprobarEstadoTarea($pdo->tarea['estado'] === 'completada' && $pdo->commits === 1
    && str_contains($pdo->consultas[0][0], 'FOR UPDATE')
    && str_contains($pdo->consultas[2][0], 'WHERE idEmpresa = ? AND idPersonal = ? AND idTarea = ? AND eliminado = 0 AND estado = ?')
    && $pdo->consultas[2][1] === ['completada', 1, 7, 12, 'pendiente'],
    'Debe completar solo la tarea propia y revalidada dentro de una transacción.');
$confirmada = $pdo->tarea;
gestaloCambiarEstadoTareaPortal($pdo, 1, 7, $confirmada, 'pendiente', $ahora);
comprobarEstadoTarea($pdo->tarea['estado'] === 'pendiente' && $pdo->commits === 2,
    'Debe permitir devolver una tarea completada a pendiente.');

foreach (['reasignada', 'cambiada', 'titulo-cambiado', 'otro-dia', 'conflicto', 'con-instrucciones'] as $caso) {
    $pdo = new PdoEstadoTareaSimulado();
    $confirmada = $pdo->tarea;
    if ($caso === 'reasignada') $pdo->personal = 8;
    if ($caso === 'cambiada') $pdo->tarea['descripcion'] = 'Otra tarea';
    if ($caso === 'titulo-cambiado') $pdo->tarea['titulo'] = 'Otro título';
    if ($caso === 'otro-dia') $pdo->tarea['fechaYHora'] = '2026-12-21 00:00:00';
    if ($caso === 'conflicto') $pdo->conflicto = true;
    if ($caso === 'con-instrucciones') $pdo->tieneInstrucciones = true;
    try {
        gestaloCambiarEstadoTareaPortal($pdo, 1, 7, $confirmada, 'completada', $ahora);
        throw new RuntimeException('Aceptó una tarea ' . $caso);
    } catch (DomainException $e) {
        comprobarEstadoTarea($pdo->rollbacks === 1 && $pdo->commits === 0,
            'Una tarea alterada debe revertir la transacción simulada.');
    }
}

$pdo = new PdoEstadoTareaSimulado();
gestaloHuespedesTareaPersonal($pdo, 1, 7, 12, $ahora);
$consulta = $pdo->consultas[0];
comprobarEstadoTarea(str_contains($consulta[0], 't.idEmpresa = ? AND t.idPersonal = ? AND t.idTarea = ?')
    && str_contains($consulta[0], 'e.estado = \'en curso\' AND e.checkIn <= ? AND e.checkOut > ?')
    && str_contains($consulta[0], 'i.esAlojamiento = 1')
    && $consulta[1] === ['2026-12-21 01:00:00', '2026-12-21 01:00:00', 1, 7, 12,
        '2026-12-21 01:00:00', '2026-12-21 01:00:00', 1, 7, 12],
    'Los huéspedes deben vincularse a la tarea propia y a su reserva o estancia activa.');

foreach ([null, '', '+51 999 123 456'] as $telefono) {
    $datos = gestaloValidarDatosHuesped(1, 'Ana', 'Prueba', 'DNI - Perú', '12345678', null, null, $telefono, null, null);
    comprobarEstadoTarea($datos['telefono'] === ($telefono === '' ? null : $telefono), 'Rechazó un teléfono opcional o internacional.');
}
foreach (['999123456', '+999', '+999123456789', '+80012345678', '+51 999 ext 1'] as $telefono) {
    try {
        gestaloValidarDatosHuesped(1, 'Ana', 'Prueba', 'DNI - Perú', '12345678', null, null, $telefono, null, null);
        throw new RuntimeException('Aceptó un teléfono no internacional.');
    } catch (InvalidArgumentException $e) {}
}
comprobarEstadoTarea(gestaloTelefonoInternacionalDigitos('+999123456789') === null,
    'No debe enlazar a WhatsApp un prefijo de país no asignado.');
$personal = gestaloValidarDatosHuesped(1, 'Ana', 'Prueba', 'DNI - Perú', '12345678', null, null, '999123456', null, null, null, null, 'personal');
comprobarEstadoTarea($personal['telefono'] === '999123456', 'La nueva regla no debe aplicarse al personal.');
echo "Estado de tareas y teléfonos: pruebas simuladas correctas. Sin BD.\n";
