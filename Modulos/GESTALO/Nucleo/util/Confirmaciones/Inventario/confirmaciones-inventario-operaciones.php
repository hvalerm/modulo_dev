<?php
function gestaloConfirmacionInventarioOperaciones(
    PDO $pdo, string $accion, int $idEmpresa, string $nombreEmpresa, ?array $plataformaActual,
    Closure $entero, Closure $texto, Closure $check
): array {
    switch ($accion) {
        case 'almacen_crear':
            $esInmueble = $check('esInmueble') === '1';
            $idInmueble = $esInmueble ? $texto('idInmueble') : '';
            if ($esInmueble && $idInmueble === '') {
                throw new InvalidArgumentException('Selecciona el inmueble que será el almacén.');
            }
            $vinculo = gestaloPrepararVinculoAlmacen($pdo, $idEmpresa, $idInmueble);
            $datosAlmacen = gestaloValidarDatosAlmacen(
                $idEmpresa,
                $vinculo !== null ? $vinculo['nombreInmueble'] : $texto('nombreAlmacen'),
                $vinculo !== null ? $vinculo['direccionInmueble'] : $texto('direccion')
            );
            $datosAlmacen['idInmueble'] = $vinculo['idInmueble'] ?? null;
            if ($esInmueble) {
                $datosAlmacen['esInmueble'] = '1';
            }
            return [
                'datos' => $datosAlmacen,
                'antes' => null,
                'titulo' => 'Crear almacén',
                'sinCambios' => false,
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Almacén', 'nuevo' => $datosAlmacen['nombreAlmacen']],
                    ['etiqueta' => 'Ubicación', 'nuevo' => $vinculo === null ? 'Almacén independiente' : 'Inmueble: ' . $vinculo['nombreInmueble']],
                    ['etiqueta' => 'Dirección', 'nuevo' => $datosAlmacen['direccion'] !== '' ? $datosAlmacen['direccion'] : 'Sin dirección registrada'],
                ],
            ];
        case 'almacen_actualizar':
            $idAlmacen = $entero('idAlmacen');
            $actual = gestaloBuscarAlmacen($pdo, $idEmpresa, $idAlmacen);
            if ($actual === null) {
                throw new DomainException('El almacén no existe o no pertenece a esta empresa.');
            }
            $vinculo = gestaloPrepararVinculoAlmacen($pdo, $idEmpresa, $texto('idInmueble'), $actual);
            gestaloValidarCambioVinculoAlmacen($pdo, $idEmpresa, $actual, $vinculo);
            $nombreAlmacen = $texto('nombreAlmacen');
            $datosAlmacen = gestaloValidarDatosAlmacen(
                $idEmpresa,
                $vinculo['nombreInmueble'] ?? $nombreAlmacen,
                $texto('direccion')
            );
            $datosAlmacen['idInmueble'] = $vinculo['idInmueble'] ?? null;
            return [
                'datos' => ['idAlmacen' => (string) $idAlmacen] + $datosAlmacen,
                'antes' => $actual,
                'titulo' => 'Actualizar almacén',
                'sinCambios' => $actual['nombreAlmacen'] === $datosAlmacen['nombreAlmacen']
                    && $actual['direccion'] === $datosAlmacen['direccion']
                    && $actual['idInmueble'] === $datosAlmacen['idInmueble'],
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Nombre', 'anterior' => $actual['nombreAlmacen'], 'nuevo' => $datosAlmacen['nombreAlmacen']],
                    ['etiqueta' => 'Ubicación', 'anterior' => $actual['idInmueble'] === null ? 'Almacén independiente' : 'Inmueble: ' . $actual['nombreAlmacen'],
                        'nuevo' => $vinculo === null ? 'Almacén independiente' : 'Inmueble: ' . $vinculo['nombreInmueble']],
                    ['etiqueta' => 'Dirección', 'anterior' => $actual['direccion'] !== '' ? $actual['direccion'] : 'Sin dirección registrada',
                        'nuevo' => $datosAlmacen['direccion'] !== '' ? $datosAlmacen['direccion'] : 'Sin dirección registrada'],
                ],
            ];
        case 'almacen_habilitar':
            $idAlmacen = $entero('idAlmacen');
            $estado = $_POST['habilitado'] ?? null;
            if (!in_array($estado, ['0', '1'], true)) {
                throw new InvalidArgumentException('El estado del almacén no es válido.');
            }
            $actual = gestaloBuscarAlmacen($pdo, $idEmpresa, $idAlmacen);
            if ($actual === null) {
                throw new DomainException('El almacén no existe o no pertenece a esta empresa.');
            }
            return [
                'datos' => ['idAlmacen' => (string) $idAlmacen, 'habilitado' => $estado],
                'antes' => $actual,
                'titulo' => $estado === '1' ? 'Habilitar almacén' : 'Inhabilitar almacén',
                'sinCambios' => $actual['habilitado'] === $estado,
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Almacén', 'nuevo' => $actual['nombreAlmacen']],
                    ['etiqueta' => 'Dirección', 'nuevo' => $actual['direccion'] !== '' ? $actual['direccion'] : 'Sin dirección registrada'],
                    ['etiqueta' => 'Estado', 'anterior' => $actual['habilitado'] === '1' ? 'Habilitado' : 'Inhabilitado',
                        'nuevo' => $estado === '1' ? 'Habilitado' : 'Inhabilitado'],
                    ['etiqueta' => 'Efecto', 'nuevo' => 'Solo cambia la disponibilidad; no elimina el almacén ni sus referencias existentes.'],
                ],
            ];
        case 'proveedor_crear':
            $datosProveedor = gestaloValidarDatosProveedor(
                $idEmpresa,
                $texto('nombreProveedor'),
                $texto('identificacionFiscal'),
                $texto('correo'),
                $texto('telefono')
            );
            return [
                'datos' => $datosProveedor,
                'antes' => null,
                'titulo' => 'Crear proveedor',
                'sinCambios' => false,
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Proveedor', 'nuevo' => $datosProveedor['nombreProveedor']],
                    ['etiqueta' => 'Identificación fiscal', 'nuevo' => $datosProveedor['identificacionFiscal'] !== '' ? $datosProveedor['identificacionFiscal'] : 'Sin dato registrado'],
                    ['etiqueta' => 'Correo', 'nuevo' => $datosProveedor['correo'] !== '' ? $datosProveedor['correo'] : 'Sin dato registrado'],
                    ['etiqueta' => 'Teléfono', 'nuevo' => $datosProveedor['telefono'] !== '' ? $datosProveedor['telefono'] : 'Sin dato registrado'],
                ],
            ];
        case 'proveedor_actualizar':
            $idProveedor = $entero('idProveedor');
            $actual = gestaloBuscarProveedor($pdo, $idEmpresa, $idProveedor);
            if ($actual === null) {
                throw new DomainException('El proveedor no existe o no pertenece a esta empresa.');
            }
            $datosProveedor = gestaloValidarDatosProveedor(
                $idEmpresa,
                $texto('nombreProveedor'),
                $texto('identificacionFiscal'),
                $texto('correo'),
                $texto('telefono')
            );
            return [
                'datos' => ['idProveedor' => (string) $idProveedor] + $datosProveedor,
                'antes' => $actual,
                'titulo' => 'Actualizar proveedor',
                'sinCambios' => $actual['nombreProveedor'] === $datosProveedor['nombreProveedor']
                    && $actual['identificacionFiscal'] === $datosProveedor['identificacionFiscal']
                    && $actual['correo'] === $datosProveedor['correo']
                    && $actual['telefono'] === $datosProveedor['telefono'],
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Nombre', 'anterior' => $actual['nombreProveedor'], 'nuevo' => $datosProveedor['nombreProveedor']],
                    ['etiqueta' => 'Identificación fiscal', 'anterior' => $actual['identificacionFiscal'] !== '' ? $actual['identificacionFiscal'] : 'Sin dato registrado',
                        'nuevo' => $datosProveedor['identificacionFiscal'] !== '' ? $datosProveedor['identificacionFiscal'] : 'Sin dato registrado'],
                    ['etiqueta' => 'Correo', 'anterior' => $actual['correo'] !== '' ? $actual['correo'] : 'Sin dato registrado',
                        'nuevo' => $datosProveedor['correo'] !== '' ? $datosProveedor['correo'] : 'Sin dato registrado'],
                    ['etiqueta' => 'Teléfono', 'anterior' => $actual['telefono'] !== '' ? $actual['telefono'] : 'Sin dato registrado',
                        'nuevo' => $datosProveedor['telefono'] !== '' ? $datosProveedor['telefono'] : 'Sin dato registrado'],
                ],
            ];
        case 'proveedor_habilitar':
            $idProveedor = $entero('idProveedor');
            $estado = $_POST['habilitado'] ?? null;
            if (!in_array($estado, ['0', '1'], true)) {
                throw new InvalidArgumentException('El estado del proveedor no es válido.');
            }
            $actual = gestaloBuscarProveedor($pdo, $idEmpresa, $idProveedor);
            if ($actual === null) {
                throw new DomainException('El proveedor no existe o no pertenece a esta empresa.');
            }
            return [
                'datos' => ['idProveedor' => (string) $idProveedor, 'habilitado' => $estado],
                'antes' => $actual,
                'titulo' => $estado === '1' ? 'Habilitar proveedor' : 'Inhabilitar proveedor',
                'sinCambios' => $actual['habilitado'] === $estado,
                'detalles' => [
                    ['etiqueta' => 'Empresa', 'nuevo' => $nombreEmpresa],
                    ['etiqueta' => 'Proveedor', 'nuevo' => $actual['nombreProveedor']],
                    ['etiqueta' => 'Estado', 'anterior' => $actual['habilitado'] === '1' ? 'Habilitado' : 'Inhabilitado',
                        'nuevo' => $estado === '1' ? 'Habilitado' : 'Inhabilitado'],
                    ['etiqueta' => 'Efecto', 'nuevo' => 'Solo cambia la disponibilidad; no elimina el proveedor ni las compras que lo referencian.'],
                ],
            ];
        case 'inventario_movimiento':
            return gestaloPrepararDatosMovimiento($pdo, $idEmpresa, $nombreEmpresa, $_POST);
        case 'inventario_compra':
            return gestaloPrepararDatosCompra($pdo, $idEmpresa, $nombreEmpresa, $_POST);
        case 'inventario_solicitud_resolver':
            return gestaloPrepararResolucionSolicitudInventario(
                $pdo,
                $idEmpresa,
                $nombreEmpresa,
                $_POST
            );
        default:
            throw new InvalidArgumentException('La acción indicada no está disponible.');
    }
}
