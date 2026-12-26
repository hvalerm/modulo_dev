<?php
declare(strict_types=1);

$casos = [
    'inmuebles' => ['MisPropiedades/Inmuebles', [
        'idInmueble' => 1, 'nombreInmueble' => 'Casa & Sol', 'direccionInmueble' => 'Calle',
        'zonaHoraria' => 'America/Lima', 'habilitado' => 1, 'eliminado' => 0,
    ], 'Casa &amp; Sol'],
    'alojamientos' => ['MisPropiedades/Alojamientos', [
        'idAlojamiento' => 1, 'idInmueble' => 1, 'nombreAlojamiento' => 'Cuarto & Sol',
        'nombreInmueble' => 'Casa', 'disponible' => 1, 'habilitado' => 1, 'inmuebleEsAlojamiento' => 0,
    ], 'Cuarto &amp; Sol'],
    'personal' => ['MiPersonal', [
        'idPersonal' => 1, 'nombres' => 'Ana &', 'apellidos' => 'Sol',
        'tipoDocumento' => 'DNI', 'numeroDocumento' => '123', 'habilitado' => 1, 'correo' => '',
    ], 'Ana &amp; Sol'],
    'huespedes' => ['MisHuespedes', [
        'idHuesped' => 1, 'nombres' => 'Ana &', 'apellidos' => 'Sol',
        'tipoDocumento' => 'DNI', 'numeroDocumento' => '123', 'vetado' => 0,
    ], 'Ana &amp; Sol'],
    'almacenes' => ['Inventario/Almacenes', [
        'idAlmacen' => 1, 'idInmueble' => null, 'nombreAlmacen' => 'Almacén & Sol',
        'direccion' => 'Calle', 'habilitado' => 1,
    ], 'Almacén &amp; Sol'],
    'proveedores' => ['Inventario/Proveedores', [
        'idProveedor' => 1, 'nombreProveedor' => 'Proveedor & Sol',
        'identificacionFiscal' => '', 'correo' => '', 'telefono' => '', 'habilitado' => 1,
    ], 'Proveedor &amp; Sol'],
];
$caso = $argv[1] ?? '';
if (!isset($casos[$caso])) {
    throw new InvalidArgumentException('Indica un listado válido para ejecutar la prueba.');
}
[$carpeta, $fila, $esperado] = $casos[$caso];

class ConsultaListadoSimulada extends PDOStatement
{
    public function __construct(private array $fila) {}
    public function execute(?array $params = null): bool
    {
        if (($params[0] ?? null) !== 1) throw new RuntimeException('Falta el aislamiento por empresa.');
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return [$this->fila];
    }
}
class ConexionListadoSimulada extends PDO
{
    public function __construct(private array $fila) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new ConsultaListadoSimulada($this->fila);
    }
}
function conexionListadoSimulada(): PDO
{
    global $fila;
    return new ConexionListadoSimulada($fila);
}

$pagina = realpath(__DIR__ . '/../Modulos/GESTALO/Configuracion/' . $carpeta . '/Listar/listar.php');
if ($pagina === false || ($fuente = file_get_contents($pagina)) === false) {
    throw new RuntimeException('No se pudo leer el listado.');
}
$fuente = str_replace(
    ['__DIR__', 'requerirSesion();', "\$empresa = empresaModulo('GESTALO');", 'getGestaloPDO()'],
    [var_export(dirname($pagina), true), '', "\$empresa = ['id_empresa' => 1, 'nombre_empresa' => 'Empresa'];", 'conexionListadoSimulada()'],
    $fuente
);
$_SESSION = ['csrf' => 'token', 'usuario_id' => 9];
$_GET = ['empresa' => '1'];
$_SERVER['REQUEST_METHOD'] = 'GET';
http_response_code(200);
ob_start();
eval(substr($fuente, 5));
$html = ob_get_clean();
if (http_response_code() !== 200 || !str_contains($html, $esperado)
    || !str_contains($html, 'id="gestalo-procesando"') || str_contains($html, 'dialogoGestalo.showModal()')
    || str_contains($html, 'window.gestaloFiltrarCombo =')) {
    throw new RuntimeException("El listado simulado de $caso no se mostró correctamente.");
}
echo "Listado de $caso correcto con PDO simulado. Sin BD.\n";
