"""Grava a revisão nova ou reemite exclusivamente a apresentação salva."""
import argparse
from datetime import datetime
from hashlib import sha256
import json
from pathlib import Path
import re
import sys
import unicodedata
import warnings

from apresentacao import markdown, sanear


def serializar(objeto):
    return (json.dumps(objeto, ensure_ascii=False, indent=2, allow_nan=False) + "\n").encode()


def _par(dados):
    from consolidar import consolidar

    contrato = consolidar(dados)
    md = markdown(contrato["apresentacao"])
    contrato["sha256_markdown"] = sha256(md).hexdigest()
    contrato["sha256"] = sha256(serializar(contrato)).hexdigest()
    return contrato, md


def _ler_json(caminho, *, exigir_par=False):
    contrato = json.loads(caminho.read_bytes())
    if not isinstance(contrato, dict) or contrato.get("versao") != 2:
        raise ValueError("Contrato executivo ausente ou versão desconhecida")
    resumo = contrato.pop("sha256", None)
    if resumo != sha256(serializar(contrato)).hexdigest():
        raise ValueError("Integridade do JSON divergente")
    p = contrato["apresentacao"]
    if (not contrato.get("rastreabilidade") or not p["identidade"]["id"]
            or not re.fullmatch("[a-f0-9]{64}", contrato["sha256_markdown"])):
        raise ValueError("Contrato ou apresentação divergente")
    par = caminho.with_suffix(".md")
    if exigir_par or par.exists():
        original = par.read_bytes()
        if (sha256(original).hexdigest() != contrato["sha256_markdown"]
                or p["identidade"]["id"].encode() not in original):
            raise ValueError("O Markdown diverge do JSON da revisão")
    return p


def carregar(origem, *, exigir_par=False):
    caminho = Path(origem)
    if not caminho.is_file():
        raise FileNotFoundError(caminho)
    if caminho.suffix.lower() not in (".json", ".md"):
        raise ValueError("Informe o JSON ou Markdown da revisão")
    if caminho.suffix.lower() == ".md" and not caminho.with_suffix(".json").exists():
        if exigir_par:
            raise ValueError("JSON correspondente ausente")
        texto = sanear(caminho.read_text(encoding="utf-8-sig"))
        if not texto.strip():
            raise ValueError("Markdown vazio")
        return parcial(texto)
    arquivo = caminho.with_suffix(".json")
    if not exigir_par and caminho == arquivo:
        antigo = json.loads(arquivo.read_bytes())
        if isinstance(antigo, dict) and not {"versao", "apresentacao", "rastreabilidade"} & antigo.keys():
            # Somente blocos literais presentes no documento legado.
            blocos = antigo.get("issues", [])
            if blocos and isinstance(blocos, list):
                textos = [b if isinstance(b, str) else b.get("markdown") for b in blocos]
                if all(isinstance(t, str) and t.strip() for t in textos):
                    return parcial(sanear("\n\n".join(textos)))
    return _ler_json(arquivo, exigir_par=exigir_par)


def parcial(texto):
    aviso = ("Reprodução parcial. Somente o conteúdo disponível foi transcrito. "
             "Para fidelidade integral, forneça o JSON executivo correspondente.")
    warnings.warn(aviso, stacklevel=2)
    return {"parcial": aviso, "texto": texto}


def _nome(p):
    i = p["identidade"]
    slug = unicodedata.normalize("NFKD", i["alvo"]).encode("ascii", "ignore").decode().lower()
    slug = re.sub("[^a-z0-9]+", "-", slug)[:70].strip("-") or "sei"
    data = datetime.fromisoformat(i["data"])
    return f"{slug}-{data:%Y-%m-%d-%Hh%Mm%S}-{i['id'][:8]}"


def _formatos(formatos):
    if not set(formatos) <= {"pdf", "html"}:
        raise ValueError("Formatos válidos: pdf e html")
    return tuple(dict.fromkeys(formatos))


def _nomes(pasta, nome, formatos):
    pasta = Path(pasta)
    pasta.mkdir(parents=True, exist_ok=True)
    numero = 1
    while True:
        sufixo = "" if numero == 1 else f"-{numero}"
        arquivos = {}
        for ext in formatos:
            prefixo = "revisao" if ext in ("md", "json") else "relatorio"
            arquivos[ext] = pasta / f"{prefixo}-{nome}{sufixo}.{ext}"
        if not any(c.exists() or c.is_symlink() for c in arquivos.values()):
            return arquivos
        numero += 1


def _gravar(caminho, dados):
    with caminho.open("xb") as destino:
        try:
            destino.write(dados)
            destino.flush()
        except OSError:
            destino.close()
            caminho.unlink()
            raise


def _apresentar(p, arquivos):
    if "html" in arquivos:
        from formatar_html import formatar
        _gravar(arquivos["html"], formatar(p).encode())
    if "pdf" in arquivos:
        from formatar_pdf import executivo
        _gravar(arquivos["pdf"], executivo(p))


def emitir(dados, pasta="specs/relatorios", formatos=()):
    formatos = _formatos(formatos)
    contrato, md = _par(dados)
    p = contrato["apresentacao"]
    arquivos = _nomes(pasta, _nome(p), ("json", "md", *formatos))
    _gravar(arquivos["json"], serializar(contrato))
    try:
        _gravar(arquivos["md"], md)
    except OSError as exc:
        raise OSError(f"Falha em {arquivos['md']}. JSON preservado em {arquivos['json']}") from exc
    if formatos:
        try:
            _apresentar(p, arquivos)
        except Exception as exc:
            raise RuntimeError(f"Revisão salva em {arquivos['json']} e {arquivos['md']}. "
                               f"Falha de apresentação: {exc}") from exc
    return arquivos


def reemitir(origem, pasta=None, formatos=()):
    if not formatos:
        raise ValueError("Selecione ao menos um formato")
    p = carregar(origem)
    nome = "parcial" if "parcial" in p else _nome(p)
    arquivos = _nomes(pasta or Path(origem).parent, nome, _formatos(formatos))
    _apresentar(p, arquivos)
    return arquivos


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    modos = parser.add_subparsers(required=True, dest="modo")
    for modo in ("nova", "reemitir"):
        comando = modos.add_parser(modo)
        if modo == "reemitir":
            comando.add_argument("origem", type=Path)
        comando.add_argument("--pasta", type=Path)
        for ext in ("pdf", "html"):
            comando.add_argument("--" + ext, action="store_true")
    args = parser.parse_args()
    formatos = tuple(k for k in ("pdf", "html") if getattr(args, k))
    try:
        if args.modo == "nova":
            arquivos = emitir(json.load(sys.stdin.buffer), args.pasta or "specs/relatorios", formatos)
        else:
            arquivos = reemitir(args.origem, args.pasta, formatos)
    except (OSError, ValueError, TypeError, KeyError, AttributeError, ImportError, RuntimeError) as exc:
        parser.error(str(exc))
    for caminho in arquivos.values():
        print(caminho)


if __name__ == "__main__":
    main()
