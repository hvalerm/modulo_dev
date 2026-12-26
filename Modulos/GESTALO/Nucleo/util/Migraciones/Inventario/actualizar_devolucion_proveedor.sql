-- Ejecutar en instalaciones existentes antes de desplegar Compras y recepcion.
-- Agrega solo el tipo de movimiento autorizado; no cambia otros objetos.
ALTER TABLE movimientos_inventario
MODIFY COLUMN tipoMovimiento ENUM(
    'recepcion',
    'traslado',
    'asignacion_inmueble',
    'consumo',
    'inicio_mantenimiento',
    'fin_mantenimiento',
    'baja',
    'devolucion_proveedor',
    'perdida',
    'ajuste'
) NOT NULL;
