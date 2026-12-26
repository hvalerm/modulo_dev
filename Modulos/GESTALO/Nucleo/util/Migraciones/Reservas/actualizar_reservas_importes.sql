-- Ejecutar una sola vez en una base existente, tras respaldo y revision.
-- Confirmar que no existen estas columnas ni reservas anteriores sin importe.
-- Comparar SHOW CREATE TABLE, VIEW y TRIGGER con el SQL de referencia.
-- Detener escrituras; DDL confirma cada paso y DROP/CREATE no es atomico.
-- Conservar/restaurar los DEFINER y permisos existentes cuando corresponda.
-- Ante un fallo, reparar la vista y los triggers antes de reanudar escrituras.

ALTER TABLE estancias
    ADD COLUMN precioNoche DECIMAL(13,2) NULL,
    ADD COLUMN monedaReserva CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ADD COLUMN totalReserva DECIMAL(15,2) NULL,
    ADD COLUMN modalidadCancelacion ENUM('gratuita','total','monto','porcentaje') NULL,
    ADD COLUMN valorCancelacion DECIMAL(15,2) NULL,
    ADD COLUMN montoCancelacion DECIMAL(15,2) NULL,
    ADD COLUMN estadoCobroCancelacion ENUM('pendiente','cobrado') NULL,
    ADD CONSTRAINT chk_estancias_importes CHECK (
        (precioNoche IS NULL AND monedaReserva IS NULL AND totalReserva IS NULL)
        OR (precioNoche IS NOT NULL AND precioNoche >= 0 AND monedaReserva IS NOT NULL
            AND totalReserva IS NOT NULL AND totalReserva >= 0)
    ),
    ADD CONSTRAINT chk_estancias_cancelacion CHECK (
        (modalidadCancelacion IS NULL AND valorCancelacion IS NULL AND montoCancelacion IS NULL AND estadoCobroCancelacion IS NULL)
        OR (modalidadCancelacion IS NOT NULL AND estado = 'cancelada' AND (
            (modalidadCancelacion = 'gratuita'
                AND valorCancelacion IS NULL AND montoCancelacion IS NOT NULL AND montoCancelacion = 0 AND estadoCobroCancelacion IS NULL)
            OR (modalidadCancelacion = 'total' AND totalReserva IS NOT NULL AND totalReserva > 0
                AND valorCancelacion IS NULL AND montoCancelacion IS NOT NULL AND montoCancelacion = totalReserva AND estadoCobroCancelacion IS NOT NULL)
            OR (modalidadCancelacion = 'monto' AND totalReserva IS NOT NULL
                AND valorCancelacion IS NOT NULL AND valorCancelacion > 0 AND valorCancelacion <= totalReserva
                AND montoCancelacion IS NOT NULL AND montoCancelacion = valorCancelacion AND estadoCobroCancelacion IS NOT NULL)
            OR (modalidadCancelacion = 'porcentaje' AND totalReserva IS NOT NULL
                AND valorCancelacion IS NOT NULL AND valorCancelacion > 0 AND valorCancelacion <= 100
                AND montoCancelacion IS NOT NULL AND montoCancelacion > 0
                AND montoCancelacion = ROUND(totalReserva * valorCancelacion / 100, 2) AND estadoCobroCancelacion IS NOT NULL)))
    );

ALTER ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_estancias AS
SELECT idEstancia, idEmpresa, idAlojamiento, idHuespedTitular, previstoCheckIn,
       previstoCheckOut, checkIn, checkOut, precioNoche, monedaReserva, totalReserva,
       modalidadCancelacion, valorCancelacion, montoCancelacion, estadoCobroCancelacion, estado
FROM estancias;

DROP TRIGGER trg_estancias_insert;
DROP TRIGGER trg_estancias_update;
DROP TRIGGER trg_estancias_delete;

CREATE TRIGGER trg_estancias_insert
AFTER INSERT ON estancias FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (NEW.idEmpresa, 'estancias', 'INSERT', NULL, JSON_OBJECT('idEstancia', NEW.idEstancia, 'idEmpresa', NEW.idEmpresa, 'idAlojamiento', NEW.idAlojamiento, 'idHuespedTitular', NEW.idHuespedTitular, 'previstoCheckIn', NEW.previstoCheckIn, 'previstoCheckOut', NEW.previstoCheckOut, 'estado', NEW.estado, 'checkIn', NEW.checkIn, 'checkOut', NEW.checkOut, 'precioNoche', NEW.precioNoche, 'monedaReserva', NEW.monedaReserva, 'totalReserva', NEW.totalReserva, 'modalidadCancelacion', NEW.modalidadCancelacion, 'valorCancelacion', NEW.valorCancelacion, 'montoCancelacion', NEW.montoCancelacion, 'estadoCobroCancelacion', NEW.estadoCobroCancelacion));

CREATE TRIGGER trg_estancias_update
AFTER UPDATE ON estancias FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (NEW.idEmpresa, 'estancias', 'UPDATE', JSON_OBJECT('idEstancia', OLD.idEstancia, 'idEmpresa', OLD.idEmpresa, 'idAlojamiento', OLD.idAlojamiento, 'idHuespedTitular', OLD.idHuespedTitular, 'previstoCheckIn', OLD.previstoCheckIn, 'previstoCheckOut', OLD.previstoCheckOut, 'estado', OLD.estado, 'checkIn', OLD.checkIn, 'checkOut', OLD.checkOut, 'precioNoche', OLD.precioNoche, 'monedaReserva', OLD.monedaReserva, 'totalReserva', OLD.totalReserva, 'modalidadCancelacion', OLD.modalidadCancelacion, 'valorCancelacion', OLD.valorCancelacion, 'montoCancelacion', OLD.montoCancelacion, 'estadoCobroCancelacion', OLD.estadoCobroCancelacion), JSON_OBJECT('idEstancia', NEW.idEstancia, 'idEmpresa', NEW.idEmpresa, 'idAlojamiento', NEW.idAlojamiento, 'idHuespedTitular', NEW.idHuespedTitular, 'previstoCheckIn', NEW.previstoCheckIn, 'previstoCheckOut', NEW.previstoCheckOut, 'estado', NEW.estado, 'checkIn', NEW.checkIn, 'checkOut', NEW.checkOut, 'precioNoche', NEW.precioNoche, 'monedaReserva', NEW.monedaReserva, 'totalReserva', NEW.totalReserva, 'modalidadCancelacion', NEW.modalidadCancelacion, 'valorCancelacion', NEW.valorCancelacion, 'montoCancelacion', NEW.montoCancelacion, 'estadoCobroCancelacion', NEW.estadoCobroCancelacion));

CREATE TRIGGER trg_estancias_delete
AFTER DELETE ON estancias FOR EACH ROW
INSERT INTO logs_gestalo (idEmpresa, entidad, operacion, datosAnteriores, datosNuevos)
VALUES (OLD.idEmpresa, 'estancias', 'DELETE', JSON_OBJECT('idEstancia', OLD.idEstancia, 'idEmpresa', OLD.idEmpresa, 'idAlojamiento', OLD.idAlojamiento, 'idHuespedTitular', OLD.idHuespedTitular, 'previstoCheckIn', OLD.previstoCheckIn, 'previstoCheckOut', OLD.previstoCheckOut, 'estado', OLD.estado, 'checkIn', OLD.checkIn, 'checkOut', OLD.checkOut, 'precioNoche', OLD.precioNoche, 'monedaReserva', OLD.monedaReserva, 'totalReserva', OLD.totalReserva, 'modalidadCancelacion', OLD.modalidadCancelacion, 'valorCancelacion', OLD.valorCancelacion, 'montoCancelacion', OLD.montoCancelacion, 'estadoCobroCancelacion', OLD.estadoCobroCancelacion), NULL);
