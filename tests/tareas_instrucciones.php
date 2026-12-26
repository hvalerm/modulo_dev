<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Compartidos/eliminaciones.php';

class ConsultaInstruccionesSimulada extends PDOStatement
{
    private array $parametros = [];

    public function __construct(private ConexionInstruccionesSimulada $pdo, private string $sql) {}

    public function execute(?array $params = null): bool
    {
        $this->parametros = $params ?? [];
        if (str_contains($this->sql, 'INSERT INTO vw_gestalo_personal_tarea_instrucciones')) {
            if ($this->pdo->fallarOrden === $this->parametros[2]) {
                throw new PDOException('Fallo simulado de instrucción.');
            }
            $this->pdo->instrucciones[] = $this->parametros;
        } elseif (str_contains($this->sql, 'INSERT INTO vw_gestalo_personal_tarea')) {
            $this->pdo->tareas[] = $this->parametros;
        }
        return true;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        if (str_contains($this->sql, 'sp_gestalo_bloquear_empresa')) return 1;
        if (str_contains($this->sql, 'vw_gestalo_personal_faltas')) return false;
        if (str_contains($this->sql, 'MAX(prioridad)')) return 1;
        throw new LogicException('Consulta de columna inesperada.');
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (str_contains($this->sql, 'FROM vw_gestalo_personal WHERE')) {
            return ['nombres' => 'Ana', 'apellidos' => 'Prueba', 'habilitado' => 1];
        }
        throw new LogicException('Consulta de fila inesperada.');
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (!str_contains($this->sql, 'FROM vw_gestalo_personal_tarea_instrucciones')
            || !str_contains($this->sql, 'WHERE idEmpresa = ? AND idTarea IN (')
            || !str_contains($this->sql, 'ORDER BY idTarea, orden')) {
            throw new LogicException('Consulta de instrucciones inesperada.');
        }
        $this->pdo->parametrosLectura = $this->parametros;
        return [
            ['idTarea' => 42, 'descripcion' => 'Primera', 'estado' => 0],
            ['idTarea' => 42, 'descripcion' => 'Segunda', 'estado' => 1],
        ];
    }

    public function closeCursor(): bool { return true; }
}

class ConexionInstruccionesSimulada extends PDO
{
    public array $tareas = [];
    public array $instrucciones = [];
    public array $parametrosLectura = [];
    public ?int $fallarOrden = null;
    public bool $transaccion = false;
    public bool $confirmada = false;
    public bool $revertida = false;

    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new ConsultaInstruccionesSimulada($this, $query);
    }
    public function getAttribute(int $attribute): mixed { return 'mysql'; }
    public function beginTransaction(): bool { $this->transaccion = true; return true; }
    public function inTransaction(): bool { return $this->transaccion; }
    public function commit(): bool { $this->transaccion = false; $this->confirmada = true; return true; }
    public function rollBack(): bool
    {
        $this->transaccion = false;
        $this->revertida = true;
        $this->tareas = [];
        $this->instrucciones = [];
        return true;
    }
    public function lastInsertId(?string $name = null): string|false { return '42'; }
}

function comprobarInstrucciones(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}

$entrada = [
    ['descripcion' => ' Primera ', 'incluida' => '1'],
    ['descripcion' => 'No guardar'],
    ['descripcion' => ' ' , 'incluida' => '1'],
    ['descripcion' => 'Segunda', 'incluida' => '1'],
];
$datos = gestaloValidarDatosCrearTareaPersonal('Título', 'Descripción', 'inmueble', 8, '2026-12-22', $entrada);
comprobarInstrucciones(array_column($datos['instrucciones'], 'descripcion') === ['Primera', 'Segunda'],
    'Debe omitir instrucciones desmarcadas o vacías y conservar el orden.');
foreach ([['descripcion' => str_repeat('x', 501), 'incluida' => '1'], ['descripcion' => [], 'incluida' => '1'],
    ['descripcion' => 'Texto', 'incluida' => 'otro']] as $invalida) {
    try {
        gestaloValidarDatosCrearTareaPersonal('Título', 'Descripción', 'inmueble', 8, '2026-12-22', [$invalida]);
        throw new RuntimeException('Se aceptó una instrucción inválida.');
    } catch (InvalidArgumentException $e) {
        comprobarInstrucciones($e->getMessage() !== '', 'Debe informar el error.');
    }
}
foreach ([[], [['descripcion' => 'Única', 'incluida' => '1']], $entrada] as $caso) {
    $validada = gestaloValidarDatosCrearTareaPersonal('Título', 'Descripción', 'inmueble', 8, '2026-12-22', $caso);
    $pdo = new ConexionInstruccionesSimulada();
    comprobarInstrucciones(gestaloCrearTareaPersonal($pdo, 5, 7, $validada) === 42
        && $pdo->confirmada && count($pdo->tareas) === 1
        && count($pdo->instrucciones) === count($validada['instrucciones']),
        'La tarea y sus instrucciones deben confirmarse juntas.');
    foreach ($validada['instrucciones'] as $indice => $instruccion) {
        comprobarInstrucciones($pdo->instrucciones[$indice] === [5, 42, $indice + 1, $instruccion['descripcion']],
            'Debe insertar las instrucciones seleccionadas en orden con la empresa y tarea correctas.');
    }
}
$pdo = new ConexionInstruccionesSimulada();
$pdo->fallarOrden = 2;
try {
    gestaloCrearTareaPersonal($pdo, 5, 7, $datos);
    throw new RuntimeException('No se informó el fallo de inserción.');
} catch (PDOException $e) {
    comprobarInstrucciones($pdo->revertida && !$pdo->confirmada && !$pdo->tareas && !$pdo->instrucciones,
        'El fallo de una instrucción debe revertir también la tarea.');
}
$pdo = new ConexionInstruccionesSimulada();
$tareas = gestaloAdjuntarInstruccionesTareas($pdo, 5, [['idTarea' => 42]]);
comprobarInstrucciones($pdo->parametrosLectura === [5, 42]
    && array_column($tareas[0]['instrucciones'], 'descripcion') === ['Primera', 'Segunda']
    && array_column($tareas[0]['instrucciones'], 'estado') === [0, 1],
    'La lectura debe usar empresa y tarea y conservar el orden y estado.');
echo "Instrucciones de tareas: validación, transacción y lectura simuladas correctas. Sin BD.\n";
