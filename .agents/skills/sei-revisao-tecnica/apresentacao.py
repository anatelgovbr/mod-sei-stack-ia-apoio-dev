"""Modelo editorial comum. Apenas valores finais, sem dependências de análise."""
import re
from html import escape

CAPITULOS = ("Resumo executivo", "Escopo, metodologia e cobertura", "Pontos fortes e pontos fracos",
             "Visão consolidada", "Achados técnicos", "Ordem recomendada de correção",
             "Issues prontas para copiar")
CAUSA_DB03 = "Coluna legada de 27 a 30 bytes com identificadores compatíveis."
VAZIO = "Não há achados acionáveis nesta revisão."
CORES = {"BLOQUEANTE": "#B91C1C", "ALTA": "#99470C", "MEDIA": "#236BA0", "BAIXA": "#016658"}
SIGILO = re.compile(
    r"""(?ix)
    -----BEGIN\ [^-]*PRIVATE\ KEY-----[\s\S]*?-----END\ [^-]*PRIVATE\ KEY-----
    |\b[\w.+-]+@[\w.-]+\.\w+\b
    |(?<!\d)\d{3}\.?\d{3}\.?\d{3}-?\d{2}(?!\d)
    |(?<=://)[^/\s@]+:[^/\s@]+(?=@)
    |\b(?:bearer|basic)\s+[^\s,;]+
    |\b(?:sk-[\w-]{12,}|gh[pousr]_\w{16,}|github_pat_\w+|AKIA[A-Z0-9]{16}|eyJ[\w-]+\.[\w-]+\.[\w-]+)\b
    |\b(?:[\w-]*token|[\w-]*secret|login|usu[aá]rio|username|password|senha|passwd|api[_-]?key|
    chave[_-]?api|servidor(?:\ de\ banco)?|db[_-]?host|db[_-]?password|authorization|cookie|PHPSESSID)
    ["']?\s*(?:=>|=|:)\s*(?:(?:bearer|basic)\s+)?(?:"[^"\n]*"|'[^'\n]*'|[^\s,;&]+)
    """)


def sanear(valor):
    """Defesa adicional. A revisão humana elimina dados pessoais e logs antes da entrada."""
    if isinstance(valor, str):
        return SIGILO.sub("[omitido]", valor.replace("\r\n", "\n").replace("\r", "\n"))
    if isinstance(valor, list):
        return [sanear(i) for i in valor]
    if isinstance(valor, dict):
        if any(not isinstance(k, str) or sanear(k) != k for k in valor):
            raise ValueError("Chave inválida ou sensível")
        return {k: sanear(v) for k, v in valor.items()}
    return valor


def ids(numeros):
    return ", ".join(f"#{n}" for n in numeros)


def totais(p):
    return [(k.replace("ocorrencias", "ocorrências").removesuffix("s" if v == 1 else ""), v)
            for k, v in p["totais"].items()]


def segmentos(i):
    return " · ".join(f"{k} {v}" for k, v in i.get("segmentos", {}).items())


def capa(p):
    i = p["identidade"]
    return [("Versão", i["versao"]), ("Execução", i.get("execucao", i["data"])), ("Commit", i["commit"]),
            ("Base", i["base"]), ("Cópia local", i["alteracoes_locais"]), ("ID", i["id"])]


def capitulos(p):
    """Sequência comum de títulos, parágrafos, quadros, séries, referências e blocos literais."""
    r, e = p["parecer"], p["escopo"]
    yield "cap", 1
    yield "titulo", r["decisao"]
    yield "texto", r["resumo"]
    for k, nome in [("motivo", "Motivo"), ("riscos", "Riscos"), ("acoes", "Ações prioritárias"),
                    ("ressalvas", "Ressalvas")]:
        yield "campo", (nome, r[k])
    yield "cap", 2
    for k, nome in [("incluidos", "Incluídos"), ("excluidos", "Excluídos"), ("metodologia", "Método"),
                    ("limitacoes", "Limitações"), ("glossario", "Glossário")]:
        yield "campo", (nome, e[k])
    yield "titulo", "Cobertura das dimensões"
    yield "tabela", [["Dimensão", "Estado", "Evidência"]] + [
        [c["dimensao"], c["estado"], c["evidencia"]] for c in e["cobertura"]]
    yield "titulo", "Controles"
    yield "tabela", [["Controle", "Artefatos", "Estado", "Evidência"]] + [
        [c["gate"], c["artefatos"], c["estado"], c["evidencia"]] for c in e["controles"]]
    yield "titulo", "Contribuição por fonte (F14)"
    yield "texto", "IDs compartilhados contam uma vez no total. Atribuição limitada aos vínculos comprovados."
    if p["fontes"]:
        yield "tabela", [["Fonte", "Exclusivos", "Compartilhados", "Confirmou", "Reutilizou"]] + [
            [v.get("rotulo", f)] + [ids(v[k]) or "N/D" for k in ("exclusivos", "compartilhados", "confirmou", "reutilizou")]
            for f, v in p["fontes"].items()]
    else:
        yield "texto", "Sem fontes registradas."
    yield "titulo", "Triagem por execução (F15)"
    if p["triagem"]:
        yield "tabela", [["Execução", "Alertas", "Confirmados", "Refutados", "Agrupados", "Pendentes"]] + [
            [t.get("rotulo", t["execucao"])] + [
                str(t[k]) for k in ("alertas", "confirmado", "refutado", "agrupado", "pendente")]
            for t in p["triagem"]]
    for t in p["triagem"]:
        yield "campo", (t["execucao"] + " / " + t["fonte"],
                        " · ".join([t["modalidade"], t["estado"], t["evidencia"]]))
    yield "cap", 3
    for k, titulo in [("fortes", "Pontos fortes"), ("fracos", "Pontos fracos")]:
        yield "titulo", titulo
        if not p[k]:
            yield "texto", "Nenhum ponto registrado."
        for ponto in p[k]:
            ref = ponto.get("prova") or ponto.get("lacuna") or ids(ponto["ids"])
            yield "campo", (ponto["titulo"], ponto["texto"] + " " + ref)
    yield "cap", 4
    for chave in ("severidade", "dimensao", "categoria"):
        serie = p["series"][chave]
        if "omissao" in serie:
            yield "campo", (serie["titulo"], serie["omissao"])
        else:
            yield "titulo", serie["titulo"]
            yield "serie", (chave, serie)
    yield "cap", 5
    if not p["achados"]:
        yield "texto", "Sem achados no escopo efetivamente verificado."
    grupos = {}
    for a in p["achados"]:
        grupos.setdefault(a["dimensao"], []).append(a)
    destino = {i: g["numero"] for g in p["plano"] for i in g["ids"]}
    for dimensao, grupo in grupos.items():
        yield "titulo", dimensao
        yield "tabela", [["ID", "Estado", "Severidade", "Origem", "Procedência"]] + [
            [f"#{a['id']}", a["estado"], a["severidade"], a["origem"], a["procedencia"]] for a in grupo]
        ressalvas = {a["id"]: a for a in grupo if a["controle"] == "DB03" and a["causa"] == CAUSA_DB03}
        if ressalvas:
            yield "titulo", "Colunas legadas de 27 a 30 bytes"
            yield "tabela", [["DB03", "Arquivo e linhas", "Evidência da ressalva"]] + [
                [f"#{a['id']}", a["arquivo"] + " · " + ", ".join(map(str, a["linhas"])), a["evidencia"]]
                for a in ressalvas.values()]
        for a in grupo:
            if a["id"] in ressalvas:
                continue
            yield "achado", (a["id"], a["titulo"], destino.get(a["id"]))
            yield "texto", " · ".join(a[k] for k in ("controle", "confirmacao", "categoria", "subtipo") if k in a)
            yield "campo", ("Local", a["arquivo"] + " | linhas " + ", ".join(map(str, a["linhas"])))
            for k, nome in [("causa", "Causa"), ("rastro", "Rastro"), ("evidencia", "Evidência"),
                            ("impacto", "Impacto"), ("ajuste", "Menor ajuste")]:
                yield "campo", (nome, a[k])
    yield "cap", 6
    if not p["plano"]:
        yield "texto", "Sem correções programadas."
    for g in p["plano"]:
        yield "titulo", f"{g['ordem']}. {g['prioridade']} · {g['titulo']}"
        yield "texto", f"Issue {g['numero']} | {ids(g['ids'])}"
        yield "campo", ("Ação", g["acao"])
        yield "campo", ("Justificativa", g["justificativa"])
        yield "campo", ("Dependências", ids(g["dependencias"]) or "Nenhuma.")
    yield "cap", 7
    if not p["plano"]:
        yield "texto", VAZIO
    for g in p["plano"]:
        yield "issue", g


def titulo(n):
    return f"{n}. {CAPITULOS[n-1]}"


def quadro(serie):
    return [["Grupo", serie["unidade"].capitalize(), "IDs"]] + [
        [i["rotulo"], str(i["valor"]), (ids(i["ids"]) + " " + segmentos(i)).strip()] for i in serie["itens"]] + [
        ["Total", str(serie["total"]), ""]]


def markdown(p):
    def texto(s):
        return re.sub(r"([\\\[\]*_`])", r"\\\1", escape(s, quote=False)).replace("\n", "<br>")

    def tabela(linhas):
        partes = ["| " + " | ".join(texto(c).replace("|", "&#124;") for c in l) + " |" for l in linhas]
        partes.insert(1, "|" + "---|" * len(linhas[0]))
        return "\n".join(partes)

    i = p["identidade"]
    saida = ["# " + texto(i["alvo"]), texto(i["tipo"]), "**" + p["parecer"]["resultado"] + "**",
             "\n".join(f"- **{k}**  {texto(v)}" for k, v in capa(p)),
             tabela([[k.capitalize() for k, _ in totais(p)], list(map(str, p["totais"].values()))])]
    for tipo, valor in capitulos(p):
        if tipo == "cap":
            saida.append("## " + titulo(valor))
        elif tipo == "titulo":
            saida.append("### " + texto(valor))
        elif tipo == "texto":
            saida.append(texto(valor))
        elif tipo == "campo":
            saida.append("**" + texto(valor[0]) + "**  " + texto(valor[1]))
        elif tipo == "achado":
            n, nome, grupo = valor
            saida.append(f"#### #{n} " + texto(nome) + (f" (issue {grupo})" if grupo else ""))
        elif tipo == "tabela":
            saida.append(tabela(valor))
        elif tipo == "serie":
            saida.append(tabela(quadro(valor[1])))
        elif tipo == "issue":
            bloco = valor["markdown"]
            cerca = "`" * (1 + max([2] + [len(t) for t in re.findall(r"`+", bloco)]))
            saida.append(f"{cerca}markdown\n{bloco}\n{cerca}")
    return ("\n\n".join(saida) + "\n").encode()
