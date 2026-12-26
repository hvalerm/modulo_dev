Configuracion de GESTALO

Estructura segun los submenus
----------------------------
Configuracion/
  MisPropiedades/
    Inmuebles/
      Listar/
        listar.php
      Crear/
        crear.php
        detalle.php
        crear-gastos.js
      Habilitar/
        habilitar.php
      Actualizar/
        actualizar.php
        editar-inmueble.js
        editar-gastos.js
      Eliminar/
        detalle.php
    Alojamientos/
      Listar/
        listar.php
      Crear/
        crear.php
      Habilitar/
        habilitar.php
      Actualizar/
        actualizar.php
      Eliminar/
        detalle.php
  Plataformas/
    Elegir/
      elegir.php
      seleccion-plataformas.js
    Configurar/
      configurar.php
      configurar-plataforma.js
  Preferencias/
    Confirmaciones/
      confirmaciones.php
      filtro-empresas.js
  Reservas/
    Listar/
      listar.php
      anular-reserva.js
    Modificar/
      modificar.php
      tarifas-reserva.js
  MiPersonal/
    Listar/
      listar.php
      acciones-personal.js
    Crear/
      crear.php
    Habilitar/
      habilitar.php
    Actualizar/
      actualizar.php
    Eliminar/
      eliminar.php
  Inventario/
    sugerencias.js
    Categorias/
      Listar/
        listar.php
      Crear/
        crear.php
      Actualizar/
        actualizar.php
      Habilitar/
        habilitar.php
    Articulos/
      Listar/
        listar.php
      Crear/
        crear.php
      Actualizar/
        actualizar.php
      Habilitar/
        habilitar.php
    Almacenes/
      Listar/
        listar.php
      Crear/
        crear.php
      Actualizar/
        actualizar.php
      Habilitar/
        habilitar.php
    Proveedores/
      Listar/
        listar.php
      Crear/
        crear.php
      Actualizar/
        actualizar.php
      Habilitar/
        habilitar.php
  util/
    interacciones.php
    tarifa.php
  README.txt

Cada entrada de Configuracion se identifica con un icono SVG apropiado; el
acceso principal Configuracion usa un engranaje, independiente del icono de
alojamiento del menu principal. Los alojamientos listados dinamicamente usan
un calendario para abrir sus fechas de reserva.

Cada operacion tiene una carpeta con su pagina principal y los archivos que
solo usa esa operacion (fichas, recursos propios). La eliminacion de inmuebles
y alojamientos usa detalle.php desde los listados principales.
Mis inmuebles y Mis alojamientos son accesos directos separados a sus listados; sus demas
operaciones se abren desde esas paginas. util contiene recursos compartidos internos
y debe estar protegido contra acceso HTTP directo, igual que Nucleo/util.
Los submenus aun sin implementar siguen declarados sin ruta en menuLateral.php;
no tienen carpetas ni paginas vacias. Solo se usan las rutas nuevas, sin
compatibilidad con las paginas antiguas de la raiz. Al desplegar, retirar
esas paginas antiguas y recargar el menu del anfitrion.

Configuracion/util/tarifa.php comparte moneda y precio entre Crear/Actualizar
alojamientos y Crear/Actualizar inmuebles que se alquilan completos.
Preferencias permite guardar una moneda sugerida por empresa o para varias
empresas administradas en una sola transaccion. La moneda se preselecciona
en formularios nuevos de inmuebles, gastos, alojamientos, compras y nuevas
configuraciones de plataformas; se puede cambiar en cada formulario. Los
registros existentes conservan su moneda y no se realizan conversiones.
El filtro de empresas busca por nombre sin distinguir mayusculas ni acentos;
no marca casillas automaticamente y conserva tambien las selecciones ocultas.
Permite limpiar la busqueda y, sin JavaScript, muestra todas las empresas.
Si no hay preferencia se mantiene el comportamiento anterior. Se requiere la
migracion puntual de moneda preferida de la referencia SQL; no se ejecuta
automaticamente. Tras un resultado de guardado incierto, comprobar el estado
antes de volver a guardar.
Todos los selectores de moneda muestran CODIGO - SIMBOLO - NOMBRE - PAISES
y comparten un filtro por codigo, simbolo, nombre o pais, sin distinguir acentos
ni mayusculas. Si solo coincide una moneda la selecciona automaticamente;
con cero o varias coincidencias conserva la seleccion. Permite limpiar la busqueda y
se agrega tambien a los gastos personalizados nuevos. Sin JavaScript se muestra
el selector completo. El catalogo local incluye monedas de curso legal vigentes,
simbolo, nombre y paises/territorios. El precio es obligatorio,
no negativo y de hasta dos decimales (maximo 99999999999.99), sin flotantes.
Ambos valores forman parte de las confirmaciones y del guardado transaccional.
Tras crear alojamiento quedan bloqueados; Nuevo alojamiento los vacia.

Los avisos de accion y empresa usan un bloque azul destacado con borde
lateral y el nombre de la empresa en texto mas grande y negrita.
Los accesos de regreso que eran enlaces simples utilizan el boton secundario
compartido de Nucleo/accesos.css, sin cambiar sus destinos ni filtros.

Los listados, combos y detalles de gestion cargan solo registros no eliminados
(eliminado = 0); el historial existente conserva sus registros segun la
retencion configurada. La eliminacion logica no se puede deshacer desde GESTALO.
Siempre exige confirmacion con una advertencia, incluso con confirmaciones
desactivadas. Cuando existe deshabilitacion se propone como alternativa para
conservar el registro disponible para el futuro. Los alojamientos requieren
tambien un inmueble no eliminado.
En los combos que seleccionan un registro para editarlo o cargar sus datos,
el cambio de seleccion carga automaticamente el registro. Si JavaScript esta
desactivado, se conserva un boton de carga como alternativa.
Los filtros asociados a combos excluyen la opcion generica del conteo y
seleccionan automaticamente la unica alternativa coincidente. En general, si quedan
varias, se conserva la seleccion solo si coincide; si ninguna coincide, se limpia.
Los combos de moneda y de plataformas conservan la seleccion si hay cero o varias.
El cambio automatico dispara el evento change para
mantener el comportamiento habitual de carga dependiente.
Al iniciar cada filtro se conservan las opciones originales. El texto para
buscar se prepara al primer uso y las opciones visibles se reemplazan solo
cuando cambia la lista de coincidencias.

En los listados filtrables de inmuebles, alojamientos, personal y huespedes,
con JavaScript se ofrece un filtro adicional sobre los resultados cargados
cuando hay entre 1 y 500 filas. No descarga mas registros ni consulta el
servidor; busca sin distinguir mayusculas ni acentos y muestra cuantas filas
coinciden. Los filtros y el boton de actualizacion del servidor se mantienen
para consultar otros registros o cambios recientes. Con mas de 500 filas o sin
JavaScript se conservan solo los controles del servidor. El filtro local tambien
oculta las filas correctamente en la vista responsive. El indice local se
construye al escribir la primera busqueda no vacia, sin clonar las filas, y
excluye el texto de enlaces, formularios y botones.
Las tablas de Configuracion comparten el diseno de GESTALO: en pantallas de
hasta 760 px cada registro se presenta como tarjeta, con etiquetas a la
izquierda y valores a la derecha; las acciones y campos siguen operativos.
Sin JavaScript se conserva la tabla original.
Los listados de inmuebles, alojamientos, personal, huespedes, almacenes,
proveedores y reservas cargan solo las consultas y la interfaz necesarias.
Tras preparar el CSRF y consumir los avisos, liberan el bloqueo de sesion antes
de consultar los datos. No cargan filtros de combos ni el procesamiento de
confirmaciones. En reservas, si el conteo es cero se evita consultar la pagina
vacia y se mantiene el aviso de estancias sin salida en el historial.
Los campos de busqueda de filtros del modulo tienen borde punteado, incluidos
los filtros de listas, selectores y dialogos. Los demas campos conservan su
estilo. Al enfocar un filtro, su contorno es negro discontinuo; los demas
controles conservan su estilo de foco.

Configuracion > Mi Personal > Acceso puede generar una contraseña temporal
aleatoria y mostrar un enlace seguro para abrir directamente el cambio de
contraseña. El enlace no incluye la contraseña y queda invalidado al cambiarla.
El acceso superior «Volver a Mi personal» regresa al listado con el estilo
compartido de navegacion.
Actualizar datos, Habilitar/Inhabilitar y Eliminar personal usan el mismo acceso
y conservan empresa y vista embebida al regresar.
Al crear personal con correo valido, la creación genera automaticamente una
contraseña temporal de 18 caracteres y prepara el enlace de primer acceso.
La contraseña y el enlace se muestran una vez tras la creación. Copiar enlace
de acceso copia solo la URL completa, con protocolo y dominio actuales, sin
contrasena ni texto adicional. Si falla el portapapeles, el enlace completo
queda visible para seleccionarlo. Sin correo valido no se activa el acceso automático.
La validacion del enlace lee credenciales de la vista de acceso y nombres
de la vista de personal, calificando sus columnas para evitar ambiguedad.
Conserva firma, vencimiento, aislamiento por empresa y rechazo de accesos
inhabilitados o eliminados. La correccion no requiere migracion.
Los enlaces cifran empresa y personal con AES-256-GCM; el parametro idPersonal
se reemplaza por personal. GESTALO_ENC_KEY es obligatoria: texto literal de
exactamente 32 bytes, leido del entorno sin recortar, transformar ni generar
una clave de respaldo. No se guarda en codigo, JSON ni URL. OpenSSL requerido.
Cada valor usa un nonce aleatorio distinto y un tag de 16 bytes. El cifrado
autentica campo, empresa y vencimiento; se conserva la firma ligada a la clave
temporal del personal. Al validar se abre clave.php usando la sesion.
No se aceptan enlaces antiguos con identificadores sin cifrar: regenerarlos.
Mantener GESTALO_ENC_KEY entre despliegues; cambiarla invalida los enlaces.
Si falta o tiene longitud incorrecta, se informa error y no se crea el personal
con acceso automatico ni se cambia su clave temporal desde Acceso.

Personal > Tareas incluye Asignar tarea dentro de la pagina que lista tareas.
Tareas registradas agrupa sus filtros y resultados en un panel contraible,
cerrado inicialmente. Al aplicar sus filtros queda abierto; en la vista de
asignacion conserva tambien los filtros de personal.
La vista presenta ademas el titulo Asignar tarea, una breve explicacion y sus
filtros para seleccionar personal, distribuidos en columnas y adaptados a
pantallas estrechas. Antes de la lista aparece centrado el titulo
Escoge un personal y la linea divisoria mantiene espacio tras la lista;
conserva el boton Volver al listado de
tareas. El popup
exige seleccionar personal, titulo y descripcion, una fecha sin hora y un
vinculo con una reserva, alojamiento o inmueble. La prioridad es un numero
asignado automaticamente por empresa y fecha: inicia en 1 y aumenta cada vez
que se crea una tarea para ese dia. El listado las ordena por fecha y prioridad.
El titulo de hasta 150 caracteres se guarda por separado. Entre el titulo y la
descripcion hay instrucciones opcionales: + agrega una fila marcada;
desmarcarla tacha su texto y la excluye. Se guardan en orden solo las filas
marcadas y no vacias, hasta 500 caracteres por instruccion, junto con la tarea
en una transaccion. Las instrucciones empiezan no completadas.
Las tareas anteriores conservan su descripcion sin instrucciones estructuradas.
El portal identifica su vista con el nombre y apellidos de la persona de la
sesion. La vista del personal agrupa las tareas de hoy por inmueble y
alojamiento segun la zona horaria del inmueble. Cada inmueble-alojamiento
tiene un acceso propio; las tareas generales aparecen en GENERAL. Los accesos
completados se tachan. Cada popup muestra tareas, instrucciones y huespedes;
al desmarcar una instruccion solicita confirmacion y regresa al popup.
Salir permite guardar todos los cambios juntos o cancelarlos sin guardarlos.
Una tarea con instrucciones queda completada solo si todas lo estan; una tarea
sin instrucciones se completa manualmente. El portal no cambia la asignacion.
Los huespedes con telefono tienen
un enlace para llamar en lugar del numero visible; los internacionales con
prefijo geografico asignado tambien enlazan a WhatsApp. Los accesos se presentan
como botones adaptables. Si falta el telefono
o su formato no permite llamar, se indica; si no permite WhatsApp, se solicita
actualizarlo con codigo de pais.
En instalaciones existentes, aplicar las migraciones que correspondan,
incluidas Nucleo/util/Migraciones/Personal/actualizar_tareas_personal.sql y
Nucleo/util/Migraciones/Personal/actualizar_titulo_tareas_personal.sql y
Nucleo/util/Migraciones/Personal/actualizar_instrucciones_tareas_personal.sql, con autorizacion,
respaldo y revision del estado previo. El DDL no es atomico.
Configuracion > Preferencias permite elegir una vigencia de 24, 48, 72 horas
o 7 dias; la opcion predeterminada es 48 horas y se guarda por empresa en
configuracion_empresa.vigenciaEnlacePersonal, mediante la vista
vw_gestalo_vigencia_enlace_personal y el procedimiento
sp_gestalo_guardar_vigencia_enlace_personal. Para instalaciones existentes,
agregar la columna y desplegar ambos objetos SQL antes de publicar el PHP que
los utiliza. La preferencia de confirmaciones sigue usando su vista y
procedimiento existentes.

Las tablas no muestran columnas de ID. Los identificadores necesarios se
conservan en campos hidden, valores de seleccion o enlaces para operar sobre
el registro correcto; las tablas informativas no agregan campos ocultos.

Configuracion > Mi Personal > Acceso permite generar una contraseña temporal
aleatoria con Web Crypto. La boton genera 18 caracteres con mayusculas,
minusculas, numeros y simbolos, copia el valor a ambos campos y permite
mostrarlo u ocultarlo antes de definirlo.

Crear, habilitar/deshabilitar, guardar datos y eliminar muestran confirmacion
previa cuando la preferencia de la empresa esta activada.
Nucleo/util/Confirmaciones/confirmaciones.php valida sin escribir y conserva los datos y los
detalles en la sesion mediante un token aleatorio de un solo uso, vinculado
a la accion y empresa. El token expira en diez minutos. Aceptar vuelve a
validar permisos (mediante la pagina), CSRF, campos y datos presentados.
Datos alterados, confirmaciones repetidas o cambios desde la confirmacion
se rechazan explicitamente. Cancelar conserva el formulario y no guarda.
No hay confirmacion para los tachos SVG.

util/interacciones.php presenta el dialogo modal con Cancelar enfocado, fondo
bloqueado, animaciones de 0,25 segundos y movimiento reducido. La decision
se envia tras cerrar, con un limite de un segundo si no termina la animacion.
Sin JavaScript, Aceptar y Cancelar se envian directamente.
La interfaz compartida omite el codigo del dialogo cuando no hay decision,
traslado ni reasignacion pendientes. Elegir plataformas conserva los estilos
de su dialogo local de recarga. Los avisos de resultado y espera no dependen
de que exista un dialogo.
Los resultados usan un aviso inferior no bloqueante de cuatro segundos,
verde para acciones realizadas y rojo para cancelaciones. Los errores
siguen visibles en la pagina. Los resultados redirigidos se consumen una vez.
Con JavaScript habilitado, si el envio de una accion de GESTALO sigue pendiente
despues de un segundo, se muestra el aviso azul «Procesando, por favor espere...».
Los envios interceptados para mostrar una confirmacion no activan el aviso
hasta aceptar.
Preferencias aparece al final del submenu de Configuracion.
Su pagina organiza moneda sugerida, confirmaciones y enlaces del personal en
tarjetas adaptables. La moneda tiene su propio boton de guardado; las otras
dos opciones se guardan con un boton independiente.
Preferencias abre directamente la pagina que configura por empresa si se muestran esos popups.
La opcion esta activada si la empresa aun no tiene una fila de configuracion.
Solo Administrador y Anfitrion pueden cambiarla; el servidor comprueba el cargo
activo vinculado a la empresa mediante las vistas centrales v_emp_cargos y
v_emp_empresas_cuentas. Desactivarla no evita validaciones ni permisos.
Los dialogos que recogen datos necesarios para completar una accion, como la
reasignacion de tareas o el inmueble destino, siguen apareciendo. La revision
de ingreso desde Reservas > Check-in tambien muestra siempre un popup,
incluso con la preferencia desactivada. Cargar la seleccion guardada de
plataformas tampoco pide confirmacion cuando la opcion esta desactivada.

MisPropiedades/Inmuebles/Listar/listar.php es el acceso directo Mis inmuebles.
Muestra los inmuebles de la empresa habilitados y deshabilitados,
con filtros por nombre, direccion, zona horaria y estado. Crear inmueble se
destaca como accion principal con icono, mayor tamano y contraste; en pantallas
estrechas ocupa el ancho disponible. Cada fila abre acciones con clic; el boton
del nombre permite abrirlas con Enter o Espacio: habilitar o deshabilitar,
actualizar y eliminar. La columna Gastos
ofrece Ver para abrir un popup informativo con los gastos fijos configurados,
incluidos los deshabilitados, su importe, moneda y dia de pago. La consulta se
hace solo al solicitarla, respeta empresa y actor, e informa los errores. Sin
JavaScript se puede abrir y cerrar el detalle de gastos, regresando a la fila
seleccionada. Con JavaScript se conserva la posicion del listado y se devuelve
el foco al boton Ver al cerrar el popup. La purga existente puede ejecutarse
despues de seis meses.
php tests/inmuebles_listado_gastos.php y node tests/inmuebles-gastos-posicion.js
comprueban el listado y el regreso sin utilizar una base de datos.

MisPropiedades/Inmuebles/Crear/crear.php crea inmuebles con nombre, direccion, zona horaria, horas de entrada y salida y estado
habilitado. Tras el alta redirige a detalle.php en la misma carpeta, que muestra los datos
guardados y permite ir a crear un alojamiento para ese inmueble.
Antes de la zona horaria permite seleccionar gastos fijos mensuales de alquiler,
mantenimiento y administracion, y agregar gastos personalizados con JavaScript.
Los campos se acomodan en columna cuando no hay espacio para mostrarlos en fila.
Cada gasto seleccionado requiere importe no negativo, moneda del catalogo y dia
de pago de 1 a 31; el dia es informativo. Las categorias fijas no se repiten y
los nombres personalizados si pueden repetirse. Los gastos se incluyen en la
confirmacion y se guardan junto con el inmueble y su alojamiento en una sola
transaccion mediante sp_gestalo_crear_inmueble_con_gastos. Esa ruta requiere
la migracion de gastos correspondiente, sus permisos y las zonas IANA de MySQL.
El proceso automatico para los meses siguientes todavia no esta implementado.
La ficha tambien ofrece Nuevo inmueble para volver al formulario de creacion,
incluidos los inmuebles completos, conservando empresa y modo integrado.
El formulario tambien lista los inmuebles de la empresa con filtros por nombre, direccion y
zona horaria. El titulo inferior muestra «Inmuebles registrados de» seguido del
nombre de la empresa actual. Cuando el inmueble tambien es alojamiento, el
alojamiento unico toma su nombre automaticamente; al cambiar el nombre del
inmueble se actualiza el del alojamiento. No se edita por separado.
Los horarios son obligatorios, se expresan en la zona horaria del inmueble y
tienen precision de minutos. Actualizar datos permite configurarlos o cambiarlos
sin alterar las horas previstas de reservas ya registradas.
En Actualizar datos, a la derecha de Alojamientos asignados, Crear alojamiento
abre un formulario nuevo con el inmueble seleccionado, conservando empresa y embed.
Solo se ofrece al cargar un inmueble que no se alquila completo.
La cabecera se adapta al espacio disponible en pantallas estrechas.
Actualizar datos incluye gastos fijos mensuales con guardado individual o conjunto:
permite configurar, modificar, deshabilitar y reactivar las categorias fijas,
ademas de agregar y eliminar logicamente gastos personalizados. Las casillas
se cargan segun el estado guardado y muestran u ocultan los campos, como en
Crear; al desmarcar un gasto activo se muestra su decision de deshabilitacion.
Un gasto fijo aun no configurado se activa con Actualizar datos, sin mostrar un
boton individual cuando JavaScript esta disponible.
El boton + agrega formularios para gastos personalizados. El boton Actualizar
datos aparece al final y guarda atomicamente el inmueble, su alojamiento unico
y todos los gastos pendientes; tambien se mantienen los botones individuales.
Para deshabilitar o quitar un gasto personalizado en el guardado conjunto se
elige la accion conjunta y la decision sobre el cargo. La confirmacion muestra
todos los gastos configurados, incluidos los deshabilitados, y distingue los
cambios pendientes; si no hay gastos lo indica. La reactivacion siempre requiere
confirmacion. La operacion conjunta requiere sp_gestalo_actualizar_inmueble_con_gastos, su migracion y permisos;
si no esta disponible no se guardan los cambios por separado.
Sin JavaScript, los campos y un formulario nuevo permanecen visibles y los gastos
se guardan individualmente. Al
deshabilitar o eliminar se elige que hacer con el cargo simulado del mes
actual; los meses anteriores conservan su historial. Modificar o reactivar
crea o actualiza el cargo actual; guardar sin cambios no lo modifica.
La generacion automatica de meses futuros
sigue pendiente. Se avisa si hay cambios sin guardar en otro formulario;
tambien se protegen los datos restaurados tras errores o cancelaciones. Ante
un conflicto se conserva la revision enviada hasta recargar, evitando
sobrescribir silenciosamente cambios de otra sesion. Al salir de la pagina
el aviso depende del navegador. Si un guardado tiene resultado incierto, el
enlace para volver a cargar el inmueble abre una consulta nueva sin reenviar
el formulario; se debe revisar el resultado antes de reintentar.

MisPropiedades/Alojamientos/Listar/listar.php es el acceso directo
Mis alojamientos. Muestra los registros no eliminados de inmuebles no eliminados,
con nombre, inmueble, disponibilidad y estado.
Permite filtrar por nombre, inmueble y estado. Crear alojamiento se destaca
como accion principal con icono, mayor tamano y contraste; en pantallas estrechas
ocupa el ancho disponible. Las filas ofrecen acciones para habilitar o
deshabilitar, actualizar y eliminar. Los alojamientos eliminados no se
restauran ni trasladan.
Los inmuebles completos y sus alojamientos son indivisibles y no se trasladan
por separado. Ningun alojamiento con reservas puede cambiar de inmueble,
incluso si todas las reservas estan canceladas o anuladas. La regla tambien
se comprueba al actualizar alojamiento y al trasladar alojamientos durante
la eliminacion del inmueble; si alguno tiene reservas se rechaza el traslado
completo, sin impedir la eliminacion logica sin traslado. Los registros
inconsistentes con inmueble eliminado y alojamiento no eliminado requieren
revision administrativa. La purga puede borrar fisicamente alojamientos
tras seis meses.

MisPropiedades/Alojamientos/Crear/crear.php es el formulario compartido por el boton
Crear alojamiento del listado y por el boton en el detalle del inmueble.
Permite seleccionar un inmueble no eliminado de la empresa, ingresar el nombre
del alojamiento y marcar Disponible y Habilitado.
Incluye una descripcion opcional de hasta 2500 caracteres, guardada en
alojamientos.descripcion e incluida en la confirmacion. Tras crear o recargar,
se conserva visible y bloqueada junto al nombre. Nuevo alojamiento vacia
nombre y descripcion, y mantiene el inmueble y las casillas guardadas.
Tras crear un inmueble o alojamiento desde el panel embebido se solicita
actualizar la barra lateral de la empresa, sin recargar el formulario.

Ambos registros requieren que la empresa ya tenga su correspondencia en
gestalo.empresas. Cada pagina privada valida requerirSesion(), la empresa y la
habilitacion exacta de GESTALO mediante empresaModulo('GESTALO'). Las paginas
embebidas conservan embed=1 en sus enlaces y redirecciones.

Mis plataformas es un acceso directo a las pestanas Seleccionar y Configurar,
que cargan las paginas existentes y conservan empresa y embed. Cambiar de
pestana recarga la pagina. Con JavaScript se pregunta antes de descartar
cambios sin guardar; sin JavaScript se advierte de esa perdida. El cambio
de pestana esta deshabilitado durante el recorrido hasta terminarlo o usar
Omitir por ahora en cada plataforma.
Las pestanas comparten el estilo accesible y responsive de
Nucleo/pestanas.css, tambien usado en el historial del personal y en Mis
reservas.
Mis plataformas > Seleccionar usa Plataformas/Elegir/elegir.php, muestra el catalogo
global y permite marcar o
desmarcar varias plataformas para la empresa. Guardar exige confirmacion;
cancelar no escribe. Las seleccionadas nuevas se vinculan habilitadas y las
desmarcadas se deshabilitan sin borrar el vinculo. El guardado vuelve a
validar la seleccion y los datos confirmados en una transaccion con bloqueo.
El catalogo global no se edita desde este acceso.
El boton Cargar seleccion guardada, arriba a la derecha de Plataformas
disponibles, pide confirmacion antes de descartar
los cambios de casillas sin guardar. Con JavaScript restaura en el navegador la
seleccion guardada al cargar la pagina, sin solicitudes ni nueva consulta a la
base. Si otra sesion hace cambios, hay que actualizar la pagina para verlos.
Cancelar conserva las casillas y el filtro; confirmar tampoco modifica el
filtro. Sin JavaScript se utiliza el popup del servidor y se consulta de nuevo
la base al confirmar.
El filtro de texto busca por nombre sin distinguir mayusculas ni acentos;
el tacho SVG lo limpia sin cambiar las casillas seleccionadas. Las opciones
ocultas conservan su seleccion al guardar. Sin JavaScript se muestra el
catalogo completo sin los controles de filtro y seleccion general.
La casilla general muestra seleccion ninguna, parcial o total y permite marcar
o desmarcar todas las plataformas modificables, incluidas las ocultas por el
filtro. Directo no participa ni cambia. Si no hay opciones modificables, la
casilla general queda deshabilitada.
Los botones Guardar plataformas sobre el filtro y bajo el listado destacan
como acciones principales con icono, mayor tamano y contraste; en pantallas
estrechas ocupan el ancho disponible. Ambos envian el mismo formulario y
requieren la misma confirmacion.
En Elegir, Directo aparece con su estado actual y su casilla deshabilitada.
Guardar otras plataformas conserva ese estado, aunque la casilla deshabilitada
no se envie; el servidor rechaza intentos de incluir Directo en la seleccion.
Cuando Guardar habilita plataformas que estaban deshabilitadas, el acceso inicia una cola
de configuracion. Redirige secuencialmente a Configurar con cada plataforma
recién habilitada, sin incluir Directo ni plataformas que ya estaban
habilitadas. Configurar carga los datos existentes si los hay y ofrece la
esquina superior derecha "Omitir por ahora". Guardar u omitir avanza a la
siguiente plataforma y presenta un mensaje positivo sobre que las elecciones
ya quedaron guardadas.
El boton Configurar plataformas pendientes inicia desde Configurar el mismo
recorrido para plataformas habilitadas sin configuracion o con datos que no
cumplen la validacion actual, excluyendo Directo. Una configuracion valida no
es incompleta por tener campos opcionales vacios. Se cargan los datos previos,
se puede omitir cada plataforma y al terminar se vuelve a Configurar. El boton
solo aparece si hay pendientes; al pulsarlo se vuelven a comprobar, y si ya no
hay pendientes se informa sin iniciar el recorrido. Los registros duplicados
requieren intervencion administrativa y se informa el error.

Mis plataformas > Configurar permite seleccionar una plataforma habilitada
de la empresa en el selector Plataforma seleccionada y crear o editar su unica
configuracion de cobro. Con JavaScript
un filtro por nombre, sin distinguir mayusculas ni acentos, selecciona la unica
coincidencia y carga su configuracion; con cero o varias conserva la seleccion.
Si hay cambios sin guardar, se pide confirmacion antes de cambiar de plataforma;
al cancelar se restaura la plataforma y se limpia el filtro. El tacho limpia el filtro.
Durante la carga se muestra un aviso y se bloquean el filtro, el selector y la
edicion para evitar perder cambios; si falla, se reactivan y se restaura la
plataforma anterior mostrando el error.
El filtro se conserva al cambiar de plataforma mediante la cache si coincide con
la plataforma cargada; se limpia al volver a la pantalla sin plataforma. Sin JavaScript
se muestra el selector completo sin el filtro.
Con JavaScript, las plataformas ya consultadas se conservan en memoria hasta
salir de la pagina. Volver a una plataforma consultada no solicita datos al
servidor; Actualizar datos vuelve a consultarlos y descarta la copia temporal.
Los cambios de otra sesion no aparecen hasta actualizar. La confirmacion y el
guardado siguen consultando y verificando los datos en el servidor. Sin
JavaScript se conserva la carga de cada plataforma mediante el servidor.
Porcentaje requiere valor mayor que cero y hasta 100, con hasta cuatro
decimales; monto fijo y suscripcion requieren monto positivo y moneda. Porcentaje y
monto fijo admiten frecuencia por reserva; suscripcion solo mensual o anual.
Gratuito no admite importe ni frecuencia. Las fechas de vigencia se muestran
solo para suscripcion y ambas son opcionales; si se indican ambas, la fecha
final no puede ser anterior al inicio. Al ocultarlas se conservan los valores.
Sin JavaScript, para editar las fechas primero se guarda la modalidad
suscripcion y se vuelve a cargar la plataforma. Las condiciones son editables.
El SQL de referencia aun exige vigenteDesde en suscripciones mediante
chk_configuracion_modalidad; el responsable del esquema debe actualizar esa
restriccion para permitir guardar suscripciones sin fecha de inicio.
La pagina adapta los campos a la modalidad y el servidor vuelve a validar.
Metodo de pago del cargo y referencia de pago externa son opcionales para
modalidades de pago; gratuito no admite ninguno. La referencia admite hasta
120 caracteres y solo debe contener identificadores externos, nunca numeros
de tarjeta ni CVV. El campo muestra tres ejemplos ficticios, identificados con
la plataforma seleccionada; no representan formatos oficiales. Los ejemplos
completos tambien se muestran debajo del campo. Sin JavaScript se deben vaciar
ambos al elegir gratuito.
Se cargan, confirman y guardan con los demas datos, incluidos en la
comprobacion de cambios concurrentes.
La confirmacion muestra solo los campos que corresponden a la modalidad
seleccionada; los datos opcionales vacios se indican como No especificado.
Guardar requiere confirmacion, transaccion y comprobacion del estado bajo
bloqueo. Si hay multiples configuraciones existentes se rechaza la edicion
y se solicita intervencion administrativa, sin borrar datos.
La plataforma Directo muestra sus datos sin permitir editarlos: los campos
y el boton de guardado estan deshabilitados y el servidor rechaza cambios,
incluso mediante solicitudes alteradas. Si falta su configuracion se informa.

MisPropiedades/Inmuebles/Habilitar/habilitar.php muestra la empresa, los filtros y el listado de sus
inmuebles. Cada fila no eliminada permite Habilitar (verde) o Deshabilitar
(rojo) mediante POST con CSRF, segun el estado actual. El cambio afecta
unicamente al inmueble de esa empresa y conserva los filtros y embed al
redirigir. Actualizar inmuebles vuelve a consultar el listado.

MisPropiedades/Alojamientos/Habilitar/habilitar.php aplica el mismo flujo a alojamientos. Muestra la
empresa, filtros por nombre de alojamiento e inmueble y Actualizar
alojamientos. Cada fila permite Habilitar (verde) o Deshabilitar (rojo) segun
su estado, sin modificar disponible ni el estado del inmueble. Los registros
eliminados no se cargan. Las consultas incluyen alojamientos
deshabilitados para poder volver a habilitarlos.

MisPropiedades/Inmuebles/Actualizar/actualizar.php permite filtrar los nombres del combo y seleccionar
un inmueble no eliminado de la empresa. A la derecha muestra sus alojamientos
(incluidos deshabilitados, pero nunca eliminados).
Debajo permite editar nombre, direccion y zona horaria; cada boton con SVG
de tacho limpia solo su campo. Guardar datos valida los campos obligatorios
y el nombre unico por empresa, excluyendo el propio inmueble. Crear y editar
usan la misma validacion y bloquean la empresa dentro de una transaccion para
evitar nombres duplicados entre solicitudes concurrentes. No cambia los
estados ni las asignaciones. El guardado usa POST con CSRF y redireccion 303
conservando empresa, inmueble seleccionado y embed.

MisPropiedades/Alojamientos/Actualizar/actualizar.php sigue el mismo flujo con un combo filtrable de
alojamientos no eliminados, incluidos los deshabilitados. A la derecha muestra
los alojamientos del inmueble actualmente asignado, con su estado.
Permite editar nombre, descripcion opcional (hasta 2500 caracteres), inmueble
asignado, Disponible y Habilitado. Los tachos SVG limpian nombre y descripcion.
La descripcion se carga de la base, se compara en la confirmacion y se guarda
con el resto de los datos; puede vaciarse y se conserva al cancelar.
El inmueble destino debe existir, no estar eliminado
y pertenecer a la misma empresa; puede estar inhabilitado, como al crear.
Guardar usa POST con CSRF, transaccion y redireccion 303 conservando empresa,
alojamiento y embed. Tras guardar una reasignacion, la tabla muestra el nuevo
inmueble; cambiar el combo de destino sin guardar no modifica la asignacion.

Mi personal > Situacion actual es un acceso operativo del menu principal.
Clasifica el personal no eliminado por tareas activas y habilitacion:
ocupado con tareas pendientes o en proceso, sin asignar cuando esta habilitado
pero no tiene tareas activas e inhabilitado cuando no esta habilitado.
Incluye filtros por nombre, documento y situacion, resumen por estado y una
tabla responsive. Solo consulta vistas; no crea, actualiza ni elimina personal.
Cada fila abre el popup compartido de Asignar tarea con la persona seleccionada,
mediante clic o Enter/Espacio. Cancelar vuelve a la consulta sin guardar.
El formulario envia la tarea a Personal > Tareas, que confirma y valida el
guardado existente conservando empresa y embed.

Mi personal > Tareas es un acceso directo del menu principal. Lista tareas
no eliminadas por filtros de titulo, descripcion, personal y estado. Dentro de
cada fila ofrece Reasignar y Anular para tareas pendientes o en proceso.
Reasignar abre un popup para seleccionar otro personal o usar Sin asignar y
guardar el cambio. Las acciones requieren confirmacion y escriben
mediante vw_gestalo_personal_tarea con revalidacion transaccional.
Los filtros incluyen titulo, descripcion, personal, estado y un rango de fechas
inclusive sobre fechaYHora.

Personal > Vacaciones es un acceso directo del menu principal para registrar
periodos ya autorizados por el administrador, anularlos y consultarlos.
Los nuevos registros se guardan en estado aprobada con fechaRevision UTC;
la pantalla muestra Registrada y no pide aprobacion posterior. Conserva
la revision de solicitudes pendientes anteriores, sin convertirlas.
Valida fechas, solapamientos,
empresa y personal mediante vw_gestalo_personal_vacaciones.
Registrar vacaciones incluye un filtro encima del selector Personal para buscar
por nombre, apellidos o documento sin recargar ni perder la persona seleccionada.
Una linea divisora separa Registrar vacaciones del titulo Vacaciones registradas,
que encabeza los filtros y el listado.
Los filtros incluyen personal/motivo, estado y un rango que muestra periodos
que intersectan las fechas indicadas.

Mi personal > Turnos permite crear, actualizar y anular turnos con entrada,
salida, personal, alojamiento opcional y descripcion. Valida el intervalo,
el solapamiento activo y la empresa mediante vw_gestalo_personal_turnos.
Al actualizar un turno, si su personal no esta disponible se debe elegir otro;
el alojamiento que ya no figura en las opciones no se cambia automaticamente
por General y se vuelve a validar al guardar.
Turnos, vacaciones y faltas vigentes mantienen sus relaciones historicas, pero
indican cuando el personal o alojamiento relacionado fue eliminado sin mostrar
sus datos en estos listados.
Debajo de Crear turno, una linea divisora y el titulo Turnos registrados
encabezan los filtros y el listado, igual que en Vacaciones.
La situacion actual usa turnos vigentes para identificar En turno y conserva
Ausente como prioridad de vacaciones aprobadas.

Personal > Faltas aparece debajo de Turnos: Por hoy (fecha UTC del sistema)
o Por intervalo, con motivo opcional. Antes de confirmar exige revisar las
tareas activas del periodo y elegir otro personal o Sin asignar para cada una.
Bloquea asignaciones de tareas y nuevos turnos coincidentes, incluidos los
destinos elegidos al eliminar personal. Los turnos existentes se conservan
y muestran la falta. Situacion actual identifica Ausente por falta.
Anular una falta libera disponibilidad sin restaurar asignaciones anteriores.
El registro exige confirmacion incluso con Preferencias desactivadas.
Usa vista, transaccion, bloqueo de empresa, auditoria y eliminacion logica.
SQL preparado, no ejecutado: Nucleo/util/Migraciones/Personal/actualizar_faltas_personal.sql y
referencia oficial; aplicar antes de desplegar.

Mi personal > Historial ofrece pestañas Personal, Tareas, Vacaciones, Turnos y Faltas,
filtros por texto y fechas y una lectura cronologica de logs_gestalo. No
realiza escrituras ni permite exportar o cambiar registros.

Configuracion > Mi personal abre directamente el listado de la empresa, con
filtros por nombre, documento y estado (habilitado o inhabilitado)
y un boton principal Crear personal, destacado en la cabecera con icono, mayor
tamaño y contraste; en pantallas estrechas ocupa el ancho disponible. El listado
muestra un resumen didactico y enlaces filtrables de ambos estados; debajo
de esas tarjetas hay 2rem de espacio y una linea divisora antes de los filtros.
Conserva una accion Limpiar cuando hay filtros activos e indica cuantas personas
coinciden.
Las etiquetas de estado y la tabla se adaptan a pantallas estrechas: en ese
formato cada dato conserva su etiqueta visible y las filas pueden gestionarse
con clic, Enter o Espacio. Al seleccionar una fila se ofrecen Habilitar o
Inhabilitar segun corresponda, Actualizar datos en otra pagina y Eliminar.
Copiar enlace de vista de personal copia la URL completa
del portal con la empresa y el correo cifrados en un unico parametro; si falla
el portapapeles permite copiarla manualmente. Sin correo valido o sin la clave
GESTALO_ENC_KEY la accion se deshabilita y explica el motivo. El enlace debe
compartirse solo con la persona indicada; no contiene contrasena ni sustituye
la autenticacion. El formulario conserva el token y no envia la empresa en claro.
Cambiar la clave invalida estos enlaces. El ingreso requiere
personal habilitado y acceso configurado. Las escrituras revalidan los datos
bajo bloqueo; la eliminacion siempre exige confirmacion.
Habilitar, eliminar o cancelar desde el listado retorna conservando filtros,
empresa y embed.

Crear registra nombres, apellidos, tipo y
numero de documento obligatorios; fecha de nacimiento, nacionalidad, telefono,
correo y direccion son opcionales. Reutiliza los selectores y validaciones de
documento y nacionalidad de huespedes, y guarda las etiquetas completas.
Requiere personal.tipoDocumento VARCHAR(60) y nacionalidad VARCHAR(50).
El formulario presenta bloques para datos basicos, documento y datos
adicionales, marca los campos obligatorios y ofrece cancelar con regreso al
listado. El acceso superior «Volver a Mi personal» tambien regresa al listado
conservando empresa y embed, sin guardar el formulario.
Solicita confirmacion previa y escribe mediante vw_gestalo_personal en una
transaccion, previa validacion de la empresa y CSRF. Cancelar no guarda.
Crear personal muestra Edad (anios completos) junto a Fecha de nacimiento.
Ambos campos se sincronizan: editar edad conserva dia/mes de la fecha existente
o usa los de hoy si estaba vacia, ajustando el anio a la edad indicada.
Advierte que dia/mes no se deducen de la edad y deben verificarse; ajusta
29 de febrero al ultimo dia valido del mes cuando corresponda.
Editar la fecha recalcula edad; limpiar cualquiera limpia el otro.
Edad es opcional, no se almacena ni cambia el esquema. Sin JavaScript se
utiliza la fecha de nacimiento existente. En movil los controles se apilan.
Habilitar/Inhabilitar lista el personal no eliminado de la empresa, incluidos
los inhabilitados, con filtros por nombre y numero de documento. Cada accion
requiere confirmacion y cambia solo habilitado mediante la vista, con CSRF,
bloqueo y comprobacion transaccional del nombre, documento y estado confirmados.
La pagina usa filtros visibles, etiquetas de estado y acciones claras sin
modificar los datos personales.
Cancelar no modifica datos. Crear usa el valor inicial habilitado de la base.
Actualizar datos permite seleccionar personal no eliminado, incluso
inhabilitado, y editar sus datos personales sin modificar habilitado. Usa los
mismos controles y validaciones de Crear, y permite conservar valores antiguos
de documento o nacionalidad solo en el mismo registro. Guardar compara los
datos anteriores y nuevos en la confirmacion y vuelve a comprobarlos bajo
bloqueo antes de escribir. La pagina organiza seleccion, datos basicos,
documento y datos adicionales, y ofrece cancelar con regreso al listado.
Eliminar lista personal no eliminado y permite filtrar por nombre y documento.
Si tiene tareas no eliminadas pendientes o en proceso, un popup muestra cada
tarea con su combo a la derecha y una opcion Sin asignar (NULL). Incluye
destinos habilitados e inhabilitados de la misma empresa, con su estado en
verde o rojo y mayusculas. Un combo general cambia todos los individuales y
muestra Personalizado cuando difieren; sin JavaScript se usan los individuales.
El popup agrupa las tareas en una lista clara, ofrece el destino comun en
primer lugar y adapta los controles a pantallas estrechas.
La confirmacion muestra cada destino y advierte que los destinos inhabilitados
se habilitaran. Cancelar cualquiera de los pasos no escribe.
Tras confirmar, se revalidan los datos y tareas bajo bloqueo y se habilitan
los destinos necesarios, reasignan las tareas activas y marca eliminado al
personal en una transaccion. Tareas completadas o ya eliminadas no se cambian.
El evento existente puede purgar despues el personal sin dependencias.
La base debe admitir NULL en personal_tarea.idPersonal y disponer de la vista
vw_gestalo_personal_tarea; la aplicacion no modifica el esquema automaticamente.
El responsable del esquema debe corregir los triggers de auditoria de personal
del SQL oficial: aun refieren paisEmisorDocumento, columna ya retirada. Verificar
tambien la base instalada antes de habilitar el acceso.

Desde el listado, Configurar acceso permite a Administrador/Anfitrion definir
una contraseña temporal para personal no eliminado con correo valido y unico
dentro de la empresa. Se muestra el enlace al Portal de solicitudes para
compartirlo por un canal confiable; nunca se incluye la contraseña en el enlace.
El identificador de empresa del enlace general y de la navegacion del portal
viaja cifrado; los enlaces numericos anteriores siguen admitiendose.
Tras definir la contraseña, la pagina conserva y muestra el enlace temporal
de primer acceso y ofrece Copiar enlace y Compartir por WhatsApp.
Las claves se almacenan como hash. El personal debe cambiar la clave temporal
al primer acceso, y solo el personal habilitado puede iniciar sesion. La
configuracion usa vw_gestalo_personal_acceso y requiere instalar la migracion
Nucleo/util/Migraciones/Personal/actualizar_solicitudes_personal.sql antes de habilitarla en bases
existentes.

Configuracion > Mis huespedes abre directamente el listado de la empresa,
con filtros por nombre, documento y estado (vetado o permitido). Crear huesped
se destaca como accion principal con icono, mayor tamano y contraste; en
pantallas estrechas ocupa el ancho disponible. Cada fila abre un dialogo con
Vetar o Permitir segun el estado y Actualizar datos en otra pagina; no se ofrece
eliminar. Las acciones de estado respetan la preferencia de confirmacion,
revalidan el estado bajo bloqueo y regresan al listado con sus filtros, empresa
y embed incluso al cancelar. Las paginas siguen la jerarquia
Configuracion/MisHuespedes/{Listar,Crear,Actualizar,Vetar}/.

Crear huesped exige nombres, apellidos, tipo y numero de documento. Fecha de
nacimiento, nacionalidad, telefono, correo y direccion son opcionales salvo
que el dato enviado exceda su longitud o tenga formato invalido. Vetado inicia
en falso. Al crear o editar un huesped, el telefono no vacio debe tener +,
codigo de pais geografico asignado y entre 8 y 15 digitos. La biblioteca
comprueba el prefijo, no que el numero exista.

Tipo de documento usa un combo compartido por Crear y Actualizar, con etiquetas
SIGLA - Pais (por ejemplo DNI - Peru) que se guardan completas. El filtro
busca por sigla, pais o nombre del documento sin distinguir acentos ni
mayusculas. El boton SVG a su derecha limpia solo el filtro y devuelve el
foco a la busqueda; no cambia el documento seleccionado. La seleccion se
conserva tambien al filtrar. Sin JavaScript sigue disponible el combo completo.
Configuracion/util/documento.php presenta el control y
Nucleo/util/Compartidos/Personas/documentos.php contiene el catalogo local, sin conexion externa.
Tipo y Numero de documento comparten las mismas filas de etiqueta y control
en Crear y Actualizar; el numero queda a la altura del selector, no del filtro.
En pantallas de hasta 650px se muestran uno debajo del otro.

Nacionalidad usa un combo opcional en Crear y Actualizar con etiquetas completas
Gentilicio - Pais (por ejemplo Peruana - Peru), en femenino por concordancia
con "nacionalidad"; los gentilicios invariables no se modifican. Incluye los
193 Estados miembros ONU y sus dos observadores. El filtro busca nacionalidad
o pais sin distinguir acentos ni mayusculas. Usa el mismo control de
Configuracion/util/combo.php que Tipo de documento, con filtros independientes
y SVG a la derecha que limpia solo la busqueda y conserva la seleccion.
Nacionalidad se muestra a la izquierda y Fecha de nacimiento a la derecha,
con etiquetas y controles alineados mediante la misma distribucion compartida
que Tipo/Numero de documento. En movil Nacionalidad aparece antes de la fecha.
Sin especificar guarda NULL. Los codigos anteriores (como PE) pueden
conservarse solo al editar el mismo huesped, sin inferir ni convertir su pais.
Configuracion/util/nacionalidad.php presenta el selector y
Nucleo/util/Compartidos/Personas/nacionalidades.php valida el catalogo local. Gentilicios basados en:
https://www.rae.es/dpd/ayuda/paises-y-capitales-con-sus-gentilicios
Se mantienen los nombres comunes de pais del catalogo de documentos;
Suazilandia figura como Esuatini y Ciudad del Vaticano como Santa Sede.
La base instalada requiere huespedes.nacionalidad VARCHAR(50). El modulo no
altera tablas; la vista existente ya expone nacionalidad y no necesita cambios.

El catalogo incluye PAS (abreviatura interna de Pasaporte) para los 193 Estados
miembros de la ONU, sus dos observadores y Hong Kong, Macao, Taiwan y Kosovo.
Incluye ademas 23 tipos nacionales/de extranjeria verificados en 16 paises;
no pretende enumerar todas las variantes de documentos nacionales del mundo
ni certificar su vigencia o admisibilidad legal. No incluye identificadores
tributarios como si fueran tarjetas de identidad. Las siglas pueden repetirse
entre paises, pero los valores completos no. Un valor antiguo que no figure
en el catalogo se muestra como "valor anterior" al editar y solo puede
conservarse en ese mismo huesped; no se asigna un pais por suposicion.

Fuentes del catalogo (consultadas el 2026-12-06)
----------------------------------------------
Paises y documentos de viaje:
https://www.un.org/es/about-us/member-states
https://www.consilium.europa.eu/prado/es/search-by-document-country.html
https://www.icao.int/sites/default/files/publications/DocSeries/9303_p1_cons_en.pdf
Siglas latinoamericanas de identidad/extranjeria:
https://docs.localpayment.com/reference/identity-document-types
DNI Peru: https://identidad.reniec.gob.pe/
DNI Espana: https://www.dnielectronico.es/
DPI Guatemala: https://www.renap.gob.gt/emision-del-documento-personal-de-identificacion-dpi
CIN/RG Brasil: https://www.gov.br/governodigital/pt-br/identidade/cin
INE Mexico: https://www.ine.mx/credencial/
CNI Francia: https://www.service-public.gouv.fr/particuliers/vosdroits/N358
CNIC/NICOP Pakistan: https://www.nadra.gov.pk/
NRIC Singapur: https://www.ica.gov.sg/
Actualizar el catalogo al cambiar los documentos admitidos.

La base instalada requiere huespedes.tipoDocumento VARCHAR(60). La ampliacion
de la tabla la realiza el responsable del esquema, no este modulo. No ejecutar
el esquema completo para ampliar una base existente. La vista
vw_gestalo_huespedes sigue exponiendo tipoDocumento y no cambia su definicion.

Actualizar datos muestra un combo de huespedes de la empresa y permite editar
todos los campos salvo vetado. Guardar datos conserva el identificador,
valida los campos y los datos confirmados bajo bloqueo.

Vetar/Permitir lista nombre, documento y estado de los huespedes de la empresa.
Permite alternar vetado con confirmacion, sin borrar ni modificar otros datos.
Los cambios requieren POST con CSRF y se realizan mediante la vista
vw_gestalo_huespedes dentro de una transaccion.

Configuracion > Mis reservas abre las pestanas Todas, Actuales, Futuras y Anteriores.
El listado explica las vistas y sus acciones, incluidas las consecuencias de
confirmar, cancelar o anular y la posibilidad de ejecutar acciones sin un
dialogo adicional cuando las confirmaciones estan desactivadas.
Todas muestra todas las reservas de la empresa y permite filtrar por huesped,
alojamiento, inmueble, estado e ingreso en la zona del inmueble. Los filtros se envian al
servidor y abarcan todos los resultados de la vista; se muestran hasta 25 filas
por pagina. La paginacion conserva empresa, embed, vista y filtros.
Los enlaces de paginacion y las acciones Modificar y Revertir anulacion
usan el estilo de los accesos del listado, con foco visible. El nombre del
huesped se muestra como texto; en Historial se conserva la seleccion por fila.
En la columna Estado, una reserva con estado reservada y salida prevista
anterior al instante actual muestra «reservada (Fuera de fecha)» en Mis reservas
y «Reservada (Fuera de fecha)» en Historial. En Historial, todas las etiquetas
de estado empiezan con mayuscula (por ejemplo, «Finalizada»); esto no modifica
el estado guardado ni el valor de los filtros.
Cada fila muestra Modificar, Confirmar y Revisar cancelacion como accesos
visibles cuando corresponden; Revisar cancelacion queda fuera del desplegable.
En Mis reservas, «Información de acciones» conserva las explicaciones y las
demas acciones en un desplegable nativo que funciona sin JavaScript.
Modificar esta disponible para reservas, reservas en curso o
finalizadas; las anuladas permiten revertir su anulacion. Cancelar abre la
revision del cargo; Anular y Cancelar usan POST con CSRF. Las acciones se
revalidan y respetan la preferencia de confirmacion. Las paginas de acciones
permiten volver al listado conservando empresa, embed, vista, filtros y pagina.
Con JavaScript, Anular abre su confirmacion superpuesta al Historial; Cancelar
cierra el popup sin navegar y Aceptar actualiza el mismo listado con sus filtros
y pagina. Sin JavaScript, Cancelar regresa al listado conservando ese contexto.
Actuales muestra solo reservas en estado en curso cuya entrada confirmada
no es posterior al instante actual y cuya salida confirmada es posterior;
se excluyen entradas futuras y salidas alcanzadas. Las fechas incompletas o
invalidas de una reserva en curso producen un aviso en esa pestana.
Futuras muestra reservas cuya entrada real o prevista sea posterior al
instante actual. Las presenta primero por la entrada mas cercana y conserva
los filtros, paginacion y acciones del listado.
Anteriores lista las reservas cuya salida real ya paso, o cuya
salida prevista ya paso si no hay salida real; las que no tienen salida se
contabilizan aparte. Los filtros se aplican en el servidor a todos los
resultados. Modificar y Confirmar para reservas son accesos visibles;
«Información de acciones» conserva Anular para reservas en curso o
finalizadas. Anular requiere CSRF y respeta la confirmacion configurada.
Las pestanas comparten filtros y acciones y navegan con enlaces normales, por
lo que funcionan sin JavaScript; conservan empresa y embed.
Reservas > Historial muestra las reservas anteriores con estos filtros; cada
fila permite abrir la modificacion de fechas, incluidas canceladas y anuladas.
En Historial no se muestra «Información de acciones»: Anular y Revertir
anulacion aparecen directamente cuando corresponden.
El menu principal ordena los accesos «Anulados», «Cancelados» e «Historial».
«Cancelados» abre Mis reservas filtrado por el estado cancelada.
El estado y los cargos de cancelacion guardados no cambian al editar fechas.
Si el total resultante no permite conservar el cargo de cancelacion segun las
restricciones actuales del esquema, se explica el conflicto y no se guarda.
Al volver se conservan los filtros y la pagina del historial.
El acceso anterior Anteriores abre la misma pagina en esa pestana.
Confirmar tambien se puede abrir desde Reservas. Se admite en cualquier
momento para reservas pendientes con fechas previstas validas; el servidor
revalida la reserva y la disponibilidad al guardar.
La tabla del acceso Reservar agrupa primero los inmuebles y despues los
inmuebles-alojamientos con sus nombres correspondientes.
Las vistas Check-in y En curso aclaran que el estado no determina
si hay cobros; puede haber un pago total, parcial o ninguno antes o despues
de confirmar.
Check-in permite registrar solo la entrada real y muestra las noches, cargos
y el importe previstos. Muestra el ingreso previsto antes de la salida prevista
y lo carga por defecto como entrada real en la zona horaria del alojamiento;
la fecha puede modificarse y se conserva al mostrar errores. El boton «Check-In» abre primero un resumen obligatorio
y solo se guarda al aceptar. Los errores aparecen debajo de la fecha y hora
real de entrada, antes del boton; si no se puede mostrar el formulario, se
muestran al inicio de la pagina. La revision vuelve a comprobar el detalle bajo
bloqueo; guarda una version original y pasa la reserva a en curso sin registrar
salida real. Al terminar, vuelve al listado de reservas conservando los filtros
y la pagina de regreso. El alojamiento permanece ocupado hasta Check-out.
Reservas > Anteriores sin confirmar aparece inmediatamente debajo de En curso.
Lista todas las reservas pendientes sin entrada ni salida reales cuya salida
prevista es anterior al instante actual, comparando fechas UTC y mostrando
las horas en la zona del inmueble. Excluye canceladas, anuladas y finalizadas.
Tiene filtro por huesped, alojamiento e inmueble, tabla responsive compartida,
estado visible y boton Validar la estancia en cada fila.
Validar exige un resumen obligatorio incluso si las confirmaciones estan
desactivadas. El usuario declara que la estancia se realizo y se pago
completamente, incluidos todos los cargos originales. Usa las fechas previstas
como check-in y check-out, guarda la seleccion financiera completa, registra
el total declarado pagado y pasa a finalizada. No procesa pagos automaticos.
La transaccion revalida reserva, detalle, version financiera, acumulado y
disponibilidad. No suma el total a los pagos anteriores: registra una nueva
revision del acumulado, conservando las previas. Rechaza pagos en otra moneda
o superiores al total y datos historicos incompletos o inconsistentes.
Tras guardar regresa a este acceso; la estancia sale de sus pendientes y
puede consultarse en Historial. Requiere las vistas financieras ya existentes,
incluida vw_gestalo_cobro_acumulados; no se modifica el esquema.
Check-out permite elegir la salida real y cobrar hasta la salida real o la
prevista. Si supera la fecha y hora previstas pregunta por un cargo unico
opcional y su importe. Se muestran el total acordado y la decision antes de
finalizar; el total no representa dinero recibido. La seleccion financiera y
la salida se guardan juntas bajo bloqueo. Las reservas antiguas en curso con
salida guardada requieren que el anfitrion la revise. No se crean datos si el
detalle legado de noches, cargos, moneda o total no puede comprobarse.
Sus fechas se muestran en la zona horaria del inmueble. Modificar recibe
horas locales, conserva el instante de las fechas que no se cambian y
convierte los cambios a UTC. Horas inexistentes o ambiguas se rechazan.
Las reservas conservan previstoCheckIn y previstoCheckOut. Check-in guarda
checkIn y pasa la reserva a en curso; Check-out guarda checkOut y finaliza.
Cancelar conserva el registro y permite cancelar una reserva sin
check-in con salida prevista futura. El usuario elige gratuita o cargo total,
fijo o porcentual, y en este caso pendiente o cobrado externamente. El cargo
se guarda junto con la cancelacion y se muestra en el historial; no se realizan
pagos ni devoluciones automaticas. El listado permite filtrar por huésped,
alojamiento y fechas; exige revisión y respeta la preferencia de confirmacion,
con comprobacion transaccional de fechas, estado e importes. Anular lista
reservas en curso o finalizadas, permite filtrar por huésped, alojamiento,
estado y fechas, y muestra check-in/check-out reales. Su confirmación cambia
el estado a anulada y conserva el registro; la revalidación transaccional
impide anular una reserva pendiente, cancelada o ya anulada.
Revertir anulacion consulta el ultimo cambio de estado en la vista limitada de
auditoria y usa su estado anterior; si no existe, solicita elegir entre en
curso y finalizada. Siempre presenta una revision. Para volver a en curso,
valida fechas, alojamiento no eliminado y disponibilidad en una transaccion
con bloqueo. La auditoria puede purgarse despues de seis meses; no se presume
un estado anterior cuando no hay datos. Requiere instalar y otorgar SELECT en
vw_gestalo_estancias_cambios_estado mediante la migracion correspondiente.
Modificar
puede actualizar los valores previstos y reales antes de cada cambio de
estado. Al modificar las fechas previstas mantiene el precio de cada noche
conservada y retira las noches excluidas. Para fechas nuevas, si difiere la
tarifa actual, solicita elegir entre la tarifa guardada y la actual; si la
moneda configurada cambio, ofrece la guardada o una tarifa manual en la
moneda original. No convierte monedas. La tarifa elegida para las noches
nuevas queda como referencia para siguientes ampliaciones. El total y el
detalle se guardan en la misma transaccion y se revalidan tras confirmacion.
Modificar permite cambiar el titular y agregar, cambiar o quitar acompanantes.
Los selectores tienen filtro y permiten registrar un huesped en una ventana
anidada. Al guardar esa ventana el huesped queda registrado en el catalogo,
incluso si luego se cancela la edicion de la reserva. Las selecciones de
huéspedes permanecen como borrador hasta guardar la reserva, junto con las
fechas. El titular es obligatorio; se rechazan personas o documentos
duplicados y se advierte sobre huéspedes vetados. La confirmacion y la
transaccion vuelven a verificar los huéspedes y sus estados. Para retirar
acompanantes la cuenta de aplicacion necesita DELETE en
vw_gestalo_estancias_acompanantes. No se modifica la definicion de la vista.
Modificar tambien muestra los cargos de la reserva. Los cargos se
mantienen en sus noches originales; las noches nuevas no reciben cargos.
El boton «+» permite agregar cargos con importe por noche, descripcion opcional
y noches elegidas dentro del intervalo previsto. Los cargos agregados se guardan
con la modificacion, se incluyen en el total y requieren revision obligatoria;
los cargos originales siguen sin editarse desde esta pantalla.
Si se excluye alguna noche con cargo, la revision identifica los cargos y
fechas afectados y exige confirmacion incluso con la preferencia desactivada.
Salvo la confirmacion obligatoria de cargos retirados, las operaciones respetan
la preferencia de confirmacion y requieren CSRF, aislamiento por
empresa y revalidacion transaccional mediante vw_gestalo_estancias.
Modificar una reserva activa requiere su intervalo completo y lo comprueba
contra las demas reservas o reservas activas antes de guardar.

Desde Mis inmuebles, Eliminar inicia el proceso en
MisPropiedades/Inmuebles/Eliminar/detalle.php, con sus datos y los alojamientos
asignados a la derecha. Eliminar en una fila solicita confirmacion y elimina
logicamente solo ese alojamiento.

Eliminar inmueble solicita confirmacion final directamente si no tiene
alojamientos no eliminados. Si tiene uno o mas, primero ofrece trasladarlos a
otro inmueble de la empresa o eliminarlos junto con el inmueble. El destino
no puede ser el origen ni estar eliminado; puede estar deshabilitado.
El combo tiene filtro por nombre y un tacho que limpia solo el filtro; si el filtro
deja una sola alternativa, la selecciona automaticamente.
Cada alternativa abre una segunda confirmacion con los registros afectados.
Cancelar cualquiera de los dialogos no escribe.

Nucleo/util/Compartidos/eliminaciones.php realiza el traslado o la eliminacion logica dentro
de una transaccion. Solo cambia eliminado a 1 o idInmueble al trasladar; no hay
DELETE fisico. Incluye alojamientos deshabilitados, pero conserva los registros
historicos ya eliminados sin trasladarlos. Antes de escribir vuelve a comprobar,
bajo bloqueo, los datos confirmados; cambios concurrentes se rechazan y cualquier
fallo revierte toda la operacion. La pagina valida permisos y CSRF en cada POST.
Las redirecciones 303 conservan empresa y embed; la eliminacion individual vuelve
al detalle y la del inmueble vuelve al listado, con un aviso consumido una vez.

Desde Mis alojamientos, Eliminar inicia el proceso en
MisPropiedades/Alojamientos/Eliminar/detalle.php con los datos del alojamiento
y su inmueble a la derecha. El boton rojo Eliminar alojamiento
solicita confirmacion previa y reutiliza la eliminacion logica individual,
con CSRF, token de un solo uso y comprobacion transaccional de los datos.
Solo cambia eliminado a 1: conserva el inmueble, otros alojamientos y registros
relacionados. No hay traslado ni eliminacion conjunta de inmuebles en este
acceso. Aceptar redirige con 303 al listado y muestra un aviso una sola vez;
Cancelar conserva la ficha sin cambios.

Configuracion > Mi Inventario > Categorias abre el catalogo de categorias de
articulos de la empresa. El listado filtra por nombre y estado, muestra el
tipo (consumible o duradero), la cantidad de articulos asociados y permite
crear, editar o habilitar/inhabilitar cada categoria. Crear exige un nombre
de hasta 100 caracteres, unico dentro de la empresa, y el tipo de articulo.
En Crear categoria, Volver a categorias se presenta como boton secundario y
conserva la empresa y el modo embebido.
Desde Inventario > Acciones tambien se puede crear una categoria o un articulo
en una ventana emergente, con Guardar y Cancelar. Se reutilizan las validaciones
y confirmaciones de estas paginas y, tras guardar, se actualiza el catalogo de
Acciones y se selecciona el registro creado.
El listado destaca "Crear categoria" y, cuando falten recomendaciones, "Crear
categorias sugeridas" con icono, mayor tamano y contraste; en pantallas estrechas
ocupan el ancho disponible. El segundo boton abre un panel accesible con
opciones para consumibles y duraderos; la persona elige cuales crear y confirma
la seleccion. Cada grupo ofrece con JavaScript una casilla independiente para
seleccionar o desmarcar todas sus categorias disponibles, que refleja tambien
la seleccion parcial y se destaca en un bloque separado de las categorias.
Un acceso Cerrar junto a Crear seleccionadas permite
salir sin crear categorias y conserva la seleccion mientras no se recargue la
pagina. El texto se ajusta al ancho del panel. Solo se crean las
categorias marcadas; no se generan articulos ni existencias. El panel permite
seleccionar categorias individualmente y cerrarlo con el boton superior sin
JavaScript; desaparece cuando todas las
categorias sugeridas ya existen, incluso si alguna esta inhabilitada. La
disponibilidad se calcula sobre el catalogo completo, no sobre las filas que
queden visibles por los filtros.
Las recomendaciones separan Productos de limpieza, Higiene personal, Alimentos
y bebidas, Desechables de cocina, Papeleria, Muebles, Electrodomesticos y
aparatos de uso diario, Herramientas de mantenimiento, Textiles del hogar,
Utensilios de cocina y vajilla y Utensilios de limpieza. Los productos de
limpieza son consumibles y los utensilios son reutilizables; los aparatos de
mantenimiento pertenecen a herramientas, no a electrodomesticos de uso diario.
El cambio de catalogo no renombra ni elimina categorias existentes.
Actualizar permite cambiar el nombre; el tipo tambien puede cambiar mientras
no haya articulos asociados. Cuando existen articulos, el tipo queda bloqueado
para conservar su clasificacion. Inhabilitar no elimina la categoria ni sus
articulos asociados; los futuros formularios de articulos no deben ofrecer
categorias inhabilitadas.
Nucleo/util/Inventario/inventario.php contiene la logica del acceso. Las consultas y
escrituras usan las vistas; las escrituras bloquean la empresa en transaccion,
revalidan los valores confirmados, validan CSRF y muestran confirmacion segun
la preferencia de la empresa. La creacion multiple revalida las categorias
faltantes bajo el mismo bloqueo y revierte toda la seleccion si una insercion
falla. vw_gestalo_categoria_articulos solo se usa para consultar el conteo por
categoria. Las futuras operaciones que asocien
articulos tambien deben bloquear la empresa para serializarse con el cambio
de tipo de categoria. No hay eliminacion fisica ni logica porque
el esquema oficial no define esa columna y los articulos la referencian.
La instalacion debe incluir ambas vistas en interfaces.sql y en el SQL de
referencia oficial, y conceder a la cuenta de aplicacion INSERT/UPDATE/SELECT
solo sobre vw_gestalo_categorias y SELECT sobre vw_gestalo_categoria_articulos.

Configuracion > Mi Inventario > Articulos abre el catalogo de articulos de la
empresa. El listado permite filtrar por nombre, categoria y estado; muestra
la clasificacion que hereda de la categoria, si requiere vencimiento y los
articulos asociados aunque esten inhabilitados. Crear articulo se destaca con
icono, mayor tamano y contraste; en pantallas estrechas ocupa el ancho disponible.
Crear articulos sugeridos aparece cuando falta al menos un articulo de las
categorias sugeridas habilitadas. El panel tiene un desplegable por categoria,
casillas individuales y una casilla destacada para seleccionar todos los
faltantes de cada grupo; permite cerrar sin crear y conserva la seleccion
hasta recargar. Sin JavaScript se selecciona individualmente y se cierra con
el boton superior. La disponibilidad ignora filtros y cuenta tambien articulos
inhabilitados; si todos existen, el acceso desaparece hasta que haya nuevas
categorias sugeridas habilitadas con articulos faltantes. Se reconocen por
nombre y tipo las categorias del catalogo, no las personalizadas ni las
renombradas. Las categorias antiguas no se modifican automaticamente.
Cada articulo se registra sin descripcion, existencias ni requisito de
vencimiento; este ultimo puede configurarse despues. Crear o renombrar un
articulo en GESTALO no permite repetir su nombre dentro de la misma categoria,
incluidos los inhabilitados; no modifica duplicados anteriores. Las escrituras del modulo
se serializan por empresa y la seleccion completa se revalida bajo bloqueo.
Para crear un articulo se requiere una categoria habilitada y un nombre de hasta
150 caracteres; descripcion es opcional, de hasta
1000 caracteres. Requiere fecha de vencimiento es una casilla independiente
de la clasificacion Consumible/Duradero, que se define en la categoria.
En la pagina de creacion, Volver a articulos se presenta como boton secundario
y conserva la empresa y el modo embebido.
El boton + junto a Categoria abre un popup para crearla, con Guardar y Cancelar,
incluso si aun no hay categorias habilitadas. La categoria creada se selecciona
sin recargar ni perder los datos del articulo; se conservan validaciones y
confirmaciones. Sin JavaScript se abre otra pestana y hay que recargar para
actualizar el selector.
El mismo formulario se abre desde Inventario > Acciones mediante Crear
articulo nuevo y al confirmar vuelve a Acciones en lugar de al listado.
Actualizar permite cambiar categoria, nombre, descripcion y requisito de
vencimiento, sin cambiar el estado del articulo. Solo se puede asignar una
categoria habilitada; si la categoria actual fue inhabilitada, se puede
conservar para editar los demas datos, pero no asignarla a otro articulo.
Habilitar/inhabilitar solo cambia el estado del articulo y conserva sus datos
relacionados. No hay eliminacion fisica ni logica en el esquema.
Nucleo/util/Inventario/inventario.php centraliza validacion y consultas. Las operaciones
validan empresa y CSRF, usan vw_gestalo_articulos y bloquean la empresa y las
categorias relevantes en transacciones; las confirmaciones siguen la
preferencia de la empresa. La base instalada requiere vw_gestalo_articulos en
interfaces.sql y en el SQL de referencia oficial, con permisos SELECT, INSERT
y UPDATE para la cuenta de aplicacion. No se registra costo, stock ni compra
desde este catalogo.

Configuracion > Mi Inventario > Almacenes administra las ubicaciones de
almacenamiento de la empresa. El listado permite buscar por nombre o direccion
y filtrar por estado. Crear almacen se destaca con icono, mayor tamano y
contraste; en pantallas estrechas ocupa el ancho disponible. Un almacen puede
ser independiente o estar asociado a un unico inmueble de la empresa. Para
uno independiente se exige nombre de hasta 100 caracteres; el asociado usa
el nombre vigente del inmueble. La direccion es opcional y admite hasta 255.
El nombre se muestra con el sufijo (Independiente) o (Inmueble), segun su tipo.
La primera asociacion incluye unidades, compras e historial previos; una vez
asociado, no se puede cambiar el vinculo si existen referencias. No se
reescriben movimientos ni unidades.
En Crear almacen, una casilla alterna entre ingresar el nombre y direccion
de un almacen independiente o seleccionar un inmueble y ver su nombre y
direccion. Los datos del inmueble se verifican al confirmar y al guardar;
su direccion se copia al almacen al crearlo. Sin JavaScript se utiliza
Actualizar seleccion para mostrar las opciones y los datos. Volver a
almacenes se presenta como boton secundario y conserva la empresa y el modo
embebido.
Habilitar/inhabilitar conserva el almacen y sus referencias. Un almacen
inhabilitado permite traslados, pero no recepciones de compras. Un inmueble
inhabilitado admite entradas y salidas; uno eliminado mantiene su asociacion
y permite salidas, pero bloquea entradas. No existe eliminacion
fisica ni logica en el esquema, y el nombre no tiene una restriccion de
unicidad. Nucleo/util/Inventario/inventario.php centraliza validacion y consultas; todas
las lecturas y escrituras usan vw_gestalo_almacenes, filtran por empresa y
bloquean la empresa en transacciones. La instalacion requiere reflejar la
vista en interfaces.sql y en el SQL de referencia oficial, y conceder a la
cuenta de aplicacion SELECT, INSERT y UPDATE sobre la vista. La vista canonica
de ubicaciones requiere SELECT y la migracion puntual para instalaciones
existentes requiere autorizacion, inspeccion y respaldo previos. Este acceso
administra el catalogo, no unidades ni existencias.

Configuracion > Mi Inventario > Proveedores administra los contactos que
abastecen a la empresa. El listado permite buscar por nombre, identificacion
fiscal, correo o telefono, y filtrar por estado. Crear proveedor se destaca
con icono, mayor tamano y contraste; en pantallas estrechas ocupa el ancho
disponible. Crear exige un nombre de hasta 150 caracteres; identificacion fiscal
(40), correo (254) y telefono (30) son opcionales. Si se ingresa correo, se
valida su formato. Desde Compras se puede abrir el mismo formulario en un popup
con Guardar y Cancelar; al crear, el proveedor queda seleccionado sin perder
los datos de la compra. Se mantienen las validaciones y confirmaciones.
En la pagina de creacion, Volver a proveedores se presenta como boton
secundario y conserva la empresa y el modo embebido.
Actualizar
edita esos datos y habilitar/inhabilitar cambia la disponibilidad, sin
eliminar al proveedor ni las compras que ya lo referencian. El esquema no
define eliminacion fisica/logica ni unicidad para el nombre. Nucleo/util/
inventario.php centraliza validacion y consultas; todas usan la vista
vw_gestalo_proveedores, filtran por empresa y bloquean la empresa en las
escrituras. La instalacion requiere reflejar la vista en interfaces.sql y en
el SQL oficial, con permisos SELECT, INSERT y UPDATE para la cuenta de
aplicacion. Este acceso solo administra el catalogo; las compras se registran
en Inventario > Compras.
