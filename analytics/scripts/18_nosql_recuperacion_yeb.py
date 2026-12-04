"""Issue 18. Congelar, respaldar, restaurar y verificar la agenda de entrevistas."""
import argparse
import csv
import hashlib
import json
import os
import secrets
import shutil
import subprocess
import sys
import time
from contextlib import ExitStack
from datetime import datetime, timedelta, timezone
from pathlib import Path
from tempfile import TemporaryDirectory, mkdtemp
from zipfile import ZipFile

from bson.codec_options import CodecOptions
from bson.raw_bson import RawBSONDocument
from pymongo import MongoClient
from pymongo.errors import OperationFailure

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from services.interview_scheduling_service import (
    COL_SLOTS, COL_INTERVIEWS, COL_OPERATIONS, InterviewSchedulingRepository,
    InterviewSchedulingService, CreateSlotRequest, ReserveSlotRequest, CancelInterviewRequest,
)

NAMES = {COL_SLOTS: "cupos_horario", COL_INTERVIEWS: "entrevistas_agendadas",
         COL_OPERATIONS: "operaciones_audit"}
DEST = "yeb_interview_restored"
SOURCES = ("yeb_interviews", "yeb_analytics_p05")
APP, READER, ADMIN = "yeb_app_service", "yeb_analytics_reader", "yeb_admin_db"
ROLES = {APP: "readWrite", READER: "read", ADMIN: "dbOwner"}
ZIP = "entrevistas_bson.zip"
UTC = timezone.utc


def require(ok, message):
    if not ok:
        raise ValueError(message)


class RestoredRepository(InterviewSchedulingRepository):
    """El servicio S08 usa estos nombres después del cambio de namespace de mongorestore."""
    @property
    def slots(self):
        return self.db[NAMES[COL_SLOTS]]

    @property
    def interviews(self):
        return self.db[NAMES[COL_INTERVIEWS]]

    @property
    def operations(self):
        return self.db[NAMES[COL_OPERATIONS]]


def fixture(client, source):
    db = client[source]
    require(not db.list_collection_names(), "El ensayo requiere un origen vacío")
    service = InterviewSchedulingService(client, InterviewSchedulingRepository(db))
    start = datetime.now(UTC) + timedelta(days=1)
    service.create_slot(CreateSlotRequest("SLOT-CANCEL-01", "JOB-2026-001", "Empresa de práctica",
                                          start, start + timedelta(minutes=30)))
    for suffix in ("01", "02"):
        req = ReserveSlotRequest("SLOT-CANCEL-01", f"APP-CAN-{suffix}", f"CAND-CAN-{suffix}",
                                 "JOB-2026-001", f"OP-RES-CAN-{suffix}")
        booking = service.reserve_slot_transactional(req)
        require(service.reserve_slot_transactional(req) == dict(booking, idempotent_replay=True),
                "Falló el reintento de la reserva S08")
        if suffix == "01":
            cancel = CancelInterviewRequest(booking["interview_id"], "OP-CAN-OK-01")
            result = service.cancel_interview_transactional(cancel)
            require(service.cancel_interview_transactional(cancel) == dict(result, idempotent_replay=True),
                    "Falló el reintento de la cancelación S08")


def connect(stack, endpoint, user, password):
    return stack.enter_context(MongoClient(endpoint, username=user, password=password,
                                           authSource="admin", tz_aware=True, serverSelectionTimeoutMS=5000))


def provision(stack, root, endpoint, source, passwords):
    clients = {}
    for user, role in ROLES.items():
        roles = [{"role": role, "db": db} for db in (source, DEST)]
        if not root.admin.command("usersInfo", user)["users"]:
            root.admin.command("createUser", user, pwd=passwords[user], roles=roles)
        client = connect(stack, endpoint, user, passwords[user])
        info = client.admin.command("connectionStatus")["authInfo"]
        require(info["authenticatedUsers"] == [{"user": user, "db": "admin"}]
                and sorted(info["authenticatedUserRoles"], key=lambda r: r["db"])
                == sorted(roles, key=lambda r: r["db"]), f"Identidad o roles incorrectos: {user}")
        clients[user] = client
    return clients


def denial(collection):
    collection.find_one({})
    try:
        collection.update_one({"_id": {"$exists": False}}, {"$set": {"probe": True}})
    except OperationFailure as exc:
        if exc.code == 13:
            return 13
        raise
    raise ValueError("MongoDB permitió escribir con el lector")


def inventory(db, mapping):
    result = {}
    for physical, logical in mapping.items():
        coll = db[physical]
        digest = hashlib.sha256()
        raw = coll.with_options(codec_options=CodecOptions(document_class=RawBSONDocument))
        for doc in raw.find().sort("_id", 1):
            digest.update(doc.raw)
        result[logical] = {"documentos": coll.count_documents({}), "sha256_bson": digest.hexdigest()}
    return result


def file_hash(path):
    with path.open("rb") as stream:
        return hashlib.file_digest(stream, "sha256").hexdigest()


class DatabaseTools:
    def __init__(self, container, work, endpoint, passwords):
        self.container = container
        self.work = work
        self.uri = "mongodb://127.0.0.1:27017/?directConnection=true" if container else endpoint
        self.passwords = passwords

    def call(self, program, user, physical, options):
        base = "/work" if self.container else str(self.work)
        config = self.work / "tools.json"
        config.write_text(json.dumps({"password": self.passwords[user]}), encoding="utf-8")
        prefix = ["docker", "exec", self.container] if self.container else []
        try:
            subprocess.run(prefix + [program, "--uri", self.uri, "--username", user,
                           "--authenticationDatabase", "admin", "--config", base + "/tools.json",
                           "--gzip", "--archive=" + base + "/" + physical + ".archive", *options], check=True)
        finally:
            config.unlink(missing_ok=True)


def capture(root, reader, tools, args):
    source = args.source
    db = reader[source]
    code = denial(db[COL_INTERVIEWS])
    cutoff = args.cutoff or datetime.now(UTC) + timedelta(seconds=2)
    require(cutoff.utcoffset() == timedelta(0), "El corte debe incluir zona UTC")
    # El nodo de práctica completo permanece inmóvil desde antes del corte hasta el último dump.
    root.admin.command("fsync", lock=True)
    try:
        delay = (cutoff - datetime.now(UTC)).total_seconds()
        require(0 <= delay <= 60, "El corte debe ocurrir en los próximos 60 segundos")
        time.sleep(delay)
        require(set(NAMES) <= set(db.list_collection_names()), "Faltan colecciones S08")
        counts = inventory(db, NAMES)
        with ZipFile(args.output / ZIP, "x") as bundle:
            for physical in NAMES:
                tools.call("mongodump", READER, physical, ["--db", source, "--collection", physical])
                part = tools.work / (physical + ".archive")
                bundle.write(part, part.name)
                part.unlink()
    finally:
        root.admin.command("fsyncUnlock")
    return {"origen": source, "destino": DEST, "corte_utc": cutoff.isoformat(),
            "inventario_origen": counts, "sha256": file_hash(args.output / ZIP),
            "id_operacion": args.operation, "denegacion_origen": code, "ensayo_sintetico": args.lab}


def check_replay(client, op_id):
    repo = RestoredRepository(client[DEST])
    op = repo.operations.find_one({"id_operacion": op_id, "tipo_operacion": "reserva", "estado": "completada"})
    require(op, "Falta la clave de reserva S08 solicitada")
    old = repo.get_interview(op["respuesta"]["interview_id"])
    slot = repo.get_slot(op["parametros"]["slot_id"])
    require(slot and slot["status"] == "reservado", "Cupo sin reservar")
    current = repo.get_interview(slot["interview_id"])
    require(current and current["status"] == "confirmada" and current["slot_id"] == slot["slot_id"]
            and current["candidate_id"] == slot["candidate_id"], "Referencia de cupo inconsistente")
    require(old and old["slot_id"] == slot["slot_id"] and old["status"] == "cancelada"
            and old["historial_estados"][-1]["estado"] == "cancelada", "Falta la cancelación histórica")
    cancel = repo.find_operation(old["id_operacion_cancelacion"])
    require(cancel and cancel["tipo_operacion"] == "cancelacion"
            and cancel["respuesta"]["interview_id"] == old["interview_id"], "Falta la auditoría de cancelación")
    service = InterviewSchedulingService(client, repo)
    response = service.reserve_slot_transactional(ReserveSlotRequest(id_operacion=op_id, **op["parametros"]))
    require(response == dict(op["respuesta"], idempotent_replay=True), "Respuesta histórica diferente")


def export(db, path):
    with path.open("x", encoding="utf-8", newline="") as stream:
        writer = csv.writer(stream)
        writer.writerow(["inicio_utc", "estado", "version_cupo"])
        for row in db.entrevistas_agendadas.find().sort("_id", 1):
            slot = db.cupos_horario.find_one({"slot_id": row["slot_id"]})
            require(slot and isinstance(slot["starts_at"], datetime) and type(slot["version"]) is int
                    and row["status"] in ("confirmada", "cancelada"), "Fila fuera del contrato")
            writer.writerow([slot["starts_at"].isoformat(timespec="milliseconds").replace("+00:00", "Z"),
                             row["status"], slot["version"]])


def restore(clients, tools, out, manifest):
    source = manifest["origen"]
    require(source in SOURCES and manifest["destino"] == DEST, "Namespaces desconocidos")
    require(file_hash(out / ZIP) == manifest["sha256"], "SHA-256 del respaldo incorrecto")
    require(not clients[ADMIN][DEST].list_collection_names(), "El destino debe estar vacío")
    with ZipFile(out / ZIP) as bundle:
        require(sorted(bundle.namelist()) == sorted(n + ".archive" for n in NAMES), "Paquete incompleto")
        for physical, logical in NAMES.items():
            bundle.extract(physical + ".archive", tools.work)
            tools.call("mongorestore", ADMIN, physical, ["--stopOnError", "--nsFrom", source + "." + physical,
                                                         "--nsTo", DEST + "." + logical])
    db = clients[READER][DEST]
    names = {name: name for name in NAMES.values()}
    require(set(db.list_collection_names()) == set(names), "Colecciones inesperadas en destino")
    restored = inventory(db, names)
    require(restored == manifest["inventario_origen"], "Diferencias de inventario o contenido BSON")
    code = denial(db.entrevistas_agendadas)
    check_replay(clients[APP], manifest["id_operacion"])
    require(inventory(db, names) == restored, "El replay alteró el contenido")
    export(db, out / "agenda.csv")
    csv_sha = file_hash(out / "agenda.csv")
    if "sha256_csv" in manifest:
        require(manifest["sha256_csv"] == csv_sha, "La agenda difiere de la publicada")
    manifest.update(inventario_destino=restored, diferencias=0, denegacion_destino=code, sha256_csv=csv_sha)


def write_receipt(out, manifest):
    rows = [f"| {key} | {entry['documentos']} | {manifest['inventario_destino'][key]['documentos']} |"
            for key, entry in manifest["inventario_origen"].items()]
    (out / "acta_recuperacion_yeb.md").write_text("\n".join([
        "# Acta de Recuperación y Exportación · Issue #18", "",
        "Ensayo sintético del caso S08." if manifest["ensayo_sintetico"] else "Historial de la base de práctica.",
        "", f"Corte UTC: {manifest['corte_utc']}. Origen: `{manifest['origen']}`. Destino limpio: `{DEST}`.",
        "", f"SHA-256 del respaldo BSON comprimido: `{manifest['sha256']}`.", "",
        "| Colección | Origen | Destino |", "|---|---:|---:|", *rows, "",
        "Diferencias de contenido BSON: **0**. La cuenta analítica recibió Unauthorized (13) en origen y destino.",
        f"El servicio devolvió la respuesta histórica de `{manifest['id_operacion']}` sin modificar las colecciones.",
        "La cancelación conserva su historial y el cupo referencia la reserva confirmada.",
        "", "Las citas congeladas reflejan el estado al corte. No garantizan asistencia ni realización futura.", ""
    ]), encoding="utf-8")


def main(argv=None):
    argv = sys.argv[1:] if argv is None else argv
    parser = argparse.ArgumentParser(
        description=__doc__,
        epilog="Sin argumentos, verifica el respaldo publicado en un laboratorio Docker y guarda el acta en Temp.",
    )
    parser.add_argument("--lab", action="store_true", help="Usar un replica set efímero autenticado")
    parser.add_argument("--source", choices=SOURCES, default=SOURCES[0])
    parser.add_argument("--cutoff", type=datetime.fromisoformat, help="Instante UTC próximo (ISO 8601)")
    parser.add_argument("--operation", default="OP-RES-CAN-01", help="Clave de la reserva anterior cancelada")
    parser.add_argument("--restore", type=Path, help="Carpeta con manifiesto y ZIP de un corte ya capturado")
    parser.add_argument("--output", type=Path, help="Directorio nuevo para los resultados")
    args = parser.parse_args(argv)
    if not argv:
        args.lab = True
        args.restore = Path(__file__).resolve().parents[1] / "outputs" / "recuperacion_s09"
    elif args.output is None:
        parser.error("indica --output al configurar una ejecución")
    if args.lab:
        try:
            subprocess.run(["docker", "version", "--format", "{{.Server.Version}}"], check=True,
                           capture_output=True, text=True, errors="replace", timeout=30)
        except subprocess.TimeoutExpired:
            parser.exit(1, "El motor Docker tardó más de 30 s en responder a 'docker version'.\n")
        except subprocess.CalledProcessError as exc:
            parser.exit(1, f"Falló la consulta al motor Docker: {exc.stderr.strip() or exc.returncode}\n")
        except OSError as exc:
            parser.exit(1, f"No se pudo ejecutar el cliente docker: {exc}\n")
    if args.restore:
        manifest = json.loads((args.restore / "manifiesto.json").read_text(encoding="utf-8"))
        require(manifest["origen"] in SOURCES and manifest["destino"] == DEST, "Origen/destino inesperado")
        args.source = manifest["origen"]
    if args.output is None:
        args.output = Path(mkdtemp(prefix="yeb-s09-"))
    else:
        args.output.mkdir(parents=True, exist_ok=False)
    with ExitStack() as stack:
        work = Path(stack.enter_context(TemporaryDirectory()))
        if args.lab:
            from laboratorio_recuperacion import start_lab
            container, endpoint, operator, password = start_lab(stack, work)
            passwords = {u: secrets.token_urlsafe(32) for u in ROLES}
        else:
            container = None
            endpoint = os.environ["YEB_RECOVERY_ENDPOINT"]
            require("@" not in endpoint, "Use una URI sin credenciales")
            operator = os.environ["YEB_RECOVERY_OPERATOR"]
            password = os.environ["YEB_RECOVERY_OPERATOR_PASSWORD"]
            passwords = {u: os.environ[u.upper() + "_PASSWORD"] for u in ROLES}
        root = connect(stack, endpoint, operator, password)
        hello = root.admin.command("hello")
        require(hello.get("setName") and hello.get("isWritablePrimary"), "Se requiere un primario de replica set")
        clients = provision(stack, root, endpoint, args.source, passwords)
        require(not clients[ADMIN][DEST].list_collection_names(), "El destino debe estar vacío")
        tools = DatabaseTools(container, work, endpoint, passwords)
        if args.restore:
            shutil.copyfile(args.restore / ZIP, args.output / ZIP)
        else:
            if args.lab:
                fixture(clients[APP], args.source)
            manifest = capture(root, clients[READER], tools, args)
        path = args.output / "manifiesto.json"
        if not args.restore:
            path.write_text(json.dumps(manifest, indent=2), encoding="utf-8")
        restore(clients, tools, args.output, manifest)
        path.write_text(json.dumps(manifest, indent=2), encoding="utf-8")
        write_receipt(args.output, manifest)
    print(args.output / "acta_recuperacion_yeb.md")


if __name__ == "__main__":
    main()
