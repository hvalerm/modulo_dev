-- Migracion pendiente para instalaciones existentes de GESTALO.
-- No ejecutar hasta contar con aprobacion y respaldo de la base real.
-- Conserva las fechas y horas historicas; las nuevas tareas usan medianoche.

ALTER TABLE personal_tarea
    MODIFY idEstancia INT NULL,
    ADD COLUMN tipoDestino VARCHAR(20) NULL AFTER fechaYHora,
    ADD COLUMN idDestino INT NULL AFTER tipoDestino,
    ADD COLUMN prioridad INT NOT NULL DEFAULT 1 AFTER descripcion;

UPDATE personal_tarea
SET tipoDestino = 'reserva',
    idDestino = idEstancia;

UPDATE personal_tarea AS t
INNER JOIN (
    SELECT idTarea,
           ROW_NUMBER() OVER (PARTITION BY idEmpresa, DATE(fechaYHora) ORDER BY idTarea) AS numeroPrioridad
    FROM personal_tarea
) AS secuencia ON secuencia.idTarea = t.idTarea
SET t.prioridad = secuencia.numeroPrioridad;

ALTER TABLE personal_tarea
    MODIFY tipoDestino VARCHAR(20) NOT NULL,
    MODIFY idDestino INT NOT NULL,
    MODIFY prioridad INT NOT NULL,
    ADD CONSTRAINT chk_personal_tarea_prioridad CHECK (prioridad >= 1),
    ADD CONSTRAINT chk_personal_tarea_destino CHECK (
        (tipoDestino = 'reserva' AND idEstancia IS NOT NULL AND idDestino IS NOT NULL)
        OR (tipoDestino IN ('alojamiento', 'inmueble') AND idEstancia IS NULL AND idDestino IS NOT NULL)
    );

CREATE OR REPLACE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_personal_tarea AS
SELECT idTarea, idEmpresa, idPersonal, idEstancia, fechaYHora, descripcion, prioridad,
       tipoDestino, idDestino, estado, eliminado, fechaEliminacion
FROM personal_tarea;

DROP TRIGGER IF EXISTS trg_personal_tarea_insert;
CREATE TRIGGER trg_personal_tarea_insert
AFTER INSERT ON personal_tarea FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (NEW.idEmpresa, 'personal_tarea', 'INSERT', NULL,
    JSON_OBJECT('idTarea', NEW.idTarea, 'idEmpresa', NEW.idEmpresa, 'idPersonal', NEW.idPersonal,
        'idEstancia', NEW.idEstancia, 'fechaYHora', NEW.fechaYHora, 'descripcion', NEW.descripcion,
        'prioridad', NEW.prioridad, 'tipoDestino', NEW.tipoDestino, 'idDestino', NEW.idDestino,
        'estado', NEW.estado, 'eliminado', NEW.eliminado, 'fechaEliminacion', NEW.fechaEliminacion));

DROP TRIGGER IF EXISTS trg_personal_tarea_update;
CREATE TRIGGER trg_personal_tarea_update
AFTER UPDATE ON personal_tarea FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (NEW.idEmpresa, 'personal_tarea', 'UPDATE',
    JSON_OBJECT('idTarea', OLD.idTarea, 'idEmpresa', OLD.idEmpresa, 'idPersonal', OLD.idPersonal,
        'idEstancia', OLD.idEstancia, 'fechaYHora', OLD.fechaYHora, 'descripcion', OLD.descripcion,
        'prioridad', OLD.prioridad, 'tipoDestino', OLD.tipoDestino, 'idDestino', OLD.idDestino,
        'estado', OLD.estado, 'eliminado', OLD.eliminado, 'fechaEliminacion', OLD.fechaEliminacion),
    JSON_OBJECT('idTarea', NEW.idTarea, 'idEmpresa', NEW.idEmpresa, 'idPersonal', NEW.idPersonal,
        'idEstancia', NEW.idEstancia, 'fechaYHora', NEW.fechaYHora, 'descripcion', NEW.descripcion,
        'prioridad', NEW.prioridad, 'tipoDestino', NEW.tipoDestino, 'idDestino', NEW.idDestino,
        'estado', NEW.estado, 'eliminado', NEW.eliminado, 'fechaEliminacion', NEW.fechaEliminacion));

DROP TRIGGER IF EXISTS trg_personal_tarea_delete;
CREATE TRIGGER trg_personal_tarea_delete
AFTER DELETE ON personal_tarea FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (OLD.idEmpresa, 'personal_tarea', 'DELETE',
    JSON_OBJECT('idTarea', OLD.idTarea, 'idEmpresa', OLD.idEmpresa, 'idPersonal', OLD.idPersonal,
        'idEstancia', OLD.idEstancia, 'fechaYHora', OLD.fechaYHora, 'descripcion', OLD.descripcion,
        'prioridad', OLD.prioridad, 'tipoDestino', OLD.tipoDestino, 'idDestino', OLD.idDestino,
        'estado', OLD.estado, 'eliminado', OLD.eliminado, 'fechaEliminacion', OLD.fechaEliminacion),
    NULL);
