"""HTML local autossuficiente. Conteúdo de revisão entra somente como texto escapado."""
from base64 import b64encode
from html import escape as h
from pathlib import Path
import re
from string import Template

from apresentacao import CAPITULOS, CORES, capa, capitulos, ids, segmentos, titulo, totais

PASTA = Path(__file__).parent / "templates/html"


def tabela(linhas):
    cab = linhas[0]
    legado = cab[0] == "DB03"
    inicio = '<table class="legado">' if legado else "<table>"
    saida = [inicio + "<thead><tr>", *(f'<th scope="col">{h(c)}</th>' for c in cab), "</tr></thead><tbody>"]
    for linha in linhas[1:]:
        saida.append(f'<tr id="achado-{h(linha[0][1:])}">' if legado else "<tr>")
        for k, v in zip(cab, linha, strict=True):
            classe = {"WARN": "aviso", "BLOCK": "bloqueio", "PASS": "ok"}.get(v, "")
            saida.append(f'<td class="{classe}" data-campo="{h(k)}"><span>{h(v)}</span></td>')
        saida.append("</tr>")
    return "".join(saida) + "</tbody></table>"


def grafico(chave, serie):
    partes, legenda = [], []
    inicio = 0
    total = serie["total"]
    for item in serie["itens"]:
        valor, nome = item["valor"], item["rotulo"]
        largura = 100 * valor / total
        if chave == "severidade":
            cor = CORES[nome]
            partes.append(f"{cor} {inicio}% {inicio + largura}%")
            inicio += largura
            marca = f'<span class="chave" style="background:{cor}"></span>'
        else:
            marca = f'<span class="barra" style="width:{largura}%"></span>'
        if "segmentos" in item:
            marca = '<span style="display:flex">' + "".join(
                f'<span class="barra" style="background:{CORES[k]};width:{100 * v / total}%"></span>'
                for k, v in item["segmentos"].items()) + "</span>" + segmentos(item) + "<br>"
        legenda.append(f'<p>{marca}{h(nome)} <b>{valor}</b> · {ids(item["ids"])}</p>')
    rosca = ""
    if partes:
        rosca = (f'<div class="rosca" aria-hidden="true" style="background:conic-gradient({",".join(partes)})">'
                 f'<b>{total}</b></div>')
    return (f'<div class="grafico" role="group" aria-label="{h(serie["alternativo"])}">{rosca}'
            f'<div style="flex:1 1 14rem">{"".join(legenda)}<p>Total de achados <b>{total}</b></p></div></div>')


def numerado(n):
    numero, texto = titulo(n).split(" ", 1)
    return f"<span>{numero}</span> {h(texto)}"


def corpo(p):
    s = []
    artigo = False
    capitulo = None
    for pos, (tipo, v) in enumerate(capitulos(p)):
        if tipo in ("cap", "titulo", "achado", "issue"):
            if artigo:
                s.append("</article>")
            artigo = tipo != "cap"
            if artigo:
                s.append("<article>")
        if tipo == "cap":
            if capitulo:
                s.append("</section>")
            capitulo = v
            s.append(f'<section aria-labelledby="cap-{v}"><h2 id="cap-{v}">{numerado(v)}</h2>')
        elif tipo == "titulo":
            ancora = "triagem" if capitulo == 2 and v == "Triagem por execução (F15)" else f"titulo-{pos}"
            s.append(f'<h3 id="{ancora}">{h(v)}</h3>')
        elif tipo == "texto":
            s.append(f"<p>{h(v)}</p>")
        elif tipo == "campo":
            s.append(f"<p><strong>{h(v[0])}</strong> {h(v[1])}</p>")
        elif tipo == "achado":
            n, nome, grupo = v
            link = f' <a href="#issue-{grupo}">Issue {grupo}</a>' if grupo else ""
            s.append(f'<h4 id="achado-{n}">#{n} {h(nome)}{link}</h4>')
        elif tipo == "tabela":
            s.append(tabela(v))
        elif tipo == "serie":
            s.append(grafico(*v))
        elif tipo == "issue":
            n = v["numero"]
            links = ", ".join(f'<a href="#achado-{i}">#{i}</a>' for i in v["ids"])
            s += [f'<h3 id="issue-{n}">Issue {n} · {links}</h3>',
                  '<button type="button" hidden aria-live="polite">Copiar Markdown</button>',
                  f'<pre tabindex="0">{h(v["markdown"])}</pre>']
    if artigo:
        s.append("</article>")
    return "".join(s) + "</section>"


def recurso(nome):
    return (PASTA / nome).read_text(encoding="utf8")


def icone(nome):
    return f'<svg class="icon" aria-hidden="true"><use href="#{nome}"/></svg>'


def subtitulo(p):
    completo = "Revisão Técnica Completa"
    parcial = "Revisão Técnica Parcial por Dimensão"
    tipo = p["identidade"]["tipo"]
    if tipo in (completo, parcial):
        return tipo
    # Relatórios anteriores usavam descrições livres para o tipo de revisão.
    return completo if len(p["escopo"]["cobertura"]) == 12 else parcial


def leitor(p):
    i = p["identidade"]
    resultado = p["parecer"]["resultado"]
    sumario = "".join(f'<a href="#cap-{n}">{numerado(n)}</a>' for n in range(1, len(CAPITULOS) + 1))
    ficha = "".join(f"<dt>{k}</dt><dd>{h(v)}</dd>" for k, v in capa(p))
    atalhos = {"alerta": ("triagem", "TriangleAlert"), "achado": ("cap-5", "ScanSearch"),
               "ocorrência": ("cap-4", "Layers"), "issue": ("cap-7", "Files")}
    indicadores = []
    for k, v in totais(p):
        destino, simbolo = atalhos[k.removesuffix("s")]
        indicadores.append(f'<a href="#{destino}"><i>{icone(simbolo)}</i><span><b>{v}</b> {h(k)}</span>'
                           f'<i>{icone("ArrowUpRight")}</i></a>')
    modelo = re.sub(r"@([A-Za-z]+)", lambda m: icone(m[1]), recurso("leitor.html"))
    return recurso("icones.svg") + Template(modelo).substitute(
        sumario=sumario, id=h(i["id"]), alvo=h(i["alvo"]), tipo=subtitulo(p),
        estado="ok" if "PASS" in resultado else "bloqueio", resultado=h(resultado), ficha=ficha,
        indicadores="".join(indicadores), conteudo=corpo(p))


def formatar(p):
    css = recurso("leitor.css")
    for fonte in ("manrope", "source-sans-3"):
        dados = b64encode((PASTA / (fonte + ".woff2")).read_bytes()).decode("ascii")
        css = css.replace("{" + fonte + "}", dados)
        css += "/* " + recurso(fonte + "-LICENSE.txt") + " */"
    if "parcial" in p:
        nome = "Reprodução parcial"
        pagina = f'<main class="parcial"><h1>{nome}</h1><p>{h(p["parcial"])}</p><pre>{h(p["texto"])}</pre></main>'
    else:
        nome = h(p["identidade"]["alvo"])
        pagina = leitor(p) + "<script>" + recurso("leitor.js") + "</script>"
    return f"""<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="Content-Security-Policy" content="default-src 'none'; font-src data:; style-src 'unsafe-inline'; script-src 'unsafe-inline'; base-uri 'none'">
<title>{nome} · Revisão técnica SEI</title><style>{css}</style></head>
<body>{pagina}</body></html>"""
