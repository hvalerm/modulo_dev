# Instrucciones para agentes

## Al iniciar la sesion

- Leer los README del area que se va a tocar antes de modificar codigo:
  son el contrato de comportamiento del sistema y deben mantenerse
  actualizados junto con el codigo.
  - Modulos/GESTALO/README.txt: contrato del modulo desplegable.
  - Modulos/GESTALO/Configuracion/README.txt: comportamiento de las paginas
    (popup, avisos, confirmaciones, filtros, eliminacion logica).
  - Complementos/ElementosVistaBasica/Modulos/GESTALO/Configuracion/README.txt:
    comportamiento de la copia de vista previa.
  - Complementos/README.txt y Complementos/ElementosVistaBasica/README.txt:
    plataforma anfitriona y entorno de vista previa.

## Experiencia y comunicacion

- Cuando se hayan completado todas las ordenes de la sesion y no quede
  ninguna pendiente en cola, reproducir una vez el audio
  `C:\Users\hecto\OneDrive\Documentos\orden_completada.wav` antes de la
  respuesta final.
- Disenar GESTALO para que sea didactico y facilite que las personas
  comprendan sus opciones y tareas, con nombres claros y ayuda contextual.
- Aplicar principios de marketing social para atraer y mantener clientes:
  comunicar beneficios relevantes con claridad, fomentar la confianza y
  facilitar decisiones informadas, sin mensajes enganosos ni presion indebida.

## Organizacion de archivosE

- Configuracion/ sigue la jerarquia de submenus. Cada acceso del menu es una
  carpeta PascalCase (Crear, Habilitar, Actualizar, Eliminar) con su pagina
  principal del mismo nombre en minusculas y los archivos que solo usa ese
  acceso (por ejemplo detalle.php). No crear paginas sueltas ni carpetas
  vacias para submenus sin implementar.
- Las paginas existen en dos copias que deben mantenerse identicas:
  Modulos/GESTALO (modulo desplegable real) y
  Complementos/ElementosVistaBasica/Modulos/GESTALO (vista previa con datos
  ficticios). Al crear o mover paginas, actualizar ambos menuLateral.php,
  la lista exacta de rutas de Complementos/ElementosVistaBasica/router.php,
  las pruebas y los README correspondientes.

### Nuevas funcionalidades

- Organizar el codigo por area y responsabilidad, siguiendo la estructura
  existente. Mantener cada archivo centrado en una funcion clara y separar
  logica, presentacion y recursos cuando facilite su comprension.
- Evitar archivos excesivamente extensos, sin dividirlos ni crear carpetas
  innecesarias solo para reducir lineas.
- Usar nombres descriptivos y reutilizar los componentes existentes.
- Mantener correctas las rutas, la seguridad, la documentacion y las pruebas
  relacionadas. Verificar la funcionalidad nueva y sus integraciones sin
  alterar el comportamiento existente.
- Antes de cualquier accion sobre una base de datos, solicitar autorizacion
  explicita conforme a la seccion Acceso a datos de GESTALO.
- Priorizar el mantenimiento y la comprension: dividir archivos no garantiza
  mayor velocidad.

## Acceso a datos de GESTALO

- Las reglas que debe cumplir la base de datos de Aiven estan en
  `C:\Users\hecto\OneDrive\Desktop\Proyecto Completo OpenDoors_V2\Estructura de base de datos\DB - OpenDoors_V2\DB - OpenDoors_V2\NuevasBD\Produccion\reglasAIVEN.txt`;
  consultarlas y cumplirlas en las tareas relacionadas con esa base, junto
  con las instrucciones de este archivo.
- Antes de cualquier accion sobre una base de datos, incluso consultas,
  pruebas en otra base, respaldos, migraciones o escrituras, consultar al
  usuario y esperar su autorizacion explicita para esa accion y entorno.
  Una autorizacion anterior no autoriza acciones nuevas.
- Todo CRUD implementado de GESTALO, incluidos inmuebles y alojamientos,
  debe usar vistas o procedimientos almacenados, sin acceso directo a
  tablas. La autenticacion y las tablas propias del anfitrion quedan fuera
  de este alcance.
- En el SQL de referencia de GESTALO, no modificar la estructura de tablas:
  otro agente la gestiona. Solo se permite agregar, modificar o quitar. Todo se cumple a menos que se indique lo contrario para cada orden en una sesion
  vistas y procedimientos almacenados. Cada vista o procedimiento nuevo o
  modificado que se desarrolle para GESTALO debe reflejarse en el mismo cambio
  en el SQL de referencia oficial
  (Estructura de base de datos/.../NuevasBD/Produccion/gestalo_prod.sql) y,
  cuando corresponda para instalaciones existentes, en
  Modulos/GESTALO/Nucleo/util/interfaces.sql. No cambiar tablas, columnas,
  indices, claves ni otros objetos del esquema de referencia. Volver a leer la
  estructura cuando el usuario lo indique.
- Mantener el evento existente de purga. Puede acceder directamente a
  tablas porque no es una accion CRUD del modulo y el usuario lo acepto.

## Conexion y operaciones en produccion

- La base utilizada por el servicio de Render esta alojada en Aiven. Antes
  de conectarse, confirmar con el usuario el entorno y la finalidad; verificar
  que servidor, puerto, base y cuenta correspondan al servicio previsto.
- En este equipo existe un archivo privado de configuracion en
  `..\..\..\..\DatosConexion.txt`, relativo a la raiz del repositorio. Contiene
  datos sensibles: cargar solo las variables necesarias en el proceso y no
  mostrar, registrar, copiar al repositorio ni enviar a terceros sus valores.
  Para GESTALO se usan `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASS` y
  `DB_NAME_GESTALO`. La configuracion de Render puede ser distinta: comprobarla
  sin revelar valores y nunca asumir que ambas conexiones son equivalentes.
- El certificado CA local proporcionado por el usuario esta en
  `Complementos\Certificados\ca_2.pem`; este archivo esta ignorado por Git y
  podria no existir en otro equipo. Usar la CA oficial del proveedor y exigir
  verificacion del certificado y del nombre del servidor. Si falla, detenerse
  y resolverlo con el usuario; no desactivar la verificacion. La conexion PHP
  existente del anfitrion no verifica el certificado: no copiar esa opcion para
  operaciones administrativas.
- En este equipo se encontro MySQL Shell en
  `C:\Program Files\MySQL\MySQL Shell 26.7\bin\mysqlsh.exe`; su ubicacion y
  version pueden cambiar. Con las variables ya cargadas de forma privada y
  `GESTALO_DB_CA` apuntando a la ruta absoluta de la CA, una conexion
  administrativa en modo JavaScript puede abrirse asi:

  ```javascript
  const conn = mysql.getSession({
    host: os.getenv('DB_HOST'),
    port: Number(os.getenv('DB_PORT')),
    user: os.getenv('DB_USER'),
    password: os.getenv('DB_PASS'),
    schema: os.getenv('DB_NAME_GESTALO'),
    'ssl-mode': 'VERIFY_IDENTITY',
    'ssl-ca': os.getenv('GESTALO_DB_CA')
  });
  shell.setSession(conn);
  ```

  No poner credenciales en argumentos de linea de comandos, archivos de
  codigo, salidas ni capturas. Cerrar la conexion al terminar.
- Para cambios autorizados, revisar previamente objetos existentes, versiones,
  dependencias, permisos, DEFINER y colisiones. Preparar y verificar un
  respaldo privado con acceso restringido y un plan de recuperacion; validar
  tambien sus dependencias externas. Comprobar la restauracion cuando este
  autorizada y sea posible; las sumas de comprobacion por si solas no prueban
  que una restauracion funcione. MySQL Shell dispone de `util.dumpSchemas`
  con opciones `consistent` y `checksum`; no asumir que el proveedor permite
  todos los bloqueos o que un respaldo de un esquema incluye otros esquemas.
- El DDL de MySQL no es atomico. Antes de migrar, acordar con el usuario la
  suspension temporal de todas las fuentes de escritura, los efectos en el
  servicio y la recuperacion ante fallos parciales. No volver a ejecutar
  migraciones a ciegas; comprobar su estado y detenerse ante cualquier error.
  Despues, verificar los objetos y permisos, reactivar el servicio y comprobar
  que responde. No crear datos reales de prueba sin autorizacion.

## Operacion en Render

- Usar el panel de Render con una sesion abierta por el usuario; solicitar
  acceso cuando corresponda. En el servicio se pueden consultar registros y
  configuracion, sin revelar variables sensibles. El Shell puede no estar
  disponible segun el plan.
- La suspension y reactivacion del servicio estan en Settings. La suspension
  interrumpe la aplicacion y no garantiza por si sola detener otros clientes
  de la base; confirmar las otras fuentes de escritura antes de usarla.
  Solicitar autorizacion antes de suspender o cambiar configuracion, y
  verificar que el servicio vuelva a responder tras reactivarlo.
