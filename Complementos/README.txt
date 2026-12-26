ANFITRION INDEPENDIENTE CON DATOS REALES

El panel y el inicio de sesion estan fuera de Modulos/GESTALO. El panel
consulta los modulos habilitados para la empresa y carga sus menus desde
Modulos. Si se elimina un modulo, el panel sigue disponible y muestra
"Modulo no disponible" para cualquier asignacion que quede en la base.
Cada modulo debe comprobar por servidor su sesion, empresa y autorizacion.
El login acepta cuentas con varias empresas habilitadas sin solicitar una
seleccion. No se requiere licenciaExpira en la tabla empresas; el acceso a
cada modulo depende de su licencia, vigente hasta el final de su fecha.
El panel agrupa por empresa para cuentas multiempresa y conserva las empresas
con modulo vencido mostrando un mensaje sin cargar sus funciones.
En GESTALO, si solo una empresa tiene el modulo asignado y vigente, se
muestran directamente sus opciones aunque la cuenta tenga otras empresas;
un titulo discreto en el menu identifica esa empresa. Si hay varias
asignaciones se mantienen los grupos para elegir empresa.
Cada pagina valida el parametro empresa con empresaModulo, sin cambiar la
empresa de otras pestanas. Se siguen rechazando cuentas y empresas
deshabilitadas o no vinculadas.
El panel obtiene el usuario y la condicion multiempresa en la validacion
de sesion de la propia solicitud. Cuenta todas las vinculaciones, incluso las
deshabilitadas, pero solo concede acceso a empresas habilitadas. empresaModulo
reutiliza esa lista validada durante la misma solicitud para elegir y validar
la empresa y comprueba la licencia por separado. El contexto es temporal y
aislado por cuenta; no se guarda en la sesion ni se reutiliza entre solicitudes.

Con varias empresas, la estructura visible es Modulo > Empresa >
Configuracion > opciones.
Configuracion pertenece a cada modulo y no existe un submenu general que
agrupa las configuraciones de todos los modulos.
Los menus y submenus desplegados y el acceso seleccionado aparecen en
negrita y subrayados, sin cambiar sus colores ni la navegacion.

Esta instalacion consulta las bases empresas y gestalo en el servidor
configurado mediante variables de entorno. La conexion MySQL solicita TLS,
pero no verifica el certificado del servidor. No requiere un archivo CA.
Esta configuracion no protege contra la suplantacion del servidor MySQL
y no se recomienda para datos reales en produccion.
El usuario de base de datos debe tener los permisos necesarios, incluidos
los de escritura sobre empresas.intentos_login para el control de acceso.
El login y la consulta de datos usan la base real; el calendario aun no
guarda reservas. Las secciones sin pagina estan en construccion.
La aclaracion sobre reservas se muestra dentro del calendario, no como aviso
general en todos los accesos del panel.

SEGURIDAD

Se retiraron las credenciales que estaban en util/db.php. Rota la contrasena
anterior y no publiques secretos en GitHub. No uses
el servidor integrado de PHP ni otro servidor sin configurar: pueden
exponer archivos privados. El script HTTPS solo publica las rutas previstas;
al integrar otro modulo revisa sus rutas y sus controles de autorizacion.
No publiques ni compartas la clave de la autoridad local o del servidor.
Al instalar una autoridad local en otro dispositivo, ese dispositivo
confia en los certificados que dicha autoridad pueda firmar.

VARIABLES DE ENTORNO

Configurar en el proceso PHP (en Render: Environment):
  DB_HOST           Host del servidor MySQL.
  DB_PORT           Puerto MySQL (entero de 1 a 65535).
  DB_USER           Usuario MySQL.
  DB_PASS           Contrasena MySQL; no guardarla en el repositorio.
  DB_NAME_EMPRESAS  empresas (o el nombre real de la base general).
  DB_NAME_GESTALO   gestalo (o el nombre real de la base del modulo).
  GESTALO_ENC_KEY   Clave secreta literal de exactamente 32 bytes para cifrar
                   enlaces de acceso del personal (AES-256-GCM, OpenSSL).
                   Obligatoria, sin valor de respaldo; estable entre despliegues.

No se leen archivos .env automaticamente. DB_SSL_CA ya no se utiliza.
En PowerShell se asignan con $env:NOMBRE_VARIABLE = 'valor' antes de iniciar
el servidor. El proceso Apache hereda esas variables. No guardes comandos
con contrasenas en scripts compartidos ni en archivos versionados.

HTTPS LOCAL CON XAMPP

El allowlist HTTPS de iniciar-https.ps1 publica solamente las rutas previstas
del anfitrion y las paginas autorizadas bajo Nucleo, Configuracion, Inventario
y Personal de los modulos. Personal incluye el Portal de solicitudes de GESTALO,
que mantiene su propia sesion de acceso y requiere HTTPS. Al agregar un acceso
nuevo, conservar restringidas las utilidades internas y volver a iniciar el
servidor local.
El script complementario Modulos/GESTALO/menuLateral.js tiene una ruta
explícita en el allowlist HTTPS porque se carga desde la raíz del módulo.

El Dockerfile no usa Composer porque este proyecto no tiene dependencias
de Composer. Instala PDO MySQL y mbstring y bloquea el acceso HTTP a util,
tests, menus internos y archivos de configuracion o certificados.
En Render se reconoce HTTPS mediante X-Forwarded-Proto solo cuando la
variable automatica RENDER es true. Fuera de Render se requiere HTTPS
directo; no configures RENDER=true en servidores expuestos sin ese proxy.
La imagen raiz usa RedirectRelative On (Apache 2.4.58 o posterior) para que
la redireccion de / al login conserve el dominio y HTTPS del cliente sin
exponer el puerto interno. En Render configura ademas el origen HTTPS para
redirecciones automaticas de carpetas, conservando el dominio recibido; fuera
de Render mantiene la configuracion local. Tras modificar el Dockerfile hay
que reconstruir y desplegar la imagen. Para probar una instancia Apache
aislada en modo Render, ejecutar php tests\render_redirect.php PUERTO.
El script iniciar-https.ps1 es exclusivo de las pruebas locales con XAMPP.
El favicon SIM.png se permite expresamente en la carpeta de imagenes del
anfitrion y dentro de GESTALO. No se habilita el resto de la vista previa
ni las carpetas internas. Al cambiar estas reglas, reiniciar HTTPS local
para regenerar su configuracion; en Docker, reconstruir la imagen.

Para iniciar desde la raiz ejecuta .\iniciarPrueba.ps1. El script lee el
archivo de conexion indicado en su primera linea y detecta las IPv4 activas;
si hay varias, solicita elegir la interfaz de la red que se utilizara.
El archivo contiene DB_HOST, DB_PORT, DB_USER, DB_PASS, DB_NAME_EMPRESAS y
DB_NAME_GESTALO como lineas clave=valor. La contrasena esta en texto plano:
restringe el acceso al archivo, no lo compartas ni lo sincronices y actualiza
sus valores si cambian las credenciales o los nombres de las bases.
Al iniciar, se detiene el servidor anterior de este proyecto del mismo usuario.
Si el puerto 8443 pertenece a otro proceso o usuario, se informa el conflicto
y no se detiene ese proceso.

Requiere Apache y PHP de XAMPP en C:\xampp, PowerShell, PDO MySQL y mbstring.
Conecta el celular a la misma red Wi-Fi. En PowerShell ejecuta ipconfig y
busca la direccion IPv4 de Wi-Fi. Desde la raiz del proyecto ejecuta:

  .\Complementos\iniciar-https.ps1 -Direccion 192.168.3.4

Sustituye la direccion por la IPv4 actual. El servidor escucha unicamente
en esa direccion y en 127.0.0.1, puerto 8443, hasta pulsar Ctrl+C. Si la IP
cambia, vuelve a ejecutar el comando con la nueva IP. El script genera una
autoridad y un certificado en Complementos\Certificados.
Git y Docker la excluyen, y las configuraciones de servidor incluidas
bloquean su acceso HTTP. Con otro servidor, bloquea el acceso a toda esa
carpeta antes de iniciar. Protege la carpeta y especialmente autoridad.key;
no la sincronices ni la compartas. La autoridad anterior en AppData no se
copia automaticamente, por lo que hay que confiar en la nueva.

Instala el archivo publico autoridad.crt como autoridad de confianza en la
computadora y en el celular, siguiendo las instrucciones del sistema de
cada dispositivo. En iOS hay que habilitar tambien la confianza completa
del certificado. Asegurate de transferirlo por un medio confiable. No
instales ni compartas autoridad.key. Luego abre https://IP-DE-WIFI:8443/.
Si no conecta, permite Apache en el Firewall de Windows para redes privadas.
No uses redireccion de puertos ni publiques este servidor en Internet.

Para construir la imagen Docker para Render desde la raiz del proyecto:
docker build -t gestalo .
La imagen usa el anfitrion independiente de Complementos, no el anfitrion
OpenDoors instalado fuera del repositorio. La raiz redirige al inicio de
sesion y Apache escucha en PORT (80 por defecto; Render asigna PORT).
En Render se debe elegir Docker y usar la raiz del repositorio como contexto.
Ademas deben configurarse las variables de entorno indicadas anteriormente.
El Dockerfile alternativo de Complementos sigue disponible mediante:
docker build -f Complementos\Dockerfile .

Para validar sin datos reales: php Complementos\tests\anfitrion.php y
php tests\consultas.php, desde la raiz del proyecto. Esta ultima requiere
un MySQL 8.4 aislado; consulta sus variables en Modulos/GESTALO/README.txt.
Las pruebas de GESTALO
se mantienen fuera de la carpeta del modulo que se copia al anfitrion.
El inicio de sesion autentica
cuentas existentes de la base empresas; no crea usuarios. Las pruebas
automaticas no verifican un inicio de sesion real ni la confianza del
certificado en el celular.
