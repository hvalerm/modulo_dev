<?php
declare(strict_types=1);

require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Compartidos/consultas.php';

function comprobarPeriodo(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}

$ahora = new DateTimeImmutable('2024-01-31 12:00:00 UTC');
$casos = [
    ['reservada', '2024-01-30 12:00:00', 'UTC', 'anteriores'],
    ['reservada', '2024-01-31 12:00:00', 'UTC', 'hoy'],
    ['reservada', '2024-02-01 12:00:00', 'UTC', 'manana'],
    ['reservada', '2024-02-02 12:00:00', 'UTC', 'semana'],
    ['reservada', '2024-02-07 12:00:00', 'UTC', 'semana'],
    ['reservada', '2024-02-08 12:00:00', 'UTC', 'mes'],
    ['en curso', '2024-02-01 12:00:00', 'UTC', 'futuras'],
    ['en curso', '2024-01-31 12:00:00', 'UTC', 'hoy'],
    ['en curso', '2024-01-30 12:00:00', 'UTC', 'ayer'],
    ['en curso', '2024-01-29 12:00:00', 'UTC', 'semana'],
    ['en curso', '2024-01-24 12:00:00', 'UTC', 'semana'],
    ['en curso', '2024-01-23 12:00:00', 'UTC', 'mes'],
    ['reservada', '2024-02-01 02:00:00', 'America/Lima', 'hoy'],
    ['reservada', '2024-02-01 05:00:00', 'America/Lima', 'manana'],
    ['en curso', '2024-01-31 04:59:00', 'America/Lima', 'ayer'],
    ['en curso', '2024-01-31 05:00:00', 'America/Lima', 'hoy'],
    ['reservada', '2024-02-01 10:00:00', 'Pacific/Kiritimati', 'manana'],
    ['en curso', '2024-01-31 09:59:00', 'Pacific/Kiritimati', 'ayer'],
];

foreach ($casos as [$estado, $fecha, $zona, $esperado]) {
    $reserva = [
        'idAlojamiento' => 1,
        'idInmueble' => 1,
        'estado' => $estado,
        'previstoCheckIn' => $fecha,
        'checkIn' => $fecha,
        'zonaHoraria' => $zona,
    ];
    [$periodo] = gestaloPeriodoReserva($reserva, $ahora);
    comprobarPeriodo($periodo === $esperado, "$estado $fecha $zona: se esperaba $esperado, se obtuvo $periodo.");
}

$cambiosCalendario = [
    ['reservada', '2025-01-01 12:00:00', '2024-12-31 12:00:00 UTC', 'UTC', 'manana'],
    ['en curso', '2024-12-31 12:00:00', '2025-01-01 12:00:00 UTC', 'UTC', 'ayer'],
    ['reservada', '2024-03-10 16:00:00', '2024-03-09 17:00:00 UTC', 'America/New_York', 'manana'],
    ['en curso', '2024-03-09 17:00:00', '2024-03-10 16:00:00 UTC', 'America/New_York', 'ayer'],
];
foreach ($cambiosCalendario as [$estado, $fecha, $instante, $zona, $esperado]) {
    [$periodo] = gestaloPeriodoReserva([
        'idAlojamiento' => 1, 'idInmueble' => 1,
        'estado' => $estado, 'previstoCheckIn' => $fecha, 'checkIn' => $fecha, 'zonaHoraria' => $zona,
    ], new DateTimeImmutable($instante));
    comprobarPeriodo($periodo === $esperado, "Cambio de calendario: se esperaba $esperado, se obtuvo $periodo.");
}

$filasMenu = [];
foreach ([
    ['reservada', '2024-01-31 12:00:00'],
    ['reservada', '2024-02-01 12:00:00'],
    ['reservada', '2024-02-02 12:00:00'],
    ['en curso', '2024-01-31 12:00:00'],
    ['en curso', '2024-01-30 12:00:00'],
    ['en curso', '2024-01-29 12:00:00'],
] as $indice => [$estado, $fecha]) {
    $filasMenu[] = [
        'idEstancia' => $indice + 1, 'idAlojamiento' => $indice + 1, 'idInmueble' => 1,
        'idEmpresa' => 1, 'estado' => $estado, 'previstoCheckIn' => $fecha, 'checkIn' => $fecha,
        'zonaHoraria' => 'UTC', 'nombreAlojamiento' => 'Habitación', 'nombreInmueble' => 'Casa',
        'nombres' => 'Ana', 'apellidos' => 'Prueba',
    ];
}
$menu = gestaloMenuReservas($filasMenu, 1, $ahora);
comprobarPeriodo($menu[1][0] === 'En curso', 'El grupo de reservas en curso debe usar su nombre visible.');
foreach ([
    0 => [['hoy', 'Hoy'], ['manana', 'Mañana'], ['semana', 'En 7 días']],
    1 => [['hoy', 'Hoy'], ['ayer', 'Ayer'], ['semana', 'Hace 7 días']],
] as $indice => $esperados) {
    $periodos = $menu[$indice][1];
    comprobarPeriodo(count($periodos) === count($esperados), 'El menú debe mostrar cada período una sola vez.');
    foreach ($esperados as $orden => [$clave, $etiqueta]) {
        comprobarPeriodo($periodos[$orden][3] === $clave && $periodos[$orden][0] === $etiqueta,
            "El menú no muestra $etiqueta en el orden esperado.");
        comprobarPeriodo(count($periodos[$orden][1]) === 1, "El menú debe agrupar una reserva en $etiqueta.");
    }
}

$ingresos = [
    ['idAlojamiento' => 1, 'estado' => 'reservada', 'previstoCheckIn' => '2024-02-01 02:00:00', 'zonaHoraria' => 'America/Lima'],
    ['idAlojamiento' => 2, 'estado' => 'en curso', 'checkIn' => '2024-01-31 18:00:00', 'zonaHoraria' => 'UTC'],
    ['idAlojamiento' => 3, 'estado' => 'finalizada', 'checkIn' => '2024-01-31 11:00:00', 'zonaHoraria' => 'UTC'],
    ['idAlojamiento' => 4, 'estado' => 'reservada', 'previstoCheckIn' => '2024-02-08 10:00:00', 'zonaHoraria' => 'UTC'],
    ['idAlojamiento' => 4, 'estado' => 'en curso', 'checkIn' => '2024-02-03 10:00:00', 'zonaHoraria' => 'UTC'],
    ['idAlojamiento' => 4, 'estado' => 'finalizada', 'checkIn' => '2024-02-01 02:00:00', 'zonaHoraria' => 'UTC'],
    ['idAlojamiento' => 4, 'estado' => 'reservada', 'inmuebleEliminado' => 1],
    ['idAlojamiento' => 4, 'estado' => 'reservada', 'alojamientoEliminado' => 1],
];
$unidades = array_map(static fn(int $id): array => [
    'idAlojamiento' => $id, 'idInmueble' => 7, 'disponible' => 1, 'esAlojamiento' => 0,
    'zonaHoraria' => $id === 1 ? 'America/Lima' : 'UTC',
], [1, 2, 3, 4]);
$libres = gestaloDisponibilidadPorAlojamiento($unidades, $ingresos, $ahora);
comprobarPeriodo(array_column($libres[7], 'idAlojamiento') === [4]
    && $libres[7][0]['proximoIngreso'] === '2024-02-03' && $libres[7][0]['diasHastaIngreso'] === 3,
    'Debe respetar el día local y conservar el ingreso futuro activo más próximo, independientemente del orden.');
foreach ([['zonaHoraria' => 'Zona/Desconocida'], ['previstoCheckIn' => '2024-02-30 00:00:00']] as $invalida) {
    try {
        gestaloDisponibilidadPorAlojamiento($unidades, [$invalida + $ingresos[0]], $ahora);
        throw new RuntimeException('No se rechazó un ingreso con fecha o zona inválida.');
    } catch (DomainException $e) {
        comprobarPeriodo(str_contains($e->getMessage(), 'fecha o zona horaria'), 'Error de fecha inesperado.');
    }
}
echo "Períodos de reservas: clasificación, disponibilidad y menú correctos.\n";
