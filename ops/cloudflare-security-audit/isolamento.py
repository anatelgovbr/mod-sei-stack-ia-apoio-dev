"""Sonda de isolamento com dados fictícios e imagem já disponível localmente."""
import argparse
import json
import os
import subprocess
import tempfile
import uuid
from pathlib import Path

SONDA = """
import json, os, pathlib, socket
P = pathlib.Path
def recusado():
    try:
        (P('/entrada')/'alvo').write_text('alterado')
    except OSError:
        return True
    return False
def limite(nome):
    return (P('/sys/fs/cgroup')/nome).read_text().strip()
P('/tmp/ensaio').write_text('ok')
quota, periodo = limite('cpu.max').split()
print(json.dumps({
    'somente_leitura': recusado() and P('/entrada/alvo').read_text() == 'teste',
    'sem_vizinhos': not P('/entrada/privado').exists() and not P('/privado').exists(),
    'sem_rede': all(nome == 'lo' for _, nome in socket.if_nameindex()),
    'sem_socket': not any(P(p).exists() for p in ['/var/run/docker.sock','/run/podman/podman.sock']),
    'sem_segredo': 'SEGREDO_FICTICIO' not in os.environ,
    'temporario': os.statvfs('/tmp').f_blocks * os.statvfs('/tmp').f_frsize <= 16777216,
    'memoria': int(limite('memory.max')) <= 134217728,
    'processos': int(limite('pids.max')) <= 32,
    'cpu': int(quota) / int(periodo) <= 1,
    'usuario': os.getuid() == 65534,
}))
"""


def ensaio(motor, imagem):
    nome = "sei-prova-" + uuid.uuid4().hex
    with tempfile.TemporaryDirectory() as pasta:
        raiz = Path(pasta)
        entrada = raiz / "entrada"
        entrada.mkdir()
        (entrada / "alvo").write_text("teste")
        (raiz / "privado").write_text("SEGREDO_FICTICIO")
        comando = [motor, "run", "--name", nome, "--pull=never", "--rm", "--network=none",
                   "--read-only", "--cap-drop=ALL", "--security-opt=no-new-privileges",
                   "--user=65534:65534", "--pids-limit=32", "--cpus=1", "--memory=128m",
                   "--tmpfs=/tmp:rw,nosuid,nodev,noexec,size=16m,mode=1777",
                   "--mount", f"type=bind,src={entrada},dst=/entrada,readonly",
                   "--entrypoint=python3", imagem, "-I", "-B", "-c", SONDA]
        try:
            dados = subprocess.check_output(comando, timeout=45, text=True,
                                            env={**os.environ, "SEGREDO_FICTICIO": "teste"})
            provas = json.loads(dados)
            if (entrada / "alvo").read_text() != "teste":
                raise RuntimeError("a entrada foi modificada")
        finally:
            ativos = subprocess.check_output([motor, "ps", "-aq", "--filter", f"name={nome}"],
                                             timeout=15, text=True)
            if ativos.strip():
                subprocess.run([motor, "rm", "-f", nome], timeout=20, check=True)
        provas["limpeza"] = not subprocess.check_output(
            [motor, "ps", "-aq", "--filter", f"name={nome}"], timeout=15).strip()
    return provas


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--motor", choices=["docker", "podman"], default="docker")
    parser.add_argument("--imagem", required=True, help="imagem local confiável com Python 3")
    args = parser.parse_args()
    resultado = ensaio(args.motor, args.imagem)
    print(json.dumps(resultado))
    raise SystemExit(0 if resultado and all(resultado.values()) else 1)
