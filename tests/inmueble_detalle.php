<?php
class ConexionFichaInmuebleSimulada extends PDO { public function __construct() {} }
function requerirSesion(): void {}
function empresaModulo(string $modulo): array { return ['id_empresa' => 1]; }
function getGestaloPDO(): PDO { return new ConexionFichaInmuebleSimulada(); }
function gestaloBuscarInmueble(PDO $pdo, int $empresa, int $inmueble): ?array
{
    return ['habilitado' => 1, 'eliminado' => 1];
}
function gestaloListarAlojamientos(PDO $pdo, int $empresa): array
{
    throw new RuntimeException('No debe cargarse un inmueble eliminado.');
}
$controlador = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Nucleo/inmueble.php');
$controlador = preg_replace('/^require_once .*;\r?$/m', '', $controlador);
$finControlador = strpos($controlador, 'session_write_close();');
if ($finControlador === false) throw new RuntimeException('No se encontró el controlador del inmueble.');
$_GET = ['id' => '1'];
http_response_code(200);
eval(substr($controlador, strlen('<?php'), $finControlador - strlen('<?php')));
if (http_response_code() !== 404 || $error === '') {
    throw new RuntimeException('Un acceso directo no debe mostrar un inmueble eliminado aunque esté habilitado.');
}

$pagina = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Configuracion/MisPropiedades/Inmuebles/Crear/detalle.php');
$inicioEnlaces = strpos($pagina, '$urlNuevoInmueble =');
$finEnlaces = $inicioEnlaces === false ? false : strpos($pagina, '?>', $inicioEnlaces);
$inicioFicha = strpos($pagina, '<main>');
$finFicha = strpos($pagina, '</main>');
if ($inicioEnlaces === false || $finEnlaces === false || $inicioFicha === false || $finFicha === false) {
    throw new RuntimeException('No se encontraron los enlaces o la ficha del inmueble.');
}
$enlaces = substr($pagina, $inicioEnlaces, $finEnlaces - $inicioEnlaces);
$ficha = substr($pagina, $inicioFicha, $finFicha + strlen('</main>') - $inicioFicha);

foreach ([false, true] as $completo) {
    foreach ([false, true] as $integrado) {
        $idEmpresa = 7;
        $idInmueble = 12;
        $_GET = $integrado ? ['embed' => '1'] : [];
        $empresa = ['nombre_empresa' => 'Empresa de prueba'];
        $error = '';
        $h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $inmueble = [
            'idInmueble' => $idInmueble, 'nombreInmueble' => 'Casa de prueba',
            'direccionInmueble' => 'Calle de prueba', 'zonaHoraria' => 'America/Lima',
            'horaEntrada' => '15:00:00', 'horaSalida' => '11:00:00',
            'habilitado' => 1, 'esAlojamiento' => (int) $completo, 'eliminado' => 0,
        ];
        $alojamientoUnico = $completo ? [
            'nombreAlojamiento' => 'Casa de prueba', 'descripcion' => 'Alojamiento completo',
            'disponible' => 1, 'habilitado' => 1,
        ] : null;
        eval($enlaces);
        ob_start();
        eval('?>' . $ficha);
        $html = ob_get_clean();
        $destino = $integrado ? 'crear.php?empresa=7&amp;embed=1' : 'crear.php?empresa=7';
        if (!str_contains($html, 'href="' . $destino . '">Nuevo inmueble</a>')) {
            throw new RuntimeException('Nuevo inmueble no abre el formulario nuevo con la empresa y el modo correctos.');
        }
        if (!str_contains($html, 'Casa de prueba')
            || str_contains($html, 'Crear alojamiento para este inmueble') === $completo
            || str_contains($html, 'Alojamiento del inmueble completo') !== $completo) {
            throw new RuntimeException('La ficha no conserva los datos o las acciones del tipo de inmueble.');
        }
    }
}
foreach (['Inmuebles' => 'inmuebles', 'Alojamientos' => 'alojamientos'] as $carpeta => $etiqueta) {
    $archivo = __DIR__ . '/../Modulos/GESTALO/Configuracion/MisPropiedades/' . $carpeta . '/Eliminar/detalle.php';
    $fuente = file_get_contents($archivo);
    $redireccion = $carpeta === 'Inmuebles' ? "\$ruta = '../Listar/listar.php?'" : "header('Location: ../Listar/listar.php?'";
    if ($fuente === false || !preg_match('/<a class="gestalo-volver".*?<\/a>/', $fuente, $coincidencias)
        || !str_contains($fuente, $redireccion . ' . http_build_query($parametros)')
        || str_contains($fuente, "'eliminar.php?'")) {
        throw new RuntimeException('El detalle de eliminación debe regresar al listado principal de ' . $etiqueta . '.');
    }
    foreach ([false, true] as $integrado) {
        foreach ([false, true] as $origenListado) {
            $parametros = ['empresa' => 7] + ($integrado ? ['embed' => '1'] : [])
                + ($origenListado ? ['origen' => 'listar'] : []);
            ob_start();
            eval('?>' . $coincidencias[0]);
            $html = ob_get_clean();
            $destino = '../Listar/listar.php?' . htmlspecialchars(http_build_query($parametros), ENT_QUOTES, 'UTF-8');
            if (!str_contains($html, 'href="' . $destino . '">Volver a los ' . $etiqueta . '</a>')) {
                throw new RuntimeException('El regreso debe conservar la empresa y el contexto de ' . $etiqueta . '.');
            }
        }
    }
}
$archivoAlojamiento = __DIR__ . '/../Modulos/GESTALO/Configuracion/MisPropiedades/Alojamientos/Eliminar/detalle.php';
$fuente = file_get_contents($archivoAlojamiento);
if ($fuente === false || !preg_match('/<main\b[\s\S]*?<\/main>/', $fuente, $coincidencias)) {
    throw new RuntimeException('No se encontró el detalle de eliminación del alojamiento.');
}
$confirmacion = ['pendiente' => null];
$parametros = ['empresa' => 7, 'embed' => '1', 'origen' => 'listar'];
$empresa = ['nombre_empresa' => 'Empresa de prueba'];
$alojamiento = ['nombreAlojamiento' => 'Habitación', 'disponible' => 1, 'habilitado' => 1, 'idInmueble' => 12];
$idEmpresa = 7;
$idAlojamiento = 14;
$csrf = 'token-prueba';
$error = '';
foreach ([0, 1] as $completo) {
    $inmueble = ['nombreInmueble' => 'Casa', 'direccionInmueble' => 'Calle', 'zonaHoraria' => 'America/Lima',
        'habilitado' => 1, 'esAlojamiento' => $completo];
    ob_start();
    eval('?>' . $coincidencias[0]);
    $html = ob_get_clean();
    if (str_contains($html, '<form method="post" class="eliminar-alojamiento">') !== ($completo === 0)
        || str_contains($html, 'no se elimina por separado') !== ($completo === 1)) {
        throw new RuntimeException('Debe conservarse la protección del inmueble completo y la eliminación individual.');
    }
}
$paginaCrearAlojamiento = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Configuracion/MisPropiedades/Alojamientos/Crear/crear.php');
$inicioAvisos = strpos($paginaCrearAlojamiento, "<?php if (\$nombreInmuebleCreado !== ''): ?>");
$finAvisos = $inicioAvisos === false ? false : strpos($paginaCrearAlojamiento, "<?php if (\$error !== ''): ?>", $inicioAvisos);
if ($inicioAvisos === false || $finAvisos === false
    || !preg_match('/\.exito\s*\{[^}]*\bbackground\s*:[^;}]+;[^}]*\bcolor\s*:[^;}]+;/s', $paginaCrearAlojamiento)) {
    throw new RuntimeException('Los avisos de creación deben conservar su estilo visible de éxito.');
}
$avisos = substr($paginaCrearAlojamiento, $inicioAvisos, $finAvisos - $inicioAvisos);
$nombre = 'Habitación de prueba';
foreach ([false, true] as $inmuebleCreado) {
    foreach ([false, true] as $alojamientoCreado) {
        $nombreInmuebleCreado = $inmuebleCreado ? 'Casa de prueba' : '';
        ob_start();
        eval('?>' . $avisos);
        $html = ob_get_clean();
        if (substr_count($html, 'class="aviso exito"') !== (int) $inmuebleCreado + (int) $alojamientoCreado
            || str_contains($html, 'Inmueble creado:') !== $inmuebleCreado
            || str_contains($html, 'Alojamiento creado:') !== $alojamientoCreado) {
            throw new RuntimeException('Los avisos de creación deben mostrar el estilo de éxito cuando corresponda.');
        }
    }
}
echo "Ficha, avisos de creación y regresos de eliminación correctos. Sin BD.\n";
