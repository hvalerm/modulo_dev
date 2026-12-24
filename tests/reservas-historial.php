<?php
declare(strict_types=1);

require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/consultas.php';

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

function gestaloMostrarInteracciones(?array $confirmacion, string $mensaje): void {}
function gestaloNotificarCambioMenu(int $empresa, bool $cambio): void {}

function renderizarListadoHistorial(bool $historial, int $pagina): DOMXPath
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
        'estado' => 'anulada', 'checkIn' => null, 'checkOut' => null,
        'previstoCheckIn' => '2025-01-01 15:00:00', 'previstoCheckOut' => '2025-01-03 15:00:00',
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
        $modificar = $vista->query('//a[normalize-space(.)="Modificar fechas"]');
        comprobarHistorial($modificar->length === ($historial ? 1 : 0), 'Modificar fechas debe mostrarse en el historial.');
        if ($historial) {
            comprobarHistorial(str_contains(' ' . $modificar->item(0)->getAttribute('class') . ' ', ' accion-acceso ')
                && str_contains($modificar->item(0)->getAttribute('aria-label'), 'Ana Pérez'),
                'Modificar fechas debe tener estilo e identificar la reserva.');
        }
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

echo "Historial: edición de fechas en reservas cerradas correcta.\n";
