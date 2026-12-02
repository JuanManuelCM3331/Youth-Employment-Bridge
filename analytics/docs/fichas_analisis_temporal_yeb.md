# Ficha de Análisis Temporal, Auditoría de Fechas y Métricas de Tendencia — Youth Employment Bridge (YEB)

**Módulo:** `analytics/` (Análisis de Fechas, Series Temporales y Tendencias) | **Issue:** `#17 [Data/TimeSeries]` | **Criterios cubiertos:** `CA-ISS-17-01` a `CA-ISS-17-07`  
**Fuentes base consumidas (Semana 8, solo lectura):**
- [`analytics/outputs/yeb_longitudinal_2026A_2026B.csv`](../outputs/yeb_longitudinal_2026A_2026B.csv) (`153` postulaciones longitudinales `2026-A` + `2026-B`)
- [`analytics/outputs/yeb_postulaciones_integradas_semana8.csv`](../outputs/yeb_postulaciones_integradas_semana8.csv) (`93` postulaciones integradas `2026-A`)
- [`analytics/data/raw/yeb_eventos_seguimiento.csv`](../data/raw/yeb_eventos_seguimiento.csv) (`426` eventos de seguimiento)
- Lote de ingesta auditado: `analytics/data/staging/yeb_ingesta_temporal_auditoria.csv` (`593` registros). El script lo regenera a partir de las fuentes de Semana 8.
**Notebook:** [`analytics/notebooks/09_series_temporales_yeb.ipynb`](../notebooks/09_series_temporales_yeb.ipynb) | **Script verificador:** [`analytics/scripts/17_series_temporales_yeb.py`](../scripts/17_series_temporales_yeb.py)  
**Salidas exportadas:**
- [`analytics/outputs/auditoria_fechas_yeb.csv`](../outputs/auditoria_fechas_yeb.csv)
- [`analytics/outputs/yeb_series_temporales_semana9.csv`](../outputs/yeb_series_temporales_semana9.csv)  
**Riesgos mitigados:** `NEG-013`, `TEC-021` | **Casos de prueba:** `CP-057`, `CP-057B`, `CP-057C`

---

## 1. Auditoría de Parseo Seguro (`to_datetime`) y Distinción de Denominadores (`CA-ISS-17-01`)

### 1.1 Protocolo de conversión explícita multiformato
Para evitar ambigüedades silenciosas entre mes y día (por ejemplo interpretar `"04/01/2026"` como `1 de abril` en lugar de `4 de enero`), `created_at` y `fecha_registro` se convierten con `pd.to_datetime(..., errors="coerce")` especificando formatos explícitos en orden determinista:
1. `ISO_%Y-%m-%d_%H:%M:%S` (`%Y-%m-%d %H:%M:%S`),
2. `ISO_%Y-%m-%d` (`%Y-%m-%d`),
3. `REGIONAL_%d/%m/%Y` (`%d/%m/%Y`, usado en `161` valores válidos de `fecha_registro` y `15` de `created_at`).

### 1.2 Resultado de la auditoría y corte temporal (`2025-12-29` a `2026-11-30`)

| Categoría auditada | Conteo de registros | Acción aplicada | Trazabilidad en `outputs/auditoria_fechas_yeb.csv` |
| :-- | --: | :-- | :-- |
| **Total procesado en ingesta temporal** | `593` | Entrada bruta auditada | `153` postulaciones + `430` eventos válidos + `10` anomalías |
| **Fechas inválidas / imposibles (`NaT`)** | `5` | Excluidas (`coerce -> NaT`) | `2026-02-30`, `2026-04-31`, `2026-13-05`, `2026-02-29` (2026 no es bisiesto) y `"SIN_FECHA"` / vacío |
| **Fechas posteriores al corte `2026-11-30`** | `3` | Excluidas (`> 2026-11-30`) | `2026-12-05`, `2026-12-18 14:20:00` y `2027-08-15` (heredada de `RAW-0044`) |
| **Fechas previas al inicio `2025-12-29`** | `2` | Excluidas (`< 2025-12-29`) | `2025-11-10` (heredada de `RAW-0041`) y `2025-10-15` |
| **Registros válidos en ventana analizable** | **`583`** | Conservados en series | `153` postulaciones (`2026-A` + `2026-B`) y `430` eventos (`426` S8 + `4` apertura `2025-12-29..31`) |

### 1.3 Distinción conceptual entre eventos/registros y entidades únicas
- **Postulaciones (`conteo_registros = 153`):** representan `153` transacciones de postulación distribuidas entre **`141` candidatos únicos** (`candidate_hash.nunique()`, debido a `12` jóvenes recurrentes entre `2026-A` y `2026-B`) sobre **`18` vacantes únicas** (`job_id.nunique()`).
- **Eventos de interacción (`conteo_registros = 430`):** representan `430` acciones puntuales (`chat`, revisiones de CV/perfil, notificaciones y apertura) generadas alrededor de **`88` candidatos únicos** (`88` postulaciones con eventos en S8 + `4` de apertura) sobre **`18` vacantes únicas**. Un aumento en `conteo_registros` de eventos no equivale a más candidatos nuevos en el portal.

---

## 2. Componentes de Calendario y Control en Cambio de Año (`isocalendar`) (`CA-ISS-17-02`)

Al extraer `.dt.year`, `.dt.month`, `.dt.day`, `.dt.day_of_week` (equivalente no obsoleto en Pandas 3+ de `.dt.dayofweek`), `.dt.isocalendar().week` y `.dt.isocalendar().year`:
- Los `4` eventos ocurridos entre el **29 y 31 de diciembre de 2025** tienen `anio_calendario = 2025`, pero pertenecen a la **semana ISO `2026-W01`** (`iso_anio = 2026`, `iso_semana = 1`), exactamente la misma semana ISO que el domingo **`2026-01-04`** (`8` eventos).
- **Prueba de control:** agrupar ingenuamente por `(dt.year, dt.isocalendar().week)` parte la semana en dos fragmentos (`(2025, 1) = 4` y `(2026, 1) = 8`), mientras que agrupar por `(dt.isocalendar().year, dt.isocalendar().week)` unifica **`(2026, 1) = 12` eventos**, coincidiendo exactamente con el cierre semanal `resample("W-SUN")` del `2026-01-04`.

---

## 3. Reconciliación por Frecuencias (`resample`), Ventanas Móviles (`rolling`), `cumsum()` y Control de Ceros (`CA-ISS-17-03` a `CA-ISS-17-05`)

1. **Reconciliación exacta entre frecuencias (`'D'`, `'W-SUN'`, `'MS'`):**
   - **Serie `postulaciones`:** `serie_diaria.sum() == serie_semana.sum() == serie_mes.sum() == 153` (`201` días, `30` semanas `W-SUN`, `7` meses `MS`; `cumsum()` final = `153`).
   - **Serie `eventos`:** `ev_diaria.sum() == ev_semana.sum() == ev_mes.sum() == 430` (`31` días, `5` semanas `W-SUN`, `2` meses `MS`; `cumsum()` final = `430`).
2. **Suavizado con ventanas móviles (`rolling`):**
   - En frecuencia diaria (`'D'`) se calcula el promedio móvil de **7 días** (`rolling(window=7, min_periods=7).mean()`), alcanzando su máximo de `6.29` postulaciones/día y `28.71` eventos/día durante el tramo central de enero.
   - En frecuencia semanal (`'W-SUN'`) se calcula el promedio móvil de **3 semanas** (`rolling(window=3, min_periods=3).mean()`), suavizando los picos semanales hacia `29.67` postulaciones/semana (cierre `2026-01-25`) y `137.00` eventos/semana (cierre `2026-01-25`).
3. **Control de denominadores en cero (`inf -> NaN`):**
   - Las semanas inter-convocatoria (`2026-02-08` a `2026-06-28`) y meses sin cohorte activa (`2026-02` a `2026-06`) registran volumen `0`.
   - Al reactivarse la cohorte `2026-B` en la semana `2026-07-05` (`0 → 2` postulaciones) y en el mes `2026-07-01` (`0 → 60` postulaciones), `.pct_change(fill_method=None) * 100` produce `+inf` (`6` ocurrencias en total: `3` diarias en postulaciones, `1` semanal en postulaciones, `1` mensual en postulaciones y `1` diaria en eventos). Todas se reemplazan explícitamente por `NaN` preservando únicamente la variación absoluta `.diff()` (`+2` y `+60`).

---

## 4. Detección de Cambios Relevantes (Umbral Doble) y Lectura Descriptiva No Causal (`CA-ISS-17-06`)

Regla aplicada: **alerta activa solo si `abs(variacion_pct) >= 40%` Y `abs(variacion_abs) >= 5`**.

### 4.1 Eventos relevantes detectados en `yeb_series_temporales_semana9.csv` (`20` alertas totales)

| Serie | Frecuencia | Fecha periodo | Conteo | `diff` | `% variación` | Clasificación | Lectura contextual (descriptiva, no causal) |
| :-- | :-: | :-: | --: | --: | --: | :-- | :-- |
| **Postulaciones** | `W-SUN` | `2026-01-11` | `23` | `+20` | `+666,67%` | Pico relevante | Primera semana completa tras la apertura de vacantes de la cohorte `2026-A` (`02–07` de enero). |
| **Postulaciones** | `W-SUN` | `2026-01-18` | `44` | `+21` | `+91,30%` | Pico relevante | Máximo volumen semanal de `2026-A` coincidiendo con la totalidad de las `18` vacantes ya publicadas. |
| **Postulaciones** | `W-SUN` | `2026-01-25` | `22` | `-22` | `-50,00%` | Caída relevante | Desaceleración esperada al acercarse el cierre de recepción de la primera cohorte (`26` de enero). |
| **Postulaciones** | `W-SUN` | `2026-02-01` | `1` | `-21` | `-95,45%` | Caída relevante | Cierre operativo de envíos en `2026-A`. *(Nótese que en `2026-02-08` el paso `1 → 0` es `-100%`, pero `|diff|=1 < 5`, por lo que la regla doble filtra correctamente el ruido).* |
| **Postulaciones** | `MS` | `2026-02-01` | `0` | `-93` | `-100,00%` | Caída relevante | Transición entre el cierre de la cohorte `2026-A` (`93` en enero) y el periodo sin convocatoria activa (`feb–jun`). |
| **Postulaciones** | `W-SUN` | `2026-07-12` | `15` | `+13` | `+650,00%` | Pico relevante | Expansión semanal de la cohorte `2026-B` tras el arranque inicial (`2026-07-05`, cuyo `0 → 2` quedó en `NaN` por base cero). |
| **Postulaciones** | `W-SUN` | `2026-07-19` | `35` | `+20` | `+133,33%` | Pico relevante | Máximo semanal de `2026-B`, replicando un patrón estacional de concentración hacia la segunda/tercera semana de convocatoria. |
| **Postulaciones** | `W-SUN` | `2026-07-26` | `8` | `-27` | `-77,14%` | Caída relevante | Cierre de recepción de `2026-B` (`23` de julio). |
| **Eventos** | `W-SUN` | `2026-01-11` | `93` | `+81` | `+675,00%` | Pico relevante | Incremento de revisiones de CV y mensajes tras el ingreso masivo de postulaciones en `2026-A`. |
| **Eventos** | `W-SUN` | `2026-01-18` | `183` | `+90` | `+96,77%` | Pico relevante | Máximo semanal de interacciones; en `2026-01-25` (`135`, `-48`, `-26,23%`) **no** salta alerta porque la caída relativa es inferior al `40%`. |
| **Eventos** | `W-SUN` | `2026-02-01` | `7` | `-128` | `-94,81%` | Caída relevante | Fin de la ventana observada de seguimiento de `2026-A` (`28` de enero). |

> *(Además se registran `4` alertas diarias en postulaciones —`2026-01-07`, `2026-01-13`, `2026-07-06`, `2026-07-07`—, `4` alertas diarias en eventos —`2026-01-06`, `2026-01-10`, `2026-01-13`, `2026-01-21`— y `1` alerta mensual en eventos `2026-01-01`, todas visibles en [`yeb_series_temporales_semana9.csv`](../outputs/yeb_series_temporales_semana9.csv)).*

### 4.2 Advertencia de lectura estrictamente descriptiva y no causal
1. **Diferencia entre coincidencia de calendario y causalidad:** Los picos observados en enero (`2026-A`) y julio (`2026-B`) **coinciden temporalmente** con las fechas de publicación y cierre de las dos convocatorias semestrales configuradas en el piloto. Sin embargo, los datos descriptivos **no demuestran por sí solos** qué factor específico (campañas de difusión, estacionalidad escolar/SENA o disponibilidad de empresas) causó la variación ni permiten proyectar tasas de contratación futuras.
2. **Sensibilidad a ventanas con base pequeña o cero:** En series de baja frecuencia absoluta (`conteo <= 5`), una variación de pocos registros genera porcentajes superiores al `100%`; por ello la regla doble (`>= 40%` y `>= 5`) y la sanitización de infinitos a `NaN` son obligatorias antes de publicar cualquier indicador en `Modules/Dashboard`.
