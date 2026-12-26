<?php
require_once __DIR__ . '/monedas.php';
require_once __DIR__ . '/gastos_fijos.php';
require_once __DIR__ . '/documentos.php';
require_once __DIR__ . '/nacionalidades.php';
require_once __DIR__ . '/reservas.php';
require_once __DIR__ . '/reservas-consulta.php';

const GESTALO_ICONO_INMUEBLE = 'M2 11 12 3l10 8-1.3 1.6L20 12v9h-6v-6h-4v6H4v-9l-.7.6z';
const GESTALO_ICONO_CALENDARIO = 'M19 4h-1V2h-2v2H8V2H6v2H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 16H5V9h14zM7 11h3v3H7zm5 0h3v3h-3z';

function gestaloAdjuntarInstruccionesTareas(PDO $pdo, int $idEmpresa, array $tareas): array
{
    if ($idEmpresa < 1) {
        throw new InvalidArgumentException('La empresa de las tareas no es válida.');
    }
    $indices = [];
    foreach ($tareas as $indice => $tarea) {
        $idTarea = (int) $tarea['idTarea'];
        if ($idTarea < 1) {
            throw new InvalidArgumentException('La tarea no es válida.');
        }
        $tareas[$indice]['instrucciones'] = [];
        $indices[$idTarea][] = $indice;
    }
    foreach (array_chunk(array_keys($indices), 500) as $ids) {
        $marcadores = implode(', ', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare(
            'SELECT idInstruccion, idTarea, descripcion, estado FROM vw_gestalo_personal_tarea_instrucciones
             WHERE idEmpresa = ? AND idTarea IN (' . $marcadores . ') ORDER BY idTarea, orden'
        );
        $stmt->execute(array_merge([$idEmpresa], $ids));
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $instruccion) {
            foreach ($indices[(int) $instruccion['idTarea']] as $indice) {
                $tareas[$indice]['instrucciones'][] = $instruccion;
            }
        }
    }
    return $tareas;
}

function gestaloModuloHabilitado(PDO $pdo, int $idEmpresa): bool
{
    $stmt = $pdo->prepare(
        'SELECT nombreModulo
         FROM vw_gestalo_modulos
         WHERE idEmpresa = ? AND habilitado = 1 AND DATE(licenciaExpira) >= CURRENT_DATE'
    );
    $stmt->execute([$idEmpresa]);
    return in_array('GESTALO', $stmt->fetchAll(PDO::FETCH_COLUMN), true);
}

function gestaloValidarDatosInmueble(int $idEmpresa, string $nombre, string $direccion, string $zonaHoraria): array
{
    $nombre = trim($nombre);
    $direccion = trim($direccion);
    if ($idEmpresa < 1
        || $nombre === ''
        || mb_strlen($nombre, 'UTF-8') > 100
        || $direccion === ''
        || mb_strlen($direccion, 'UTF-8') > 255) {
        throw new InvalidArgumentException('Completa un nombre y una dirección válidos.');
    }
    if (!in_array($zonaHoraria, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
        throw new InvalidArgumentException('Selecciona una zona horaria válida.');
    }
    return [$nombre, $direccion, $zonaHoraria];
}

function gestaloValidarHoraInmueble(string $valor, string $etiqueta): string
{
    if (!preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9](?::00)?\z/', $valor)) {
        throw new InvalidArgumentException('Indica una hora válida de ' . $etiqueta . '.');
    }
    return substr($valor, 0, 5) . ':00';
}

function gestaloComprobarNombreInmueble(PDO $pdo, int $idEmpresa, string $nombre, ?int $idExcluir = null): void
{
    // Para escribir, el llamador bloquea primero la empresa dentro de su transaccion.
    $bloqueo = $pdo->inTransaction() && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $sql = 'SELECT 1 FROM vw_gestalo_inmuebles WHERE idEmpresa = ? AND nombreInmueble = ?';
    $parametros = [$idEmpresa, $nombre];
    if ($idExcluir !== null) {
        $sql .= ' AND idInmueble <> ?';
        $parametros[] = $idExcluir;
    }
    $stmt = $pdo->prepare($sql . ' LIMIT 1' . $bloqueo);
    $stmt->execute($parametros);
    if ($stmt->fetchColumn() !== false) {
        throw new DomainException('Ese nombre de inmueble ya está en uso. Ingresa otro.');
    }
}

function gestaloBloquearEmpresa(PDO $pdo, int $idEmpresa): void
{
    $stmt = $pdo->prepare('CALL sp_gestalo_bloquear_empresa(?)');
    $stmt->execute([$idEmpresa]);
    $existe = $stmt->fetchColumn() !== false;
    $stmt->closeCursor();
    if (!$existe) {
        throw new DomainException('La empresa no está inicializada en GESTALO. Contacta al administrador.');
    }
}

function gestaloCrearInmueble(
    PDO $pdo,
    int $idEmpresa,
    string $nombre,
    string $direccion,
    string $zonaHoraria,
    string $horaEntrada,
    string $horaSalida,
    bool $habilitado = true,
    ?array $alojamiento = null,
    ?int $idCuentaActor = null,
    array $gastosFijos = []
): int
{
    [$nombre, $direccion, $zonaHoraria] = gestaloValidarDatosInmueble($idEmpresa, $nombre, $direccion, $zonaHoraria);
    $horaEntrada = gestaloValidarHoraInmueble($horaEntrada, 'entrada');
    $horaSalida = gestaloValidarHoraInmueble($horaSalida, 'salida');
    if ($alojamiento !== null) {
        $alojamiento['nombre'] = $nombre;
        $alojamiento = gestaloValidarDatosAlojamientoUnico($alojamiento);
    }
    $entradaGastos = [];
    foreach ($gastosFijos as $gasto) {
        if (!is_array($gasto) || !is_string($gasto['tipo'] ?? null)
            || !is_int($gasto['diaCobro'] ?? null)
            || (!is_string($gasto['nombre'] ?? null) && ($gasto['nombre'] ?? null) !== null)) {
            throw new InvalidArgumentException('Los gastos fijos no son válidos.');
        }
        $entradaGastos[] = [
            'tipo' => $gasto['tipo'], 'nombre' => $gasto['nombre'] ?? '',
            'importe' => $gasto['importe'] ?? null, 'moneda' => $gasto['moneda'] ?? null,
            'diaCobro' => (string) $gasto['diaCobro'],
        ];
    }
    $gastosSql = [];
    foreach (gestaloValidarGastosFijos($entradaGastos) as $validado) {
        $registro = ['tipoGasto' => $validado['tipo'], 'importe' => $validado['importe'],
            'moneda' => $validado['moneda'], 'diaCobro' => $validado['diaCobro']];
        if ($validado['tipo'] === 'personalizado') {
            $registro['nombrePersonalizado'] = $validado['nombre'];
        }
        $gastosSql[] = $registro;
    }
    if ($gastosSql !== [] && ($idCuentaActor === null || $idCuentaActor < 1)) {
        throw new InvalidArgumentException('La cuenta responsable no es válida.');
    }
    try {
        $gastosJson = json_encode($gastosSql, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    } catch (JsonException $e) {
        throw new InvalidArgumentException('Los gastos contienen texto no válido.', 0, $e);
    }
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);

        gestaloComprobarNombreInmueble($pdo, $idEmpresa, $nombre);

        if ($gastosSql !== []) {
            $stmt = $pdo->prepare('CALL sp_gestalo_crear_inmueble_con_gastos(
                ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, @gestalo_nuevo_inmueble, @gestalo_nuevo_alojamiento)');
            $stmt->execute([
                $idEmpresa, $idCuentaActor, $nombre, $direccion, $zonaHoraria, $horaEntrada, $horaSalida,
                $habilitado ? 1 : 0, $alojamiento !== null ? 1 : 0,
                $alojamiento === null ? null : (int) $alojamiento['disponible'],
                $alojamiento === null ? null : (int) $alojamiento['habilitado'],
                $alojamiento['nombre'] ?? null, $alojamiento['tipoMoneda'] ?? null,
                $alojamiento['precio'] ?? null, $alojamiento['descripcion'] ?? null,
                $gastosJson,
            ]);
            do {
                if ($stmt->columnCount() > 0) {
                    $stmt->fetchAll(PDO::FETCH_ASSOC);
                }
            } while ($stmt->nextRowset());
            $stmt->closeCursor();
            $idInmueble = (int) $pdo->query('SELECT @gestalo_nuevo_inmueble')->fetchColumn();
            if ($idInmueble < 1) {
                throw new RuntimeException('El procedimiento no devolvió el inmueble creado.');
            }
            $pdo->commit();
            return $idInmueble;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO vw_gestalo_inmuebles (idEmpresa, nombreInmueble, direccionInmueble, zonaHoraria, horaEntrada, horaSalida, habilitado, esAlojamiento)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$idEmpresa, $nombre, $direccion, $zonaHoraria, $horaEntrada, $horaSalida, $habilitado ? 1 : 0, $alojamiento !== null ? 1 : 0]);
        $idInmueble = (int) $pdo->lastInsertId();
        if ($alojamiento !== null) {
            gestaloInsertarAlojamiento($pdo, $idEmpresa, $idInmueble, $alojamiento['nombre'],
                $alojamiento['disponible'], $alojamiento['habilitado'], $alojamiento['descripcion'],
                $alojamiento['tipoMoneda'], $alojamiento['precio']);
        }
        $pdo->commit();
        return $idInmueble;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloDatosEdicionInmueble(PDO $pdo, int $idEmpresa, int $idInmueble, bool $bloquear = false): array
{
    $inmueble = gestaloBuscarInmueble($pdo, $idEmpresa, $idInmueble, $bloquear);
    if ($inmueble === null) {
        throw new DomainException('El inmueble no existe, fue eliminado o no pertenece a esta empresa.');
    }
    $alojamiento = null;
    if ((int) $inmueble['esAlojamiento'] === 1) {
        $stmt = $pdo->prepare('SELECT idAlojamiento FROM vw_gestalo_alojamientos
            WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0 ORDER BY idAlojamiento'
            . ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : ''));
        $stmt->execute([$idEmpresa, $idInmueble]);
        $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (count($ids) !== 1) {
            throw new DomainException('El inmueble completo debe tener un único alojamiento. Revisa sus datos con el administrador.');
        }
        $alojamiento = gestaloBuscarDatosAlojamiento($pdo, $idEmpresa, (int) $ids[0], $bloquear);
        if ($alojamiento === null || (int) $alojamiento['idInmueble'] !== $idInmueble) {
            throw new DomainException('El alojamiento único del inmueble ya no está disponible.');
        }
    }
    return ['inmueble' => $inmueble, 'alojamiento' => $alojamiento];
}

function gestaloActualizarInmueble(
    PDO $pdo, int $idEmpresa, int $idInmueble, string $nombre, string $direccion, string $zonaHoraria,
    string $horaEntrada, string $horaSalida,
    ?array $alojamiento = null, ?array $confirmados = null
): void {
    [$nombre, $direccion, $zonaHoraria] = gestaloValidarDatosInmueble($idEmpresa, $nombre, $direccion, $zonaHoraria);
    $horaEntrada = gestaloValidarHoraInmueble($horaEntrada, 'entrada');
    $horaSalida = gestaloValidarHoraInmueble($horaSalida, 'salida');
    if ($idInmueble < 1) {
        throw new InvalidArgumentException('El inmueble indicado no es válido.');
    }
    if ($alojamiento !== null) {
        $alojamiento['nombre'] = $nombre;
        $alojamiento = gestaloValidarDatosAlojamientoUnico($alojamiento);
    }
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actuales = gestaloDatosEdicionInmueble($pdo, $idEmpresa, $idInmueble, true);
        if ($confirmados !== null && $actuales !== $confirmados) {
            throw new DomainException('Los datos cambiaron desde la confirmación. Revisa y solicita nuevamente el guardado.');
        }
        if (($actuales['alojamiento'] !== null) !== ($alojamiento !== null)) {
            throw new DomainException('El tipo del inmueble es fijo: solo un inmueble completo permite editar conjuntamente su alojamiento único.');
        }
        gestaloComprobarNombreInmueble($pdo, $idEmpresa, $nombre, $idInmueble);
        $stmt = $pdo->prepare(
            'UPDATE vw_gestalo_inmuebles SET nombreInmueble = ?, direccionInmueble = ?, zonaHoraria = ?, horaEntrada = ?, horaSalida = ?
             WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0'
        );
        $stmt->execute([$nombre, $direccion, $zonaHoraria, $horaEntrada, $horaSalida, $idEmpresa, $idInmueble]);
        if ($alojamiento !== null) {
            $stmt = $pdo->prepare('UPDATE vw_gestalo_alojamientos
                SET nombreAlojamiento = ?, descripcion = ?, disponible = ?, habilitado = ?, tipoMoneda = ?, precio = ?
                WHERE idEmpresa = ? AND idInmueble = ? AND idAlojamiento = ? AND eliminado = 0');
            $stmt->execute([$alojamiento['nombre'], $alojamiento['descripcion'], $alojamiento['disponible'] ? 1 : 0,
                $alojamiento['habilitado'] ? 1 : 0, $alojamiento['tipoMoneda'], $alojamiento['precio'],
                $idEmpresa, $idInmueble, $actuales['alojamiento']['idAlojamiento']]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloActualizarInmuebleConGastos(
    PDO $pdo, int $idEmpresa, int $idInmueble, int $actor, string $nombre, string $direccion,
    string $zonaHoraria, string $horaEntrada, string $horaSalida, ?array $alojamiento, array $confirmados
): void {
    [$nombre, $direccion, $zonaHoraria] = gestaloValidarDatosInmueble($idEmpresa, $nombre, $direccion, $zonaHoraria);
    $horaEntrada = gestaloValidarHoraInmueble($horaEntrada, 'entrada');
    $horaSalida = gestaloValidarHoraInmueble($horaSalida, 'salida');
    if ($idInmueble < 1 || $actor < 1 || $pdo->inTransaction()) {
        throw new InvalidArgumentException('La actualización conjunta requiere una conexión sin transacción y una cuenta válida.');
    }
    if ($alojamiento !== null) {
        $alojamiento['nombre'] = $nombre;
        $alojamiento = gestaloValidarDatosAlojamientoUnico($alojamiento);
    }
    $inmuebleAnterior = $confirmados['inmueble'];
    $alojamientoAnterior = $confirmados['alojamiento'];
    $snapshot = ['inmueble' => [
        'nombreInmueble' => $inmuebleAnterior['nombreInmueble'],
        'direccionInmueble' => $inmuebleAnterior['direccionInmueble'],
        'zonaHoraria' => $inmuebleAnterior['zonaHoraria'],
        'horaEntrada' => $inmuebleAnterior['horaEntrada'],
        'horaSalida' => $inmuebleAnterior['horaSalida'],
        'habilitado' => (int) $inmuebleAnterior['habilitado'],
        'esAlojamiento' => (int) $inmuebleAnterior['esAlojamiento'],
        'eliminado' => (int) $inmuebleAnterior['eliminado'],
    ], 'alojamiento' => $alojamientoAnterior === null ? null : [
        'idAlojamiento' => (int) $alojamientoAnterior['idAlojamiento'],
        'nombreAlojamiento' => $alojamientoAnterior['nombreAlojamiento'],
        'tipoMoneda' => $alojamientoAnterior['tipoMoneda'],
        'precio' => (string) $alojamientoAnterior['precio'],
        'disponible' => (int) $alojamientoAnterior['disponible'],
        'habilitado' => (int) $alojamientoAnterior['habilitado'],
        'descripcion' => $alojamientoAnterior['descripcion'],
        'eliminado' => (int) $alojamientoAnterior['eliminado'],
    ]];
    try {
        $snapshotJson = json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $gastosJson = json_encode(gestaloOperacionesLoteGastos($confirmados['gastosLote']), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    } catch (JsonException $e) {
        throw new InvalidArgumentException('Los datos de la actualización conjunta no son válidos.', 0, $e);
    }
    $stmt = $pdo->prepare('CALL sp_gestalo_actualizar_inmueble_con_gastos(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $idEmpresa, $actor, $idInmueble, $snapshotJson, $nombre, $direccion, $zonaHoraria,
        $horaEntrada, $horaSalida, (int) $inmuebleAnterior['habilitado'],
        $alojamiento['tipoMoneda'] ?? null, $alojamiento['precio'] ?? null,
        $alojamiento['descripcion'] ?? null, $alojamiento === null ? null : (int) $alojamiento['disponible'],
        $alojamiento === null ? null : (int) $alojamiento['habilitado'], $gastosJson,
    ]);
    $stmt->closeCursor();
}

function gestaloListarInmuebles(
    PDO $pdo, int $idEmpresa, string $nombre = '', string $direccion = '', string $zonaHoraria = '',
    bool $incluirEliminados = false, string $estado = ''
): array
{
    if ($idEmpresa < 1
        || mb_strlen($nombre, 'UTF-8') > 100
        || mb_strlen($direccion, 'UTF-8') > 255
        || mb_strlen($zonaHoraria, 'UTF-8') > 64
        || !in_array($estado, ['', 'habilitado', 'deshabilitado', 'eliminado'], true)
        || (!$incluirEliminados && $estado === 'eliminado')) {
        throw new InvalidArgumentException('Los filtros de inmuebles no son válidos.');
    }

    $sql = 'SELECT idInmueble, nombreInmueble, direccionInmueble, zonaHoraria, habilitado, eliminado
            FROM vw_gestalo_inmuebles
            WHERE idEmpresa = ?';
    $parametros = [$idEmpresa];
    if (!$incluirEliminados || $estado === 'habilitado' || $estado === 'deshabilitado') {
        $sql .= ' AND eliminado = 0';
    } elseif ($estado === 'eliminado') {
        $sql .= ' AND eliminado = 1';
    }
    if ($estado === 'habilitado' || $estado === 'deshabilitado') {
        $sql .= ' AND habilitado = ?';
        $parametros[] = $estado === 'habilitado' ? 1 : 0;
    }
    foreach ([
        'nombreInmueble' => trim($nombre),
        'direccionInmueble' => trim($direccion),
        'zonaHoraria' => trim($zonaHoraria),
    ] as $columna => $filtro) {
        if ($filtro !== '') {
            $sql .= " AND $columna LIKE ?";
            $parametros[] = '%' . $filtro . '%';
        }
    }
    $sql .= ' ORDER BY nombreInmueble, idInmueble';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloBuscarInmueble(PDO $pdo, int $idEmpresa, int $idInmueble, bool $bloquear = false): ?array
{
    $stmt = $pdo->prepare(
        'SELECT idInmueble, idEmpresa, nombreInmueble, direccionInmueble, zonaHoraria, horaEntrada, horaSalida, habilitado, esAlojamiento, eliminado
         FROM vw_gestalo_inmuebles WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0'
        . ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '')
    );
    $stmt->execute([$idEmpresa, $idInmueble]);
    $inmueble = $stmt->fetch(PDO::FETCH_ASSOC);
    return $inmueble === false ? null : $inmueble;
}

function gestaloCambiarHabilitadoInmueble(PDO $pdo, int $idEmpresa, int $idInmueble, bool $habilitado): void
{
    if ($idEmpresa < 1 || $idInmueble < 1) {
        throw new InvalidArgumentException('El inmueble indicado no es válido.');
    }

    $stmt = $pdo->prepare(
        'UPDATE vw_gestalo_inmuebles SET habilitado = ?
         WHERE idEmpresa = ? AND idInmueble = ? AND eliminado = 0 AND habilitado <> ?'
    );
    $estado = $habilitado ? 1 : 0;
    $stmt->execute([$estado, $idEmpresa, $idInmueble, $estado]);
    if ($stmt->rowCount() === 0) {
        $inmueble = gestaloBuscarInmueble($pdo, $idEmpresa, $idInmueble);
        if ($inmueble === null || (int) $inmueble['eliminado'] !== 0) {
            throw new DomainException('El inmueble no existe, fue eliminado o no pertenece a esta empresa.');
        }
    }
}

function gestaloListarInmueblesNoEliminados(PDO $pdo, int $idEmpresa, bool $soloHabilitados = false): array
{
    if ($idEmpresa < 1) {
        throw new InvalidArgumentException('La empresa indicada no es válida.');
    }

    $stmt = $pdo->prepare(
        'SELECT idInmueble, nombreInmueble, habilitado, esAlojamiento
         FROM vw_gestalo_inmuebles
         WHERE idEmpresa = ? AND eliminado = 0'
         . ($soloHabilitados ? ' AND habilitado = 1' : '')
         . ' ORDER BY nombreInmueble, idInmueble'
    );
    $stmt->execute([$idEmpresa]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloValidarDatosAlojamientoUnico(array $datos): array
{
    if (!is_string($datos['nombre'] ?? null) || !is_string($datos['descripcion'] ?? null)
        || !is_string($datos['tipoMoneda'] ?? null) || !is_string($datos['precio'] ?? null)
        || !is_bool($datos['disponible'] ?? null) || !is_bool($datos['habilitado'] ?? null)) {
        throw new InvalidArgumentException('Los datos del alojamiento único no son válidos.');
    }
    return [
        'nombre' => gestaloValidarNombreAlojamiento($datos['nombre']),
        'descripcion' => gestaloValidarDescripcionAlojamiento($datos['descripcion']),
        'tipoMoneda' => gestaloValidarTipoMoneda($datos['tipoMoneda']),
        'precio' => gestaloValidarPrecio($datos['precio']),
        'disponible' => $datos['disponible'], 'habilitado' => $datos['habilitado'],
    ];
}

function gestaloValidarNombreAlojamiento(string $nombre): string
{
    $nombre = trim($nombre);
    if ($nombre === '' || mb_strlen($nombre, 'UTF-8') > 100) {
        throw new InvalidArgumentException('Completa un nombre de alojamiento válido.');
    }
    return $nombre;
}

function gestaloComprobarNombreAlojamientoUnico(array $alojamiento, string $nombre): void
{
    if ((int) $alojamiento['inmuebleEsAlojamiento'] === 1 && $nombre !== $alojamiento['nombreInmueble']) {
        throw new DomainException('El nombre del alojamiento debe ser el del inmueble. Cambia el nombre desde Actualizar inmueble.');
    }
}

function gestaloValidarDescripcionAlojamiento(string $descripcion): string
{
    $descripcion = trim($descripcion);
    if (mb_strlen($descripcion, 'UTF-8') > 2500) {
        throw new InvalidArgumentException('La descripción del alojamiento no puede superar los 2500 caracteres.');
    }
    return $descripcion;
}

function gestaloValidarDatosAlojamiento(int $idEmpresa, int $idInmueble, string $nombre): string
{
    if ($idEmpresa < 1 || $idInmueble < 1) {
        throw new InvalidArgumentException('Completa un nombre y un inmueble válidos.');
    }
    return gestaloValidarNombreAlojamiento($nombre);
}

function gestaloComprobarAsignacionAlojamiento(PDO $pdo, int $idEmpresa, int $idInmueble, ?int $idAlojamiento = null): void
{
    $inmueble = gestaloBuscarInmueble($pdo, $idEmpresa, $idInmueble, $pdo->inTransaction());
    if ($inmueble === null) {
        throw new DomainException('El inmueble no existe o no pertenece a esta empresa.');
    }
    if ($idAlojamiento === null) {
        if ((int) $inmueble['esAlojamiento'] === 1) {
            throw new DomainException('Este inmueble se alquila completo: su único alojamiento se crea junto con él.');
        }
        return;
    }
    $actual = gestaloBuscarDatosAlojamiento($pdo, $idEmpresa, $idAlojamiento, $pdo->inTransaction());
    if ($actual === null) {
        throw new DomainException('El alojamiento no existe, fue eliminado o no pertenece a esta empresa.');
    }
    if ((int) $actual['idInmueble'] !== $idInmueble
        && ((int) $actual['inmuebleEsAlojamiento'] === 1 || (int) $inmueble['esAlojamiento'] === 1)) {
        throw new DomainException('Un inmueble alquilado completo y su alojamiento son una unidad: no se pueden trasladar ni añadir alojamientos por separado.');
    }
    if ((int) $actual['idInmueble'] !== $idInmueble) {
        gestaloComprobarSinReservasParaTraslado($pdo, $idEmpresa, $idAlojamiento);
    }
}

function gestaloComprobarSinReservasParaTraslado(
    PDO $pdo, int $idEmpresa, ?int $idAlojamiento = null, ?int $idInmueble = null
): void {
    if ($idEmpresa < 1 || ($idAlojamiento === null) === ($idInmueble === null)
        || ($idAlojamiento !== null && $idAlojamiento < 1) || ($idInmueble !== null && $idInmueble < 1)) {
        throw new InvalidArgumentException('El alojamiento o inmueble indicado no es válido.');
    }
    $sql = 'SELECT 1 FROM vw_gestalo_estancias e';
    if ($idInmueble !== null) {
        $sql .= ' INNER JOIN vw_gestalo_alojamientos a ON a.idEmpresa = e.idEmpresa AND a.idAlojamiento = e.idAlojamiento
                  WHERE a.idEmpresa = ? AND a.idInmueble = ? AND a.eliminado = 0';
        $id = $idInmueble;
    } else {
        $sql .= ' WHERE e.idEmpresa = ? AND e.idAlojamiento = ?';
        $id = $idAlojamiento;
    }
    $sql .= ' LIMIT 1' . ($pdo->inTransaction() && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '');
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idEmpresa, $id]);
    if ($stmt->fetchColumn() !== false) {
        throw new DomainException('No se puede trasladar un alojamiento que ya tiene reservas, incluso si fueron canceladas o anuladas.');
    }
}

function gestaloInsertarAlojamiento(
    PDO $pdo, int $idEmpresa, int $idInmueble, string $nombre, bool $disponible, bool $habilitado,
    string $descripcion, string $tipoMoneda, string $precio
): int {
    if (!$pdo->inTransaction()) {
        throw new LogicException('La inserción de un alojamiento requiere una transacción.');
    }
    $stmt = $pdo->prepare(
        'INSERT INTO vw_gestalo_alojamientos (idEmpresa, idInmueble, nombreAlojamiento, disponible, habilitado, descripcion, tipoMoneda, precio)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$idEmpresa, $idInmueble, $nombre, $disponible ? 1 : 0, $habilitado ? 1 : 0, $descripcion, $tipoMoneda, $precio]);
    return (int) $pdo->lastInsertId();
}

function gestaloCrearAlojamiento(
    PDO $pdo,
    int $idEmpresa,
    int $idInmueble,
    string $nombre,
    bool $disponible,
    bool $habilitado,
    string $descripcion,
    string $tipoMoneda,
    string $precio
): int {
    $nombre = gestaloValidarDatosAlojamiento($idEmpresa, $idInmueble, $nombre);
    $descripcion = gestaloValidarDescripcionAlojamiento($descripcion);
    $tipoMoneda = gestaloValidarTipoMoneda($tipoMoneda);
    $precio = gestaloValidarPrecio($precio);
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);

        gestaloComprobarAsignacionAlojamiento($pdo, $idEmpresa, $idInmueble);
        $idAlojamiento = gestaloInsertarAlojamiento($pdo, $idEmpresa, $idInmueble, $nombre, $disponible, $habilitado, $descripcion, $tipoMoneda, $precio);
        $pdo->commit();
        return $idAlojamiento;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloBuscarDatosAlojamiento(PDO $pdo, int $idEmpresa, int $idAlojamiento, bool $bloquear = false): ?array
{
    $stmt = $pdo->prepare(
        'SELECT a.idAlojamiento, a.idEmpresa, a.idInmueble, a.nombreAlojamiento,
                a.disponible, a.habilitado, a.descripcion, a.tipoMoneda, a.precio, a.eliminado, i.nombreInmueble,
                i.esAlojamiento AS inmuebleEsAlojamiento
         FROM vw_gestalo_alojamientos a
         INNER JOIN vw_gestalo_inmuebles i ON i.idEmpresa = a.idEmpresa AND i.idInmueble = a.idInmueble
         WHERE a.idEmpresa = ? AND a.idAlojamiento = ? AND a.eliminado = 0 AND i.eliminado = 0'
        . ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '')
    );
    $stmt->execute([$idEmpresa, $idAlojamiento]);
    $alojamiento = $stmt->fetch(PDO::FETCH_ASSOC);
    return $alojamiento === false ? null : $alojamiento;
}

function gestaloActualizarAlojamiento(
    PDO $pdo, int $idEmpresa, int $idAlojamiento, int $idInmueble, string $nombre, bool $disponible, bool $habilitado,
    ?string $descripcion = null, ?string $tipoMoneda = null, ?string $precio = null
): void {
    $nombre = gestaloValidarDatosAlojamiento($idEmpresa, $idInmueble, $nombre);
    if ($descripcion !== null) {
        $descripcion = gestaloValidarDescripcionAlojamiento($descripcion);
    }
    if (($tipoMoneda === null) !== ($precio === null)) {
        throw new InvalidArgumentException('La moneda y el precio deben indicarse juntos.');
    }
    if ($tipoMoneda !== null) {
        $tipoMoneda = gestaloValidarTipoMoneda($tipoMoneda);
        $precio = gestaloValidarPrecio($precio);
    }
    if ($idAlojamiento < 1) {
        throw new InvalidArgumentException('El alojamiento indicado no es válido.');
    }
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        gestaloComprobarAsignacionAlojamiento($pdo, $idEmpresa, $idInmueble, $idAlojamiento);
        $actual = gestaloBuscarDatosAlojamiento($pdo, $idEmpresa, $idAlojamiento, true);
        if ($actual === null) {
            throw new DomainException('El alojamiento no existe, fue eliminado o no pertenece a esta empresa.');
        }
        gestaloComprobarNombreAlojamientoUnico($actual, $nombre);
        $stmt = $pdo->prepare(
            'UPDATE vw_gestalo_alojamientos SET idInmueble = ?, nombreAlojamiento = ?, disponible = ?, habilitado = ?,
                descripcion = COALESCE(?, descripcion), tipoMoneda = COALESCE(?, tipoMoneda), precio = COALESCE(?, precio)
             WHERE idEmpresa = ? AND idAlojamiento = ? AND eliminado = 0'
        );
        $stmt->execute([$idInmueble, $nombre, $disponible ? 1 : 0, $habilitado ? 1 : 0, $descripcion, $tipoMoneda, $precio, $idEmpresa, $idAlojamiento]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloListarEstadosAlojamientos(
    PDO $pdo, int $idEmpresa, string $nombre = '', string $inmueble = '', ?int $idInmueble = null,
    bool $incluirEliminados = false, string $estado = ''
): array
{
    if ($idEmpresa < 1 || mb_strlen($nombre, 'UTF-8') > 100 || mb_strlen($inmueble, 'UTF-8') > 100
        || ($idInmueble !== null && $idInmueble < 1)
        || !in_array($estado, ['', 'habilitado', 'deshabilitado', 'eliminado'], true)) {
        throw new InvalidArgumentException('Los filtros de alojamientos no son válidos.');
    }

    $reserva = $incluirEliminados
        ? ', EXISTS (SELECT 1 FROM vw_gestalo_estancias e WHERE e.idEmpresa = a.idEmpresa AND e.idAlojamiento = a.idAlojamiento) AS tieneReservas'
        : '';
    $sql = 'SELECT a.idAlojamiento, a.idInmueble, a.nombreAlojamiento, a.disponible, a.habilitado, a.descripcion, a.tipoMoneda, a.precio, a.eliminado,
                   i.nombreInmueble, i.eliminado AS inmuebleEliminado, i.esAlojamiento AS inmuebleEsAlojamiento' . $reserva . '
            FROM vw_gestalo_alojamientos a
            INNER JOIN vw_gestalo_inmuebles i ON i.idEmpresa = a.idEmpresa AND i.idInmueble = a.idInmueble
            WHERE a.idEmpresa = ?';
    if (!$incluirEliminados) $sql .= ' AND a.eliminado = 0 AND i.eliminado = 0';
    if ($estado === 'eliminado') {
        $sql .= ' AND (a.eliminado = 1 OR i.eliminado = 1)';
    } elseif ($estado !== '') {
        $sql .= ' AND a.eliminado = 0 AND i.eliminado = 0 AND a.habilitado = ' . ($estado === 'habilitado' ? '1' : '0');
    }
    $parametros = [$idEmpresa];
    if ($idInmueble !== null) {
        $sql .= ' AND a.idInmueble = ?';
        $parametros[] = $idInmueble;
    }
    foreach (['a.nombreAlojamiento' => trim($nombre), 'i.nombreInmueble' => trim($inmueble)] as $columna => $filtro) {
        if ($filtro !== '') {
            $sql .= " AND $columna LIKE ?";
            $parametros[] = '%' . $filtro . '%';
        }
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY i.nombreInmueble, i.idInmueble, a.nombreAlojamiento, a.idAlojamiento');
    $stmt->execute($parametros);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloCambiarHabilitadoAlojamiento(PDO $pdo, int $idEmpresa, int $idAlojamiento, bool $habilitado): void
{
    if ($idEmpresa < 1 || $idAlojamiento < 1) {
        throw new InvalidArgumentException('El alojamiento indicado no es válido.');
    }
    $estado = $habilitado ? 1 : 0;
    $stmt = $pdo->prepare(
        'UPDATE vw_gestalo_alojamientos SET habilitado = ?
         WHERE idEmpresa = ? AND idAlojamiento = ? AND eliminado = 0 AND habilitado <> ?'
    );
    $stmt->execute([$estado, $idEmpresa, $idAlojamiento, $estado]);
    if ($stmt->rowCount() === 0) {
        $stmt = $pdo->prepare('SELECT 1 FROM vw_gestalo_alojamientos WHERE idEmpresa = ? AND idAlojamiento = ? AND eliminado = 0');
        $stmt->execute([$idEmpresa, $idAlojamiento]);
        if ($stmt->fetchColumn() === false) {
            throw new DomainException('El alojamiento no existe, fue eliminado o no pertenece a esta empresa.');
        }
    }
}

function gestaloListarAlojamientos(PDO $pdo, int $idEmpresa): array
{
    $stmt = $pdo->prepare(
        'SELECT i.idInmueble, i.nombreInmueble, i.esAlojamiento, a.idAlojamiento,
                a.nombreAlojamiento, a.disponible
         FROM vw_gestalo_inmuebles i
         INNER JOIN vw_gestalo_alojamientos a
             ON a.idEmpresa = i.idEmpresa AND a.idInmueble = i.idInmueble
         WHERE i.idEmpresa = ? AND i.habilitado = 1 AND i.eliminado = 0
             AND a.habilitado = 1 AND a.eliminado = 0
         ORDER BY i.nombreInmueble, i.idInmueble, a.nombreAlojamiento, a.idAlojamiento'
    );
    $stmt->execute([$idEmpresa]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloListarAlojamientosDisponibilidad(PDO $pdo, int $idEmpresa): array
{
    $stmt = $pdo->prepare(
        'SELECT i.idInmueble, i.nombreInmueble, i.esAlojamiento, i.zonaHoraria,
                a.idAlojamiento, a.nombreAlojamiento, a.disponible, a.precio, a.tipoMoneda
         FROM vw_gestalo_inmuebles i
         INNER JOIN vw_gestalo_alojamientos a
             ON a.idEmpresa = i.idEmpresa AND a.idInmueble = i.idInmueble
         WHERE i.idEmpresa = ? AND i.habilitado = 1 AND i.eliminado = 0
             AND a.habilitado = 1 AND a.eliminado = 0
         ORDER BY i.nombreInmueble, i.idInmueble, a.nombreAlojamiento, a.idAlojamiento'
    );
    $stmt->execute([$idEmpresa]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloDisponibilidadPorAlojamiento(array $alojamientos, array $reservas, ?DateTimeImmutable $ahora = null): array
{
    $ahora ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $ingresosHoy = gestaloAlojamientosConIngresoHoy($reservas, $ahora);
    $proximos = [];
    foreach ($reservas as $reserva) {
        if (!in_array($reserva['estado'], ['reservada', 'en curso'], true)
            || (int) ($reserva['inmuebleEliminado'] ?? 0) === 1
            || (int) ($reserva['alojamientoEliminado'] ?? 0) === 1) {
            continue;
        }
        $fecha = $reserva['estado'] === 'reservada' ? $reserva['previstoCheckIn'] : $reserva['checkIn'];
        $local = gestaloFechaReservaLocal($fecha, $reserva['zonaHoraria'], 'Y-m-d');
        if ($local === null) {
            throw new DomainException('Una reserva activa no tiene ingreso válido.');
        }
        $hoy = $ahora->setTimezone(new DateTimeZone($reserva['zonaHoraria']))->format('Y-m-d');
        $id = (int) $reserva['idAlojamiento'];
        if ($local > $hoy && (!isset($proximos[$id]) || $local < $proximos[$id])) {
            $proximos[$id] = $local;
        }
    }
    gestaloAlojamientosUnicosMenu($alojamientos);
    $resultado = [];
    foreach ($alojamientos as $alojamiento) {
        $disponible = (string) $alojamiento['disponible'];
        if (!in_array($disponible, ['0', '1'], true)) {
            throw new UnexpectedValueException('Disponibilidad de alojamiento no válida.');
        }
        $id = (int) $alojamiento['idAlojamiento'];
        if ($disponible !== '1' || isset($ingresosHoy[$id])) continue;
        $proximo = $proximos[$id] ?? null;
        $hoy = $ahora->setTimezone(new DateTimeZone($alojamiento['zonaHoraria']))->format('Y-m-d');
        $alojamiento['proximoIngreso'] = $proximo;
        $alojamiento['diasHastaIngreso'] = $proximo === null ? null
            : (int) (new DateTimeImmutable($hoy))->diff(new DateTimeImmutable($proximo))->format('%a');
        $resultado[(int) $alojamiento['idInmueble']][] = $alojamiento;
    }
    return $resultado;
}

function gestaloAlojamientosUnicosMenu(array $alojamientos): array
{
    $unicos = [];
    foreach ($alojamientos as $alojamiento) {
        if ((int) $alojamiento['esAlojamiento'] !== 1) {
            continue;
        }
        $id = (int) $alojamiento['idInmueble'];
        if (isset($unicos[$id])) {
            throw new UnexpectedValueException('Un inmueble tiene varios alojamientos únicos habilitados.');
        }
        $unicos[$id] = (int) $alojamiento['idAlojamiento'];
    }
    return $unicos;
}

function gestaloAccesoAlojamientoMenu(array $alojamiento, ?int $idEmpresa = null): array
{
    $idAlojamiento = (int) $alojamiento['idAlojamiento'];
    return [
        $alojamiento['nombreAlojamiento'], null,
        '../Modulos/GESTALO/Nucleo/calendario.php?id=' . $idAlojamiento
            . ($idEmpresa !== null ? '&empresa=' . $idEmpresa : ''),
        'alojamiento-' . $idAlojamiento, GESTALO_ICONO_CALENDARIO,
    ];
}

function gestaloDesplazarMesesCalendario(DateTimeImmutable $fecha, int $meses): DateTimeImmutable
{
    $dia = (int) $fecha->format('j');
    $mes = $fecha->modify('first day of this month')->modify(($meses >= 0 ? '+' : '') . $meses . ' months');
    return $mes->setDate((int) $mes->format('Y'), (int) $mes->format('n'), min($dia, (int) $mes->format('t')));
}

function gestaloPeriodosReserva(bool $pendiente): array
{
    return $pendiente
        ? ['anteriores' => 'Anteriores', 'hoy' => 'Hoy', 'manana' => 'Mañana', 'semana' => 'En 7 días',
            'mes' => 'En 1 mes', 'anio' => 'En 1 año', 'futuro' => 'Más adelante']
        : ['futuras' => 'Futuras', 'hoy' => 'Hoy', 'ayer' => 'Ayer', 'semana' => 'Hace 7 días',
            'mes' => 'Hace 1 mes', 'anio' => 'Hace 1 año', 'pasado' => 'Más atrás'];
}

function gestaloPeriodoReserva(array $reserva, ?DateTimeImmutable $ahora = null): array
{
    $ahora ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $pendiente = $reserva['estado'] === 'reservada';
    $fechaUtc = $pendiente ? $reserva['previstoCheckIn'] : $reserva['checkIn'];
    $zona = $reserva['zonaHoraria'];
    $fechaLocal = gestaloFechaReservaLocal($fechaUtc, $zona, 'Y-m-d H:i:s');
    if ($fechaLocal === null || (int) ($reserva['idAlojamiento'] ?? 0) < 1
        || (int) ($reserva['idInmueble'] ?? 0) < 1) {
        throw new DomainException('Una reserva activa no tiene ingreso o alojamiento válido.');
    }
    $hoy = $ahora->setTimezone(new DateTimeZone($zona))->setTime(12, 0);
    $dia = substr($fechaLocal, 0, 10);
    $fechaHoy = $hoy->format('Y-m-d');
    if ($dia === $fechaHoy) {
        $periodo = 'hoy';
    } elseif ($pendiente && $dia < $fechaHoy) {
        $periodo = 'anteriores';
    } elseif (!$pendiente && $dia > $fechaHoy) {
        $periodo = 'futuras';
    } else {
        $direccion = $pendiente ? 1 : -1;
        $dentro = static fn(string $fecha, string $limite): bool => $pendiente ? $fecha <= $limite : $fecha >= $limite;
        if ($dia === $hoy->modify(($direccion > 0 ? '+' : '-') . '1 day')->format('Y-m-d')) {
            $periodo = $pendiente ? 'manana' : 'ayer';
        } elseif ($dentro($dia, $hoy->modify(($direccion > 0 ? '+' : '-') . '7 days')->format('Y-m-d'))) {
            $periodo = 'semana';
        } elseif ($dentro($dia, gestaloDesplazarMesesCalendario($hoy, $direccion)->format('Y-m-d'))) {
            $periodo = 'mes';
        } elseif ($dentro($dia, gestaloDesplazarMesesCalendario($hoy, $direccion * 12)->format('Y-m-d'))) {
            $periodo = 'anio';
        } else {
            $periodo = $pendiente ? 'futuro' : 'pasado';
        }
    }
    return [$periodo, $fechaLocal];
}

function gestaloMenuReservas(array $reservas, ?int $idEmpresa = null, ?DateTimeImmutable $ahora = null): array
{
    $ahora ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $categorias = [
        'pendiente' => ['Por confirmar', gestaloPeriodosReserva(true)],
        'confirmada' => ['En curso', gestaloPeriodosReserva(false)],
    ];
    $grupos = [];
    foreach ($reservas as $reserva) {
        if (!in_array($reserva['estado'], ['reservada', 'en curso'], true)
            || (int) ($reserva['inmuebleEliminado'] ?? 0) === 1
            || (int) ($reserva['alojamientoEliminado'] ?? 0) === 1) continue;
        $pendiente = $reserva['estado'] === 'reservada';
        $tipo = $pendiente ? 'pendiente' : 'confirmada';
        [$periodo, $fechaLocal] = gestaloPeriodoReserva($reserva, $ahora);
        $idAlojamiento = (int) $reserva['idAlojamiento'];
        $idEstancia = (int) $reserva['idEstancia'];
        $huesped = trim($reserva['nombres'] . ' ' . $reserva['apellidos']) ?: 'Huésped no disponible';
        $ruta = $pendiente ? 'Confirmar/confirmar.php' : 'Modificar/modificar.php';
        $grupos[$tipo][$periodo][$idAlojamiento]['nombre'] =
            $reserva['nombreAlojamiento'] . ' · ' . $reserva['nombreInmueble'];
        $grupos[$tipo][$periodo][$idAlojamiento]['reservas'][] = [
            $huesped . ' · ' . substr($fechaLocal, 0, 16) . ' (' . ($pendiente ? 'Por confirmar' : 'Confirmada') . ')',
            null, '../Modulos/GESTALO/Configuracion/Reservas/' . $ruta . '?idEstancia=' . $idEstancia
                . ($idEmpresa !== null ? '&empresa=' . $idEmpresa : ''),
            'reserva-' . $tipo . '-' . $idEstancia, GESTALO_ICONO_CALENDARIO,
        ];
    }
    $resultado = [];
    foreach ($categorias as $tipo => [$titulo, $periodos]) {
        $listaPeriodos = [];
        foreach ($periodos as $periodo => $etiqueta) {
            $alojamientos = [];
            foreach ($grupos[$tipo][$periodo] ?? [] as $idAlojamiento => $grupo) {
                $alojamientos[] = [
                    $grupo['nombre'], $grupo['reservas'], null, 'alojamiento-' . $idAlojamiento,
                    GESTALO_ICONO_INMUEBLE, '', 'gestalo-reservas-' . $tipo . '-' . $periodo . '-' . $idAlojamiento,
                ];
            }
            if ($alojamientos !== []) {
                $listaPeriodos[] = [
                    $etiqueta, $alojamientos, null, $periodo, GESTALO_ICONO_CALENDARIO,
                    '', 'gestalo-periodo-' . $tipo . '-' . $periodo,
                ];
            }
        }
        if ($listaPeriodos !== []) {
            $resultado[] = [$titulo, $listaPeriodos, null, $tipo, GESTALO_ICONO_CALENDARIO,
                '', 'gestalo-estado-reserva-' . $tipo];
        }
    }
    return $resultado;
}

function gestaloInmueblesMenu(array $inmuebles, ?int $idEmpresa = null, array $alojamientos = []): array
{
    $alojamientosUnicos = gestaloAlojamientosUnicosMenu($alojamientos);
    $accesos = [];
    foreach ($alojamientos as $alojamiento) {
        if ((int) $alojamiento['esAlojamiento'] !== 1) {
            $accesos[(int) $alojamiento['idInmueble']][] = gestaloAccesoAlojamientoMenu($alojamiento, $idEmpresa);
        }
    }
    $itemsInmuebles = [];
    $itemsAlojamientos = [];
    foreach ($inmuebles as $inmueble) {
        if ((int) $inmueble['habilitado'] !== 1) {
            continue;
        }
        $idInmueble = (int) $inmueble['idInmueble'];
        if ((int) $inmueble['esAlojamiento'] !== 1) {
            $itemsInmuebles[] = [
                $inmueble['nombreInmueble'], $accesos[$idInmueble] ?? [], null,
                'inmueble-' . $idInmueble, GESTALO_ICONO_INMUEBLE,
                'No hay alojamientos habilitados.', 'gestalo-inmueble-' . $idInmueble,
            ];
            continue;
        }
        $idUnico = $alojamientosUnicos[$idInmueble] ?? null;
        $ruta = $idUnico !== null
            ? 'calendario.php?id=' . $idUnico
            : 'inmueble.php?id=' . $idInmueble;
        $itemsAlojamientos[] = [
            $inmueble['nombreInmueble'], null,
            '../Modulos/GESTALO/Nucleo/' . $ruta . ($idEmpresa !== null ? '&empresa=' . $idEmpresa : ''),
            'inmueble-' . $idInmueble, GESTALO_ICONO_INMUEBLE,
        ];
    }
    $items = $itemsInmuebles;
    if ($itemsInmuebles !== [] && $itemsAlojamientos !== []) {
        $items[] = '-';
    }
    array_push($items, ...$itemsAlojamientos);
    return $items;
}

function gestaloAlojamientosConIngresoHoy(array $reservas, ?DateTimeImmutable $ahora = null): array
{
    $ahora ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $ingresos = [];
    foreach ($reservas as $reserva) {
        if (!in_array($reserva['estado'], ['reservada', 'en curso', 'finalizada'], true)
            || (int) ($reserva['inmuebleEliminado'] ?? 0) === 1
            || (int) ($reserva['alojamientoEliminado'] ?? 0) === 1) {
            continue;
        }
        $idAlojamiento = (int) ($reserva['idAlojamiento'] ?? 0);
        $fechaUtc = $reserva['estado'] === 'reservada' ? $reserva['previstoCheckIn'] : $reserva['checkIn'];
        $zona = $reserva['zonaHoraria'];
        $fechaLocal = gestaloFechaReservaLocal($fechaUtc, $zona, 'Y-m-d');
        if ($idAlojamiento < 1 || $fechaLocal === null) {
            throw new DomainException('Una reserva no tiene ingreso o alojamiento válido.');
        }
        if ($fechaLocal === $ahora->setTimezone(new DateTimeZone($zona))->format('Y-m-d')) {
            $ingresos[$idAlojamiento] = true;
        }
    }
    return $ingresos;
}

function gestaloListasMenu(array $alojamientos, ?int $idEmpresa, array $ingresosHoy): array
{
    gestaloAlojamientosUnicosMenu($alojamientos);
    $grupos = ['disponibles' => [], 'ocupados' => []];
    foreach ($alojamientos as $alojamiento) {
        $disponible = (string) $alojamiento['disponible'];
        if ($disponible !== '0' && $disponible !== '1') {
            throw new UnexpectedValueException('Disponibilidad de alojamiento no valida.');
        }
        $idInmueble = (int) $alojamiento['idInmueble'];
        $idAlojamiento = (int) $alojamiento['idAlojamiento'];
        $tipo = $disponible === '1' && !isset($ingresosHoy[$idAlojamiento]) ? 'disponibles' : 'ocupados';
        if ((int) $alojamiento['esAlojamiento'] === 1) {
            if (isset($grupos[$tipo][$idInmueble])) {
                throw new UnexpectedValueException('Un inmueble tiene varios alojamientos únicos habilitados.');
            }
            $grupos[$tipo][$idInmueble] = [
                $alojamiento['nombreInmueble'], null,
                '../Modulos/GESTALO/Nucleo/calendario.php?id=' . $idAlojamiento
                    . ($idEmpresa !== null ? '&empresa=' . $idEmpresa : ''),
                'inmueble-' . $idInmueble, GESTALO_ICONO_CALENDARIO,
            ];
            continue;
        }
        if (!isset($grupos[$tipo][$idInmueble])) {
            $grupos[$tipo][$idInmueble] = [
                $alojamiento['nombreInmueble'], [], null, 'inmueble-' . $idInmueble, GESTALO_ICONO_INMUEBLE,
            ];
        }
        $grupos[$tipo][$idInmueble][1][] = gestaloAccesoAlojamientoMenu($alojamiento, $idEmpresa);
    }

    return [
        'disponibles' => array_values($grupos['disponibles']),
        'ocupados' => array_values($grupos['ocupados']),
    ];
}

function gestaloBuscarAlojamiento(PDO $pdo, int $idEmpresa, int $idAlojamiento): ?array
{
    $stmt = $pdo->prepare(
        'SELECT a.idAlojamiento, a.nombreAlojamiento, a.disponible, a.precio, a.tipoMoneda,
                i.nombreInmueble, i.zonaHoraria, i.horaEntrada, i.horaSalida
         FROM vw_gestalo_alojamientos a
         INNER JOIN vw_gestalo_inmuebles i
             ON i.idEmpresa = a.idEmpresa AND i.idInmueble = a.idInmueble
         WHERE a.idEmpresa = ? AND a.idAlojamiento = ?
             AND a.habilitado = 1 AND a.eliminado = 0
             AND i.habilitado = 1 AND i.eliminado = 0'
    );
    $stmt->execute([$idEmpresa, $idAlojamiento]);
    $alojamiento = $stmt->fetch(PDO::FETCH_ASSOC);
    return $alojamiento === false ? null : $alojamiento;
}

function gestaloReservasCalendario(PDO $pdo, int $idEmpresa, int $idAlojamiento, DateTimeZone $zona): array
{
    $stmt = $pdo->prepare(
        "SELECT previstoCheckIn, previstoCheckOut, checkIn, checkOut, estado
         FROM vw_gestalo_estancias
         WHERE idEmpresa = ? AND idAlojamiento = ? AND estado IN ('reservada', 'en curso')
         ORDER BY checkIn, idEstancia"
    );
    $stmt->execute([$idEmpresa, $idAlojamiento]);
    $utc = new DateTimeZone('UTC');
    $reservas = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $reserva) {
        $entrada = $reserva['estado'] === 'reservada'
            ? $reserva['previstoCheckIn']
            : $reserva['checkIn'];
        $salida = $reserva['estado'] === 'reservada' ? $reserva['previstoCheckOut'] : null;
        if (!is_string($entrada) || ($reserva['estado'] === 'reservada' && !is_string($salida))) {
            throw new UnexpectedValueException('Una reserva activa no tiene fechas completas.');
        }
        $inicio = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $entrada, $utc);
        $fin = $salida === null ? null : DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $salida, $utc);
        if ($inicio === false || $fin === false
            || $inicio->format('Y-m-d H:i:s') !== $entrada
            || ($fin !== null && ($fin->format('Y-m-d H:i:s') !== $salida || $fin <= $inicio))) {
            throw new UnexpectedValueException('Una reserva activa tiene fechas invalidas.');
        }
        $diaInicio = $inicio->setTimezone($zona)->format('Y-m-d');
        $diaFin = $fin?->setTimezone($zona)->format('Y-m-d');
        $reservas[] = [
            'inicio' => $diaInicio, 'fin' => $diaFin,
            'inicioUTC' => $inicio->getTimestamp(), 'finUTC' => $fin?->getTimestamp(),
        ];
    }
    return $reservas;
}

function gestaloTelefonoInternacionalDigitos(?string $telefono): ?string
{
    $telefono = trim($telefono ?? '');
    if (!preg_match('/\A\+[1-9][0-9 ().-]*\z/', $telefono)) {
        return null;
    }
    $digitos = preg_replace('/[^0-9]/', '', $telefono);
    if (!is_string($digitos) || !preg_match('/\A[1-9][0-9]{7,14}\z/', $digitos)) {
        return null;
    }
    $autoload = __DIR__ . '/vendor/autoload.php';
    if (!is_file($autoload)) {
        throw new RuntimeException('Falta instalar las dependencias de GESTALO con Composer.');
    }
    require_once $autoload;
    $util = \libphonenumber\PhoneNumberUtil::getInstance();
    try {
        $numero = $util->parse($telefono, null);
    } catch (\libphonenumber\NumberParseException $e) {
        return null;
    }
    $regiones = $util->getRegionCodesForCountryCode($numero->getCountryCode());
    return $regiones !== [] && $regiones !== ['001'] ? $digitos : null;
}

function gestaloValidarDatosHuesped(
    int $idEmpresa,
    string $nombres,
    string $apellidos,
    string $tipoDocumento,
    string $numeroDocumento,
    ?string $fechaNacimiento,
    ?string $nacionalidad,
    ?string $telefono,
    ?string $correo,
    ?string $direccion,
    ?string $tipoAnterior = null,
    ?string $nacionalidadAnterior = null,
    string $entidad = 'huésped'
): array {
    $nombres = trim($nombres);
    $apellidos = trim($apellidos);
    $tipoDocumento = gestaloValidarTipoDocumento($tipoDocumento, $tipoAnterior);
    $numeroDocumento = trim($numeroDocumento);
    $nacionalidad = gestaloValidarNacionalidad($nacionalidad, $nacionalidadAnterior);
    $telefono = $telefono === null ? null : trim($telefono);
    $correo = $correo === null ? null : trim($correo);
    $direccion = $direccion === null ? null : trim($direccion);

    if ($idEmpresa < 1 || $nombres === '' || mb_strlen($nombres, 'UTF-8') > 100
        || $apellidos === '' || mb_strlen($apellidos, 'UTF-8') > 100
        || $numeroDocumento === '' || mb_strlen($numeroDocumento, 'UTF-8') > 30) {
        throw new InvalidArgumentException('Completa los datos obligatorios del ' . $entidad . ' con valores válidos.');
    }
    if ($fechaNacimiento !== null && $fechaNacimiento !== '') {
        $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $fechaNacimiento);
        $errores = DateTimeImmutable::getLastErrors();
        if ($fecha === false || ($errores !== false && ($errores['warning_count'] > 0 || $errores['error_count'] > 0))
            || $fecha->format('Y-m-d') !== $fechaNacimiento) {
            throw new InvalidArgumentException('La fecha de nacimiento no es válida.');
        }
    } else {
        $fechaNacimiento = null;
    }
    if ($telefono !== null && mb_strlen($telefono, 'UTF-8') > 30) {
        throw new InvalidArgumentException('El teléfono no puede superar los 30 caracteres.');
    }
    if ($entidad === 'huésped' && $telefono !== null && $telefono !== ''
        && gestaloTelefonoInternacionalDigitos($telefono) === null) {
        throw new InvalidArgumentException('Indica el teléfono con + y código de país, por ejemplo +51 999 123 456.');
    }
    if ($correo !== null && $correo !== '' && (mb_strlen($correo, 'UTF-8') > 254 || filter_var($correo, FILTER_VALIDATE_EMAIL) === false)) {
        throw new InvalidArgumentException('El correo electrónico no es válido.');
    }
    if ($correo === '') {
        $correo = null;
    }
    if ($direccion !== null && mb_strlen($direccion, 'UTF-8') > 255) {
        throw new InvalidArgumentException('La dirección no puede superar los 255 caracteres.');
    }
    if ($telefono === '') {
        $telefono = null;
    }
    if ($direccion === '') {
        $direccion = null;
    }

    return [
        'nombres' => $nombres,
        'apellidos' => $apellidos,
        'tipoDocumento' => $tipoDocumento,
        'numeroDocumento' => $numeroDocumento,
        'fechaNacimiento' => $fechaNacimiento,
        'nacionalidad' => $nacionalidad,
        'telefono' => $telefono,
        'correo' => $correo,
        'direccion' => $direccion,
    ];
}

function gestaloComprobarCorreoPersonalUnico(PDO $pdo, int $idEmpresa, ?string $correo, ?int $idExcluir = null): void
{
    if ($correo === null || $correo === '') {
        return;
    }
    $sql = 'SELECT idPersonal FROM vw_gestalo_personal WHERE idEmpresa = ? AND correo = ?';
    $parametros = [$idEmpresa, $correo];
    if ($idExcluir !== null) {
        $sql .= ' AND idPersonal <> ?';
        $parametros[] = $idExcluir;
    }
    $stmt = $pdo->prepare($sql . ' LIMIT 1');
    $stmt->execute($parametros);
    if ($stmt->fetchColumn() !== false) {
        throw new DomainException('Ese correo ya está asociado a otra persona de esta empresa.');
    }
}

function gestaloGenerarClaveTemporalAleatoria(int $longitud = 18): string
{
    if ($longitud < 12 || $longitud > 72) {
        throw new InvalidArgumentException('La longitud de la contraseña temporal no es válida.');
    }
    $grupos = [
        'abcdefghijkmnpqrstuvwxyz',
        'ABCDEFGHJKLMNPQRSTUVWXYZ',
        '23456789',
        '!@$%&*-_',
    ];
    $todos = implode('', $grupos);
    $caracteres = [];
    foreach ($grupos as $grupo) {
        $caracteres[] = $grupo[random_int(0, strlen($grupo) - 1)];
    }
    while (count($caracteres) < $longitud) {
        $caracteres[] = $todos[random_int(0, strlen($todos) - 1)];
    }
    for ($i = count($caracteres) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        [$caracteres[$i], $caracteres[$j]] = [$caracteres[$j], $caracteres[$i]];
    }
    return implode('', $caracteres);
}

function gestaloCrearPersonal(PDO $pdo, int $idEmpresa, array $datos, ?array &$accesoCreado = null): int
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        gestaloComprobarCorreoPersonalUnico($pdo, $idEmpresa, $datos['correo']);
        $stmt = $pdo->prepare(
            'INSERT INTO vw_gestalo_personal
             (idEmpresa, nombres, apellidos, tipoDocumento, numeroDocumento,
              fechaNacimiento, nacionalidad, telefono, correo, direccion)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $idEmpresa, $datos['nombres'], $datos['apellidos'], $datos['tipoDocumento'],
            $datos['numeroDocumento'], $datos['fechaNacimiento'], $datos['nacionalidad'],
            $datos['telefono'], $datos['correo'], $datos['direccion'],
        ]);
        $idPersonal = (int) $pdo->lastInsertId();
        $accesoCreado = null;
        if (is_string($datos['correo']) && filter_var($datos['correo'], FILTER_VALIDATE_EMAIL) !== false) {
            $claveTemporal = gestaloGenerarClaveTemporalAleatoria();
            $hash = password_hash($claveTemporal, PASSWORD_DEFAULT);
            if (!is_string($hash)) {
                throw new RuntimeException('No se pudo proteger la contraseña temporal.');
            }
            $actualizar = $pdo->prepare(
                'UPDATE vw_gestalo_personal_acceso
                 SET pwd = ?, debeCambiarPwd = 1
                 WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 0'
            );
            $actualizar->execute([$hash, $idEmpresa, $idPersonal]);
            if ($actualizar->rowCount() !== 1) {
                throw new DomainException('No se pudo activar el acceso temporal del personal.');
            }
            $accesoCreado = ['clave' => $claveTemporal];
        }
        $pdo->commit();
        return $idPersonal;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloListarPersonal(
    PDO $pdo, int $idEmpresa, string $buscar = '', string $documento = '',
    bool $incluirEliminados = false, string $estado = '', bool $incluirCorreo = false
): array
{
    if ($idEmpresa < 1 || mb_strlen($buscar, 'UTF-8') > 100 || mb_strlen($documento, 'UTF-8') > 30
        || !in_array($estado, ['', 'habilitado', 'inhabilitado', 'eliminado'], true)) {
        throw new InvalidArgumentException('Los filtros de personal no son válidos.');
    }
    $sql = 'SELECT idPersonal, nombres, apellidos, tipoDocumento, numeroDocumento, habilitado, eliminado'
            . ($incluirCorreo ? ', correo' : '') . '
            FROM vw_gestalo_personal WHERE idEmpresa = ?';
    if (!$incluirEliminados || $estado === 'habilitado' || $estado === 'inhabilitado') {
        $sql .= ' AND eliminado = 0';
    } elseif ($estado === 'eliminado') {
        $sql .= ' AND eliminado = 1';
    }
    if ($estado === 'habilitado' || $estado === 'inhabilitado') {
        $sql .= ' AND habilitado = ' . ($estado === 'habilitado' ? '1' : '0');
    }
    $parametros = [$idEmpresa];
    if ($buscar !== '') {
        $sql .= ' AND (nombres LIKE ? OR apellidos LIKE ?)';
        $parametros[] = '%' . $buscar . '%';
        $parametros[] = '%' . $buscar . '%';
    }
    if ($documento !== '') {
        $sql .= ' AND numeroDocumento LIKE ?';
        $parametros[] = '%' . $documento . '%';
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY apellidos, nombres, idPersonal');
    $stmt->execute($parametros);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloListarSituacionPersonal(PDO $pdo, int $idEmpresa, string $buscar = '', string $estado = ''): array
{
    if ($idEmpresa < 1 || mb_strlen($buscar, 'UTF-8') > 100
        || !in_array($estado, ['', 'ausente', 'en_turno', 'ocupado', 'sin_asignar', 'inhabilitado'], true)) {
        throw new InvalidArgumentException('Los filtros de situación del personal no son válidos.');
    }
    $hoy = gmdate('Y-m-d');
    $sql = 'SELECT p.idPersonal, p.nombres, p.apellidos, p.tipoDocumento, p.numeroDocumento,
                   p.habilitado,
                   COUNT(DISTINCT t.idTarea) AS tareasActivas,
                   EXISTS (SELECT 1 FROM vw_gestalo_personal_faltas f
                     WHERE f.idEmpresa = p.idEmpresa AND f.idPersonal = p.idPersonal AND f.eliminado = 0
                       AND f.fechaInicio <= ? AND f.fechaFin >= ?) AS faltaVigente,
                   COUNT(DISTINCT CASE WHEN v.estado = \'aprobada\' AND v.eliminado = 0
                                           AND v.fechaInicio <= ? AND v.fechaFin >= ?
                                      THEN v.idVacacion END) AS vacacionesVigentes,
                   COUNT(DISTINCT CASE WHEN tr.eliminado = 0
                                           AND tr.estado IN (\'pendiente\', \'en curso\')
                                           AND tr.inicio <= ? AND tr.fin >= ?
                                      THEN tr.idTurno END) AS turnosActuales
            FROM vw_gestalo_personal p
            LEFT JOIN vw_gestalo_personal_tarea t
              ON t.idEmpresa = p.idEmpresa
             AND t.idPersonal = p.idPersonal
             AND t.eliminado = 0
             AND t.estado IN (\'pendiente\', \'en proceso\')
            LEFT JOIN vw_gestalo_personal_vacaciones v
              ON v.idEmpresa = p.idEmpresa
             AND v.idPersonal = p.idPersonal
            LEFT JOIN vw_gestalo_personal_turnos tr
              ON tr.idEmpresa = p.idEmpresa
             AND tr.idPersonal = p.idPersonal
            WHERE p.idEmpresa = ? AND p.eliminado = 0';
    $ahora = gmdate('Y-m-d H:i:s') . '.000000';
    $parametros = [$hoy, $hoy, $hoy, $hoy, $ahora, $ahora, $idEmpresa];
    if ($buscar !== '') {
        $sql .= ' AND (p.nombres LIKE ? OR p.apellidos LIKE ? OR p.numeroDocumento LIKE ?)';
        $parametros[] = '%' . $buscar . '%';
        $parametros[] = '%' . $buscar . '%';
        $parametros[] = '%' . $buscar . '%';
    }
    $sql .= ' GROUP BY p.idPersonal, p.nombres, p.apellidos, p.tipoDocumento,
                     p.numeroDocumento, p.habilitado';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    $personal = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($personal as &$persona) {
        $tareas = (int) $persona['tareasActivas'];
        $vacaciones = (int) $persona['vacacionesVigentes'] > 0;
        $falta = (int) $persona['faltaVigente'] > 0;
        $ausente = $vacaciones || $falta;
        $enTurno = (int) $persona['turnosActuales'] > 0;
        $habilitado = (int) $persona['habilitado'] === 1;
        $persona['situacion'] = !$habilitado ? 'inhabilitado'
            : ($ausente ? 'ausente' : ($enTurno ? 'en_turno' : ($tareas > 0 ? 'ocupado' : 'sin_asignar')));
        $persona['tareasActivas'] = (string) $tareas;
        $persona['vacacionesVigentes'] = (string) ($vacaciones ? 1 : 0);
        $persona['faltaVigente'] = (string) ($falta ? 1 : 0);
        $persona['turnosActuales'] = (string) ($enTurno ? 1 : 0);
        $persona['habilitado'] = (string) $persona['habilitado'];
    }
    unset($persona);
    if ($estado !== '') {
        $personal = array_values(array_filter(
            $personal,
            static fn(array $persona): bool => $persona['situacion'] === $estado
        ));
    }
    usort($personal, static function (array $a, array $b): int {
        $orden = ['ausente' => 0, 'en_turno' => 1, 'ocupado' => 2, 'sin_asignar' => 3, 'inhabilitado' => 4];
        $comparacion = $orden[$a['situacion']] <=> $orden[$b['situacion']];
        return $comparacion !== 0 ? $comparacion
            : strcasecmp($a['apellidos'] . ' ' . $a['nombres'], $b['apellidos'] . ' ' . $b['nombres']);
    });
    return $personal;
}

function gestaloListarHistorialPersonal(
    PDO $pdo,
    int $idEmpresa,
    string $pestana = 'personal',
    string $buscar = '',
    string $desde = '',
    string $hasta = ''
): array {
    if ($idEmpresa < 1
        || !in_array($pestana, ['personal', 'tareas', 'vacaciones', 'turnos', 'faltas'], true)
        || mb_strlen($buscar, 'UTF-8') > 100
        || ($desde !== '' && !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $desde))
        || ($hasta !== '' && !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $hasta))) {
        throw new InvalidArgumentException('Los filtros del historial no son válidos.');
    }
    $entidad = [
        'personal' => 'personal',
        'tareas' => 'personal_tarea',
        'vacaciones' => 'personal_vacaciones',
        'turnos' => 'personal_turnos',
        'faltas' => 'personal_faltas',
    ][$pestana];
    $sql = 'SELECT idLog, idEmpresa, entidad, operacion, fecha, datosAnteriores, datosNuevos
            FROM logs_gestalo
            WHERE idEmpresa = ? AND entidad = ?';
    $parametros = [$idEmpresa, $entidad];
    if ($desde !== '') {
        $sql .= ' AND fecha >= ?';
        $parametros[] = $desde . ' 00:00:00.000000';
    }
    if ($hasta !== '') {
        $sql .= ' AND fecha <= ?';
        $parametros[] = $hasta . ' 23:59:59.999999';
    }
    if ($buscar !== '') {
        $sql .= ' AND (CAST(datosAnteriores AS CHAR) LIKE ? OR CAST(datosNuevos AS CHAR) LIKE ?)';
        $parametros[] = '%' . $buscar . '%';
        $parametros[] = '%' . $buscar . '%';
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY fecha DESC, idLog DESC');
    $stmt->execute($parametros);
    $historial = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($historial as &$registro) {
        $registro['idLog'] = (string) $registro['idLog'];
        $registro['datosAnteriores'] = json_decode((string) ($registro['datosAnteriores'] ?? ''), true);
        $registro['datosNuevos'] = json_decode((string) ($registro['datosNuevos'] ?? ''), true);
    }
    unset($registro);
    return $historial;
}

function gestaloBuscarPersonal(PDO $pdo, int $idEmpresa, int $idPersonal, bool $bloquear = false): ?array
{
    if ($idEmpresa < 1 || $idPersonal < 1) {
        throw new InvalidArgumentException('El personal indicado no es válido.');
    }
    $sql = 'SELECT nombres, apellidos, tipoDocumento, numeroDocumento, habilitado
            FROM vw_gestalo_personal WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 0';
    if ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idEmpresa, $idPersonal]);
    $personal = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($personal === false) {
        return null;
    }
    $personal['habilitado'] = (string) $personal['habilitado'];
    return $personal;
}

function gestaloBuscarDatosPersonal(PDO $pdo, int $idEmpresa, int $idPersonal, bool $bloquear = false): ?array
{
    if ($idEmpresa < 1 || $idPersonal < 1) {
        throw new InvalidArgumentException('El personal indicado no es válido.');
    }
    $sql = 'SELECT nombres, apellidos, tipoDocumento, numeroDocumento, fechaNacimiento,
                   nacionalidad, telefono, correo, direccion
            FROM vw_gestalo_personal WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 0';
    if ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idEmpresa, $idPersonal]);
    $personal = $stmt->fetch(PDO::FETCH_ASSOC);
    return $personal === false ? null : $personal;
}

function gestaloActualizarPersonal(PDO $pdo, int $idEmpresa, int $idPersonal, array $datos, array $confirmado): bool
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarDatosPersonal($pdo, $idEmpresa, $idPersonal, true);
        if ($actual === null || $actual !== $confirmado) {
            throw new DomainException('El personal cambió o ya no está disponible. Revisa y solicita nuevamente la acción.');
        }
        $validados = gestaloValidarDatosHuesped(
            $idEmpresa, $datos['nombres'], $datos['apellidos'], $datos['tipoDocumento'],
            $datos['numeroDocumento'], $datos['fechaNacimiento'], $datos['nacionalidad'],
            $datos['telefono'], $datos['correo'], $datos['direccion'],
            $actual['tipoDocumento'], $actual['nacionalidad'], 'personal'
        );
        gestaloComprobarCorreoPersonalUnico($pdo, $idEmpresa, $validados['correo'], $idPersonal);
        if ($validados['correo'] === null && $actual['correo'] !== null) {
            $solicitudes = $pdo->prepare(
                'SELECT COUNT(*) FROM vw_gestalo_solicitudes_inventario
                 WHERE idEmpresa = ? AND correoSolicitante = ?'
            );
            $solicitudes->execute([$idEmpresa, $actual['correo']]);
            if ((int) $solicitudes->fetchColumn() > 0) {
                throw new DomainException('No se puede quitar el correo porque conserva solicitudes vinculadas.');
            }
        }
        if ($actual !== $validados) {
            $stmt = $pdo->prepare(
                'UPDATE vw_gestalo_personal
                 SET nombres = ?, apellidos = ?, tipoDocumento = ?, numeroDocumento = ?,
                     fechaNacimiento = ?, nacionalidad = ?, telefono = ?, correo = ?, direccion = ?
                 WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 0'
            );
            $stmt->execute([
                $validados['nombres'], $validados['apellidos'], $validados['tipoDocumento'],
                $validados['numeroDocumento'], $validados['fechaNacimiento'], $validados['nacionalidad'],
                $validados['telefono'], $validados['correo'], $validados['direccion'], $idEmpresa, $idPersonal,
            ]);
        }
        $pdo->commit();
        return $actual !== $validados;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloCambiarHabilitadoPersonal(PDO $pdo, int $idEmpresa, int $idPersonal, bool $habilitado, array $confirmado): bool
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarPersonal($pdo, $idEmpresa, $idPersonal, true);
        if ($actual === null || $actual !== $confirmado) {
            throw new DomainException('El personal cambió o ya no está disponible. Revisa y solicita nuevamente la acción.');
        }
        $estado = $habilitado ? '1' : '0';
        if ($actual['habilitado'] !== $estado) {
            $stmt = $pdo->prepare(
                'UPDATE vw_gestalo_personal SET habilitado = ? WHERE idEmpresa = ? AND idPersonal = ? AND eliminado = 0'
            );
            $stmt->execute([$estado, $idEmpresa, $idPersonal]);
        }
        $pdo->commit();
        return $actual['habilitado'] !== $estado;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloListarHuespedes(PDO $pdo, int $idEmpresa, string $buscar = '', string $documento = '', string $estado = ''): array
{
    if ($idEmpresa < 1 || mb_strlen($buscar, 'UTF-8') > 100 || mb_strlen($documento, 'UTF-8') > 30
        || !in_array($estado, ['', 'vetado', 'permitido'], true)) {
        throw new InvalidArgumentException('Los filtros de huéspedes no son válidos.');
    }
    $sql = 'SELECT idHuesped, idEmpresa, nombres, apellidos, tipoDocumento, numeroDocumento,
                   fechaNacimiento, nacionalidad, telefono, correo, direccion, vetado
            FROM vw_gestalo_huespedes
            WHERE idEmpresa = ?';
    $parametros = [$idEmpresa];
    $buscar = trim($buscar);
    $documento = trim($documento);
    if ($buscar !== '') {
        $sql .= ' AND (nombres LIKE ? OR apellidos LIKE ?)';
        $parametros[] = '%' . $buscar . '%';
        $parametros[] = '%' . $buscar . '%';
    }
    if ($documento !== '') {
        $sql .= ' AND numeroDocumento LIKE ?';
        $parametros[] = '%' . $documento . '%';
    }
    if ($estado !== '') {
        $sql .= ' AND vetado = ?';
        $parametros[] = $estado === 'vetado' ? 1 : 0;
    }
    $sql .= ' ORDER BY apellidos, nombres, idHuesped';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function gestaloBuscarHuesped(PDO $pdo, int $idEmpresa, int $idHuesped, bool $bloquear = false): ?array
{
    if ($idEmpresa < 1 || $idHuesped < 1) {
        throw new InvalidArgumentException('El huésped indicado no es válido.');
    }
    $stmt = $pdo->prepare(
        'SELECT idHuesped, idEmpresa, nombres, apellidos, tipoDocumento, numeroDocumento,
                fechaNacimiento, nacionalidad, telefono, correo, direccion, vetado
         FROM vw_gestalo_huespedes
         WHERE idEmpresa = ? AND idHuesped = ?'
        . ($bloquear && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '')
    );
    $stmt->execute([$idEmpresa, $idHuesped]);
    $huesped = $stmt->fetch(PDO::FETCH_ASSOC);
    return $huesped === false ? null : $huesped;
}

function gestaloCrearHuesped(PDO $pdo, int $idEmpresa, array $datos): int
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $idHuesped = gestaloInsertarHuesped($pdo, $idEmpresa, $datos);
        $pdo->commit();
        return $idHuesped;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloInsertarHuesped(PDO $pdo, int $idEmpresa, array $datos): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO vw_gestalo_huespedes
         (idEmpresa, nombres, apellidos, tipoDocumento, numeroDocumento,
          fechaNacimiento, nacionalidad, telefono, correo, direccion, vetado)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)'
    );
    $stmt->execute([
        $idEmpresa, $datos['nombres'], $datos['apellidos'], $datos['tipoDocumento'],
        $datos['numeroDocumento'], $datos['fechaNacimiento'], $datos['nacionalidad'],
        $datos['telefono'], $datos['correo'], $datos['direccion'],
    ]);
    return (int) $pdo->lastInsertId();
}

function gestaloActualizarHuesped(PDO $pdo, int $idEmpresa, int $idHuesped, array $datos): void
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarHuesped($pdo, $idEmpresa, $idHuesped, true);
        if ($actual === null) {
            throw new DomainException('El huésped no existe o no pertenece a esta empresa.');
        }
        $stmt = $pdo->prepare(
            'UPDATE vw_gestalo_huespedes
             SET nombres = ?, apellidos = ?, tipoDocumento = ?, numeroDocumento = ?,
                 fechaNacimiento = ?, nacionalidad = ?, telefono = ?, correo = ?, direccion = ?
             WHERE idEmpresa = ? AND idHuesped = ?'
        );
        $stmt->execute([
            $datos['nombres'], $datos['apellidos'], $datos['tipoDocumento'], $datos['numeroDocumento'],
            $datos['fechaNacimiento'], $datos['nacionalidad'], $datos['telefono'], $datos['correo'],
            $datos['direccion'], $idEmpresa, $idHuesped,
        ]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function gestaloCambiarVetadoHuesped(PDO $pdo, int $idEmpresa, int $idHuesped, bool $vetado, array $confirmado): bool
{
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actual = gestaloBuscarHuesped($pdo, $idEmpresa, $idHuesped, true);
        if ($actual === null) {
            throw new DomainException('El huésped no existe o no pertenece a esta empresa.');
        }
        if (['vetado' => (string) $actual['vetado']] !== $confirmado) {
            throw new DomainException('El estado del huésped cambió. Solicita nuevamente la acción.');
        }
        if ((bool) $actual['vetado'] === $vetado) {
            $pdo->commit();
            return false;
        }
        $stmt = $pdo->prepare(
            'UPDATE vw_gestalo_huespedes SET vetado = ?
             WHERE idEmpresa = ? AND idHuesped = ?'
        );
        $stmt->execute([$vetado ? 1 : 0, $idEmpresa, $idHuesped]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
