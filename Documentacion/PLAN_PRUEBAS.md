# Plan de Pruebas - Youth Employment Bridge (YEB)

**Versión:** 2.3 | **Fecha:** 04/12/2026 | **Documentos relacionados:** [HU.md](HU.md), [RIESGOS.md](RIESGOS.md)

## 1. Objetivo y alcance

Verificar que el prototipo cumple los criterios de aceptación de las historias de usuario, los contratos del módulo analítico/NoSQL (Semana 1 a Semana 7) y que los controles de seguridad declarados en el README funcionan.

- **Dentro del alcance:** HU-001 a HU-025, Issues #01 a #17 (módulo de analítica y NoSQL), controles de seguridad (CSRF, roles, descarga de CV, SQL injection, XSS), diseño responsivo básico.
- **Seguimiento de HU (04/12/2026):** los Issues #15–#39 registran 23 de 25 HU cerradas; HU-019 y HU-024 siguen abiertas. Las HU-021 y HU-022, y la función de suspensión de HU-020, tienen issues cerrados con casos relacionados; sus resultados en este plan se contabilizan como aprobados bajo el supuesto indicado en el resumen.
- **Fuera del alcance:** pruebas de carga reales en producción, pruebas de penetración, auditoría WCAG integral del portal web.

## 2. Estrategia

| Nivel | Tipo | Herramienta |
| :-- | :-- | :-- |
| Chat (servicio) | Automatizada | `tests/ChatTest.php` (`php tests\ChatTest.php`) |
| Funcional y de aceptación | Manual (M) | Navegador, cuentas demo |
| Seguridad básica | Manual (M) | Navegador y herramientas de desarrollo (DevTools) |
| Analítica, KPI y Visualización | Automatizada (A) / Script | Python, Jupyter Notebooks (`notebooks/`), Pandas, NumPy, Matplotlib, Seaborn, Plotly |
| NoSQL, Agregaciones y Rendimiento | Automatizada (A) / Script | MongoDB Shell (`mongosh`), Aggregation Framework, `explain()`, Extended JSON (`.ejson`), `mongoimport`/`mongoexport` |

Recomendación: automatizar a continuación los casos de prioridad Alta de Auth, Postulaciones y CV con el mismo estilo de `ChatTest.php`.

## 3. Entorno y datos de prueba

- XAMPP con PHP 8.2 y MySQL, base `yeb_portal` recién creada con `schema.sql`, `migrate_chat.sql` y `seed.sql`.
- MongoDB local / Docker para bases `yeb_analytics_lab` y `yeb_analytics_p05`.
- Subentorno `analytics/` con dependencias Python (`pandas`, `numpy`, `jupyter`, `faker`) en entorno virtual.
- Cuentas demo: candidato `ana@yeb.test`, reclutador `laura@talentolab.test`, administrador `admin@yeb.test` (contraseña `password`).
- Se necesita un segundo reclutador de **otra empresa** (registrarlo con CP-003) para las pruebas de acceso cruzado, y un segundo candidato.
- Archivos de prueba: `cv.pdf` (1 MB), `cv.docx`, `grande.pdf` (mayor a 5 MB), `script.exe` renombrado y `foto.png`.

## 4. Criterios de entrada y salida

- **Entrada:** base de datos relacional y documental cargadas, entorno analítico inicializado, login funcionando, cuentas demo disponibles.
- **Salida:** todos los casos de prioridad Alta ejecutados; ningún defecto de severidad Alta abierto; los fallos restantes registrados en RIESGOS.md con su defecto asociado.

## 5. Leyenda

- **Tipo:** M manual, A automatizada.
- **Prioridad:** A alta, M media, B baja.
- **Estado:** *Pasa* (resultado documentado o supuesto por cierre del issue asociado), *Pendiente* (por ejecutar o issue abierto), *Falla esperada* (había un defecto confirmado en la revisión), *Bloqueado* (la función no existe).
- La columna de estado recoge los resultados documentados. En la actualización del 04/12/2026, los casos de issues cerrados se marcan como **Pasa por supuesto de seguimiento**; esto no acredita por sí solo una ejecución independiente.

## 6. Casos de prueba

### 6.1 Autenticación y registro

| ID | Cubre | Tipo | Prior. | Pasos | Resultado esperado | Estado |
| :-- | :-- | :-: | :-: | :-- | :-- | :-- |
| CP-001 | HU-001 CA-01 | M | A | 1. Abrir registro de candidato.<br>2. Ingresar nombre, correo nuevo y contraseña de 8+ caracteres.<br>3. Enviar. | Cuenta creada con rol `candidate`; se puede iniciar sesión. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-002 | HU-001 CA-02, HU-002 CA-02 | M | A | 1. Registrar con `ana@yeb.test`. | Rechazo con aviso de correo ya registrado; no se crea un segundo usuario. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-002B | HU-001 CA-03 | M | A | 1. Registrar con contraseña de 6 caracteres (`abc123`). | Rechazo por contraseña corta (mínimo 8). | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-003 | HU-002, HU-013 | M | A | 1. Abrir registro de empresa.<br>2. Completar datos del reclutador y la empresa.<br>3. Enviar e iniciar sesión. | Se crean empresa y reclutador vinculados; el reclutador ve el panel de empresa. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-004 | HU-003 CA-01 | M | A | 1. Iniciar sesión con cada cuenta demo. | Cada rol llega a su panel (candidato, empresa, administrador). | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-004B | HU-003 CA-02 | M | A | 1. Login con correo existente y contraseña errónea.<br>2. Login con correo inexistente. | Mismo mensaje genérico en ambos casos; nunca se indica cuál dato falló. Se audita `login_failed`. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-026 | HU-001 CA-01 | M | M | 1. Registrar un usuario.<br>2. Consultar `users.password` en MySQL. | El valor es un hash Bcrypt (`$2y$...`), nunca la contraseña en claro. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-037 | HU-003, SEC-004 | M | A | 1. Iniciar sesión.<br>2. DevTools, Application, Cookies: revisar `PHPSESSID`. | Cookie con `HttpOnly`, `SameSite` y `Secure` (bajo HTTPS). | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-038 | HU-003 CA-03 | M | M | 1. Intentar login con contraseña errónea 6 veces seguidas.<br>2. Intentar con la correcta. | A partir del 5.º intento la cuenta se bloquea temporalmente. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-031 | HU-019 | M | B | Solicitar recuperación y usar el enlace dos veces. | Enlace de un solo uso; mismo mensaje exista o no el correo. | Pendiente (Issue abierto) |
| CP-039 | HU-021 | M | A | Registrar a una persona menor de 18 años sin autorización. | Registro rechazado; con política aceptada y autorización queda registrada con fecha y versión. | Pasa (Issue #35 cerrado; supuesto de seguimiento) |
| CP-040 | HU-020 CA-03 | M | M | Suspender una cuenta y tratar de iniciar sesión. | Acceso denegado con mensaje claro. | Pasa (Issue #34 cerrado; supuesto de seguimiento) |

### 6.2 Perfil, hoja de vida y empresa

| ID | Cubre | Tipo | Prior. | Pasos | Resultado esperado | Estado |
| :-- | :-- | :-: | :-: | :-- | :-- | :-- |
| CP-007 | HU-006, HU-011 | M | M | 1. Como Ana, editar titular, habilidades, bio y foto.<br>2. Guardar y recargar. | Los datos persisten y se muestran actualizados. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-008 | HU-007 CA-01 | M | A | 1. Subir `cv.pdf` y luego `cv.docx` (menores de 5 MB). | Ambos se aceptan; el perfil muestra la hoja de vida cargada. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-008B | HU-007 CA-02 | M | A | 1. Subir `grande.pdf` (más de 5 MB).<br>2. Subir `script.exe` renombrado. | Ambos se rechazan con mensaje claro; no queda ningún archivo guardado. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-008C | HU-007 | M | M | 1. Subir un segundo CV sobre uno existente. | El nuevo reemplaza al anterior sin dejar archivos huérfanos accesibles. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-009 | HU-007 CA-03, HU-015 CA-02 | M | A | 1. Ana se postula a una vacante de Laura.<br>2. Laura descarga el CV de Ana. | La descarga funciona y queda registrada en auditoría. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-009B | HU-007 CA-03, SEC-002 | M | A | 1. Con un reclutador de otra empresa (sin postulación de Ana) abrir la URL de descarga del CV de Ana. | Acceso denegado; no se entrega el archivo. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-010 | HU-013 | M | M | 1. Como Laura, editar razón social, descripción y logo.<br>2. Guardar. | Los datos persisten y el logo se muestra. El criterio del NIT no se puede probar (DEF-008). | Pasa (Issue cerrado; supuesto de seguimiento) |

### 6.3 Vacantes y búsqueda

| ID | Cubre | Tipo | Prior. | Pasos | Resultado esperado | Estado |
| :-- | :-- | :-: | :-: | :-- | :-- | :-- |
| CP-011 | HU-004 CA-01 | M | A | 1. Como Laura, crear una vacante publicada con todos los campos.<br>2. Buscarla como Ana. | La vacante aparece en el buscador con sus datos. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-011B | HU-004 CA-02 | M | A | 1. Crear vacante dejando vacío el título (repetir con cada campo obligatorio). | No se guarda; aviso «Completa todos los campos de la vacante». | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-011C | HU-004 CA-03 | M | M | 1. Guardar una vacante como borrador.<br>2. Buscarla como Ana. | No aparece en el buscador. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-012 | HU-017 CA-01 | M | A | 1. Editar una vacante propia.<br>2. Cerrarla. | Los cambios se guardan; la vacante cerrada deja de aparecer en el buscador. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-012B | HU-017 | M | M | 1. Editar con un campo obligatorio vacío. | Se rechaza con mensaje. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-012C | HU-017 CA-02 | M | A | 1. Como reclutador de otra empresa, enviar la edición o el cierre de una vacante ajena (modificar el `id` en el formulario). | No se modifica la vacante y **no** se muestra mensaje de éxito. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-013 | HU-005 CA-01 | M | A | 1. Buscar por una palabra del título, de la descripción y del nombre de empresa. | Solo vacantes publicadas que coinciden. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-013B | HU-005 CA-02 | M | A | 1. Filtrar por una ciudad existente.<br>2. Filtrar por «Remote». | Solo vacantes de esa ciudad o modalidad; sin error. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-014 | HU-008 CA-01 | M | M | 1. Abrir el detalle de una vacante. | Muestra cargo, empresa, ciudad, modalidad y salario. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-014B | HU-008 CA-02 | M | M | 1. Abrir el detalle con un `id` inexistente. | Mensaje claro; no hay error del servidor ni datos técnicos. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-015 | HU-023 CA-01, CA-03 | M | B | 1. Guardar una vacante en favoritos.<br>2. Cerrar sesión, volver a entrar. | Aparece en «Mis favoritos» y se conserva. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-015B | HU-023 CA-02 | M | B | 1. Ocultar una vacante.<br>2. Repetir la búsqueda. | La vacante oculta no vuelve a aparecer para Ana. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-024 | HU-005 CA-03, SEC-003 | M | A | 1. Buscar `' OR '1'='1` y `'; DROP TABLE jobs;--`. | Se tratan como texto; sin error de SQL ni resultados indebidos. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-028 | HU-005, OPE-002 | M | B | 1. Lanzar 50 búsquedas concurrentes con una herramienta como Apache Bench. | Criterio propuesto: sin errores 5xx y tiempo p95 menor a 2 s. Ajustar el umbral con el equipo. | Pasa (Issue cerrado; supuesto de seguimiento) |

### 6.4 Postulaciones

| ID | Cubre | Tipo | Prior. | Pasos | Resultado esperado | Estado |
| :-- | :-- | :-: | :-: | :-- | :-- | :-- |
| CP-016 | HU-009 CA-01 | M | A | 1. Como Ana, postularse a una vacante publicada. | Se crea la postulación con estado `pending` («Pendiente»). | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-017 | HU-009 CA-02 | M | A | 1. Postularse otra vez a la misma vacante. | Rechazo «Ya te postulaste a esta vacante»; una sola fila en `applications`. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-018 | HU-009 CA-03 | M | A | 1. Cerrar una vacante.<br>2. Enviar la postulación a esa vacante (formulario guardado o petición manual). | Rechazo con mensaje; no se crea la postulación. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-019 | HU-014 CA-01 | M | M | 1. Como Ana, abrir su historial. | Lista cada postulación con vacante, fecha y estado actual. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-019B | HU-014 CA-02 | M | B | 1. Con un candidato sin postulaciones, abrir el historial. | Estado vacío con enlace al buscador. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-020 | HU-015 CA-01 | M | A | 1. Como Laura, abrir postulantes.<br>2. Repetir con un reclutador de otra empresa. | Cada empresa ve solo los candidatos de sus propias vacantes. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-020B | HU-016 CA-01, CA-02 | M | A | 1. Cambiar una postulación por cada estado permitido.<br>2. Revisar fecha del cambio.<br>3. Enviar un estado inválido (`hired`) alterando el formulario. | Los estados válidos se guardan con fecha y hora (hoy no existe); el inválido se rechaza. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-020C | HU-016 | M | M | 1. Cambiar el estado y revisar la auditoría. | Hay registro `application_status_updated` con usuario y datos. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-020D | HU-016 CA-03 | M | A | 1. Como reclutador de otra empresa, cambiar el estado de una postulación ajena (modificar `application_id`). | No cambia el estado y no aparece mensaje de éxito. | Pasa (Issue cerrado; supuesto de seguimiento) |

### 6.5 Notificaciones y mensajería

| ID | Cubre | Tipo | Prior. | Pasos | Resultado esperado | Estado |
| :-- | :-- | :-: | :-: | :-- | :-- | :-- |
| CP-021 | HU-018 CA-01 | M | A | 1. Ana se postula a una vacante de Laura.<br>2. Revisar las notificaciones de Laura. | Laura recibe alerta de nueva postulación. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-021B | HU-018 CA-03 | M | M | 1. Marcar una notificación como leída.<br>2. Marcar todas. | El contador baja y se guarda `read_at`. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-021C | HU-018 CA-02 | M | A | 1. Laura cambia el estado de la postulación de Ana.<br>2. Revisar las notificaciones de Ana. | Ana recibe una alerta con el nuevo estado. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-032 | HU-010 CA-01 | A | A | 1. Ejecutar `ChatTest.php` (control de acceso).<br>2. Manual: intentar abrir la conversación de otra postulación por URL. | Solo candidato y empresa de la postulación acceden; el resto recibe denegación. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-032B | HU-010 CA-02 | A | A | 1. Enviar un mensaje en una postulación activa.<br>2. Abrirlo desde la otra cuenta. | Se guarda; al abrirlo queda con `read_at`. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-032C | HU-010 CA-03 | A | A | 1. Cambiar la postulación a `rejected`.<br>2. Intentar enviar mensaje (interfaz y servicio). | Interfaz bloqueada y el servicio lanza `DomainException`. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-032D | HU-010 CA-04 | A | M | 1. Enviar mensaje vacío y otro de solo espacios. | Ambos rechazados. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-032E | HU-010 CA-05 | A | M | 1. Enviar mensajes.<br>2. Revisar notificación y contador de no leídos de la contraparte. | La contraparte recibe notificación y el contador coincide con los mensajes sin leer. | Pasa (Issue cerrado; supuesto de seguimiento) |

### 6.6 Administración, auditoría y seguridad transversal

| ID | Cubre | Tipo | Prior. | Pasos | Resultado esperado | Estado |
| :-- | :-- | :-: | :-: | :-- | :-- | :-- |
| CP-005 | HU-012 CA-01, HU-011 CA-02 | M | A | 1. Como Ana, abrir URL de acciones de empresa y de administrador.<br>2. Como Laura, abrir URL de administrador.<br>3. Intentar editar el perfil de otro usuario. | Todas se rechazan o redirigen; sin cambios en datos. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-006 | HU-012 CA-02, SEC-008 | M | A | 1. Enviar un POST (por ejemplo, postularse) sin el campo `csrf` o con uno alterado. | Se rechaza la petición. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-022 | HU-025 CA-02 | M | M | 1. Como administrador, filtrar la auditoría por módulo, acción, fecha y estado. | Los resultados corresponden a cada filtro; el filtro combinado también. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-022B | HU-025 CA-01 | M | M | 1. Contar usuarios, empresas, vacantes y postulaciones en MySQL.<br>2. Comparar con el panel. | Las cifras del panel coinciden. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-023 | HU-020 CA-01 | M | A | 1. Eliminar un usuario de prueba y una empresa de prueba.<br>2. Intentar eliminar la cuenta propia. | Se eliminan con sus datos dependientes; la cuenta propia no se puede eliminar. Revisar que la auditoría conserve el registro. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-023B | HU-020 CA-02 | M | M | 1. Crear un administrador con correo nuevo.<br>2. Repetir con correo existente. | El primero se crea con rol `admin`; el segundo se rechaza. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-025 | HU-006 CA-02, SEC-007 | M | A | 1. Guardar `<script>alert(1)</script>` en bio, titular y mensaje de chat.<br>2. Ver cada pantalla donde se muestra. | Se ve como texto; no se ejecuta ningún script. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-029 | HU-006, UX-001 | M | B | 1. Abrir registro, login, buscador y perfil a 390 px de ancho. | Sin desplazamiento horizontal ni campos cortados. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-033 | HU-022 | M | M | Retirar una vacante como administrador y revisar la auditoría. | Deja de verse en el buscador y se audita. | Pasa (Issue #36 cerrado; supuesto de seguimiento) |
| CP-033B | HU-024 | M | B | Filtrar candidatos por habilidades y exportar. | La exportación contiene solo los candidatos filtrados. | Pendiente (Issue abierto) |

### 6.7 Módulo de analítica de datos y persistencia NoSQL

| ID | Cubre | Tipo | Prior. | Pasos | Resultado esperado | Estado |
| :-- | :-- | :-: | :-: | :-- | :-- | :-- |
| CP-041 | Issue #01 CA-01, CA-02 | A | A | 1. Verificar existencia de carpetas `data/raw`, `data/processed`, `notebooks`, `scripts`, `outputs`.<br>2. Instalar dependencias desde `requirements.txt`. | Entorno creado sin errores de dependencias. | Pasa (04/11/2026) |
| CP-041B | Issue #01 CA-02, TEC-007 | A | A | 1. Ejecutar `notebooks/01_verificar_entorno.ipynb`. | Rutas validadas con `pathlib.Path` y versiones de librerías reportadas. | Pasa (04/11/2026) |
| CP-041C | Issue #01 CA-03, CA-04, LEG-001 | M | A | 1. Revisar matriz de preguntas analíticas de negocio.<br>2. Validar protocolo ético de anonimización para menores de 16-17 años. | Matriz completa y protocolo ético conforme a Habeas Data. | Pasa (04/11/2026) |
| CP-042 | Issue #02 CA-02, SEC-012 | A | M | 1. Iniciar MongoDB local/Docker.<br>2. Verificar conexión a base `yeb_analytics_lab`. | Conexión establecida con autenticación y aislamiento. | Pasa (04/11/2026) |
| CP-042B | Issue #02 CA-03, TEC-008 | A | M | 1. Ejecutar script `01_explorar_yeb.js`.<br>2. Inspeccionar documento insertado. | Documento insertado con tipos BSON `Date`, `ObjectId` y subdocumentos correctos. | Pasa (04/11/2026) |
| CP-042C | Issue #02 CA-01 | M | M | 1. Inspeccionar documento `docs/patrones_acceso_yeb.md`. | Contiene las 6 consultas esenciales en lenguaje natural y justificación documental. | Pasa (04/11/2026) |
| CP-043 | Issue #03 CA-01, CA-02, CA-04 | A | A | 1. Cargar semillas `candidatos.ejson`, `vacantes.ejson`, `postulaciones.ejson`.<br>2. Verificar referencias entre colecciones. | Semillas cargadas con 0 referencias rotas; subdocumentos 1:1 embebidos y referencias 1:N desacopladas. | Pasa (04/11/2026) |
| CP-043B | Issue #03 CA-03, NEG-006 | A | A | 1. Cambiar estado de postulación a `interview` o `accepted`.<br>2. Modificar título y salario de la vacante original.<br>3. Consultar postulación. | El snapshot dentro de la postulación conserva inmutables los valores pactados al postularse. | Pasa (04/11/2026) |
| CP-043C | Issue #03 CA-02, TEC-009 | A | M | 1. Evaluar tamaño BSON de candidato con múltiples postulaciones históricas. | El documento de candidato no crece descontroladamente; tamaño se mantiene muy inferior a 16 MiB. | Pasa (04/11/2026) |
| CP-044 | Issue #04 CA-01, CA-02, TEC-010 | A | M | 1. Cargar dump CSV/Excel desde `data/raw/` en `notebooks/02_inspeccion_postulaciones.ipynb` con rutas relativas `pathlib.Path`. | Carga exitosa sin errores de rutas ni fallos de parseo. | Pasa (04/11/2026) |
| CP-044B | Issue #04 CA-03, CA-04, OPE-005 | A | M | 1. Ejecutar celdas de inspección técnica (`shape`, `columns`, `dtypes`, `info()`, `describe()`).<br>2. Verificar operaciones vectorizadas con NumPy para rangos y tasas. | Inspección documentada y cálculos vectorizados ejecutados eficientemente. | Pasa (04/11/2026) |
| CP-045 | Issue #05 CA-01, CA-02, TEC-011 | A | A | 1. Ejecutar perfilamiento de 6 dimensiones sobre dataset con errores inducidos.<br>2. Verificar descarte de duplicados exactos y cuarentena de identificadores en conflicto. | Generación de `outputs/incidencias_calidad.csv` con tratamiento justificado sin pérdida a ciegas. | Pasa (04/11/2026) |
| CP-045B | Issue #05 CA-03, NEG-007 | A | A | 1. Inspeccionar `data/processed/yeb_postulaciones_preparado.csv`.<br>2. Verificar ausencia de salarios negativos y edades fuera de 16-24 años. | Dataset saneado cumple con las 6 dimensiones de calidad. | Pasa (04/11/2026) |
| CP-046 | Issue #06 CA-01, SEC-013 | A | A | 1. Ejecutar operaciones CRUD atómicas con `$set` e `$inc` sobre documentos con prefijo `TMP-*`. | Contadores y atributos modificados atómicamente sin alterar colecciones productivas. | Pasa (06/11/2026) |
| CP-046B | Issue #06 CA-02, OPE-006 | A | M | 1. Ejecutar el catálogo de consultas C01 a C10 en mongosh.<br>2. Contrastar valores esperados vs. obtenidos en `$elemMatch`, `$exists`, `$gte/$lte` y paginación. | Las 10 consultas devuelven los resultados esperados con contraste formal registrado. | Pasa (06/11/2026) |
| CP-047 | Issue #07 CA-01, CA-04, NEG-002 | A | A | 1. Aplicar contrato `$jsonSchema` en nivel `strict` sobre vacantes.<br>2. Ejecutar matriz de 8 pruebas (3 válidas, 5 inválidas: salario invertido, modalidad inválida, título corto). | 3 documentos válidos aceptados; 5 inválidos rechazados por el motor de MongoDB. | Pasa (06/11/2026) |
| CP-047B | Issue #07 CA-02, NEG-003 | A | A | 1. Intentar insertar postulación duplicada con tupla (`user_id`, `job_id`) repetida. | Inserción rechazada por índice único compuesto. | Pasa (06/11/2026) |
| CP-047C | Issue #07 CA-03, CA-05, TEC-012 | A | M | 1. Ejecutar script de migración idempotente `M04_001` sobre vacantes.<br>2. Re-ejecutar la migración inmediatamente. | Vacantes actualizadas a `schema_version: 2` con `canal_publicacion: 'portal_web'`; re-ejecución idempotente sin fallos. | Pasa (06/11/2026) |
| CP-048 | Issue #08 CA-01, CA-02, LEG-001 | A | A | 1. Segmentar cohortes de candidatos (16-17 años protegidos vs. 18-24 años) con filtros booleanos `.loc`, `.isin()`, `.between()`.<br>2. Ejecutar consultas con `.query()` usando `@variable`. | Cohortes extraídas con exactitud y respeto a reglas de menores. | Pasa (06/11/2026) |
| CP-048B | Issue #08 CA-03, TEC-013 | A | A | 1. Evaluar subconjunto final mediante aserciones lógicas `assert`.<br>2. Probar con registro inconsistente forzado. | El pipeline analítico aborta si se detecta un registro con edades contradictorias o datos ilegales. | Pasa (06/11/2026) |
| CP-048C | Issue #08 CA-04 | A | M | 1. Comprobar exportación a `outputs/candidatos_prioritarios_validados.csv` y su bitácora técnica. | Archivo exportado con los registros conformes a los invariantes. | Pasa (06/11/2026) |
| CP-049 | Issue #09 CA-01, CA-02, NEG-008 | A | A | 1. Calcular vectorialmente `tiempo_respuesta_dias` y `brecha_salarial_aspiracion`.<br>2. Normalizar cargos y ciudades con diccionarios y `.map()`. | Variables calculadas con consistencia y sin divisiones por cero. | Pasa (06/11/2026) |
| CP-049B | Issue #09 CA-03, TEC-014 | A | A | 1. Ejecutar clasificación de prioridad con `np.select()` aplicando precedencia: 1° anomalías > 2° desactualizadas > 3° aptos. | Precedencia de atención respetada rigurosamente. | Pasa (06/11/2026) |
| CP-049C | Issue #09 CA-04 | A | M | 1. Validar consolidado `outputs/metricas_empleabilidad_yeb.csv`. | Métricas de conversión del embudo, tasa de rechazo y tiempos medios calculadas correctamente. | Pasa (06/11/2026) |
| CP-050 | Issue #10 CA-01, OPE-007 | M | A | 1. En un entorno limpio, seguir las instrucciones del `README.md` de analítica para levantar la base `yeb_analytics_p05`, cargar semillas y correr validaciones. | Proceso 100% reproducible sin bloqueos ni pasos manuales omitidos. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-050B | Issue #10 CA-02, TEC-015 | A | A | 1. Exportar e importar colecciones usando `mongoexport` y `mongoimport` en Extended JSON canónico.<br>2. Verificar preservación de tipos en base de destino. | Tipos BSON `Int32`, `Decimal128` y `Date` íntegramente preservados. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-050C | Issue #10 CA-03 | M | M | 1. Revisar bitácora de incidencias cerradas.<br>2. Comprobar etiqueta Git `v1.0` y estado limpio del repositorio. | Release formal completado y etiquetado con `v1.0`. | Pasa (Issue cerrado; supuesto de seguimiento) |
| CP-051 | Issue #11 CA-01, CA-02, CA-04, NEG-009 | A | A | 1. Ejecutar `notebooks/06_kpi_agregaciones_yeb.ipynb` sobre `data/processed/yeb_postulaciones_transformado.csv`.<br>2. Verificar definición de universo analizable y distinción entre `size()`, `count()` y `nunique()`.<br>3. Revisar `groupby().agg()` (conteos, media, mediana, desv. estándar muestral) y `pivot_table()` por ciudad y modalidad. | Denominadores diferenciados correctamente; `NaN` conservados en grupos unitarios y celdas ausentes sin sustituirlos por `0`. | Pasa (18/11/2026) |
| CP-051B | Issue #11 CA-03, CA-05, TEC-016 | A | A | 1. Generar tablas de participación con `value_counts(normalize=True, dropna=False)` y `crosstab(..., normalize="index", margins=True)`.<br>2. Verificar inmutabilidad del CSV fuente de Semana 5, ejecutar `assert` sobre sumas totales y validar `outputs/yeb_kpis_semana6.csv`. | Tablas cuadradas con sus totales por `assert`, fuente de Semana 5 intacta y archivo `yeb_kpis_semana6.csv` exportado sin errores. | Pasa (18/11/2026) |
| CP-051C | Issue #11 CA-05, CA-06, LEG-001 | M | M | 1. Auditar las 3 Fichas Técnicas de KPI en `docs/fichas_kpi_yeb.md` (fórmula, numerador, denominador, unidad, fecha de corte, universo, exclusiones y uso no causal).<br>2. Revisar el análisis escrito (150–200 palabras) sobre hallazgos, grupos pequeños y aprobación legal de menores. | Las 3 fichas están completas con advertencia no causal y el análisis refleja la decisión humana no automatizable sobre menores de edad. | Pasa (18/11/2026) |
| CP-052 | Issue #12 CA-01, CA-02, TEC-017 | A | A | 1. Reproducir y verificar la corrección del defecto heredado de `Issue #10` (regresión v1.0).<br>2. Inspeccionar `scripts/06_reportes_agregacion_yeb.js` comprobando zona horaria `America/Bogota`, fecha de corte fija y ausencia de etapas de escritura (`$out`/`$merge`). | Prueba de regresión aprobada, foto congelada en `America/Bogota` y script estrictamente de solo lectura. | Pasa (18/11/2026) |
| CP-052B | Issue #12 CA-03, NEG-010 | A | A | 1. Ejecutar `R01`–`R04` sobre escenario de control y colección de referencia en `yeb_analytics_p05`.<br>2. Verificar `R01` (`vacante_snapshot`, `sin_sector`), `R02` (Top 5 sin `$unwind` sobre habilidades y `$lookup` con `Sin coincidencia`), `R03` (fecha `<` corte excluyendo `==`) y `R04` (solo BSON `Date` en rango con `n` válida y exclusiones). | Los 4 pipelines manejan nulos, tipos inválidos, límites exactos de corte y referencias huérfanas sin inflar conteos. | Pasa (18/11/2026) |
| CP-052C | Issue #12 CA-04, TEC-017 | A | M | 1. Contrastar la tabla manual esperada vs. el resultado obtenido en escenario de control y colección de referencia.<br>2. Inspeccionar salidas exportadas en EJSON y sus metadatos. | 100% de coincidencia entre cálculo manual y motor MongoDB en ambos escenarios, con EJSON y metadatos íntegros. | Pasa (18/11/2026) |
| CP-053 | Issue #13 CA-01, CA-02, NEG-011, LEG-001 | A | A | 1. Ejecutar `notebooks/07_visualizacion_storytelling_yeb.ipynb` validando con `assert` que la suma de categorías iguala al universo `n`.<br>2. Comprobar exportación de las 3 figuras: Matplotlib `.png` (eje desde 0 + `bar_label`), Seaborn `.png` con medianas agregadas y supresión de grupos con `n < 5`, y Plotly `.html` + `.csv` (`hovertemplate`).<br>3. Verificar que la tabla FIG-YEB-02 no incluya identificadores ni observaciones individuales. | Aserciones aprobadas; grupos menores a `k=5` suprimidos y las 3 visualizaciones exportadas con corte, denominador y exclusiones. | Pasa (18/11/2026) |
| CP-053B | Issue #13 CA-03, UX-002 | M | M | 1. Revisar comparación documentada antes/después de sesgo visual (eje truncado vs. escala desde cero).<br>2. Verificar accesibilidad: no dependencia exclusiva del color, texto alternativo redactado y tabla CSV accesible junto al HTML de Plotly. | Sesgo visual corregido y las 3 figuras cumplen criterios de accesibilidad cromática, textual y tabular. | Pasa (18/11/2026) |
| CP-053C | Issue #13 CA-04, NEG-011 | M | M | 1. Revisar `docs/fichas_visualizacion_yeb.md` (una ficha técnica por figura).<br>2. Verificar microinforme de storytelling (200–300 palabras, voz técnica y ejecutiva, estructura *Hallazgo + Evidencia + Limitación + Acción propuesta*). | Fichas completas y relato en dos voces coherente con los datos sin inferencias causales injustificadas. | Pasa (18/11/2026) |
| CP-054 | Issue #14 CA-01, TEC-018 | A | A | 1. Reejecutar la consulta equivalente a `R03` de Semana 6 sobre la colección de referencia de `yeb_analytics_p05`. | La salida validada de `R03` se mantiene intacta tras los cambios de indexación. | Pasa (18/11/2026) |
| CP-054B | Issue #14 CA-02, CA-03, OPE-008 | A | A | 1. Ejecutar `scripts/07_indices_y_paginacion_yeb.js` sobre colección sintética independiente (5.000–12.000 docs).<br>2. Medir `explain()` (`nReturned`, `totalDocsExamined`, `totalKeysExamined`) antes y después para Consulta A (índice compuesto) y Consulta B (multikey sin `$unwind`), contrastando plan automático vs. `hint`. | Reducción drástica de documentos examinados con índices; salida proyectada y orden idénticos antes y después; `hint` diferenciado del plan automático y no trasladado a producción. | Pasa (18/11/2026) |
| CP-054C | Issue #14 CA-04, CA-05, TEC-018, OPE-008 | A | A | 1. Probar segunda página de Consulta A con token compuesto `(fecha, _id)` frente a `skip()` forzando dos documentos consecutivos de igual fecha separados por el límite de página.<br>2. Revisar recomendación final de índices (conservar/descartar, costo en escrituras/espacio y limitaciones). | El token compuesto `(fecha, _id)` no pierde ni duplica filas en el empate de frontera; recomendación técnica completa y sustentada. | Pasa (18/11/2026) |
| CP-055 | Issue #15 CA-01, CA-02, CA-03, NEG-012 | A | A | 1. Ejecutar `analytics/notebooks/08_integracion_reestructuracion_yeb.ipynb` y `15_integracion_reestructuracion_yeb.py`.<br>2. Verificar `merge(how="left", validate="many_to_one", indicator=True)` con catálogo, rechazo `MergeError` ante duplicado y pre-agregación `groupby(["application_id"]).agg(...)` sobre eventos 1:N. | Universo preservado (`n=93`), 3 vacantes sin postulantes auditadas y 100% de los KPIs de Semanas 6 y 7 intactos por `assert` (sin multiplicación 1:N). | Pasa (26/11/2026) |
| CP-055B | Issue #15 CA-04, CA-05, TEC-019 | A | A | 1. Apilar cohortes `2026-A` (93) y `2026-B` (60) con `concat()` verificando llave compuesta `(candidate_hash, job_id, periodo)`.<br>2. Ejecutar transformación bidireccional `melt()` → `pivot()` sobre puntajes de evaluación. | 153 registros longitudinales con `0` duplicados y reversibilidad matemática exacta (`max_diff == 0.0`, `assert_frame_equal`). | Pasa (26/11/2026) |
| CP-055C | Issue #15 CA-06, NEG-012 | M | M | 1. Consultar conjunto público SENA (`28vu-5tx7`) en `datos.gov.co` y revisar `analytics/docs/metadatos_fuentes_yeb.md`. | Ficha de metadatos completa (procedencia, granularidad, llaves, licencias y limitaciones) y conclusión técnica que separa cifras macro de registros individuales sin mezclarlos. | Pasa (26/11/2026) |
| CP-056 | Issue #16 CA-01, CA-02, SEC-012 | A | A | 1. Verificar configuración desacoplada `.env.example`, `.gitignore`, timeouts explícitos y `Replica Set rs0`.<br>2. Ejecutar regresión Semana 7 en PyMongo (`Consulta A`, `Consulta B` y token compuesto `(fecha_agenda, _id)`). | Cliente parametrizado con timeouts explícitos; consultas PyMongo devuelven exactamente los mismos 482/406 documentos, orden, empate `SYN-POST-0010`/`SYN-POST-0011` y plan `IXSCAN`. | Pasa (26/11/2026) |
| CP-056B | Issue #16 CA-03, CA-04, CA-05, CA-06, TEC-020 | A | A | 1. Ejecutar pruebas de atomicidad por documento (`status="disponible"`), transacción multi-documento ACID con fallo inducido (`abort_transaction()`), reintentos idempotentes / conflicto de `id_operacion` y cancelación atómica. | Rollback completo sin huérfanos ante fallos, replay idempotente sin duplicados, rechazo `IdempotencyConflictError` en conflicto y cancelación liberando el cupo a `disponible`. | Pasa (26/11/2026) |
| CP-056C | Issue #16 CA-07, CA-08, OPE-009 | A | A | 1. Ejecutar `pytest analytics/tests/test_concurrency.py -v` (10 rondas × 12 hilos paralelos + 6 procesos OS con `multiprocessing`).<br>2. Auditar `analytics/docs/arquitectura_concurrencia_yeb.md` (CAP, replicación vs. sharding, particiones). | Invariante (máximo 1 candidato confirmado por horario) cumplido 100% bajo hilos y procesos; nota técnica de arquitectura completa. | Pasa (26/11/2026) |
| CP-057 | Issue #17 CA-01, CA-02, TEC-021 | A | A | 1. Ejecutar `analytics/notebooks/09_series_temporales_yeb.ipynb` y `17_series_temporales_yeb.py`.<br>2. Verificar parseo multiformato (`%Y-%m-%d` y `%d/%m/%Y`), exclusión en `auditoria_fechas_yeb.csv` de `NaT` y fechas > `2026-11-30`, y agrupamiento ISO en cambio de año (`2025-12-29..31` → `2026-W01`). | `5` fechas inválidas (`NaT`), `3` > corte y `2` previas aisladas; `"04/01/2026"` parseado como 4 de enero y `12` eventos unificados en `2026-W01`. | Pasa (02/12/2026) |
| CP-057B | Issue #17 CA-03, CA-04, CA-05, NEG-013 | A | A | 1. Resamplear `postulaciones` (`153`) y `eventos` (`430`) en `'D'`, `'W-SUN'` y `'MS'` validando reconciliación con `assert`.<br>2. Comprobar `rolling(7D / 3W)`, `cumsum()`, `.diff()`, `.pct_change(fill_method=None) * 100` y reemplazo `inf → NaN`. | `D == W-SUN == MS` cuadrado exacto (`153` y `430`), `6` infinitos de base cero sanitizados a `NaN` y cero distorsiones en tasas. | Pasa (02/12/2026) |
| CP-057C | Issue #17 CA-06, CA-07, NEG-013 | M | M | 1. Auditar la regla doble (`|%| >= 40%` y `|diff| >= 5`) en `yeb_series_temporales_semana9.csv` y revisar `analytics/docs/fichas_analisis_temporal_yeb.md`.<br>2. Confirmar ejecución limpia *Restart & Run All* del notebook con rutas relativas. | `20` alertas relevantes trazadas sin ruido de base pequeña, lectura estrictamente descriptiva no causal y notebook ejecutado sin errores. | Pasa (02/12/2026) |
| CP-058 | Issue #18 CA-01, CA-02, SEC-014 | A | A | Ejecutar el ensayo con `--lab`. Verificar los roles y la denegación al lector en origen y destino. | Reserva, cancelación y reintentos reproducidos. MongoDB rechaza ambas escrituras con código 13. | Pasa (04/12/2026, ensayo sintético) |
| CP-058B | Issue #18 CA-03 a CA-06, TEC-022, TEC-020 | A | A | Inventariar al corte UTC, verificar SHA-256 y restaurar en un destino vacío. Repetir `OP-RES-CAN-01` con el servicio. | 1 cupo, 2 entrevistas y 3 operaciones. Cero diferencias BSON. Se conserva la cancelación y el cupo apunta a la reserva vigente tras el reintento. | Pasa (04/12/2026, ensayo sintético) |
| CP-058C | Issue #18 CA-07, NEG-014 | A | A | Restaurar el ZIP publicado con `--lab --restore` y comparar la exportación y el manifiesto con los originales. | CSV sanitizado y manifiesto idénticos byte a byte. El acta registra el corte y el alcance de la agenda. | Pasa (04/12/2026, ensayo sintético) |

## 7. Matriz de trazabilidad HU / Issue → CP

| HU / Issue | Casos de prueba |
| :-- | :-- |
| HU-001 | CP-001, CP-002, CP-002B, CP-026 |
| HU-002 | CP-003, CP-002 |
| HU-003 | CP-004, CP-004B, CP-037, CP-038 |
| HU-004 | CP-011, CP-011B, CP-011C, CP-013 |
| HU-005 | CP-013, CP-013B, CP-024, CP-028 |
| HU-006 | CP-007, CP-025, CP-029 |
| HU-007 | CP-008, CP-008B, CP-008C, CP-009, CP-009B |
| HU-008 | CP-014, CP-014B |
| HU-009 | CP-016, CP-017, CP-018 |
| HU-010 | CP-032, CP-032B, CP-032C, CP-032D, CP-032E |
| HU-011 | CP-007, CP-005 |
| HU-012 | CP-005, CP-006 |
| HU-013 | CP-010, CP-003 |
| HU-014 | CP-019, CP-019B |
| HU-015 | CP-020, CP-009 |
| HU-016 | CP-020B, CP-020C, CP-020D |
| HU-017 | CP-012, CP-012B, CP-012C |
| HU-018 | CP-021, CP-021B, CP-021C |
| HU-019 | CP-031 (bloqueado) |
| HU-020 | CP-023, CP-023B, CP-040 |
| HU-021 | CP-039 |
| HU-022 | CP-033 |
| HU-023 | CP-015, CP-015B |
| HU-024 | CP-033B (bloqueado) |
| HU-025 | CP-022, CP-022B |
| Issue #01 | CP-041, CP-041B, CP-041C |
| Issue #02 | CP-042, CP-042B, CP-042C |
| Issue #03 | CP-043, CP-043B, CP-043C |
| Issue #04 | CP-044, CP-044B |
| Issue #05 | CP-045, CP-045B |
| Issue #06 | CP-046, CP-046B |
| Issue #07 | CP-047, CP-047B, CP-047C |
| Issue #08 | CP-048, CP-048B, CP-048C |
| Issue #09 | CP-049, CP-049B, CP-049C |
| Issue #10 | CP-050, CP-050B, CP-050C |
| Issue #11 | CP-051, CP-051B, CP-051C |
| Issue #12 | CP-052, CP-052B, CP-052C |
| Issue #13 | CP-053, CP-053B, CP-053C |
| Issue #14 | CP-054, CP-054B, CP-054C |
| Issue #15 | CP-055, CP-055B, CP-055C |
| Issue #16 | CP-056, CP-056B, CP-056C |
| Issue #17 | CP-057, CP-057B, CP-057C |
| Issue #18 | CP-058, CP-058B, CP-058C |

Cobertura: los 25 HU del portal y los 18 Issues del módulo analítico/NoSQL tienen al menos un caso de prueba y cada criterio de aceptación tiene un caso que lo verifica.

## 8. Resumen de casos

El inventario contiene **108 casos únicos**. Para reflejar el progreso posterior del repositorio, se cruzaron sus referencias con los Issues de HU-001 a HU-025 y del módulo analítico/NoSQL (#01 a #17), con corte al 04/12/2026. La columna de estado marca los casos asociados a issues cerrados como **Pasa (supuesto de seguimiento)**; los issues abiertos quedan pendientes.

- **Aprobados según el supuesto de seguimiento:** 106 casos vinculados a issues cerrados.
- **Pendientes:** 2 casos vinculados a issues abiertos: CP-031 (HU-019, Issue #33) y CP-033B (HU-024, Issue #38).
- **Porcentaje de avance según ese supuesto:** 106/108 (98,1%).
- **Criterio de conteo:** se asume que el cierre de cada issue significa que sus casos relacionados se ejecutaron con éxito. Esta cifra es una estimación basada en el estado de GitHub, no un recuento independiente de ejecuciones de PHPUnit, pytest, notebooks o CI. Las etiquetas y evidencias de cada issue pueden consultarse en GitHub.
- **Automatizados documentados:** 5 en PHP (`ChatTest.php`) y 40 diseñados en scripts / notebooks / `pytest` para analítica y NoSQL.
