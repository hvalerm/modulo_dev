<?php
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

