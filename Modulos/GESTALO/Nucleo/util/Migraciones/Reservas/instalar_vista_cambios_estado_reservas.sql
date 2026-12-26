-- Instalar una sola vez tras revisar colisiones y permisos. No modifica tablas.
-- El DEFINER requiere SELECT en logs_gestalo; conceder SELECT en la vista
-- a la cuenta del modulo. Los registros de auditoria pueden purgarse.
CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_estancias_cambios_estado AS
SELECT idLog, idEmpresa,
       CAST(JSON_UNQUOTE(JSON_EXTRACT(datosNuevos, '$.idEstancia')) AS UNSIGNED) AS idEstancia,
       JSON_UNQUOTE(JSON_EXTRACT(datosAnteriores, '$.estado')) AS estadoAnterior,
       JSON_UNQUOTE(JSON_EXTRACT(datosNuevos, '$.estado')) AS estadoNuevo
FROM logs_gestalo
WHERE entidad = 'estancias' AND operacion = 'UPDATE'
  AND JSON_UNQUOTE(JSON_EXTRACT(datosAnteriores, '$.estado'))
      <> JSON_UNQUOTE(JSON_EXTRACT(datosNuevos, '$.estado'));
