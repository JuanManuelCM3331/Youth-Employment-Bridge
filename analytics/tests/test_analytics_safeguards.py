from __future__ import annotations

import importlib.util
from pathlib import Path

import pandas as pd
import pytest
import requests

ANALYTICS_ROOT = Path(__file__).resolve().parents[1]


def load_script(name: str, filename: str):
    script_path = ANALYTICS_ROOT / "scripts" / filename
    spec = importlib.util.spec_from_file_location(name, script_path)
    if spec is None or spec.loader is None:
        raise ImportError(f"No se pudo cargar {script_path}")
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


def test_temporal_ingest_regenerates_current_data_in_staging(tmp_path):
    module = load_script("series_temporales", "17_series_temporales_yeb.py")
    root = tmp_path / "analytics"
    staging = root / "data" / "staging"
    staging.mkdir(parents=True)
    cached = staging / "yeb_ingesta_temporal_auditoria.csv"
    cached.write_text("stale data\n", encoding="utf-8")

    longitudinal = pd.DataFrame(
        [
            {
                "applied_at": "2026-01-03",
                "application_id": "APP-CURRENT",
                "candidate_hash": "CAND-CURRENT",
                "job_id": "JOB-001",
                "periodo": "2026-A",
            }
        ]
    )
    events = pd.DataFrame(
        [
            {
                "event_timestamp": "2026-01-03 10:00:00",
                "application_id": "APP-CURRENT",
                "event_id": "EVT-CURRENT",
            }
        ]
    )

    ingesta, path = module.generar_o_cargar_ingesta_temporal(root, longitudinal, events)

    assert path == cached
    assert "stale data" not in path.read_text(encoding="utf-8")
    assert {"APP-CURRENT", "EVT-CURRENT"}.issubset(set(ingesta["entity_id"]))
    assert not (root / "data" / "raw" / path.name).exists()


def test_fig02_only_exports_aggregates_for_groups_of_at_least_five(tmp_path):
    module = load_script("visualizacion", "13_visualizacion_storytelling_yeb.py")
    rows = []
    for index in range(5):
        rows.append(
            {
                "application_id": f"APP-{index}",
                "candidate_hash": f"CAND-{index}",
                "modality": "Remoto",
                "grupo_etario": "Menor protegido (16-17)",
                "tiempo_respuesta_dias": float(index + 1) if index < 4 else float("nan"),
                "expected_salary_cop": 1_000_000 + index,
            }
        )
    df = pd.DataFrame(rows)

    png_path, csv_path = module.generar_fig02_seaborn_agregado(df, "2026-02-02", tmp_path)
    export = pd.read_csv(csv_path)

    assert png_path.is_file()
    assert set(export.columns) == {"metrica", "modality", "grupo_etario", "n", "mediana"}
    assert (export["n"] >= 5).all()
    assert set(export["metrica"]) == {"aspiracion_salarial_millones_cop"}
    assert not {"application_id", "candidate_hash", "tiempo_respuesta_dias", "expected_salary_cop"} & set(export.columns)


def test_sena_api_failure_is_visible_when_using_cache(tmp_path, monkeypatch):
    module = load_script("integracion", "15_integracion_reestructuracion_yeb.py")
    external = tmp_path / "data" / "external"
    external.mkdir(parents=True)
    cache = external / "datos_abiertos_sena_28vu_5tx7_departamentos.csv"
    departments = [
        "BOGOTA D.C.",
        "ANTIOQUIA",
        "VALLE DEL CAUCA",
        "ATLANTICO",
        "SANTANDER",
        "RISARALDA",
    ]
    pd.DataFrame(
        [
            {
                "departamento_sena": department,
                "fichas_sena": 1,
                "total_aprendices_sena": 10,
                "total_jovenes_focalizados_sena": 2,
            }
            for department in departments
        ]
    ).to_csv(cache, index=False)
    yeb = pd.DataFrame(
        {
            "departamento": ["Bogotá D.C.", "Antioquia", "Valle del Cauca", "Atlántico", "Santander", "Risaralda"],
            "application_id": [f"APP-{index}" for index in range(6)],
            "status": ["submitted"] * 6,
            "expected_salary_cop": [1_000_000] * 6,
        }
    )

    def fail_request(*args, **kwargs):
        raise requests.Timeout("timeout de prueba")

    monkeypatch.setattr(module.requests, "get", fail_request)
    with pytest.warns(RuntimeWarning, match="se utilizará el archivo local"):
        result = module.consultar_datos_abiertos_sena(tmp_path, yeb)

    assert result["origen_consulta"] == "cache_local_versionado"
    assert "timeout de prueba" in result["fallback_reason"]


def test_sena_api_failure_without_cache_raises_actionable_error(tmp_path, monkeypatch):
    module = load_script("integracion_sin_cache", "15_integracion_reestructuracion_yeb.py")

    def fail_request(*args, **kwargs):
        raise requests.Timeout("timeout de prueba")

    monkeypatch.setattr(module.requests, "get", fail_request)
    with pytest.raises(RuntimeError, match="no hay una caché local utilizable"):
        module.consultar_datos_abiertos_sena(tmp_path, pd.DataFrame())
