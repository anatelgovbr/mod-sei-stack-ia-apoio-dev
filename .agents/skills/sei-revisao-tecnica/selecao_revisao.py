"""Seleção local da etapa 7. Recebe dados da revisão, nunca o prompt ou o formato."""
import hashlib
import json
import sys
import re
import subprocess
from pathlib import PurePosixPath

from plays_aplicaveis import IGNORADOS, IGNORADOS_SALVO_SCA, SEMPRE, detectar, sem_porta

ALIASES = {"sei-code-review-security", "sei-revisao-codigo-seguranca", "sei-revisao-pr",
           "sei-security-review", "sei-revisao-tecnica"}


def chamadas(entrada, dimensoes=None, *, reemissao=False, comparacao=True):
    if reemissao:
        return ()
    if entrada not in ALIASES:
        if entrada not in ("owasp-playbook", "cloudflare-security-audit"):
            raise ValueError("entrada desconhecida")
        return (entrada,)
    passos = ("sei-revisao-tecnica",)
    if dimensoes is not None and "segurança" not in {d.strip().casefold() for d in dimensoes}:
        return passos
    passos += ("plays_aplicaveis", "owasp-playbook")
    return passos + (("cloudflare-security-audit",) if comparacao else ())


def _git(raiz, *args):
    return subprocess.check_output(["git", "--no-lazy-fetch", "-C", raiz, *args],
                                   stderr=subprocess.PIPE)


def comparar(raiz, tipo, alvo, base=None):
    """Pares imutáveis e inventário por lado. Chamador registra falhas como NOT_EXECUTED."""
    def fixar(ref):
        if not ref:
            raise ValueError("referência obrigatória ausente")
        return _git(raiz, "rev-parse", "--verify", "--end-of-options", ref + "^{commit}").decode().strip()

    novo = fixar(alvo)
    if tipo == "commit" or (tipo == "tag" and not base):
        antigo = fixar(novo + "^1")
    elif tipo in ("pr", "diff", "intervalo", "branch", "tag"):
        antigo = fixar(base)
    elif tipo == "base-comum":
        antigo = _git(raiz, "merge-base", fixar(base), novo).decode().strip()
    else:
        raise ValueError("tipo de comparação inválido")
    # Sem detecção de renomeação, origem e destino aparecem como exclusão e inclusão.
    nomes = _git(raiz, "diff", "--no-ext-diff", "--no-textconv", "--no-renames",
                 "--name-status", "-z", antigo, novo, "--").decode().split("\0")[:-1]
    lados = {antigo: [], novo: []}
    for estado, caminho in zip(nomes[::2], nomes[1::2], strict=True):
        if estado != "A":
            lados[antigo].append(caminho)
        if estado != "D":
            lados[novo].append(caminho)
    return lados


def ler_blob(raiz, commit, caminho, encoding):
    if not re.fullmatch(r"[0-9a-f]{40}|[0-9a-f]{64}", commit):
        raise ValueError("fixe a referência antes de ler")
    if encoding not in ("utf-8", "latin-1"):
        raise ValueError("confirme a codificação do objeto")
    dados = _git(raiz, "cat-file", "blob", commit + ":" + caminho)
    texto = dados.decode(encoding)
    return texto, hashlib.sha256(dados).hexdigest()


def scripts_modulo(modulo, mapa):
    for linha in mapa.splitlines():
        colunas = [c.strip().strip("\x60") for c in linha.strip("|").split("|")]
        if len(colunas) >= 3 and colunas[0] == modulo.rstrip("/") + "/":
            return [f"fontes/sei/src/main/php/{lado}/scripts/{nome}"
                    for lado, nome in zip(("sei", "sip"), colunas[1:3]) if nome.endswith(".php")]
    return []


def selecionar(alvo, provas, disponiveis):
    """Cada prova mapeia (integração, ação) aos arquivos da cadeia verificada neste lado."""
    conteudos = disponiveis if isinstance(disponiveis, dict) else {}
    alvo, disponiveis = set(alvo), set(disponiveis)
    necessarios, acoes, cobertos = set(alvo), [], set()
    for (integracao, acao), dependencias in provas.items():
        cadeia = {integracao, *dependencias}
        if alvo & cadeia:
            acoes.append((integracao, acao))
            necessarios.update(cadeia)
            cobertos.update(cadeia)
    sem_mapa = {p for p in alvo - cobertos if p.endswith(("RN.php", "INT.php"))
                or PurePosixPath(p).suffix.lower() == ".wsdl" or "soap" in p.lower()
                or "/ws/" in p or (p.endswith("Integracao.php")
                                   and not sem_porta(PurePosixPath(p), conteudos.get(p), conteudos))}
    faltam = necessarios - disponiveis
    return {"alvo": sorted(alvo), "contexto": sorted(necessarios - alvo),
            "acoes": sorted(acoes), "faltam": sorted(faltam), "sem_mapa": sorted(sem_mapa),
            "estado": "NOT_EXECUTED" if faltam or sem_mapa or not alvo else "selecionado"}


def controles(alvo, provas, conteudos):
    """Seleciona sobre uma visão em memória de um único lado, sem abrir caminhos locais."""
    inventario = selecionar(alvo, provas, conteudos)
    entradas = set(inventario["alvo"]) | {i for i, _ in inventario["acoes"]}
    caminhos = [PurePosixPath(p) for p in sorted(entradas) if p in conteudos]
    todos = [p for p in caminhos if not IGNORADOS.intersection(p.parts)]
    sem_dep = [p for p in todos if not IGNORADOS_SALVO_SCA.intersection(p.parts)]
    if {p.as_posix() for p in todos} != entradas:
        inventario["estado"] = "NOT_EXECUTED"
    plays, gates = detectar(todos, sem_dep, leitura=lambda p: conteudos[p.as_posix()],
                            conteudos=conteudos, com_acao={i for i, _ in inventario["acoes"]})
    for nome, motivo in SEMPRE:
        plays.setdefault(nome, [motivo])
    return inventario, plays, gates


def conciliar(registros):
    """Agrupa evidências já reexaminadas. Só a passagem local pode sustentar uma linha."""
    grupos = {}
    for item in registros:
        chave = item["arquivo"], item["causa"]
        grupos.setdefault(chave, []).append(item)
    linhas, lacunas = [], []
    for chave, itens in sorted(grupos.items()):
        locais = [i for i in itens if i["fonte"] == "SEI" and i["estado"] in ("BLOCK", "WARN")
                  and i.get("severidade") in {"BLOQUEANTE", "ALTA", "MEDIA", "BAIXA"}]
        if not locais:
            lacunas.extend(i for i in itens if i["estado"] not in ("refutado", "PASS"))
            continue
        posicoes = sorted({i["linha"] for i in locais})
        linhas.append({"id": len(linhas) + 1, "arquivo": chave[0], "causa": chave[1],
                       "linha": posicoes[0], "adicionais": len(posicoes) - 1,
                       "evidencias": itens})
    return linhas, lacunas


def procedencia(linhas, execucoes, decisoes=()):
    """Liga os IDs consolidados às execuções da segunda passada, sem inferir autoria."""
    vinculos = []
    for linha in linhas:
        nome = PurePosixPath(linha["arquivo"])
        local = linha.get("local", f"{nome.name}:{linha['linha']}")
        vinculo = {"id": linha["id"], "local": local}
        for item in linha["evidencias"]:
            papel = item.get("papel")
            if not papel or item["estado"] not in ("BLOCK", "WARN"):
                continue
            ids = vinculo.setdefault(papel, [])
            if item["execucao"] not in ids:
                ids.append(item["execucao"])
        vinculos.append(vinculo)
    return {"execucoes": execucoes, "vinculos": vinculos, "decisoes": list(decisoes)}


def planejar(pedido):
    """Planeja a comparação sem ler o alvo nos pedidos que dispensam Segurança."""
    if pedido.get("reemissao"):
        return {"chamadas": (), "lados": []}
    passos = chamadas(pedido["entrada"], pedido.get("dimensoes"),
                      comparacao=pedido.get("comparacao", True))
    resultado = {"chamadas": passos, "lados": []}
    if "plays_aplicaveis" not in passos:
        return resultado
    lados = pedido.get("lados", [])
    if not lados or (pedido.get("delta") and len(lados) != 2):
        raise ValueError("forneça o inventário dos lados da revisão")
    for lado in lados:
        provas = {}
        for item in lado["provas"]:
            chave = item["integracao"], item["acao"]
            provas.setdefault(chave, set()).update(item["dependencias"])
        inventario, plays, gates = controles(lado["alvo"], provas, lado["conteudos"])
        resultado["lados"].append({"ref": lado["ref"], "inventario": inventario,
                                   "plays": plays, "gates": gates})
    return resultado


if __name__ == "__main__":
    try:
        plano = planejar(json.loads(sys.stdin.buffer.read().decode("utf-8")))
    except (KeyError, TypeError, ValueError):
        raise SystemExit("NOT_EXECUTED: entrada incompleta ou inválida")
    print(json.dumps(plano, ensure_ascii=False, indent=2))
    if any(lado["inventario"]["estado"] == "NOT_EXECUTED" for lado in plano["lados"]):
        raise SystemExit(2)
