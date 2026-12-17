"""Comprobaciones de solo lectura de los artefactos YEB, sin servidor MongoDB."""

import csv
import gzip
import hashlib
import json
from datetime import datetime, timezone
from pathlib import Path
from zipfile import ZipFile

import pytest
from bson import BSON, json_util
from packaging.requirements import Requirement
from packaging.utils import canonicalize_name


ROOT = Path(__file__).resolve().parents[1]
RECOVERY = ROOT / "outputs" / "recuperacion_s09"


def test_windows_lock_covers_direct_requirements():
    def packages(filename):
        for line in (ROOT / filename).read_text(encoding="utf-8").splitlines():
            spec = line.partition("#")[0].strip()
            if spec:
                yield Requirement(spec)

    pins = {}
    for dep in packages("requirements-win-py314.lock"):
        name = canonicalize_name(dep.name)
        assert name not in pins
        (pin,) = dep.specifier
        assert pin.operator == "==" and "*" not in pin.version
        pins[name] = pin.version
    for dep in packages("requirements.txt"):
        assert pins[canonicalize_name(dep.name)] in dep.specifier, dep.name


@pytest.mark.parametrize("name", ["candidatos", "postulaciones", "vacantes"])
def test_canonical_ejson_preserves_bson_types(name):
    """TEC-015. Compara también los bytes para distinguir Int32 de Int64."""
    path = ROOT / "data" / "seeds" / f"{name}.ejson"
    docs = json_util.loads(path.read_text(encoding="utf-8"))
    assert docs
    canonical = json_util.dumps(docs, json_options=json_util.CANONICAL_JSON_OPTIONS)
    for tag in ("$numberInt", "$numberDecimal", "$date", "$oid"):
        assert f'"{tag}":' in canonical
    restored = json_util.loads(canonical)
    for original, decoded in zip(docs, restored, strict=True):
        assert BSON.encode(original) == BSON.encode(decoded)


@pytest.fixture(scope="module")
def manifest():
    data = json.loads((RECOVERY / "manifiesto.json").read_text(encoding="utf-8"))
    assert data["ensayo_sintetico"] is True
    assert data["diferencias"] == 0
    assert data["inventario_origen"] == data["inventario_destino"]
    return data


def test_recovery_archive_matches_manifest(manifest):
    archive = RECOVERY / "entrevistas_bson.zip"
    checksum = hashlib.sha256(archive.read_bytes()).hexdigest()
    assert checksum == manifest["sha256"]
    assert checksum in (ROOT / "docs" / "acta_recuperacion_yeb.md").read_text(encoding="utf-8")

    expected = ["entrevistas.archive", "franjas_entrevista.archive", "operaciones.archive"]
    with ZipFile(archive) as bundle:
        assert sorted(bundle.namelist()) == expected
        for name in expected:
            # La lectura completa valida el CRC tanto del ZIP como de cada gzip.
            assert gzip.decompress(bundle.read(name))


def test_agenda_matches_export_contract(manifest):
    agenda = RECOVERY / "agenda.csv"
    assert hashlib.sha256(agenda.read_bytes()).hexdigest() == manifest["sha256_csv"]
    with agenda.open(encoding="utf-8", newline="") as stream:
        reader = csv.DictReader(stream)
        assert reader.fieldnames == ["inicio_utc", "estado", "version_cupo"]
        rows = list(reader)
    assert len(rows) == manifest["inventario_destino"]["entrevistas_agendadas"]["documentos"]
    for row in rows:
        assert None not in row
        instant = datetime.fromisoformat(row["inicio_utc"])
        assert instant.tzinfo == timezone.utc
        assert instant.isoformat(timespec="milliseconds").replace("+00:00", "Z") == row["inicio_utc"]
        assert row["estado"] in {"confirmada", "cancelada"}
        assert 1 <= int(row["version_cupo"]) < 2**31
