<?php
$caso = $argv[1] ?? '';
if ($caso !== '') {
    class ConexionPortalPersonalSimulada extends PDO { public function __construct() {} }
    function gestaloIniciarSesionPersonal(): void { $_SESSION = ['csrf' => 'csrf-prueba']; }
    function getGestaloPDO(): PDO { return new ConexionPortalPersonalSimulada(); }
    function gestaloSesionPersonalActual(PDO $pdo): ?array
    {
        return ['idEmpresa' => 1, 'idPersonal' => 7, 'correo' => 'ana@example.test',
            'nombres' => 'Ana', 'apellidos' => 'Prueba', 'debeCambiarPwd' => 0];
    }
    function gestaloListarTareasAsignadasPersonal(PDO $pdo, int $empresa, int $personal): array
    {
        global $caso;
        if ($empresa !== 1 || $personal !== 7) throw new LogicException('La identidad debe proceder de la sesión.');
        if ($caso === 'solicitudes' || $caso === 'post-tareas') throw new LogicException('No debe consultar tareas.');
        if ($caso === 'fallo') throw new PDOException('Fallo simulado de tareas');
        if ($caso === 'vacio') return [];
        return [[
            'idTarea' => 12, 'fechaYHora' => '2026-12-21 00:00:00',
            'descripcion' => 'Preparar <habitación>', 'prioridad' => 2,
            'tipoDestino' => 'alojamiento', 'idDestino' => 4, 'estado' => 'pendiente',
        ]];
    }
    function gestaloListarArticulosSolicitud(PDO $pdo, int $empresa): array
    {
        global $caso;
        if ($caso !== 'solicitudes') throw new LogicException('Tareas no debe cargar artículos.');
        return [];
    }
    function gestaloListarSolicitudesPersonal(PDO $pdo, int $empresa, string $correo): array { return []; }
    $_SERVER['REQUEST_METHOD'] = $caso === 'post-tareas' ? 'POST' : 'GET';
    $_GET = ['empresa' => '999', 'idPersonal' => '999'];
    if ($caso !== 'solicitudes') $_GET['seccion'] = $caso === 'invalida' ? 'invalida' : 'tareas';
    $fuente = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Personal/Solicitudes/solicitudes.php');
    $fuente = preg_replace('/^require_once .*;\r?$/m', '', $fuente);
    eval(substr($fuente, strlen('<?php')));
    echo '<!-- codigo:' . (http_response_code() ?: 200) . ' -->';
    exit;
}

require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/solicitudes.php';

class ConsultaTareasVistaSimulada extends PDOStatement
{
    public function __construct(private PdoTareasVistaSimulado $pdo, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->pdo->sql = $this->sql;
        $this->pdo->parametros = $params ?? [];
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $filas = [
            ['idEmpresa' => 1, 'idPersonal' => 7, 'eliminado' => 0, 'idTarea' => 12, 'estado' => 'pendiente'],
            ['idEmpresa' => 1, 'idPersonal' => 7, 'eliminado' => 0, 'idTarea' => 13, 'estado' => 'completada'],
            ['idEmpresa' => 1, 'idPersonal' => 8, 'eliminado' => 0, 'idTarea' => 14, 'estado' => 'pendiente'],
            ['idEmpresa' => 2, 'idPersonal' => 7, 'eliminado' => 0, 'idTarea' => 15, 'estado' => 'pendiente'],
            ['idEmpresa' => 1, 'idPersonal' => 7, 'eliminado' => 1, 'idTarea' => 16, 'estado' => 'pendiente'],
        ];
        return array_values(array_filter($filas, fn(array $fila): bool =>
            $fila['idEmpresa'] === $this->pdo->parametros[0]
            && $fila['idPersonal'] === $this->pdo->parametros[1] && $fila['eliminado'] === 0
        ));
    }
}

class PdoTareasVistaSimulado extends PDO
{
    public string $sql = '';
    public array $parametros = [];
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new ConsultaTareasVistaSimulada($this, $query);
    }
}

function comprobarTareasVista(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}

function cargarPortalSimulado(string $caso): string
{
    $proceso = proc_open([PHP_BINARY, __FILE__, $caso], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $tuberias);
    comprobarTareasVista(is_resource($proceso), 'No se pudo iniciar el portal simulado.');
    fclose($tuberias[0]);
    $html = stream_get_contents($tuberias[1]);
    $errores = stream_get_contents($tuberias[2]);
    fclose($tuberias[1]);
    fclose($tuberias[2]);
    $codigo = proc_close($proceso);
    comprobarTareasVista($codigo === 0 && ($errores === '' || $caso === 'fallo'),
        'El portal simulado falló: ' . $errores);
    return $html;
}

$pdo = new PdoTareasVistaSimulado();
$tareas = gestaloListarTareasAsignadasPersonal($pdo, 1, 7);
comprobarTareasVista(str_contains($pdo->sql, 'FROM vw_gestalo_personal_tarea')
    && str_contains($pdo->sql, 'WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 0')
    && $pdo->parametros === [1, 7]
    && array_column($tareas, 'idTarea') === [12, 13],
    'La consulta debe limitar las tareas no eliminadas a la empresa y persona, incluyendo completadas.');
try {
    gestaloListarTareasAsignadasPersonal($pdo, 1, 0);
    throw new RuntimeException('Aceptó una identidad de personal inválida.');
} catch (InvalidArgumentException $e) {
    // La identidad inválida debe rechazarse antes de consultar.
}

$html = cargarPortalSimulado('tareas');
$documento = new DOMDocument();
$documento->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
$vista = new DOMXPath($documento);
comprobarTareasVista($vista->query('//nav[@aria-label="Secciones de la vista de personal"]/a')->length === 2
    && $vista->query('//nav[@aria-label="Secciones de la vista de personal"]/a')->item(0)->textContent === 'Tareas asignadas'
    && $vista->query('//nav[@aria-label="Secciones de la vista de personal"]/a')->item(1)->textContent === 'Solicitudes'
    && $vista->query('//nav/a[@aria-current="page" and contains(@href,"seccion=tareas")]')->length === 1
    && $vista->query('//nav/a[contains(@href,"empresa=1")]')->length === 2
    && $vista->query('//form[@id="solicitud-form"]')->length === 0
    && str_contains($html, 'Preparar &lt;habitación&gt;')
    && str_contains($html, '2026-12-21') && str_contains($html, 'Alojamiento #4')
    && str_contains($html, 'Pendiente') && str_contains($html, '<!-- codigo:200 -->'),
    'La pestaña de tareas debe mostrar los datos escapados de la sesión, sin el formulario de solicitudes.');

$solicitudes = cargarPortalSimulado('solicitudes');
comprobarTareasVista(str_contains($solicitudes, 'Presentar una solicitud')
    && str_contains($solicitudes, 'Historial de mis solicitudes')
    && str_contains($solicitudes, 'aria-current="page"') && str_contains($solicitudes, '<!-- codigo:200 -->'),
    'El acceso original debe seguir mostrando las solicitudes sin cargar tareas.');
$fallo = cargarPortalSimulado('fallo');
comprobarTareasVista(str_contains($fallo, 'No se pudieron cargar las tareas.')
    && !str_contains($fallo, 'No tienes tareas asignadas') && str_contains($fallo, '<!-- codigo:503 -->'),
    'Un fallo de tareas debe mostrarse sin presentar un estado vacío engañoso.');
comprobarTareasVista(str_contains(cargarPortalSimulado('vacio'), 'No tienes tareas asignadas por ahora.'),
    'Debe explicarse cuando no existen tareas asignadas.');
comprobarTareasVista(str_contains(cargarPortalSimulado('post-tareas'), '<!-- codigo:400 -->'),
    'Tareas no debe aceptar acciones por POST.');
comprobarTareasVista(str_contains(cargarPortalSimulado('invalida'), '<!-- codigo:400 -->'),
    'Una pestaña inválida debe rechazarse.');
echo "Vista de tareas del personal: pruebas simuladas correctas. Sin BD.\n";
