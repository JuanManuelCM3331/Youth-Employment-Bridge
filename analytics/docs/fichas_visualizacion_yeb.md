# Fichas Técnicas de Visualización, Control de Sesgos y Storytelling — Youth Employment Bridge (YEB)

**Módulo:** `analytics/` (Visualización Accesible y Storytelling) | **Issue:** `#13 [Data/Viz]` | **Criterios cubiertos:** `CA-ISS-13-01` a `CA-ISS-13-04`  
**Fuentes validadas (Semanas 5 y 6):** [`analytics/data/processed/yeb_postulaciones_transformado.csv`](../data/processed/yeb_postulaciones_transformado.csv), [`analytics/outputs/yeb_kpis_semana6.csv`](../outputs/yeb_kpis_semana6.csv)  
**Notebook:** [`analytics/notebooks/07_visualizacion_storytelling_yeb.ipynb`](../notebooks/07_visualizacion_storytelling_yeb.ipynb) | **Script verificador:** [`analytics/scripts/13_visualizacion_storytelling_yeb.py`](../scripts/13_visualizacion_storytelling_yeb.py)  
**Figuras y tablas exportadas:**
- [`analytics/outputs/fig01_embudo_postulaciones_matplotlib.png`](../outputs/fig01_embudo_postulaciones_matplotlib.png) + [`fig01_embudo_postulaciones_respaldo.csv`](../outputs/fig01_embudo_postulaciones_respaldo.csv)
- [`analytics/outputs/fig02_resumen_agregado_seaborn.png`](../outputs/fig02_resumen_agregado_seaborn.png) + [`fig02_resumen_agregado_seaborn.csv`](../outputs/fig02_resumen_agregado_seaborn.csv)
- [`analytics/outputs/fig03_indicadores_ciudad_plotly.html`](../outputs/fig03_indicadores_ciudad_plotly.html) + [`fig03_indicadores_ciudad_accesible.csv`](../outputs/fig03_indicadores_ciudad_accesible.csv)
- [`analytics/outputs/fig04_comparativa_sesgo_eje_truncado.png`](../outputs/fig04_comparativa_sesgo_eje_truncado.png)  
**Riesgos mitigados:** `NEG-011`, `UX-002` | **Casos de prueba:** `CP-053`, `CP-053B`, `CP-053C`

---

## 1. Validación Previa del Universo Analizable antes de Graficar (`CA-ISS-13-01` / `NEG-011`)

Antes de construir cualquiera de las figuras, el flujo verifica mediante aserciones (`assert`) que:
1. La suma de postulaciones por estado del embudo (`20 + 18 + 17 + 20 + 18`), por modalidad (`32 + 31 + 30`) y por ciudad (`17 + 16 + 16 + 15 + 15 + 14`) coincide exactamente con el **universo analizable `n = 93`** (`origen_registro == "dataset_preparado"`).
2. En la visualización de tiempos de respuesta (Figura 2), el subconjunto graficado corresponde exactamente a **`count = 55`** postulaciones con respuesta (`interview`, `accepted`, `rejected`), declarando de forma visible en el subtítulo las **`38` postulaciones activas excluidas (`NaN`)** y las **`4` filas de cuarentena (`P1`) excluidas** al corte `2026-02-02`.

---

## 2. Fichas Técnicas por Figura (`CA-ISS-13-02` / `CA-ISS-13-04`)

### Ficha Técnica de Visualización #01 — `FIG-YEB-01` (Matplotlib `.png`)

| Atributo | Especificación |
| :-- | :-- |
| **Identificador y Archivo** | `FIG-YEB-01` — [`outputs/fig01_embudo_postulaciones_matplotlib.png`](../outputs/fig01_embudo_postulaciones_matplotlib.png) |
| **Tabla de respaldo** | [`outputs/fig01_embudo_postulaciones_respaldo.csv`](../outputs/fig01_embudo_postulaciones_respaldo.csv) |
| **Librería y Tipo de gráfico** | `Matplotlib` — Gráfico de barras horizontales en dos paneles complementarios: (A) Estado del embudo de selección (`n = 93`) y (B) Cola de prioridad de atención operativa (`n = 97`, separando explícitamente las `4` filas de cuarentena `P1`). |
| **Título descriptivo** | *Embudo de Selección Juvenil (`n = 93`) y Cola de Prioridad Operativa (`n = 97`) al Corte `2026-02-02`* |
| **Variables y Unidad** | Eje Y: categoría del estado / nivel de prioridad · Eje X: número de postulaciones (`postulaciones`, entero) y participación porcentual (`%`). |
| **Denominador, Corte y Exclusiones** | Panel A: denominador `size = 93` postulaciones válidas (`origen_registro == "dataset_preparado"`), corte `2026-02-02`, excluidas `4` filas de `cuarentena_issue_05`. Panel B: denominador `97` filas recibidas para visibilizar los `4` conflictos de identidad `P1`. |
| **Control de sesgos y Accesibilidad (`UX-002`)** | Eje numérico X anclado estrictamente en `0` (`set_xlim(0, ...)`), etiquetas directas en el extremo de cada barra (`ax.bar_label`) con formato `conteo (porcentaje%)`, tramas geométricas diferenciadas (`hatch`: `//`, `..`, `xx`, `--`, `\\`) para no depender solo del color y paleta Okabe-Ito apta para daltonismo. |
| **Texto alternativo (`alt text`)** | *Gráfico de barras horizontales desde cero al corte 2026-02-02. En el Panel A (n=93 postulaciones válidas, 4 excluidas en cuarentena), el embudo registra: Enviada (submitted) 20 (21,51%), En revisión (under_review) 18 (19,35%), Entrevista (interview) 17 (18,28%), Contratada (accepted) 20 (21,51%) y Rechazada (rejected) 18 (19,35%). En el Panel B (n=97 recibidas), la cola de prioridad muestra: P1 Revisar identidad o edad 4 (4,12%), P2 Postulación desactualizada 34 (35,05%), P3 Apto para entrevista 1 (1,03%) y Sin acción prioritaria 58 (59,79%).* |
| **Advertencia de lectura no causal** | La proporción de postulaciones en estado `accepted` (`21,51%`) o `P2 - Postulación desactualizada` (`36,56%` sobre el universo de `93`, o `89,47%` de las `38` activas) describe el estado acumulado a la foto de corte y no mide la velocidad ni la eficacia causal de una empresa específica. |

---

### Ficha Técnica de Visualización #02 — `FIG-YEB-02` (Seaborn `.png`)

| Atributo | Especificación |
| :-- | :-- |
| **Identificador y Archivo** | `FIG-YEB-02` — [`outputs/fig02_resumen_agregado_seaborn.png`](../outputs/fig02_resumen_agregado_seaborn.png) |
| **Tabla de respaldo** | [`outputs/fig02_resumen_agregado_seaborn.csv`](../outputs/fig02_resumen_agregado_seaborn.csv) |
| **Librería y Tipo de gráfico** | `Seaborn` — Barras de medianas agregadas en dos paneles: (A) tiempo de respuesta en días y (B) aspiración salarial en millones de COP, agrupados por modalidad y cohorte etaria. Solo se publican grupos con al menos `k = 5` observaciones válidas. |
| **Título descriptivo** | *Medianas Agregadas de Tiempo de Respuesta y Aspiración Salarial por Modalidad y Cohorte (solo grupos `n ≥ 5`)* |
| **Variables y Unidad** | Panel A: mediana de `tiempo_respuesta_dias` (`días`) · Panel B: mediana de `expected_salary_cop / 1e6` (`millones de COP`) · Ejes: `modality` y `grupo_etario`. |
| **Denominador, Corte y Exclusiones** | Cada mediana usa su propio conteo de valores válidos. Se omiten por completo las combinaciones con menos de `5` valores; no se muestran sus conteos ni métricas. Corte: `2026-02-02`. |
| **Control de privacidad y Accesibilidad (`LEG-001` / `UX-002`)** | No se dibujan puntos individuales ni se exportan identificadores, ciudad, estado o valores por postulación. Tanto la figura como la tabla contienen únicamente estadísticas agregadas para grupos con `n ≥ 5`; los grupos menores se suprimen. |
| **Texto alternativo (`alt text`)** | *Gráfico agregado de medianas al corte 2026-02-02. El Panel A compara tiempos de respuesta y el Panel B aspiraciones salariales por modalidad y cohorte etaria. Solo se representan combinaciones con al menos cinco valores válidos; las combinaciones menores no se muestran. No se incluyen observaciones individuales ni identificadores.* |
| **Advertencia de lectura no causal** | Las medianas describen únicamente los grupos que superan el umbral mínimo de publicación; no permiten inferir el resultado de una persona ni atribuir causalidad a la modalidad o cohorte. |

---

### Ficha Técnica de Visualización #03 — `FIG-YEB-03` (Plotly `.html` + `.csv`)

| Atributo | Especificación |
| :-- | :-- |
| **Identificador y Archivos** | `FIG-YEB-03` — [`outputs/fig03_indicadores_ciudad_plotly.html`](../outputs/fig03_indicadores_ciudad_plotly.html) y tabla accesible obligatoria [`outputs/fig03_indicadores_ciudad_accesible.csv`](../outputs/fig03_indicadores_ciudad_accesible.csv) |
| **Librería y Tipo de gráfico** | `Plotly` — Gráfico interactivo combinado por ciudad reportada (`ciudad_normalizada`): barras de volumen de postulaciones (`size`) y postulaciones en entrevista/contratadas, con `hovertemplate` enriquecido que expone todos los indicadores de la ciudad. |
| **Título descriptivo** | *Indicadores de Postulación, Avance y Aspiración Salarial por Ciudad Reportada (`n = 93`, Corte `2026-02-02`)* |
| **Variables y Unidad** | Eje X: `ciudad_normalizada` (`Bogotá`, `Pereira`, `Cali`, `Medellín`, `Barranquilla`, `Bucaramanga`) · Eje Y: conteo de postulaciones (`postulaciones`, eje desde `0`) · `hovertemplate`: departamento, modalidad predominante, `n_filas_size`, `n_respondidas_count`, `tasa_entrevista_pct` (`%`), `tasa_contratacion_pct` (`%`), `salario_esp_mediana` (`COP`) y `tiempo_resp_media` (`días`). |
| **Denominador, Corte y Exclusiones** | Universo `n = 93` postulaciones válidas (`suma de las 6 ciudades = 17 + 16 + 16 + 15 + 15 + 14 = 93`), corte `2026-02-02`, excluidas `4` filas de `cuarentena_issue_05`. |
| **Control de sesgos y Accesibilidad (`UX-002`)** | Eje Y anclado en `0`, etiquetas numéricas directas sobre cada barra (`textposition="outside"`), `hovertemplate` estructurado en lenguaje claro sin valores en notación científica y exportación sincronizada de [`fig03_indicadores_ciudad_accesible.csv`](../outputs/fig03_indicadores_ciudad_accesible.csv) con exactamente las mismas `6` filas y columnas para lectores de pantalla o consulta tabular sin JavaScript. |
| **Texto alternativo (`alt text`)** | *Gráfico interactivo de barras agrupadas por ciudad al corte 2026-02-02 sobre n=93 postulaciones válidas (4 en cuarentena excluidas), respaldado por fig03_indicadores_ciudad_accesible.csv. Postulaciones totales y avance a entrevista/contratación por ciudad: Bogotá 17 postulaciones y 7 en entrevista/contratadas (41,18%, salario mediano 2.151.971 COP); Pereira 16 y 7 (43,75%, 1.883.850 COP); Cali 16 y 7 (43,75%, 2.025.630,50 COP); Medellín 15 y 7 (46,67%, 1.869.998 COP); Barranquilla 15 y 5 (33,33%, 1.794.093 COP); Bucaramanga 14 y 4 (28,57%, 2.214.090 COP).* |
| **Advertencia de lectura no causal** | Las variaciones por ciudad (`28,57%` en Bucaramanga a `46,67%` en Medellín) corresponden a tamaños de muestra de `14` a `17` postulaciones donde cada ciudad concentra una modalidad predominante distinta, por lo que no permiten ranquear causalmente la empleabilidad territorial. |

---

## 3. Comparación Antes/Después de Sesgo Visual (`CA-ISS-13-03` / `CP-053B`)

El archivo [`outputs/fig04_comparativa_sesgo_eje_truncado.png`](../outputs/fig04_comparativa_sesgo_eje_truncado.png) contrasta dos representaciones del mismo indicador (`KPI-YEB-01`: tasa de avance a entrevista o contratación por modalidad: `Híbrido 38,71%`, `Presencial 40,00%`, `Remoto 40,62%`):

| Dimensión evaluada | Antes (Con sesgo visual — Incorrecto) | Después (Corregido y accesible — Correcto) |
| :-- | :-- | :-- |
| **Escala del eje numérico** | Eje Y truncado en `[38,0%, 41,0%]`: la barra de `Remoto` (`40,62%`) aparenta ser **3,7 veces más alta** que la de `Híbrido` (`38,71%`), fabricando una falsa brecha crítica donde solo hay `1,91` puntos porcentuales de diferencia. | Eje Y completo iniciando en `0%` (`[0%, 50%]`): las longitudes de las barras guardan proporción real con los datos (`38,71%`, `40,00%` y `40,62%`), mostrando estabilidad entre las tres modalidades. |
| **Codificación visual y color** | Depende únicamente de colores saturados (rojo/amarillo/verde tipo semáforo) sin etiquetas ni patrones. | Paleta Okabe-Ito diferenciable en monocromo + tramas geométricas (`hatch`) + etiquetas directas `ax.bar_label` con porcentaje y fracción (`num/den`). |
| **Contexto metodológico** | Omite tamaño de muestra `n`, fecha de corte y registros excluidos. | Declara en título y nota al pie: `n = 93` (`Híbrido n=31`, `Presencial n=30`, `Remoto n=32`), corte `2026-02-02` y `4` exclusiones de cuarentena `P1`. |

- **Texto alternativo (`alt text` de `FIG-YEB-04`):** *Comparación lado a lado de sesgo por eje truncado sobre la tasa de avance a entrevista/contratación por modalidad (n=93, corte 2026-02-02). A la izquierda, un eje truncado entre 38% y 41% distorsiona visualmente las tasas de Híbrido (38,71%), Presencial (40,00%) y Remoto (40,62%) haciendo parecer a Remoto casi cuatro veces mayor que Híbrido. A la derecha, la escala completa desde 0% con etiquetas directas (12/31, 12/30 y 13/32) y tramas accesibles demuestra que las tres modalidades tienen tasas prácticamente equivalentes alrededor del 39,8%.*

---

## 4. Microinforme de Storytelling en Dos Voces (`CA-ISS-13-04` / `CP-053C`)

> **Longitud verificada automáticamente en `13_visualizacion_storytelling_yeb.py`:** `244` palabras (dentro del rango exigido de **200 a 300 palabras**).

**Voz 1 — Lectura técnica (Equipo de Datos e Ingeniería):**  
- **Hallazgo:** Al corte `2026-02-02`, el universo analizable (`n=93`, excluidos `4` registros en cuarentena `P1`) presenta una conversión global a entrevista o contratación del `39,78%` (`37/93`), pero concentra un cuello de botella operativo en las postulaciones activas: `34` de las `38` solicitudes en `submitted` o `under_review` (`89,47%`) superan el umbral del percentil 90 de respuesta (`7` días) y caen en `P2 - Postulación desactualizada`, mientras las `55` respondidas mantienen una mediana de `4,0` días (`IQR` acotado entre `2` y `6` días).  
- **Evidencia:** `FIG-YEB-01` confirma la cuadratura del embudo (`20+18+17+20+18=93`) y `FIG-YEB-02` publica medianas por modalidad y cohorte únicamente para grupos con `n ≥ 5`.
- **Limitación:** Los conteos por subgrupo ciudad-modalidad incluyen `9` celdas vacías (`NaN`) y `3` celdas unitarias (`n=1`), por lo que las diferencias observadas son descriptivas y no prueban relaciones causales.  
- **Acción propuesta:** Integrar en `Modules/Dashboard` una alerta preventiva cuando `dias_sin_actualizar > 7` en estados activos y exigir revisión humana de los `4` casos `P1`.

**Voz 2 — Explicación ejecutiva no técnica (Administrador del Portal YEB):**  
- **Hallazgo y Evidencia:** Cuatro de cada diez postulaciones válidas (`39,78%`) logran entrevista o contratación y, cuando las empresas responden, suelen hacerlo en unos `4` días; sin embargo, `34` jóvenes que siguen esperando respuesta llevan más de una semana sin movimiento.  
- **Limitación:** Estos números son una fotografía del periodo y no indican qué empresa o ciudad sea mejor, pues varias combinaciones tienen muy pocos casos.  
- **Acción propuesta:** Priorizar hoy el recordatorio a empresas con esas `34` postulaciones estancadas y revisar manualmente los documentos legales de menores y los `4` perfiles en cuarentena antes de autorizar cualquier entrevista.
