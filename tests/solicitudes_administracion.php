<?php
$caso = getenv('GESTALO_CASO_SOLICITUDES');
if ($caso !== false) {
    class PdoSolicitudesAdministracionSimulado extends PDO
    {
        public array $consultas = [];
        public function __construct() {}
        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            return new ConsultaSolicitudesAdministracionSimulada($this, $query);
        }
    }

    class ConsultaSolicitudesAdministracionSimulada extends PDOStatement
    {
        private array $parametros = [];
        public function __construct(private PdoSolicitudesAdministracionSimulado $pdo, private string $sql) {}
        public function execute(?array $params = null): bool
        {
            $this->parametros = $params ?? [];
            $this->pdo->consultas[] = [$this->sql, $this->parametros];
            return true;
        }
        public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
        {
            if (str_contains($this->sql, 'FROM vw_gestalo_solicitudes_inventario_detalle AS d')) {
                if (!str_contains($this->sql, 'WHERE d.idEmpresa = ? AND d.idSolicitud = ?')) {
                    throw new LogicException('La consulta de detalle no está aislada por empresa y solicitud.');
                }
                return [[
                    'idDetalleSolicitud' => 3, 'idUnidad' => null, 'tipoAccion' => 'otra',
                    'nombreArticulo' => null, 'datosPropuestos' => '{"descripcion":"Contenido reservado"}',
                ]];
            }
            if (!str_contains($this->sql, 'WHERE s.idEmpresa = ?')) {
                throw new LogicException('La consulta del listado no está aislada por empresa.');
            }
            $filas = [
                ['idEmpresa' => 1, 'idSolicitud' => 17, 'estado' => 'pendiente', 'motivo' => 'Solicitar materiales'],
                ['idEmpresa' => 1, 'idSolicitud' => 18, 'estado' => 'aceptada', 'motivo' => 'Solicitud cerrada'],
                ['idEmpresa' => 1, 'idSolicitud' => 20, 'estado' => 'pendiente', 'motivo' => ''],
                ['idEmpresa' => 2, 'idSolicitud' => 19, 'estado' => 'pendiente', 'motivo' => 'Otra empresa'],
            ];
            $indice = 1;
            $estado = str_contains($this->sql, 'AND s.estado = ?') ? $this->parametros[$indice++] : null;
            $id = str_contains($this->sql, 'AND s.idSolicitud = ?') ? $this->parametros[$indice] : null;
            $filas = array_filter($filas, fn(array $fila): bool =>
                $fila['idEmpresa'] === $this->parametros[0]
                && ($estado === null || $fila['estado'] === $estado)
                && ($id === null || $fila['idSolicitud'] === $id)
            );
            return array_values(array_map(static fn(array $fila): array => $fila + [
                'idCuentaSolicitante' => 4, 'correoSolicitante' => null,
                'nombres' => null, 'apellidos' => null, 'fechaSolicitud' => '2026-01-01',
                'respuestaAnfitrion' => null,
            ], $filas));
        }
    }

    $pdoSimulado = new PdoSolicitudesAdministracionSimulado();
    $acciones = [];
    function requerirSesion(): void {}
    function empresaModulo(string $modulo): array { return ['id_empresa' => 1, 'nombre_empresa' => 'Prueba']; }
    function getPDO(): PDO { global $pdoSimulado; return $pdoSimulado; }
    function getGestaloPDO(): PDO { global $pdoSimulado; return $pdoSimulado; }
    function cuentaPuedeAdministrarConfirmacionesGestalo(PDO $pdo, int $cuenta, int $empresa): bool
    {
        return getenv('GESTALO_CASO_SOLICITUDES') !== 'sin-permiso';
    }
    function gestaloMostrarInteracciones(array $confirmacion, string $mensaje): void
    {
        if ($confirmacion['pendiente'] !== null) echo '<div>CONFIRMACIÓN PENDIENTE</div>';
    }
    function gestaloDatosConfirmacion(PDO $pdo, string $accion, int $empresa, string $nombre, ?array $plataforma = null): array
    {
        return [
            'datos' => ['accion' => 'resolver', 'idSolicitud' => $_POST['idSolicitud']],
            'antes' => getenv('GESTALO_CASO_SOLICITUDES') === 'cambio-concurrente' ? ['revision' => 2] : null,
            'detalles' => [], 'sinCambios' => false, 'titulo' => 'Confirmar',
        ];
    }
    function gestaloConfirmacionesHabilitadas(PDO $pdo, int $empresa): bool
    {
        return getenv('GESTALO_CASO_SOLICITUDES') !== 'sin-popup';
    }
    function gestaloProcesarResolucionSolicitudInventario(PDO $pdo, int $empresa, int $cuenta, array $confirmacion, string $nombre): array
    {
        global $acciones;
        $acciones[] = ['resolver', $empresa, $_POST['idSolicitud']];
        return ['aceptadas' => 1, 'rechazadas' => 0, 'sinDecidir' => 0, 'movimientos' => 0];
    }
    function gestaloCancelarSolicitudAdministracion(PDO $pdo, int $empresa, int $cuenta, int $id): void
    {
        global $acciones;
        $acciones[] = ['cancelar', $empresa, $id];
    }

    $raiz = __DIR__ . '/../Modulos/GESTALO/';
    if ($caso === 'menu') {
        define('GESTALO_ICONO_INMUEBLE', 'icono');
        define('GESTALO_ICONO_CALENDARIO', 'icono');
        function gestaloListarAlojamientos(PDO $pdo, int $id): array { return []; }
        function gestaloListarInmueblesNoEliminados(PDO $pdo, int $id, bool $todos): array { return []; }
        function gestaloInmueblesMenu(array $inmuebles, ?int $empresa, array $alojamientos): array { return []; }
        require_once __DIR__ . '/../Complementos/util/menuEmpresas.php';
        $fuente = file_get_contents($raiz . 'menuLateral.php');
        $fuente = preg_replace('/^require_once .*;\r?$/m', '', $fuente);
        $construirMenu = eval(substr($fuente, strlen('<?php')));
        $unica = $construirMenu(['idModulo' => 1, 'idEmpresa' => 1, 'nombreModulo' => 'GESTALO'], '');
        $multiple = $construirMenu(['idModulo' => 1, 'idEmpresa' => 2, 'nombreModulo' => 'GESTALO', 'multiempresa' => true], '');
        echo json_encode([$unica['principal'][2], paginasEmpresa($multiple['principal'][2], 2)]);
        exit;
    }

    $util = file_get_contents($raiz . 'Nucleo/util/solicitudes.php');
    $inicio = strpos($util, 'function gestaloDecodificarPropuestaSolicitud(');
    $fin = strpos($util, 'function gestaloPrepararResolucionSolicitudInventario(', $inicio);
    eval(substr($util, $inicio, $fin - $inicio));
    $confirmaciones = file_get_contents($raiz . 'Nucleo/util/confirmaciones.php');
    $inicio = strpos($confirmaciones, 'function gestaloLeerDecision(');
    $fin = strpos($confirmaciones, 'function gestaloConfirmacionesHabilitadas(', $inicio);
    eval(substr($confirmaciones, $inicio, $fin - $inicio));
    $inicio = strpos($confirmaciones, 'function gestaloConfirmarProcesamiento(');
    eval(substr($confirmaciones, $inicio));

    $_SESSION = ['usuario_id' => 8, 'csrf' => 'csrf-prueba'];
    $_GET = ['empresa' => '1', 'embed' => '1', 'estado' => 'pendiente'];
    $_POST = [];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    if ($caso !== 'listado') $_GET['solicitud'] = match ($caso) {
        'otra-empresa' => '19', 'invalida' => '0', 'detalle-aceptado', 'confirmacion-alterada' => '18', default => '17',
    };
    if ($caso === 'filtro-invalido') $_GET['estado'] = 'desconocido';
    if (in_array($caso, ['preparar', 'aceptar', 'cancelar-confirmacion', 'cancelar-solicitud', 'alterada', 'confirmacion-alterada', 'sin-popup', 'cambio-concurrente'], true)) {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['empresa' => '1', 'csrf' => 'csrf-prueba', 'accion' => 'resolver', 'idSolicitud' => '17'];
        if ($caso === 'alterada') $_POST['idSolicitud'] = '18';
        if ($caso === 'cancelar-solicitud') $_POST['accion'] = 'cancelar';
        if (in_array($caso, ['aceptar', 'cancelar-confirmacion', 'confirmacion-alterada', 'cambio-concurrente'], true)) {
            $token = str_repeat('a', 64);
            $_SESSION['gestalo_confirmaciones'][$token] = [
                'accion' => 'inventario_solicitud_resolver', 'empresa' => 1, 'expira' => time() + 60,
                'datos' => ['accion' => 'resolver', 'idSolicitud' => '17'],
                'antes' => null, 'detalles' => [],
            ];
            $_POST = ['empresa' => '1', 'csrf' => 'csrf-prueba', 'gestalo_token' => $token,
                'gestalo_decision' => $caso === 'cancelar-confirmacion' ? 'cancelar' : 'aceptar'];
        }
    }
    register_shutdown_function(static function () use ($pdoSimulado, &$acciones): void {
        echo "\n<!-- SIMULACION " . json_encode(['consultas' => $pdoSimulado->consultas, 'acciones' => $acciones]) . " -->";
    });
    $fuente = file_get_contents($raiz . 'Inventario/Solicitudes/solicitudes.php');
    $fuente = preg_replace('/^require_once .*;\r?$/m', '', $fuente);
    eval(substr($fuente, strlen('<?php')));
    exit;
}

function comprobarAdministracionSolicitudes(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}

function ejecutarCasoAdministracion(string $caso): string
{
    $cgi = dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . (PHP_OS_FAMILY === 'Windows' ? 'php-cgi.exe' : 'php-cgi');
    if (!is_file($cgi)) throw new RuntimeException('Se necesita php-cgi junto al intérprete PHP para las pruebas.');
    $proceso = proc_open([$cgi, '-d', 'cgi.force_redirect=0'], [
        0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
    ], $tuberias, null, [
        'GESTALO_CASO_SOLICITUDES' => $caso, 'SCRIPT_FILENAME' => __FILE__,
        'REQUEST_METHOD' => 'GET', 'REDIRECT_STATUS' => '1',
        'SystemRoot' => getenv('SystemRoot') ?: '', 'PATH' => getenv('PATH') ?: '',
    ]);
    if (!is_resource($proceso)) throw new RuntimeException('No se pudo iniciar php-cgi.');
    fclose($tuberias[0]);
    $salida = stream_get_contents($tuberias[1]);
    $errores = stream_get_contents($tuberias[2]);
    fclose($tuberias[1]);
    fclose($tuberias[2]);
    $codigo = proc_close($proceso);
    comprobarAdministracionSolicitudes($codigo === 0 && $errores === '', "Falló $caso: $errores\n$salida");
    return $salida;
}

function extraerSimulacion(string $respuesta): array
{
    comprobarAdministracionSolicitudes((bool) preg_match('/<!-- SIMULACION (.+) -->/', $respuesta, $coincidencias), 'Falta el resultado simulado.');
    return json_decode($coincidencias[1], true, 512, JSON_THROW_ON_ERROR);
}

$menu = ejecutarCasoAdministracion('menu');
$menu = json_decode(substr($menu, strpos($menu, "\r\n\r\n") + 4), true, 512, JSON_THROW_ON_ERROR);
foreach ($menu as $indice => $opciones) {
    $personal = array_values(array_filter($opciones, static fn($item): bool => is_array($item) && ($item[0] ?? '') === 'Personal'))[0][1];
    $solicitud = array_values(array_filter($personal, static fn($item): bool => is_array($item) && ($item[0] ?? '') === 'Solicitudes'))[0];
    comprobarAdministracionSolicitudes(str_ends_with($solicitud[2], 'Inventario/Solicitudes/solicitudes.php?empresa=' . ($indice + 1)),
        'El acceso de Personal debe abrir la gestión de la empresa seleccionada.');
}

$listado = ejecutarCasoAdministracion('listado');
$simulacion = extraerSimulacion($listado);
comprobarAdministracionSolicitudes(str_contains($listado, 'Solicitar materiales')
    && str_contains($listado, 'Solicitud #20') && !str_contains($listado, 'Solicitud cerrada')
    && !str_contains($listado, 'Otra empresa') && !str_contains($listado, 'Contenido reservado')
    && str_contains($listado, 'empresa=1&amp;embed=1&amp;estado=pendiente&amp;solicitud=17')
    && count($simulacion['consultas']) === 1,
    'El listado debe mostrar títulos filtrados sin cargar detalles y conservar el contexto.');

$detalle = ejecutarCasoAdministracion('detalle');
$simulacion = extraerSimulacion($detalle);
comprobarAdministracionSolicitudes(str_contains($detalle, 'Contenido reservado')
    && str_contains($detalle, 'Revisar y confirmar decisión') && str_contains($detalle, 'Cancelar solicitud')
    && str_contains($detalle, 'empresa=1&amp;embed=1&amp;estado=pendiente')
    && count($simulacion['consultas']) === 2
    && $simulacion['consultas'][0][1] === [1, 17] && $simulacion['consultas'][1][1] === [1, 17],
    'El detalle debe consultar solo la solicitud de la empresa y ofrecer sus acciones.');
comprobarAdministracionSolicitudes(str_contains(ejecutarCasoAdministracion('detalle-aceptado'), 'Solicitud cerrada'),
    'El detalle debe seguir visible cuando su estado ya no coincide con el filtro.');
comprobarAdministracionSolicitudes(str_contains(ejecutarCasoAdministracion('otra-empresa'), 'Status: 404')
    && str_contains(ejecutarCasoAdministracion('invalida'), 'Status: 400')
    && str_contains(ejecutarCasoAdministracion('filtro-invalido'), 'Status: 400')
    && str_contains(ejecutarCasoAdministracion('sin-permiso'), 'Status: 403'),
    'Una solicitud ajena o un identificador inválido deben rechazarse.');
comprobarAdministracionSolicitudes(str_contains(ejecutarCasoAdministracion('preparar'), 'CONFIRMACIÓN PENDIENTE'),
    'La preparación de una decisión debe mostrar la confirmación.');
foreach (['aceptar' => 'resolver', 'sin-popup' => 'resolver', 'cancelar-solicitud' => 'cancelar'] as $caso => $accion) {
    $respuesta = ejecutarCasoAdministracion($caso);
    $simulacion = extraerSimulacion($respuesta);
    comprobarAdministracionSolicitudes(str_contains($respuesta, 'Status: 303')
        && str_contains($respuesta, 'Location: solicitudes.php?empresa=1&embed=1&estado=pendiente&solicitud=17')
        && ($simulacion['acciones'][0][0] ?? null) === $accion,
        'La acción confirmada debe procesarse y conservar el contexto al redirigir.');
}
$cancelada = ejecutarCasoAdministracion('cancelar-confirmacion');
comprobarAdministracionSolicitudes(extraerSimulacion($cancelada)['acciones'] === []
    && str_contains($cancelada, 'Contenido reservado') && str_contains($cancelada, 'No se realizaron cambios.'),
    'Cancelar la confirmación no debe procesar la solicitud y debe mostrar el resultado.');
foreach (['alterada', 'confirmacion-alterada'] as $caso) {
    $alterada = ejecutarCasoAdministracion($caso);
    comprobarAdministracionSolicitudes(str_contains($alterada, 'Status: 400')
        && extraerSimulacion($alterada)['acciones'] === [], 'Una acción para otra solicitud debe rechazarse.');
}
$cambio = ejecutarCasoAdministracion('cambio-concurrente');
comprobarAdministracionSolicitudes(str_contains($cambio, 'Status: 409')
    && extraerSimulacion($cambio)['acciones'] === [], 'Los cambios concurrentes deben impedir el procesamiento.');
echo "Solicitudes administrativas: pruebas simuladas correctas.\n";
