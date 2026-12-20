-- Preparacion pendiente: extender personal_tarea para crear tareas clasificadas
-- y vinculadas a estancia, alojamiento o inmueble.
-- No ejecutar hasta aprobar la escritura sobre la base real.

ALTER TABLE personal_tarea
    MODIFY idEstancia INT NULL,
    ADD COLUMN tipoTarea VARCHAR(30) NOT NULL DEFAULT 'personalizadas'
        AFTER fechaYHora,
    ADD COLUMN prioridad VARCHAR(20) NOT NULL DEFAULT 'normal'
        AFTER descripcion,
    ADD COLUMN tipoDestino VARCHAR(20) NULL
        AFTER prioridad,
    ADD COLUMN idDestino INT NULL
        AFTER tipoDestino,
    ADD CONSTRAINT chk_personal_tarea_tipo
        CHECK (tipoTarea IN ('operativas', 'mantenimiento', 'limpieza',
                            'recepcion', 'inventario', 'administrativas', 'personalizadas')),
    ADD CONSTRAINT chk_personal_tarea_prioridad
        CHECK (prioridad IN ('baja', 'normal', 'alta', 'urgente')),
    ADD CONSTRAINT chk_personal_tarea_destino
        CHECK (
            (tipoDestino = 'estancia' AND idEstancia IS NOT NULL AND idDestino IS NOT NULL)
            OR (tipoDestino = 'alojamiento' AND idEstancia IS NULL AND idDestino IS NOT NULL)
            OR (tipoDestino = 'inmueble' AND idEstancia IS NULL AND idDestino IS NOT NULL)
        );

CREATE OR REPLACE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_personal_tarea AS
SELECT idTarea, idEmpresa, idPersonal, idEstancia, tipoTarea, prioridad,
       tipoDestino, idDestino, fechaYHora, descripcion, estado, eliminado, fechaEliminacion
FROM personal_tarea;
