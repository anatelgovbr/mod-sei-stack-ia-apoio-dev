"""Formata em memória o Markdown validado. Entrada JSON via stdin, somente o PDF em disco."""
import io
import json
import re
import sys
from datetime import datetime
from pathlib import Path
from xml.sax.saxutils import escape

from apresentacao import CAPITULOS, CORES as PALETA, capa, capitulos, ids, segmentos, titulo, totais
from reportlab.graphics.shapes import Circle, Drawing, Rect, String, Wedge
from reportlab.platypus import CondPageBreak
from reportlab.lib.colors import HexColor
from reportlab.lib.pagesizes import A4
from reportlab.lib.styles import ParagraphStyle
from reportlab.lib.units import cm
from reportlab.pdfbase import pdfmetrics
from reportlab.pdfbase.ttfonts import TTFont
from reportlab.platypus import PageBreak, Paragraph, SimpleDocTemplate, Spacer, Table, TableStyle

AZUL = "#123456"
VERDE = "#016658"
MARGEM = 2 * cm
LARGURA = A4[0] - 2 * MARGEM
CORES = {"BLOQUEANTE": "#B91C1C", "ALTA": "#EA580C", "MEDIA": "#D97706", "BAIXA": "#2563EB"}


def fontes():
    windows = Path("C:/Windows/Fonts")
    linux = Path("/usr/share/fonts/truetype")
    for nome, win, unix in (("Texto", "arial", "dejavu/DejaVuSans"),
                            ("Forte", "arialbd", "dejavu/DejaVuSans-Bold"),
                            ("Simbolo", "seguisym", "noto/NotoSansSymbols2-Regular")):
        caminho = windows / (win + ".ttf") if sys.platform == "win32" else linux / (unix + ".ttf")
        pdfmetrics.registerFont(TTFont(nome, str(caminho)))


def paragrafo(texto, tamanho=10, cor=AZUL, forte=False, manter=False):
    estilo = ParagraphStyle("SEI", fontName="Forte" if forte else "Texto", fontSize=tamanho,
                            leading=tamanho * 1.33, textColor=HexColor(cor), keepWithNext=manter)
    valor = re.sub(r"^\*\*([^*]+)\*\*:", r"\1:", escape(texto)).replace("\x60", "").replace("\ufe0f", "")
    valor = re.sub("[✅❌⚠]", r'<font name="Simbolo">\g<0></font>', valor)
    return Paragraph(valor, estilo)


def tabela(linhas):
    dados = [[c.strip() for c in l.strip("|").split("|")] for l in linhas]
    gates = len(dados[0]) == 4
    larguras = [0.22, 0.19, 0.14, 0.45] if gates else [0.04, 0.105, 0.133, 0.13, 0.15, 0.26, 0.182]
    conteudo = [[paragrafo(c, 8, "#FFFFFF", True) for c in dados[0]]]
    estilo = [("BACKGROUND", (0, 0), (-1, 0), HexColor(AZUL)),
              ("ROWBACKGROUNDS", (0, 1), (-1, -1), [HexColor("#EFF5F7"), HexColor("#FFFFFF")]),
              ("VALIGN", (0, 0), (-1, -1), "TOP"), ("LEFTPADDING", (0, 0), (-1, -1), 4),
              ("RIGHTPADDING", (0, 0), (-1, -1), 4), ("TOPPADDING", (0, 0), (-1, -1), 6),
              ("BOTTOMPADDING", (0, 0), (-1, -1), 6)]
    for n, linha in enumerate(dados[2:], 1):
        conteudo.append([paragrafo(c, 8.4 if gates else 8, forte=i == 0 and not gates)
                         for i, c in enumerate(linha)])
        if not gates and linha[2] in CORES:
            estilo.append(("LINEBEFORE", (2, n), (2, n), 2, HexColor(CORES[linha[2]])))
    return Table(conteudo, colWidths=[LARGURA * f for f in larguras],
                 repeatRows=1, splitInRow=int(gates), style=TableStyle(estilo))


def moldura(canvas, doc):
    canvas.saveState()
    canvas.setFillColor(HexColor(VERDE))
    canvas.setFont("Forte", 9)
    canvas.drawString(MARGEM, A4[1] - 40, "SEI    /    REVISÃO TÉCNICA")
    canvas.setStrokeColor(HexColor("#B7CDD2"))
    canvas.line(MARGEM, 47, A4[0] - MARGEM, 47)
    canvas.setFont("Texto", 8)
    canvas.drawString(MARGEM, 33, "Relatório técnico   /   SEI")
    canvas.drawRightString(A4[0] - MARGEM, 33, f"Página {doc.page}")
    canvas.restoreState()


def formatar(markdown):
    fontes()
    linhas = [l.strip() for l in markdown.splitlines() if l.strip() and not l.startswith("\x60\x60\x60")]
    if not linhas or linhas[0] != "## Revisao tecnica" or "### Gates acionados" not in linhas:
        raise ValueError("forneça o relatório validado")
    memoria = io.BytesIO()
    doc = SimpleDocTemplate(memoria, pagesize=A4, leftMargin=MARGEM, rightMargin=MARGEM,
                            topMargin=MARGEM, bottomMargin=MARGEM, title="Revisão técnica do SEI")
    elementos = [Spacer(1, 126)]
    numero = 0
    while numero < len(linhas):
        linha = linhas[numero]
        if linha.startswith("|"):
            inicio = numero
            while numero < len(linhas) and linhas[numero].startswith("|"):
                numero += 1
            elementos.append(tabela(linhas[inicio:numero]))
            continue
        numero += 1
        if linha == "### Gates acionados" or linha == "### Achados":
            elementos.append(PageBreak())
        if linha.startswith("#"):
            titulo = linha.lstrip("# ")
            elementos.extend([Spacer(1, 14), paragrafo(titulo, 28 if linha.startswith("## ") else 16,
                                                       AZUL, True, numero < len(linhas)), Spacer(1, 10)])
        elif linha in ("✅ PASS", "❌ BLOCKED"):
            elementos.extend([paragrafo(linha, 20, VERDE if "PASS" in linha else "#B91C1C", True),
                              Spacer(1, 26)])
        else:
            elementos.extend([paragrafo(linha), Spacer(1, 10)])
    doc.build(elementos, onFirstPage=moldura, onLaterPages=moldura)
    return memoria.getvalue()


class Documento(SimpleDocTemplate):
    """Os links do sumário apontam para os títulos, inclusive nos capítulos curtos."""
    def afterFlowable(self, elemento):
        n = getattr(elemento, "capitulo", None)
        if n:
            destino = f"c{n}"
            self.canv.bookmarkPage(destino, fit="FitH", top=self.frame._y + 42)
            self.canv.addOutlineEntry(titulo(n), destino)


def bloco(valor, tamanho=10.5, cor=AZUL, forte=False, antes=0, manter=False, rotulo=""):
    estilo = ParagraphStyle("Executivo", fontName="Forte" if forte else "Texto", fontSize=tamanho,
                            leading=tamanho * 1.36, textColor=HexColor(cor), keepWithNext=manter,
                            spaceBefore=antes, spaceAfter=6, allowOrphans=0, allowWidows=0)
    texto = escape(valor).replace("\n", "<br/>").replace("\ufe0f", "")
    texto = re.sub("[✅❌⚠]", r'<font name="Simbolo">\g<0></font>', texto)
    if rotulo:
        texto = f'<font name="Forte">{escape(rotulo)}</font> &#160; {texto}'
    return Paragraph(texto, estilo)


def quadro_executivo(linhas):
    largura = {"Dimensão": [23, 22, 55], "Controle": [20, 19, 21, 40],
               "Fonte": [23, 17, 22, 18, 20], "Execução": [19, 11, 19, 17, 17, 17],
               "DB03": [10, 31, 59], "ID": [8, 14, 18, 19, 41]}[linhas[0][0]]
    estilo = TableStyle([("BACKGROUND", (0, 0), (-1, 0), HexColor(AZUL)),
                         ("ROWBACKGROUNDS", (0, 1), (-1, -1), [HexColor("#EFF5F7"), HexColor("#FFFFFF")]),
                         ("VALIGN", (0, 0), (-1, -1), "TOP"),
                         ("TOPPADDING", (0, 0), (-1, -1), 5),
                         ("BOTTOMPADDING", (0, 0), (-1, -1), 5)])
    dados = [[bloco(c, 8.4, AZUL if i else "#FFFFFF", not i) for c in linha]
             for i, linha in enumerate(linhas)]
    return Table(dados, colWidths=[(LARGURA - 12) * n / 100 for n in largura], repeatRows=1,
                 splitInRow=1, style=estilo, spaceAfter=8)


def grafico(chave, serie):
    total = serie["total"]
    if chave == "severidade":
        desenho = Drawing(112, 112)
        inicio = 0
        for i in serie["itens"]:
            fim = inicio + 360 * i["valor"] / total
            desenho.add(Wedge(56, 56, 51, inicio, fim, fillColor=HexColor(PALETA[i["rotulo"]]),
                              strokeColor=None))
            inicio = fim
        desenho.add(Circle(56, 56, 33, fillColor=HexColor("#FFFFFF"), strokeColor=None))
        desenho.add(String(56, 49, str(total), fontName="Forte", fontSize=20, textAnchor="middle",
                           fillColor=HexColor(AZUL)))
        legenda = [bloco(f"{i['rotulo']}   {i['valor']}   ·   {ids(i['ids'])}", 9.6,
                         PALETA[i["rotulo"]], True) for i in serie["itens"]]
        yield Table([[desenho, legenda]], colWidths=[130, LARGURA - 142], splitInRow=1,
                    style=TableStyle([("VALIGN", (0, 0), (-1, -1), "MIDDLE")]))
    else:
        for i in serie["itens"]:
            barra = Drawing(440, 12)
            x = 0
            for k, valor in i.get("segmentos", {"MEDIA": i["valor"]}).items():
                largura = 440 * valor / total
                barra.add(Rect(x, 1, largura, 8, fillColor=HexColor(PALETA[k]), strokeColor=None))
                x += largura
            yield bloco(f"{i['rotulo']}   {i['valor']}   ·   {ids(i['ids'])}    {segmentos(i)}", 10,
                        manter=True, antes=5)
            yield barra
    yield bloco(f"Total de achados   {total}", 9.5, forte=True, antes=6)


def executivo(p):
    """Documento pesquisável com gráficos vetoriais e Markdown literal nas issues."""
    fontes()
    memoria = io.BytesIO()
    doc = Documento(memoria, pagesize=A4, leftMargin=MARGEM, rightMargin=MARGEM,
                    topMargin=MARGEM, bottomMargin=MARGEM, title="Revisão técnica do SEI", author="SEI")
    elementos = []
    if "parcial" in p:
        elementos.extend([bloco("Reprodução parcial", 22, forte=True), bloco(p["parcial"])])
        elementos.extend(bloco(l, 9) for l in p["texto"].splitlines())
    else:
        i = p["identidade"]
        resultado = p["parecer"]["resultado"]
        elementos.extend([Spacer(1, 40), bloco(i["alvo"], 32, forte=True), bloco(i["tipo"], 15),
                          bloco(resultado, 22, VERDE if "PASS" in resultado else "#B91C1C", True, 20),
                          Spacer(1, 15)])
        elementos.extend(bloco(v, 10.5, rotulo=k) for k, v in capa(p))
        elementos.append(bloco("     ·     ".join(f"{v} {k}" for k, v in totais(p)), 13,
                               forte=True, antes=16))
        elementos.append(bloco("Sumário", 17, VERDE, True, 32, True))
        for n in range(1, len(CAPITULOS) + 1):
            elementos.append(Paragraph(f'<link href="#c{n}">{titulo(n)}</link>',
                                       ParagraphStyle("Link", fontName="Texto", fontSize=11,
                                                      leading=21, textColor=HexColor(AZUL))))
        for tipo, v in capitulos(p):
            if tipo == "cap":
                if v == 1 or v == 7 and p["plano"]:
                    elementos.append(PageBreak())
                else:
                    elementos.append(CondPageBreak(130))
                cab = bloco(titulo(v), 20, AZUL, True, 19, True)
                cab.capitulo = v
                elementos.append(cab)
            elif tipo == "titulo":
                elementos.append(bloco(v, 13, VERDE, True, 12, True))
            elif tipo == "texto":
                elementos.append(bloco(v))
            elif tipo == "campo":
                elementos.append(bloco(v[1], rotulo=v[0]))
            elif tipo == "achado":
                n, nome, grupo = v
                elementos.append(CondPageBreak(90))
                elementos.append(bloco(f"#{n} {nome}" + (f" (issue {grupo})" if grupo else ""),
                                       12, AZUL, True, 10, True))
            elif tipo == "tabela":
                elementos.append(quadro_executivo(v))
            elif tipo == "serie":
                elementos.extend(grafico(*v))
            elif tipo == "issue":
                linhas = [[bloco(f"Issue {v['numero']}", 10, VERDE, True)]]
                for linha in v["markdown"].splitlines():
                    if linha:
                        linhas.append([bloco(linha, 9.6, forte=linha.startswith(("#", "--- ")))])
                elementos.append(Table(linhas, colWidths=[LARGURA - 12], repeatRows=1, splitInRow=1,
                                  style=TableStyle([("BACKGROUND", (0, 0), (-1, -1), HexColor("#F0F5F8")),
                                                    ("TOPPADDING", (0, 0), (-1, -1), 2),
                                                    ("BOTTOMPADDING", (0, 0), (-1, -1), 2)]), spaceAfter=14))
    doc.build(elementos, onFirstPage=moldura, onLaterPages=moldura)
    return memoria.getvalue()


def salvar(dados):
    if set(dados) - {"markdown", "slug", "carimbo", "destino"}:
        raise ValueError("não forneça dados auxiliares ao formatador")
    if "destino" in dados:
        destino = Path(dados["destino"])
    else:
        slug = dados["slug"]
        if not re.fullmatch("[a-z0-9]+(?:-[a-z0-9]+)*", slug):
            raise ValueError("slug inválido")
        data = datetime.now() if not dados.get("carimbo") else datetime.strptime(dados["carimbo"], "%Y-%m-%d-%Hh%M")
        destino = Path("specs/relatorios") / f"relatorio-{slug}-{data:%Y-%m-%d-%Hh%M}.pdf"
    if destino.suffix.lower() != ".pdf":
        raise ValueError("destino deve ser PDF")
    pdf = formatar(dados["markdown"])
    destino.parent.mkdir(parents=True, exist_ok=True)
    with destino.open("xb") as arquivo:
        arquivo.write(pdf)
    return destino


if __name__ == "__main__":
    print(salvar(json.loads(sys.stdin.buffer.read().decode("utf-8"))))
