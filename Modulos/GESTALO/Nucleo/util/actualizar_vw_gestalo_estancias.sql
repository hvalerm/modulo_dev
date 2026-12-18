-- Ejecutar una sola vez en la base GESTALO de una instalacion existente.
-- Actualiza unicamente la vista; no modifica tablas ni permisos.
-- No ejecutar despues de actualizar_reservas_importes.sql: eliminaria de la
-- vista los campos de precio y cancelacion requeridos por el modulo actual.
-- Antes de ejecutar, revisar SHOW CREATE VIEW y conservar el DEFINER apropiado
-- mediante una clausula DEFINER explicita si el administrador lo requiere.
-- Despues, verificar el DEFINER y sus permisos sobre las tablas subyacentes.
ALTER ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_estancias AS
SELECT idEstancia, idEmpresa, idAlojamiento, idHuespedTitular, previstoCheckIn,
       previstoCheckOut, checkIn, checkOut, estado
FROM estancias;
