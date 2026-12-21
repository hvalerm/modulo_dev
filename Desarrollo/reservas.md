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
- El usuario aprobo implementar la propuesta. Se revisaron las instrucciones
  del proyecto y se confirmo que la vista previa fue retirada; el modulo real
  se utiliza desde Complementos. No se autorizo ejecutar acciones sobre bases.
- Se agregaron al SQL oficial las tablas de cargos por noche, sus claves,
  auditoria y vistas; interfaces.sql incorpora las tres vistas de reservas.
  No se ejecuto SQL. Falta integrar la aplicacion y preparar la instalacion
  para bases existentes.
- Integracion en curso: validacion de acompanantes y cargos, calculo en
  centavos y guardado transaccional mediante vistas. Aun faltan interfaz,
  confirmaciones, cambios de fechas y validacion; no desplegar todavia.
- El plan de cambios de fechas conserva cargos de noches mantenidas, excluye
  los de noches retiradas y fuerza confirmacion cuando hay cargos afectados.
  La confirmacion de creacion incluye acompanantes y detalle de cargos.
  Falta interfaz, instalacion para bases existentes y pruebas.
- Se agregaron controles dinamicos para acompanantes existentes o nuevos,
  cargos y seleccion de noches en el calendario; el total visible incluye
  extras. Falta validar la integracion y preparar instalacion existente.
- Preparado actualizar_reservas_extras.sql para instalaciones existentes;
  crea tablas, auditoria y vistas sin ejecutarlas. Pendientes la revision de
  resultados, compatibilidad del total proyectado y pruebas.
- La pantalla de modificacion consulta acompanantes y cargos, y el total
  proyectado conserva los extras de las noches que permanecen.
- El usuario autorizo las pruebas de reservas con SQLite en memoria.
  php tests\reservas.php paso, incluidos acompanantes, cargos, total y
  confirmacion obligatoria al retirar una noche. No se conecto a una base real.
- Se encontro Node.js local en herramientas de Visual Studio; la prueba JS
  previa requiere actualizar sus simulaciones para los nuevos controles.
- Las pruebas JS de precio y calculo de cargos pasan con Node.js local.
  Los README del modulo y Configuracion describen la funcionalidad y la
  instalacion. Se conservaron cambios simultaneos ajenos en esos README.
- Se probo la interfaz dinamica en un navegador con datos ficticios: dos
  noches de cargo producen 320.00; al quitar una noche se avisa y recalcula.
  Se agrega comprobacion para rechazar formularios truncados por limite PHP.
- La prueba de MySQL aislado se actualizo para cubrir acompanante y cargo;
  no se ejecuto MySQL ni se aprobo operar sobre esa base de prueba.
- Verificacion final: reservas y listado con SQLite en memoria, prueba JS y
  sintaxis PHP correctas; las definiciones agregadas coinciden entre el SQL
  oficial y la migracion. No se modifico ninguna base instalada. Pendiente
  probar MySQL aislado y la pantalla autenticada tras autorizacion de base;
  no desplegar codigo antes de revisar y aplicar la migracion necesaria.
- Se actualizo cambios.txt para reflejar que el SQL de referencia ya fue
  editado y que MySQL y el despliegue siguen pendientes.

## Presentacion de tablas

- Solicitud: separar cada tabla de Disponibilidad y Reservas y envolverla
  en un recuadro con bordes redondeados.
- Se aplico a las tablas por inmueble de Disponibles, Por confirmar y
  Confirmados, preservando las tarjetas y el desplazamiento horizontal.
- Validacion: sintaxis PHP y git diff --check correctos. En navegador con
  HTML de prueba, a 1024 y 375 px se comprobaron separacion, bordes
  redondeados y desplazamiento horizontal. Falta revisar la pagina real
  con sesion y datos.
