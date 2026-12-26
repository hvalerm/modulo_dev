-- Ejecutar una vez en una base GESTALO existente para agregar turnos.
-- Este script crea la tabla, sus indices, la vista y los triggers de auditoria.
-- Antes de ejecutar, crear respaldo y detener escrituras.

CREATE TABLE IF NOT EXISTS personal_turnos (
    idTurno INT NOT NULL AUTO_INCREMENT,
    idEmpresa INT NOT NULL,
    idPersonal INT NOT NULL,
    idAlojamiento INT NULL,
    inicio DATETIME(6) NOT NULL,
    fin DATETIME(6) NOT NULL,
    descripcion VARCHAR(255) NULL,
    estado ENUM('pendiente', 'en curso', 'completado', 'anulado') NOT NULL DEFAULT 'pendiente',
    eliminado BOOLEAN NOT NULL DEFAULT 0,
    fechaEliminacion DATETIME(6) NULL,
    PRIMARY KEY (idTurno),
    KEY idx_personal_turnos_personal_fecha (idEmpresa, idPersonal, inicio, fin),
    KEY idx_personal_turnos_alojamiento_fecha (idEmpresa, idAlojamiento, inicio, fin),
    KEY idx_personal_turnos_purga (eliminado, fechaEliminacion),
    UNIQUE KEY uq_personal_turnos_empresa_id (idEmpresa, idTurno),
    CONSTRAINT chk_personal_turnos_fechas CHECK (fin > inicio),
    CONSTRAINT fk_personal_turnos_personal FOREIGN KEY (idEmpresa, idPersonal)
        REFERENCES personal (idEmpresa, idPersonal) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_personal_turnos_alojamiento FOREIGN KEY (idEmpresa, idAlojamiento)
        REFERENCES alojamientos (idEmpresa, idAlojamiento) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE OR REPLACE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_personal_turnos AS
SELECT idTurno, idEmpresa, idPersonal, idAlojamiento, inicio, fin, descripcion,
       estado, eliminado, fechaEliminacion
FROM personal_turnos;

CREATE TRIGGER trg_personal_turnos_fecha_eliminacion_insert
BEFORE INSERT ON personal_turnos FOR EACH ROW
SET NEW.fechaEliminacion = IF(NEW.eliminado = 1, UTC_TIMESTAMP(6), NULL);

CREATE TRIGGER trg_personal_turnos_fecha_eliminacion_update
BEFORE UPDATE ON personal_turnos FOR EACH ROW
SET NEW.fechaEliminacion = CASE
    WHEN NEW.eliminado = 0 THEN NULL
    WHEN OLD.eliminado = 0 OR OLD.fechaEliminacion IS NULL THEN UTC_TIMESTAMP(6)
    ELSE OLD.fechaEliminacion
END;

CREATE TRIGGER trg_personal_turnos_insert
AFTER INSERT ON personal_turnos FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (NEW.idEmpresa, 'personal_turnos', 'INSERT', NULL, JSON_OBJECT('idTurno', NEW.idTurno, 'idEmpresa', NEW.idEmpresa, 'idPersonal', NEW.idPersonal, 'idAlojamiento', NEW.idAlojamiento, 'inicio', NEW.inicio, 'fin', NEW.fin, 'descripcion', NEW.descripcion, 'estado', NEW.estado, 'eliminado', NEW.eliminado, 'fechaEliminacion', NEW.fechaEliminacion));

CREATE TRIGGER trg_personal_turnos_update
AFTER UPDATE ON personal_turnos FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (NEW.idEmpresa, 'personal_turnos', 'UPDATE', JSON_OBJECT('idTurno', OLD.idTurno, 'idEmpresa', OLD.idEmpresa, 'idPersonal', OLD.idPersonal, 'idAlojamiento', OLD.idAlojamiento, 'inicio', OLD.inicio, 'fin', OLD.fin, 'descripcion', OLD.descripcion, 'estado', OLD.estado, 'eliminado', OLD.eliminado, 'fechaEliminacion', OLD.fechaEliminacion), JSON_OBJECT('idTurno', NEW.idTurno, 'idEmpresa', NEW.idEmpresa, 'idPersonal', NEW.idPersonal, 'idAlojamiento', NEW.idAlojamiento, 'inicio', NEW.inicio, 'fin', NEW.fin, 'descripcion', NEW.descripcion, 'estado', NEW.estado, 'eliminado', NEW.eliminado, 'fechaEliminacion', NEW.fechaEliminacion));

CREATE TRIGGER trg_personal_turnos_delete
AFTER DELETE ON personal_turnos FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (OLD.idEmpresa, 'personal_turnos', 'DELETE', JSON_OBJECT('idTurno', OLD.idTurno, 'idEmpresa', OLD.idEmpresa, 'idPersonal', OLD.idPersonal, 'idAlojamiento', OLD.idAlojamiento, 'inicio', OLD.inicio, 'fin', OLD.fin, 'descripcion', OLD.descripcion, 'estado', OLD.estado, 'eliminado', OLD.eliminado, 'fechaEliminacion', OLD.fechaEliminacion), NULL);
