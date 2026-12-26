-- Ejecutar una sola vez en la base GESTALO existente, previa copia de seguridad.
-- Confirmar antes que las columnas y la restriccion aun no existen.
-- Los inmuebles existentes quedan sin horarios hasta que se configuren.
-- Revisar SHOW CREATE VIEW y conservar el DEFINER apropiado al alterar la vista.
-- Antes de continuar, respaldar SHOW CREATE TRIGGER de los tres disparadores
-- de auditoria y comprobar que coincidan con el esquema oficial. Detener
-- escrituras durante toda la migracion; no usar ejecucion que ignore errores.
-- Verificar los privilegios DDL necesarios, incluidos ALTER, CREATE VIEW,
-- DROP, SHOW VIEW y TRIGGER, y SELECT sobre las tablas de la vista. Los
-- DEFINER deben conservar permisos sobre los objetos que usan.
-- MySQL confirma automaticamente el ALTER TABLE; si la vista falla, corregirla
-- por separado sin volver a ejecutar el ALTER TABLE.
-- DROP/CREATE TRIGGER tampoco es atomico: si falla, restaurar el disparador
-- desde el respaldo antes de reanudar escrituras.
ALTER TABLE inmuebles
    ADD COLUMN horaEntrada TIME NULL,
    ADD COLUMN horaSalida TIME NULL,
    ADD CONSTRAINT chk_inmuebles_horarios CHECK (
        (horaEntrada IS NULL AND horaSalida IS NULL)
        OR (horaEntrada IS NOT NULL AND horaSalida IS NOT NULL
            AND horaEntrada BETWEEN '00:00:00' AND '23:59:59'
            AND horaSalida BETWEEN '00:00:00' AND '23:59:59'
            AND SECOND(horaEntrada) = 0 AND SECOND(horaSalida) = 0)
    );

ALTER ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_inmuebles AS
SELECT idInmueble, idEmpresa, nombreInmueble, direccionInmueble, zonaHoraria,
       horaEntrada, horaSalida, habilitado, esAlojamiento, eliminado, fechaEliminacion
FROM inmuebles;

DROP TRIGGER trg_inmuebles_insert;
CREATE TRIGGER trg_inmuebles_insert
AFTER INSERT ON inmuebles FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (NEW.idEmpresa, 'inmuebles', 'INSERT', NULL, JSON_OBJECT('idInmueble', NEW.idInmueble, 'idEmpresa', NEW.idEmpresa, 'nombreInmueble', NEW.nombreInmueble, 'direccionInmueble', NEW.direccionInmueble, 'zonaHoraria', NEW.zonaHoraria, 'horaEntrada', NEW.horaEntrada, 'horaSalida', NEW.horaSalida, 'habilitado', NEW.habilitado, 'esAlojamiento', NEW.esAlojamiento, 'eliminado', NEW.eliminado, 'fechaEliminacion', NEW.fechaEliminacion));

DROP TRIGGER trg_inmuebles_update;
CREATE TRIGGER trg_inmuebles_update
AFTER UPDATE ON inmuebles FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (NEW.idEmpresa, 'inmuebles', 'UPDATE', JSON_OBJECT('idInmueble', OLD.idInmueble, 'idEmpresa', OLD.idEmpresa, 'nombreInmueble', OLD.nombreInmueble, 'direccionInmueble', OLD.direccionInmueble, 'zonaHoraria', OLD.zonaHoraria, 'horaEntrada', OLD.horaEntrada, 'horaSalida', OLD.horaSalida, 'habilitado', OLD.habilitado, 'esAlojamiento', OLD.esAlojamiento, 'eliminado', OLD.eliminado, 'fechaEliminacion', OLD.fechaEliminacion), JSON_OBJECT('idInmueble', NEW.idInmueble, 'idEmpresa', NEW.idEmpresa, 'nombreInmueble', NEW.nombreInmueble, 'direccionInmueble', NEW.direccionInmueble, 'zonaHoraria', NEW.zonaHoraria, 'horaEntrada', NEW.horaEntrada, 'horaSalida', NEW.horaSalida, 'habilitado', NEW.habilitado, 'esAlojamiento', NEW.esAlojamiento, 'eliminado', NEW.eliminado, 'fechaEliminacion', NEW.fechaEliminacion));

DROP TRIGGER trg_inmuebles_delete;
CREATE TRIGGER trg_inmuebles_delete
AFTER DELETE ON inmuebles FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (OLD.idEmpresa, 'inmuebles', 'DELETE', JSON_OBJECT('idInmueble', OLD.idInmueble, 'idEmpresa', OLD.idEmpresa, 'nombreInmueble', OLD.nombreInmueble, 'direccionInmueble', OLD.direccionInmueble, 'zonaHoraria', OLD.zonaHoraria, 'horaEntrada', OLD.horaEntrada, 'horaSalida', OLD.horaSalida, 'habilitado', OLD.habilitado, 'esAlojamiento', OLD.esAlojamiento, 'eliminado', OLD.eliminado, 'fechaEliminacion', OLD.fechaEliminacion), NULL);
