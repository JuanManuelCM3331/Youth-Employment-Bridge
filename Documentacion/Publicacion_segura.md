# Publicación de YEB

## Antes de actualizar

1. Guarda una copia privada del código, la configuración y los datos. Verifica que puedes restaurarla en un entorno aislado.
2. Confirma que hay al menos una cuenta de administración real, activa y con acceso comprobado. Si solo se usa una cuenta de muestra, crea primero una cuenta de administración propia desde la gestión de usuarios. La nueva versión impide iniciar sesión con los cuatro perfiles de demostración fuera de localhost y revoca sus sesiones. Comprueba también el resto de cuentas de ensayo. No elimines datos sin revisar las relaciones y el periodo de conservación.
3. Configura en el servidor `YEB_DEMO_LOGIN=0` y una cuenta MySQL dedicada con contraseña no vacía. Fuera de XAMPP local, las peticiones web rechazan `root` y claves vacías. Limita la cuenta al esquema de YEB, con permisos de lectura y escritura para el portal. Separa los permisos de migración, respaldo y consulta analítica.
4. El esquema `database/infinityfree_full.sql` es para instalaciones nuevas y no crea cuentas. En una base vacía, el administrador de base de datos debe provisionar la primera cuenta administrativa con correo propio y un hash generado localmente mediante `password_hash` de PHP. No importes la semilla de desarrollo en el servidor público. Para actualizar una instalación existente no hace falta importar SQL ni modificar filas.
5. Ejecuta las [pruebas](PruebasUnitTest.md) y valida la entrega en un entorno de ensayo. Publica juntos el núcleo, la configuración, las vistas y los módulos. No mezcles el ZIP visual antiguo con esta revisión. No subas herramientas de desarrollo, semillas, copias de respaldo, pruebas ni datos de analítica al directorio público. Si instalas dependencias en el servidor, utiliza `composer install --no-dev --no-interaction`.

## Verificación de la entrega

- Comprueba las respuestas HTTPS, la cookie de sesión y la política de acceso de los directorios privados en el servidor real. El código PHP y los archivos de Apache solo describen la configuración prevista.
- Comprueba con perfiles sintéticos la navegación por rol, el cierre de sesión, el acceso del titular a sus soportes, la revisión de menores por administración y el CV de una postulación propia. Verifica la revocación de permisos al cambiar de empresa o suspender la cuenta.
- El registro de accesos fallidos conserva una huella estable del correo para el contador temporal. La huella es un seudónimo y sigue requiriendo acceso restringido. Se mantienen las lecturas de registros anteriores durante la transición. Esta entrega no modifica registros históricos.
- Define un responsable y plazos de conservación para CV, soportes de menores, imágenes de identidad, auditorías y copias. Documenta la eliminación autorizada y los ensayos de restauración. La revisión de empresas y vacantes sigue correspondiendo al personal de moderación.
- Anota la versión, la fecha y el resultado de cada verificación. Si un control no funciona, vuelve al conjunto anterior completo y conserva la evidencia sin incluir datos personales.
