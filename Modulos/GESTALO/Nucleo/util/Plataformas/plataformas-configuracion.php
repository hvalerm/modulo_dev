<?php
function gestaloEsPlataformaDirecta(string $nombre): bool
{
    return mb_strtolower(trim($nombre), 'UTF-8') === 'directo';
}

function gestaloExigirPlataformaConfigurable(array $plataforma): void
{
    if (gestaloEsPlataformaDirecta($plataforma['nombrePlataforma'])) {
        throw new DomainException('La configuración de la plataforma Directo es de solo lectura.');
    }
}

function gestaloMetodosPagoCargo(): array
{
    return [
        'descuento_liquidacion' => 'Descuento de liquidación',
        'cargo_automatico_tarjeta' => 'Cargo automático a tarjeta',
        'transferencia_manual' => 'Transferencia manual',
        'otro' => 'Otro',
    ];
}

function gestaloDatosConfiguracionPlataforma(PDO $pdo, int $idEmpresa, int $idPlataforma, bool $bloquear = false): array
{
    if ($idEmpresa < 1 || $idPlataforma < 1) {
        throw new InvalidArgumentException('La empresa o plataforma indicada no es válida.');
    }
    if ($bloquear) {
        $catalogo = $pdo->query('CALL sp_gestalo_bloquear_plataformas()');
        $plataformas = $catalogo->fetchAll(PDO::FETCH_ASSOC);
        $catalogo->closeCursor();
        $stmt = $pdo->prepare('SELECT idPlataforma FROM vw_gestalo_empresas_plataformas
            WHERE idEmpresa = ? AND idPlataforma = ? AND habilitado = 1 FOR UPDATE');
        $stmt->execute([$idEmpresa, $idPlataforma]);
        $habilitada = $stmt->fetchColumn() !== false;
        $plataforma = false;
        foreach ($plataformas as $fila) {
            if ($habilitada && (int) $fila['idPlataforma'] === $idPlataforma) {
                $plataforma = $fila;
                break;
            }
        }
    } else {
        $stmt = $pdo->prepare('SELECT p.idPlataforma, p.nombrePlataforma
            FROM vw_gestalo_empresas_plataformas ep
            INNER JOIN vw_gestalo_plataformas p ON p.idPlataforma = ep.idPlataforma
            WHERE ep.idEmpresa = ? AND ep.idPlataforma = ? AND ep.habilitado = 1');
        $stmt->execute([$idEmpresa, $idPlataforma]);
        $plataforma = $stmt->fetch(PDO::FETCH_ASSOC);
    }
    if ($plataforma === false) {
        throw new DomainException('La plataforma no está habilitada para esta empresa.');
    }
    $stmt = $pdo->prepare('SELECT idConfiguracion, modalidadCobro, porcentaje, monto, moneda,
        frecuenciaCobro, metodoPagoCargo, referenciaPagoExterna, vigenteDesde, vigenteHasta, condiciones
        FROM vw_gestalo_empresas_plataformas_configuracion
        WHERE idEmpresa = ? AND idPlataforma = ? ORDER BY idConfiguracion'
        . ($bloquear ? ' FOR UPDATE' : ''));
    $stmt->execute([$idEmpresa, $idPlataforma]);
    $configuraciones = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (count($configuraciones) > 1) {
        throw new DomainException('Esta plataforma tiene varias configuraciones. Contacta al administrador antes de modificarla.');
    }
    return ['plataforma' => $plataforma, 'configuracion' => $configuraciones[0] ?? null];
}

function gestaloValidarConfiguracionPlataforma(array $entrada): array
{
    $campos = ['modalidadCobro', 'porcentaje', 'monto', 'moneda', 'frecuenciaCobro', 'metodoPagoCargo', 'referenciaPagoExterna', 'vigenteDesde', 'vigenteHasta', 'condiciones'];
    $datos = [];
    foreach ($campos as $campo) {
        $valor = $entrada[$campo] ?? '';
        if (!is_string($valor)) {
            throw new InvalidArgumentException('Los datos de configuración no son válidos.');
        }
        $datos[$campo] = trim($valor);
    }
    $frecuencias = ['porcentaje' => ['por_reserva'], 'monto_fijo' => ['por_reserva'],
        'suscripcion' => ['mensual', 'anual'], 'gratuito' => ['']];
    $modalidad = $datos['modalidadCobro'];
    if (!isset($frecuencias[$modalidad]) || !in_array($datos['frecuenciaCobro'], $frecuencias[$modalidad], true)) {
        throw new InvalidArgumentException('La frecuencia no corresponde a la modalidad de cobro.');
    }
    if ($datos['metodoPagoCargo'] !== '' && !array_key_exists($datos['metodoPagoCargo'], gestaloMetodosPagoCargo())) {
        throw new InvalidArgumentException('El método de pago del cargo no es válido.');
    }
    if ($modalidad === 'gratuito' && ($datos['metodoPagoCargo'] !== '' || $datos['referenciaPagoExterna'] !== '')) {
        throw new InvalidArgumentException('La modalidad gratuita no admite datos de pago del cargo.');
    }
    if (mb_strlen($datos['referenciaPagoExterna'], 'UTF-8') > 120) {
        throw new InvalidArgumentException('La referencia de pago externa no puede superar 120 caracteres.');
    }
    if ($modalidad === 'porcentaje') {
        if (!preg_match('/\A[0-9]{1,3}(?:\.[0-9]{1,4})?\z/', $datos['porcentaje'])) {
            throw new InvalidArgumentException('Ingresa un porcentaje mayor que 0 y hasta 100, con un máximo de cuatro decimales.');
        }
        [$entero, $decimal] = array_pad(explode('.', $datos['porcentaje'], 2), 2, '');
        $entero = (int) $entero;
        $decimal = str_pad($decimal, 4, '0');
        if ($entero > 100 || ($entero === 100 && $decimal !== '0000') || ($entero === 0 && $decimal === '0000')) {
            throw new InvalidArgumentException('El porcentaje debe ser mayor que 0 y no superar 100.');
        }
        $datos['porcentaje'] = $entero . '.' . $decimal;
    } elseif ($datos['porcentaje'] !== '') {
        throw new InvalidArgumentException('El porcentaje no corresponde a la modalidad seleccionada.');
    }
    if (in_array($modalidad, ['suscripcion', 'monto_fijo'], true)) {
        $datos['monto'] = gestaloValidarPrecio($datos['monto']);
        if ($datos['monto'] === '0.00') {
            throw new InvalidArgumentException('El monto debe ser mayor que 0.');
        }
        $datos['moneda'] = gestaloValidarTipoMoneda($datos['moneda']);
    } elseif ($datos['monto'] !== '' || $datos['moneda'] !== '') {
        throw new InvalidArgumentException('El monto y la moneda no corresponden a la modalidad seleccionada.');
    }
    foreach (['vigenteDesde', 'vigenteHasta'] as $campo) {
        if ($datos[$campo] !== '') {
            $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $datos[$campo]);
            if ($fecha === false || $fecha->format('Y-m-d') !== $datos[$campo] || $datos[$campo] < '1000-01-01') {
                throw new InvalidArgumentException('La fecha de vigencia no es válida.');
            }
        }
    }
    if ($datos['vigenteDesde'] !== '' && $datos['vigenteHasta'] !== '' && $datos['vigenteHasta'] < $datos['vigenteDesde']) {
        throw new InvalidArgumentException('La fecha final no puede ser anterior a la fecha de inicio.');
    }
    if (mb_strlen($datos['condiciones'], 'UTF-8') > 500) {
        throw new InvalidArgumentException('Las condiciones no pueden superar 500 caracteres.');
    }
    foreach ($datos as $campo => $valor) {
        if ($valor === '') $datos[$campo] = null;
    }
    return $datos;
}

function gestaloGuardarConfiguracionPlataforma(PDO $pdo, int $idEmpresa, int $idPlataforma, array $entrada, array $confirmados): void
{
    $datos = gestaloValidarConfiguracionPlataforma($entrada);
    $pdo->beginTransaction();
    try {
        gestaloBloquearEmpresa($pdo, $idEmpresa);
        $actuales = gestaloDatosConfiguracionPlataforma($pdo, $idEmpresa, $idPlataforma, true);
        gestaloExigirPlataformaConfigurable($actuales['plataforma']);
        if ($actuales !== $confirmados) {
            throw new DomainException('La plataforma o su configuración cambió desde la confirmación. Solicita nuevamente el guardado.');
        }
        if ($actuales['configuracion'] === null) {
            $stmt = $pdo->prepare('INSERT INTO vw_gestalo_empresas_plataformas_configuracion
                (idEmpresa, idPlataforma, modalidadCobro, porcentaje, monto, moneda, frecuenciaCobro, metodoPagoCargo, referenciaPagoExterna, vigenteDesde, vigenteHasta, condiciones)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$idEmpresa, $idPlataforma, ...array_values($datos)]);
        } elseif (array_intersect_key($actuales['configuracion'], $datos) !== $datos) {
            $stmt = $pdo->prepare('UPDATE vw_gestalo_empresas_plataformas_configuracion
                SET modalidadCobro = ?, porcentaje = ?, monto = ?, moneda = ?, frecuenciaCobro = ?,
                    metodoPagoCargo = ?, referenciaPagoExterna = ?, vigenteDesde = ?, vigenteHasta = ?, condiciones = ?
                WHERE idEmpresa = ? AND idPlataforma = ? AND idConfiguracion = ?');
            $stmt->execute([...array_values($datos), $idEmpresa, $idPlataforma, $actuales['configuracion']['idConfiguracion']]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
