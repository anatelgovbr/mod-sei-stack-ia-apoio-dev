"""Conferência de evidências privadas. Não delega, publica ou emite parecer SEI."""
import hashlib
import json
import subprocess
from pathlib import Path

from verificar import ORIGEM, RAIZ, SHA, verificar

ARQUIVOS = {
    "alteracao": ("review.json",),
    "unidades": ("FINAL-REPORT.md", "final.json", "report/findings.json", "report/baseline.json",
                 "report/audit.sarif"),
    "seis-fases": ("run-metadata.json", "findings.json", "coverage-ledger.json",
                   "REPORT.md", "FINDINGS-DETAIL.md", "NEEDS-VALIDATION.md"),
}
IDENTIDADE = {"alvo", "arquivos", "dependencias", "dimensoes", "refs", "alteracoes_locais",
              "adaptador", "origem", "modelo", "auditor", "exclusoes"}


def conferir_plano(modo, evidencias):
    if modo not in ARQUIVOS:
        raise ValueError("modalidade desconhecida")
    exigencias = ["consentimento", "isolamento", "retencao", "modelo_aprovado", "somente_leitura"]
    if modo != "alteracao":
        exigencias.extend(["orcamento", "delegacao", "verificacao_independente"])
    if modo == "seis-fases":
        exigencias.extend(["metadados", "reserva_critica"])
    return [nome for nome in exigencias if evidencias.get(nome) is not True]


def ler_privado(pasta, caminho):
    arquivo = pasta
    for parte in Path(caminho).parts:
        arquivo = arquivo / parte
        if arquivo.is_symlink() or getattr(arquivo, "is_junction", lambda: False)():
            raise ValueError("link na rodada")
    if not arquivo.is_file() or not arquivo.stat().st_size:
        raise ValueError(f"arquivo ausente ou vazio: {caminho}")
    return arquivo.read_bytes()


def conferir_rodada(pasta, modo, identidade, recibo):
    """O recibo vem do coordenador confiável, nunca do material sob revisão."""
    if (set(identidade) != IDENTIDADE or identidade["origem"] != SHA or not identidade["arquivos"]
            or identidade != recibo["identidade"] or modo != recibo["modo"]):
        raise ValueError("identidade incompatível")
    faltas = conferir_plano(modo, recibo["provas"])
    if faltas or recibo["pendencias"] or recibo["status"] != "complete":
        raise ValueError("rodada incompleta ou pré-requisitos ausentes")
    pasta = Path(pasta)
    if (pasta.is_symlink() or getattr(pasta, "is_junction", lambda: False)()
            or pasta.resolve().is_relative_to(RAIZ)):
        raise ValueError("use um diretório privado externo")
    verificar()
    dados = {}
    for nome in ARQUIVOS[modo]:
        conteudo = ler_privado(pasta, nome)
        if hashlib.sha256(conteudo).hexdigest() != recibo["hashes"][nome]:
            raise ValueError(f"conteúdo divergente: {nome}")
        if nome.endswith((".json", ".sarif")):
            dados[nome] = json.loads(conteudo)
    if modo == "alteracao":
        revisao = dados["review.json"]
        if not isinstance(revisao.get("findings"), list) or revisao.get("not_reviewed"):
            raise ValueError("cobertura de alteração incompleta")
    elif modo == "unidades":
        if (not recibo["unidades"] or set(recibo["unidades"]) != set(recibo["respostas"])
                or not recibo["consolidacao"] or not isinstance(dados["final.json"].get("findings"), list)
                or not dados["report/audit.sarif"].get("runs")):
            raise ValueError("consolidação de unidades incompleta")
    else:
        meta = dados["run-metadata.json"]
        if (meta.get("run_status") != "complete" or not meta.get("run_id")
                or meta.get("execution_policy") != "sandboxed-source-and-local-only"
                or meta.get("source_ref") not in identidade["refs"] or not meta.get("profile")
                or not all(k in meta for k in ("scope_paths", "repo", "target", "budget"))
                or recibo["fases"] != [1, 2, 3, 4, 5, 6]):
            raise ValueError("metadados ou fases incompletas")
        for nome in ("findings", "coverage-ledger"):
            validador = ORIGEM / "upstream/skills/security-audit" / f"validate-{nome}.cjs"
            subprocess.run(["node", str(validador), str((pasta / f"{nome}.json").resolve())],
                           cwd=pasta, check=True, timeout=60, capture_output=True)
    # A conferência técnica não concede PASS nem libera texto nativo para publicação.
    parcial = recibo["subconjunto"] or dados.get("run-metadata.json", {}).get("profile") == "quick"
    return "parcial" if parcial else "aguarda conciliação"
