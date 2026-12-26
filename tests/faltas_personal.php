<?php
require_once __DIR__ . '/../Modulos/GESTALO/Configuracion/util/interacciones.php';
date_default_timezone_set('UTC');

class ConsultaFaltaSimulada extends PDOStatement
{
    private array $filas = [];
    private int $cambios = 0;
    public function __construct(private DatosFaltaSimulados $pdo, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        [$this->filas, $this->cambios] = $this->pdo->consultar($this->sql, $params ?? []);
        return true;
    }
    public function fetchColumn(int $column = 0): mixed { return array_values($this->filas[0] ?? [])[$column] ?? false; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return $this->filas[0] ?? false; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->filas; }
    public function rowCount(): int { return $this->cambios; }
    public function closeCursor(): bool { return true; }
}

class DatosFaltaSimulados extends PDO
{
    public array $tareas = [
        ['idTarea' => '10', 'idEmpresa' => 1, 'idPersonal' => 1, 'fechaYHora' => '2026-12-20 00:00:00', 'titulo' => 'Aseo', 'descripcion' => 'Limpiar', 'estado' => 'pendiente', 'eliminado' => 0],
        ['idTarea' => '11', 'idEmpresa' => 1, 'idPersonal' => 1, 'fechaYHora' => '2026-12-21 00:00:00', 'titulo' => 'Revisión', 'descripcion' => 'Revisar', 'estado' => 'en proceso', 'eliminado' => 0],
        ['idTarea' => '12', 'idEmpresa' => 1, 'idPersonal' => 1, 'fechaYHora' => '2026-12-20 00:00:00', 'titulo' => null, 'descripcion' => 'Terminada', 'estado' => 'completada', 'eliminado' => 0],
        ['idTarea' => '13', 'idEmpresa' => 2, 'idPersonal' => 1, 'fechaYHora' => '2026-12-20 00:00:00', 'titulo' => 'Otra', 'descripcion' => 'Otra empresa', 'estado' => 'pendiente', 'eliminado' => 0],
    ];
    public array $faltas = [];
    public bool $fallarInsert = false;
    public array $consultas = [];
    private ?array $respaldo = null;
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false { return new ConsultaFaltaSimulada($this, $query); }
    public function getAttribute(int $attribute): mixed { return 'mysql'; }
    public function beginTransaction(): bool { $this->respaldo = [$this->tareas, $this->faltas]; return true; }
    public function inTransaction(): bool { return $this->respaldo !== null; }
    public function commit(): bool { $this->respaldo = null; return true; }
    public function rollBack(): bool { [$this->tareas, $this->faltas] = $this->respaldo; $this->respaldo = null; return true; }
    public function lastInsertId(?string $name = null): string|false { return (string) count($this->faltas); }
    public function consultar(string $sql, array $p): array
    {
        $this->consultas[] = $sql;
        if (str_contains($sql, 'sp_gestalo_bloquear_empresa') || str_contains($sql, 'FROM vw_gestalo_empresas')) return [[['idEmpresa' => 1]], 0];
        if (str_contains($sql, 'FROM vw_gestalo_configuracion_empresa')) return [[['confirmarAcciones' => 0]], 0];
        if (str_contains($sql, 'FROM vw_gestalo_personal WHERE')) {
            return [$p[0] === 1 && in_array($p[1], [1, 2], true) ? [[
                'nombres' => $p[1] === 1 ? 'Ana' : 'Luis', 'apellidos' => 'Prueba',
                'tipoDocumento' => 'PAS', 'numeroDocumento' => (string) $p[1], 'habilitado' => '1',
            ]] : [], 0];
        }
        if (str_starts_with($sql, 'SELECT idFalta FROM')) {
            return [array_values(array_filter($this->faltas, fn($f) => $f['idEmpresa'] === $p[0]
                && $f['idPersonal'] === $p[1] && $f['eliminado'] === 0
                && $f['fechaInicio'] <= $p[2] && $f['fechaFin'] >= $p[3])), 0];
        }
        if (str_starts_with($sql, 'SELECT idFalta, idPersonal')) {
            $filas = array_values(array_filter($this->faltas, fn($f) => $f['idEmpresa'] === $p[0] && $f['idFalta'] === (string) $p[1]));
            return [array_map(static fn($f) => array_diff_key($f, ['idEmpresa' => true]), $filas), 0];
        }
        if (str_starts_with($sql, 'SELECT idTarea, fechaYHora')) {
            $filas = array_values(array_filter($this->tareas, fn($t) => $t['idEmpresa'] === $p[0]
                && $t['idPersonal'] === $p[1] && $t['eliminado'] === 0
                && in_array($t['estado'], ['pendiente', 'en proceso'], true)
                && substr($t['fechaYHora'], 0, 10) >= $p[2] && substr($t['fechaYHora'], 0, 10) <= $p[3]));
            return [array_map(static fn($t) => array_intersect_key($t, array_flip(['idTarea', 'fechaYHora', 'titulo', 'descripcion', 'estado'])), $filas), 0];
        }
        if (str_starts_with($sql, 'SELECT idTarea, idPersonal')) {
            $filas = array_values(array_filter($this->tareas, fn($t) => $t['idEmpresa'] === $p[0] && $t['idTarea'] === (string) $p[1]));
            return [array_map(static fn($t) => array_diff_key($t, ['idEmpresa' => true]), $filas), 0];
        }
        if (str_starts_with($sql, 'UPDATE vw_gestalo_personal_tarea')) {
            foreach ($this->tareas as &$t) {
                if ($t['idEmpresa'] === $p[1] && $t['idTarea'] === (string) $p[2] && $t['idPersonal'] === $p[3]) {
                    $t['idPersonal'] = $p[0];
                    return [[], 1];
                }
            }
            return [[], 0];
        }
        if (str_starts_with($sql, 'INSERT INTO vw_gestalo_personal_faltas')) {
            if ($this->fallarInsert) throw new PDOException('Fallo simulado');
            $this->faltas[] = ['idFalta' => (string) (count($this->faltas) + 1), 'idEmpresa' => $p[0],
                'idPersonal' => $p[1], 'fechaInicio' => $p[2], 'fechaFin' => $p[3], 'motivo' => $p[4], 'eliminado' => 0];
            return [[], 1];
        }
        if (str_starts_with($sql, 'UPDATE vw_gestalo_personal_faltas')) {
            foreach ($this->faltas as &$f) {
                if ($f['idEmpresa'] === $p[0] && $f['idFalta'] === (string) $p[1] && $f['eliminado'] === 0) {
                    $f['eliminado'] = 1;
                    return [[], 1];
                }
            }
            return [[], 0];
        }
        if (str_contains($sql, 'SELECT idTurno FROM')) return [[], 0];
        if (str_starts_with($sql, 'SELECT idTurno, idEmpresa, idPersonal')) {
            return [[['idTurno' => '1', 'idPersonal' => '1', 'idAlojamiento' => null, 'inicio' => '2026-12-20 08:00:00.000000',
                'fin' => '2026-12-20 12:00:00.000000', 'descripcion' => '', 'estado' => 'pendiente', 'eliminado' => '0']], 0];
        }
        if (str_contains($sql, 'FROM logs_gestalo')) {
            comprobarFalta($p === [1, 'personal_faltas'], 'Historial no aisla empresa y entidad.');
            return [[], 0];
        }
        if (str_starts_with($sql, 'SELECT p.idPersonal')) {
            comprobarFalta(count($p) === 7 && $p[0] === $p[1] && $p[6] === 1, 'Situacion no conserva parametros de fecha y empresa.');
            return [[['idPersonal' => '1', 'nombres' => 'Ana', 'apellidos' => 'Prueba', 'habilitado' => '1',
                'tareasActivas' => '0', 'vacacionesVigentes' => '0', 'turnosActuales' => '1', 'faltaVigente' => '1']], 0];
        }
        throw new RuntimeException('Consulta inesperada: ' . $sql);
    }
}
function comprobarFalta(bool $valor, string $mensaje): void { if (!$valor) throw new RuntimeException($mensaje); }
function rechazarFalta(callable $accion, string $clase): void
{
    try { $accion(); } catch (Throwable $e) {
        if ($e instanceof $clase) return;
        throw $e;
    }
    throw new RuntimeException('Se esperaba rechazo: ' . $clase);
}

$datos = gestaloValidarFechasFalta('2026-12-20', '2026-12-21', '  Motivo  ');
comprobarFalta($datos['motivo'] === 'Motivo', 'No normaliza el motivo.');
rechazarFalta(fn() => gestaloValidarFechasFalta('2026-02-30', '2026-03-01', ''), InvalidArgumentException::class);
rechazarFalta(fn() => gestaloValidarFechasFalta("2026-12-20\0", '2026-12-21', ''), InvalidArgumentException::class);
rechazarFalta(fn() => gestaloValidarFechasFalta('2026-12-21', '2026-12-20', ''), InvalidArgumentException::class);
rechazarFalta(fn() => gestaloValidarFechasFalta('2026-12-20', '2026-12-20', str_repeat('a', 501)), InvalidArgumentException::class);
$pdo = new DatosFaltaSimulados();
$revision = gestaloPrepararFaltaPersonal($pdo, 1, 1, $datos, null);
comprobarFalta(array_column($revision['tareas'], 'idTarea') === ['10', '11'], 'Incluye tareas terminadas o de otra empresa.');
rechazarFalta(fn() => gestaloPrepararFaltaPersonal($pdo, 1, 1, $datos, ['10' => '2']), DomainException::class);
rechazarFalta(fn() => gestaloPrepararFaltaPersonal($pdo, 1, 1, $datos, ['10' => '1', '11' => 'sin_asignar']), InvalidArgumentException::class);
rechazarFalta(fn() => gestaloPrepararFaltaPersonal($pdo, 1, 1, $datos, ['10' => '3', '11' => 'sin_asignar']), DomainException::class);
rechazarFalta(fn() => gestaloPrepararFaltaPersonal($pdo, 1, 1, $datos, ['10' => '', '11' => 'sin_asignar']), InvalidArgumentException::class);

$_SESSION = ['csrf' => str_repeat('c', 64)];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = $datos + ['idPersonal' => '1', 'asignaciones' => ['10' => '2', '11' => 'sin_asignar']];
$estado = gestaloLeerDecision('personal_falta_crear', 1, $_SESSION['csrf']);
comprobarFalta(!gestaloConfirmarProcesamiento($estado, $pdo, 'personal_falta_crear', 1, 'Empresa'), 'Omitio la confirmacion obligatoria.');
ob_start();
gestaloMostrarInteracciones($estado);
$html = ob_get_clean();
comprobarFalta(str_contains($html, 'name="accion" value="personal_falta_crear"'), 'Popup pierde la accion.');
$postDecision = ['empresa' => '1', 'csrf' => $_SESSION['csrf'], 'accion' => 'personal_falta_crear',
    'gestalo_token' => $estado['pendiente']['token'], 'gestalo_decision' => 'aceptar'];
$_POST = $postDecision;
comprobarFalta(gestaloLeerDecision('personal_falta_crear', 2, $_SESSION['csrf'])['error'] !== '', 'Token no aisla empresa.');
$aceptada = gestaloLeerDecision('personal_falta_crear', 1, $_SESSION['csrf']);
comprobarFalta(gestaloConfirmarProcesamiento($aceptada, $pdo, 'personal_falta_crear', 1, 'Empresa'), 'Rechaza confirmacion valida.');
gestaloRegistrarFaltaPersonal($pdo, 1, 1, $aceptada['datos'], $aceptada['antes']);
comprobarFalta($pdo->tareas[0]['idPersonal'] === 2 && $pdo->tareas[1]['idPersonal'] === null
    && $pdo->tareas[2]['idPersonal'] === 1 && count($pdo->faltas) === 1, 'Registro no resuelve solo tareas activas.');
comprobarFalta(!array_filter($pdo->consultas, fn($sql) => str_starts_with($sql, 'UPDATE vw_gestalo_personal_turnos')), 'Modifico turnos existentes.');
rechazarFalta(fn() => gestaloValidarPersonalSinFalta($pdo, 1, 1, '2026-12-21', '2026-12-21'), DomainException::class);
gestaloValidarPersonalSinFalta($pdo, 1, 1, '2026-12-22', '2026-12-22');
gestaloValidarPersonalSinFalta($pdo, 2, 1, '2026-12-20', '2026-12-20');
rechazarFalta(fn() => gestaloCrearTareaPersonal($pdo, 1, 1,
    gestaloValidarDatosCrearTareaPersonal('Revisión', 'Revisar', 'inmueble', 1, '2026-12-20')), DomainException::class);
$tareaConfirmada = gestaloBuscarTareaPersonal($pdo, 1, 10);
rechazarFalta(fn() => gestaloCambiarAsignacionTareaPersonal($pdo, 1, 10, 1, $tareaConfirmada), DomainException::class);
rechazarFalta(fn() => gestaloValidarTurnoPersonal($pdo, 1, 1, null, '2026-12-20T08:00', '2026-12-20T12:00'), DomainException::class);
gestaloValidarTurnoPersonal($pdo, 1, 1, null, '2026-12-19T20:00', '2026-12-20T00:00');
gestaloValidarTurnoPersonal($pdo, 1, 1, null, '2026-12-20T08:00', '2026-12-20T12:00', 1);
rechazarFalta(fn() => gestaloValidarTurnoPersonal($pdo, 1, 1, null, '2026-12-20T08:00', '2026-12-20T13:00', 1), DomainException::class);
$falta = gestaloBuscarFaltaPersonal($pdo, 1, 1);
$_POST = ['idFalta' => '1', 'accion' => 'personal_falta_anular'];
$decisionAnulacion = gestaloLeerDecision('personal_falta_anular', 1, $_SESSION['csrf']);
comprobarFalta(!gestaloConfirmarProcesamiento($decisionAnulacion, $pdo, 'personal_falta_anular', 1, 'Empresa')
    && in_array('Acción irreversible', array_column($decisionAnulacion['pendiente']['detalles'], 'etiqueta'), true)
    && (int) $pdo->faltas[0]['eliminado'] === 0,
    'Anular debe advertir y exigir confirmacion aunque este desactivada.');
$_POST = ['empresa' => '1', 'csrf' => $_SESSION['csrf'], 'accion' => 'personal_falta_anular',
    'gestalo_token' => $decisionAnulacion['pendiente']['token'], 'gestalo_decision' => 'aceptar'];
$decisionAnulacion = gestaloLeerDecision('personal_falta_anular', 1, $_SESSION['csrf']);
comprobarFalta(gestaloConfirmarProcesamiento($decisionAnulacion, $pdo, 'personal_falta_anular', 1, 'Empresa'),
    'La anulacion confirmada debe poder procesarse.');
gestaloAnularFaltaPersonal($pdo, 1, 1, $decisionAnulacion['antes']);
gestaloValidarPersonalSinFalta($pdo, 1, 1, '2026-12-20', '2026-12-20');
comprobarFalta($pdo->tareas[0]['idPersonal'] === 2 && $pdo->tareas[1]['idPersonal'] === null, 'Anular recupero asignaciones.');
rechazarFalta(fn() => gestaloAnularFaltaPersonal($pdo, 1, 1, $falta), DomainException::class);

$pdo = new DatosFaltaSimulados();
$datos['asignaciones'] = ['10' => '2', '11' => 'sin_asignar'];
$antes = gestaloPrepararFaltaPersonal($pdo, 1, 1, $datos, $datos['asignaciones']);
$pdo->fallarInsert = true;
rechazarFalta(fn() => gestaloRegistrarFaltaPersonal($pdo, 1, 1, $datos, $antes), PDOException::class);
comprobarFalta($pdo->tareas[0]['idPersonal'] === 1 && !$pdo->faltas && !$pdo->inTransaction(), 'Fallo deja cambios parciales.');
$pdo->fallarInsert = false;
$pdo->tareas[0]['descripcion'] = 'Cambio concurrente';
rechazarFalta(fn() => gestaloRegistrarFaltaPersonal($pdo, 1, 1, $datos, $antes), DomainException::class);
comprobarFalta(!$pdo->faltas && $pdo->tareas[0]['idPersonal'] === 1, 'Guarda snapshot desactualizado.');
$pdo->faltas[] = ['idFalta' => '1', 'idEmpresa' => 1, 'idPersonal' => 2, 'fechaInicio' => '2026-12-21',
    'fechaFin' => '2026-12-21', 'motivo' => '', 'eliminado' => 0];
gestaloPrepararFaltaPersonal($pdo, 1, 1, $datos, ['10' => '2', '11' => 'sin_asignar']);
rechazarFalta(fn() => gestaloPrepararFaltaPersonal($pdo, 1, 1, $datos, ['10' => 'sin_asignar', '11' => '2']), DomainException::class);
$_POST = ['idPersonal' => '1'] + $datos;
$estado = gestaloLeerDecision('personal_falta_crear', 1, $_SESSION['csrf']);
gestaloConfirmarProcesamiento($estado, $pdo, 'personal_falta_crear', 1, 'Empresa');
$_POST = $postDecision;
$_POST['gestalo_token'] = $estado['pendiente']['token'];
$_POST['gestalo_decision'] = 'cancelar';
$cancelada = gestaloLeerDecision('personal_falta_crear', 1, $_SESSION['csrf']);
comprobarFalta($cancelada['cancelada'], 'No permite cancelar.');
rechazarFalta(fn() => gestaloConfirmarProcesamiento($cancelada, $pdo, 'personal_falta_crear', 1, 'Empresa'), InvalidArgumentException::class);
gestaloListarHistorialPersonal($pdo, 1, 'faltas');
$situacion = gestaloListarSituacionPersonal($pdo, 1);
comprobarFalta($situacion[0]['situacion'] === 'ausente' && $situacion[0]['vacacionesVigentes'] === '0', 'Situacion confunde falta con vacaciones o turno.');
echo "Faltas: fechas, revision, confirmacion, aislamiento, tareas, turnos, anulacion y rollback correctos. Sin base de datos.\n";
