"""Replica set autenticado y efímero para el ensayo S09."""
import json
import secrets
import subprocess
import time
from uuid import uuid4


def start_lab(stack, work):
    name = "yeb-s09-" + uuid4().hex[:12]
    command = ("set -eu; openssl rand -base64 48 > /tmp/rs.key; chmod 400 /tmp/rs.key; "
               "chown mongodb:mongodb /tmp/rs.key; exec docker-entrypoint.sh mongod --bind_ip_all "
               "--auth --keyFile /tmp/rs.key --replSet rs0 --wiredTigerCacheSizeGB 0.25")
    launch = ["docker", "run", "--pull=never", "--rm", "-d", "--name", name,
                    "--memory=512m", "--cpus=1", "-p", "127.0.0.1::27017",
                    "--mount", f"type=bind,source={work},target=/work",
                    "mongo:7.0", "bash", "-c", command]
    for attempt in range(3):
        result = subprocess.run(launch, capture_output=True, text=True)
        if result.returncode == 0:
            break
        if "502 Bad Gateway" not in result.stderr:
            raise SystemExit(result.stderr.strip())
        time.sleep(2 ** attempt)
        state = subprocess.run(["docker", "inspect", "--format", "{{.State.Status}}", name],
                               capture_output=True, text=True)
        if state.stdout.strip() == "running":
            break
        if state.stdout.strip() == "created":
            started = subprocess.run(["docker", "start", name], capture_output=True)
            if started.returncode == 0:
                break
    else:
        raise SystemExit("Docker Desktop sigue devolviendo 502 al crear el laboratorio. "
                         "Comprueba el motor Linux con 'docker version' antes de repetir la prueba.")
    stack.callback(subprocess.run, ["docker", "stop", name], check=True)
    port = subprocess.check_output(["docker", "port", name, "27017/tcp"], text=True).strip().split(":")[-1]
    for _ in range(40):
        if subprocess.run(["docker", "exec", name, "mongosh", "--quiet", "--eval", "db.hello().ok"],
                          capture_output=True).returncode == 0:
            break
        time.sleep(0.5)
    password = secrets.token_urlsafe(32)
    script = ('rs.initiate({_id:"rs0",members:[{_id:0,host:"localhost:27017"}]});'
              'while (!db.hello().isWritablePrimary) sleep(250);'
              'db.getSiblingDB("admin").createUser({user:"bootstrap",pwd:' + json.dumps(password) +
              ',roles:["root"]});')
    subprocess.run(["docker", "exec", "-i", name, "mongosh", "--quiet", "--file", "/dev/stdin"],
                   input=script, text=True, stdout=subprocess.DEVNULL, check=True, timeout=60)
    return name, f"mongodb://127.0.0.1:{port}/?directConnection=true", "bootstrap", password
