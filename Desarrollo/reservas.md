# Resumen de sesion - Reservas - 2026-12-20

- Objetivo: renombrar Estancias como Reservas en el submenu, su codigo y su documentacion funcional.
- Cambios:
  - Se renombro Configuracion/Estancias a Configuracion/Reservas y se actualizaron sus rutas.
  - El menu principal muestra Reservas y la configuracion muestra Mis reservas.
  - Se reemplazaron etiquetas, variables, funciones y claves JS/PHP de estancia por reserva en el modulo y pruebas.
  - Se renombro el utilitario de listado a reservas-consulta.php y se cargo desde consultas.php.
  - Se corrigio la etiqueta Reservas y reservas en curso a Reservas en curso.
  - Los nombres fisicos de base conservan temporalmente las vistas/columnas existentes de estancias (por ejemplo vw_gestalo_estancias e idEstancia); no se modifico la estructura ni datos.
- Contrato revisado:
  - Modulos/GESTALO/README.txt
  - Modulos/GESTALO/Configuracion/README.txt
  - Desarrollo/README.txt
  - Complementos/README.txt
  - Complementos/ElementosVistaBasica/README.txt
- Decisiones: conservar temporalmente las vistas y columnas fisicas existentes de la base. Solo se renombro el dominio visible y las rutas internas.
- Validaciones ejecutadas:
  - php -l sobre los PHP del modulo y pruebas: sin errores de sintaxis.
  - php tests/reservas.php: OK.
  - php tests/reservas-listado.php: OK.
  - git diff --check: sin errores de whitespace.
  - No se ejecuto ninguna accion sobre la base real.
- Estado actual: terminada la sustitucion funcional de Estancia por Reserva en el modulo.
- Pendiente: migrar los nombres fisicos de base solo si se aprueba una accion sobre la base y se ejecuta el cambio correspondiente en vistas, procedimientos y SQL de referencia.

## Rediseno de disponibilidad y reservas

- Solicitud: convertir Disponibles sin ingreso hoy en una pagina con inmuebles,
  alojamientos, precios y proximo ingreso; reemplazar el submenu Reservas en
  curso por los accesos Por confirmar y Confirmados, con grupos desplegables.
- Revision inicial: el filtro actual excluye ingresos de hoy, pero puede
  incluir alojamientos ocupados; Por confirmar corresponde a estado reservada
  y Confirmados a estado en curso. Confirmar registra el ingreso.
- Decisiones del usuario: conservar el filtro actual de disponibilidad;
  organizar las filas desplegables por periodos; permitir consultar, modificar
  y anular confirmados; confirmar registra el ingreso y solo se permite para
  ingresos de hoy.
- Avance: creadas las pantallas de disponibilidad y estados agrupados por
  inmueble y periodo; el menu las enlaza directamente. La confirmacion se
  limita al dia local del ingreso tambien en el servidor.
- Se agrego revision obligatoria mediante popup al confirmar desde Por
  confirmar, incluso con la preferencia de confirmaciones desactivada.
  La confirmacion revalida fechas, alojamiento y huesped bajo bloqueo.
- Documentacion actualizada en los README del modulo y de Configuracion.
- Validaciones: php -l en los PHP modificados, php tests/reservas.php y
  php tests/nombre_inmueble_alojamiento.php, correctas; git diff --check
  sin errores. Las pruebas usaron SQLite en memoria, autorizado por el usuario.
- Pendiente: comprobacion visual autenticada de las pantallas; no hay Node.js
  disponible para ejecutar tests/menu-propiedades.js. No se modifico la base real.

## Acompanantes y cargos extra

- Solicitud: conservar un huesped titular obligatorio y permitir acompanantes
  opcionales; agregar un monto extra por noche con descripcion opcional.
- Revision: el SQL oficial contiene estancias_acompanantes, pero no existe
  aun una vista del modulo para gestionarla. Las tablas de estancias y noches
  no tienen campos para conservar por separado el monto extra y su descripcion;
  el total debe coincidir con la suma del detalle de noches.
- Pendiente: aclarar seleccion/creacion de acompanantes y reglas de los cargos.
  Otro agente administra las tablas; se necesita acordar el soporte de datos
  antes de implementar los extras. No se ejecuto ninguna accion sobre la base.
- Decisiones del usuario: permitir acompanantes existentes o nuevos y varios
  cargos extra, cada uno aplicable a noches seleccionadas; coordinar el
  soporte de datos mediante un archivo para el agente de base de datos.
- El usuario pidio documentar los requisitos para el agente de base de datos.
  Creado cambios.txt junto al SQL oficial de Produccion con el esquema actual,
  requisitos de acompanantes y cargos, vistas, integridad, compatibilidad y
  autorizacion de despliegue. Pendiente acordar reglas al cambiar las fechas
  y recibir los nombres/contratos definitivos del agente de base de datos.
- El usuario autorizo modificar el SQL de referencia, pero solicito primero
  una propuesta y ordenara cuando implementar. Se revisaron las tablas,
  auditoria, evento de purga y calculo de noches; aun no se modifico el SQL
  oficial ni se ejecuto ninguna accion sobre una base de datos.
