# Pruebas de regresión de YEB

## Portal

Se necesita PHP 8.2 o posterior con PDO, PDO MySQL, Fileinfo y las extensiones de desarrollo de PHPUnit, entre ellas DOM y mbstring. Las pruebas usan PDO SQLite en memoria. Desde la raíz del repositorio, en PowerShell con PHP y Composer en el PATH, ejecuta los siguientes comandos.

```powershell
composer validate --strict
composer install --no-interaction
composer check-platform-reqs
composer test
```

Para obtener un informe por ejecución, utiliza el siguiente comando. Guarda el XML fuera del directorio público y evita publicar trazas con información personal.

```powershell
php vendor/bin/phpunit --log-junit "$env:TEMP\yeb-phpunit.xml"
```

| Suite | Alcance |
| --- | --- |
| DemoLoginTest | Cuatro perfiles de desarrollo en XAMPP local, opción de desactivación, formulario público y política sobre cuentas de prueba. |
| PortalInteractionTest | Escáner y campos de registro por rol, exclusión de la imagen del reclutador y respuestas en la vista actual para acciones del portal. |
| PortalSecurityTest | Configuración HTTPS de la cookie, campos y validación CSRF, metadatos de auditoría, cuenta propia y esquema de producción. Cubre partes de CP-037, CP-006 y CP-023. |
| DocumentAccessTest | CV del titular, reclutador relacionado y administrador, revocación al retirar la postulación, tres tipos de soporte de menores y auditoría. CP-009 y CP-009B en la capa de servicio. |
| ChatTest | Participantes y roles, conversación activa, historial de procesos cerrados y estados previos a entrevista. CP-032, CP-032B y CP-032C en la capa de servicio. |
| RecruitmentTest | Publicación, edición y cierre de vacantes, postulaciones duplicadas, empresas, favoritos y confirmaciones que conservan las alertas sin leer. Cubre partes de CP-011, CP-012, CP-016 a CP-018, CP-020 y CP-021. |

SQLite sustituye al servidor solo durante las pruebas. La suite no importa las semillas ni utiliza datos del hosting. Para comprobar el despliegue se requiere una instancia de ensayo independiente con el mismo motor SQL, una sesión HTTPS y cuentas sintéticas. Verificar las consultas propias de MySQL, la ventana de intentos de acceso, las cargas y descargas por HTTP, la navegación y los permisos de cada rol antes de cerrar los casos del plan.

## Analítica sin servicios externos

En Windows, desde la raíz y con el entorno de analítica preparado según la guía de ese módulo, se pueden ejecutar las comprobaciones locales sin iniciar MongoDB.

```powershell
analytics\.venv\Scripts\python.exe -m pytest -q analytics/tests -k "recovery_offline or analytics_safeguards or mongo_settings or typed_request_validation or payload_hash_is_deterministic"
```

El conjunto verifica los artefactos sintéticos, tipos BSON/EJSON y controles de agregación. Las pruebas de integración y el ensayo completo de restauración corresponden al laboratorio aislado.
