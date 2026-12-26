<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/monedas.php';

class ConsultaMonedaSimulada extends PDOStatement
{
    private array $parametros = [];
    public function __construct(private ConexionMonedaSimulada $conexion, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->parametros = $params ?? [];
        if (str_starts_with($this->sql, 'CALL ')) {
            if ($this->conexion->fallarEmpresa === $this->parametros[0]) {
                throw new PDOException('Fallo simulado.');
            }
            $this->conexion->guardados[] = $this->parametros;
        }
        return true;
    }
    public function fetchColumn(int $column = 0): mixed
    {
        if (str_contains($this->sql, 'vw_gestalo_moneda_preferida_empresa')) {
            return $this->conexion->preferencia;
        }
        return in_array($this->parametros[1], $this->conexion->autorizadas, true)
            ? $this->parametros[1] : false;
    }
    public function closeCursor(): bool { return true; }
}

class ConexionMonedaSimulada extends PDO
{
    public bool $activa = false;
    public bool $confirmada = false;
    public bool $revertida = false;
    public bool $fallarCommit = false;
    public int $fallarEmpresa = 0;
    public mixed $preferencia = false;
    public array $autorizadas = [];
    public array $guardados = [];
    public function __construct() {}
    public function beginTransaction(): bool { return $this->activa = true; }
    public function inTransaction(): bool { return $this->activa; }
    public function commit(): bool
    {
        if ($this->fallarCommit) {
            throw new PDOException('Resultado desconocido.');
        }
        $this->activa = false;
        return $this->confirmada = true;
    }
    public function rollBack(): bool
    {
        $this->activa = false;
        return $this->revertida = true;
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new ConsultaMonedaSimulada($this, $query);
    }
}

$central = new ConexionMonedaSimulada();
$modulo = new ConexionMonedaSimulada();
if (gestaloMonedaPreferida($modulo, 1) !== null) {
    throw new RuntimeException('La empresa sin preferencia debe conservar el comportamiento anterior.');
}
$modulo->preferencia = 'USD';
if (gestaloMonedaPreferida($modulo, 1) !== 'USD') {
    throw new RuntimeException('No se recuperó la preferencia.');
}
$modulo->preferencia = 'XXX';
try {
    gestaloMonedaPreferida($modulo, 1);
    throw new RuntimeException('Se aceptó una moneda fuera del catálogo.');
} catch (RuntimeException $e) {
    if (!str_contains($e->getMessage(), 'catálogo')) throw $e;
}

$central = new ConexionMonedaSimulada();
$modulo = new ConexionMonedaSimulada();
$central->autorizadas = [1];
gestaloGuardarMonedaPreferidaEmpresas($central, $modulo, 7, [1], null);
if ($modulo->guardados !== [[1, null]]) {
    throw new RuntimeException('No se pudo quitar la preferencia.');
}
foreach ([[1, 1], [1, 0]] as $empresasInvalidas) {
    try {
        gestaloGuardarMonedaPreferidaEmpresas($central, $modulo, 7, $empresasInvalidas, 'PEN');
        throw new RuntimeException('Se aceptó una selección inválida.');
    } catch (InvalidArgumentException $e) {
    }
}
$central = new ConexionMonedaSimulada();
$modulo = new ConexionMonedaSimulada();
$central->autorizadas = [1, 2];
gestaloGuardarMonedaPreferidaEmpresas($central, $modulo, 7, [2, 1], 'PEN');
if (!$modulo->confirmada || !$central->revertida || $modulo->guardados !== [[1, 'PEN'], [2, 'PEN']]) {
    throw new RuntimeException('No se guardaron las empresas juntas y en orden.');
}
$central = new ConexionMonedaSimulada();
$modulo = new ConexionMonedaSimulada();
$central->autorizadas = [1];
try {
    gestaloGuardarMonedaPreferidaEmpresas($central, $modulo, 7, [1, 2], null);
    throw new RuntimeException('Se aceptó una empresa no autorizada.');
} catch (DomainException $e) {
    if ($modulo->guardados !== [] || !$central->revertida) throw $e;
}
$central = new ConexionMonedaSimulada();
$modulo = new ConexionMonedaSimulada();
$central->autorizadas = [1, 2];
$modulo->fallarEmpresa = 2;
try {
    gestaloGuardarMonedaPreferidaEmpresas($central, $modulo, 7, [1, 2], 'USD');
    throw new RuntimeException('Se aceptó un fallo al guardar.');
} catch (PDOException $e) {
    if (!$modulo->revertida || $modulo->confirmada) throw $e;
}
$central = new ConexionMonedaSimulada();
$modulo = new ConexionMonedaSimulada();
$central->autorizadas = [1];
$modulo->fallarCommit = true;
try {
    gestaloGuardarMonedaPreferidaEmpresas($central, $modulo, 7, [1], 'USD');
    throw new RuntimeException('No se informó el resultado incierto.');
} catch (RuntimeException $e) {
    if (!str_contains($e->getMessage(), 'Comprueba') || $modulo->revertida) throw $e;
}
echo "Preferencia de moneda validada con conexiones simuladas. Sin BD.\n";
