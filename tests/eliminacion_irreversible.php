<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Confirmaciones/confirmaciones.php';

class ConsultaEmpresaIrreversible extends PDOStatement
{
    public function __construct() {}
    public function execute(?array $params = null): bool { return $params === [1]; }
    public function fetchColumn(int $column = 0): mixed { return 1; }
}
class ConexionEliminacionIrreversible extends PDO
{
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($query !== 'SELECT idEmpresa FROM vw_gestalo_empresas WHERE idEmpresa = ?') {
            throw new RuntimeException('No debe consultarse ni modificarse el registro eliminado.');
        }
        return new ConsultaEmpresaIrreversible();
    }
}
$pdo = new ConexionEliminacionIrreversible();
$_POST = [];
foreach ([
    fn() => gestaloPrepararRestauracionInmueble($pdo, 1, 1),
    fn() => gestaloRestaurarInmueble($pdo, 1, 1, []),
    fn() => gestaloPrepararGestionAlojamientoEliminado($pdo, 1, 1),
    fn() => gestaloRestaurarAlojamiento($pdo, 1, 1, []),
    fn() => gestaloTrasladarAlojamientoEliminado($pdo, 1, 1, 2, []),
    fn() => gestaloPrepararRestauracionPersonal($pdo, 1, 1),
    fn() => gestaloRestaurarPersonal($pdo, 1, 1, []),
    fn() => gestaloDatosConfirmacion($pdo, 'inmueble_restaurar', 1, 'Empresa'),
    fn() => gestaloDatosConfirmacion($pdo, 'alojamiento_restaurar', 1, 'Empresa'),
    fn() => gestaloDatosConfirmacion($pdo, 'alojamiento_trasladar_eliminado', 1, 'Empresa'),
    fn() => gestaloDatosConfirmacion($pdo, 'personal_restaurar', 1, 'Empresa'),
] as $operacion) {
    try {
        $operacion();
        throw new RuntimeException('Se permitió recuperar un registro eliminado.');
    } catch (DomainException $e) {
        if ($e->getMessage() === '') throw new RuntimeException('El rechazo debe informar el motivo.');
    }
}
class ConsultaListadoIrreversible extends PDOStatement
{
    public function __construct() {}
    public function execute(?array $params = null): bool { return true; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return []; }
}
class ConexionListadoIrreversible extends PDO
{
    public string $sql = '';
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->sql = $query;
        return new ConsultaListadoIrreversible();
    }
}
$listado = new ConexionListadoIrreversible();
foreach ([
    [fn() => gestaloListarTareasPersonal($listado, 1), ['t.eliminado = 0', 'p.eliminado = 0']],
    [fn() => gestaloListarTurnosPersonal($listado, 1), ['t.eliminado = 0', 'p.eliminado = 0', 'a.eliminado = 0', 'i.eliminado = 0']],
    [fn() => gestaloListarVacacionesPersonal($listado, 1), ['v.eliminado = 0', 'p.eliminado = 0']],
    [fn() => gestaloListarFaltasPersonal($listado, 1, '', '', '', ''), ['f.eliminado = 0', 'p.eliminado = 0']],
] as [$consultar, $filtros]) {
    $consultar();
    foreach ($filtros as $filtro) {
        if (!str_contains($listado->sql, $filtro)) {
            throw new RuntimeException('El listado no excluye los registros eliminados.');
        }
    }
}
foreach ([
    fn() => gestaloListarTareasPersonal($listado, 1, '', 'eliminada'),
    fn() => gestaloListarTurnosPersonal($listado, 1, '', 'eliminado'),
    fn() => gestaloListarVacacionesPersonal($listado, 1, '', 'eliminada'),
    fn() => gestaloListarFaltasPersonal($listado, 1, '', 'anulada', '', ''),
] as $consultar) {
    try {
        $consultar();
        throw new RuntimeException('Se aceptó el filtro de registros eliminados.');
    } catch (InvalidArgumentException $e) {
        if ($e->getMessage() === '') throw new RuntimeException('Debe informarse el filtro inválido.');
    }
}
echo "Restauraciones rechazadas sin consultar una base de datos.\n";
