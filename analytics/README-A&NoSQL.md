# Subentorno de Analítica de Empleo y Persistencia NoSQL — Youth Employment Bridge (YEB)

Este directorio (`analytics/`) aísla los flujos de ciencia de datos, perfilamiento de calidad, persistencia documental en MongoDB (`yeb_analytics_lab`) e indicadores de empleabilidad juvenil respecto al código transaccional PHP del portal, garantizando reproducibilidad técnica (`TEC-007`), tipado BSON estricto (`TEC-008`) y protección de datos personales de candidatos menores de edad (`LEG-001`).

---

## 1. Estructura del Subentorno (`Issue #01` e `Issue #02`)

```text
analytics/
├── data/
│   ├── external/           # Fuentes públicas cacheadas
│   ├── processed/          # Datasets depurados
│   ├── raw/                # Fuentes de entrada
│   ├── seeds/              # Semillas MongoDB en Extended JSON
│   └── staging/            # Lotes derivados/intermedios
├── docs/
│   ├── matriz_preguntas_etica_yeb.md
│   ├── patrones_acceso_yeb.md
│   └── ...                 # Fichas y contratos técnicos
├── notebooks/
│   └── 01–09              # Cuadernos analíticos
├── outputs/               # Reportes y evidencia generados
├── scripts/               # Pipelines Python, mongosh y verificadores
├── services/              # Servicio PyMongo
├── tests/                 # Pruebas automatizadas
├── requirements.txt       # Rangos compatibles de dependencias directas
├── requirements-win-py314.lock  # Versiones resueltas en Windows x64, CPython 3.14
└── README-A&NoSQL.md      # Guía operativa
```

---

## 2. Configuración Reproducible del Entorno Python (`Issue #01`)

La instalación de referencia usa Windows x64, CPython 3.14.6 y pip 26.3. El archivo
`requirements-win-py314.lock` fija las 15 dependencias directas y las 102 transitivas
de ese entorno. Para preparar una instalación nueva, abre PowerShell en la raíz del repositorio.

```powershell
# 1. Crear entorno virtual aislado dentro de analytics/.venv
python -m venv analytics/.venv

# 2. Activar el entorno virtual (PowerShell en Windows)
.\analytics\.venv\Scripts\Activate.ps1

# 3. Instalar las versiones de referencia en Windows x64 con CPython 3.14
python -m pip install -r analytics/requirements.txt -c analytics/requirements-win-py314.lock
python -m pip check

# 4. Verificar entorno (Issue #01)
python analytics/scripts/01_verificar_entorno.py
```

En otros sistemas o versiones de Python, usa `python -m pip install -r analytics/requirements.txt`
para resolver los rangos compatibles. Los resultados pueden diferir del entorno de referencia.
Las versiones fijadas no autentican los paquetes. Para regenerar el listado tras una actualización,
usa un entorno limpio de referencia con solo los requisitos de analítica, ejecuta
`python -m pip check` y revisa la salida de `python -m pip freeze --local --exclude pip`
antes de sustituir el archivo de versiones.

### Comprobaciones locales de recuperación y tipos

Activa el entorno ya instalado y ejecuta los comandos desde la raíz del repositorio.

```powershell
python -m pip install --no-index --dry-run -r analytics/requirements.txt -c analytics/requirements-win-py314.lock
python -B -m pytest -p no:cacheprovider -q analytics/tests/test_recovery_offline.py
```

El primer comando compara la instalación de referencia con los requisitos sin descargar
paquetes. El segundo lee las semillas y el ensayo sintético, sin conectarse a MongoDB ni
iniciar servicios. Comprueba lo siguiente.

- **TEC-015.** Las semillas de candidatos, postulaciones y vacantes se convierten a
  Extended JSON canónico y vuelven a BSON. La prueba compara el BSON byte a byte y cubre
  Int32, Decimal128, fechas y ObjectId.
- **OPE-007.** Se verifica que cada requisito directo tenga una versión exacta compatible
  en el listado de referencia.
- **Recuperación.** Se contrastan las huellas SHA-256 del ZIP y del CSV con el
  [manifiesto](outputs/recuperacion_s09/manifiesto.json), los inventarios declarados,
  la integridad de los tres archivos comprimidos y las columnas del
  [contrato de exportación](docs/contrato_exportacion_yeb.md).

La prueba local detecta diferencias con las referencias versionadas. Para acreditar una
restauración completa y la conservación de tipos con las herramientas de MongoDB, queda
pendiente repetir la importación y exportación en una instancia aislada, comprobar roles
y contrastar el contenido restaurado. El [acta](docs/acta_recuperacion_yeb.md) corresponde
al ensayo sintético del 4 de diciembre de 2026.

---

## 3. Exploración NoSQL y Verificación BSON en MongoDB (`Issue #02`)

1. **Con servidor MongoDB local o contenedor Docker (`yeb_mongo`):**
   ```powershell
   docker compose up -d mongodb
   mongosh "mongodb://127.0.0.1:27017/yeb_analytics_lab" --file analytics/scripts/01_explorar_yeb.js
   ```
2. **Verificación automatizada completa (`CP-042`, `CP-042B`, `CP-042C`):**
   ```powershell
   python analytics/scripts/02_verificar_nosql_setup.py
   ```

---

## 4. Integración Multifuente y Servicio PyMongo Transaccional (`Issues #15 y #16 — Semana 8`)

1. **Integración multifuente, reestructuración `melt()`/`pivot()` y Datos Abiertos (`Issue #15`):**
   ```powershell
   .\analytics\.venv\Scripts\python.exe analytics/scripts/15_integracion_reestructuracion_yeb.py
   ```
   Notebook ejecutable: `analytics/notebooks/08_integracion_reestructuracion_yeb.ipynb` · Ficha de metadatos: `analytics/docs/metadatos_fuentes_yeb.md`.

2. **Servicio PyMongo con Replica Set (`rs0`), transacciones ACID e idempotencia (`Issue #16`):**
   ```powershell
   # Levantar o recrear MongoDB 7.0 con Replica Set rs0 (si existía contenedor standalone previo)
   docker compose up -d --force-recreate mongodb

   # CLI del servicio desacoplado de agendamiento de entrevistas
   .\analytics\.venv\Scripts\python.exe analytics/services/interview_scheduling_service.py init-demo
   .\analytics\.venv\Scripts\python.exe analytics/services/interview_scheduling_service.py regression-w7

   # Suite completa de pruebas unitarias, ACID, idempotencia y concurrencia (Threads + Multiprocessing)
   .\analytics\.venv\Scripts\pytest.exe analytics/tests/test_concurrency.py -v

   # Verificación integral Issue #16 (CP-056 / CP-056B / CP-056C)
   .\analytics\.venv\Scripts\python.exe analytics/scripts/16_verificar_concurrencia_pymongo.py
   ```

---

## 5. Análisis de Fechas, Series Temporales y Tendencias (`Issue #17 — Semana 9`)

```powershell
.\analytics\.venv\Scripts\python.exe analytics/scripts/17_series_temporales_yeb.py
```
Notebook ejecutable: `analytics/notebooks/09_series_temporales_yeb.ipynb` · Ficha de análisis temporal: `analytics/docs/fichas_analisis_temporal_yeb.md` · Salidas: `analytics/outputs/auditoria_fechas_yeb.csv` y `analytics/outputs/yeb_series_temporales_semana9.csv`.
