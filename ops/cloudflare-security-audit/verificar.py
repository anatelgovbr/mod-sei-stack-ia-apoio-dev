"""Pré-requisitos locais. Não inicia auditorias nem instala dependências."""
import argparse
import hashlib
import json
import platform
import shutil
import subprocess
import sys
from importlib.util import find_spec
from pathlib import Path

RAIZ = Path(__file__).resolve().parents[2]
ORIGEM = RAIZ / ".agents/security/cloudflare"
SHA = "b76cf16b6b6b9d386f37ca15dbc8b4d292c9a7f6"
MANIFESTO = "278c6e5160279a8d73decd9c69e543553b0e3c392fdd990bc7845090bdd6ee77"


def verificar(pasta=ORIGEM, git=None):
    manifesto = json.loads((pasta / "manifesto.json").read_bytes())
    resumo = hashlib.sha256(json.dumps(manifesto, sort_keys=True, separators=(",", ":")).encode())
    if resumo.hexdigest() != MANIFESTO or manifesto["commit"] != SHA:
        raise ValueError("revisão divergente")
    itens = manifesto["arquivos"]
    origem = pasta / "upstream"
    if origem.is_symlink() or getattr(origem, "is_junction", lambda: False)() or not origem.is_dir():
        raise ValueError("origem inválida")
    arquivos = set()
    for p in origem.rglob("*"):
        if p.is_symlink() or getattr(p, "is_junction", lambda: False)():
            raise ValueError("link na origem")
        if not p.is_dir():
            arquivos.add(p.relative_to(origem).as_posix())
    if arquivos != set(itens) or not {"LICENSE", "README.md", "skills/security-audit/SKILL.md"} <= arquivos:
        raise ValueError("inventário divergente")
    if git:
        arvore = subprocess.check_output(["git", "-C", git, "ls-tree", "-r", SHA,
                                         "LICENSE", "README.md", "skills/security-audit"], text=True)
        objetos = {}
        for linha in arvore.splitlines():
            modo, tipo, blob, nome = linha.split(maxsplit=3)
            objetos[nome] = (modo, tipo, blob)
        if set(objetos) != arquivos:
            raise ValueError("inventário Git divergente")
    for nome, item in itens.items():
        dados = (origem / nome).read_bytes()
        blob = hashlib.sha1(f"blob {len(dados)}\0".encode() + dados).hexdigest()
        if (hashlib.sha256(dados).hexdigest() != item["sha256"] or blob != item["blob"]
                or item["mode"] not in ("100644", "100755")
                or git and objetos[nome] != (item["mode"], "blob", blob)):
            raise ValueError(f"integridade divergente em {nome}")
    return len(arquivos)


def ambiente():
    node = shutil.which("node")
    versao = subprocess.check_output([node, "--version"], text=True).strip() if node else None
    return {
        "plataforma": platform.system(), "python": platform.python_version(), "node": versao,
        "ferramentas": {nome: bool(shutil.which(nome)) for nome in
                        ("git", "podman", "docker", "claude", "opencode", "code")},
        "pdf": {nome: find_spec(nome) is not None for nome in ("reportlab", "matplotlib", "pymupdf")},
        "estatica": "leitura guiada em homologação",
        "autonoma": "NOT_EXECUTED: autorização por rodada, isolamento e delegação independente pendentes",
    }


def conferir_pdf():
    """Exercita fontes, escrita e extração em memória, sem abrir o alvo."""
    import pymupdf
    sys.path.insert(0, str(RAIZ / ".agents/skills/sei-revisao-tecnica"))
    try:
        from formatar_pdf import formatar
    finally:
        sys.path.pop(0)
    amostra = "## Revisao tecnica\n### Resultado\n❌ BLOCKED\n### Gates acionados\n[Detectou G2]"
    with pymupdf.open(stream=formatar(amostra), filetype="pdf") as doc:
        texto = " ".join(p.get_text() for p in doc)
        if "❌ BLOCKED" not in texto or "[Detectou G2]" not in texto:
            raise ValueError("PDF sem parecer ou rótulo")
    return True


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--git", help="repositório local da origem para conferir objetos na manutenção")
    parser.add_argument("--pdf", action="store_true", help="testar geração e leitura do PDF local")
    args = parser.parse_args()
    try:
        resultado = {"arquivos": verificar(git=args.git), **ambiente()}
        if args.pdf:
            resultado["pdf_verificado"] = conferir_pdf()
        print(json.dumps(resultado, ensure_ascii=False))
    except (OSError, ValueError, KeyError, ImportError, subprocess.SubprocessError) as erro:
        raise SystemExit(f"NOT_EXECUTED: {erro}")
