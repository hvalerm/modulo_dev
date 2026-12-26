<?php
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Compartidos/eliminaciones.php';
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Plataformas/plataformas.php';
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Inventario/inventario.php';
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Inventario/Compras/compras.php';
require_once __DIR__ . '/../Modulos/GESTALO/Nucleo/util/Confirmaciones/confirmaciones.php';

$puerto = filter_var(getenv('GESTALO_TEST_MYSQL_PORT'), FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => 65535],
]);
$base = getenv('GESTALO_TEST_MYSQL_DB');
$usuario = getenv('GESTALO_TEST_MYSQL_USER');
$password = getenv('GESTALO_TEST_MYSQL_PASS');
if ($puerto === false || !is_string($base) || !preg_match('/\Agestalo_test_[a-f0-9]+\z/', $base)
    || !is_string($usuario) || $usuario === '' || !is_string($password) || $password === '') {
    throw new RuntimeException('Configura una base MySQL aislada gestalo_test_ para ejecutar esta prueba.');
}
$dsn = 'mysql:host=127.0.0.1;port=' . $puerto . ';dbname=' . $base . ';charset=utf8mb4';
$opciones = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false];
$pdo = new PDO($dsn, $usuario, $password, $opciones);

function verificarCrudMysql(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

foreach ([
    'SELECT * FROM inmuebles',
    "INSERT INTO inmuebles (idEmpresa, nombreInmueble, direccionInmueble, zonaHoraria) VALUES (1, 'Directo', 'Calle', 'America/Lima')",
    'UPDATE inmuebles SET habilitado = 0 WHERE idEmpresa = 1',
    'DELETE FROM inmuebles WHERE idEmpresa = 1',
    'SELECT * FROM alojamientos',
    "INSERT INTO alojamientos (idEmpresa, idInmueble, nombreAlojamiento, tipoMoneda, precio) VALUES (1, 1, 'Directo', 'PEN', 1)",
    'UPDATE alojamientos SET habilitado = 0 WHERE idEmpresa = 1',
    'DELETE FROM alojamientos WHERE idEmpresa = 1',
    'SELECT * FROM empresas',
    'UPDATE empresas SET idEmpresa = 1 WHERE idEmpresa = 1',
    'SELECT * FROM plataformas',
    'SELECT * FROM empresas_plataformas',
    'UPDATE empresas_plataformas SET habilitado = 0 WHERE idEmpresa = 1',
    'SELECT * FROM empresas_plataformas_configuracion',
    'SELECT * FROM categorias_articulo',
    "INSERT INTO categorias_articulo (idEmpresa, nombreCategoria, tipoArticulo) VALUES (1, 'Directo', 'consumible')",
    'UPDATE categorias_articulo SET habilitado = 0 WHERE idEmpresa = 1',
    'DELETE FROM categorias_articulo WHERE idEmpresa = 1',
    'SELECT * FROM articulos',
    "INSERT INTO articulos (idEmpresa, idCategoria, nombreArticulo) VALUES (1, 1, 'Directo')",
    'UPDATE articulos SET habilitado = 0 WHERE idEmpresa = 1',
    'DELETE FROM articulos WHERE idEmpresa = 1',
    'SELECT * FROM almacenes',
    "INSERT INTO almacenes (idEmpresa, nombreAlmacen) VALUES (1, 'Directo')",
    'UPDATE almacenes SET habilitado = 0 WHERE idEmpresa = 1',
    'DELETE FROM almacenes WHERE idEmpresa = 1',
    'SELECT * FROM proveedores',
    "INSERT INTO proveedores (idEmpresa, nombreProveedor) VALUES (1, 'Directo')",
    'UPDATE proveedores SET habilitado = 0 WHERE idEmpresa = 1',
    'DELETE FROM proveedores WHERE idEmpresa = 1',
    'SELECT * FROM compras',
    'SELECT * FROM compras_detalle',
    "INSERT INTO compras (idEmpresa, idProveedor, idAlmacenDestino, fechaCompra, moneda) VALUES (1, 1, 1, '2026-01-01', 'PEN')",
    "INSERT INTO compras_detalle (idEmpresa, idCompra, idArticulo, cantidadSolicitada, costoUnitario) VALUES (1, 1, 1, 1, 0)",
    'DELETE FROM compras_detalle WHERE idEmpresa = 1',
    'SELECT * FROM unidades_inventario',
    'SELECT * FROM movimientos_inventario',
    'UPDATE compras SET estado = \'recibida\' WHERE idEmpresa = 1',
    'INSERT INTO unidades_inventario (idEmpresa, idArticulo, estado, idAlmacen) VALUES (1, 1, \'en_almacen\', 1)',
    'UPDATE unidades_inventario SET estado = \'retirada\' WHERE idEmpresa = 1',
    'INSERT INTO movimientos_inventario (idEmpresa, idUnidad, tipoMovimiento, estadoNuevo) VALUES (1, 1, \'baja\', \'retirada\')',
] as $sql) {
    try {
        $pdo->exec($sql);
        throw new RuntimeException('La cuenta de prueba tiene acceso directo a una tabla.');
    } catch (PDOException $e) {
        verificarCrudMysql((int) ($e->errorInfo[1] ?? 0) === 1142, 'Error inesperado al comprobar permisos.');
    }
}
verificarCrudMysql(gestaloModuloHabilitado($pdo, 1), 'No consulta la habilitacion mediante la vista.');
$nombreCategoria = 'Categoría de prueba ' . bin2hex(random_bytes(6));
$idCategoria = gestaloCrearCategoria($pdo, 1, $nombreCategoria, 'consumible');
$categorias = gestaloListarCategorias($pdo, 1, $nombreCategoria, 'habilitada');
verificarCrudMysql(count($categorias) === 1 && (int) $categorias[0]['idCategoria'] === $idCategoria
    && (int) $categorias[0]['cantidadArticulos'] === 0,
    'No lista la categoría creada por empresa, nombre y estado.');
try {
    gestaloCrearCategoria($pdo, 1, $nombreCategoria, 'duradero');
    throw new RuntimeException('Acepta nombres de categoría duplicados en la empresa.');
} catch (DomainException $e) {
    verificarCrudMysql(str_contains($e->getMessage(), 'ya está en uso'), 'No informa claramente el nombre duplicado.');
}
$categoriaAntes = gestaloBuscarCategoria($pdo, 1, $idCategoria);
verificarCrudMysql($categoriaAntes !== null, 'No busca categorías por empresa.');
gestaloActualizarCategoria($pdo, 1, $idCategoria, $nombreCategoria . ' editada', 'duradero', $categoriaAntes);
$categoriaEditada = gestaloBuscarCategoria($pdo, 1, $idCategoria);
verificarCrudMysql($categoriaEditada !== null && $categoriaEditada['tipoArticulo'] === 'duradero'
    && $categoriaEditada['nombreCategoria'] === $nombreCategoria . ' editada',
    'No actualiza la categoría mediante la vista.');
gestaloCambiarHabilitadoCategoria($pdo, 1, $idCategoria, false, $categoriaEditada);
$categoriaInhabilitada = gestaloBuscarCategoria($pdo, 1, $idCategoria);
verificarCrudMysql($categoriaInhabilitada !== null && $categoriaInhabilitada['habilitado'] === '0'
    && count(gestaloListarCategorias($pdo, 1, $nombreCategoria . ' editada', 'inhabilitada')) === 1,
    'No inhabilita ni filtra categorías mediante la vista.');
verificarCrudMysql(gestaloBuscarCategoria($pdo, 2, $idCategoria) === null,
    'Permite buscar una categoría perteneciente a otra empresa.');
try {
    gestaloCrearArticulo($pdo, 1, $idCategoria, 'Artículo categoría inhabilitada', '', '0');
    throw new RuntimeException('Acepta crear un artículo en una categoría inhabilitada.');
} catch (DomainException $e) {
    verificarCrudMysql(str_contains($e->getMessage(), 'categoría habilitada'),
        'No informa que la categoría debe estar habilitada.');
}
$categoriaArticulos = gestaloCrearCategoria($pdo, 1, 'Categoría artículos ' . bin2hex(random_bytes(6)), 'consumible');
$categoriaDestinoArticulo = gestaloCrearCategoria($pdo, 1, 'Categoría destino ' . bin2hex(random_bytes(6)), 'duradero');
$nombreArticulo = 'Artículo de prueba ' . bin2hex(random_bytes(6));
$idArticulo = gestaloCrearArticulo($pdo, 1, $categoriaArticulos, $nombreArticulo, 'Descripción inicial', '1');
$articulos = gestaloListarArticulos($pdo, 1, $nombreArticulo, $categoriaArticulos, 'habilitado');
verificarCrudMysql(count($articulos) === 1 && (int) $articulos[0]['idArticulo'] === $idArticulo
    && $articulos[0]['descripcion'] === 'Descripción inicial'
    && (int) $articulos[0]['requiereVencimiento'] === 1,
    'No lista el artículo por empresa, nombre, categoría y estado.');
$articuloAntes = gestaloBuscarArticulo($pdo, 1, $idArticulo);
verificarCrudMysql($articuloAntes !== null && gestaloBuscarArticulo($pdo, 2, $idArticulo) === null,
    'No aísla los artículos por empresa.');
gestaloActualizarArticulo(
    $pdo,
    1,
    $idArticulo,
    $categoriaDestinoArticulo,
    $nombreArticulo . ' actualizado',
    '',
    '0',
    $articuloAntes
);
$articuloActualizado = gestaloBuscarArticulo($pdo, 1, $idArticulo);
verificarCrudMysql($articuloActualizado !== null
    && (int) $articuloActualizado['idCategoria'] === $categoriaDestinoArticulo
    && $articuloActualizado['nombreArticulo'] === $nombreArticulo . ' actualizado'
    && $articuloActualizado['descripcion'] === ''
    && $articuloActualizado['requiereVencimiento'] === '0',
    'No actualiza los datos del artículo mediante la vista.');
try {
    gestaloActualizarArticulo(
        $pdo,
        1,
        $idArticulo,
        $idCategoria,
        'No debe cambiar',
        '',
        '0',
        $articuloActualizado
    );
    throw new RuntimeException('Permite reasignar un artículo a una categoría inhabilitada.');
} catch (DomainException $e) {
}
gestaloCambiarHabilitadoArticulo($pdo, 1, $idArticulo, false, $articuloActualizado);
$articuloInhabilitado = gestaloBuscarArticulo($pdo, 1, $idArticulo);
verificarCrudMysql($articuloInhabilitado !== null && $articuloInhabilitado['habilitado'] === '0'
    && count(gestaloListarArticulos($pdo, 1, $nombreArticulo . ' actualizado', null, 'inhabilitado')) === 1,
    'No inhabilita ni filtra artículos mediante la vista.');
$nombreAlmacen = 'Almacén de prueba ' . bin2hex(random_bytes(6));
$direccionAlmacen = 'Calle de prueba ' . bin2hex(random_bytes(6));
$idAlmacen = gestaloCrearAlmacen($pdo, 1, $nombreAlmacen, $direccionAlmacen);
$almacenes = gestaloListarAlmacenes($pdo, 1, $direccionAlmacen, 'habilitado');
verificarCrudMysql(count($almacenes) === 1 && (int) $almacenes[0]['idAlmacen'] === $idAlmacen
    && $almacenes[0]['nombreAlmacen'] === $nombreAlmacen
    && $almacenes[0]['direccion'] === $direccionAlmacen,
    'No lista almacenes por empresa, nombre o dirección y estado.');
$almacenAntes = gestaloBuscarAlmacen($pdo, 1, $idAlmacen);
verificarCrudMysql($almacenAntes !== null && gestaloBuscarAlmacen($pdo, 2, $idAlmacen) === null,
    'No aísla los almacenes por empresa.');
gestaloActualizarAlmacen($pdo, 1, $idAlmacen, $nombreAlmacen . ' actualizado', '', $almacenAntes, null);
$almacenActualizado = gestaloBuscarAlmacen($pdo, 1, $idAlmacen);
verificarCrudMysql($almacenActualizado !== null
    && $almacenActualizado['nombreAlmacen'] === $nombreAlmacen . ' actualizado'
    && $almacenActualizado['direccion'] === '',
    'No actualiza almacenes mediante la vista o no conserva la dirección opcional vacía.');
gestaloCambiarHabilitadoAlmacen($pdo, 1, $idAlmacen, false, $almacenActualizado);
$almacenInhabilitado = gestaloBuscarAlmacen($pdo, 1, $idAlmacen);
verificarCrudMysql($almacenInhabilitado !== null && $almacenInhabilitado['habilitado'] === '0'
    && count(gestaloListarAlmacenes($pdo, 1, $nombreAlmacen . ' actualizado', 'inhabilitado')) === 1,
    'No inhabilita ni filtra almacenes mediante la vista.');
gestaloCambiarHabilitadoAlmacen($pdo, 1, $idAlmacen, true, $almacenInhabilitado);
verificarCrudMysql(gestaloBuscarAlmacen($pdo, 1, $idAlmacen)['habilitado'] === '1',
    'No habilita nuevamente un almacén mediante la vista.');
$nombreProveedor = 'Proveedor de prueba ' . bin2hex(random_bytes(6));
$identificacionFiscal = 'RUC-' . bin2hex(random_bytes(5));
$correoProveedor = 'contacto-' . bin2hex(random_bytes(5)) . '@example.com';
$telefonoProveedor = '+51 999 123 456';
$idProveedor = gestaloCrearProveedor(
    $pdo,
    1,
    $nombreProveedor,
    $identificacionFiscal,
    $correoProveedor,
    $telefonoProveedor
);
$proveedores = gestaloListarProveedores($pdo, 1, $identificacionFiscal, 'habilitado');
verificarCrudMysql(count($proveedores) === 1 && (int) $proveedores[0]['idProveedor'] === $idProveedor
    && $proveedores[0]['nombreProveedor'] === $nombreProveedor
    && $proveedores[0]['correo'] === $correoProveedor,
    'No lista proveedores por empresa, datos de contacto y estado.');
$proveedorAntes = gestaloBuscarProveedor($pdo, 1, $idProveedor);
verificarCrudMysql($proveedorAntes !== null && gestaloBuscarProveedor($pdo, 2, $idProveedor) === null,
    'No aísla los proveedores por empresa.');
gestaloActualizarProveedor($pdo, 1, $idProveedor, $nombreProveedor . ' actualizado', '', '', '', $proveedorAntes);
$proveedorActualizado = gestaloBuscarProveedor($pdo, 1, $idProveedor);
verificarCrudMysql($proveedorActualizado !== null
    && $proveedorActualizado['nombreProveedor'] === $nombreProveedor . ' actualizado'
    && $proveedorActualizado['identificacionFiscal'] === ''
    && $proveedorActualizado['correo'] === ''
    && $proveedorActualizado['telefono'] === '',
    'No actualiza los datos del proveedor mediante la vista ni conserva campos opcionales vacíos.');
gestaloCambiarHabilitadoProveedor($pdo, 1, $idProveedor, false, $proveedorActualizado);
$proveedorInhabilitado = gestaloBuscarProveedor($pdo, 1, $idProveedor);
verificarCrudMysql($proveedorInhabilitado !== null && $proveedorInhabilitado['habilitado'] === '0'
    && count(gestaloListarProveedores($pdo, 1, $nombreProveedor . ' actualizado', 'inhabilitado')) === 1,
    'No inhabilita ni filtra proveedores mediante la vista.');
gestaloCambiarHabilitadoProveedor($pdo, 1, $idProveedor, true, $proveedorInhabilitado);
verificarCrudMysql(gestaloBuscarProveedor($pdo, 1, $idProveedor)['habilitado'] === '1',
    'No habilita nuevamente un proveedor mediante la vista.');
$situacionInventario = gestaloListarSituacionInventario($pdo, 1);
verificarCrudMysql(is_array($situacionInventario),
    'No consulta la situación del inventario mediante la vista.');
$filtroSinCoincidencias = 'sin-coincidencias-' . bin2hex(random_bytes(12));
verificarCrudMysql(gestaloListarSituacionInventario($pdo, 1, $filtroSinCoincidencias) === [],
    'No aplica los filtros de situación del inventario.');
verificarCrudMysql(is_array(gestaloListarArticulosConUnidades($pdo, 1))
    && is_array(gestaloListarRecepcionesPendientes($pdo, 1)),
    'No consulta las unidades y compras pendientes mediante las vistas.');
$articuloActivoCompra = gestaloBuscarArticulo($pdo, 1, $idArticulo);
gestaloCambiarHabilitadoArticulo($pdo, 1, $idArticulo, true, $articuloActivoCompra);
$idCuentaCompra = (int) $pdo->query(
    "SELECT ec.idCuenta
     FROM v_emp_empresas_cuentas AS ec
     INNER JOIN v_emp_cargos AS c ON c.idCargo = ec.idCargo
     WHERE ec.idEmpresa = 1 AND ec.habilitado = 1 AND c.estado = 1
       AND c.nombreCargo IN ('Administrador', 'Anfitrion')
     ORDER BY ec.idCuenta LIMIT 1"
)->fetchColumn();
verificarCrudMysql($idCuentaCompra > 0, 'No hay una cuenta Administrador o Anfitrión para probar los movimientos.');
$entradaCompra = [
    'operacion' => 'crear',
    'idProveedor' => (string) $idProveedor,
    'idAlmacenDestino' => (string) $idAlmacen,
    'fechaCompra' => '2026-12-18',
    'moneda' => 'PEN',
    'observaciones' => 'Compra de prueba',
    'lineas' => [
        ['idArticulo' => (string) $idArticulo, 'cantidadSolicitada' => '2',
            'costoUnitario' => '12.30', 'fechaVencimiento' => ''],
        ['idArticulo' => (string) $idArticulo, 'cantidadSolicitada' => '1',
            'costoUnitario' => '13.00', 'fechaVencimiento' => ''],
    ],
];
$preparadaCompra = gestaloPrepararDatosCompra($pdo, 1, 'Empresa de prueba', $entradaCompra);
$resultadoCompra = gestaloProcesarCompra($pdo, 1, $idCuentaCompra, $preparadaCompra, 'Empresa de prueba');
$idCompraPrueba = (int) $resultadoCompra['idCompra'];
$compraBorrador = gestaloBuscarCompra($pdo, 1, $idCompraPrueba);
verificarCrudMysql($compraBorrador !== null && $compraBorrador['estado'] === 'borrador'
    && count($compraBorrador['lineas']) === 2,
    'No crea un borrador de compra con líneas mediante las vistas.');
$entradaEdicion = gestaloCompraDatosFormulario($compraBorrador);
$entradaEdicion['operacion'] = 'editar';
$entradaEdicion['idCompra'] = (string) $idCompraPrueba;
$entradaEdicion['lineas'][0]['cantidadSolicitada'] = '3';
$entradaEdicion['lineas'][1]['eliminar'] = '1';
$preparadaEdicion = gestaloPrepararDatosCompra($pdo, 1, 'Empresa de prueba', $entradaEdicion);
gestaloProcesarCompra($pdo, 1, $idCuentaCompra, $preparadaEdicion, 'Empresa de prueba');
$compraEditada = gestaloBuscarCompra($pdo, 1, $idCompraPrueba);
verificarCrudMysql($compraEditada !== null && count($compraEditada['lineas']) === 1
    && (int) $compraEditada['lineas'][0]['cantidadSolicitada'] === 3,
    'No actualiza y quita líneas de un borrador mediante la vista.');
$proveedorCompraAntes = gestaloBuscarProveedor($pdo, 1, $idProveedor);
gestaloCambiarHabilitadoProveedor($pdo, 1, $idProveedor, false, $proveedorCompraAntes);
try {
    gestaloPrepararDatosCompra($pdo, 1, 'Empresa de prueba', [
        'operacion' => 'ordenar',
        'idCompra' => (string) $idCompraPrueba,
    ]);
    throw new RuntimeException('Permite ordenar una compra con proveedor inhabilitado.');
} catch (DomainException $e) {
    verificarCrudMysql(str_contains($e->getMessage(), 'proveedor'),
        'No informa que el proveedor debe estar habilitado para ordenar.');
}
gestaloCambiarHabilitadoProveedor(
    $pdo,
    1,
    $idProveedor,
    true,
    gestaloBuscarProveedor($pdo, 1, $idProveedor)
);
$preparadaOrden = gestaloPrepararDatosCompra($pdo, 1, 'Empresa de prueba', [
    'operacion' => 'ordenar',
    'idCompra' => (string) $idCompraPrueba,
]);
gestaloProcesarCompra($pdo, 1, $idCuentaCompra, $preparadaOrden, 'Empresa de prueba');
$compraOrdenada = gestaloBuscarCompra($pdo, 1, $idCompraPrueba);
verificarCrudMysql($compraOrdenada !== null && $compraOrdenada['estado'] === 'ordenada',
    'No ordena un borrador con referencias habilitadas.');
$idDetalleCompra = (string) $compraOrdenada['lineas'][0]['idDetalleCompra'];
$preparadaRecepcion = gestaloPrepararDatosCompra($pdo, 1, 'Empresa de prueba', [
    'operacion' => 'recibir',
    'tipoMovimiento' => 'recepcion',
    'idDetalleCompra' => $idDetalleCompra,
    'cantidad' => '1',
    'motivo' => '',
]);
$resultadoRecepcion = gestaloProcesarCompra(
    $pdo,
    1,
    $idCuentaCompra,
    $preparadaRecepcion,
    'Empresa de prueba'
);
verificarCrudMysql($resultadoRecepcion['operacion'] === 'recibir'
    && empty($resultadoRecepcion['compraCompleta']),
    'No admite una recepción parcial desde Compras.');
try {
    gestaloPrepararDatosCompra($pdo, 1, 'Empresa de prueba', [
        'operacion' => 'cancelar',
        'idCompra' => (string) $idCompraPrueba,
    ]);
    throw new RuntimeException('Permite cancelar unidades recibidas sin elegir conservarlas o devolverlas.');
} catch (InvalidArgumentException $e) {
    verificarCrudMysql(str_contains($e->getMessage(), 'Elige si conservar o devolver'),
        'No solicita una decisión explícita sobre las unidades recibidas.');
}
$preparadaRecepcionCompleta = gestaloPrepararDatosCompra($pdo, 1, 'Empresa de prueba', [
    'operacion' => 'recibir',
    'tipoMovimiento' => 'recepcion',
    'idDetalleCompra' => $idDetalleCompra,
    'cantidad' => '2',
    'motivo' => '',
]);
gestaloProcesarCompra(
    $pdo,
    1,
    $idCuentaCompra,
    $preparadaRecepcionCompleta,
    'Empresa de prueba'
);
$compraCompleta = gestaloBuscarCompra($pdo, 1, $idCompraPrueba);
verificarCrudMysql($compraCompleta !== null && $compraCompleta['estado'] === 'recibida',
    'No marca como recibida la compra al completar sus líneas.');
try {
    gestaloPrepararDatosCompra($pdo, 1, 'Empresa de prueba', [
        'operacion' => 'cancelar',
        'idCompra' => (string) $idCompraPrueba,
    ]);
    throw new RuntimeException('Permite cancelar una compra recibida sin decidir el destino de sus unidades.');
} catch (InvalidArgumentException $e) {
    verificarCrudMysql(str_contains($e->getMessage(), 'Elige si conservar o devolver'),
        'No solicita una decisión explícita para cancelar una compra completamente recibida.');
}
$preparadaDevolucion = gestaloPrepararDatosCompra($pdo, 1, 'Empresa de prueba', [
    'operacion' => 'cancelar',
    'idCompra' => (string) $idCompraPrueba,
    'manejoRecibido' => 'devolver',
]);
gestaloProcesarCompra($pdo, 1, $idCuentaCompra, $preparadaDevolucion, 'Empresa de prueba');
$compraDevuelta = gestaloBuscarCompra($pdo, 1, $idCompraPrueba);
verificarCrudMysql($compraDevuelta !== null && $compraDevuelta['estado'] === 'cancelada'
    && (int) $compraDevuelta['lineas'][0]['cantidadDevuelta'] === 3
    && (int) $compraDevuelta['lineas'][0]['cantidadEnAlmacen'] === 0,
    'No cancela una compra completamente recibida ni registra todas sus devoluciones.');

$entradaCompraRetenida = $entradaCompra;
$entradaCompraRetenida['observaciones'] = 'Compra para conservar unidades';
$entradaCompraRetenida['lineas'] = [[
    'idArticulo' => (string) $idArticulo,
    'cantidadSolicitada' => '2',
    'costoUnitario' => '4.00',
    'fechaVencimiento' => '',
]];
$preparadaCompraRetenida = gestaloPrepararDatosCompra(
    $pdo,
    1,
    'Empresa de prueba',
    $entradaCompraRetenida
);
$resultadoCompraRetenida = gestaloProcesarCompra(
    $pdo,
    1,
    $idCuentaCompra,
    $preparadaCompraRetenida,
    'Empresa de prueba'
);
$idCompraRetenida = (int) $resultadoCompraRetenida['idCompra'];
$preparadaOrdenRetenida = gestaloPrepararDatosCompra($pdo, 1, 'Empresa de prueba', [
    'operacion' => 'ordenar',
    'idCompra' => (string) $idCompraRetenida,
]);
gestaloProcesarCompra($pdo, 1, $idCuentaCompra, $preparadaOrdenRetenida, 'Empresa de prueba');
$compraRetenida = gestaloBuscarCompra($pdo, 1, $idCompraRetenida);
$idDetalleRetenido = (string) $compraRetenida['lineas'][0]['idDetalleCompra'];
$preparadaRecepcionRetenida = gestaloPrepararDatosCompra($pdo, 1, 'Empresa de prueba', [
    'operacion' => 'recibir',
    'tipoMovimiento' => 'recepcion',
    'idDetalleCompra' => $idDetalleRetenido,
    'cantidad' => '1',
    'motivo' => '',
]);
gestaloProcesarCompra($pdo, 1, $idCuentaCompra, $preparadaRecepcionRetenida, 'Empresa de prueba');
$preparadaRecepcionFinal = gestaloPrepararDatosCompra($pdo, 1, 'Empresa de prueba', [
    'operacion' => 'recibir',
    'tipoMovimiento' => 'recepcion',
    'idDetalleCompra' => $idDetalleRetenido,
    'cantidad' => '1',
    'motivo' => '',
]);
gestaloProcesarCompra($pdo, 1, $idCuentaCompra, $preparadaRecepcionFinal, 'Empresa de prueba');
$unidadRetenida = $pdo->prepare(
    'SELECT idUnidad FROM vw_gestalo_unidades_inventario
     WHERE idEmpresa = ? AND idDetalleCompra = ?'
);
$unidadRetenida->execute([1, $idDetalleRetenido]);
$idUnidadRetenida = (string) $unidadRetenida->fetchColumn();
$preparadaBaja = gestaloPrepararDatosMovimiento($pdo, 1, 'Empresa de prueba', [
    'tipoMovimiento' => 'baja',
    'idArticulo' => (string) $idArticulo,
    'idUnidades' => [$idUnidadRetenida],
    'motivo' => 'Prueba de disponibilidad',
]);
gestaloRegistrarMovimientoInventario(
    $pdo,
    1,
    $idCuentaCompra,
    $preparadaBaja,
    'Empresa de prueba'
);
try {
    gestaloPrepararDatosCompra($pdo, 1, 'Empresa de prueba', [
        'operacion' => 'cancelar',
        'idCompra' => (string) $idCompraRetenida,
        'manejoRecibido' => 'devolver',
    ]);
    throw new RuntimeException('Permite devolver sin unidades sustitutas suficientes.');
} catch (DomainException $e) {
    verificarCrudMysql(str_contains($e->getMessage(), 'Falta 1 unidad'),
        'No informa cuántas unidades sustitutas faltan para completar la devolución.');
}
$entradaCompraSustituta = $entradaCompra;
$entradaCompraSustituta['observaciones'] = 'Compra para probar una unidad sustituta';
$entradaCompraSustituta['lineas'] = [[
    'idArticulo' => (string) $idArticulo,
    'cantidadSolicitada' => '1',
    'costoUnitario' => '4.00',
    'fechaVencimiento' => '',
]];
$preparadaCompraSustituta = gestaloPrepararDatosCompra(
    $pdo,
    1,
    'Empresa de prueba',
    $entradaCompraSustituta
);
$resultadoCompraSustituta = gestaloProcesarCompra(
    $pdo,
    1,
    $idCuentaCompra,
    $preparadaCompraSustituta,
    'Empresa de prueba'
);
$idCompraSustituta = (int) $resultadoCompraSustituta['idCompra'];
$preparadaOrdenSustituta = gestaloPrepararDatosCompra($pdo, 1, 'Empresa de prueba', [
    'operacion' => 'ordenar',
    'idCompra' => (string) $idCompraSustituta,
]);
gestaloProcesarCompra($pdo, 1, $idCuentaCompra, $preparadaOrdenSustituta, 'Empresa de prueba');
$compraSustituta = gestaloBuscarCompra($pdo, 1, $idCompraSustituta);
$idDetalleSustituto = (string) $compraSustituta['lineas'][0]['idDetalleCompra'];
$preparadaRecepcionSustituta = gestaloPrepararDatosCompra($pdo, 1, 'Empresa de prueba', [
    'operacion' => 'recibir',
    'tipoMovimiento' => 'recepcion',
    'idDetalleCompra' => $idDetalleSustituto,
    'cantidad' => '1',
    'motivo' => '',
]);
gestaloProcesarCompra($pdo, 1, $idCuentaCompra, $preparadaRecepcionSustituta, 'Empresa de prueba');
$preparadaDevolucionSustituida = gestaloPrepararDatosCompra($pdo, 1, 'Empresa de prueba', [
    'operacion' => 'cancelar',
    'idCompra' => (string) $idCompraRetenida,
    'manejoRecibido' => 'devolver',
]);
verificarCrudMysql($preparadaDevolucionSustituida['confirmacionObligatoria'] === true
    && $preparadaDevolucionSustituida['datos']['planDevolucion'][0]['cantidadDirecta'] === 1
    && $preparadaDevolucionSustituida['datos']['planDevolucion'][0]['sustituciones'][0]['cantidad'] === 1
    && count(array_filter(
        $preparadaDevolucionSustituida['detalles'],
        static fn(array $detalle): bool => !empty($detalle['advertencia'])
    )) > 0,
    'No prepara y advierte que se descontará una unidad sustituta del mismo artículo.');

$confirmacionesAntes = gestaloConfirmacionesHabilitadas($pdo, 1);
$postAntes = $_POST;
$confirmacionesSesionAntes = $_SESSION['gestalo_confirmaciones'] ?? null;
$confirmadoSustitucion = null;
try {
    gestaloGuardarPreferenciaConfirmaciones($pdo, 1, false);
    $_SESSION['gestalo_confirmaciones'] = [];
    $_POST = [
        'operacion' => 'cancelar',
        'idCompra' => (string) $idCompraRetenida,
        'manejoRecibido' => 'devolver',
    ];
    $estadoConfirmacion = [
        'aceptada' => false,
        'cancelada' => false,
        'confirmacionOmitida' => false,
        'pendiente' => null,
        'error' => '',
        'sinCambios' => false,
    ];
    $procesadaSinConfirmar = gestaloConfirmarProcesamiento(
        $estadoConfirmacion,
        $pdo,
        'inventario_compra',
        1,
        'Empresa de prueba'
    );
    verificarCrudMysql(!$procesadaSinConfirmar && $estadoConfirmacion['pendiente'] !== null,
        'Omite la confirmación obligatoria aunque la empresa desactive las confirmaciones.');
    $confirmadoSustitucion = $estadoConfirmacion['pendiente'];
} finally {
    gestaloGuardarPreferenciaConfirmaciones($pdo, 1, $confirmacionesAntes);
    $_POST = $postAntes;
    if ($confirmacionesSesionAntes === null) {
        unset($_SESSION['gestalo_confirmaciones']);
    } else {
        $_SESSION['gestalo_confirmaciones'] = $confirmacionesSesionAntes;
    }
}
gestaloProcesarCompra($pdo, 1, $idCuentaCompra, $confirmadoSustitucion, 'Empresa de prueba');
$compraRetenidaCancelada = gestaloBuscarCompra($pdo, 1, $idCompraRetenida);
$compraSustitutaDespues = gestaloBuscarCompra($pdo, 1, $idCompraSustituta);
verificarCrudMysql($compraRetenidaCancelada['estado'] === 'cancelada'
    && (int) $compraRetenidaCancelada['lineas'][0]['cantidadDevuelta'] === 2
    && (int) $compraRetenidaCancelada['lineas'][0]['cantidadEnAlmacen'] === 0
    && $compraSustitutaDespues['estado'] === 'recibida'
    && (int) $compraSustitutaDespues['lineas'][0]['cantidadDevuelta'] === 0
    && (int) $compraSustitutaDespues['lineas'][0]['cantidadEnAlmacen'] === 0,
    'No devuelve con una unidad sustituta, descuenta inventario y conserva la compra de origen.');
$catalogo = gestaloListarPlataformas($pdo, 1);
verificarCrudMysql(count($catalogo) >= 2, 'Faltan plataformas para la prueba.');
$elegidas = [(string) $catalogo[0]['idPlataforma'], (string) $catalogo[1]['idPlataforma']];
gestaloGuardarPlataformas($pdo, 1, $elegidas, $catalogo);
$guardadas = gestaloListarPlataformas($pdo, 1);
verificarCrudMysql($guardadas[0]['habilitado'] === 1 && $guardadas[1]['habilitado'] === 1,
    'No guarda plataformas mediante las vistas y procedimientos.');
$idPlataforma = (int) $guardadas[0]['idPlataforma'];
$configuracion = ['modalidadCobro' => 'suscripcion', 'monto' => '15.00', 'moneda' => 'PEN',
    'frecuenciaCobro' => 'mensual', 'vigenteDesde' => '2026-01-01'];
$antesConfiguracion = gestaloDatosConfiguracionPlataforma($pdo, 1, $idPlataforma);
gestaloGuardarConfiguracionPlataforma($pdo, 1, $idPlataforma, $configuracion, $antesConfiguracion);
$configurada = gestaloDatosConfiguracionPlataforma($pdo, 1, $idPlataforma);
verificarCrudMysql($configurada['configuracion']['frecuenciaCobro'] === 'mensual',
    'No guarda la configuración mediante vistas con la cuenta limitada.');
gestaloGuardarConfiguracionPlataforma($pdo, 1, $idPlataforma, ['modalidadCobro' => 'gratuito'], $configurada);
verificarCrudMysql(gestaloDatosConfiguracionPlataforma($pdo, 1, $idPlataforma)['configuracion']['frecuenciaCobro'] === null,
    'No actualiza la configuración mediante la vista.');
gestaloGuardarPlataformas($pdo, 1, [], $guardadas);
verificarCrudMysql(gestaloListarPlataformas($pdo, 1)[0]['habilitado'] === 0,
    'No desmarca plataformas con la cuenta limitada.');

$origen = gestaloCrearInmueble($pdo, 1, 'Casa prueba', 'Calle 1', 'America/Lima', '15:00', '11:00');
$destino = gestaloCrearInmueble($pdo, 1, 'Casa destino', 'Calle 2', 'America/Lima', '15:00', '11:00');
$alojamiento = gestaloCrearAlojamiento($pdo, 1, $origen, 'Cuarto', true, true, '', 'PEN', '100.00');
verificarCrudMysql($origen > 0 && $alojamiento > 0, 'No devuelve los identificadores creados por las vistas.');
verificarCrudMysql(count(gestaloListarInmuebles($pdo, 1)) === 2, 'No lista los inmuebles de la empresa.');
verificarCrudMysql(count(gestaloListarInmueblesNoEliminados($pdo, 1)) === 2
    && count(gestaloListarEstadosAlojamientos($pdo, 1)) === 1
    && count(gestaloListarAlojamientos($pdo, 1)) === 1, 'No lista inmuebles o alojamientos mediante las vistas.');
verificarCrudMysql(gestaloBuscarInmueble($pdo, 2, $origen) === null, 'Expone inmuebles de otra empresa.');

$confirmados = gestaloDatosEdicionInmueble($pdo, 1, $origen);
gestaloActualizarInmueble($pdo, 1, $origen, 'Casa editada', 'Calle 3', 'America/Lima', '15:00', '11:00', null, $confirmados);
gestaloCambiarHabilitadoInmueble($pdo, 1, $origen, false);
gestaloCambiarHabilitadoInmueble($pdo, 1, $origen, false);
verificarCrudMysql((int) gestaloBuscarInmueble($pdo, 1, $origen)['habilitado'] === 0, 'No cambia el estado del inmueble.');
gestaloActualizarAlojamiento($pdo, 1, $alojamiento, $destino, 'Cuarto editado', true, false, 'Descripcion', 'USD', '12.30');
gestaloCambiarHabilitadoAlojamiento($pdo, 1, $alojamiento, true);
gestaloCambiarHabilitadoAlojamiento($pdo, 1, $alojamiento, true);
$datos = gestaloBuscarDatosAlojamiento($pdo, 1, $alojamiento);
verificarCrudMysql($datos !== null && (int) $datos['idInmueble'] === $destino
    && $datos['precio'] === '12.30' && (int) $datos['habilitado'] === 1,
    'No actualiza el alojamiento mediante la vista.');

$preparados = gestaloPrepararEliminacionAlojamiento($pdo, 1, $destino, $alojamiento);
gestaloEliminarAlojamiento($pdo, 1, $destino, $alojamiento, $preparados);
verificarCrudMysql(gestaloBuscarDatosAlojamiento($pdo, 1, $alojamiento) === null, 'No elimina logicamente el alojamiento.');
gestaloEliminarInmueble($pdo, 1, $origen, 'solo');
verificarCrudMysql(gestaloBuscarInmueble($pdo, 1, $origen) === null, 'No elimina logicamente el inmueble.');

$unidadDatos = ['nombre' => 'Alojamiento completo', 'descripcion' => '', 'tipoMoneda' => 'PEN',
    'precio' => '25.00', 'disponible' => true, 'habilitado' => true];
$unidad = gestaloCrearInmueble($pdo, 1, 'Unidad completa', 'Calle 4', 'America/Lima', '15:00', '11:00', true, $unidadDatos);
$unidadAntes = gestaloDatosEdicionInmueble($pdo, 1, $unidad);
$unidadDatos['nombre'] = 'Unidad editada';
gestaloActualizarInmueble($pdo, 1, $unidad, 'Unidad actualizada', 'Calle 5', 'America/Lima', '15:00', '11:00', $unidadDatos, $unidadAntes);
$unidadActual = gestaloDatosEdicionInmueble($pdo, 1, $unidad);
verificarCrudMysql($unidadActual['alojamiento']['nombreAlojamiento'] === 'Unidad actualizada',
    'No actualiza conjuntamente el inmueble y su alojamiento.');
gestaloEliminarInmueble($pdo, 1, $unidad, 'todos', null, gestaloPrepararEliminacionInmueble($pdo, 1, $unidad, 'todos'));
verificarCrudMysql(gestaloBuscarDatosAlojamiento($pdo, 1, (int) $unidadActual['alojamiento']['idAlojamiento']) === null,
    'No elimina conjuntamente el inmueble y su alojamiento.');

$pdo->beginTransaction();
gestaloBloquearEmpresa($pdo, 1);
$otra = new PDO($dsn, $usuario, $password, $opciones);
$otra->exec('SET innodb_lock_wait_timeout = 1');
$otra->beginTransaction();
try {
    gestaloBloquearEmpresa($otra, 1);
    throw new RuntimeException('El procedimiento no mantiene el bloqueo de la empresa.');
} catch (PDOException $e) {
    verificarCrudMysql((int) ($e->errorInfo[1] ?? 0) === 1205, 'Error inesperado al comprobar el bloqueo.');
} finally {
    $otra->rollBack();
    $pdo->rollBack();
}

echo "CRUD, permisos y bloqueo con MySQL: correctos.\n";
