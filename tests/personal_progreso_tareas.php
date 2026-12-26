<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Solicitudes/solicitudes.php';

class ConsultaProgresoSimulada extends PDOStatement
{
    private array $parametros = [];
    private int $afectadas = 0;
    public function __construct(private ConexionProgresoSimulada $pdo, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->parametros = $params ?? [];
        if (str_starts_with($this->sql, 'UPDATE vw_gestalo_personal_tarea_instrucciones')) {
            [$nuevo, $empresa, $tarea, $id, $anterior] = $this->parametros;
            if ($this->pdo->fallarId === $id) throw new PDOException('Fallo simulado.');
            if ($empresa === 1 && isset($this->pdo->instrucciones[$tarea][$id])
                && $this->pdo->instrucciones[$tarea][$id] === $anterior) {
                $this->pdo->instrucciones[$tarea][$id] = $nuevo;
                $this->afectadas = 1;
            }
        } elseif (str_starts_with($this->sql, 'UPDATE vw_gestalo_personal_tarea ')) {
            [$nuevo, $empresa, $personal, $id, $anterior] = $this->parametros;
            if ($empresa === 1 && $personal === 7 && isset($this->pdo->tareas[$id])
                && $this->pdo->tareas[$id]['estado'] === $anterior) {
                $this->pdo->tareas[$id]['estado'] = $nuevo;
                $this->afectadas = 1;
            }
        }
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (str_contains($this->sql, 'FROM vw_gestalo_personal_tarea_instrucciones')) {
            if ($this->parametros[0] !== 1) return [];
            $filas = [];
            foreach ($this->pdo->instrucciones[$this->parametros[1]] ?? [] as $id => $estado) {
                $filas[] = ['idInstruccion' => $id, 'estado' => $estado];
            }
            return $filas;
        }
        if (str_contains($this->sql, 'FROM vw_gestalo_personal_tarea t')) {
            if ($this->parametros[0] !== 1 || $this->parametros[1] !== 7) return [];
            $tarea = $this->pdo->tareas[$this->parametros[4]] ?? null;
            return $tarea === null ? [] : [$tarea];
        }
        throw new LogicException('Consulta inesperada.');
    }
    public function rowCount(): int { return $this->afectadas; }
}

class ConexionProgresoSimulada extends PDO
{
    public array $tareas;
    public array $instrucciones = [12 => [40 => 0, 41 => 0], 13 => []];
    public ?int $fallarId = null;
    public bool $activa = false;
    public bool $confirmada = false;
    public bool $revertida = false;
    private array $anterior = [];
    public function __construct()
    {
        $base = ['fechaYHora' => gmdate('Y-m-d') . ' 00:00:00', 'zonaHoraria' => 'UTC',
            'idInmueble' => 2, 'idAlojamiento' => 4, 'estado' => 'pendiente'];
        $this->tareas = [12 => ['idTarea' => 12] + $base, 13 => ['idTarea' => 13] + $base];
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new ConsultaProgresoSimulada($this, $query);
    }
    public function getAttribute(int $attribute): mixed { return 'mysql'; }
    public function beginTransaction(): bool
    {
        $this->anterior = [$this->tareas, $this->instrucciones];
        $this->activa = true;
        return true;
    }
    public function inTransaction(): bool { return $this->activa; }
    public function commit(): bool { $this->activa = false; $this->confirmada = true; return true; }
    public function rollBack(): bool
    {
        [$this->tareas, $this->instrucciones] = $this->anterior;
        $this->activa = false;
        $this->revertida = true;
        return true;
    }
}

function comprobarProgreso(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}

$cambios = [
    ['id' => 12, 'inmueble' => 2, 'alojamiento' => 4, 'estado' => 'pendiente', 'manual' => null,
        'instrucciones' => [['id' => 40, 'antes' => 0, 'ahora' => 1], ['id' => 41, 'antes' => 0, 'ahora' => 1]]],
    ['id' => 13, 'inmueble' => 2, 'alojamiento' => 4, 'estado' => 'pendiente', 'manual' => 1, 'instrucciones' => []],
];
$pdo = new ConexionProgresoSimulada();
gestaloGuardarProgresoTareasPortal($pdo, 1, 7, $cambios);
comprobarProgreso($pdo->confirmada && $pdo->instrucciones[12] === [40 => 1, 41 => 1]
    && $pdo->tareas[12]['estado'] === 'completada' && $pdo->tareas[13]['estado'] === 'completada',
    'Debe guardar instrucciones y completar tareas con o sin instrucciones.');
$inverso = [$cambios[0]];
$inverso[0]['estado'] = 'completada';
$inverso[0]['instrucciones'] = [['id' => 40, 'antes' => 1, 'ahora' => 0], ['id' => 41, 'antes' => 1, 'ahora' => 1]];
gestaloGuardarProgresoTareasPortal($pdo, 1, 7, $inverso);
comprobarProgreso($pdo->tareas[12]['estado'] === 'pendiente' && $pdo->instrucciones[12][40] === 0,
    'Al destachar una instrucción la tarea debe volver a pendiente.');
foreach (['fallo', 'ajena', 'desactualizada', 'ubicacion'] as $caso) {
    $pdo = new ConexionProgresoSimulada();
    $entrada = $cambios;
    $personal = 7;
    if ($caso === 'fallo') $pdo->fallarId = 41;
    if ($caso === 'ajena') $personal = 8;
    if ($caso === 'desactualizada') $entrada[0]['instrucciones'][1]['antes'] = 1;
    if ($caso === 'ubicacion') $entrada[0]['alojamiento'] = 99;
    try {
        gestaloGuardarProgresoTareasPortal($pdo, 1, $personal, $entrada);
        throw new RuntimeException('Aceptó un cambio ' . $caso);
    } catch (DomainException | PDOException $e) {
        comprobarProgreso($pdo->revertida && !$pdo->confirmada && $pdo->instrucciones[12] === [40 => 0, 41 => 0]
            && $pdo->tareas[12]['estado'] === 'pendiente',
            'Un error debe revertir todos los cambios y rechazar tareas ajenas o desactualizadas.');
    }
}
echo "Progreso de tareas: guardado, aislamiento y rollback simulados correctos. Sin BD.\n";
