<?php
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

