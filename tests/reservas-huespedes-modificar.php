<?php
declare(strict_types=1);

require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Confirmaciones/confirmaciones.php';

function comprobarHuespedes(bool $condicion, string $mensaje): void
{
    if (!$condicion) throw new RuntimeException($mensaje);
}

$vistaModificar = file_get_contents(__DIR__ . '/../Modulos/GESTALO/Configuracion/Reservas/Modificar/modificar.php');
comprobarHuespedes($vistaModificar !== false
    && str_contains($vistaModificar, 'id="agregar-cargo-extra"')
    && str_contains($vistaModificar, 'aria-label="Agregar cargo extra por noche"')
    && str_contains($vistaModificar, 'id="dialogo-cargo-extra"')
    && str_contains($vistaModificar, 'name="cargosExtraNuevos"'),
    'Modificar reserva debe ofrecer un botón accesible para agregar cargos extra por noche.');

class ConexionHuespedesSimulada extends PDO
{
    public bool $activa = false;
    public bool $revertida = false;
    public bool $fallarInsercion = false;
    public array $preparadas = [];
    public array $escrituras = [];
    public array $reserva = [
        'idEstancia' => 10, 'idEmpresa' => 1, 'idAlojamiento' => 5, 'idHuespedTitular' => 1,
        'estado' => 'cancelada', 'previstoCheckIn' => null, 'previstoCheckOut' => null,
        'checkIn' => null, 'checkOut' => null, 'precioNoche' => null, 'monedaReserva' => null,
        'totalReserva' => null, 'zonaHoraria' => 'UTC',
    ];
    public array $acompanantes = [2];
    public array $huespedes;

    public function __construct()
    {
        foreach ([1 => '0', 2 => '0', 3 => '1', 4 => '0'] as $id => $vetado) {
            $this->huespedes[$id] = [
                'idHuesped' => $id, 'idEmpresa' => 1, 'nombres' => 'Nombre ' . $id,
                'apellidos' => 'Apellido', 'tipoDocumento' => 'DNI', 'numeroDocumento' => (string) $id,
                'fechaNacimiento' => null, 'nacionalidad' => null, 'telefono' => null, 'correo' => null,
                'direccion' => null, 'vetado' => $vetado,
            ];
        }
    }
    public function beginTransaction(): bool { return $this->activa = true; }
    public function inTransaction(): bool { return $this->activa; }
    public function commit(): bool { $this->activa = false; return true; }
    public function rollBack(): bool { $this->activa = false; return $this->revertida = true; }
    public function getAttribute(int $attribute): mixed { return 'mysql'; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->preparadas[] = $query;
        return new SentenciaHuespedesSimulada($this, $query);
    }
}

class SentenciaHuespedesSimulada extends PDOStatement
{
    private array $parametros = [];
    public function __construct(private ConexionHuespedesSimulada $pdo, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->parametros = $params ?? [];
        if (preg_match('/\A(?:UPDATE|DELETE|INSERT) /', $this->sql)) {
            $this->pdo->escrituras[] = [$this->sql, $this->parametros];
        }
        if ($this->pdo->fallarInsercion && str_starts_with($this->sql, 'INSERT INTO vw_gestalo_estancias_acompanantes')) {
            throw new PDOException('Fallo simulado.');
        }
        return true;
    }
    public function fetchColumn(int $column = 0): mixed { return 1; }
    public function closeCursor(): bool { return true; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (str_starts_with($this->sql, 'SELECT e.idEstancia')) return $this->pdo->reserva;
        if (str_contains($this->sql, 'FROM vw_gestalo_huespedes')) {
            return $this->parametros[0] === 1 ? ($this->pdo->huespedes[$this->parametros[1]] ?? false) : false;
        }
        throw new LogicException('Consulta inesperada: ' . $this->sql);
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (str_contains($this->sql, 'FROM vw_gestalo_estancias_acompanantes')) {
            comprobarHuespedes($this->parametros === [1, 10], 'La consulta debe limitarse por empresa y reserva.');
            return array_map(fn(int $id): array => $this->pdo->huespedes[$id], $this->pdo->acompanantes);
        }
        throw new LogicException('Consulta inesperada: ' . $this->sql);
    }
}

function seleccionHuespedes(int $titular, array $acompanantes): string
{
    $item = static fn(int $id): array => ['id' => $id, 'vetado' => $id === 3 ? '1' : '0'];
    return json_encode(['titular' => $item($titular), 'acompanantes' => array_map($item, $acompanantes)], JSON_THROW_ON_ERROR);
}

$pdo = new ConexionHuespedesSimulada();
$entrada = seleccionHuespedes(3, [1, 4]);
$plan = gestaloPrepararHuespedesModificacion($pdo, 1, $pdo->reserva, $entrada);
comprobarHuespedes($plan['cambio'] && $plan['huespedes'][0]['vetado'] === '1', 'Debe preparar el cambio y conservar la advertencia de veto.');
comprobarHuespedes(!gestaloPrepararHuespedesModificacion($pdo, 1, $pdo->reserva, seleccionHuespedes(1, [2]))['cambio'], 'Una selección sin cambios no debe modificar huéspedes.');
foreach ([seleccionHuespedes(1, [1]), seleccionHuespedes(99, []), '{"titular":null}'] as $invalida) {
    try {
        gestaloPrepararHuespedesModificacion($pdo, 1, $pdo->reserva, $invalida);
        throw new RuntimeException('Se aceptó una selección inválida.');
    } catch (InvalidArgumentException | DomainException $e) {}
}
$pdo->huespedes[4]['numeroDocumento'] = '3';
try {
    gestaloPrepararHuespedesModificacion($pdo, 1, $pdo->reserva, $entrada);
    throw new RuntimeException('Se aceptaron documentos repetidos.');
} catch (InvalidArgumentException $e) {}
$pdo->huespedes[4]['numeroDocumento'] = '4';
$pdo->huespedes[3]['vetado'] = '0';
try {
    gestaloPrepararHuespedesModificacion($pdo, 1, $pdo->reserva, $entrada);
    throw new RuntimeException('Se aceptó un estado de veto desactualizado.');
} catch (DomainException $e) {}
$pdo->huespedes[3]['vetado'] = '1';

$_POST = [
    'idEstancia' => '10', 'previstoCheckIn' => '', 'previstoCheckOut' => '',
    'checkIn' => '', 'checkOut' => '', 'huespedes' => $entrada,
];
$revision = gestaloDatosConfirmacion($pdo, 'reservas_modificar', 1, 'Empresa');
comprobarHuespedes(!$revision['sinCambios'] && $revision['antes']['planHuespedes'] === $plan,
    'La revisión debe detectar cambios de huéspedes aunque las fechas no cambien.');
comprobarHuespedes(count(array_filter($revision['detalles'], static fn(array $detalle): bool =>
    ($detalle['advertencia'] ?? false) && str_contains($detalle['nuevo'], 'VETADO'))) === 1,
    'La confirmación debe advertir del huésped vetado.');

$datos = [
    'previstoCheckIn' => null, 'previstoCheckOut' => null, 'checkIn' => null, 'checkOut' => null,
    'huespedes' => $entrada,
];
gestaloModificarReserva($pdo, 1, 10, $datos, ['planTarifas' => null, 'planHuespedes' => $plan]);
comprobarHuespedes(!$pdo->activa && count($pdo->escrituras) === 5, 'El cambio debe guardar titular y acompañantes en una transacción.');
comprobarHuespedes(str_starts_with($pdo->escrituras[1][0], 'DELETE FROM vw_gestalo_estancias_acompanantes')
    && $pdo->escrituras[1][1] === [1, 10, 2]
    && $pdo->escrituras[2][1] === [3, 1, 10]
    && $pdo->escrituras[3][1] === [1, 10, 1]
    && $pdo->escrituras[4][1] === [1, 10, 4], 'Debe retirar, cambiar y agregar únicamente las personas solicitadas.');

$pdo->escrituras = [];
$pdo->acompanantes = [4];
try {
    gestaloModificarReserva($pdo, 1, 10, $datos, ['planTarifas' => null, 'planHuespedes' => $plan]);
    throw new RuntimeException('Se aceptó una reserva modificada después de la confirmación.');
} catch (DomainException $e) {}
comprobarHuespedes($pdo->revertida && $pdo->escrituras === [], 'Una selección desactualizada debe revertirse antes de escribir.');

$pdo->acompanantes = [2];
$pdo->revertida = false;
$pdo->escrituras = [];
$pdo->fallarInsercion = true;
try {
    gestaloModificarReserva($pdo, 1, 10, $datos, ['planTarifas' => null, 'planHuespedes' => $plan]);
    throw new RuntimeException('No se detectó el fallo de inserción.');
} catch (PDOException $e) {}
comprobarHuespedes($pdo->revertida && !$pdo->activa && count($pdo->escrituras) === 4,
    'Un fallo posterior a las escrituras debe revertir toda la transacción.');

$pdo = new ConexionHuespedesSimulada();
$soloTitular = seleccionHuespedes(3, [2]);
$planTitular = gestaloPrepararHuespedesModificacion($pdo, 1, $pdo->reserva, $soloTitular);
$pdo->preparadas = [];
gestaloModificarReserva($pdo, 1, 10, array_replace($datos, ['huespedes' => $soloTitular]),
    ['planTarifas' => null, 'planHuespedes' => $planTitular]);
comprobarHuespedes(count(array_filter($pdo->preparadas, static fn(string $sql): bool =>
    str_starts_with($sql, 'DELETE FROM vw_gestalo_estancias_acompanantes'))) === 0,
    'Cambiar solo el titular no debe necesitar permiso DELETE para acompañantes.');

echo "Modificación de huéspedes: validación y transacción simuladas correctas.\n";
