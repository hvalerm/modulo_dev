<?php
function gestaloDatosConfirmacionPlataformas(
    PDO $pdo, string $accion, int $idEmpresa, string $nombreEmpresa, ?array $plataformaActual,
    Closure $entero, Closure $texto, Closure $check
): array {
    $datos = [];
    $antes = null;
    $despues = [];
    $etiquetas = [];
    $identificacion = [];
    $estadoInmueble = null;
    $loteGastos = null;
    switch ($accion) {
        case 'plataforma_configurar':
            $idPlataforma = $entero('idPlataforma');
            if ($plataformaActual !== null && (int) ($plataformaActual['plataforma']['idPlataforma'] ?? 0) !== $idPlataforma) {
                throw new InvalidArgumentException('La plataforma consultada no coincide con la seleccionada.');
            }
            $actual = $plataformaActual ?? gestaloDatosConfiguracionPlataforma($pdo, $idEmpresa, $idPlataforma);
            gestaloExigirPlataformaConfigurable($actual['plataforma']);
            $configuracion = gestaloValidarConfiguracionPlataforma($_POST);
            $datos = ['idPlataforma' => (string) $idPlataforma];
            foreach ($configuracion as $campo => $valor) {
                $datos[$campo] = $valor ?? '';
            }
            $etiquetas = ['modalidadCobro' => 'Modalidad de cobro', 'porcentaje' => 'Porcentaje',
                'monto' => 'Monto', 'moneda' => 'Moneda', 'frecuenciaCobro' => 'Frecuencia de cobro',
                'metodoPagoCargo' => 'Método de pago del cargo', 'referenciaPagoExterna' => 'Referencia de pago externa',
                'vigenteDesde' => 'Vigente desde', 'vigenteHasta' => 'Vigente hasta', 'condiciones' => 'Condiciones'];
            $detalles = [
                ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                ['etiqueta' => 'Plataforma', 'nuevo' => $actual['plataforma']['nombrePlataforma']],
            ];
            $camposModalidad = [
                'porcentaje' => ['porcentaje', 'frecuenciaCobro', 'metodoPagoCargo', 'referenciaPagoExterna'],
                'monto_fijo' => ['monto', 'moneda', 'frecuenciaCobro', 'metodoPagoCargo', 'referenciaPagoExterna'],
                'suscripcion' => ['monto', 'moneda', 'frecuenciaCobro', 'metodoPagoCargo', 'referenciaPagoExterna', 'vigenteDesde', 'vigenteHasta'],
                'gratuito' => [],
            ];
            $camposVisibles = ['modalidadCobro', 'condiciones', ...$camposModalidad[$configuracion['modalidadCobro']]];
            foreach ($etiquetas as $campo => $etiqueta) {
                if (!in_array($campo, $camposVisibles, true)) {
                    continue;
                }
                $detalle = ['etiqueta' => $etiqueta, 'nuevo' => $configuracion[$campo] ?? 'No especificado'];
                if ($actual['configuracion'] !== null) {
                    $detalle['anterior'] = $actual['configuracion'][$campo] ?? 'No especificado';
                }
                if ($campo === 'metodoPagoCargo') {
                    $metodos = gestaloMetodosPagoCargo();
                    $detalle['nuevo'] = $metodos[$detalle['nuevo']] ?? $detalle['nuevo'];
                    if (isset($detalle['anterior'])) {
                        $detalle['anterior'] = $metodos[$detalle['anterior']] ?? $detalle['anterior'];
                    }
                }
                $detalles[] = $detalle;
            }
            return ['datos' => $datos, 'antes' => $actual, 'titulo' => 'Guardar configuración de plataforma',
                'detalles' => $detalles, 'sinCambios' => $actual['configuracion'] !== null
                    && array_intersect_key($actual['configuracion'], $configuracion) === $configuracion];
        case 'plataformas_recargar':
        case 'plataformas_elegir':
            $antes = gestaloListarPlataformas($pdo, $idEmpresa);
            $idsEditables = gestaloValidarPlataformas($_POST['plataformas'] ?? [], $antes);
            $ids = gestaloCompletarSeleccionPlataformas($idsEditables, $antes);
            $anteriores = [];
            $idsAnteriores = [];
            $nuevas = [];
            foreach ($antes as $plataforma) {
                if ($plataforma['habilitado'] === 1) {
                    $anteriores[] = $plataforma['nombrePlataforma'];
                    $idsAnteriores[] = $plataforma['idPlataforma'];
                }
                if (in_array($plataforma['idPlataforma'], $ids, true)) {
                    $nuevas[] = $plataforma['nombrePlataforma'];
                }
            }
            $datos = ['plataformas' => array_map('strval', $idsEditables)];
            if ($accion === 'plataformas_recargar') {
                $filtro = $_POST['filtro_plataformas'] ?? '';
                if (!is_string($filtro) || mb_strlen($filtro, 'UTF-8') > 50) {
                    throw new InvalidArgumentException('El filtro de plataformas no es válido.');
                }
                $datos['filtro_plataformas'] = $filtro;
            }
            $seleccionAnterior = $accion === 'plataformas_recargar' ? $nuevas : $anteriores;
            $seleccionNueva = $accion === 'plataformas_recargar' ? $anteriores : $nuevas;
            return [
                'datos' => $datos,
                'antes' => $antes,
                'titulo' => $accion === 'plataformas_recargar' ? 'Cargar selección guardada' : 'Guardar plataformas',
                ...($accion === 'plataformas_recargar' ? ['pregunta' => '¿Deseas descartar los cambios sin guardar y cargar la selección guardada?'] : []),
                'sinCambios' => $idsAnteriores === $ids,
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Plataformas seleccionadas',
                        'anterior' => $seleccionAnterior ? implode(', ', $seleccionAnterior) : 'Ninguna',
                        'nuevo' => $seleccionNueva ? implode(', ', $seleccionNueva) : 'Ninguna'],
                ],
            ];
        default:
            throw new InvalidArgumentException('La acción indicada no está disponible.');
    }
}
