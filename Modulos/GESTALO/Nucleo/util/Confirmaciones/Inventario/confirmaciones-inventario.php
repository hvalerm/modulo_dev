<?php
require_once __DIR__ . '/confirmaciones-inventario-categorias.php';
require_once __DIR__ . '/confirmaciones-inventario-articulos.php';
require_once __DIR__ . '/confirmaciones-inventario-operaciones.php';
function gestaloDatosConfirmacionInventario(
    PDO $pdo, string $accion, int $idEmpresa, string $nombreEmpresa, ?array $plataformaActual,
    Closure $entero, Closure $texto, Closure $check
): array {
    switch ($accion) {
        case 'categoria_crear':
        case 'categoria_crear_sugeridas':
        case 'categoria_actualizar':
        case 'categoria_habilitar':
            return gestaloConfirmacionInventarioCategorias($pdo, $accion, $idEmpresa, $nombreEmpresa, $plataformaActual, $entero, $texto, $check);
        case 'articulo_crear_sugeridos':
        case 'articulo_crear':
        case 'articulo_actualizar':
        case 'articulo_habilitar':
            return gestaloConfirmacionInventarioArticulos($pdo, $accion, $idEmpresa, $nombreEmpresa, $plataformaActual, $entero, $texto, $check);
        case 'almacen_crear':
        case 'almacen_actualizar':
        case 'almacen_habilitar':
        case 'proveedor_crear':
        case 'proveedor_actualizar':
        case 'proveedor_habilitar':
        case 'inventario_movimiento':
        case 'inventario_compra':
        case 'inventario_solicitud_resolver':
            return gestaloConfirmacionInventarioOperaciones($pdo, $accion, $idEmpresa, $nombreEmpresa, $plataformaActual, $entero, $texto, $check);
        default:
            throw new InvalidArgumentException('La acción indicada no está disponible.');
    }
}
