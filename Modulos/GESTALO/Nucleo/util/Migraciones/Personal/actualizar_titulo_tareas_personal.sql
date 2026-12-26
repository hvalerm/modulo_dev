-- Migracion pendiente para instalaciones existentes de GESTALO.
-- No ejecutar hasta contar con aprobacion y respaldo de la base real.
-- Revisar estado, dependencias y permisos; acordar suspension de escrituras.
-- El DDL no es atomico y no debe repetirse sin verificar el resultado previo.
-- Las tareas historicas conservan NULL en titulo y mantienen su descripcion.

ALTER TABLE personal_tarea
    ADD COLUMN titulo VARCHAR(150) NULL AFTER fechaYHora;

CREATE OR REPLACE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_personal_tarea AS
SELECT idTarea, idEmpresa, idPersonal, idEstancia, fechaYHora, titulo, descripcion, prioridad,
       tipoDestino, idDestino, estado, eliminado, fechaEliminacion
FROM personal_tarea;

DROP TRIGGER IF EXISTS trg_personal_tarea_insert;
CREATE TRIGGER trg_personal_tarea_insert
AFTER INSERT ON personal_tarea FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (NEW.idEmpresa, 'personal_tarea', 'INSERT', NULL,
    JSON_OBJECT('idTarea', NEW.idTarea, 'idEmpresa', NEW.idEmpresa, 'idPersonal', NEW.idPersonal,
        'idEstancia', NEW.idEstancia, 'fechaYHora', NEW.fechaYHora, 'titulo', NEW.titulo,
        'descripcion', NEW.descripcion, 'prioridad', NEW.prioridad, 'tipoDestino', NEW.tipoDestino,
        'idDestino', NEW.idDestino, 'estado', NEW.estado, 'eliminado', NEW.eliminado,
        'fechaEliminacion', NEW.fechaEliminacion));

DROP TRIGGER IF EXISTS trg_personal_tarea_update;
CREATE TRIGGER trg_personal_tarea_update
AFTER UPDATE ON personal_tarea FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (NEW.idEmpresa, 'personal_tarea', 'UPDATE',
    JSON_OBJECT('idTarea', OLD.idTarea, 'idEmpresa', OLD.idEmpresa, 'idPersonal', OLD.idPersonal,
        'idEstancia', OLD.idEstancia, 'fechaYHora', OLD.fechaYHora, 'titulo', OLD.titulo,
        'descripcion', OLD.descripcion, 'prioridad', OLD.prioridad, 'tipoDestino', OLD.tipoDestino,
        'idDestino', OLD.idDestino, 'estado', OLD.estado, 'eliminado', OLD.eliminado,
        'fechaEliminacion', OLD.fechaEliminacion),
    JSON_OBJECT('idTarea', NEW.idTarea, 'idEmpresa', NEW.idEmpresa, 'idPersonal', NEW.idPersonal,
        'idEstancia', NEW.idEstancia, 'fechaYHora', NEW.fechaYHora, 'titulo', NEW.titulo,
        'descripcion', NEW.descripcion, 'prioridad', NEW.prioridad, 'tipoDestino', NEW.tipoDestino,
        'idDestino', NEW.idDestino, 'estado', NEW.estado, 'eliminado', NEW.eliminado,
        'fechaEliminacion', NEW.fechaEliminacion));

DROP TRIGGER IF EXISTS trg_personal_tarea_delete;
CREATE TRIGGER trg_personal_tarea_delete
AFTER DELETE ON personal_tarea FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (OLD.idEmpresa, 'personal_tarea', 'DELETE',
    JSON_OBJECT('idTarea', OLD.idTarea, 'idEmpresa', OLD.idEmpresa, 'idPersonal', OLD.idPersonal,
        'idEstancia', OLD.idEstancia, 'fechaYHora', OLD.fechaYHora, 'titulo', OLD.titulo,
        'descripcion', OLD.descripcion, 'prioridad', OLD.prioridad, 'tipoDestino', OLD.tipoDestino,
        'idDestino', OLD.idDestino, 'estado', OLD.estado, 'eliminado', OLD.eliminado,
        'fechaEliminacion', OLD.fechaEliminacion),
    NULL);
