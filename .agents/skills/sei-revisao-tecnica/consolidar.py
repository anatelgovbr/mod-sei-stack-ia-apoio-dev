"""Consolidação exclusiva da revisão nova. Nenhum formatador importa este módulo."""
from collections import Counter
from datetime import datetime
from pathlib import PurePosixPath
from uuid import uuid4
import re

import validar_relatorio as tecnico
from apresentacao import CAUSA_DB03, ids, sanear

ESTADOS = {"PASS": "✅ PASS", "WARN": "⚠️ WARN", "BLOCK": "❌ BLOCK",
           "NOT_EXECUTED": "❌ BLOCK", "NOT_APPLICABLE": ""}
SEVERIDADES = ("BLOQUEANTE", "ALTA", "MEDIA", "BAIXA")
DECISOES = ("confirmado", "refutado", "agrupado", "pendente")


def exigir(condicao, mensagem):
    if not condicao:
        raise ValueError(mensagem)


def campos(objeto, textos="", outros="", opcionais=""):
    exigidos = set((textos + " " + outros).split())
    exigir(isinstance(objeto, dict) and exigidos <= objeto.keys() <= exigidos | set(opcionais.split()),
           "Campos divergentes. Esperados: " + ", ".join(sorted(exigidos)))
    for chave in textos.split():
        exigir(isinstance(objeto[chave], str) and objeto[chave].strip(), "Texto obrigatório em " + chave)


def lista(itens, tipo, vazia=False):
    exigir(isinstance(itens, list) and (itens or vazia) and all(type(i) is tipo for i in itens),
           "Lista inválida de " + tipo.__name__)
    if tipo in (str, int):
        exigir(len(set(itens)) == len(itens) and all(
            i.strip() if tipo is str else i > 0 for i in itens), "Valor vazio ou duplicado")
    return itens


def nucleo(p):
    """Projeção para o template técnico e a validação F0 a F15. Não persistir."""
    def linha(*itens):
        return "| " + " | ".join(str(i).replace("|", "&#124;").replace("\n", " ") for i in itens) + " |"

    linhas = ["## Revisao tecnica", "### Resultado", p["parecer"]["resultado"],
              "**Escopo**: " + linha(p["identidade"]["alvo"], p["escopo"]["incluidos"],
                                    p["identidade"]["base"]).strip("| "),
              "**Revisao gerada por**: sei-revisao-tecnica", "### Gates acionados",
              linha(*tecnico.CAB_GATES), "|---|---|---|---|"]
    for c in p["escopo"]["controles"]:
        if c["estado"] != "NOT_APPLICABLE":
            linhas.append(linha(c["gate"], c["artefatos"], ESTADOS[c["estado"]], c["evidencia"]))
    linhas += ["### Achados", linha(*tecnico.CAB_ACHADOS), "|---|---|---|---|---|---|---|"]
    rastros = ["### Passo a passo do achado"]
    for a in p["achados"]:
        linhas.append(linha(a["id"], ESTADOS[a["estado"]], a["severidade"], a["origem"],
                            a["local"], a["procedencia"] + " " + a["titulo"], a["ajuste"]))
        if a["confirmacao"] == "confirmado" or a["rastro"].startswith("`"):
            rastros.append(f"**Achado {a['id']}**: {a['rastro']}")
    return "\n".join(linhas + rastros)


def indicadores(achados, campo, titulo):
    grupos = {}
    for a in achados:
        if campo in a:
            grupos.setdefault(a[campo], []).append(a["id"])
    if not grupos:
        return dict(titulo=titulo, omissao="Sem classificação disponível." if achados else "Sem achados.")
    ordem = SEVERIDADES if campo == "severidade" else grupos
    itens = [dict(rotulo=k, ids=grupos[k], valor=len(grupos[k])) for k in ordem if k in grupos]
    if campo == "dimensao" and len({a["severidade"] for a in achados}) > 1:
        por_id = {a["id"]: a["severidade"] for a in achados}
        for i in itens:
            contagem = Counter(por_id[n] for n in i["ids"])
            i["segmentos"] = {k: contagem[k] for k in SEVERIDADES if contagem[k]}
    return dict(titulo=titulo, unidade="achados", total=sum(i["valor"] for i in itens), itens=itens,
                alternativo=", ".join(f"{i['rotulo']} ({i['valor']})" for i in itens))


def comparativa(fonte):
    return fonte.casefold().split("/", 1)[0] in ("cloudflare", "cloudflare-security-audit")


def separar_comparacao(escopo, registro, dimensoes):
    locais = []
    for c in escopo["controles"]:
        if c["gate"] == "cloudflare-security-audit":
            escopo["limitacoes"] += (f" Cloudflare em homologação ({c['artefatos']}, {c['estado']}). "
                                    + c["evidencia"])
        else:
            locais.append(c)
    escopo["controles"] = locais
    if "Segurança" in dimensoes and not any(comparativa(e["fonte"]) and e["estado"] == "concluída"
                                           for e in registro["execucoes"].values()):
        escopo["limitacoes"] += " Comparação guiada da Cloudflare sem conclusão registrada."


def fontes(registro, achados):
    """Projeção da triagem por execução e atribuição de IDs únicos por fonte."""
    campos(registro, outros="execucoes vinculos decisoes")
    execucoes = registro["execucoes"]
    decisoes = {d["alerta"]: d for d in registro["decisoes"]}
    grupos, triagem = {}, []
    for chave, e in execucoes.items():
        campos(e, "fonte modalidade estado evidencia", "total_alertas", "alertas locais prova regra")
        if "locais" in e:
            lista(e["locais"], str, True)
        for k in ["prova", "regra"]:
            exigir(k not in e or isinstance(e[k], str), "Prova ou regra inválida")
        contagem = Counter()
        for a in e.get("alertas", []):
            campos(a, "id regra local")
            d = decisoes[a["id"]]
            campos(d, "alerta decisao motivo", opcionais="achado impede_parecer prova_faltante")
            contagem[d["decisao"]] += 1
            if d["decisao"] == "confirmado":
                exigir(achados[d["achado"]]["confirmacao"] == "confirmado",
                       "Confirmação F15 incompatível com hipótese ou lacuna")
            if d["decisao"] == "agrupado":
                achado = achados[d["achado"]]
                exigir(int(a["local"].rsplit(":", 1)[1]) in achado["linhas"], "Ocorrência agrupada ausente")
            if comparativa(e["fonte"]):
                exigir(not d.get("impede_parecer"), "Comparação em homologação não decide o parecer")
        exigir(sum(contagem[k] for k in DECISOES) == e["total_alertas"], "Triagem divergente")
        triagem.append(dict(execucao=chave, rotulo=f"{chave} · {e['estado']}",
                            fonte=e["fonte"], modalidade=e["modalidade"],
                            estado=e["estado"], evidencia=e["evidencia"], alertas=e["total_alertas"],
                            **{k: contagem[k] for k in DECISOES}))
        grupo = grupos.setdefault(e["fonte"], dict(exclusivos=[], compartilhados=[], confirmou=[],
                                                   reutilizou=[], estados=[]))
        if e["estado"] not in grupo["estados"]:
            grupo["estados"].append(e["estado"])
    for v in registro["vinculos"]:
        detectores = {execucoes[k]["fonte"] for k in v["detectou"]}
        exigir(any(not comparativa(f) for f in detectores),
               "Comparação isolada não sustenta achado local")
        for f in detectores:
            grupos[f]["exclusivos" if len(detectores) == 1 else "compartilhados"].append(v["id"])
        for papel in ("confirmou", "reutilizou"):
            for f in {execucoes[k]["fonte"] for k in v.get(papel, [])}:
                grupos[f][papel].append(v["id"])
    for fonte, grupo in grupos.items():
        estados = grupo.pop("estados")
        rotulo = fonte + " · " + " / ".join(estados)
        if comparativa(fonte) and estados != ["concluída"]:
            rotulo += " · comparação inconclusiva"
        elif estados == ["concluída"] and not any(grupo.values()):
            rotulo += " · sem vínculos"
        grupo["rotulo"] = rotulo
    return grupos, triagem


def resumir_cobertura(p, decisoes):
    escopo = p["escopo"]
    estados = Counter(c["estado"] for c in escopo["cobertura"])
    total = len(escopo["cobertura"])
    nomes = {"NOT_EXECUTED": "execução insuficiente", "NOT_APPLICABLE": "fora de aplicação"}
    partes = [f"{nomes.get(k, k)} {estados[k]}" for k in ESTADOS if estados[k]]
    unidade = "dimensão" if total == 1 else "dimensões"
    p["parecer"]["resumo"] += f" Cobertura de {total} {unidade}. " + " · ".join(partes) + "."
    pendencias = Counter((d["prova_faltante"], d["impede_parecer"], d["motivo"])
                         for d in decisoes if d["decisao"] == "pendente")
    for (prova, impede, motivo), n in pendencias.items():
        quantidade = "1 alerta" if n == 1 else f"{n} alertas"
        efeito = "Impede a conclusão local." if impede else "Não impede a conclusão local."
        escopo["limitacoes"] += f" {prova} ({quantidade}). {efeito} {motivo}"


def issue(g, achados):
    n = g["numero"]
    linhas = [f"--- ISSUE {n} ---", "# " + g["titulo"], "",
              f"**{g['prioridade']}** | " + ", ".join(g["etiquetas"]) + " | " + ids(g["ids"]),
              "", "## Justificativa", g["justificativa"], "",
              "## Dependências", ids(g["dependencias"]) or "Nenhuma."]
    for i in g["ids"]:
        a = achados[i]
        linhas += ["", f"## Problema #{i} | {a['titulo']}", a["procedencia"],
                   f"{a['estado']} | {a['severidade']} | {a['controle']} | {a['origem']}",
                   a["arquivo"] + " | linhas " + ", ".join(map(str, a["linhas"])),
                   a["causa"], "", "### Evidência", a["evidencia"], a["rastro"],
                   "", "### Impacto", a["impacto"], "", "### Menor ajuste", a["ajuste"]]
    linhas += ["", "## Correção", g["acao"], "", "## Critérios de aceite"]
    linhas += ["- [ ] " + c for c in g["criterios"]]
    exigir(not any(re.search(r"(?m)^--- (?:FIM )?ISSUE ", l) for l in linhas[1:]), "Delimitador reservado")
    return "\n".join(linhas + [f"--- FIM ISSUE {n} ---"])


def organizar(plano, achados):
    cobertos, anteriores = set(), set()
    for ordem, g in enumerate(lista(plano, dict, True), 1):
        campos(g, "titulo prioridade justificativa acao", "numero etiquetas ids dependencias criterios")
        lista(g["etiquetas"], str)
        lista(g["criterios"], str)
        lista(g["ids"], int)
        lista(g["dependencias"], int, True)
        exigir(type(g["numero"]) is int and g["numero"] > 0 and g["numero"] not in anteriores
               and set(g["dependencias"]) <= anteriores and re.fullmatch("P[1-4]", g["prioridade"]),
               "Número, prioridade ou dependência de issue inválida")
        exigir(not cobertos.intersection(g["ids"]) and set(g["ids"]) <= achados.keys(), "IDs inválidos")
        anteriores.add(g["numero"])
        cobertos.update(g["ids"])
        g.update(ordem=ordem, markdown=issue(g, achados))
    exigir(cobertos == {n for n, a in achados.items() if a["acionavel"]},
           "Cada achado acionável exige exatamente uma issue")


def conferir_parecer(p, decisoes):
    escopo = p["escopo"]
    estados = {x["estado"] for x in escopo["controles"] + escopo["cobertura"] + p["achados"]}
    bloqueios = [a for a in p["achados"] if a["estado"] == "BLOCK"]
    if "BLOCK" in estados:
        exigir(bloqueios and all(a["confirmacao"] == "confirmado" for a in bloqueios),
               "BLOCK exige achado local confirmado")
        for a in bloqueios:
            if a["origem"] not in ("introduzido", "ampliado"):
                exigir(p["identidade"].get("com_delta") is False,
                       f"Achado #{a['id']} só pode bloquear sem delta. Confira identidade.com_delta")
        esperado = "bloquear tecnicamente"
    elif "NOT_EXECUTED" in estados or any(d.get("impede_parecer") for d in decisoes):
        esperado = "análise humana"
    else:
        exigir(any(c["estado"] != "NOT_APPLICABLE" for c in escopo["controles"]),
               "Falta cobertura positiva de controle local")
        esperado = "apto com ajustes" if "WARN" in estados else "apto tecnicamente"
    resultado = "✅ PASS" if esperado.startswith("apto") else "❌ BLOCKED"
    decisao = p["parecer"]["decisao"].strip().casefold().replace("analise humana", "análise humana")
    exigir((decisao, p["parecer"]["resultado"]) == (esperado, resultado),
           "Parecer incompatível com a cobertura e as provas locais. Confira os campos decisao e resultado")


def ler_inventario_db03(prova):
    if prova is None:
        return {}, set()
    campos(prova, "alcance", "colunas")
    pares, fontes = {}, set()
    for item in lista(prova["colunas"], dict):
        campos(item, "tabela coluna", "vinculos", "linha versao ausente_em")
        exigir(item.get("ausente_em", []) == [], "Coluna sem correspondência física no inventário DB03")
        par = item["tabela"], item["coluna"]
        vinculos = item["vinculos"]
        exigir(isinstance(vinculos, dict) and "ddl" in vinculos
               and set(vinculos) <= {"ddl", "catalogo", "dump"} and par not in pares,
               "DB03 exige par único e DDL no inventário")
        exigir(not fontes or fontes == set(vinculos), "Fontes incompletas no inventário DB03")
        fontes = set(vinculos)
        pares[par] = set()
        for objetos in vinculos.values():
            for obj in lista(objetos, list, True):
                exigir(len(obj) == 3 and all(isinstance(x, str) and x.strip() for x in obj),
                       "Vínculo incompleto no inventário DB03")
                pares[par].add(obj[2])
    return pares, fontes


def conferir_colunas_legadas(a, pares, inventario):
    """Valida a ressalva da segunda passada e incorpora a prova aos campos V2."""
    if "colunas_legadas" not in a:
        exigir(a["causa"] != CAUSA_DB03, "DB03 sem comprovação das colunas")
        return
    colunas = a.pop("colunas_legadas")
    campos(colunas, "anterioridade", "campos")
    exigir(a["controle"] == "DB03" and a["dimensao"] == "Banco" and a["estado"] == "WARN"
           and a["severidade"] == "BAIXA" and a["origem"] == "preexistente"
           and a["confirmacao"] == "confirmado" and not a["acionavel"],
           "Ressalva DB03 exige desvio preexistente confirmado, WARN, BAIXA e sem tarefa")
    linhas, provas = [], []
    for c in lista(colunas["campos"], dict):
        campos(c, "tabela coluna", "linha objetos")
        tabela, coluna = c["tabela"], c["coluna"]
        objetos = lista(c["objetos"], str, True)
        exigir(inventario.get((tabela, coluna)) == set(objetos),
               f"Objetos divergem do inventário DB03 em {tabela}.{coluna}")
        exigir(all(re.fullmatch(r"[a-zA-Z0-9_]{1,30}", nome) for nome in [tabela, coluna, *objetos])
               and len(coluna) >= 27, "DB03 exige coluna ASCII de 27 a 30 bytes e objetos de até 30")
        linhas.append(c["linha"])
        pares.add((tabela, coluna))
        nomes = ", ".join(objetos) or "sem objeto associado"
        provas.append(f"L{c['linha']} {tabela}.{coluna} ({len(coluna)} bytes), {nomes}.")
    exigir(set(lista(linhas, int)) == set(a["linhas"]), "DB03 exige prova para cada linha")
    a["evidencia"] = "\n".join([colunas["anterioridade"] + " " + a["evidencia"], *provas])


def consolidar(dados):
    p = sanear(dados)
    prova = p.pop("inventario_db03", None)
    inventario, fontes_db03 = ler_inventario_db03(prova)
    campos(p, outros="identidade parecer escopo fortes fracos achados plano rastreabilidade")
    registro = p.pop("rastreabilidade")
    i, e = p["identidade"], p["escopo"]
    campos(i, "data tipo alvo versao commit base alteracoes_locais", opcionais="com_delta")
    exigir("com_delta" not in i or type(i["com_delta"]) is bool, "com_delta deve ser booleano")
    exigir(datetime.fromisoformat(i["data"]).utcoffset() is not None, "Informe o fuso da revisão")
    i["id"] = str(uuid4())
    data = datetime.fromisoformat(i["data"])
    fuso = data.isoformat()[-6:]
    i["execucao"] = f"{data:%d/%m/%Y às %H:%M:%S} (UTC{fuso})"
    campos(p["parecer"], "resultado decisao motivo resumo riscos acoes ressalvas")
    campos(e, "incluidos excluidos metodologia limitacoes glossario", "cobertura controles")
    dimensoes = set()
    for item in lista(e["cobertura"], dict):
        campos(item, "dimensao estado evidencia")
        exigir(item["estado"] in ESTADOS and item["dimensao"] not in dimensoes, "Cobertura inválida")
        dimensoes.add(item["dimensao"])
    for item in lista(e["controles"], dict):
        campos(item, "gate artefatos estado evidencia")
        exigir(item["estado"] in ESTADOS, "Estado do controle inválido")
    rotulos = tecnico.rotulos(registro)
    separar_comparacao(e, registro, dimensoes)
    achados = {}
    pares_legados = set()
    for a in lista(p["achados"], dict, True):
        if "colunas_legadas" in a:
            exigir("causa" not in a, "A causa da ressalva DB03 é preenchida pela consolidação")
            a["causa"] = CAUSA_DB03
        campos(a, "titulo dimensao estado severidade origem confirmacao controle causa arquivo rastro "
               "evidencia impacto ajuste", "id linhas acionavel", "categoria subtipo colunas_legadas")
        n = a["id"]
        exigir(type(n) is int and n not in achados and str(n) in rotulos, "ID inválido ou sem procedência")
        exigir(a["dimensao"] in dimensoes and a["estado"] in ("BLOCK", "WARN")
               and a["confirmacao"] in ("confirmado", "hipótese", "lacuna")
               and type(a["acionavel"]) is bool and (not a["acionavel"] or a["confirmacao"] == "confirmado"),
               "Classificação ou acionabilidade inválida")
        for chave in ("categoria", "subtipo"):
            if chave in a:
                exigir(a["dimensao"] == "Segurança" and isinstance(a[chave], str) and a[chave].strip(),
                       "Classificação de segurança indevida")
        linhas = lista(a["linhas"], int)
        conferir_colunas_legadas(a, pares_legados, inventario)
        local, prefixo = rotulos[str(n)]
        arquivo, linha = local.rsplit(":", 1)
        exigir(PurePosixPath(a["arquivo"]).is_relative_to(".") and
               ("/" + a["arquivo"]).endswith("/" + arquivo) and int(linha) == min(linhas),
               "Arquivo ou linha divergente da procedência")
        a.update(local=local, procedencia=prefixo)
        achados[n] = a
    exigir(len({(a["arquivo"], a["causa"]) for a in achados.values()}) == len(achados),
           "Concilie ocorrências da mesma causa por arquivo")
    for ponto in lista(p["fortes"], dict, True):
        campos(ponto, "titulo texto prova")
    for ponto in lista(p["fracos"], dict, True):
        if "ids" in ponto:
            campos(ponto, "titulo texto", "ids")
            exigir(set(lista(ponto["ids"], int)) <= achados.keys(), "Referência de fragilidade inválida")
        else:
            campos(ponto, "titulo texto lacuna")
    erros, avisos = tecnico.validar_revisao(nucleo(p), registro)
    exigir(not erros and not avisos, " | ".join(erros + avisos))
    conferir_parecer(p, registro["decisoes"])
    p["fontes"], p["triagem"] = fontes(registro, achados)
    if pares_legados:
        origem = " e ".join(sorted(fontes_db03 - {"ddl"})) or "instalação não verificada"
        p["parecer"]["ressalvas"] += f" DB03 (DDL, {origem}). " + prova["alcance"]
        quantidade = "1 coluna legada" if len(pares_legados) == 1 else f"{len(pares_legados)} colunas legadas"
        p["parecer"]["resumo"] += (f" Ressalva DB03 em {quantidade} de 27 a 30 bytes."
                                  " Os nomes dos objetos vinculados a essas colunas cabem em 30 bytes. Elas dispensam renomeação.")
    resumir_cobertura(p, registro["decisoes"])
    organizar(p["plano"], achados)
    p["series"] = {k: indicadores(p["achados"], k, titulo) for k, titulo in (
        ("severidade", "Severidade"), ("dimensao", "Dimensão principal"),
        ("categoria", "Categoria de segurança"))}
    p["totais"] = dict(alertas=sum(t["alertas"] for t in p["triagem"]), achados=len(achados),
                       ocorrencias=sum(len(a["linhas"]) for a in achados.values()), issues=len(p["plano"]))
    return {"versao": 2, "apresentacao": p, "rastreabilidade": registro}
