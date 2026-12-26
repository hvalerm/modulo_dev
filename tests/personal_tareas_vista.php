<?php
$caso = $argv[1] ?? '';
if ($caso !== '') {
    class ConexionPortalPersonalSimulada extends PDO { public function __construct() {} }
    function gestaloIniciarSesionPersonal(): void
    {
        global $caso;
        $_SESSION = ['csrf' => 'csrf-prueba'];
        if (in_array($caso, ['aceptar', 'aceptar-revertir', 'cancelar', 'otro-actor', 'csrf-malo', 'expirada'], true)) {
            $tarea = tareaPortalSimulada();
            unset($tarea['huespedes'], $tarea['instrucciones']);
            $_SESSION['gestalo_portal_tarea_confirmacion'] = [
                'token' => str_repeat('a', 64), 'empresa' => 1,
                'personal' => $caso === 'otro-actor' ? 8 : 7,
                'tarea' => $tarea, 'nuevo' => $caso === 'aceptar-revertir' ? 'pendiente' : 'completada',
                'expira' => time() + ($caso === 'expirada' ? -60 : 60),
            ];
        }
    }
    function getGestaloPDO(): PDO { return new ConexionPortalPersonalSimulada(); }
    function gestaloCrearTokenEmpresaPortal(int $empresa): string { return 'empresa-protegida'; }
    function gestaloLeerEmpresaPortal(mixed $valor): ?int { return $valor === '999' ? 999 : null; }
    function cabeceraPortalSimulada(string $valor, bool $reemplazar = true, int $codigo = 0): void
    {
        $GLOBALS['cabeceraPortalSimulada'] = $valor;
    }
    function gestaloSesionPersonalActual(PDO $pdo): ?array
    {
        global $caso;
        if ($caso === 'sin-sesion') return null;
        return ['idEmpresa' => 1, 'idPersonal' => 7, 'correo' => 'ana@example.test',
            'nombres' => $caso === 'nombre-escapado' ? 'Ana <prueba>' : 'Ana',
            'apellidos' => 'Prueba', 'debeCambiarPwd' => 0];
    }
    function gestaloTelefonoInternacionalDigitos(?string $telefono): ?string
    {
        return $telefono === '+51 999 123 456' ? '51999123456' : null;
    }
    function tareaPortalSimulada(): array
    {
        global $caso;
        return [
            'idTarea' => 12, 'fechaYHora' => '2026-12-21 00:00:00',
            'titulo' => $caso === 'sin-titulo' ? null : 'Revisar <baño>',
            'descripcion' => 'Preparar <habitación>', 'prioridad' => 2,
            'tipoDestino' => 'alojamiento', 'idDestino' => 4, 'idEstancia' => null,
            'estado' => in_array($caso, ['revision-completada', 'aceptar-revertir'], true) ? 'completada' : 'pendiente',
            'idInmueble' => 2, 'idAlojamiento' => 4, 'nombreInmueble' => 'Casa A', 'nombreAlojamiento' => 'Habitación 4', 'esAlojamiento' => 0,
            'zonaHoraria' => 'America/Lima',
            'instrucciones' => [['idInstruccion' => 20, 'descripcion' => 'Limpiar <ducha>', 'estado' => 0]],
            'huespedes' => [
                ['idEstancia' => 3, 'rol' => 'Titular', 'nombres' => 'Ana', 'apellidos' => 'Prueba', 'telefono' => '+51 999 123 456'],
                ['idEstancia' => 3, 'rol' => 'Acompañante', 'nombres' => 'Beto', 'apellidos' => 'Prueba', 'telefono' => '999123456'],
                ['idEstancia' => 3, 'rol' => 'Acompañante', 'nombres' => 'Cris', 'apellidos' => 'Prueba', 'telefono' => null],
                ['idEstancia' => 3, 'rol' => 'Acompañante', 'nombres' => 'Dani', 'apellidos' => 'Prueba', 'telefono' => '123" onclick="alert(1)'],
            ],
        ];
    }
    function gestaloListarTareasAsignadasPersonal(PDO $pdo, int $empresa, int $personal): array
    {
        global $caso;
        if ($empresa !== 1 || $personal !== 7) throw new LogicException('La identidad debe proceder de la sesión.');
        if ($caso === 'solicitudes') throw new LogicException('No debe consultar tareas.');
        if ($caso === 'fallo') throw new PDOException('Fallo simulado de tareas');
        if (in_array($caso, ['revision', 'revision-completada', 'ajena'], true)) {
            return [array_replace(tareaPortalSimulada(), ['instrucciones' => []])];
        }
        if ($caso === 'grupos') {
            $base = tareaPortalSimulada();
            $general = array_replace($base, ['idTarea' => 13, 'tipoDestino' => 'inmueble', 'idAlojamiento' => null, 'nombreAlojamiento' => null, 'instrucciones' => []]);
            $unidad = array_replace($base, ['idTarea' => 14, 'idInmueble' => 3, 'idAlojamiento' => 5, 'nombreInmueble' => 'Casa completa', 'esAlojamiento' => 1,
                'instrucciones' => [['idInstruccion' => 22, 'descripcion' => 'Terminado', 'estado' => 1]]]);
            return [$base, $general, $unidad];
        }
        return $caso === 'vacio' ? [] : [tareaPortalSimulada()];
    }
    function gestaloCambiarEstadoTareaPortal(PDO $pdo, int $empresa, int $personal, array $tarea, string $nuevo): void
    {
        $GLOBALS['acciones'][] = [$empresa, $personal, $tarea['idTarea'], $nuevo];
    }
    function gestaloGuardarProgresoTareasPortal(PDO $pdo, int $empresa, int $personal, array $cambios): void
    {
        $GLOBALS['acciones'][] = ['progreso', $empresa, $personal, $cambios];
    }
    function gestaloCambiarClavePersonal(PDO $pdo, array $persona, string $actual, string $nueva, string $confirmacion): void
    {
        $GLOBALS['acciones'][] = ['clave', $persona['idEmpresa']];
    }
    function gestaloListarArticulosSolicitud(PDO $pdo, int $empresa): array
    {
        global $caso;
        if ($caso !== 'solicitudes') throw new LogicException('Tareas no debe cargar artículos.');
        return [];
    }
    function gestaloListarSolicitudesPersonal(PDO $pdo, int $empresa, string $correo): array { return []; }
    $acciones = [];
    register_shutdown_function(static function () use (&$acciones): void {
        echo '<!-- acciones:' . json_encode($acciones) . ' -->';
        if (isset($_SESSION['gestalo_portal_tarea_confirmacion']['tarea'])) {
            echo '<!-- instrucciones-confirmacion:'
                . (array_key_exists('instrucciones', $_SESSION['gestalo_portal_tarea_confirmacion']['tarea']) ? 'presentes' : 'ausentes')
                . ' -->';
        }
        if (isset($GLOBALS['cabeceraPortalSimulada'])) echo '<!-- ' . $GLOBALS['cabeceraPortalSimulada'] . ' -->';
    });
    $_SERVER['REQUEST_METHOD'] = in_array($caso, ['post-tareas', 'revision', 'revision-completada',
        'aceptar', 'aceptar-revertir', 'cancelar', 'otro-actor', 'csrf-malo', 'ajena', 'expirada', 'clave-cambio',
        'progreso-guardar', 'progreso-csrf', 'progreso-invalido'], true) ? 'POST' : 'GET';
    $_POST = [];
    if ($caso === 'post-tareas') $_POST = ['csrf' => 'csrf-prueba', 'accion' => 'no-valida'];
    if (in_array($caso, ['revision', 'revision-completada', 'ajena'], true)) {
        $_POST = ['csrf' => 'csrf-prueba', 'accion' => 'revisar_tarea', 'idTarea' => $caso === 'ajena' ? '99' : '12'];
    }
    if (in_array($caso, ['aceptar', 'aceptar-revertir', 'cancelar', 'otro-actor', 'csrf-malo', 'expirada'], true)) {
        $_POST = [
            'csrf' => $caso === 'csrf-malo' ? 'mal' : 'csrf-prueba', 'accion' => 'decidir_tarea',
            'token' => str_repeat('a', 64), 'decision' => $caso === 'cancelar' ? 'cancelar' : 'aceptar',
        ];
    }
    if ($caso === 'clave-cambio') {
        $_POST = ['csrf' => 'csrf-prueba', 'claveActual' => 'actual', 'claveNueva' => 'nueva', 'confirmarClave' => 'nueva'];
    }
    if (str_starts_with($caso, 'progreso-')) {
        $_POST = ['csrf' => $caso === 'progreso-csrf' ? 'mal' : 'csrf-prueba', 'accion' => 'guardar_progreso',
            'cambios' => $caso === 'progreso-invalido' ? '{' : '[{"id":12}]'];
    }
    $_GET = ['empresa' => in_array($caso, ['sin-sesion', 'antigua', 'clave-antigua'], true) ? '999' : 'empresa-ajena', 'idPersonal' => '999'];
    if ($caso !== 'inicio') {
        $_GET['seccion'] = $caso === 'invalida' ? 'invalida' : ($caso === 'solicitudes' ? 'solicitudes' : 'tareas');
    }
    $pagina = str_starts_with($caso, 'clave-') ? 'clave.php' : 'solicitudes.php';
    $fuente = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Personal/Solicitudes/' . $pagina);
    $fuente = preg_replace('/^require_once .*;\r?$/m', '', $fuente);
    $fuente = str_replace('header(', 'cabeceraPortalSimulada(', $fuente);
    eval(substr($fuente, strlen('<?php')));
    echo '<!-- codigo:' . (http_response_code() ?: 200) . ' -->';
    exit;
}

require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Solicitudes/solicitudes.php';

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
        if (str_contains($this->sql, 'UNION ALL')) return [];
        $filas = [
            ['idEmpresa' => 1, 'idPersonal' => 7, 'eliminado' => 0, 'idTarea' => 12, 'titulo' => 'Revisar baño', 'estado' => 'pendiente', 'zonaHoraria' => 'America/Lima', 'fechaYHora' => '2026-12-20 00:00:00'],
            ['idEmpresa' => 1, 'idPersonal' => 7, 'eliminado' => 0, 'idTarea' => 13, 'titulo' => 'Inspección', 'estado' => 'completada', 'zonaHoraria' => 'Asia/Tokyo', 'fechaYHora' => '2026-12-21 00:00:00'],
            ['idEmpresa' => 1, 'idPersonal' => 8, 'eliminado' => 0, 'idTarea' => 14, 'titulo' => 'Otra', 'estado' => 'pendiente', 'zonaHoraria' => 'Asia/Tokyo', 'fechaYHora' => '2026-12-21 00:00:00'],
            ['idEmpresa' => 2, 'idPersonal' => 7, 'eliminado' => 0, 'idTarea' => 15, 'titulo' => 'Otra empresa', 'estado' => 'pendiente', 'zonaHoraria' => 'Asia/Tokyo', 'fechaYHora' => '2026-12-21 00:00:00'],
            ['idEmpresa' => 1, 'idPersonal' => 7, 'eliminado' => 1, 'idTarea' => 16, 'titulo' => 'Anulada', 'estado' => 'pendiente', 'zonaHoraria' => 'Asia/Tokyo', 'fechaYHora' => '2026-12-21 00:00:00'],
            ['idEmpresa' => 1, 'idPersonal' => 7, 'eliminado' => 0, 'idTarea' => 17, 'titulo' => 'En otra zona', 'estado' => 'pendiente', 'zonaHoraria' => 'America/Lima', 'fechaYHora' => '2026-12-21 00:00:00'],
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
$ahora = new DateTimeImmutable('2026-12-21 01:00:00', new DateTimeZone('UTC'));
$tareas = gestaloConsultarTareasPortal($pdo, 1, 7, null, false, $ahora);
comprobarTareasVista(str_contains($pdo->sql, 'FROM vw_gestalo_personal_tarea')
    && str_contains($pdo->sql, 'WHERE t.idEmpresa = ? AND t.idPersonal = ? AND t.eliminado = 0')
    && array_slice($pdo->parametros, 0, 2) === [1, 7]
    && array_column($tareas, 'idTarea') === [12, 13],
    'La consulta debe limitar las tareas no eliminadas a la empresa y persona, incluyendo completadas.');
try {
    gestaloListarTareasAsignadasPersonal($pdo, 1, 0);
    throw new RuntimeException('Aceptó una identidad de personal inválida.');
} catch (InvalidArgumentException $e) {
    // La identidad inválida debe rechazarse antes de consultar.
}

$html = cargarPortalSimulado('inicio');
$documento = new DOMDocument();
$documento->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
$vista = new DOMXPath($documento);
comprobarTareasVista($vista->query('//h1[text()="Mi vista de Ana Prueba"]')->length === 1
    && $vista->query('//title[text()="Mi vista de Ana Prueba | GESTALO"]')->length === 1
    && $vista->query('//nav[@aria-label="Secciones de la vista de personal"]/a')->length === 2
    && $vista->query('//nav[@aria-label="Secciones de la vista de personal"]/a')->item(0)->textContent === 'Tareas asignadas'
    && $vista->query('//nav[@aria-label="Secciones de la vista de personal"]/a')->item(1)->textContent === 'Solicitudes'
    && $vista->query('//nav/a[@aria-current="page" and contains(@href,"seccion=tareas")]')->length === 1
    && $vista->query('//nav/a[contains(@href,"empresa=empresa-protegida")]')->length === 2
    && $vista->query('//a[contains(@href,"empresa=empresa-ajena")]')->length === 0
    && $vista->query('//form[@id="solicitud-form"]')->length === 0
    && str_contains($html, 'Revisar &lt;baño&gt;')
    && str_contains($html, 'Preparar &lt;habitación&gt;')
    && str_contains($html, 'Limpiar &lt;ducha&gt;')
    && !str_contains($html, '2026-12-21') && str_contains($html, 'Casa A') && str_contains($html, 'Habitación 4')
    && str_contains($html, 'https://wa.me/51999123456') && str_contains($html, 'actualiza el teléfono con código de país')
    && str_contains($html, 'No se agregó número de teléfono.')
    && str_contains($html, 'Pendiente') && str_contains($html, '<!-- codigo:200 -->'),
    'La pestaña de tareas debe mostrar los datos escapados de la sesión, sin el formulario de solicitudes.');
comprobarTareasVista($vista->query('//a[@href="tel:+51999123456" and text()="Contactar por llamada"]')->length === 1
    && $vista->query('//a[@href="tel:999123456" and text()="Contactar por llamada"]')->length === 1
    && $vista->query('//a[@href="https://wa.me/51999123456" and text()="Contartar por WhatsApp" and @target="_blank" and @rel="noopener noreferrer"]')->length === 1
    && $vista->query('//a[starts-with(@href,"tel:")]')->length === 2
    && $vista->query('//a[starts-with(@href,"https://wa.me/")]')->length === 1
    && !str_contains($vista->query('//h4[text()="Huéspedes relacionados"]/following-sibling::ul[1]')->item(0)->textContent, '999123456')
    && !str_contains($vista->query('//h4[text()="Huéspedes relacionados"]/following-sibling::ul[1]')->item(0)->textContent, '+51 999 123 456')
    && str_contains($html, 'No se puede llamar: actualiza el número de teléfono.')
    && str_contains($html, 'No se agregó número de teléfono.'),
    'Los contactos deben ofrecer llamada y WhatsApp cuando corresponda, sin mostrar números ni enlazar teléfonos inválidos.');
comprobarTareasVista(str_contains(cargarPortalSimulado('tareas'), 'Mis tareas de hoy'),
    'La selección explícita de tareas debe seguir funcionando.');
$htmlGrupos = cargarPortalSimulado('grupos');
$documentoGrupos = new DOMDocument();
$documentoGrupos->loadHTML('<?xml encoding="UTF-8">' . $htmlGrupos, LIBXML_NOERROR | LIBXML_NOWARNING);
$grupos = new DOMXPath($documentoGrupos);
comprobarTareasVista($grupos->query('//table/caption[text()="Casa A"]')->length === 1
    && $grupos->query('//table//button[text()="Habitación 4"]')->length === 1
    && $grupos->query('//table//button[text()="GENERAL - Casa A"]')->length === 1
    && $grupos->query('//button[contains(@class,"completado") and contains(text(),"Casa completa")]')->length === 1
    && $grupos->query('//dialog[contains(@class,"dialogo-tareas")]')->length === 3
    && $grupos->query('//input[contains(@class,"estado-manual")]')->length === 1
    && $grupos->query('//input[contains(@class,"estado-instruccion") and @checked]')->length === 1,
    'Debe agrupar alojamientos y tareas generales, destacando la unidad completada y permitiendo el estado manual.');
$progreso = cargarPortalSimulado('progreso-guardar');
comprobarTareasVista(str_contains($progreso, '<!-- acciones:[["progreso",1,7,[{"id":12}]]] -->')
    && str_contains($progreso, 'Location: solicitudes.php?'),
    'Guardar debe procesar el progreso de la sesión y redirigir.');
foreach (['progreso-csrf', 'progreso-invalido'] as $casoProgreso) {
    $respuestaProgreso = cargarPortalSimulado($casoProgreso);
    comprobarTareasVista(str_contains($respuestaProgreso, '<!-- acciones:[] -->')
        && str_contains($respuestaProgreso, $casoProgreso === 'progreso-csrf' ? '<!-- codigo:403 -->' : '<!-- codigo:422 -->'),
        'Un progreso sin CSRF o con datos inválidos no debe guardarse.');
}
$nombreEscapado = cargarPortalSimulado('nombre-escapado');
comprobarTareasVista(str_contains($nombreEscapado, '<h1>Mi vista de Ana &lt;prueba&gt; Prueba</h1>')
    && str_contains($nombreEscapado, '<title>Mi vista de Ana &lt;prueba&gt; Prueba | GESTALO</title>'),
    'El nombre del personal debe escaparse en el título y el encabezado.');
comprobarTareasVista(str_contains(cargarPortalSimulado('sin-sesion'), '<!-- Location: acceso.php?empresa=empresa-protegida -->'),
    'Sin sesión debe volver al acceso sin exponer la empresa numérica del enlace antiguo.');
comprobarTareasVista(str_contains(cargarPortalSimulado('antigua'), 'Location: solicitudes.php?empresa=empresa-protegida'),
    'Una URL antigua con sesión debe redirigirse a la empresa cifrada de la sesión.');
comprobarTareasVista(str_contains(cargarPortalSimulado('clave-antigua'), 'Location: clave.php?empresa=empresa-protegida'),
    'La página de contraseña debe reemplazar la empresa numérica de enlaces antiguos.');
$cambioClave = cargarPortalSimulado('clave-cambio');
comprobarTareasVista(str_contains($cambioClave, '<!-- acciones:[["clave",1]] -->')
    && str_contains($cambioClave, '<!-- Location: solicitudes.php?empresa=empresa-protegida -->'),
    'Al cambiar la contraseña debe regresar con la empresa de la sesión cifrada.');
comprobarTareasVista(str_contains(cargarPortalSimulado('sin-titulo'), 'Tarea #12')
    && str_contains(cargarPortalSimulado('sin-titulo'), 'Preparar &lt;habitación&gt;'),
    'Las tareas históricas sin título deben conservar su identificador y descripción.');

$solicitudes = cargarPortalSimulado('solicitudes');
comprobarTareasVista(str_contains($solicitudes, 'Presentar una solicitud')
    && str_contains($solicitudes, 'Historial de mis solicitudes')
    && str_contains($solicitudes, 'aria-current="page"') && str_contains($solicitudes, '<!-- codigo:200 -->'),
    'El acceso original debe seguir mostrando las solicitudes sin cargar tareas.');
$fallo = cargarPortalSimulado('fallo');
comprobarTareasVista(str_contains($fallo, 'No se pudieron cargar las tareas.')
    && !str_contains($fallo, 'No tienes tareas asignadas') && str_contains($fallo, '<!-- codigo:503 -->'),
    'Un fallo de tareas debe mostrarse sin presentar un estado vacío engañoso.');
comprobarTareasVista(str_contains(cargarPortalSimulado('vacio'), 'No tienes tareas asignadas para hoy.'),
    'Debe explicarse cuando no existen tareas asignadas.');
comprobarTareasVista(str_contains(cargarPortalSimulado('post-tareas'), '<!-- codigo:400 -->'),
    'Tareas no debe aceptar acciones por POST.');
comprobarTareasVista(str_contains(cargarPortalSimulado('invalida'), '<!-- codigo:400 -->'),
    'Una pestaña inválida debe rechazarse.');
$revision = cargarPortalSimulado('revision');
comprobarTareasVista(str_contains($revision, 'Confirmar indica que realizaste esta tarea')
    && str_contains($revision, '<!-- acciones:[] -->')
    && str_contains($revision, '<!-- instrucciones-confirmacion:ausentes -->'),
    'Revisar debe conservar la confirmación de tarea sin incluir datos adicionales.');
$revisionPendiente = cargarPortalSimulado('revision-completada');
comprobarTareasVista(str_contains($revisionPendiente, 'Confirmar devolverá esta tarea a pendiente')
    && str_contains($revisionPendiente, '<!-- acciones:[] -->'), 'Debe explicarse el efecto de volver a pendiente.');
$aceptar = cargarPortalSimulado('aceptar');
comprobarTareasVista(str_contains($aceptar, '<!-- acciones:[[1,7,12,"completada"]] -->')
    && str_contains($aceptar, '<!-- Location: solicitudes.php?empresa=empresa-protegida&seccion=tareas -->'),
    'Solo la confirmación aceptada debe procesar la tarea.');
$revertir = cargarPortalSimulado('aceptar-revertir');
comprobarTareasVista(str_contains($revertir, '<!-- acciones:[[1,7,12,"pendiente"]] -->'),
    'La confirmación aceptada debe permitir volver a pendiente.');
$cancelar = cargarPortalSimulado('cancelar');
comprobarTareasVista(str_contains($cancelar, 'El estado de la tarea no cambió')
    && str_contains($cancelar, '<!-- acciones:[] -->'), 'Cancelar no debe procesar la tarea.');
foreach (['otro-actor', 'csrf-malo', 'ajena', 'expirada'] as $caso) {
    $respuesta = cargarPortalSimulado($caso);
    comprobarTareasVista(str_contains($respuesta, '<!-- acciones:[] -->')
        && str_contains($respuesta, $caso === 'csrf-malo' ? '<!-- codigo:403 -->' : '<!-- codigo:409 -->'),
        'Debe rechazarse una acción ajena o sin CSRF válido.');
}
echo "Vista de tareas del personal: pruebas simuladas correctas. Sin BD.\n";
