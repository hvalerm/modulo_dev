<?php
declare(strict_types=1);

require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Compartidos/consultas.php';

$fuente = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Nucleo/reservas.php');
if ($fuente === false
    || !preg_match('/^\$titulo = .*;\r?$/m', $fuente, $tituloCodigo)
    || !preg_match('/\$renderReserva = static function[\s\S]*?\n};/', $fuente, $render)
    || !preg_match('/<!DOCTYPE html>[\s\S]*$/', $fuente, $plantilla)) {
    throw new RuntimeException('No se pudo leer la presentación de reservas.');
}

function gestaloMostrarInteracciones(?array $confirmacion, string $mensaje): void {}
function gestaloNotificarCambioMenu(int $empresa, bool $cambio): void {}

function comprobarTarjeta(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}

function renderizarVista(string $estado, array $render, array $plantilla, string $tituloCodigo, string $periodo = 'hoy'): DOMXPath
{
    $h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $idEmpresa = 7;
    $csrf = 'token-prueba';
    $nombreEmpresa = 'Empresa de prueba';
    eval($tituloCodigo);
    $confirmacion = ['pendiente' => null];
    $error = '';
    $mensaje = '';
    $periodos = gestaloPeriodosReserva($estado === 'pendiente');
    $entrada = new DateTimeImmutable('today', new DateTimeZone('UTC'));
    if ($periodo === 'manana') $entrada = $entrada->modify('+1 day');
    if ($periodo === 'ayer') $entrada = $entrada->modify('-1 day');
    if ($periodo === 'anteriores') $entrada = $entrada->modify('-2 days');
    $reserva = [
        'nombreAlojamiento' => 'Casa Azul', 'nombres' => 'Ana', 'apellidos' => 'Pérez',
        'idEstancia' => 12, 'fechaLocal' => $entrada->format('Y-m-d H:i'), 'zonaHoraria' => 'UTC',
        'estado' => $estado === 'pendiente' ? 'reservada' : 'en curso',
        'previstoCheckIn' => $entrada->format('Y-m-d H:i:s'),
        'previstoCheckOut' => $entrada->modify('+2 days')->format('Y-m-d H:i:s'),
    ];
    $grupos = [
        ['inmueble' => ['esAlojamiento' => 1, 'nombreInmueble' => 'Casa Azul'], 'periodos' => [$periodo => [$reserva]]],
        ['inmueble' => ['esAlojamiento' => 0, 'nombreInmueble' => 'Edificio'], 'periodos' => [$periodo => [$reserva]]],
    ];
    $_GET = ['embed' => '1'];
    eval($render[0]);
    ob_start();
    eval('?>' . $plantilla[0]);
    $html = ob_get_clean();

    $documento = new DOMDocument();
    $anterior = libxml_use_internal_errors(true);
    $cargado = $documento->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($anterior);
    comprobarTarjeta($cargado, 'No se pudo analizar la vista.');
    return new DOMXPath($documento);
}

foreach (['pendiente', 'confirmada'] as $estado) {
    $vista = renderizarVista($estado, $render, $plantilla, $tituloCodigo[0]);
    $tituloEsperado = $estado === 'pendiente' ? 'Check-in' : 'En curso';
    comprobarTarjeta($vista->query('//h1[normalize-space(.)="' . $tituloEsperado . '"]')->length === 1,
        'La vista debe mostrar el título correspondiente.');
    comprobarTarjeta($vista->query('//p[contains(., "El estado de la reserva no indica si hay cobros")]')->length === 1,
        'La vista debe aclarar que el estado no determina si se ha cobrado.');
    $tarjeta = '//div[@class="tarjetas"]/div[@class="tarjeta"]';
    comprobarTarjeta($vista->query($tarjeta)->length === 1, 'Debe aparecer una tarjeta visible por reserva.');
    comprobarTarjeta($vista->query('//details[@class="tarjeta"]')->length === 0, 'La tarjeta no debe estar desplegable.');
    comprobarTarjeta($vista->query($tarjeta . '/p[normalize-space(.)="Hoy"]')->length === 1, 'Falta el período de la tarjeta.');
    comprobarTarjeta($vista->query('//section[@class="grupo-tabla"]//details')->length === 1, 'El inmueble con alojamientos debe conservar sus períodos desplegables.');
    if ($estado === 'pendiente') {
        $enlaces = $vista->query($tarjeta . '//a[normalize-space(.)="Registrar check-in"]');
        comprobarTarjeta($enlaces->length === 1, 'Falta el acceso a revisar las fechas y cobros.');
        parse_str((string) parse_url($enlaces->item(0)->getAttribute('href'), PHP_URL_QUERY), $parametros);
        comprobarTarjeta($parametros === ['empresa' => '7', 'idEstancia' => '12', 'embed' => '1'],
            'El enlace para confirmar no conserva el contexto.');
    } else {
        comprobarTarjeta($vista->query($tarjeta . '//input[@name="csrf" and @value="token-prueba"]')->length === 1, 'Falta la protección del formulario.');
        comprobarTarjeta($vista->query($tarjeta . '//strong[normalize-space(.)="Casa Azul - Ana Pérez"]')->length === 1, 'Falta identificar la reserva confirmada.');
        comprobarTarjeta($vista->query($tarjeta . '//button[normalize-space(.)="Anular reserva"]')->length === 1, 'Falta la acción de anular.');
        $enlaces = $vista->query($tarjeta . '//a[normalize-space(.)="Ver datos y modificar"]');
        comprobarTarjeta($enlaces->length === 1, 'Falta el acceso a la reserva.');
        parse_str((string) parse_url($enlaces->item(0)->getAttribute('href'), PHP_URL_QUERY), $parametros);
        comprobarTarjeta($parametros === ['empresa' => '7', 'idEstancia' => '12', 'embed' => '1'], 'El enlace no conserva el contexto.');
    }
}

foreach ([
    'pendiente' => ['Registrar check-in', '../Configuracion/Reservas/Confirmar/confirmar.php', false],
    'checkout' => ['Registrar check-out', 'checkout.php', false],
    'confirmada' => ['Ver datos y modificar', '../Configuracion/Reservas/Modificar/modificar.php', true],
] as $estado => [$etiqueta, $ruta, $secundaria]) {
    $vista = renderizarVista($estado, $render, $plantilla, $tituloCodigo[0]);
    $enlaces = $vista->query('//div[@class="reserva"]/descendant::a[normalize-space(.)="' . $etiqueta . '"]');
    comprobarTarjeta($enlaces->length === 2, "Falta $etiqueta en la tarjeta o en la tabla.");
    foreach ($enlaces as $enlace) {
        $clases = ' ' . $enlace->getAttribute('class') . ' ';
        comprobarTarjeta(str_contains($clases, ' accion-reserva '), "$etiqueta debe tener estilo de acción.");
        comprobarTarjeta(str_contains($clases, ' accion-reserva-secundaria ') === $secundaria,
            "$etiqueta debe conservar su jerarquía visual.");
        $url = $enlace->getAttribute('href');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $parametros);
        comprobarTarjeta(parse_url($url, PHP_URL_PATH) === $ruta
            && $parametros === ['empresa' => '7', 'idEstancia' => '12', 'embed' => '1'],
            "$etiqueta debe conservar su destino y contexto.");
    }
}
comprobarTarjeta(str_contains($fuente, '.reserva .accion-reserva:focus-visible')
    && str_contains($fuente, '.reserva .accion-reserva:hover'),
    'Los accesos deben tener estados visibles para teclado y puntero.');

foreach (['pendiente' => ['manana', 'Mañana'], 'confirmada' => ['ayer', 'Ayer']] as $estado => [$periodo, $etiqueta]) {
    $vista = renderizarVista($estado, $render, $plantilla, $tituloCodigo[0], $periodo);
    comprobarTarjeta($vista->query('//div[@class="tarjeta"]/p[normalize-space(.)="' . $etiqueta . '"]')->length === 1,
        "Falta $etiqueta en la tarjeta.");
    comprobarTarjeta($vista->query('//section[@class="grupo-tabla"]//summary[normalize-space(.)="' . $etiqueta . ' (1)"]')->length === 1,
        "Falta $etiqueta en la tabla.");
}

foreach (['anteriores', 'manana'] as $periodo) {
    $vista = renderizarVista('pendiente', $render, $plantilla, $tituloCodigo[0], $periodo);
    comprobarTarjeta($vista->query('//div[@class="reserva"]/p/a[normalize-space(.)="Registrar check-in"]')->length === 2,
        "Falta revisar la confirmación de $periodo en la tarjeta o en la tabla.");
}

echo "Tarjetas de reservas: presentacion y acciones correctas.\n";
