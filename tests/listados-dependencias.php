<?php
declare(strict_types=1);

$casos = [
    'inmuebles' => ['MisPropiedades/Inmuebles', ['gestaloListarInmuebles', 'gestaloBuscarInmueble', 'gestaloListarGastosMensuales']],
    'alojamientos' => ['MisPropiedades/Alojamientos', ['gestaloListarEstadosAlojamientos']],
    'personal' => ['MiPersonal', ['gestaloListarPersonal', 'gestaloCrearTokenVistaPersonal']],
    'huespedes' => ['MisHuespedes', ['gestaloListarHuespedes']],
    'almacenes' => ['Inventario/Almacenes', ['gestaloListarAlmacenes']],
    'proveedores' => ['Inventario/Proveedores', ['gestaloListarProveedores']],
];
$caso = $argv[1] ?? '';
if (!isset($casos[$caso])) {
    throw new InvalidArgumentException('Indica un listado válido para ejecutar la prueba.');
}
[$carpeta, $funciones] = $casos[$caso];
$pagina = realpath(__DIR__ . '/../Modulos/GESTALO/Configuracion/' . $carpeta . '/Listar/listar.php');
if ($pagina === false || ($fuente = file_get_contents($pagina)) === false) {
    throw new RuntimeException('No se pudo leer el listado.');
}
$fin = strpos($fuente, 'requerirSesion();');
if ($fin === false || !str_starts_with($fuente, '<?php')) {
    throw new RuntimeException('No se pudieron localizar las dependencias del listado.');
}
$dependencias = str_replace('__DIR__', var_export(dirname($pagina), true), substr($fuente, 5, $fin - 5));
eval($dependencias);
foreach (array_merge($funciones, ['getGestaloPDO', 'empresaModulo', 'gestaloMostrarInteracciones', 'gestaloMostrarFiltroResultadosCargados']) as $funcion) {
    if (!function_exists($funcion)) {
        throw new RuntimeException("Falta la dependencia $funcion en $caso.");
    }
}
if (function_exists('gestaloConfirmarProcesamiento')) {
    throw new RuntimeException("El listado $caso no debe cargar el procesamiento de confirmaciones.");
}
echo "Dependencias de $caso correctas. Sin BD.\n";
