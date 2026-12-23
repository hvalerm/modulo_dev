<?php
$caso = $argv[1] ?? '';
if ($caso !== '') {
    class ConexionReasignacionSimulada extends PDO { public function __construct() {} }
    function requerirSesion(): void { $_SESSION = ['csrf' => 'csrf-prueba']; }
    function empresaModulo(string $modulo): array { return ['id_empresa' => 1, 'nombre_empresa' => 'Empresa']; }
    function gestaloLeerDecision(string $accion, int $empresa, string $csrf): array
    {
        return ['error' => '', 'pendiente' => null, 'cancelada' => false];
    }
    function getGestaloPDO(): PDO { return new ConexionReasignacionSimulada(); }
    function gestaloListarTareasPersonal(PDO $pdo, int $empresa, string $buscar, string $estado, string $desde, string $hasta): array
    {
        $base = ['descripcion' => 'Preparar habitación', 'prioridad' => 1, 'fechaYHora' => '2026-12-22 00:00:00',
            'nombres' => 'Ana', 'apellidos' => 'Prueba', 'idPersonal' => 7, 'eliminado' => 0];
        return [
            ['idTarea' => 12, 'estado' => 'pendiente'] + $base,
            ['idTarea' => 13, 'estado' => 'en proceso'] + $base,
            ['idTarea' => 14, 'estado' => 'completada'] + $base,
            ['idTarea' => 15, 'estado' => 'pendiente', 'eliminado' => 1] + $base,
        ];
    }
    function gestaloListarPersonal(PDO $pdo, int $empresa, string $nombre = '', string $documento = '', bool $eliminado = false, string $estado = ''): array
    {
        $personas = [
            ['idPersonal' => 7, 'nombres' => 'Ana', 'apellidos' => 'Prueba', 'tipoDocumento' => 'DNI', 'numeroDocumento' => '123', 'habilitado' => 1],
            ['idPersonal' => 8, 'nombres' => 'Beto', 'apellidos' => 'Prueba', 'tipoDocumento' => 'DNI', 'numeroDocumento' => '456', 'habilitado' => 0],
        ];
        return $nombre === '' ? $personas : [$personas[0]];
    }
    function gestaloListarReservas(PDO $pdo, int $empresa): array { return []; }
    function gestaloListarAlojamientos(PDO $pdo, int $empresa): array { return []; }
    function gestaloListarInmueblesNoEliminados(PDO $pdo, int $empresa, bool $todos): array { return []; }
    function gestaloMostrarCrearTareaPersonal(int $empresa, string $csrf, array $reservas, array $alojamientos, array $inmuebles): void {}
    function gestaloMostrarInteracciones(?array $confirmacion, string $mensaje): void {}
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_GET = $caso === 'crear' ? ['crear' => '1', 'buscarPersonal' => 'Ana'] : [];
    $fuente = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Personal/Tareas/tareas.php');
    $fuente = preg_replace('/^require_once .*;\r?$/m', '', $fuente);
    eval(substr($fuente, strlen('<?php')));
    exit;
}

function comprobarReasignacion(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}
function cargarTareasReasignacion(string $caso): DOMXPath
{
    $proceso = proc_open([PHP_BINARY, __FILE__, $caso], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $tuberias);
    comprobarReasignacion(is_resource($proceso), 'No se pudo iniciar la vista simulada.');
    fclose($tuberias[0]);
    $html = stream_get_contents($tuberias[1]);
    $errores = stream_get_contents($tuberias[2]);
    fclose($tuberias[1]);
    fclose($tuberias[2]);
    comprobarReasignacion(proc_close($proceso) === 0 && $errores === '', 'Falló la vista simulada: ' . $errores);
    $documento = new DOMDocument();
    $documento->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
    return new DOMXPath($documento);
}

foreach (['listado', 'crear'] as $caso) {
    $vista = cargarTareasReasignacion($caso);
    comprobarReasignacion($vista->query('//button[contains(@class,"abrir-reasignar-tarea")]')->length === 2
        && $vista->query('//button[@data-tarea="12" and @data-personal="7" and text()="Reasignar"]')->length === 1
        && $vista->query('//form[input[@name="accion" and @value="personal_tarea_anular"]]/button[text()="Anular"]')->length === 2,
        'Solo las tareas activas deben ofrecer Reasignar y Anular.');
    comprobarReasignacion($vista->query('//dialog[@id="dialogoReasignarTarea"]/form[input[@name="accion" and @value="personal_tarea_asignar"] and input[@name="csrf" and @value="csrf-prueba"]]')->length === 1
        && $vista->query('//dialog[@id="dialogoReasignarTarea"]//select[@name="idPersonal"]/option[@value=""]')->length === 1
        && $vista->query('//dialog[@id="dialogoReasignarTarea"]//select[@name="idPersonal"]/option[@value="7"]')->length === 1
        && $vista->query('//dialog[@id="dialogoReasignarTarea"]//select[@name="idPersonal"]/option[@value="8"]')->length === 1,
        'El popup debe enviar la asignación y ofrecer todo el personal, incluso con filtros de creación.');
}
echo "Vista de reasignación: acciones y opciones correctas. Sin BD.\n";
