<?php
function gestaloMonedas(): array
{
    static $monedas = null;
    if ($monedas === null) {
        $contenido = file_get_contents(__DIR__ . '/../monedas.json');
        if ($contenido === false) {
            throw new RuntimeException('No se pudo cargar el catalogo de monedas.');
        }
        try {
            $catalogo = json_decode($contenido, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException('El catalogo de monedas no es valido.', 0, $e);
        }
        if (!is_array($catalogo['monedas'] ?? null) || $catalogo['monedas'] === []) {
            throw new RuntimeException('El catalogo de monedas esta vacio o incompleto.');
        }
        foreach ($catalogo['monedas'] as $datos) {
            if (!is_array($datos) || !is_string($datos['nombre'] ?? null) || trim($datos['nombre']) === '') {
                throw new RuntimeException('El catalogo de monedas contiene una moneda sin nombre valido.');
            }
        }
        $monedas = $catalogo['monedas'];
    }
    return $monedas;
}

function gestaloValidarTipoMoneda(string $moneda): string
{
    $moneda = trim($moneda);
    if (!isset(gestaloMonedas()[$moneda])) {
        throw new InvalidArgumentException('Selecciona una moneda valida del catalogo.');
    }
    return $moneda;
}

function gestaloMonedaPreferida(PDO $pdo, int $idEmpresa): ?string
{
    $stmt = $pdo->prepare(
        'SELECT monedaPreferida FROM vw_gestalo_moneda_preferida_empresa WHERE idEmpresa = ?'
    );
    $stmt->execute([$idEmpresa]);
    $moneda = $stmt->fetchColumn();
    $stmt->closeCursor();
    if ($moneda === false || $moneda === null) {
        return null;
    }
    if (!is_string($moneda) || !isset(gestaloMonedas()[$moneda])) {
        throw new RuntimeException('La moneda preferida de la empresa no pertenece al catálogo.');
    }
    return $moneda;
}

class GestaloMonedaResultadoIncierto extends RuntimeException {}

function gestaloGuardarMonedaPreferidaEmpresas(
    PDO $central,
    PDO $gestalo,
    int $idCuenta,
    array $empresas,
    ?string $moneda
): void {
    if ($idCuenta < 1 || $empresas === []) {
        throw new InvalidArgumentException('Selecciona al menos una empresa válida.');
    }
    foreach ($empresas as $idEmpresa) {
        if (!is_int($idEmpresa) || $idEmpresa < 1) {
            throw new InvalidArgumentException('La selección de empresas no es válida.');
        }
    }
    if (count(array_unique($empresas)) !== count($empresas)) {
        throw new InvalidArgumentException('La selección de empresas contiene duplicados.');
    }
    if ($moneda !== null) {
        $moneda = gestaloValidarTipoMoneda($moneda);
    }
    sort($empresas, SORT_NUMERIC);
    $central->beginTransaction();
    $confirmando = false;
    $confirmada = false;
    try {
        $permiso = $central->prepare(
            "SELECT ec.idEmpresa FROM v_emp_empresas_cuentas ec
             INNER JOIN empresas e ON e.idEmpresa = ec.idEmpresa
             INNER JOIN cuentas u ON u.idCuenta = ec.idCuenta
             INNER JOIN v_emp_cargos c ON c.idCargo = ec.idCargo
             INNER JOIN empresas_modulos em ON em.idEmpresa = ec.idEmpresa
             INNER JOIN modulos m ON m.idModulo = em.idModulo
             WHERE ec.idCuenta = ? AND ec.idEmpresa = ? AND ec.habilitado = 1
               AND e.habilitado = 1 AND u.habilitado = 1 AND c.estado = 1
               AND BINARY c.nombreCargo IN (BINARY 'Administrador', BINARY 'Anfitrion')
               AND m.nombreModulo = 'GESTALO' AND em.habilitado = 1
               AND DATE(em.licenciaExpira) >= CURRENT_DATE FOR SHARE"
        );
        foreach ($empresas as $idEmpresa) {
            $permiso->execute([$idCuenta, $idEmpresa]);
            $autorizada = $permiso->fetchColumn() !== false;
            $permiso->closeCursor();
            if (!$autorizada) {
                throw new DomainException('No tienes permiso para cambiar la preferencia de todas las empresas seleccionadas.');
            }
        }
        $gestalo->beginTransaction();
        $guardar = $gestalo->prepare('CALL sp_gestalo_guardar_moneda_preferida_empresa(?, ?)');
        foreach ($empresas as $idEmpresa) {
            $guardar->execute([$idEmpresa, $moneda]);
            $guardar->closeCursor();
        }
        $confirmando = true;
        if (!$gestalo->commit()) {
            throw new GestaloMonedaResultadoIncierto('No se pudo confirmar el resultado. Comprueba las preferencias antes de volver a guardar.');
        }
        $confirmando = false;
        $confirmada = true;
    } catch (PDOException | RuntimeException | DomainException $e) {
        if (!$confirmando && $gestalo->inTransaction()) {
            $gestalo->rollBack();
        }
        if ($confirmando) {
            throw new GestaloMonedaResultadoIncierto('No se pudo confirmar el resultado. Comprueba las preferencias antes de volver a guardar.', 0, $e);
        }
        throw $e;
    } finally {
        if ($central->inTransaction()) {
            try {
                $central->rollBack();
            } catch (PDOException $e) {
                throw new GestaloMonedaResultadoIncierto(
                    $confirmada
                        ? 'La moneda se guardó, pero no se pudo liberar la comprobación de permisos. Contacta al administrador.'
                        : 'No se pudo comprobar el resultado. Revisa las preferencias antes de volver a guardar.',
                    0,
                    $e
                );
            }
        }
    }
}

function gestaloValidarPrecio(string $precio): string
{
    $precio = str_replace(',', '.', trim($precio));
    if (preg_match('/\A[0-9]{1,11}(?:\.[0-9]{1,2})?\z/', $precio) !== 1) {
        throw new InvalidArgumentException('Ingresa un precio entre 0 y 99999999999.99, con hasta dos decimales.');
    }
    [$entero, $decimales] = array_pad(explode('.', $precio, 2), 2, '');
    return (ltrim($entero, '0') ?: '0') . '.' . str_pad($decimales, 2, '0');
}
