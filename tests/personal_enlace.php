<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Personal/Acceso/personal_acceso.php';

class ConsultaEnlacePersonal extends PDOStatement
{
    private array|false $fila = false;
    public function __construct(
        private DatosEnlacePersonal $pdo,
        private bool $validacion,
        private bool $vigencia = false
    ) {}
    public function execute(?array $params = null): bool
    {
        if ($this->vigencia) {
            $this->fila = ['vigenciaEnlacePersonal' => '48'];
            return true;
        }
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
    public function fetchColumn(int $column = 0): mixed
    {
        return is_array($this->fila)
            ? array_values($this->fila)[$column] ?? false
            : false;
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
    public int $consultas = 0;
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->consultas++;
        if (str_contains($query, 'FROM vw_gestalo_vigencia_enlace_personal')) {
            return new ConsultaEnlacePersonal($this, false, true);
        }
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
$claveAnterior = getenv('GESTALO_ENC_KEY');
$clavePrueba = str_repeat('x', 32);
putenv('GESTALO_ENC_KEY=' . $clavePrueba);
$enlace = gestaloCrearEnlaceTemporalPersonal($pdo, 1, 2);
parse_str(parse_url($enlace['ruta'], PHP_URL_QUERY), $parametros);
$expira = (int) $parametros['expira'];
$token = $parametros['token'];
comprobarEnlacePersonal(isset($parametros['personal']) && !isset($parametros['idPersonal'])
    && !ctype_digit($parametros['empresa']) && !ctype_digit($parametros['personal']),
    'El enlace expone identificadores o conserva idPersonal.');
$validar = static fn(array $p): ?array => gestaloValidarEnlaceTemporalPersonal(
    $pdo, $p['empresa'], $p['personal'], (int) $p['expira'], $p['token']
);
$persona = $validar($parametros);
comprobarEnlacePersonal($persona !== null && $persona['idPersonal'] === '2' && $persona['nombres'] === 'Ana',
    'El enlace creado no valida la identidad del personal.');
comprobarEnlacePersonal($validar(array_replace($parametros, [
    'empresa' => gestaloCifrarIdEnlacePersonal(2, $clavePrueba, 'gestalo:empresa:' . $expira),
])) === null,
    'El enlace funciona en otra empresa.');
comprobarEnlacePersonal($validar(array_replace($parametros, [
    'personal' => gestaloCifrarIdEnlacePersonal(3, $clavePrueba, 'gestalo:personal:1:' . $expira),
])) === null,
    'El enlace funciona para otra persona.');
comprobarEnlacePersonal($validar(array_replace($parametros, ['expira' => time() - 1])) === null,
    'El enlace vencido sigue vigente.');
$alterado = ($token[0] === 'a' ? 'b' : 'a') . substr($token, 1);
comprobarEnlacePersonal($validar(array_replace($parametros, ['token' => $alterado])) === null,
    'El enlace permite una firma alterada.');
foreach (['habilitado' => '0', 'eliminado' => '1', 'debeCambiarPwd' => '0',
          'pwd' => 'hash-simulado-nuevo'] as $campo => $valor) {
    $anterior = $pdo->persona[$campo];
    $pdo->persona[$campo] = $valor;
    comprobarEnlacePersonal($validar($parametros) === null,
        'El enlace no invalida cambios de ' . $campo);
    $pdo->persona[$campo] = $anterior;
}
$pdo->personalEliminado = true;
comprobarEnlacePersonal($validar($parametros) === null,
    'El enlace admite personal eliminado.');
$pdo->personalEliminado = false;
foreach (['empresa', 'personal'] as $campo) {
    $valor = $parametros[$campo];
    $alterado = ($valor[0] === 'A' ? 'B' : 'A') . substr($valor, 1);
    $consultas = $pdo->consultas;
    comprobarEnlacePersonal($validar(array_replace($parametros, [$campo => $alterado])) === null
        && $pdo->consultas === $consultas, 'Un cifrado alterado alcanza la consulta.');
}
comprobarEnlacePersonal($validar(array_replace($parametros, ['expira' => $expira + 60])) === null,
    'Se puede ampliar el vencimiento.');
comprobarEnlacePersonal($validar(array_replace($parametros, [
    'empresa' => $parametros['personal'], 'personal' => $parametros['empresa'],
])) === null, 'Se pueden intercambiar los campos cifrados.');
comprobarEnlacePersonal($validar(array_replace($parametros, ['empresa' => '1', 'personal' => '2'])) === null,
    'Se aceptan identificadores antiguos sin cifrar.');
$segundo = gestaloCrearEnlaceTemporalPersonal($pdo, 1, 2);
parse_str(parse_url($segundo['ruta'], PHP_URL_QUERY), $otros);
comprobarEnlacePersonal($otros['empresa'] !== $parametros['empresa'] && $otros['personal'] !== $parametros['personal']
    && $validar($otros) !== null, 'Se reutilizan nonces entre enlaces.');
foreach ([1, PHP_INT_MAX] as $id) {
    $cifrado = gestaloCifrarIdEnlacePersonal($id, $clavePrueba, 'prueba:limites');
    comprobarEnlacePersonal(gestaloDescifrarIdEnlacePersonal($cifrado, $clavePrueba, 'prueba:limites') === $id,
        'El cifrado no admite el rango de identificadores.');
}
putenv('GESTALO_ENC_KEY=' . str_repeat('y', 32));
comprobarEnlacePersonal($validar($parametros) === null, 'Una clave distinta permite abrir el enlace.');
foreach ([false, '', str_repeat('x', 31), str_repeat('x', 33), base64_encode($clavePrueba)] as $invalida) {
    putenv($invalida === false ? 'GESTALO_ENC_KEY' : 'GESTALO_ENC_KEY=' . $invalida);
    foreach ([fn() => gestaloCrearEnlaceTemporalPersonal($pdo, 1, 2), fn() => $validar($parametros)] as $accion) {
        $consultas = $pdo->consultas;
        try {
            $accion();
            throw new LogicException('Se admite una clave ausente o invalida.');
        } catch (RuntimeException $e) {
            comprobarEnlacePersonal(str_contains($e->getMessage(), 'GESTALO_ENC_KEY')
                && $pdo->consultas === $consultas, 'No se rechaza la clave antes de consultar.');
        }
    }
}
$literal = ' ' . str_repeat('x', 30) . ' ';
putenv('GESTALO_ENC_KEY=' . $literal);
comprobarEnlacePersonal(gestaloClaveCifradoPersonal() === $literal, 'La clave literal se recorta o transforma.');
putenv('GESTALO_ENC_KEY=' . $clavePrueba);
comprobarEnlacePersonal($validar($parametros) !== null, 'No valida al restaurar la clave original.');
putenv($claveAnterior === false ? 'GESTALO_ENC_KEY' : 'GESTALO_ENC_KEY=' . $claveAnterior);
echo "Enlace personal: AES-GCM, clave obligatoria literal, firma, vigencia, empresa, identidad y estados correctos. Sin BD.\n";
