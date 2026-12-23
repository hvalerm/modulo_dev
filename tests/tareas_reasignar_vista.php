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
            'nombres' => 'Ana', 'apellidos' => 'Prueba', 'idPersonal' => 7, 'eliminado' => 0,
            'instrucciones' => [['descripcion' => 'Revisar <ducha>', 'estado' => 0]]];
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
    $_GET = in_array($caso, ['crear', 'crear-filtrado'], true)
        ? ['crear' => '1', 'buscarPersonal' => 'Ana', 'documentoPersonal' => '123', 'estadoPersonal' => 'habilitado', 'embed' => '1']
        : [];
    if ($caso === 'crear-filtrado') $_GET += ['buscar' => 'habitación', 'estado' => '', 'desde' => '', 'hasta' => ''];
    if ($caso === 'listado-filtrado') $_GET = ['buscar' => '', 'estado' => '', 'desde' => '', 'hasta' => ''];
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
    $panelRegistradas = $vista->query('//details[contains(concat(" ", normalize-space(@class), " "), " tareas-registradas ")]');
    comprobarReasignacion($panelRegistradas->length === 1
        && !$panelRegistradas->item(0)->hasAttribute('open')
        && $vista->query('//details[contains(@class,"tareas-registradas")]/summary[text()="Tareas registradas"]')->length === 1
        && $vista->query('//details[contains(@class,"tareas-registradas")]//form[contains(@class,"filtros")]')->length === 1
        && $vista->query('//details[contains(@class,"tareas-registradas")]//table[contains(@class,"tabla-tareas")]')->length === 1,
        'El listado y sus filtros deben poder expandirse desde un panel cerrado inicialmente.');
    comprobarReasignacion($vista->query('//button[contains(@class,"abrir-reasignar-tarea")]')->length === 2
        && $vista->query('//button[@data-tarea="12" and @data-personal="7" and text()="Reasignar"]')->length === 1
        && $vista->query('//form[input[@name="accion" and @value="personal_tarea_anular"]]/button[text()="Anular"]')->length === 2,
        'Solo las tareas activas deben ofrecer Reasignar y Anular.');
    comprobarReasignacion($vista->query('//td[strong[text()="Instrucciones"]]/ol/li[text()="Revisar <ducha> — No completada"]')->length === 4,
        'El listado debe mostrar las instrucciones y su estado como texto seguro.');
    comprobarReasignacion($vista->query('//dialog[@id="dialogoReasignarTarea"]/form[input[@name="accion" and @value="personal_tarea_asignar"] and input[@name="csrf" and @value="csrf-prueba"]]')->length === 1
        && $vista->query('//dialog[@id="dialogoReasignarTarea"]//select[@name="idPersonal"]/option[@value=""]')->length === 1
        && $vista->query('//dialog[@id="dialogoReasignarTarea"]//select[@name="idPersonal"]/option[@value="7"]')->length === 1
        && $vista->query('//dialog[@id="dialogoReasignarTarea"]//select[@name="idPersonal"]/option[@value="8"]')->length === 1,
        'El popup debe enviar la asignación y ofrecer todo el personal, incluso con filtros de creación.');
}
$vistaFiltrada = cargarTareasReasignacion('crear-filtrado');
comprobarReasignacion($vistaFiltrada->query('//details[contains(@class,"tareas-registradas") and @open]')->length === 1
    && $vistaFiltrada->query('//details//form[input[@name="crear" and @value="1"] and input[@name="embed" and @value="1"] and input[@name="buscarPersonal" and @value="Ana"] and input[@name="documentoPersonal" and @value="123"] and input[@name="estadoPersonal" and @value="habilitado"]]')->length === 1
    && $vistaFiltrada->query('//details//input[@name="buscar" and @value="habitación"]')->length === 1
    && $vistaFiltrada->query('//h2[text()="Asignar tarea"]')->length === 1,
    'Filtrar tareas debe conservar la asignación y sus filtros, y mostrar los resultados.');
comprobarReasignacion($vistaFiltrada->query('//form[contains(concat(" ", normalize-space(@class), " "), " filtros-personal ") and label/input[@name="buscarPersonal"] and label/input[@name="documentoPersonal"] and label/select[@name="estadoPersonal"]]')->length === 1,
    'Los filtros de personal deben compartir el diseño de columnas.');
comprobarReasignacion($vistaFiltrada->query('//h3[text()="Escoge un personal"]/following-sibling::*[1][contains(@class,"tabla-contenedor") and .//tr[contains(@class,"acceso-personal")]]')->length === 1,
    'La indicación debe aparecer antes de la lista de personal.');
$vistaListadoFiltrado = cargarTareasReasignacion('listado-filtrado');
comprobarReasignacion($vistaListadoFiltrado->query('//details[contains(@class,"tareas-registradas") and @open]')->length === 1,
    'El listado filtrado también debe mostrar los resultados.');
echo "Vista de reasignación: acciones y opciones correctas. Sin BD.\n";
