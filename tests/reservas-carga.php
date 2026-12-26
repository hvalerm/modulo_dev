<?php
declare(strict_types=1);

class LecturaReservasSimulada extends PDOStatement
{
    public function __construct(private array $esperados, private array $filas) {}

    public function execute(?array $params = null): bool
    {
        if ($params !== $this->esperados) throw new LogicException('Filtro o empresa incorrectos.');
        return true;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->filas; }
    public function fetchColumn(int $column = 0): mixed { return $this->filas[0][$column]; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->filas[0] ?? false;
    }
}

class ReservasSimuladas extends PDO
{
    public function __construct(public array $lecturas) {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!$this->lecturas) throw new LogicException('Lectura adicional inesperada.');
        [$fragmento, $parametros, $filas] = array_shift($this->lecturas);
        if (!str_contains($query, $fragmento) || substr_count($query, '?') !== count($parametros)) {
            throw new LogicException('Consulta inesperada, se esperaba: ' . $fragmento);
        }
        return new LecturaReservasSimulada($parametros, $filas);
    }
}

function probarCarga(string $ruta, array $get, array $lecturas, string $esperado, array $post = [], int $codigo = 200): void
{
    $archivo = realpath(__DIR__ . '/../Modulos/GESTALO/' . $ruta . '.php');
    $conexion = new ReservasSimuladas($lecturas);
    $fuente = str_replace(
        ['__DIR__', 'requerirSesion();', "\$empresa = empresaModulo('GESTALO');", 'getGestaloPDO()'],
        [var_export(dirname($archivo), true), '', "\$empresa = ['id_empresa' => 7, 'nombre_empresa' => 'Demo'];", '$conexion'],
        file_get_contents($archivo)
    );
    $_SESSION = ['csrf' => 'prueba'];
    $_GET = $get + ['empresa' => '7', 'embed' => '1'];
    $_POST = $post;
    $_SERVER['REQUEST_METHOD'] = $post ? 'POST' : 'GET';
    http_response_code(200);
    ob_start();
    eval(substr($fuente, 5));
    $html = ob_get_clean();
    if ($conexion->lecturas || http_response_code() !== $codigo || !str_contains($html, $esperado)) {
        throw new RuntimeException("No se obtuvo la vista esperada de $ruta: $esperado.");
    }
    if (!$post && function_exists('gestaloConfirmarProcesamiento')) {
        throw new RuntimeException("Se cargaron confirmaciones completas al consultar $ruta.");
    }
}

$casa = ['idInmueble' => 3, 'nombreInmueble' => 'Casa', 'esAlojamiento' => 0, 'habilitado' => 1, 'eliminado' => 0];
$unica = ['esAlojamiento' => 1] + $casa;
$habitacion = [
    'idAlojamiento' => 9, 'nombreAlojamiento' => 'Unidad', 'disponible' => 1, 'precio' => '10.00',
    'tipoMoneda' => 'PEN', 'zonaHoraria' => 'UTC', 'horaEntrada' => '15:00:00', 'horaSalida' => '11:00:00',
];
$calendario = 'calendario.php?id=9&amp;empresa=7&amp;embed=1';
probarCarga('Nucleo/listar', [], [['FROM vw_gestalo_inmuebles', [7], [$casa]]], 'inmueble.php?id=3&amp;empresa=7&amp;embed=1');
probarCarga('Nucleo/listar', [], [
    ['FROM vw_gestalo_inmuebles', [7], [$unica]],
    ['JOIN vw_gestalo_alojamientos', [7], [$unica + $habitacion]],
], $calendario);
probarCarga('Nucleo/inmueble', ['id' => '3'], [
    ['FROM vw_gestalo_inmuebles', [7, 3], [$casa]],
    ['AND i.idInmueble = ?', [7, 3], [$casa + $habitacion]],
], $calendario);
probarCarga('Nucleo/disponibles', [], [
    ['JOIN vw_gestalo_alojamientos', [7], [$casa + $habitacion]],
    ['e.estado IN', [7], []],
], $calendario);
$reserva = $casa + $habitacion + [
    'idEstancia' => 5, 'nombres' => 'Ana', 'apellidos' => 'Prueba', 'alojamientoEliminado' => 0,
    'inmuebleEliminado' => 0, 'previstoCheckIn' => '2020-01-01 15:00:00', 'previstoCheckOut' => '2020-01-02 11:00:00',
    'checkIn' => null, 'checkOut' => null, 'totalReserva' => null, 'estado' => 'reservada',
];
$pendientes = ['e.estado = ?', [7, 'reservada'], [$reserva]];
$curso = ['e.estado = ?', [7, 'en curso'], [['estado' => 'en curso', 'checkIn' => '2020-01-01 15:00:00'] + $reserva]];
probarCarga('Nucleo/reservas', ['estado' => 'pendiente'], [$pendientes], 'Registrar check-in');
probarCarga('Nucleo/reservas', ['estado' => 'confirmada'], [$curso], 'Ana Prueba');
probarCarga('Nucleo/reservas', ['estado' => 'checkout'], [$curso], 'Ana Prueba');
probarCarga('Nucleo/anterioressinconfirmar', [], [$pendientes], 'Ana Prueba');
probarCarga('Configuracion/Reservas/Listar/listar', [], [['SELECT COUNT(*)', [7], [[0]]]], 'No hay reservas en esta vista.');
$historial = new ReservasSimuladas([
    ['SELECT COUNT(*)', [7, '2026-01-01 00:00:00'], [[0]]],
    ['e.checkOut IS NULL', [7], [[2]]],
]);
$resultado = gestaloListarReservasPaginadas($historial, 7, ['vista' => 'anteriores'], 25, new DateTimeImmutable('2026-01-01 UTC'));
if ($historial->lecturas || $resultado['sinSalida'] !== 2 || $resultado['reservas'] !== []) {
    throw new RuntimeException('Una página vacía debe conservar el conteo de estancias sin salida.');
}
$datosCalendario = [
    ['FROM vw_gestalo_alojamientos', [7, 9], [$habitacion + $casa]],
    ['FROM vw_gestalo_estancias', [7, 9], []],
    ['FROM vw_gestalo_huespedes', [7], [[
        'idHuesped' => 1, 'nombres' => '<Ana>', 'apellidos' => 'Prueba', 'tipoDocumento' => 'DNI',
        'numeroDocumento' => '123', 'vetado' => 1,
    ]]],
];
probarCarga('Nucleo/calendario', ['id' => '9'], $datosCalendario, '&lt;Ana&gt; Prueba — DNI 123 — VETADO');
$datosCalendario[] = ['FROM vw_gestalo_empresas', [7], [[7]]];
$datosCalendario[] = ['FROM vw_gestalo_alojamientos', [7, 9], []];
probarCarga('Nucleo/calendario', ['id' => '9'], $datosCalendario, 'El alojamiento no existe o no está habilitado.',
    ['csrf' => 'prueba', 'idAlojamiento' => '9', 'controlCompleto' => '1'], 409);
echo "Carga y navegación de reservas con lecturas simuladas: correctas. Sin BD.\n";
