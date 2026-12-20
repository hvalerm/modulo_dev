<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/personal_acceso.php';

class ConsultaEnlacePersonal extends PDOStatement
{
    private array|false $fila = false;
    public function __construct(private DatosEnlacePersonal $pdo, private bool $validacion) {}
    public function execute(?array $params = null): bool
    {
        $persona = $this->pdo->persona;
        $coincide = $params === [(int) $persona['idEmpresa'], (int) $persona['idPersonal']];
        if ($this->validacion) {
            $coincide = $coincide && $persona['habilitado'] === '1' && $persona['eliminado'] === '0'
                && $persona['debeCambiarPwd'] === '1' && !$this->pdo->personalEliminado;
        }
        $this->fila = $coincide ? $persona : false;
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->fila;
    }
}

class DatosEnlacePersonal extends PDO
{
    public array $persona = [
        'idPersonal' => '2', 'idEmpresa' => '1', 'correo' => 'personal@example.test',
        'pwd' => 'hash-simulado-no-es-una-credencial', 'debeCambiarPwd' => '1',
        'habilitado' => '1', 'eliminado' => '0', 'nombres' => 'Ana', 'apellidos' => 'Prueba',
    ];
    public bool $personalEliminado = false;
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $validacion = str_contains($query, 'INNER JOIN vw_gestalo_personal');
        if ($validacion) {
            preg_match('/SELECT\s+([\s\S]+?)\s+FROM/', $query, $seleccion);
            foreach (array_map('trim', explode(',', $seleccion[1])) as $columna) {
                if (in_array($columna, ['idPersonal', 'idEmpresa', 'correo', 'habilitado', 'eliminado'], true)) {
                    throw new PDOException("Column '$columna' in field list is ambiguous");
                }
            }
        }
        return new ConsultaEnlacePersonal($this, $validacion);
    }
}
function comprobarEnlacePersonal(bool $valor, string $mensaje): void
{
    if (!$valor) throw new RuntimeException($mensaje);
}
$pdo = new DatosEnlacePersonal();
$enlace = gestaloCrearEnlaceTemporalPersonal($pdo, 1, 2);
parse_str(parse_url($enlace['ruta'], PHP_URL_QUERY), $parametros);
$expira = (int) $parametros['expira'];
$token = $parametros['token'];
$persona = gestaloValidarEnlaceTemporalPersonal($pdo, 1, 2, $expira, $token);
comprobarEnlacePersonal($persona !== null && $persona['idPersonal'] === '2' && $persona['nombres'] === 'Ana',
    'El enlace creado no valida la identidad del personal.');
comprobarEnlacePersonal(gestaloValidarEnlaceTemporalPersonal($pdo, 2, 2, $expira, $token) === null,
    'El enlace funciona en otra empresa.');
comprobarEnlacePersonal(gestaloValidarEnlaceTemporalPersonal($pdo, 1, 3, $expira, $token) === null,
    'El enlace funciona para otra persona.');
comprobarEnlacePersonal(gestaloValidarEnlaceTemporalPersonal($pdo, 1, 2, time() - 1, $token) === null,
    'El enlace vencido sigue vigente.');
$alterado = ($token[0] === 'a' ? 'b' : 'a') . substr($token, 1);
comprobarEnlacePersonal(gestaloValidarEnlaceTemporalPersonal($pdo, 1, 2, $expira, $alterado) === null,
    'El enlace permite una firma alterada.');
foreach (['habilitado' => '0', 'eliminado' => '1', 'debeCambiarPwd' => '0',
          'pwd' => 'hash-simulado-nuevo'] as $campo => $valor) {
    $anterior = $pdo->persona[$campo];
    $pdo->persona[$campo] = $valor;
    comprobarEnlacePersonal(gestaloValidarEnlaceTemporalPersonal($pdo, 1, 2, $expira, $token) === null,
        'El enlace no invalida cambios de ' . $campo);
    $pdo->persona[$campo] = $anterior;
}
$pdo->personalEliminado = true;
comprobarEnlacePersonal(gestaloValidarEnlaceTemporalPersonal($pdo, 1, 2, $expira, $token) === null,
    'El enlace admite personal eliminado.');
echo "Enlace personal: consulta sin ambiguedad, firma, vigencia, empresa, identidad y estados correctos. Sin BD.\n";
