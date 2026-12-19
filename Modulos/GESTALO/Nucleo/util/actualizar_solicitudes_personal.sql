-- Migracion unica para habilitar solicitudes autenticadas del personal.
-- Respaldar la base, detener escrituras y resolver correos duplicados antes
-- de ejecutar. No ejecutar mas de una vez ni sobre una base activa sin permiso.
-- Las solicitudes anteriores conservan su idCuentaSolicitante; las nuevas
-- solicitudes del personal usan correoSolicitante.
--
-- Preflight: si devuelve filas, corregir los duplicados antes de continuar.
SELECT idEmpresa, correo, COUNT(*) AS cantidad
FROM personal
WHERE correo IS NOT NULL
GROUP BY idEmpresa, correo
HAVING COUNT(*) > 1;

ALTER TABLE personal
    ADD COLUMN pwd VARCHAR(255) NULL AFTER correo,
    ADD COLUMN debeCambiarPwd BOOLEAN NOT NULL DEFAULT 0 AFTER pwd,
    ADD UNIQUE KEY uq_personal_empresa_correo (idEmpresa, correo),
    ADD CONSTRAINT chk_personal_acceso CHECK (
        (pwd IS NULL AND debeCambiarPwd = 0)
        OR (pwd IS NOT NULL AND correo IS NOT NULL AND correo <> '')
    );

ALTER TABLE solicitudes_inventario
    MODIFY idCuentaSolicitante INT NULL,
    ADD COLUMN correoSolicitante VARCHAR(254) NULL AFTER idCuentaSolicitante,
    MODIFY estado ENUM('pendiente', 'aceptada', 'parcial', 'rechazada', 'cancelada')
        NOT NULL DEFAULT 'pendiente',
    DROP CHECK chk_solicitudes_decision,
    ADD CONSTRAINT chk_solicitudes_solicitante CHECK (
        (idCuentaSolicitante IS NOT NULL AND correoSolicitante IS NULL)
        OR (idCuentaSolicitante IS NULL AND correoSolicitante IS NOT NULL)
    ),
    ADD CONSTRAINT chk_solicitudes_decision CHECK (
        (estado = 'pendiente' AND idCuentaResolutora IS NULL AND fechaDecision IS NULL)
        OR (
            estado IN ('aceptada', 'parcial', 'rechazada')
            AND idCuentaResolutora IS NOT NULL
            AND fechaDecision IS NOT NULL
        )
        OR (estado = 'cancelada' AND fechaDecision IS NOT NULL)
    ),
    ADD CONSTRAINT fk_solicitudes_personal_solicitante
        FOREIGN KEY (idEmpresa, correoSolicitante)
        REFERENCES personal (idEmpresa, correo)
        ON DELETE RESTRICT ON UPDATE CASCADE;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_personal_acceso AS
SELECT idPersonal, idEmpresa, correo, pwd, debeCambiarPwd, habilitado, eliminado
FROM personal;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_solicitudes_inventario AS
SELECT idSolicitud, idEmpresa, idCuentaSolicitante, correoSolicitante,
       idCuentaResolutora, estado, motivo, respuestaAnfitrion, fechaSolicitud,
       fechaDecision
FROM solicitudes_inventario;

CREATE ALGORITHM = MERGE SQL SECURITY DEFINER VIEW vw_gestalo_solicitudes_inventario_detalle AS
SELECT idDetalleSolicitud, idEmpresa, idSolicitud, idUnidad, idArticulo,
       idDetalleCompra, tipoAccion, datosPropuestos
FROM solicitudes_inventario_detalle;
