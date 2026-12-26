<?php
declare(strict_types=1);

require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Compartidos/consultas.php';

function comprobarHistorial(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}

class ConexionHistorialSimulada extends PDO
{
    public bool $transaccion = false;
    public bool $guardada = false;
    public array $actualizacion = [];
    public function __construct(public array $reserva) {}
    public function beginTransaction(): bool { return $this->transaccion = true; }
    public function inTransaction(): bool { return $this->transaccion; }
    public function commit(): bool { $this->transaccion = false; return $this->guardada = true; }
    public function rollBack(): bool { $this->transaccion = false; return true; }
    public function getAttribute(int $attribute): mixed { return 'mysql'; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new SentenciaHistorialSimulada($this, $query);
    }
}

class SentenciaHistorialSimulada extends PDOStatement
{
    public function __construct(private ConexionHistorialSimulada $conexion, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        if (str_starts_with($this->sql, 'UPDATE vw_gestalo_estancias')) {
            comprobarHistorial(!str_contains($this->sql, 'estado') && !str_contains($this->sql, 'Cancelacion'),
                'Modificar fechas no debe cambiar el estado ni el cargo de cancelación.');
            $this->conexion->actualizacion = $params ?? [];
        }
        return true;
    }
    public function fetchColumn(int $column = 0): mixed { return 1; }
    public function closeCursor(): bool { return true; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        comprobarHistorial(str_contains($this->sql, 'SELECT e.idEstancia'), 'Consulta inesperada.');
        return $this->conexion->reserva;
    }
}

foreach (['anulada', 'cancelada'] as $estado) {
    $reserva = [
        'idEstancia' => 10, 'idEmpresa' => 7, 'idAlojamiento' => 5, 'estado' => $estado,
        'previstoCheckIn' => '2025-01-01 15:00:00', 'previstoCheckOut' => '2025-01-03 15:00:00',
        'checkIn' => null, 'checkOut' => null, 'precioNoche' => null, 'totalReserva' => null,
    ];
    $conexion = new ConexionHistorialSimulada($reserva);
    $datos = [
        'previstoCheckIn' => $reserva['previstoCheckIn'], 'previstoCheckOut' => $reserva['previstoCheckOut'],
        'checkIn' => '2025-01-01 15:00:00', 'checkOut' => '2025-01-02 15:00:00',
    ];
    gestaloModificarReserva($conexion, 7, 10, $datos);
    comprobarHistorial($conexion->guardada && $conexion->actualizacion === [
        $datos['previstoCheckIn'], $datos['previstoCheckOut'], $datos['checkIn'], $datos['checkOut'],
        null, null, 7, 10,
    ], 'Debe guardar las fechas de la reserva seleccionada sin cambiar otros datos.');
}

$cancelada = [
    'estado' => 'cancelada', 'monedaReserva' => 'PEN', 'totalReserva' => '100.00',
    'modalidadCancelacion' => 'porcentaje', 'valorCancelacion' => '20.00',
    'montoCancelacion' => '20.00', 'estadoCobroCancelacion' => 'cobrado',
];
gestaloValidarCargoCancelacionConTotal($cancelada, '100.01');
foreach ([
    [$cancelada, '200.00'],
    [array_replace($cancelada, ['modalidadCancelacion' => 'total', 'valorCancelacion' => null, 'montoCancelacion' => '100.00']), '200.00'],
    [array_replace($cancelada, ['modalidadCancelacion' => 'monto', 'valorCancelacion' => '80.00', 'montoCancelacion' => '80.00']), '50.00'],
] as [$reserva, $total]) {
    try {
        gestaloValidarCargoCancelacionConTotal($reserva, $total);
        throw new RuntimeException('No se detectó un total incompatible con el cargo registrado.');
    } catch (DomainException $e) {
        comprobarHistorial(str_contains($e->getMessage(), 'conservar el cargo'),
            'El conflicto con el cargo debe explicarse al usuario.');
    }
}
gestaloValidarCargoCancelacionConTotal(
    array_replace($cancelada, ['modalidadCancelacion' => 'monto', 'valorCancelacion' => '80.00', 'montoCancelacion' => '80.00']),
    '200.00'
);

function gestaloMostrarInteracciones(?array $confirmacion, string $mensaje, bool $filtrosCombo = true): void {}
function gestaloNotificarCambioMenu(int $empresa, bool $cambio): void {}

function renderizarListadoHistorial(bool $historial, int $pagina, string $estado = 'anulada', ?string $salidaPrevista = '2025-01-03 15:00:00'): DOMXPath
{
    $fuente = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Configuracion/Reservas/Listar/listar.php');
    if ($fuente === false || !preg_match('/<!DOCTYPE html>[\s\S]*$/', $fuente, $plantilla)) {
        throw new RuntimeException('No se pudo leer el listado de reservas.');
    }
    $h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $empresa = ['nombre_empresa' => 'Empresa de prueba'];
    $idEmpresa = 7;
    $csrf = 'token-prueba';
    $mensaje = $error = '';
    $vista = $historial ? 'anteriores' : 'todas';
    $filtros = ['vista' => $vista, 'buscar' => 'Ana', 'estado' => '', 'desde' => '', 'hasta' => '', 'pagina' => $pagina];
    $parametros = ['empresa' => $idEmpresa, 'embed' => '1'] + ($historial ? ['historial' => '1'] : []) + $filtros;
    $reservas = [[
        'idEstancia' => 12, 'nombres' => 'Ana', 'apellidos' => 'Pérez', 'nombreAlojamiento' => 'Casa',
        'estado' => $estado, 'checkIn' => null, 'checkOut' => null,
        'previstoCheckIn' => '2025-01-01 15:00:00', 'previstoCheckOut' => $salidaPrevista,
        'zonaHoraria' => 'UTC',
    ]];
    $paginaSolicitada = $pagina;
    $paginas = 3;
    $total = 51;
    $sinSalida = 0;
    $filtrosAplicados = true;
    $ahora = new DateTimeImmutable('2026-01-01', new DateTimeZone('UTC'));
    $_GET = ['embed' => '1'];
    ob_start();
    eval('?>' . $plantilla[0]);
    $html = ob_get_clean();
    $documento = new DOMDocument();
    $anterior = libxml_use_internal_errors(true);
    $cargado = $documento->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($anterior);
    comprobarHistorial($cargado, 'No se pudo analizar el listado de reservas.');
    return new DOMXPath($documento);
}

foreach ([true, false] as $historial) {
    foreach ([1, 2, 3] as $pagina) {
        $vista = renderizarListadoHistorial($historial, $pagina);
        comprobarHistorial($vista->query('//tbody/tr/td[1][normalize-space(.)="Ana Pérez" and not(.//a)]')->length === 1,
            'El nombre del huésped debe mostrarse como texto.');
        foreach (['prev' => $pagina - 1, 'next' => $pagina + 1] as $rel => $destino) {
            $enlaces = $vista->query('//nav[@aria-label="Paginación de reservas"]/a[@rel="' . $rel . '"]');
            $disponible = $destino >= 1 && $destino <= 3;
            comprobarHistorial($enlaces->length === ($disponible ? 1 : 0), 'La paginación no respeta sus límites.');
            if (!$disponible) continue;
            $enlace = $enlaces->item(0);
            parse_str((string) parse_url($enlace->getAttribute('href'), PHP_URL_QUERY), $parametros);
            comprobarHistorial(str_contains(' ' . $enlace->getAttribute('class') . ' ', ' accion-acceso ')
                && $parametros['empresa'] === '7' && $parametros['embed'] === '1'
                && $parametros['buscar'] === 'Ana' && $parametros['pagina'] === (string) $destino
                && $parametros['vista'] === ($historial ? 'anteriores' : 'todas')
                && isset($parametros['historial']) === $historial,
                'La paginación debe tener estilo y conservar el contexto y los filtros.');
        }
        $revertir = $vista->query('//a[normalize-space(.)="Revertir anulación"]');
        comprobarHistorial($revertir->length === 1
            && str_contains(' ' . $revertir->item(0)->getAttribute('class') . ' ', ' accion-acceso '),
            'Revertir anulación debe tener estilo de acción.');
        $modificar = $vista->query('//a[normalize-space(.)="Modificar"]');
        comprobarHistorial($modificar->length === ($historial ? 1 : 0), 'Modificar debe mostrarse en el historial.');
        if ($historial) {
            comprobarHistorial(str_contains(' ' . $modificar->item(0)->getAttribute('class') . ' ', ' accion-acceso ')
                && str_contains($modificar->item(0)->getAttribute('aria-label'), 'Ana Pérez'),
                'Modificar debe tener estilo e identificar la reserva.');
        }
        comprobarHistorial($vista->query('//dialog[@id="dialogo-anular-reserva"]')->length === ($historial ? 1 : 0)
            && $vista->query('//iframe[@name="marco-anular-reserva"]')->length === ($historial ? 1 : 0),
            'La confirmación de Anular debe abrirse sobre Historial, no en Mis reservas.');
        $acciones = [[$revertir->item(0), '../Revertir/revertir.php']];
        if ($historial) $acciones[] = [$modificar->item(0), '../Modificar/modificar.php'];
        foreach ($acciones as [$enlace, $ruta]) {
            $url = $enlace->getAttribute('href');
            parse_str((string) parse_url($url, PHP_URL_QUERY), $parametros);
            comprobarHistorial(parse_url($url, PHP_URL_PATH) === $ruta
                && $parametros['empresa'] === '7' && $parametros['embed'] === '1'
                && $parametros['idEstancia'] === '12' && $parametros['buscar'] === 'Ana'
                && $parametros['pagina'] === (string) $pagina
                && isset($parametros['historial']) === $historial,
                'Las acciones deben conservar su destino y el contexto del listado.');
        }
    }
}

foreach (['en curso', 'finalizada', 'anulada', 'cancelada', 'reservada'] as $estado) {
    foreach ([true, false] as $historial) {
        $vista = renderizarListadoHistorial($historial, 2, $estado);
        $detalles = $vista->query('//td[contains(@class, "acciones")]/details');
        if ($historial) {
            comprobarHistorial($detalles->length === 0, 'El historial no debe mostrar Información de acciones.');
        }
        $anular = $vista->query('//form[button[normalize-space(.)="Anular"]]');
        $anulable = in_array($estado, ['en curso', 'finalizada'], true);
        comprobarHistorial($anular->length === ($anulable ? 1 : 0), 'Anular debe estar disponible solo para reservas anulables.');
        if ($anulable) {
            $formulario = $anular->item(0);
            $dentroDeDetalles = $vista->query('ancestor::details', $formulario)->length > 0;
            parse_str((string) parse_url($formulario->getAttribute('action'), PHP_URL_QUERY), $parametros);
            comprobarHistorial($dentroDeDetalles === !$historial
                && $formulario->getAttribute('method') === 'post'
                && $formulario->hasAttribute('data-anular-reserva') === $historial
                && parse_url($formulario->getAttribute('action'), PHP_URL_PATH) === '../Anular/anular.php'
                && $parametros['empresa'] === '7' && $parametros['embed'] === '1'
                && $parametros['buscar'] === 'Ana' && $parametros['pagina'] === '2'
                && isset($parametros['historial']) === $historial
                && $vista->query('input[@name="csrf" and @value="token-prueba"]', $formulario)->length === 1
                && $vista->query('input[@name="empresa" and @value="7"]', $formulario)->length === 1
                && $vista->query('input[@name="idEstancia" and @value="12"]', $formulario)->length === 1,
                'Anular debe conservar el contexto y los campos de seguridad, visible directamente solo en Historial.');
        }
        if ($estado === 'anulada') {
            $revertir = $vista->query('//a[normalize-space(.)="Revertir anulación"]')->item(0);
            comprobarHistorial($revertir !== null
                && ($vista->query('ancestor::details', $revertir)->length > 0) === !$historial,
                'Revertir anulación debe seguir disponible directamente en Historial.');
        }
    }
}

foreach ([true, false] as $historial) {
    foreach ([
        ['reservada', '2025-12-31 23:59:59', 'reservada (Fuera de fecha)'],
        ['reservada', '2026-01-01 00:00:00', 'reservada'],
        ['reservada', '2026-01-01 00:00:01', 'reservada'],
        ['reservada', null, 'reservada'],
        ['finalizada', '2025-12-31 23:59:59', 'finalizada'],
        ['cancelada', '2025-12-31 23:59:59', 'cancelada'],
    ] as [$estado, $salida, $esperado]) {
        $vista = renderizarListadoHistorial($historial, 1, $estado, $salida);
        $textoEstado = $vista->query('//tbody/tr/td[3]')->item(0)->textContent;
        $estadoEsperado = $historial ? ucfirst($esperado) : $esperado;
        comprobarHistorial(trim($textoEstado) === $estadoEsperado,
            'Historial debe capitalizar el estado sin alterar Mis reservas ni el aviso de salida prevista.');
    }
}

$anularFuente = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Configuracion/Reservas/Anular/anular.php');
$cancelarConfirmacion = $anularFuente === false
    ? false
    : strpos($anularFuente, "if (\$confirmacion['cancelada']) {");
$notificarCancelacionModal = $anularFuente === false
    ? false
    : strpos($anularFuente, "\$notificarModalAnular('cancelada');");
$notificarAnulacionModal = $anularFuente === false
    ? false
    : strpos($anularFuente, "\$notificarModalAnular('completada');");
$redirigirAlListado = $anularFuente === false
    ? false
    : strpos($anularFuente, "header('Location: ../Listar/listar.php?' . http_build_query(\$parametrosRegreso), true, 303);");
$cargarBaseDatos = $anularFuente === false
    ? false
    : strpos($anularFuente, '$pdo = getGestaloPDO();');
comprobarHistorial($cancelarConfirmacion !== false
    && $notificarCancelacionModal !== false
    && $notificarAnulacionModal !== false
    && $redirigirAlListado !== false
    && $cargarBaseDatos !== false
    && $cancelarConfirmacion < $redirigirAlListado
    && $redirigirAlListado < $cargarBaseDatos,
    'El fallback sin JavaScript debe regresar al listado antes de volver a consultar las reservas.');

echo "Historial: edición de fechas en reservas cerradas correcta.\n";
