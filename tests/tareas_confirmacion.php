<?php
require_once __DIR__ . '/../Modulos/GESTALO/Configuracion/util/interacciones.php';

class ConsultaConfirmacionTarea extends PDOStatement
{
    public function __construct(private array $fila)
    {
    }

    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return array_values($this->fila)[$column] ?? false;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->fila;
    }
}

class DatosConfirmacionTarea extends PDO
{
    public int $confirmar = 1;

    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_contains($query, 'FROM vw_gestalo_empresas')) {
            return new ConsultaConfirmacionTarea(['idEmpresa' => 1]);
        }
        if (str_contains($query, 'FROM vw_gestalo_configuracion_empresa')) {
            return new ConsultaConfirmacionTarea(['confirmarAcciones' => $this->confirmar]);
        }
        if (str_contains($query, 'FROM vw_gestalo_personal_faltas')) {
            return new ConsultaConfirmacionTarea([]);
        }
        if (str_contains($query, 'FROM vw_gestalo_personal WHERE')) {
            return new ConsultaConfirmacionTarea([
                'nombres' => 'Ana', 'apellidos' => 'Prueba', 'tipoDocumento' => 'PAS',
                'numeroDocumento' => '123', 'habilitado' => '1',
            ]);
        }
        if (str_contains($query, 'FROM vw_gestalo_inmuebles')) {
            return new ConsultaConfirmacionTarea(['nombreInmueble' => 'Casa']);
        }
        if (str_contains($query, 'FROM vw_gestalo_personal_tarea')) {
            return new ConsultaConfirmacionTarea([
                'idTarea' => '1', 'idPersonal' => '1', 'fechaYHora' => '2026-12-20 00:00:00',
                'titulo' => 'Mantenimiento', 'descripcion' => 'Revisar ducha', 'estado' => 'pendiente', 'eliminado' => '0',
            ]);
        }
        throw new RuntimeException('Consulta inesperada en la prueba: ' . $query);
    }
}

function comprobarConfirmacionTarea(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

$pagina = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Personal/Tareas/tareas.php');
comprobarConfirmacionTarea(
    preg_match('/\$accion = in_array\([\s\S]*?\$confirmacion = gestaloLeerDecision\([^\n]+;/', $pagina, $controlador) === 1,
    'No se encontro el controlador de decisiones de Tareas.'
);
$pdo = new DatosConfirmacionTarea();
$csrf = str_repeat('c', 64);
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SESSION = ['csrf' => $csrf];
$idEmpresa = 1;
$casos = [
    'personal_tarea_crear' => [
        'idPersonal' => '1', 'titulo' => 'Mantenimiento', 'descripcion' => 'Revisar ducha', 'fecha' => '2026-12-20',
        'tipoDestino' => 'inmueble', 'idDestino' => '1',
        'instrucciones' => [
            ['descripcion' => 'Abrir <agua>', 'incluida' => '1'],
            ['descripcion' => 'Omitir esta'],
            ['descripcion' => 'Cerrar agua', 'incluida' => '1'],
        ],
    ],
    'personal_tarea_asignar' => ['idTarea' => '1', 'idPersonal' => '2'],
    'personal_tarea_anular' => ['idTarea' => '1'],
];
foreach ($casos as $accionEsperada => $datos) {
    $pdo->confirmar = $accionEsperada === 'personal_tarea_anular' ? 0 : 1;
    foreach (['aceptar', 'cancelar'] as $decision) {
        $_POST = $datos + ['accion' => $accionEsperada, 'csrf' => $csrf, 'empresa' => '1'];
        eval($controlador[0]);
        comprobarConfirmacionTarea(
            !gestaloConfirmarProcesamiento($confirmacion, $pdo, $accion, $idEmpresa, 'Empresa'),
            'Debe solicitar confirmacion.'
        );
        ob_start();
        gestaloMostrarInteracciones($confirmacion);
        $html = ob_get_clean();
        if ($accionEsperada === 'personal_tarea_crear') {
            comprobarConfirmacionTarea(str_contains($html, 'Abrir &lt;agua&gt;')
                && str_contains($html, 'Cerrar agua') && !str_contains($html, 'Omitir esta'),
                'La confirmación debe mostrar únicamente las instrucciones seleccionadas y escapadas.');
        }
        if ($accionEsperada === 'personal_tarea_anular') {
            comprobarConfirmacionTarea(str_contains($html, 'Acción irreversible')
                && str_contains($html, 'Los registros eliminados no podrán recuperarse desde GESTALO.'),
                'Anular debe advertir de la irreversibilidad incluso con las confirmaciones desactivadas.');
        }
        preg_match('/<form method="post" class="gestalo-decision">([\s\S]*?)<\/form>/', $html, $formulario);
        preg_match_all('/<input type="hidden" name="([^"]+)" value="([^"]*)"/', $formulario[1], $campos, PREG_SET_ORDER);
        $_POST = ['gestalo_decision' => $decision];
        foreach ($campos as $campo) {
            $_POST[$campo[1]] = html_entity_decode($campo[2], ENT_QUOTES, 'UTF-8');
        }
        $enviada = $_POST;
        comprobarConfirmacionTarea(
            gestaloLeerDecision($accionEsperada, 2, $csrf)['error'] !== '',
            'Una empresa diferente pudo usar el token.'
        );
        comprobarConfirmacionTarea(
            gestaloLeerDecision('personal_turno_crear', 1, $csrf)['error'] !== '',
            'Una accion diferente pudo usar el token.'
        );
        eval($controlador[0]);
        comprobarConfirmacionTarea(
            $accion === $accionEsperada && $confirmacion['error'] === ''
                && $confirmacion[$decision === 'aceptar' ? 'aceptada' : 'cancelada'],
            'El popup no conserva la accion al ' . $decision . ': ' . $accionEsperada
        );
        if ($decision === 'aceptar') {
            if ($accionEsperada === 'personal_tarea_crear') {
                comprobarConfirmacionTarea(array_column($confirmacion['datos']['instrucciones'], 'descripcion') === ['Abrir <agua>', 'Cerrar agua'],
                    'La confirmación debe conservar las instrucciones seleccionadas y su orden.');
            }
            comprobarConfirmacionTarea(
                gestaloConfirmarProcesamiento($confirmacion, $pdo, $accion, $idEmpresa, 'Empresa'),
                'La confirmacion aceptada no permite continuar.'
            );
            $_POST = $enviada;
            eval($controlador[0]);
            comprobarConfirmacionTarea($confirmacion['error'] !== '', 'Se reutilizo un token consumido.');
        }
    }
}
echo "Tareas: aceptar/cancelar correctos; otra empresa, otra accion y tokens consumidos rechazados. Sin base de datos.\n";
