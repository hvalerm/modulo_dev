<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Compartidos/consultas.php';
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Personal/Acceso/personal_acceso.php';

class ConsultaVistaPersonalSimulada extends PDOStatement
{
    public array $parametros = [];
    public function __construct(private array $filas) {}
    public function execute(?array $params = null): bool { $this->parametros = $params ?? []; return true; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->filas; }
}

class PdoVistaPersonalSimulado extends PDO
{
    public string $sql = '';
    public ConsultaVistaPersonalSimulada $consulta;
    public function __construct(array $filas) { $this->consulta = new ConsultaVistaPersonalSimulada($filas); }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->sql = $query;
        return $this->consulta;
    }
}

function comprobarVistaPersonal(bool $valor, string $mensaje): void
{
    if (!$valor) throw new RuntimeException($mensaje);
}

$filas = [
    ['idPersonal' => 1, 'nombres' => 'Ana', 'apellidos' => 'Prueba', 'eliminado' => 0, 'habilitado' => 1, 'correo' => 'ana+turno@example.test'],
    ['idPersonal' => 2, 'nombres' => 'Luis', 'apellidos' => 'Prueba', 'eliminado' => 0, 'habilitado' => 1, 'correo' => ''],
    ['idPersonal' => 3, 'nombres' => 'Eva', 'apellidos' => 'Prueba', 'eliminado' => 1, 'habilitado' => 0, 'correo' => 'eva@example.test'],
];
$pdo = new PdoVistaPersonalSimulado(array_slice($filas, 0, 2));
gestaloListarPersonal($pdo, 123);
comprobarVistaPersonal(!str_contains($pdo->sql, ', correo'), 'Las demás listas no deben solicitar el correo.');
$personal = gestaloListarPersonal($pdo, 123, '', '', false, '', true);
comprobarVistaPersonal(str_contains($pdo->sql, ', correo') && str_contains($pdo->sql, 'FROM vw_gestalo_personal')
    && str_contains($pdo->sql, 'AND eliminado = 0')
    && $pdo->consulta->parametros === [123], 'El listado debe obtener el correo desde la vista de la empresa.');

$archivo = __DIR__ . '/../Modulos/GESTALO/Configuracion/MiPersonal/Listar/listar.php';
$fuente = file_get_contents($archivo);
$inicio = strpos($fuente, '<?php foreach ($personal as $persona):', strpos($fuente, '</table>'));
$fin = strpos($fuente, '<noscript>', $inicio);
comprobarVistaPersonal($inicio !== false && $fin !== false, 'No se encontró la plantilla de los diálogos.');
$idEmpresa = 123;
$claveAnterior = getenv('GESTALO_ENC_KEY');
putenv('GESTALO_ENC_KEY=' . str_repeat('x', 32));
$inicioPreparacion = strpos($fuente, '$enlacesVistaPersonal = [];');
$finPreparacion = strpos($fuente, '$totales = [', $inicioPreparacion);
comprobarVistaPersonal($inicioPreparacion !== false && $finPreparacion !== false, 'No se encontró la preparación de enlaces.');
eval(substr($fuente, $inicioPreparacion, $finPreparacion - $inicioPreparacion));
$parametros = ['empresa' => 123];
$filtros = ['buscar' => '', 'documento' => '', 'estado' => ''];
$csrf = 'csrf-prueba';
$h = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
ob_start();
eval('?>' . substr($fuente, $inicio, $fin - $inicio));
$html = ob_get_clean();
$documento = new DOMDocument();
$documento->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
$vista = new DOMXPath($documento);
$boton = $vista->query('//dialog[@id="personal-1"]//button[@data-copiar-vista-personal]')->item(0);
parse_str(parse_url($boton->getAttribute('data-copiar-vista-personal'), PHP_URL_QUERY), $parametrosEnlace);
comprobarVistaPersonal(!$boton->hasAttribute('disabled') && array_keys($parametrosEnlace) === ['vista']
    && !str_contains($boton->getAttribute('data-copiar-vista-personal'), 'ana%2Bturno%40example.test')
    && gestaloLeerTokenVistaPersonal($parametrosEnlace['vista']) === [
        'empresa' => 123, 'correo' => 'ana+turno@example.test',
    ], 'El enlace debe proteger y recuperar la empresa y el correo exacto de la persona.');
comprobarVistaPersonal($vista->query('//dialog[@id="personal-1"]//label[@data-enlace-manual and @hidden]/input[@readonly]')->length === 1,
    'Debe existir una alternativa de copia manual.');
comprobarVistaPersonal($vista->query('//dialog[@id="personal-2"]//button[@data-copiar-vista-personal and @disabled]')->length === 1
    && str_contains($vista->query('//dialog[@id="personal-2"]')->item(0)->textContent, 'Registra un correo válido'),
    'Sin correo válido la acción debe deshabilitarse con una explicación.');
comprobarVistaPersonal($vista->query('//dialog[@id="personal-3"]')->length === 0,
    'No debe mostrarse un diálogo para una persona eliminada.');
if ($claveAnterior === false) {
    putenv('GESTALO_ENC_KEY');
} else {
    putenv('GESTALO_ENC_KEY=' . $claveAnterior);
}
echo "Vista de personal: selección y diálogos correctos. Sin BD.\n";
