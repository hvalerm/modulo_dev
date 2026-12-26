GESTALO - menu y calendario

Las tablas de datos usan Nucleo/tablas.css y Nucleo/tablas.js. En escritorio
conservan columnas y desplazamiento horizontal cuando no caben; en pantallas
de hasta 760 px presentan cada fila como tarjeta, con el primer dato destacado
y los demas en dos columnas: etiqueta y valor. Se conservan acciones, campos
y filtros. Los contenedores de las tarjetas se crean una sola vez, al cargar
en movil o al entrar por primera vez en ese ancho. Se reutilizan los controles
y se conserva el foco. Sin JavaScript se mantiene la tabla original.
php tests\tablas_responsive.php comprueba los enlaces de todas las paginas con
tablas de datos con cabecera; tests\tablas_responsive.html permite comprobar el diseno y los
controles en el navegador, sin base de datos.

Las pestanas de navegacion de GESTALO comparten Nucleo/pestanas.css: fondo
azul claro para las opciones, azul un poco mas intenso y borde inferior oscuro
para la activa, foco visible y ajuste responsive. Se aplica al portal e
historial del personal, a las vistas de reservas y a las plataformas.
php tests\pestanas_diseno.php verifica que las vistas utilicen esta hoja comun.

Los accesos de regreso que antes se mostraban como enlaces simples utilizan
Nucleo/accesos.css: estilo de boton secundario, respuesta al pasar el puntero
y foco visible. Conservan sus destinos y parametros de navegacion.
php tests\accesos_regreso.php verifica los recursos y accesos sin usar BD.

Contenido de esta etapa
----------------------
El menu declara los accesos solicitados. Los accesos sin pagina propia se
muestran como "Seccion en construccion" en el panel anfitrion.
La definicion inicial del menu carga solo sus iconos compartidos; las consultas
de GESTALO se cargan en las paginas que las necesitan, no al construir el menu.

Modulo autocontenido
--------------------
GESTALO conserva el contrato de modulo integrable:

  Modulos/GESTALO/
    menuLateral.php
    Nucleo/
    Inventario/
      ComprasRecepcion/comprasrecepcion.php
      ComprasRecepcion/proveedor-popup.js
      RegistrarMovimiento/registrarmovimiento.php
      RegistrarMovimiento/seleccion-acciones.js
      Solicitudes/solicitudes.php
      Situacion/situacion.php
      Historial/historial.php
    Personal/
      Solicitudes/{acceso.php,clave.php,solicitudes.php,salir.php}
      Solicitudes/progreso-tareas.js
      Situacion/situacion.php
      Tareas/tareas.php
      Tareas/reasignar-tarea.js
      Vacaciones/vacaciones.php
      Historial/historial.php
      Turnos/turnos.php
      Faltas/faltas.php
    Configuracion/
      MisPropiedades/
        Inmuebles/
          Listar/ Crear/ Habilitar/ Actualizar/ Eliminar/
        Alojamientos/
          Listar/ Crear/ Habilitar/ Actualizar/ Eliminar/
      Plataformas/Elegir/elegir.php
      Plataformas/Configurar/configurar.php
      MiPersonal/Acceso/acceso.php
      util/interacciones.php
      util/tarifa.php
    img/SIM.png

Nucleo contiene la logica y las utilidades propias. Configuracion contiene
las paginas y recursos propios de ajustes, organizados por los submenus
MisPropiedades/Inmuebles, MisPropiedades/Alojamientos y Plataformas.
Los PHP de Nucleo/util se organizan por responsabilidad en Compartidos,
Confirmaciones, Inventario, Personal, Plataformas, Propiedades, Reservas y
Solicitudes. Sus puntos de entrada estan en esas carpetas; por ejemplo,
Compartidos/consultas.php, Confirmaciones/confirmaciones.php e
Inventario/Compras/compras.php. Las rutas anteriores en la raiz de util ya
no estan disponibles: cualquier integracion externa debe actualizar sus
referencias. Las migraciones estan en Nucleo/util/Migraciones, agrupadas por
Inventario, Personal, Propiedades y Reservas; moverlas no las ejecuta.
interfaces.sql, esquema.sql, los catalogos JSON, Composer y vendor permanecen
en Nucleo/util. Al desplegar deben copiarse tambien todas las
subcarpetas y mantenerse protegidas contra acceso HTTP directo. La
organizacion facilita el mantenimiento, pero no garantiza una carga mas rapida.
Solicitudes conserva sus entradas en la carpeta principal y agrupa sus
componentes de gestion, portal y registro en subcarpetas. El calendario
conserva su pagina y carga las plantillas internas de acompanantes y cargos
desde Nucleo/util/Reservas/Calendario.
El calendario, Check-in, En curso, Check-out y Anteriores sin confirmar leen
las decisiones desde Confirmaciones/confirmaciones-decision.php. Solo cargan
el procesamiento completo cuando se debe revisar o ejecutar una accion POST.
Al abrir estas paginas se libera la sesion tras preparar el CSRF y consumir los
avisos, antes de consultar datos del modulo. No se reutilizan datos entre usuarios.
Las paginas de cada operacion estan en una carpeta con su pagina principal
y los archivos que solo usa esa operacion. La eliminacion de inmuebles y
alojamientos se inicia desde sus listados y usa las fichas detalle.php.
Configuracion/util contiene
los recursos compartidos internos; los elementos aun sin pagina deben
seguir declarados en menuLateral.php como secciones en construccion.
Al actualizar una instalacion existente, retirar las antiguas rutas
Configuracion/MisPropiedades/Inmuebles/Eliminar/eliminar.php,
Configuracion/MisPropiedades/Alojamientos/Eliminar/eliminar.php y
Configuracion/Reservas/Anteriores/anteriores.php: no tienen acceso desde el
recorrido habitual. La pestana Anteriores permanece en Mis reservas.
Preferencias aparece al final del submenu de Configuracion de GESTALO.
Configuracion > Preferencias abre directamente la pagina que guarda por empresa la opcion de
mostrar confirmaciones; esta activada por defecto. Solo Administrador y
Anfitrion pueden modificarla. Desactivarla omite los popups antes de las
acciones, sin omitir autorizacion ni validaciones; se conservan los dialogos
que solicitan datos necesarios y la revision de ingreso desde Check-in.
Preferencias tambien permite elegir una moneda sugerida para una o varias
empresas administradas por la cuenta. No es obligatoria y puede cambiarse
en cada formulario nuevo. No convierte importes ni modifica registros
existentes; si no se ha configurado, se conserva el comportamiento anterior.
El filtro de empresas busca por nombre y no cambia ninguna casilla; las
selecciones ocultas se conservan. Sin JavaScript se muestran todas las empresas.
La seleccion multiple se guarda en una transaccion, tras validar permisos y
licencias. Para utilizarla hay que aplicar previamente, con autorizacion,
la migracion puntual de moneda preferida de la referencia SQL; no se ejecuta
automaticamente. Tras un resultado de guardado incierto, verificar antes de
reintentar.

Personal > Faltas aparece debajo de Turnos. Permite registrar Por hoy
(fecha UTC del sistema) o Por intervalo, con fechas inclusivas y motivo opcional.
Antes de confirmar exige elegir otro personal o Sin asignar para cada tarea
pendiente o en proceso del periodo. El registro y las reasignaciones se guardan
en una unica transaccion, revalidando empresa, fechas, tareas y destinos.
No se permiten faltas superpuestas activas de la misma persona.
La falta bloquea crear/asignar tareas y crear/modificar turnos coincidentes.
En un turno existente se permite editar otros datos si conserva personal y
fechas; cambiar personal o periodo exige que no coincida con una falta.
Los turnos existentes no se eliminan: muestran la falta en su periodo.
Situacion actual muestra Ausente por falta, sin impedir crear tareas para otra
fecha desde la fila. La reasignacion al eliminar personal tambien valida faltas.
Faltas registradas incluye filtros por personal/motivo, estado y periodo.
Anular libera la disponibilidad sin devolver automaticamente tareas reasignadas.
Historial incorpora Faltas; el CRUD utiliza vw_gestalo_personal_faltas.
La confirmacion de registro siempre aparece porque implica resolver tareas.
Preparacion SQL: Nucleo/util/Migraciones/Personal/actualizar_faltas_personal.sql y referencia oficial;
no ejecutadas. Desplegar solo despues de aplicar la migracion autorizada.
El evento de purga existente no cambia. La relacion empresa-personal de faltas
es compuesta; la purga fisica de personal retira sus faltas por cascada.
Los listados filtrables de propiedades, personal y huespedes ofrecen ademas
un filtro local si hay hasta 500 resultados cargados; la actualizacion y los
filtros del servidor siguen disponibles para datos recientes u otros registros.
Cada entrada del menu principal y de Configuracion, incluidos los accesos
anidados, declara un SVG apropiado. Una linea divisoria separa Configuracion
de las demas opciones principales de GESTALO.
El submenu Configuracion de GESTALO no debe convertirse en un menu general
compartido por todos los modulos. El anfitrion conserva la jerarquia
GESTALO > empresa > Configuracion > opcion para varias empresas y agrega el
parametro empresa a las rutas embebidas de las asignaciones multiempresa.
Si GESTALO tiene una sola empresa asignada y vigente, el anfitrion muestra
directamente sus opciones con un titulo que identifica la empresa; con
varias asignaciones permite elegir empresa.
Solo se mantienen las nuevas rutas de Configuracion. Al actualizar una copia
existente, retirar las paginas antiguas de su raiz y recargar el menu; no se
incluyen accesos de compatibilidad para enlaces antiguos.

Todas las paginas del modulo usan img/SIM.png como favicon. La imagen viaja
con el modulo al copiarlo al anfitrion. Mantenerla igual a
Complementos/ElementosVistaBasica/img/SIM.png cuando se cambie el icono.

Configuracion > Mis inmuebles es un acceso al listado de los
inmuebles no eliminados de la empresa. Permite filtrar por
nombre, direccion, zona horaria y estado. Crear inmueble se destaca como accion
principal con icono, mayor tamano y contraste, y ocupa el ancho disponible en
pantallas estrechas. Al seleccionar una fila se puede habilitar o deshabilitar,
actualizar o eliminar. La columna Gastos permite ver en un popup informativo
los gastos fijos configurados, incluso deshabilitados, al solicitar cada inmueble.
Los registros eliminados logicamente no se recuperan desde GESTALO. La
eliminacion siempre advierte y pide confirmacion; cuando existe, deshabilitar
es la alternativa reversible. El historial sigue sujeto a la retencion y purga
existentes.
Configuracion > Mis alojamientos es un acceso directo a la
tabla filtrable de la empresa. Incluye habilitados y deshabilitados que no
estan eliminados ni pertenecen a un inmueble eliminado.
Crear alojamiento se destaca como accion principal con icono, mayor tamano y
contraste, y ocupa el ancho disponible en pantallas estrechas. Ofrece acciones
por fila. Los alojamientos eliminados no se restauran ni trasladan. Un
alojamiento con reservas no puede cambiar de inmueble, incluso si las reservas
estan canceladas o anuladas; la regla tambien aplica al trasladar alojamientos
no eliminados durante la eliminacion de un inmueble. Las acciones usan vistas
y revalidacion bajo bloqueo.

La opcion Crear inmueble guarda
nombreInmueble, direccionInmueble y zonaHoraria en inmuebles, vinculados a
la empresa validada por el anfitrion. Antes, esa empresa debe tener su fila
de correspondencia en gestalo.empresas. Si se indican gastos fijos mensuales,
valida importe, moneda y dia de pago y los incluye en la confirmacion si esta
habilitada. Los
guarda atomicamente con el inmueble y su alojamiento mediante
sp_gestalo_crear_inmueble_con_gastos; la ruta requiere la migracion y permisos
de gastos, y las tablas IANA de MySQL. La generacion automatica de cargos de
meses futuros requiere un worker aun no implementado. El nombre no puede repetirse dentro
de la misma empresa. Las zonas se seleccionan de los
identificadores de zona horaria disponibles en PHP. Las horas de entrada y
salida son obligatorias al crear, tienen precision de minutos y se interpretan
en la zona horaria del inmueble. Se pueden editar sin modificar horas de
reservas ya guardadas. Si un inmueble existente no tiene horarios, se deben
configurar en Actualizar datos. Debajo del formulario
se muestra el listado de inmuebles de esa empresa; se puede filtrar por
nombre, direccion y zona horaria y recargarlo con Actualizar inmuebles.
La casilla Habilitado controla el estado guardado. Tras crear el inmueble se
abre su ficha con los datos y el acceso Crear alojamiento para este inmueble.
La ficha ofrece Nuevo inmueble para abrir un formulario de creacion nuevo,
tambien cuando el inmueble es un alojamiento, conservando empresa y modo integrado.
El check Es tambien un alojamiento empieza desmarcado. Al marcarlo aparecen
descripcion (hasta 2500 caracteres), Disponible y Habilitado del alojamiento.
El alojamiento unico toma el nombre del inmueble y lo actualiza junto con el;
su nombre no puede editarse por separado. Se guarda esAlojamiento=1 y ambos registros
en una sola transaccion, previa confirmacion de todos los datos. Un fallo
revierte ambos. La ficha muestra el alojamiento unico, sin ofrecer crear otro.
Con el check desmarcado se guarda esAlojamiento=0 y sigue el flujo habitual.
La base instalada debe incluir inmuebles.esAlojamiento y alojamientos.descripcion
del esquema actualizado; este modulo no modifica automaticamente la base.
Tambien necesita alojamientos.tipoMoneda (CHAR(3) ASCII) y precio (DECIMAL(13,2),
no negativo), obligatorios y sin valores predeterminados en la base real.
Crear y editar alojamientos, y crear/editar inmuebles completos, permiten asignar
moneda y precio con confirmacion. El precio admite cero, hasta dos decimales
y un maximo de 99999999999.99; se valida como texto decimal, sin usar flotantes.
Para reservas, el precio se interpreta por noche; no se realizan conversiones
de moneda.
El selector incluye las monedas de curso legal vigentes por pais/territorio,
con formato CODIGO - SIMBOLO - NOMBRE DE MONEDA - paises separados por comas.
Todos los selectores de moneda ofrecen ese formato y un filtro por cualquiera
de esos datos, sin distinguir acentos ni mayusculas; una unica coincidencia se
selecciona automaticamente y con cero o varias se conserva la seleccion.
Sin JavaScript se muestra el catalogo completo. Usa los simbolos locales
de CLDR y abreviaturas monetarias convencionales verificadas cuando faltan
en CLDR; las fuentes complementarias quedan registradas. PEN se muestra con S/.
Nucleo/util/monedas.json es un catalogo local basado en Unicode CLDR 49,
vigente al 2026-12-05; incluye fuente exacta y licencia. No requiere internet
durante el uso. Excluye monedas retiradas, metales, unidades contables y cripto.
Los nombres en espanol proceden del mismo catalogo CLDR; nombresFuente registra
el archivo exacto. Cada moneda debe tener un nombre no vacio.
Actualizar el catalogo al cambiar las monedas de curso legal.
Configuracion/util/tarifa.php comparte los controles entre los cuatro formularios.
Tras crear un alojamiento se conservan moneda y precio visibles y bloqueados.
Nuevo alojamiento tambien vacia esos campos.

Configuracion > Mis plataformas abre las pestanas Seleccionar y Configurar.
Cada pestana carga su pagina sin perder empresa ni modo embebido. Si hay
cambios sin guardar, cambiar de pestana solicita confirmar que se descarten;
sin JavaScript se advierte que se perderan. Durante el recorrido de
configuracion se debe finalizar u omitir las plataformas antes de cambiar.
Seleccionar permite elegir varias plataformas
del catalogo para la empresa y desmarcarlas posteriormente. El cambio se
confirma y guarda atomicamente; desmarcar conserva el vinculo deshabilitado.
El filtro por nombre y su tacho SVG no modifican las plataformas seleccionadas.
El boton Cargar seleccion guardada permite descartar los cambios de casillas
tras confirmarlos; con JavaScript restaura la seleccion cargada en el navegador,
sin nueva consulta a la base. Cancelar conserva la seleccion y el filtro.
Sin JavaScript, la confirmacion y recarga pasan por el servidor.
Los dos botones Guardar plataformas usan un estilo principal destacado y se
adaptan al ancho de pantalla; conservan el envio y la confirmacion.
La casilla general muestra el estado total o parcial y marca o desmarca todas
las plataformas modificables, incluso las ocultas por el filtro, excepto Directo.
Al guardar, las plataformas que estaban deshabilitadas forman una cola de
configuracion. Elegir redirige secuencialmente a Configurar para cada una,
cargando una configuracion existente o permitiendo crear una nueva.
Configurar muestra un mensaje positivo de bienvenida y un boton superior
Omitir por ahora; omitir o guardar avanza a la siguiente plataforma de la cola.
En Configurar, el boton Configurar plataformas pendientes recorre las
plataformas habilitadas sin configuracion o con datos invalidos segun las
reglas actuales, salvo Directo. Los campos opcionales vacios no cuentan como
incompletos. El boton se oculta si no hay pendientes; al pulsarlo se vuelven a
comprobar y, si ya no hay pendientes, se informa al usuario.
Mis plataformas > Configurar crea o edita una unica configuracion de cobro
por plataforma habilitada, con frecuencia compatible con la modalidad.
Con JavaScript permite filtrar plataformas por nombre y selecciona automaticamente
una unica coincidencia. Antes de cambiar de plataforma solicita confirmacion si
hay cambios sin guardar; el filtro se conserva si coincide con la plataforma cargada.
Con JavaScript conserva temporalmente las plataformas consultadas y permite
actualizar los datos; el servidor sigue validando la confirmacion y el guardado.
Las fechas de vigencia se muestran solo en suscripcion y son opcionales.
El esquema de referencia aun exige fecha inicial para suscripciones: el
responsable de la base debe actualizar chk_configuracion_modalidad antes de
que se puedan guardar sin ella.
Incluye metodo de pago del cargo y referencia externa opcionales; gratuito
no admite datos de pago. La referencia no debe contener tarjeta ni CVV y
muestra ejemplos ficticios para la plataforma seleccionada.
Los registros existentes duplicados requieren revision administrativa.
Directo se muestra en modo de solo lectura y no admite cambios desde el modulo.
En Seleccionar, su casilla esta deshabilitada y su estado existente se conserva.

Actualizar datos de inmuebles permite filtrar los nombres del combo y cargar
un inmueble de la empresa con sus alojamientos a la derecha.
Junto al titulo Alojamientos asignados ofrece Crear alojamiento para abrir
un formulario nuevo con ese inmueble seleccionado, conservando empresa y embed.
No se ofrece sin inmueble seleccionado ni para inmuebles que se alquilan completos.
Debajo permite
editar nombre, direccion y zona horaria. Cada boton SVG de tacho limpia
su campo. Actualizar datos aparece al final de la pagina, valida los campos y evita nombres duplicados dentro
de la empresa sin considerar el propio inmueble como duplicado. No modifica
el estado del inmueble ni los alojamientos de inmuebles normales.
El check Es tambien un alojamiento muestra el tipo original y esta bloqueado.
En inmuebles completos se editan tambien descripcion, Disponible y
Habilitado de su alojamiento unico; su nombre sigue al del inmueble.
El popup compara los valores anteriores
y nuevos de ambos registros, y el guardado es atomico. El estado confirmado de
esos registros se verifica nuevamente bajo bloqueo; no cambia el tipo ni la asignacion. La
confirmacion tambien muestra todos los gastos fijos configurados, incluidos los
deshabilitados, y distingue los cambios pendientes.
La seccion Gastos fijos mensuales permite guardar cada gasto por separado o
incluir los cambios pendientes junto al inmueble y su alojamiento unico con
Actualizar datos. El guardado conjunto es atomico mediante
sp_gestalo_actualizar_inmueble_con_gastos en una conexion dedicada y requiere
la migracion correspondiente y permisos de ejecucion; no se sustituye por
guardados parciales si la rutina no esta disponible.
Permite configurar, modificar y deshabilitar alquiler,
mantenimiento y administracion, y agregar, modificar, deshabilitar o eliminar
logicamente gastos personalizados. Las casillas se marcan segun el estado
guardado y muestran u ocultan los campos como en Crear. Desmarcar un gasto
activo ofrece la decision de su cargo antes de guardarlo como deshabilitado;
un gasto fijo aun no configurado se activa con Actualizar datos, sin boton
individual cuando JavaScript esta disponible.
el boton + permite agregar varios gastos personalizados y guardarlos individualmente
o en conjunto. Para incluir la deshabilitacion o eliminacion de un gasto
personalizado, se selecciona la accion conjunta junto a la decision del cargo.
Sin JavaScript los gastos deben guardarse individualmente.
Los deshabilitados conservan sus datos
para reactivarlos; los personalizados eliminados no se restauran. Al
reactivar se revisan y confirman sus valores incluso si las confirmaciones
generales estan desactivadas. Al
deshabilitar o eliminar se solicita una decision sobre el cargo simulado del
mes actual; modificar o reactivar crea o actualiza ese cargo, pero guardar
sin cambios no lo modifica. Los meses
anteriores conservan su historial y la generacion automatica sigue pendiente.
Las operaciones usan las rutinas de gastos y requieren su migracion y permisos.
Se advierte antes de perder cambios pendientes en otros formularios, incluidos
los restaurados tras errores o cancelaciones; al salir de la pagina el aviso
depende del navegador. Ante un conflicto se conserva la revision enviada hasta
recargar para evitar sobrescribir cambios de otra sesion. Si falla la respuesta
al guardar un gasto, se ofrece un enlace que vuelve a cargar el inmueble sin
reenviar el formulario, para comprobar el resultado antes de reintentar.

Eliminar inmueble abre el detalle, que
permite eliminar logicamente alojamientos individuales, o eliminar el inmueble
trasladando sus alojamientos a otro inmueble de la empresa o eliminandolos
tambien. Cada alternativa requiere confirmacion final. La operacion es atomica,
valida permisos, CSRF y los datos confirmados bajo bloqueo, y conserva los
registros historicos ya eliminados. No realiza borrados fisicos.

Crear alojamiento y el acceso de la ficha
usan Configuracion/MisPropiedades/Alojamientos/Crear/crear.php. La empresa se valida en servidor; el formulario
permite seleccionar uno de sus inmuebles no eliminados, definir el nombre y
marcar las casillas Disponible y Habilitado.
Incluye Descripcion del alojamiento, opcional y de hasta 2500 caracteres.
Se guarda en alojamientos.descripcion y forma parte de la confirmacion.
Al llegar desde un inmueble recien creado, se destaca su nombre. Tras guardar
un alojamiento se conservan el nombre, descripcion, inmueble y casillas visibles; el nombre
y Crear alojamiento quedan deshabilitados hasta pulsar Nuevo alojamiento.
La descripcion tambien queda bloqueada hasta pulsar Nuevo alojamiento.
Este acceso vacia el nombre y la descripcion, conserva el inmueble y las casillas guardadas,
y permite otra creacion. Crear alojamiento se activa al escribir un nombre
no vacio; Nuevo alojamiento solo se activa despues de una creacion exitosa.
Sin JavaScript, el formulario conserva la validacion nativa del nombre
obligatorio y Nuevo alojamiento funciona mediante una solicitud GET.

Actualizar datos de alojamientos usa un combo filtrable para seleccionar el
alojamiento y muestra a la derecha los alojamientos del mismo inmueble.
Si el filtro deja una sola alternativa coincidente, la selecciona
automaticamente sin contar la opcion generica; con varias coincidencias,
conserva la seleccion actual solo si sigue coincidiendo.
Permite modificar nombre, descripcion opcional de hasta 2500 caracteres,
inmueble asignado, Disponible y Habilitado. La descripcion se carga de la base,
se compara en la confirmacion y se guarda con el resto de los datos; puede
vaciarse y se conserva al cancelar. Los tachos SVG limpian nombre y descripcion.
El guardado valida que el inmueble
destino sea de la empresa y no este eliminado, sin modificar otras filas.
El inmueble asignado no se puede cambiar si existe cualquier reserva del
alojamiento; si se conserva el inmueble, los demas datos pueden editarse.

Eliminar desde Alojamientos abre la ficha del alojamiento y su inmueble.
Eliminar alojamiento requiere confirmacion y cambia solo eliminado a 1,
sin borrar fisicamente ni modificar otros alojamientos, inmuebles o registros
relacionados. El resultado redirige al listado y se notifica una sola vez.
Excepcion: un inmueble con esAlojamiento=1 y su alojamiento son indivisibles.
No admite otros alojamientos ni traslados de entrada o salida. No se permite
eliminar su alojamiento por separado: el acceso dirige a eliminar el inmueble
completo, con confirmacion y borrado logico conjunto. Estas restricciones se
revalidan en servidor y dentro de las transacciones, no solo en la pantalla.

Menu principal > Mi personal > Situacion actual muestra el personal no eliminado
de la empresa y lo clasifica como ocupado, sin asignar o inhabilitado. Ocupado
tiene tareas pendientes o en proceso en vw_gestalo_personal_tarea; sin asignar
esta habilitado y no tiene tareas activas; inhabilitado conserva su clasificacion
sin revisar tareas. La pagina permite filtrar por nombre, documento y situacion
y usa resumen visual, estados claramente identificados y una tabla responsive.
Es una consulta de operacion y no administra ni modifica los datos personales.

Menu principal > Mi personal > Tareas es un acceso directo que lista tareas
pendientes, en proceso y completadas de la empresa. Permite filtrar
por titulo, descripcion o personal y cambiar la asignacion activa a otro personal
habilitado o inhabilitado de la empresa, o dejarla sin asignar. Reasignar abre
un popup para seleccionar el destino y guardar el cambio; Anular permanece
como accion independiente. Anular conserva
el registro con eliminado=1 y deja de mostrarla en el listado. Las tareas
completadas no ofrecen reasignacion ni anulacion. Las operaciones usan
vw_gestalo_personal_tarea, confirmacion, CSRF y revalidacion bajo bloqueo.
El popup conserva la accion de crear, asignar o anular al aceptar o cancelar.
El apartado Tareas registradas agrupa filtros y resultados en un desplegable
que aparece cerrado y puede expandirse o contraerse. Al abrirlo, la pagina
se desplaza para situar su encabezado en la parte superior de la pantalla.
Al aplicar sus filtros,
permanece abierto para mostrar los resultados y conserva la vista de asignacion
y sus filtros de personal cuando corresponda. Las tareas permiten ademas filtrar
por rango de fechas inclusivo.
En Asignar tarea los filtros de personal se distribuyen en columnas,
adaptandose al espacio disponible.
En la vista de asignacion, la linea divisoria deja mas espacio despues del
ultimo elemento de personal.
Al crear una tarea no se elige urgencia ni tipo de trabajo. Se captura una
fecha sin hora y la prioridad numerica se asigna automáticamente por empresa
y fecha, empezando en 1 y aumentando con cada tarea creada para ese día.
El listado muestra las tareas de cada fecha en orden de prioridad.
Cada tarea nueva requiere un titulo de hasta 150 caracteres y una descripcion.
Entre ambos, Instrucciones permite agregar filas de hasta 500 caracteres con
el boton +. Cada fila empieza marcada; al desmarcarla se tacha y se excluye
del guardado. Las filas vacias tampoco se guardan. Las instrucciones elegidas
se guardan en orden y en la misma transaccion que la tarea, inicialmente no
completadas. El listado y el portal del personal muestran su texto y estado.
En el portal, las tareas de hoy se agrupan por inmueble y alojamiento; los
inmuebles-alojamiento tienen un acceso propio y las tareas generales usan un
acceso GENERAL. El popup permite marcar instrucciones, confirmar antes de
desmarcarlas y guardar todos los cambios al salir o descartarlos. Un acceso
aparece tachado si todas sus tareas estan completadas. Las tareas sin
instrucciones se completan manualmente; las demas se completan cuando todas
sus instrucciones estan completadas.
Las tareas anteriores conservan su descripcion, sin instrucciones estructuradas.
Situacion actual permite abrir el mismo popup de Asignar tarea desde cada fila
del personal. Ambos accesos comparten el formulario y sus interacciones;
la confirmacion y el guardado se procesan en Tareas.
Las instalaciones existentes requieren la migracion preparada
Nucleo/util/Migraciones/Personal/actualizar_tareas_personal.sql si aun no cuentan con esa interfaz y,
despues, Nucleo/util/Migraciones/Personal/actualizar_titulo_tareas_personal.sql; no se ejecutan
automaticamente. Antes de publicar esta version tambien requiere
Nucleo/util/Migraciones/Personal/actualizar_instrucciones_tareas_personal.sql y los permisos de
la vista de instrucciones; la migracion requiere autorizacion, respaldo y
revision del estado previo, pues contiene DDL no atomico.
Menu principal > Personal > Vacaciones permite al administrador registrar
periodos ya autorizados, anularlos y consultar su historial. Los registros
nuevos se guardan como aprobada, con fechaRevision UTC, sin aprobacion posterior.
La pantalla muestra Registrada y conserva la revision de pendientes anteriores;
no convierte automaticamente solicitudes existentes. Usa
personal_vacaciones, vw_gestalo_personal_vacaciones y eliminacion logica.
Las vacaciones permiten filtrar por periodos que intersectan el rango indicado.
Menu principal > Mi personal > Historial presenta tres pestañas: Personal,
Tareas y Vacaciones. Cada pestaña consulta los registros de logs_gestalo de su
entidad y permite filtrar por texto y fechas sin modificar datos.
Menu principal > Mi personal > Turnos permite crear, actualizar y anular turnos
de una persona. Puede asignarse a un alojamiento concreto o quedar general.
Valida entrada/salida y solapamientos; no modifica turnos completados o
anulados. Usa personal_turnos y vw_gestalo_personal_turnos.
Si el personal asignado ya no esta disponible, actualizar exige elegir otro;
un alojamiento fuera de las opciones conserva su identificador y se valida
antes de guardar, sin sustituirlo automaticamente por General.
Crear turno se separa con una linea del titulo Turnos registrados, seguido
de los filtros y la tabla.
La situacion actual incluye En turno cuando el intervalo confirmado contiene
la hora actual; Ausente por vacaciones aprobadas tiene prioridad.
Los turnos, vacaciones y faltas vigentes conservan sus relaciones historicas,
pero muestran una indicacion generica si el personal o alojamiento relacionado
fue eliminado; no exponen el registro eliminado en estos listados.
No permite solapar vacaciones registradas o solicitudes pendientes anteriores
del mismo personal. No requiere cambiar el esquema ni ejecutar una migracion.

Configuracion > Mi personal es un acceso directo al listado de la empresa,
con filtros por nombre, documento y estado, sin incluir eliminados. Permite
mostrar un resumen visual de habilitados e inhabilitados dentro
del listado y distinguir cada estado con una etiqueta clara. Crear personal se
destaca en la cabecera del listado con icono, mayor tamano y contraste, tambien
en pantallas estrechas. Debajo del resumen de estados hay 2rem de espacio y una
linea divisora antes de los filtros. Permite seleccionar una fila para habilitar,
inhabilitar, actualizar datos en otra pagina o eliminar. La eliminacion siempre
requiere confirmacion y no permite restauracion.
Crear registra nombres, apellidos, tipo y
numero de documento obligatorios; fecha de nacimiento, nacionalidad, telefono,
correo y direccion son opcionales. Usa los catalogos y controles de
documento y nacionalidad de huespedes, confirmacion previa y guardado
transaccional por empresa mediante vw_gestalo_personal. La base instalada
requiere personal.tipoDocumento VARCHAR(60) y nacionalidad VARCHAR(50).
Crear personal incluye Edad (anios completos) al lado de Fecha de nacimiento,
con sincronizacion bidireccional. Al escribir edad conserva dia/mes existentes
o usa los de hoy si no habia fecha, y advierte que deben verificarse.
Edad es opcional y no se guarda por separado; no requiere cambios en BD.
El formulario agrupa datos basicos, documento y datos adicionales, identifica
los obligatorios y permite cancelar el alta con regreso al listado.
Habilitar/Inhabilitar filtra el personal no eliminado por nombre o documento
y cambia solo personal.habilitado, mediante confirmacion y revalidacion bajo
bloqueo. Crear inicia habilitado segun el valor predeterminado de la base.
La base debe tener personal.habilitado BOOLEAN NOT NULL DEFAULT 1.
Actualizar datos permite editar los mismos datos personales sin cambiar el
estado de habilitacion. La confirmacion compara valores anteriores y nuevos;
el guardado revalida y verifica los datos confirmados bajo bloqueo.
La pagina separa la seleccion de la persona de los bloques basicos, documento
y datos adicionales, y permite cancelar con regreso al listado.
Eliminar muestra las tareas pendientes o en proceso para asignarlas
individualmente a otro personal de la empresa o dejarlas sin asignar. Un
selector general aplica un destino a todas; si difieren muestra Personalizado.
Los destinos inhabilitados se indican y la confirmacion advierte que se
habilitaran. La reasignacion, habilitacion necesaria y eliminacion logica son
atomicas; tareas completadas o eliminadas permanecen intactas. Cancelar no
guarda. El evento de purga existente puede borrar fisicamente el personal
tras seis meses si ya no quedan dependencias. Se requiere que
personal_tarea.idPersonal admita NULL y este instalada vw_gestalo_personal_tarea.
El SQL de referencia aun contiene triggers de auditoria de personal que
referencian paisEmisorDocumento, ausente de la tabla actual. El responsable
del esquema debe corregirlos y verificar la base instalada antes de escribir
personal; este modulo no modifica triggers ni tablas.

Configuracion > Mis huespedes abre directamente el listado de la empresa,
con filtros por nombre, documento y estado vetado o permitido. Crear huesped se
destaca como accion principal con icono, mayor tamano y contraste, y ocupa el
ancho disponible en pantallas estrechas. Cada fila permite Vetar o Permitir y
abrir Actualizar datos en otra pagina. El estado se revalida bajo bloqueo y se
respeta la preferencia de confirmacion; cancelar o guardar vuelve al listado
con sus filtros. No se ofrece eliminar huespedes.

Configuracion > Mis reservas abre un listado con pestanas Todas, Actuales,
Futuras y Anteriores. Todas incluye las reservas de la empresa; Actuales muestra
las reservas en curso cuyo intervalo confirmado incluye el instante actual;
Futuras incluye aquellas cuya entrada real o prevista sea posterior al instante
actual; Anteriores incluye aquellas cuya salida real, o prevista si falta la real, ya
paso. Los filtros por huesped, alojamiento, inmueble, estado e ingreso local se aplican
en el servidor a todos los resultados; se muestran hasta 25 reservas por
pagina y la navegacion conserva filtros, empresa y modo embebido. Cada fila
ofrece accesos visibles para Modificar, Confirmar y Revisar cancelacion cuando
corresponden. Revisar cancelacion queda fuera de «Información de acciones»;
el desplegable nativo conserva explicaciones y las demas acciones y funciona
sin JavaScript. Cancelar lleva a la revision del cargo; las acciones se revalidan
y respetan la preferencia de confirmacion. Las pestanas son enlaces normales
y tambien funcionan sin JavaScript.
Crear exige nombres, apellidos, tipo y numero de documento. Tipo de documento
es un combo filtrable por sigla y pais, con SVG para limpiar solo el filtro.
Guarda la etiqueta completa, por ejemplo DNI - Peru. La base instalada debe
tener huespedes.tipoDocumento VARCHAR(60); otro agente gestiona esa ampliacion,
el modulo no modifica tablas. El catalogo y sus fuentes se documentan en
Configuracion/README.txt. Fecha de nacimiento, nacionalidad, telefono, correo
y direccion son opcionales. Al crear o editar, el telefono no vacio debe usar
formato internacional con +, codigo de pais geografico asignado y entre 8 y
15 digitos. La biblioteca valida el prefijo, no que el numero exista.
Nacionalidad usa un combo filtrable con etiquetas completas como Peruana - Peru,
con SVG para limpiar solo su filtro. Incluye los 193 miembros ONU y sus dos
observadores; Sin especificar guarda NULL. Requiere nacionalidad VARCHAR(50).
Los codigos antiguos pueden conservarse al editar el mismo huesped.
Actualizar datos carga un huesped de la empresa y
permite modificar sus datos sin cambiar el estado vetado. Vetar/Permitir cambia
solo ese estado mediante confirmacion. Las operaciones usan vistas y
transacciones con bloqueo, y no permiten Eliminar desde estos accesos.

El menu principal Reservas incluye «Reservar» y, en el grupo «Disponibilidad y reservas»,
«Disponible para hoy», «Check-in», «Check-out», «En curso», «Anteriores sin confirmar»,
«Anulados», «Cancelados» e «Historial».
Check-in abre las reservas pendientes y Check-out las reservas en curso.
Anteriores sin confirmar aparece debajo de En curso y muestra todas las
reservas en estado reservada, sin check-in ni check-out, cuya salida prevista
ya paso. Validar la estancia exige confirmar que se realizo y se pago el
importe completo de sus noches y cargos previstos. Registra las fechas
previstas como entrada y salida, finaliza y guarda el total declarado pagado
en el historial de acumulados, sin realizar cobros automaticos. Todo se guarda
en una transaccion mediante las vistas existentes, con revalidacion de
reserva, detalle financiero, pagos y disponibilidad. No modifica tablas.
Anulados abre Mis reservas con
el filtro de estado anulada y permite revertir la anulacion tras una revision. Cancelados abre
Mis reservas con el filtro de estado cancelada.
Historial abre las reservas anteriores con filtros y permite seleccionar cada
fila para modificar fechas, tambien en reservas canceladas o anuladas.
En la columna Estado, Historial presenta cada etiqueta con inicial mayuscula
(por ejemplo, «Finalizada»), sin cambiar el estado guardado ni los filtros.
Las reservas en estado reservada cuya salida prevista ya paso muestran
«reservada (Fuera de fecha)» en Mis reservas y «Reservada (Fuera de fecha)»
en Historial.
Muestra directamente Anular o Revertir anulacion cuando corresponden, sin
desplegable de informacion de acciones.
Con JavaScript, Anular abre la confirmacion sobre el mismo Historial; Cancelar
cierra el popup sin navegar y Aceptar actualiza el listado conservando el contexto.
Disponibles muestra una tabla por inmueble
y tarjetas para inmuebles-alojamientos, con precio por noche, dias desde hoy
hasta el proximo ingreso activo y fecha de ese ingreso. Si no existe un ingreso
futuro se indica expresamente. Cada alojamiento abre su calendario.
Los nombres de alojamiento en las tablas aparecen en negrita, sin color azul
ni subrayado; se conserva el acceso al calendario por fila y por teclado.
Se incluyen alojamientos habilitados, no eliminados, de inmuebles habilitados y
no eliminados, con disponible=1 y sin ingreso local hoy en reservas pendientes,
en curso o finalizadas. El check-out no afecta este filtro: un alojamiento puede
seguir ocupado. La pagina lo advierte y pide consultar el calendario.
Check-in y En curso muestran respectivamente reservas en estado
reservada y en curso de inmuebles y alojamientos no eliminados, por inmueble
y periodo de ingreso local. Check-out muestra tambien las reservas en curso,
incluidas las anteriores al cambio que ya tengan una salida registrada, para
revisar su salida real. Las reservas de inmuebles-alojamientos aparecen
en tarjetas visibles sin desplegarlas; En curso conserva las
acciones de consultar, modificar y anular. Los accesos Registrar check-in,
Registrar check-out y Ver datos y modificar se muestran como botones con
foco visible, sin cambiar sus destinos ni el contexto de la reserva.
En Disponibles, Check-in, Check-out y
En curso, cada tabla de inmueble
se presenta separada dentro de un recuadro de bordes redondeados, conservando
el desplazamiento horizontal en pantallas estrechas.
Disponibles y Check-in permiten filtrar por nombre los inmuebles
mostrados, incluyendo los inmuebles-alojamientos, sin distinguir acentos ni
mayusculas. Sin JavaScript se muestran todos los inmuebles de cada vista.
Check-in incluye Anteriores, Hoy, Manana, En 7 dias, En 1 mes,
En 1 año y Mas adelante; En curso incluye Futuras, Hoy, Ayer, Hace 7 dias,
Hace 1 mes, Hace 1 año y Mas atras. Manana y Ayer corresponden al dia local
inmediato; las reservas no se duplican en los grupos de 7 dias. Los limites
son inclusivos, con meses y
años calendario ajustados al fin del mes. Las reservas pendientes se pueden
confirmar en cualquier momento si tienen fechas previstas validas; se
revalidan bajo bloqueo. Check-in permite registrar solamente la entrada real,
conserva el detalle y total reservados como importe inicial y cambia el estado
a en curso. Muestra el ingreso previsto sobre la salida prevista y lo propone
como fecha y hora real de entrada en la zona del alojamiento; puede modificarse.
No registra salida real. El alojamiento permanece ocupado hasta
registrar Check-out, incluso si se supera la salida prevista.
En Check-out se registra la salida real y se elige cobrar las noches previstas
o las reales; las noches nuevas usan la tarifa reservada. Se conservan las
decisiones financieras ya registradas para las noches aplicables. Si la salida
supera la fecha y hora previstas se pregunta si aplicar un cargo unico y, de
ser asi, se solicita su importe. Al revisar se muestra el total acordado;
este no representa el dinero recibido. La confirmacion guarda la seleccion
financiera y la salida real en una transaccion y finaliza la reserva.
Ambas vistas aclaran que el estado de la reserva no indica si hay cobros:
puede haber un pago total, parcial o ninguno antes o despues de confirmar.
En curso permite consultar y modificar la reserva o anularla. Los popups de
Check-in y Check-out son obligatorios aunque la preferencia general este desactivada.
Revertir anulacion recupera el ultimo estado anterior registrado; si no hay
historial disponible, pide elegir entre en curso y finalizada. El historial
se purga despues de seis meses. Antes de volver a en curso comprueba fechas,
alojamiento y ausencia de solapamientos bajo bloqueo. Requiere la vista
vw_gestalo_estancias_cambios_estado; para instalaciones existentes revisar
Nucleo/util/Migraciones/Reservas/instalar_vista_cambios_estado_reservas.sql
antes de su instalacion autorizada.
Las paginas requieren sesion, validan empresa y conservan el modo embebido.

El menu de GESTALO sigue la distribucion del anfitrion: opciones principales
en celeste, Configuracion en amarillo y sus opciones inmediatas en celeste.
Reservar abre una tabla con los inmuebles habilitados de la
empresa. Cada fila abre directamente su calendario si es alojamiento, o su
lista de alojamientos en caso contrario; la tabla indica el tipo y el enlace
se puede activar con teclado. Conserva la empresa y el modo embebido al navegar.
El titulo «Disponibilidad y reservas» aparece antes de Reservar, seguido de
Disponible para hoy. Una linea divisora queda debajo de ese acceso y antes de
«Gestion de estancias», titulo de Check-in, Check-out y En curso. Otra linea
divisora precede al titulo «Historial y reservas inactivas», que agrupa
Anulados, Cancelados e Historial, en ese orden. Los titulos se muestran en negrita, sin
recuadro, y se ajustan a varias lineas si es necesario.
Reservar
explica que el filtro de ingresos de hoy puede incluir reservas en curso y
que las reservas pueden ser futuras. Las paginas de inmueble
y calendario permiten volver a Reservar conservando empresa y modo embebido.
Las etiquetas de disponibilidad y reservas pueden ocupar varias lineas para
que el menu no las recorte.
En Reservar los inmuebles aparecen primero y los inmuebles-alojamientos despues.
Cuando ambos tipos existen, la pagina los presenta con encabezados
"Inmuebles" e "Inmuebles-Alojamientos".
Reservar omite la lectura de alojamientos si no hay inmuebles-alojamientos.
Al elegir un inmueble, se consultan solo sus alojamientos habilitados.
Disponible para hoy lee los datos de ingreso sin datos personales ni precios
de las reservas. Calcula en un recorrido los ingresos de hoy y el proximo
ingreso por alojamiento, segun la fecha local. Una estancia finalizada puede
contar como ingreso de hoy, pero nunca como proximo ingreso.
Las vistas de Check-in, Check-out y En curso consultan las reservas del
estado indicado con su inmueble, sin recuperar por separado todos los inmuebles.
php tests\reservas-carga.php comprueba estos recorridos con lecturas simuladas.

Cada alojamiento abre un calendario: las noches de reservas reservadas o
en curso se muestran con fondo negro y numero gris en negrita, y no se pueden seleccionar
como entrada ni como salida. Se seleccionan dos fechas distintas en
cualquier orden: la anterior es el check-in previsto y la posterior el
check-out previsto. Se permite elegir hoy aunque la hora de entrada ya haya
pasado, pero no una fecha anterior. El intervalo usa la hora de entrada y
salida configuradas en el inmueble, en su zona horaria; el check-out es
exclusivo. Se comprueba el solapamiento por fecha y hora. La fecha de salida
de una reserva existente no se marca por ella como noche ocupada, aunque las
horas aun pueden impedir seleccionarla; la fecha de entrada de la siguiente
reserva si se marca y no puede seleccionarse en el calendario.
El calendario aclara que una fecha clara no garantiza disponibilidad,
porque tambien se comprueban los horarios antes de guardar. Las etiquetas
para lectores de pantalla indican noches reservadas y fechas pasadas sin
presentar como disponible una noche que solo se sabe que no esta reservada.
Si una seleccion conservada contiene una fecha que ahora esta reservada,
se limpia y se solicita elegir otras fechas.
Los previstos se guardan en UTC y no cambian al editar los horarios del
inmueble. Sin horarios configurados no se puede guardar. Las horas locales
inexistentes o ambiguas por cambio de horario se rechazan explicitamente.
Los listados, filtros y confirmaciones de reservas muestran las fechas en la
zona del inmueble. Modificar presenta y recibe horas locales y las convierte
a UTC al guardar; si una fecha no se cambia conserva el instante original.

Guardar reserva calcula y muestra noches por precio del alojamiento y guarda
el precio de cada noche, moneda y total; cambiar el precio o moneda del
alojamiento no altera reservas ya creadas. Se puede cambiar el precio por
noche desde un dialogo: solo para esa reserva, o
para esa reserva y el precio del alojamiento aplicable a reservas futuras.
Seleccionar fechas y cambiar la tarifa conserva los botones del mes y el foco.
Cambiar solo la tarifa recalcula el total sin sustituir las noches de los cargos.
La lista de huespedes se envia una vez si hay horarios configurados. Al agregar
un acompanante se copian las opciones originales, sin heredar la seleccion ni
los filtros del titular o de otro acompanante.
El precio general se actualiza exclusivamente al guardar la reserva y en la
misma transaccion; cancelar o fallar el guardado no lo cambia. El dialogo
pide datos necesarios y aparece aunque las confirmaciones esten desactivadas.
Antes de enviar el formulario, el resumen en vivo muestra alojamiento,
fechas y horarios locales, huesped, precio por noche, noches y total estimado,
y si el cambio de precio afectaria futuras reservas. Avisa que el servidor
vuelve a comprobar disponibilidad y precio; si las confirmaciones estan
activadas, despues se presenta la revision autoritativa antes de guardar.
Aclara que el total incluye los cargos extra seleccionados, pero no impuestos,
y que GESTALO aun no calcula el IGV. Los cambios de fechas, huesped e importe se anuncian
mediante una region de estado accesible sin repetir anuncios al escribir cada
caracter del nombre del huesped.
Al cambiar las fechas previstas se mantiene la tarifa de cada fecha que
permanece y se retiran las fechas que
ya no estan incluidas. Si hay fechas nuevas y la tarifa actual difiere de la
ultima tarifa elegida, se pregunta cual aplicar solo a las fechas nuevas.
La reserva conserva su moneda: si la moneda configurada cambio, se ofrece la
tarifa guardada o una tarifa manual en la moneda de la reserva, sin conversion.
La tarifa elegida queda como referencia para futuras ampliaciones. El total
se recalcula sumando noches y cargos extra conservados. Al retirar noches con
cargos se exige confirmacion aunque la preferencia general este desactivada;
las noches nuevas no reciben cargos automaticamente.
El titular es obligatorio. Se pueden agregar acompanantes existentes de la
empresa o nuevos, sin repetir titular, acompanantes ni documentos; los vetados
se advierten. El titular existente se filtra por nombre o documento; el combo
muestra solo coincidencias y selecciona automaticamente la unica alternativa.
Cada acompanante tiene filtros independientes para buscar un huesped existente
por nombre o documento, y para seleccionar el tipo de documento y la nacionalidad
de un huesped nuevo. Cada filtro permite limpiar la busqueda y selecciona
automaticamente una unica coincidencia.
Cada cargo extra tiene importe por noche en la moneda de la
reserva, descripcion opcional y una o mas noches seleccionadas. Se permiten
varios cargos por noche; el resumen y la confirmacion muestran el total.
La creacion de acompanantes, reserva, noches y cargos es transaccional.
Modificar muestra acompanantes y cargos existentes.
Permite elegir un huesped de la empresa o crear uno. Un huesped
vetado puede seleccionarse, pero aparece una advertencia roja y se repite en
la confirmacion si esta habilitada. La creacion del huesped y la reserva se
hacen en una misma transaccion; antes de guardar se bloquea la empresa y se
verifica nuevamente la disponibilidad y los datos confirmados. La reserva
se guarda en estado reservada con fechas previstas, sin entrada ni salida
reales. Las modificaciones de reservas activas tambien comprueban fechas
completas y solapamientos. Cancelar permite reservas sin check-in cuya salida
prevista no haya pasado; solicita elegir cancelacion gratuita, total, monto o
porcentaje del total y, si hay cargo, pendiente o cobrado externamente. Guarda
la modalidad, valor, importe y estado en la reserva y los muestra en el
historial. El porcentaje se redondea a dos decimales; no se ejecutan cobros ni
devoluciones automaticas. El alquiler, el desalojo, la simulacion de ingresos y el
IGV aun no estan implementados.
La estructura de referencia prepara ademas cargos de cancelacion/anulacion por
noche, con tarifa reservada o manual, liquidaciones auditables y devoluciones
fisicas parciales sin automatizacion. La aplicacion aun debe integrar ese
contrato: para nuevas cancelaciones puede guardar la modalidad `por_noches`,
seleccion y total por noche sin limitarse al total original; el total puede
ser cero y no se cambia a `gratuita` por ese motivo. Para anulaciones
usa la liquidacion porque el CHECK legado no admite importes en estado
`anulada`. No inferir cobros del estado ni duplicar el cargo legado en el
acumulado. La reversion exige registrar la decision por cada compromiso
pendiente, sin resumir decisiones distintas en la cabecera. Si se desconoce
el origen de una devolucion, el usuario puede imputarla a un compromiso; se
conserva la revision sin enlace y la nueva `imputacion_autorizada`, contando
solo la ultima revision del hecho. Revisar
`NuevasBD/Produccion/cobros_reservas.md`; no activar hasta integrar las rutas,
validar la reversion de anulaciones y probar concurrencia.
Las fechas visualizadas proceden de previstos en reservas y fechas reales en
reservas en curso mediante vw_gestalo_estancias. Una reserva activa sin fechas validas impide
mostrar el calendario y genera un error, para no presentar dias como libres
cuando no se puede determinar su estado.
La vista debe estar instalada en la base GESTALO antes de desplegar este
cambio; no ejecutar el esquema inicial completo sobre una base existente.

Inventario > Situacion consulta las unidades registradas en Produccion,
agrupadas por articulo, categoria, ubicacion actual, estado y vencimiento.
Muestra los conteos de las unidades registradas sin estimar cantidades ni
modificar ubicaciones. Un almacen asociado a un inmueble y las unidades
asignadas directamente a ese inmueble comparten una sola ubicacion logica;
cada unidad se cuenta una vez y conserva su ubicacion fisica original.
Inventario > Historial presenta en orden cronologico inverso los movimientos
que efectivamente se registraron para cada unidad: recepciones, traslados,
asignaciones, mantenimiento, ajustes, consumo, retiros, perdidas, devoluciones y
movimientos ejecutados desde solicitudes. Permite buscar por articulo, motivo,
ubicacion o referencia, filtrar por tipo, fechas UTC y unidad, y pagina los
resultados. Muestra estados anterior/nuevo, ubicaciones origen/destino, motivo,
cuenta confirmadora y referencias a compra o solicitud cuando existen. Los
nombres de ubicaciones proceden del catalogo actual; los identificadores quedan
registrados en cada movimiento. Si la fecha de confirmacion UTC difiere de la
fecha del movimiento, tambien muestra la confirmacion. No muestra aprobaciones
sin ejecucion ni compras en preparacion, y consultar no modifica datos. En los
movimientos solicitados muestra quien pidio la accion y quien la ejecuto; en
los movimientos directos identifica a quien los registro. Si una consulta falla
por una interfaz SQL, columna, vista o permiso ausente, la pagina muestra una
indicacion segura y conserva el detalle tecnico en el registro de errores.
Personal > Solicitudes e Inventario > Solicitudes abren la misma gestion para
Administrador y Anfitrion. El listado permite filtrar por estado y seleccionar
el titulo de cada solicitud para revisar su contenido y procesarla; el regreso
conserva la empresa, el filtro y el modo embebido. Los titulos vacios muestran
el numero de solicitud. El acceso es distinto del portal del personal.
Las propuestas proceden del portal autenticado del personal.
El portal del personal contiene las pestanas Tareas asignadas y Solicitudes,
en ese orden. Tareas asignadas es la seccion inicial. Ambas se distinguen como
pestanas con fondo azul claro; la activa tiene un tono mas intenso y borde
inferior azul oscuro.
Tareas muestra solo las tareas no eliminadas de hoy segun la zona horaria del
inmueble, asignadas a la empresa y persona de la sesion. Incluye titulo,
descripcion, prioridad, estado, inmueble y alojamiento; la fecha no se repite
en cada tarea.
Muestra los nombres del titular y acompanantes de la reserva vinculada o de la
estancia activa del alojamiento (tambien inmueble-alojamiento), con un enlace
para llamar en lugar del numero visible. Los telefonos con formato internacional
y prefijo geografico asignado tambien permiten contactar por WhatsApp. Ambos
accesos tienen apariencia de boton y se adaptan al espacio disponible; si falta
el numero o su formato no permite llamar, se indica. Si no permite WhatsApp,
se solicita actualizarlo con codigo de pais.
El personal puede
confirmar la tarea completada o devolverla a pendiente, siempre con aviso previo,
CSRF y revalidacion bajo bloqueo. No puede cambiar la asignacion. Cada pestana
carga sus propios datos para que un fallo no impida consultar la otra.
El formulario del personal solicita titulo y descripcion obligatorios, sin
opciones de inventario, y registra una propuesta de tipo otra para la revision
existente. Si se intenta cargar opciones desde una pestana anterior, se informa
que ya no estan disponibles y se conservan el titulo y la descripcion escritos.
El titulo usa motivo y la descripcion datosPropuestos de las vistas existentes;
los registros anteriores se siguen mostrando como titulo o motivo. No requiere
cambios de esquema ni altera solicitudes historicas.
Si una consulta falla por una interfaz SQL, columna, vista o permiso ausente,
la pagina muestra una indicacion segura y conserva el detalle tecnico en el
registro de errores del servidor.
Cada detalle se puede aceptar o rechazar por separado; en solicitudes de
movimiento se puede aceptar todo lo pendiente y decidir si los movimientos
aprobados se registran ahora o despues. La respuesta escrita es opcional; el
solicitante puede consultar el estado, las decisiones y la respuesta, y cancelar
sus propias solicitudes pendientes. Administrador/Anfitrion puede cancelar
solicitudes pendientes o parciales. Las decisiones y movimientos se confirman
con revalidacion bajo bloqueo; aprobar por si solo no modifica unidades.
El estado parcial indica que ya hay decisiones, aunque queden detalles sin
resolver.
Inventario > Compras permite a Administrador y Anfitrion registrar
compras editables, ordenarlas y recibir sus lineas de forma parcial. El acceso
Registrar compra crea una compra en preparacion. La pagina
incluye accesos a Situacion del inventario y Acciones, conservando el contexto
de empresa y el modo embebido al navegar. El formulario permite crear un
proveedor desde el boton + junto al selector, en un popup con
Guardar y Cancelar. Al guardar se selecciona el nuevo proveedor sin recargar
ni perder los datos de la compra. Sin JavaScript la creacion se abre en otra
pestana y es necesario recargar la compra para actualizar la lista.
Una compra en preparacion no modifica existencias y solo se puede editar antes de ordenarla.
Ordenar lo habilita para recepcion y protege sus datos; cada recepcion crea una
unidad por pieza en el almacen de destino. La compra pasa a recibida al completar
todas sus lineas. Solo se ofrecen destinos que admiten recepcion: un almacen
inhabilitado o asociado a un inmueble eliminado no puede recibir. Un inmueble
inhabilitado pero no eliminado si puede recibir. La moneda usa el catalogo compartido, cada linea registra
cantidad y costo unitario, y se exige vencimiento para articulos que lo
requieren. No hay un maximo funcional de lineas por compra; aplican los limites
tecnicos del servidor. El listado filtra en el servidor y pagina los resultados.
Se puede cancelar una compra en preparacion, una orden pendiente o una compra
recibida. Si hay unidades recibidas, la pantalla exige elegir si se conservan
o se devuelven.
La devolucion usa primero las unidades de esa compra que sigan en almacen. Si
faltan, puede completarse con unidades disponibles del mismo articulo en
cualquier almacen de la empresa, sin importar si el articulo es consumible o
duradero. Estas unidades sustitutas se descuentan del inventario marcandolas
retiradas; cada movimiento queda asociado a la linea de compra cancelada y cada
unidad conserva su propio origen. La confirmacion muestra articulo, almacen y
cantidad sustituta, y siempre es obligatoria antes del descuento, incluso si la
empresa desactivo las confirmaciones. Si no alcanza el inventario del mismo
articulo, se bloquea la devolucion y se explica el faltante; aun puede
cancelarse conservando las unidades. Sin sustituciones, la confirmacion sigue
la preferencia de la empresa. No se eliminan compras ni lineas ordenadas.
La compra conserva una actividad inmutable con quien preparo o edito la compra,
la ordeno, registro cada recepcion o la cancelo, y la fecha UTC de cada evento.
Las unidades recibidas conservan ademas el responsable en su historial de
movimientos. Las operaciones usan vistas, transacciones, bloqueo de empresa y
CSRF.

Inventario > Acciones incluye en la explicacion un enlace contextual a Compras,
con estilo discreto, foco visible y los parametros de empresa y vista embebida.
Inventario > Acciones permite a Administrador y Anfitrion registrar
traslados, asignaciones a inmuebles, inicio/fin de mantenimiento, consumo, bajas
y perdidas. Se pueden seleccionar hasta 100 unidades del mismo articulo; cada
una conserva su propio movimiento y el cambio completo se guarda en una
transaccion. La recepcion de compras se realiza desde Compras.
El acceso Situacion del inventario conserva la empresa y el modo embebido.
Se selecciona primero una categoria y luego un articulo para ver sus tipos de
operacion. Con JavaScript, el catalogo de la empresa se carga al abrir la
pagina y los combos se filtran en el navegador sin nuevas consultas; al
recargar se actualiza el catalogo. El boton consulta las unidades disponibles
de la operacion seleccionada; sin JavaScript permite avanzar por cada paso.
El servidor revalida los datos al registrar la accion. Los botones + junto a
categoria y articulo abren formularios emergentes con Guardar y Cancelar;
usan las mismas validaciones y confirmaciones de Configuracion. Al guardar
se actualiza el catalogo y se selecciona el registro creado. Sin JavaScript
los accesos abren las paginas habituales. Crear un articulo no genera unidades:
estas se registran mediante compras y recepciones.
Las marcas de tiempo de movimiento y confirmacion se registran en UTC. El
formulario explica cada operacion: traslado cambia la ubicacion de una unidad,
mientras que asignacion destina una unidad desde un almacen a un inmueble. Los
tipos de operacion se cargan despues de elegir un articulo: traslado, asignacion,
baja y perdida estan disponibles para ambos tipos; consumo solo para consumibles,
y mantenimiento solo para duraderos. La ubicacion y el estado de cada unidad
determinan cuales se pueden seleccionar. Si no hay compras ordenadas, se informa
que este acceso recibe compras existentes pero no las crea ni las ordena.
Las acciones usan vistas, confirmacion de cambios segun la preferencia de la
empresa, token CSRF y revalidacion bajo bloqueo. No se usa el modelo anterior
productos/kardex_movimientos.
Los destinos muestran una sola opcion por ubicacion logica, con el nombre
actual y el sufijo Independiente o Inmueble. No se admite un traslado entre un
almacen y su propio inmueble. Los traslados entrantes y salientes se permiten
en almacenes o inmuebles inhabilitados; un inmueble eliminado conserva su
inventario e historial y permite salidas, pero no nuevas entradas. Antes de
ejecutar se bloquean las ubicaciones relacionadas y se revalidan su estado,
asociacion y unidades; lo mismo aplica al ejecutar solicitudes.

La configuracion de categorias de inventario se inicia usando el modelo
oficial de Produccion: categorias_articulo clasifica articulos como
consumibles o duraderos. Las categorias se administran desde Configuracion;
el listado permite elegir categorias sugeridas faltantes, agrupadas por tipo,
con seleccion completa independiente por grupo cuando JavaScript esta activo
y texto ajustado al panel, sin crear automaticamente articulos ni existencias.
La creacion se realiza
mediante las vistas autorizadas, en una transaccion con bloqueo de empresa.
Los accesos Crear categoria y Crear categorias sugeridas se destacan con icono,
mayor tamano y contraste; en pantallas estrechas ocupan el ancho disponible.
No se usa el modelo anterior productos/kardex_movimientos para las paginas
nuevas.
Configuracion > Mi Inventario > Articulos mantiene el catalogo de articulos
oficial, incluidas descripcion, categoria, requisito de vencimiento y estado.
Al crear un articulo se puede crear y seleccionar una categoria mediante el
boton + y su popup, sin perder los datos del formulario.
Crear articulo se destaca con icono, mayor tamano y contraste, y ocupa el ancho
disponible en pantallas estrechas. Crear articulos sugeridos ofrece articulos
faltantes por categoria sugerida habilitada, con seleccion individual o de
todo el grupo; no crea existencias y el requisito de vencimiento se configura
despues. Los nombres de articulos nuevos son unicos dentro de cada categoria.
Las categorias anteriores no se modifican automaticamente. No gestiona compras,
costos ni existencias.
Configuracion > Mi Inventario > Almacenes permite registrar un almacen
independiente o asociarlo a un inmueble de la empresa, con un maximo por
inmueble. El asociado usa el nombre actual del inmueble. La primera asociacion
incluye retroactivamente las referencias anteriores; despues no puede cambiar
si existen unidades, compras o movimientos. No se reescriben los movimientos.
Al crear, una casilla permite elegir un inmueble y muestra su nombre y
direccion; la direccion se copia al almacen al guardarlo. Sin marcarla se
ingresan el nombre y la direccion opcional de un almacen independiente.
Permite buscar, crear, editar y habilitar/inhabilitar sin eliminar referencias.
Crear almacen se destaca con icono, mayor tamano y contraste, y ocupa el ancho
disponible en pantallas estrechas.
Configuracion > Mi Inventario > Proveedores mantiene los contactos de
abastecimiento de la empresa, sin eliminar los que ya esten referenciados por
compras. Crear proveedor se destaca con icono, mayor tamano y contraste, y
ocupa el ancho disponible en pantallas estrechas. Las operaciones se realizan
en Inventario > Compras, no desde este catalogo.

Instalacion
-----------
1. Verificar el contrato y las rutas de la version instalada de OpenDoors V2.
   Comparar cualquier carpeta GESTALO existente antes de reemplazar archivos.
2. Copiar esta carpeta completa a Modulos/GESTALO del anfitrion. Mantener
   Nucleo/util y Configuracion/util protegidos contra acceso HTTP directo y comprobar que la regla
   correspondiente de Apache este activa. El modulo necesita las utilidades
   verificadas util/Seguridad/verificar.php, util/Seguridad/modulos.php,
   util/BaseDatos/db.php y util/BaseDatos/conexion_mysql.php. El anfitrion
   debe agrupar por empresa y validar cuenta, empresa, habilitacion y licencia
   mediante empresaModulo. El anfitrion independiente tambien implementa
   ese contrato y guarda sus utilidades en Complementos/util.
   Instalar las dependencias fijadas con Composer en Nucleo/util mediante
   `composer install --no-dev --no-interaction --no-scripts --no-plugins`.
   Incluir Nucleo/util/vendor al distribuir el modulo; el Dockerfile raiz las
   instala durante la compilacion. Mantener actualizados los metadatos de
   libphonenumber y su composer.lock cuando cambien los codigos de pais.
3. Registrar el nombre exacto GESTALO en la tabla general modulos y asignar
   y habilitarlo en empresas_modulos para la empresa correspondiente. Usar
   el procedimiento administrativo adecuado al esquema real del anfitrion.
4. Configurar DB_NAME_GESTALO en el entorno del proceso PHP con el nombre
   de la base propia del modulo. La conexion reutiliza DB_HOST, DB_PORT,
   DB_USER y DB_PASS de la conexion compartida del anfitrion;
   todas las bases deben estar en el mismo servidor MySQL y esa cuenta debe
   poder acceder a GESTALO. No se requiere incluir el db.php propio de
   OpenDoors: ese selecciona otra base. No incluir contrasenas en el codigo
   ni en este archivo. La verificacion de cargos de Confirmaciones usa la
   conexion central DB_NAME_EMPRESAS y requiere SELECT en sus vistas
   v_emp_empresas_cuentas y v_emp_cargos. Revisar la configuracion y
   verificacion TLS del anfitrion.
   Configurar tambien GESTALO_ENC_KEY: texto literal de exactamente 32 bytes,
   obligatorio para enlaces de acceso del personal con AES-256-GCM (OpenSSL).
   No hay clave aleatoria de respaldo ni valores predeterminados. No incluirla
   en codigo ni documentacion y mantenerla estable entre despliegues.
   Los enlaces ahora usan empresa y personal cifrados; regenerar los antiguos.
5. Con autorizacion, preparar el esquema MySQL 8.4 y permisos necesarios.
   La estructura oficial se mantiene en gestalo_prod.sql fuera del modulo.
   Nucleo/util/esquema.sql es una copia inicial que puede estar desactualizada:
   no usarla como migracion ni ejecutarla sobre una base existente.
   Para una base existente anterior a los horarios, revisar y ejecutar una
   sola vez Nucleo/util/Migraciones/Propiedades/actualizar_horarios_inmuebles.sql con respaldo previo.
   El script agrega las columnas sin asignar horarios a los registros previos
   y altera la vista y los disparadores de auditoria. Antes, comparar y
   respaldar sus definiciones y DEFINER, comprobar permisos y detener escrituras.
   MySQL confirma los cambios DDL por separado: si falla el reemplazo de un
   disparador, restaurarlo antes de reanudar las escrituras.
   Para reservar o cancelar con importes en instalaciones existentes, revisar
   y ejecutar una sola vez Nucleo/util/Migraciones/Reservas/actualizar_reservas_importes.sql. El
   usuario indico que no hay reservas anteriores. Antes, respaldar, comparar
   tablas, vista, triggers y DEFINER, comprobar permisos y detener escrituras.
   El DDL no es atomico; reparar/restaurar vista y triggers si falla.
   Aplicar despues Nucleo/util/Migraciones/Reservas/actualizar_estancias_noches.sql para crear el
   detalle por noche, su vista y auditoria. Las reservas existentes sin
   detalle se reconstruyen al cambiar sus fechas solo si su total coincide
   con la tarifa y fechas guardadas; de lo contrario se informa el problema
   y no se modifica la reserva. Revisar la zona horaria del inmueble antes de
   modificar reservas antiguas. Antes de desplegar acompanantes y cargos,
   revisar y aplicar una vez Nucleo/util/Migraciones/Reservas/actualizar_reservas_extras.sql,
   que crea las tablas de cargos, su auditoria y las tres vistas necesarias.
   Respalda y revisa DEFINER, permisos y objetos existentes; detiene las
   escrituras, ya que el DDL no es atomico. No ejecutar dos veces ninguna
   migracion ni repetir sus vistas mediante interfaces.sql.
   Para el soporte de cobros de reservas se preparo
   Nucleo/util/Migraciones/Reservas/actualizar_cobros_reservas.sql. Agrega tablas y vistas de
   liquidacion y el valor `por_noches`, reemplazando el CHECK de cancelacion
   para permitir un cargo por noches superior a `totalReserva` sin cambiar
   ese total; conserva las otras modalidades y sus validaciones. No se ha
   ejecutado ni validado en MySQL. La confirmacion ya guarda versiones
   originales y selecciones; falta integrar y probar modificaciones,
   cancelaciones, anulaciones, reversiones y el registro/resolucion de saldos.
   No habilitar el contrato en produccion hasta completar esas rutas.
   Comparar objetos, respaldar, detener escrituras y verificar el DEFINER;
   esta migracion tiene DDL no atomico y exige CREATE, ALTER, REFERENCES,
   TRIGGER, CREATE VIEW y SELECT sobre las tablas referenciadas. No repetir
   sus vistas mediante `interfaces.sql`.
   Presupone que no existe ningun objeto `estancias_cobro_*`; si hay objetos
   parciales, no ejecutar este archivo y preparar una migracion incremental
   aprobada despues de comparar sus definiciones.
   Revisar contrato, permisos, dependencias, pruebas y recuperacion en
   `NuevasBD/Produccion/cobros_reservas.md`. Toda conexion, prueba, respaldo,
   permiso o migracion requiere autorizacion especifica para accion y entorno.
   En una base existente, comprobar primero las interfaces legadas requeridas.
   Si faltan, instalar solo sus vistas aplicables desde interfaces.sql; no
   ejecutar el archivo completo despues de la migracion de cobros, pues esta
   crea sus trece vistas y duplicarlas falla. La migracion de cobros va despues
   de las migraciones legadas de reservas, noches y extras.
   El script antiguo Nucleo/util/Migraciones/Reservas/actualizar_vw_gestalo_estancias.sql no debe
   ejecutarse despues de Migraciones/Reservas/actualizar_reservas_importes.sql, pues retiraria de
   la vista los campos nuevos. Antes de migrar, comprobar que existen
   reservas.previstoCheckIn y reservas.previstoCheckOut. Si falta
   otra vista indicada por el error de la pagina, instalar solo esa interfaz.
   En una instalacion nueva, el SQL de referencia ya incluye las mismas
   vistas y procedimiento: no instalar las interfaces por segunda vez.
   El instalador necesita CREATE VIEW y CREATE ROUTINE en GESTALO y SELECT
   sobre empresas.modulos, empresas.empresas_modulos, empresas.cuentas y
   empresas.empresas_cuentas. El DEFINER debe seguir
   existiendo y contar con los permisos requeridos sobre las tablas subyacentes,
   incluido el bloqueo de la empresa por el procedimiento.
   Conceder a la cuenta de aplicacion SELECT en vw_gestalo_empresas,
   vw_gestalo_configuracion_empresa, vw_gestalo_modulos, vw_gestalo_plataformas
   y vw_gestalo_cuentas;
   SELECT, INSERT y UPDATE en vw_gestalo_empresas_plataformas,
   vw_gestalo_empresas_plataformas_configuracion y en
   vw_gestalo_inmuebles, vw_gestalo_alojamientos, vw_gestalo_huespedes y
   vw_gestalo_estancias;
   SELECT, INSERT y DELETE en vw_gestalo_estancias_noches;
   SELECT, INSERT y DELETE en vw_gestalo_estancias_acompanantes;
   SELECT, INSERT y DELETE en vw_gestalo_estancias_cargos_extra y
   vw_gestalo_estancias_cargos_extra_noches;
   SELECT, INSERT y UPDATE en vw_gestalo_personal, vw_gestalo_categorias,
   vw_gestalo_articulos, vw_gestalo_almacenes y vw_gestalo_proveedores;
   SELECT en vw_gestalo_categoria_articulos, vw_gestalo_ubicaciones_inventario y
   vw_gestalo_situacion_inventario; SELECT y UPDATE en vw_gestalo_personal_tarea;
   SELECT, INSERT y UPDATE en vw_gestalo_compras;
   SELECT e INSERT en vw_gestalo_compras_eventos; SELECT, INSERT, UPDATE y
   DELETE en vw_gestalo_compras_detalle; SELECT, INSERT y UPDATE en
   vw_gestalo_unidades_inventario; SELECT e INSERT en
   vw_gestalo_movimientos_inventario;
   y EXECUTE en
   sp_gestalo_bloquear_empresa, sp_gestalo_bloquear_plataformas y
   sp_gestalo_guardar_confirmaciones_empresa. En una
   instalacion que ya tenga interfaces anteriores, instalar solo las vistas
   y procedimientos que falten, incluidas vw_gestalo_huespedes,
   vw_gestalo_empresas_plataformas_configuracion, vw_gestalo_personal,
   vw_gestalo_personal_tarea, vw_gestalo_categorias, vw_gestalo_articulos,
   vw_gestalo_categoria_articulos, vw_gestalo_almacenes,
   vw_gestalo_proveedores y vw_gestalo_situacion_inventario, sin repetir
   objetos existentes; agregar tambien vw_gestalo_compras,
   vw_gestalo_compras_detalle, vw_gestalo_unidades_inventario y
   vw_gestalo_movimientos_inventario, ademas de la vista de configuracion de empresa
   y el procedimiento para guardar confirmaciones cuando falten. El DEFINER
   de la vista necesita SELECT sobre configuracion_empresa y el DEFINER del
   procedimiento necesita SELECT, INSERT y UPDATE. No conceder acceso directo
   a tablas GESTALO ni permitirlo por permisos globales o de toda la base.
   Para instalaciones existentes, la asociacion almacen-inmueble requiere la
   migracion puntual Nucleo/util/Migraciones/Inventario/actualizar_almacenes_inmuebles.sql
   y sus permisos, previa
   inspeccion, respaldo, plan de recuperacion y autorizacion especifica. No
   ejecutar el SQL de instalacion completa como migracion. La migracion
   conserva la purga de registros de mas de seis meses.
   Antes de desplegar devoluciones en instalaciones existentes, ejecutar
   Nucleo/util/Migraciones/Inventario/actualizar_devolucion_proveedor.sql. Esta migracion agrega solo
   el valor devolucion_proveedor al ENUM movimientos_inventario.tipoMovimiento.
   Para registrar responsables de compras en instalaciones existentes,
   respaldar y detener escrituras; ejecutar una sola vez
   Nucleo/util/Migraciones/Inventario/actualizar_auditoria_inventario.sql. Crea el registro inmutable
   de eventos de compra y las vistas de cuentas/eventos. No puede atribuir
   retroactivamente acciones anteriores a la migracion. Conceder SELECT sobre
   vw_gestalo_cuentas y SELECT e INSERT sobre vw_gestalo_compras_eventos.
   Para habilitar solicitudes autenticadas del personal en una instalacion
   existente, respaldar la base, detener escrituras y revisar
   Nucleo/util/Migraciones/Personal/actualizar_solicitudes_personal.sql. Su preflight identifica
   correos repetidos por empresa, incluidos valores vacios repetidos;
   resolverlos antes de ejecutar la migracion.
   Esta agrega credenciales hash al personal, permite solicitudes asociadas
   por correo sin perder las solicitudes historicas de cuentas, amplía el estado
   parcial y crea las vistas de acceso. No se ejecuta automaticamente ni en
   una base activa sin autorizacion explicita.
   El portal exige correo unico y valido por empresa, personal habilitado y una
   clave temporal definida por Administrador/Anfitrion. El personal cambia la
   clave al primer acceso. El acceso normal recibe la empresa cifrada en el
   parametro empresa de la URL y la conserva cifrada en el formulario. La
   navegacion del portal y la redireccion al cerrar sesion tambien usan este
   identificador cifrado; si falta o es invalido, solicita un enlace valido.
   Copiar enlace de vista de personal genera un enlace cuyo parametro vista
   cifra conjuntamente empresa y correo con GESTALO_ENC_KEY; el formulario lo
   conserva y precarga el correo; no envia la empresa en claro en el formulario.
   No contiene contrasena ni inicia sesion y debe
   compartirse con su titular. Cambiar la clave invalida el enlace. Los enlaces
   anteriores con empresa numerica siguen funcionando por compatibilidad, pero
   se redirigen a URL cifradas y sus formularios usan identificadores cifrados. El
   identificador cifrado no sustituye la autenticacion; la empresa de las
   operaciones se obtiene de la sesion autenticada.
   Dar SELECT y UPDATE sobre vw_gestalo_personal_acceso;
   SELECT y UPDATE sobre vw_gestalo_personal_tarea; SELECT sobre
   vw_gestalo_inmuebles, vw_gestalo_alojamientos, vw_gestalo_estancias,
   vw_gestalo_huespedes y vw_gestalo_estancias_acompanantes para el portal;
   SELECT, INSERT y UPDATE sobre vw_gestalo_solicitudes_inventario y
   vw_gestalo_solicitudes_inventario_detalle. No conceder acceso directo a
   tablas ni compartir la contraseña temporal en la URL del portal.
   El anfitrion
   conserva sus permisos y controles propios. Las vistas no reemplazan la
   autorizacion ni los filtros de la aplicacion por empresa.
   Si ya existe vw_gestalo_personal sin habilitado, actualizar solamente esa
   vista para exponer el campo, despues de verificar que la tabla lo contiene.
   Conservar su DEFINER, SQL SECURITY y permisos. No reinstalar todas las
   interfaces ni modificar tablas desde el modulo.
   Antes de instalar la vista de tareas, verificar que
   personal_tarea.idPersonal admita NULL y que los triggers de auditoria sean
   compatibles con el esquema; el administrador gestiona esos cambios.
   Para actualizar Configurar en instalaciones existentes, el administrador
   debe verificar primero que la tabla tenga metodoPagoCargo y
   referenciaPagoExterna y actualizar solo la definicion existente de
   vw_gestalo_empresas_plataformas_configuracion para exponer ambos campos,
   como en interfaces.sql. Revisar y conservar el DEFINER, SQL SECURITY y los
   permisos SELECT, INSERT y UPDATE de la vista. No reinstalar el archivo
   completo ni modificar tablas; el SQL oficial actualizado ya incluye la vista.
   Su clave foranea apunta literalmente a empresas.empresas; comprobar que
   ese sea el nombre real de la base general configurada por el anfitrion y
   que este en el mismo servidor. La relacion restringe el borrado de la
   empresa del anfitrion mientras exista su registro local.
   La instalacion requiere permisos CREATE, TRIGGER y EVENT en la base de
   GESTALO y REFERENCES en empresas.empresas. La purga de auditoria requiere
   event_scheduler habilitado y permiso DELETE del DEFINER sobre logs_gestalo;
   se ejecuta una vez al dia y debe supervisarse. Acordar la retencion de
   copias de seguridad y el acceso a los datos personales de auditoria.
6. El registro local empresas debe tener el mismo idEmpresa del anfitrion
   antes de guardar sus datos. El modulo no lo crea automaticamente.
7. El esquema guarda instantes de reservas en UTC. El modulo conecta en
   UTC y convierte las fechas a la zona IANA del inmueble.

Pruebas
-------
Las pruebas se mantienen en tests, en la raiz del proyecto, fuera de la
carpeta Modulos/GESTALO que se copia al sistema anfitrion.
Ejecutar los siguientes comandos desde la raiz del proyecto:

php tests\documentos.php verifica el catalogo de tipos de documento,
validacion de etiquetas, limite de 60 caracteres y conservacion de tipos
antiguos al editar. No requiere una base de datos.

php tests\nacionalidades.php verifica cobertura de los 195 paises, etiquetas
completas, NULL opcional, limite UTF-8 de 50 caracteres, compatibilidad de
codigos antiguos y controles independientes. No requiere una base de datos.

php tests\personal.php verifica validacion, listado y confirmaciones de Crear,
Habilitar/Inhabilitar, Actualizar datos y Eliminar con SQLite; si se configuran las variables
GESTALO_TEST_DB_* tambien verifica las escrituras mediante la vista en una
base MySQL temporal aislada.

php tests\inventario_solicitudes.php verifica la validacion de solicitudes de
articulos, cantidades y movimientos, la prohibicion de unidades repetidas y
el hash/longitud de contrasenas temporales. No requiere una base de datos.

php tests\personal_tareas_vista.php verifica las pestanas del portal y el
aislamiento de tareas por empresa y personal con datos simulados, sin base.

php tests\solicitudes_administracion.php comprueba el menu, listado, detalle,
aislamiento por empresa y navegacion de confirmacion con PDO simulado. Requiere
php-cgi junto al interprete y no usa una base de datos.

php tests\confirmaciones.php verifica los flujos de confirmacion,
cancelacion, integridad, expiracion, revalidacion y ausencia de escrituras
antes de aceptar. Las acciones de base de datos requieren el popup; limpiar
campos no lo requiere. Sus resultados usan una notificacion inferior.
php tests\eliminaciones.php comprueba eliminacion individual, cascada, traslado,
aislamiento por empresa, preservacion de datos, cambios concurrentes y rollback.
php tests\plataformas.php verifica seleccion, cancelacion, aislamiento y
rechazo de selecciones invalidas o confirmaciones obsoletas.
php tests\configuracion_plataformas.php verifica modalidades, frecuencias,
validacion, confirmacion, aislamiento y cambios concurrentes.

php tests\reservas.php verifica registro transaccional, horarios, solapamientos,
huespedes, confirmacion, totales y cancelaciones usando SQLite.
php tests\migraciones_mysql.php prueba las migraciones, restricciones y
permisos de la vista de noches en una base temporal MySQL aislada.
php tests\reservas_mysql.php prueba tarifas de noches en MySQL aislado. Ambas
usan las variables GESTALO_TEST_DB_PORT, GESTALO_TEST_DB_USER y
GESTALO_TEST_DB_PASS indicadas para las pruebas MySQL.

Estas pruebas y php tests\consultas.php requieren PDO MySQL y un servidor
MySQL 8.4 exclusivo de prueba en 127.0.0.1. Configurar en el entorno
GESTALO_TEST_DB_PORT, GESTALO_TEST_DB_USER y GESTALO_TEST_DB_PASS.
La cuenta debe poder crear, usar y eliminar bases temporales, vistas,
procedimientos y triggers. Nunca usar credenciales ni un servidor de
produccion: cada proceso crea una base aleatoria gestalo_test_fixture_ y la
elimina al terminar. Si el proceso termina abruptamente, un administrador
debe revisar y retirar solo la base temporal que haya quedado.
tests\crud_mysql.php requiere ademas una base aislada gestalo_test_ con el
esquema oficial, las interfaces y una cuenta limitada a las vistas y al
procedimiento; recibe GESTALO_TEST_MYSQL_PORT, GESTALO_TEST_MYSQL_DB,
GESTALO_TEST_MYSQL_USER y GESTALO_TEST_MYSQL_PASS.
php tests\plataformas_pendientes.php usa PDO SQLite en memoria para verificar
la deteccion de plataformas pendientes sin conectarse a MySQL.
php tests\plataformas_recargar.php verifica la confirmacion y cancelacion de
la recarga de la seleccion con PDO SQLite en memoria.
La vista previa y sus pruebas de interfaz se retiraron. Utilizar el
anfitrion real para probar el modulo con una base autorizada.
Falta validar la integracion instalada con cuentas de prueba del anfitrion.
No se ha autorizado ni ejecutado la instalacion en la base real.
