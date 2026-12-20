<?php
require_once __DIR__ . '/../Modulos/GESTALO/Configuracion/util/interacciones.php';

class ConsultaRegistroVacaciones extends PDOStatement
{
    private array $filas = [];
    public function __construct(private DatosRegistroVacaciones $pdo, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->filas = $this->pdo->consultar($this->sql, $params ?? []);
        return true;
    }
    public function fetchColumn(int $column = 0): mixed { return array_values($this->filas[0] ?? [])[$column] ?? false; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return $this->filas[0] ?? false; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->filas; }
    public function closeCursor(): bool { return true; }
}

class DatosRegistroVacaciones extends PDO
{
    public array $vacaciones = [];
    private ?array $respaldo = null;
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false { return new ConsultaRegistroVacaciones($this, $query); }
    public function beginTransaction(): bool { $this->respaldo = $this->vacaciones; return true; }
    public function inTransaction(): bool { return $this->respaldo !== null; }
    public function commit(): bool { $this->respaldo = null; return true; }
    public function rollBack(): bool { $this->vacaciones = $this->respaldo; $this->respaldo = null; return true; }
    public function lastInsertId(?string $name = null): string|false { return (string) count($this->vacaciones); }
    public function consultar(string $sql, array $p): array
    {
        if (str_contains($sql, 'sp_gestalo_bloquear_empresa') || str_contains($sql, 'FROM vw_gestalo_empresas')) return [['idEmpresa' => 1]];
        if (str_contains($sql, 'FROM vw_gestalo_configuracion_empresa')) return [['confirmarAcciones' => 1]];
        if (str_contains($sql, 'FROM vw_gestalo_personal WHERE')) {
            return $p === [1, 2] ? [['nombres' => 'Ana', 'apellidos' => 'Prueba',
                'tipoDocumento' => 'PAS', 'numeroDocumento' => '123', 'habilitado' => '1']] : [];
        }
        if (str_starts_with($sql, 'SELECT idVacacion FROM')) {
            return array_values(array_filter($this->vacaciones, static fn($v) => $v['idEmpresa'] === $p[0]
                && $v['idPersonal'] === $p[1] && $v['eliminado'] === 0
                && in_array($v['estado'], ['pendiente', 'aprobada'], true)
                && $v['fechaInicio'] <= $p[2] && $v['fechaFin'] >= $p[3]));
        }
        if (preg_match('/INSERT INTO vw_gestalo_personal_vacaciones\s*\(([^)]+)\)\s*VALUES\s*\(([^)]+)\)/', $sql, $m)) {
            $columnas = array_map('trim', explode(',', $m[1]));
            $this->vacaciones[] = array_combine($columnas, $p) + [
                'idVacacion' => (string) (count($this->vacaciones) + 1), 'estado' => 'pendiente',
                'fechaRevision' => null, 'comentarioRevision' => null, 'eliminado' => 0, 'fechaEliminacion' => null,
            ];
            return [];
        }
        if (str_starts_with($sql, 'SELECT v.idVacacion')) {
            return array_values(array_filter($this->vacaciones, static fn($v) => $v['idEmpresa'] === $p[0]
                && (!isset($p[1]) || $v['estado'] === $p[1])));
        }
        throw new RuntimeException('Consulta inesperada: ' . $sql);
    }
}
function comprobarRegistroVacaciones(bool $valor, string $mensaje): void
{
    if (!$valor) throw new RuntimeException($mensaje);
}

$pdo = new DatosRegistroVacaciones();
$_SESSION = ['csrf' => str_repeat('c', 64)];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['idPersonal' => '2', 'fechaInicio' => '2026-12-20', 'fechaFin' => '2026-12-25',
    'motivo' => 'Descanso', 'estado' => 'pendiente'];
$estado = gestaloLeerDecision('personal_vacaciones_crear', 1, $_SESSION['csrf']);
comprobarRegistroVacaciones(!gestaloConfirmarProcesamiento($estado, $pdo, 'personal_vacaciones_crear', 1, 'Empresa'), 'No solicita confirmacion.');
$pendiente = $estado['pendiente'];
comprobarRegistroVacaciones($pendiente['titulo'] === 'Registrar vacaciones'
    && str_contains(end($pendiente['detalles'])['nuevo'], 'no requieren aprobación posterior'), 'La confirmacion mantiene el flujo de solicitud.');
ob_start();
gestaloMostrarInteracciones($estado);
$html = ob_get_clean();
comprobarRegistroVacaciones(str_contains($html, 'name="accion" value="personal_vacaciones_crear"'), 'Popup pierde accion.');
$_POST = ['empresa' => '1', 'csrf' => $_SESSION['csrf'], 'accion' => 'personal_vacaciones_crear',
    'gestalo_token' => $pendiente['token'], 'gestalo_decision' => 'aceptar'];
$aceptada = gestaloLeerDecision('personal_vacaciones_crear', 1, $_SESSION['csrf']);
comprobarRegistroVacaciones(gestaloConfirmarProcesamiento($aceptada, $pdo, 'personal_vacaciones_crear', 1, 'Empresa'), 'No permite aceptar.');
$datos = $aceptada['datos'];
$id = gestaloCrearVacacionPersonal($pdo, 1, (int) $datos['idPersonal'], $datos['fechaInicio'], $datos['fechaFin'], $datos['motivo']);
$vacacion = $pdo->vacaciones[0];
comprobarRegistroVacaciones($id === 1 && $vacacion['estado'] === 'aprobada'
    && preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\.000000\z/', $vacacion['fechaRevision']) === 1,
    'El registro no queda autorizado con fecha de revision.');
comprobarRegistroVacaciones(count(gestaloListarVacacionesPersonal($pdo, 1, '', 'aprobada')) === 1, 'No aparece en registradas.');
try {
    gestaloCrearVacacionPersonal($pdo, 1, 2, '2026-12-25', '2026-12-26', '');
    throw new RuntimeException('Permite solapamiento en el limite inclusivo.');
} catch (DomainException $e) {
    comprobarRegistroVacaciones(count($pdo->vacaciones) === 1 && !$pdo->inTransaction(), 'El rechazo deja cambios parciales.');
}
try {
    gestaloCrearVacacionPersonal($pdo, 2, 2, '2026-12-28', '2026-12-30', '');
    throw new RuntimeException('Permite registrar para personal de otra empresa.');
} catch (DomainException $e) {
    comprobarRegistroVacaciones(count($pdo->vacaciones) === 1, 'El rechazo altera registros.');
}
echo "Vacaciones: registrar autoriza directamente, conserva confirmacion, listado, solapamientos y aislamiento. Sin BD.\n";
