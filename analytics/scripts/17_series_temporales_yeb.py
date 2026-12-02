#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Issue #17 [Data/TimeSeries]: Conversión robusta de fechas, agregación por frecuencias
(resample), ventanas móviles (rolling), acumulados (cumsum) y métricas de variación
con control de denominadores en cero y regla de alerta doble en Youth Employment Bridge (YEB).

Criterios de Aceptación cubiertos:
  - CA-ISS-17-01: Parseo seguro con pd.to_datetime(..., errors="coerce") para formatos ISO
                  (%Y-%m-%d / %Y-%m-%d %H:%M:%S) y variantes regionales (%d/%m/%Y), más
                  auditoría explícita en outputs/auditoria_fechas_yeb.csv de fechas inválidas
                  (NaT) y fuera de la fecha de corte (2026-11-30), manteniendo la distinción
                  conceptual entre total de registros/eventos y entidades únicas.
  - CA-ISS-17-02: Enriquecimiento con componentes de calendario (.dt.year, .dt.month, .dt.day,
                  .dt.day_of_week/.dt.dayofweek, .dt.isocalendar().week y .dt.isocalendar().year)
                  con prueba de agrupamiento en cambio de año (2025-12-29..31 -> 2026-W01) y
                  filtrado estricto de la ventana temporal válida.
  - CA-ISS-17-03: Resampleo en frecuencias diaria ('D'), semanal cierre domingo ('W-SUN') y
                  mensual ('MS') con reconciliación exacta por assert:
                  serie_diaria.sum() == serie_semana.sum() == serie_mes.sum().
  - CA-ISS-17-04: Promedio móvil de 7 días (diario) y de 3 semanas/periodos mediante
                  rolling(window=3, min_periods=3).mean(), junto con crecimiento acumulado cumsum().
  - CA-ISS-17-05: Variación absoluta (.diff()), variación porcentual (.pct_change(fill_method=None)*100)
                  y reemplazo explícito de infinitos por NaN ante bases en cero o ausentes.
  - CA-ISS-17-06: Regla de alerta de cambios relevantes con umbral doble:
                  abs(variacion_pct) >= 40% Y abs(variacion_abs) >= 5, con lectura descriptiva
                  no causal documentada en docs/fichas_analisis_temporal_yeb.md.
  - CA-ISS-17-07: Exportación a outputs/yeb_series_temporales_semana9.csv y ejecución reproducible
                  del notebook notebooks/09_series_temporales_yeb.ipynb con rutas relativas.

Riesgos mitigados: NEG-013, TEC-021
Casos de prueba verificados: CP-057, CP-057B, CP-057C
"""

from __future__ import annotations

import hashlib
import os
import subprocess
import sys
from pathlib import Path


def _ensure_venv_interpreter() -> None:
    """Re-ejecuta automáticamente con el Python de analytics/.venv si se invoca desde el Python global."""
    venv_python = Path(__file__).resolve().parents[1] / ".venv" / "Scripts" / "python.exe"
    if venv_python.exists():
        current_exe = Path(sys.executable).resolve()
        target_exe = venv_python.resolve()
        if current_exe != target_exe and not os.environ.get("YEB_VENV_REDIRECTED"):
            env = os.environ.copy()
            env["YEB_VENV_REDIRECTED"] = "1"
            result = subprocess.run([str(target_exe), *sys.argv], env=env)
            raise SystemExit(result.returncode)


_ensure_venv_interpreter()

import numpy as np
import pandas as pd

FECHA_INICIO_ANALISIS = pd.Timestamp("2025-12-29")
FECHA_CORTE_ANALISIS = pd.Timestamp("2026-11-30")
UMBRAL_PCT_CAMBIO = 40.0
UMBRAL_ABS_CAMBIO = 5.0


def resolve_analytics_root() -> Path:
    analytics_root = Path(__file__).resolve().parent.parent
    for sub in ("data/raw", "data/processed", "outputs"):
        assert (analytics_root / sub).exists(), f"No se encontró analytics/{sub}/"
    return analytics_root


def sha256_archivo(ruta: Path) -> str:
    return hashlib.sha256(ruta.read_bytes()).hexdigest()


def cargar_fuentes_semana8(analytics_root: Path) -> dict[str, object]:
    """Carga en modo solo lectura las salidas integradas de Semana 8 y registra sus huellas SHA-256."""
    rutas = {
        "longitudinal": analytics_root / "outputs" / "yeb_longitudinal_2026A_2026B.csv",
        "integradas": analytics_root / "outputs" / "yeb_postulaciones_integradas_semana8.csv",
        "eventos": analytics_root / "data" / "raw" / "yeb_eventos_seguimiento.csv",
    }
    for nombre, p in rutas.items():
        assert p.exists(), f"Falta la fuente requerida de Semana 8 ({nombre}): {p}"

    huellas = {nombre: sha256_archivo(p) for nombre, p in rutas.items()}
    df_long = pd.read_csv(rutas["longitudinal"])
    df_int = pd.read_csv(rutas["integradas"])
    df_ev = pd.read_csv(rutas["eventos"])

    assert len(df_long) == 153, f"yeb_longitudinal_2026A_2026B.csv debe tener 153 filas, tiene {len(df_long)}"
    assert len(df_int) == 93, f"yeb_postulaciones_integradas_semana8.csv debe tener 93 filas, tiene {len(df_int)}"
    assert len(df_ev) == 426, f"yeb_eventos_seguimiento.csv debe tener 426 filas, tiene {len(df_ev)}"

    return {
        "rutas": rutas,
        "huellas": huellas,
        "df_longitudinal": df_long,
        "df_integradas": df_int,
        "df_eventos": df_ev,
    }


def generar_o_cargar_ingesta_temporal(
    analytics_root: Path,
    df_long: pd.DataFrame,
    df_ev: pd.DataFrame,
    force_regen: bool = False,
) -> tuple[pd.DataFrame, Path]:
    """
    Construye/lee el lote consolidado de ingesta temporal cruda (`yeb_ingesta_temporal_auditoria.csv`)
    que combina:
      - 153 postulaciones longitudinales de Semana 8 (mezclando formatos ISO %Y-%m-%d y regional %d/%m/%Y)
      - 426 eventos de seguimiento de Semana 8
      - 4 eventos de apertura/cambio de año (2025-12-29 a 2025-12-31 -> semana ISO 2026-W01)
      - 10 registros con anomalías temporales controladas para auditoría (5 inválidos NaT, 3 > 2026-11-30, 2 < 2025-12-29)
    """
    ruta = analytics_root / "data" / "raw" / "yeb_ingesta_temporal_auditoria.csv"
    if force_regen or not ruta.exists():
        rows: list[dict[str, object]] = []
        idx_reg = 1

        # 1. Las 153 postulaciones válidas de Semanas 5–8 (1/3 con variante regional %d/%m/%Y en fecha_registro)
        for i, row in enumerate(df_long.itertuples(index=False)):
            ts = pd.Timestamp(row.applied_at)
            fecha_iso = ts.strftime("%Y-%m-%d")
            fecha_reg = ts.strftime("%d/%m/%Y") if (i % 3 == 0) else fecha_iso
            # En 20 registros de 2026-B también llega created_at en formato regional %d/%m/%Y desde archivo legado
            created_str = ts.strftime("%d/%m/%Y") if (row.periodo == "2026-B" and i % 4 == 0) else fecha_iso
            rows.append(
                {
                    "record_id": f"TMP-ING-{idx_reg:04d}",
                    "source_type": "postulacion",
                    "entity_id": row.application_id,
                    "candidate_hash": row.candidate_hash,
                    "job_id": row.job_id,
                    "periodo": row.periodo,
                    "created_at": created_str,
                    "fecha_registro": fecha_reg,
                    "origen_extraccion": "yeb_longitudinal_2026A_2026B",
                }
            )
            idx_reg += 1

        # Mapa rápido de application_id -> (candidate_hash, job_id) para conservar trazabilidad de entidades únicas
        app_map = df_long.set_index("application_id")[["candidate_hash", "job_id"]].to_dict("index")

        # 2. Los 426 eventos de seguimiento de Semana 8
        for i, row in enumerate(df_ev.itertuples(index=False)):
            ts = pd.Timestamp(row.event_timestamp)
            created_str = ts.strftime("%Y-%m-%d %H:%M:%S")
            fecha_reg = ts.strftime("%d/%m/%Y") if (i % 4 == 0) else ts.strftime("%Y-%m-%d")
            meta = app_map.get(row.application_id, {"candidate_hash": "SIN_CAND", "job_id": "SIN_VAC"})
            rows.append(
                {
                    "record_id": f"TMP-ING-{idx_reg:04d}",
                    "source_type": "evento_seguimiento",
                    "entity_id": row.event_id,
                    "candidate_hash": meta["candidate_hash"],
                    "job_id": meta["job_id"],
                    "periodo": "2026-A",
                    "created_at": created_str,
                    "fecha_registro": fecha_reg,
                    "origen_extraccion": "yeb_eventos_seguimiento",
                }
            )
            idx_reg += 1

        # 3. 4 eventos válidos en cambio de año (2025-12-29 a 2025-12-31) dentro de la semana ISO 2026-W01
        eventos_cambio_anio = [
            ("EVT-PRE-0001", "CAND-HASH-0001", "JOB-2026-001", "2025-12-29 09:00:00", "29/12/2025"),
            ("EVT-PRE-0002", "CAND-HASH-0002", "JOB-2026-002", "2025-12-30 11:30:00", "30/12/2025"),
            ("EVT-PRE-0003", "CAND-HASH-0003", "JOB-2026-003", "2025-12-30 16:00:00", "2025-12-30"),
            ("EVT-PRE-0004", "CAND-HASH-0004", "JOB-2026-004", "2025-12-31 10:15:00", "31/12/2025"),
        ]
        for ev_id, cand, job, cr_str, fr_str in eventos_cambio_anio:
            rows.append(
                {
                    "record_id": f"TMP-ING-{idx_reg:04d}",
                    "source_type": "evento_seguimiento",
                    "entity_id": ev_id,
                    "candidate_hash": cand,
                    "job_id": job,
                    "periodo": "2026-A",
                    "created_at": cr_str,
                    "fecha_registro": fr_str,
                    "origen_extraccion": "yeb_eventos_apertura_anio",
                }
            )
            idx_reg += 1

        # 4. 10 registros con anomalías temporales controladas para auditoría estricta
        anomalias = [
            # 5 fechas inválidas/imposibles (coercionadas a NaT)
            ("postulacion", "APP-AUD-NAT-01", "CAND-AUD-01", "JOB-2026-001", "2026-A", "2026-02-30", "30/02/2026", "staging_excel_regional"),
            ("postulacion", "APP-AUD-NAT-02", "CAND-AUD-02", "JOB-2026-002", "2026-A", "2026-04-31", "31/04/2026", "staging_excel_regional"),
            ("evento_seguimiento", "EVT-AUD-NAT-03", "CAND-AUD-03", "JOB-2026-003", "2026-A", "2026-13-05", "05/13/2026", "staging_logs_portal"),
            ("postulacion", "APP-AUD-NAT-04", "CAND-AUD-04", "JOB-2026-004", "2026-A", "2026-02-29", "29/02/2026", "staging_excel_regional"),
            ("evento_seguimiento", "EVT-AUD-NAT-05", "CAND-AUD-05", "JOB-2026-005", "2026-B", "SIN_FECHA", "", "staging_logs_portal"),
            # 3 fechas posteriores a la fecha de corte fijada (2026-11-30)
            ("postulacion", "APP-AUD-FUT-01", "CAND-AUD-06", "JOB-2026-006", "2026-B", "2026-12-05", "05/12/2026", "staging_post_corte"),
            ("evento_seguimiento", "EVT-AUD-FUT-02", "CAND-AUD-07", "JOB-2026-007", "2026-B", "2026-12-18 14:20:00", "18/12/2026", "staging_post_corte"),
            ("postulacion", "APP-RAW-0044", "CAND-AUD-08", "JOB-2026-008", "2026-B", "2027-08-15", "15/08/2027", "herencia_calidad_semana3"),
            # 2 fechas previas a la ventana válida de operación (2025-12-29)
            ("postulacion", "APP-RAW-0041", "CAND-AUD-09", "JOB-2026-009", "2026-A", "2025-11-10", "10/11/2025", "herencia_calidad_semana3"),
            ("evento_seguimiento", "EVT-AUD-PRE-02", "CAND-AUD-10", "JOB-2026-010", "2026-A", "2025-10-15", "15/10/2025", "staging_historico"),
        ]
        for stype, eid, cand, job, per, cr_str, fr_str, orig in anomalias:
            rows.append(
                {
                    "record_id": f"TMP-ING-{idx_reg:04d}",
                    "source_type": stype,
                    "entity_id": eid,
                    "candidate_hash": cand,
                    "job_id": job,
                    "periodo": per,
                    "created_at": cr_str,
                    "fecha_registro": fr_str,
                    "origen_extraccion": orig,
                }
            )
            idx_reg += 1

        df_ingesta = pd.DataFrame(rows)
        df_ingesta.to_csv(ruta, index=False, encoding="utf-8", lineterminator="\n")

    df_ingesta = pd.read_csv(ruta, dtype=str, keep_default_na=False)
    return df_ingesta, ruta


def parsear_fecha_multiformato(serie: pd.Series) -> tuple[pd.Series, pd.Series]:
    """
    CA-ISS-17-01: Convierte cadenas de fecha especificando explícitamente formatos ISO
    (%Y-%m-%d %H:%M:%S, %Y-%m-%d) y variante regional (%d/%m/%Y) con errors="coerce",
    evitando inversiones ambiguas entre día y mes.
    """
    s = serie.astype("string").str.strip()
    dt_iso_ts = pd.to_datetime(s, format="%Y-%m-%d %H:%M:%S", errors="coerce")
    dt_iso_d = pd.to_datetime(s, format="%Y-%m-%d", errors="coerce")
    dt_reg = pd.to_datetime(s, format="%d/%m/%Y", errors="coerce")

    parsed = dt_iso_ts.fillna(dt_iso_d).fillna(dt_reg)

    formato = pd.Series("INVALIDA_NAT", index=serie.index, dtype="object")
    formato = formato.where(dt_iso_ts.isna(), "ISO_%Y-%m-%d_%H:%M:%S")
    formato = formato.where(dt_iso_ts.notna() | dt_iso_d.isna(), "ISO_%Y-%m-%d")
    formato = formato.where(dt_iso_ts.notna() | dt_iso_d.notna() | dt_reg.isna(), "REGIONAL_%d/%m/%Y")
    return parsed, formato


def auditar_y_enriquecer_fechas(df_ingesta: pd.DataFrame) -> dict[str, object]:
    """
    CA-ISS-17-01 y CA-ISS-17-02: Ejecuta parseo seguro de created_at y fecha_registro,
    clasifica anomalías (NaT, > fecha_corte, < fecha_inicio), extrae componentes de
    calendario (.dt.year, .dt.month, .dt.day, .dt.day_of_week, isocalendar) y valida
    agrupamiento correcto en cambio de año.
    """
    df = df_ingesta.copy()
    df["created_at_dt"], df["formato_created_at"] = parsear_fecha_multiformato(df["created_at"])
    df["fecha_registro_dt"], df["formato_fecha_registro"] = parsear_fecha_multiformato(df["fecha_registro"])

    # Fecha de análisis canónica: created_at_dt (o fecha_registro_dt si created_at fuera NaT pero fecha_registro válida)
    df["fecha_evento_dt"] = df["created_at_dt"].fillna(df["fecha_registro_dt"])
    df["fecha_dia"] = df["fecha_evento_dt"].dt.normalize()

    # Clasificación explícita de auditoría
    es_nat = df["created_at_dt"].isna() | df["fecha_registro_dt"].isna()
    es_post_corte = (~es_nat) & (df["fecha_dia"] > FECHA_CORTE_ANALISIS)
    es_pre_ventana = (~es_nat) & (df["fecha_dia"] < FECHA_INICIO_ANALISIS)

    df["estado_auditoria"] = np.select(
        [es_nat, es_post_corte, es_pre_ventana],
        ["EXCLUIDA_FECHA_INVALIDA_NAT", "EXCLUIDA_POSTERIOR_AL_CORTE", "EXCLUIDA_PREVIA_A_VENTANA"],
        default="VALIDA_EN_VENTANA",
    )
    df["incluido_en_serie"] = df["estado_auditoria"].eq("VALIDA_EN_VENTANA")

    # Verificar que en los registros válidos nunca hubo discrepancia de día entre created_at y fecha_registro
    validos = df.loc[df["incluido_en_serie"]].copy()
    assert (validos["created_at_dt"].dt.normalize() == validos["fecha_registro_dt"].dt.normalize()).all(), (
        "Discrepancia detectada entre created_at y fecha_registro tras parseo multiformato"
    )
    # Verificar que "04/01/2026" (regional %d/%m/%Y) se interpretó como 4 de enero y no 1 de abril
    reg_0401 = validos.loc[validos["fecha_registro"] == "04/01/2026", "fecha_registro_dt"]
    assert len(reg_0401) >= 1 and (reg_0401.dt.month == 1).all() and (reg_0401.dt.day == 4).all()

    # Enriquecimiento con componentes de calendario (CA-ISS-17-02)
    iso = validos["fecha_evento_dt"].dt.isocalendar()
    validos["anio_calendario"] = validos["fecha_evento_dt"].dt.year.astype(int)
    validos["mes"] = validos["fecha_evento_dt"].dt.month.astype(int)
    validos["dia"] = validos["fecha_evento_dt"].dt.day.astype(int)
    validos["dia_semana_num"] = validos["fecha_evento_dt"].dt.day_of_week.astype(int)  # 0=Lunes .. 6=Domingo (equiv. .dt.dayofweek)
    validos["iso_anio"] = iso["year"].astype(int)
    validos["iso_semana"] = iso["week"].astype(int)
    validos["clave_iso_semana"] = (
        validos["iso_anio"].astype(str) + "-W" + validos["iso_semana"].astype(str).str.zfill(2)
    )

    # Verificación explícita del bug de cambio de año en eventos (2025-12-29..31 vs 2026-01-04)
    ev_validos = validos.loc[validos["source_type"] == "evento_seguimiento"].copy()
    post_validos = validos.loc[validos["source_type"] == "postulacion"].copy()

    cambio_anio = ev_validos.loc[ev_validos["anio_calendario"] != ev_validos["iso_anio"]]
    assert len(cambio_anio) == 4, f"Se esperaban 4 eventos en cambio de año (2025-12-29..31), hay {len(cambio_anio)}"
    assert (cambio_anio["anio_calendario"] == 2025).all()
    assert (cambio_anio["clave_iso_semana"] == "2026-W01").all()

    # Comparar agrupación ingenua (anio_calendario, iso_semana) vs correcta (iso_anio, iso_semana)
    grupos_ingenuos = ev_validos.groupby(["anio_calendario", "iso_semana"]).size()
    grupos_iso = ev_validos.groupby(["iso_anio", "iso_semana"]).size()
    assert int(grupos_ingenuos.loc[(2025, 1)]) == 4 and int(grupos_ingenuos.loc[(2026, 1)]) == 8
    assert int(grupos_iso.loc[(2026, 1)]) == 12, "La semana ISO 2026-W01 debe unificar los 12 eventos (4 + 8)"

    # Auditoría de filas rechazadas
    df_anomalias = df.loc[~df["incluido_en_serie"]].copy()
    assert len(df_anomalias) == 10
    assert int((df_anomalias["estado_auditoria"] == "EXCLUIDA_FECHA_INVALIDA_NAT").sum()) == 5
    assert int((df_anomalias["estado_auditoria"] == "EXCLUIDA_POSTERIOR_AL_CORTE").sum()) == 3
    assert int((df_anomalias["estado_auditoria"] == "EXCLUIDA_PREVIA_A_VENTANA").sum()) == 2

    resumen_auditoria = {
        "total_registros_ingesta": int(len(df)),
        "total_validos_en_ventana": int(len(validos)),
        "postulaciones_validas": int(len(post_validos)),
        "postulaciones_candidatos_unicos": int(post_validos["candidate_hash"].nunique()),
        "postulaciones_vacantes_unicas": int(post_validos["job_id"].nunique()),
        "eventos_validos": int(len(ev_validos)),
        "eventos_entidades_unicas_candidato": int(ev_validos["candidate_hash"].nunique()),
        "eventos_vacantes_unicas": int(ev_validos["job_id"].nunique()),
        "excluidas_nat_invalidas": 5,
        "excluidas_post_corte_2026_11_30": 3,
        "excluidas_pre_ventana_2025_12_29": 2,
        "parseadas_formato_regional_fecha_registro": int((validos["formato_fecha_registro"] == "REGIONAL_%d/%m/%Y").sum()),
        "parseadas_formato_regional_created_at": int((validos["formato_created_at"] == "REGIONAL_%d/%m/%Y").sum()),
    }

    return {
        "df_completo": df,
        "df_validos": validos,
        "post_validos": post_validos,
        "ev_validos": ev_validos,
        "df_anomalias": df_anomalias,
        "resumen_auditoria": resumen_auditoria,
        "grupos_ingenuos_2025_2026": {str(k): int(v) for k, v in grupos_ingenuos.items()},
        "grupos_iso_correctos": {str(k): int(v) for k, v in grupos_iso.items()},
    }


def construir_tabla_frecuencia(
    df_sub: pd.DataFrame,
    serie_nombre: str,
    frecuencia: str,
    col_entidad_unica: str,
) -> pd.DataFrame:
    """
    CA-ISS-17-03 a CA-ISS-17-06: Resamplea una serie con índice datetime por frecuencia
    ('D', 'W-SUN', 'MS'), calcula entidades únicas por periodo, acumulados cumsum(),
    promedios móviles rolling(window=3, min_periods=3) y rolling(window=7, min_periods=7)
    en diaria, diff(), pct_change(fill_method=None)*100 con saneamiento inf -> NaN y
    alertas de cambio relevante con umbral doble (|pct| >= 40% Y |diff| >= 5).
    """
    indexed = df_sub.set_index("fecha_evento_dt").sort_index()
    resampler = indexed.resample(frecuencia)

    conteo = resampler["entity_id"].size()
    entidades_unicas = resampler[col_entidad_unica].nunique()
    vacantes_unicas = resampler["job_id"].nunique()

    iso_idx = conteo.index.to_series().dt.isocalendar()
    acumulado = conteo.cumsum()
    rolling_3p = conteo.rolling(window=3, min_periods=3).mean()
    rolling_7d = conteo.rolling(window=7, min_periods=7).mean() if frecuencia == "D" else pd.Series(np.nan, index=conteo.index)

    diff_abs = conteo.diff()
    pct_raw = conteo.pct_change(fill_method=None) * 100.0
    tenia_inf = np.isinf(pct_raw)
    pct_limpio = pct_raw.replace([np.inf, -np.inf], np.nan)

    alerta = (pct_limpio.abs() >= UMBRAL_PCT_CAMBIO) & (diff_abs.abs() >= UMBRAL_ABS_CAMBIO)
    tipo_alerta = np.select(
        [alerta & (diff_abs > 0), alerta & (diff_abs < 0)],
        ["Pico relevante", "Caída relevante"],
        default="Sin alerta",
    )

    tabla = pd.DataFrame(
        {
            "serie": serie_nombre,
            "frecuencia": frecuencia,
            "fecha_periodo": conteo.index.strftime("%Y-%m-%d"),
            "iso_anio": iso_idx["year"].to_numpy(dtype=int),
            "iso_semana": iso_idx["week"].to_numpy(dtype=int),
            "conteo_registros": conteo.to_numpy(dtype=int),
            "entidades_unicas_candidato": entidades_unicas.to_numpy(dtype=int),
            "vacantes_unicas": vacantes_unicas.to_numpy(dtype=int),
            "acumulado_cumsum": acumulado.to_numpy(dtype=int),
            "promedio_movil_3p": np.round(rolling_3p.to_numpy(dtype=float), 2),
            "promedio_movil_7d": np.round(rolling_7d.to_numpy(dtype=float), 2),
            "variacion_abs_diff": diff_abs.to_numpy(dtype=float),
            "variacion_pct_raw_tenia_inf": tenia_inf.to_numpy(dtype=bool),
            "variacion_pct_limpia": np.round(pct_limpio.to_numpy(dtype=float), 2),
            "alerta_cambio_relevante": alerta.to_numpy(dtype=bool),
            "tipo_alerta": tipo_alerta,
        }
    )

    # Verificar que no queden valores inf/-inf en variacion_pct_limpia
    assert not np.isinf(tabla["variacion_pct_limpia"].dropna()).any(), "Quedaron infinitos en variacion_pct_limpia"
    return tabla


def construir_series_temporales_consolidadas(post_validos: pd.DataFrame, ev_validos: pd.DataFrame) -> dict[str, object]:
    """Construye y reconcilia las series 'D', 'W-SUN' y 'MS' para postulaciones (n=153) y eventos (n=430)."""
    tablas: dict[tuple[str, str], pd.DataFrame] = {}
    for serie_nombre, df_sub in (("postulaciones", post_validos), ("eventos", ev_validos)):
        for freq in ("D", "W-SUN", "MS"):
            tablas[(serie_nombre, freq)] = construir_tabla_frecuencia(df_sub, serie_nombre, freq, "candidate_hash")

    # CA-ISS-17-03: Reconciliación exacta de totales entre las 3 frecuencias con assert
    post_d = tablas[("postulaciones", "D")]["conteo_registros"]
    post_w = tablas[("postulaciones", "W-SUN")]["conteo_registros"]
    post_m = tablas[("postulaciones", "MS")]["conteo_registros"]
    assert int(post_d.sum()) == int(post_w.sum()) == int(post_m.sum()) == 153

    ev_d = tablas[("eventos", "D")]["conteo_registros"]
    ev_w = tablas[("eventos", "W-SUN")]["conteo_registros"]
    ev_m = tablas[("eventos", "MS")]["conteo_registros"]
    assert int(ev_d.sum()) == int(ev_w.sum()) == int(ev_m.sum()) == 430

    # Validar valores acumulados finales
    assert int(tablas[("postulaciones", "W-SUN")]["acumulado_cumsum"].iloc[-1]) == 153
    assert int(tablas[("eventos", "W-SUN")]["acumulado_cumsum"].iloc[-1]) == 430

    consolidado = pd.concat(list(tablas.values()), ignore_index=True)
    alertas = consolidado.loc[consolidado["alerta_cambio_relevante"]].copy().reset_index(drop=True)

    return {
        "tablas": tablas,
        "consolidado": consolidado,
        "alertas": alertas,
    }


def verificar_fichas_temporal_doc(analytics_root: Path) -> list[Path]:
    """Verifica la existencia y completitud de docs/fichas_analisis_temporal_yeb.md."""
    candidatos = [
        analytics_root / "docs" / "fichas_analisis_temporal_yeb.md",
        analytics_root / "docs - analisis" / "fichas_analisis_temporal_yeb.md",
    ]
    existentes = [p for p in candidatos if p.exists() and p.is_file()]
    assert len(existentes) >= 1, "Falta docs/fichas_analisis_temporal_yeb.md"

    marcadores = [
        "2026-11-30",
        "NaT",
        "W-SUN",
        "isocalendar",
        "rolling",
        "cumsum",
        "pct_change",
        "40%",
        "no causal",
        "yeb_series_temporales_semana9.csv",
        "auditoria_fechas_yeb.csv",
    ]
    for p in existentes:
        text = p.read_text(encoding="utf-8")
        for m in marcadores:
            assert m in text, f"Falta marcador '{m}' en {p.relative_to(analytics_root)}"
    return existentes


def ejecutar_flujo_completo(analytics_root: Path | None = None, verify_docs: bool = True) -> dict[str, object]:
    """Ejecuta de principio a fin el Issue #17 y exporta auditoria_fechas_yeb.csv y yeb_series_temporales_semana9.csv."""
    root = analytics_root or resolve_analytics_root()
    outputs_dir = root / "outputs"

    fuentes = cargar_fuentes_semana8(root)
    df_ingesta, ruta_ingesta = generar_o_cargar_ingesta_temporal(
        root, fuentes["df_longitudinal"], fuentes["df_eventos"]
    )
    audit = auditar_y_enriquecer_fechas(df_ingesta)
    series = construir_series_temporales_consolidadas(audit["post_validos"], audit["ev_validos"])

    # Exportar auditoría de fechas (registros rechazados + métricas de conteo vs entidades únicas)
    cols_aud = [
        "record_id",
        "source_type",
        "entity_id",
        "candidate_hash",
        "job_id",
        "periodo",
        "created_at",
        "fecha_registro",
        "formato_created_at",
        "formato_fecha_registro",
        "fecha_evento_dt",
        "estado_auditoria",
        "incluido_en_serie",
        "origen_extraccion",
    ]
    ruta_auditoria = outputs_dir / "auditoria_fechas_yeb.csv"
    df_aud_export = audit["df_anomalias"][cols_aud].copy()
    df_aud_export["fecha_evento_dt"] = df_aud_export["fecha_evento_dt"].dt.strftime("%Y-%m-%d").fillna("NaT")
    df_aud_export.to_csv(ruta_auditoria, index=False, encoding="utf-8", lineterminator="\n")

    # Exportar series temporales consolidadas
    ruta_series = outputs_dir / "yeb_series_temporales_semana9.csv"
    series["consolidado"].to_csv(ruta_series, index=False, encoding="utf-8", lineterminator="\n")

    # Re-verificar inmutabilidad de las fuentes de Semana 8
    for nombre, ruta_f in fuentes["rutas"].items():
        assert sha256_archivo(ruta_f) == fuentes["huellas"][nombre], (
            f"La fuente Semana 8 ({nombre}) fue alterada indebidamente"
        )

    docs = verificar_fichas_temporal_doc(root) if verify_docs else []

    return {
        "huellas_semana8": fuentes["huellas"],
        "ruta_ingesta": ruta_ingesta,
        "ruta_auditoria": ruta_auditoria,
        "ruta_series": ruta_series,
        "audit": audit,
        "series": series,
        "docs_verificados": docs,
    }


def main() -> int:
    res = ejecutar_flujo_completo(verify_docs=True)
    ra = res["audit"]["resumen_auditoria"]
    tablas = res["series"]["tablas"]
    alertas = res["series"]["alertas"]

    print("=" * 84)
    print("ISSUE #17 [Data/TimeSeries]: AUDITORÍA TEMPORAL, RESAMPLE, ROLLING Y VARIACIONES")
    print("=" * 84)
    print(
        f"  [OK] Ingesta auditada (SHA-256 S8 intactos) : {ra['total_registros_ingesta']} registros -> "
        f"{ra['total_validos_en_ventana']} válidos ({ra['postulaciones_validas']} postulaciones + "
        f"{ra['eventos_validos']} eventos)"
    )
    print(
        f"  [OK] Anomalías excluidas en auditoría        : {ra['excluidas_nat_invalidas']} NaT inválidas, "
        f"{ra['excluidas_post_corte_2026_11_30']} > {FECHA_CORTE_ANALISIS.date()}, "
        f"{ra['excluidas_pre_ventana_2025_12_29']} < {FECHA_INICIO_ANALISIS.date()}"
    )
    print(
        f"  [OK] Distinción eventos vs entidades únicas  : postulaciones={ra['postulaciones_validas']} "
        f"(candidatos únicos={ra['postulaciones_candidatos_unicos']}, vacantes={ra['postulaciones_vacantes_unicas']}) | "
        f"eventos={ra['eventos_validos']}"
    )
    print(
        f"  [OK] Agrupamiento ISO cambio de año 2026-W01 : 4 eventos 2025-12-29..31 + 8 eventos 2026-01-04 = "
        f"{res['audit']['grupos_iso_correctos']['(2026, 1)']} unificados"
    )
    print(
        "  [OK] Reconciliación resample D == W-SUN == MS: "
        f"postulaciones={int(tablas[('postulaciones', 'D')]['conteo_registros'].sum())} | "
        f"eventos={int(tablas[('eventos', 'D')]['conteo_registros'].sum())}"
    )
    inf_reemplazados = int(res["series"]["consolidado"]["variacion_pct_raw_tenia_inf"].sum())
    print(
        f"  [OK] Control inf -> NaN y alertas dobles     : {inf_reemplazados} infinitos sanitizados a NaN | "
        f"{len(alertas)} alertas relevantes (|pct|>={UMBRAL_PCT_CAMBIO:.0f}% & |diff|>={UMBRAL_ABS_CAMBIO:.0f})"
    )
    print(f"  [OK] Salida auditoría exportada              : {res['ruta_auditoria'].as_posix()}")
    print(f"  [OK] Salida series temporales exportada      : {res['ruta_series'].as_posix()}")
    for d in res["docs_verificados"]:
        print(f"  [OK] Ficha temporal verificada               : {d.as_posix()}")
    print("=" * 84)
    print("RESULTADO GLOBAL ISSUE #17: TODOS LOS CRITERIOS Y PRUEBAS (CP-057, CP-057B, CP-057C) PASAN")
    print("=" * 84)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
