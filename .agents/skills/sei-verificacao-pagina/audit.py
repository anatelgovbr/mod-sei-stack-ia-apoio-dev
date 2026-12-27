#!/usr/bin/env python3
"""
sei-verificacao-pagina
Valida controles de pagina SEI: validarLink, validarPermissao, assinarLink,
compatibilidade de encoding e guardrails locais de pagina.
Com --exit-code: 0=PASS, 1=WARN, 2=BLOCK
"""

import argparse
from datetime import datetime, timezone
import json
import os
import re
import sys

VERSION = "1.1.0"
SKILL_NAME = "sei-verificacao-pagina"

# SessaoSEIExterna atende as paginas de usuario externo. O PHP ignora a caixa no nome da classe.
SESSAO = r"(?i:SessaoSEI(?:Externa)?)\s*::\s*getInstance\s*\(\s*\)\s*->\s*"
RE_ASSINAR_LINK = re.compile(SESSAO + r"assinarLink\s*\(", re.DOTALL)
RE_INVOLUCRO_LINK = re.compile(
    r"Pagina\w*\s*::\s*(?:getInstance\s*\(\s*\)\s*->\s*)?(?:formatarXHTML|tratarHTML)\s*\(")
RE_FILTRO_EXTERNO = re.compile(SESSAO + r"getNumId(?:UsuarioExterno|AcessoExterno)\s*\(")
RE_CATCH = re.compile(r"\s*catch\s*\([^)]*?(\$\w+)\s*\)\s*\{")
RE_VERIFICAR_PERMISSAO = re.compile(r"SessaoSEI\s*::\s*getInstance\s*\(\s*\)\s*->\s*verificarPermissao\s*\(", re.DOTALL)
RE_REQUEST = re.compile(r"\$_REQUEST\s*\[", re.DOTALL)
RE_GET_POST_DIRECT = re.compile(r"\$_(GET|POST)\s*\[\s*['\"](?!acao['\"])\w+['\"]\s*\]", re.DOTALL)
RE_HREF_ACTION = re.compile(r"href\s*=\s*['\"][^'\"]*\?acao=", re.DOTALL | re.IGNORECASE)
RE_JS_ACTION = re.compile(r"(?:location\.href|window\.location|form\.action)\s*=\s*['\"][^'\"]*\?acao=", re.DOTALL | re.IGNORECASE)
RE_FORM_ATTR_ACTION = re.compile(r"\baction\s*=", re.IGNORECASE)
RE_ECHO_PRINT = re.compile(r"\b(echo|print)\b", re.DOTALL)
RE_TRATAR_HTML = re.compile(r"PaginaSEI\s*::\s*tratarHTML\s*\(|tratarHTML\s*\(", re.DOTALL)
RE_INNER_HTML = re.compile(r"innerHTML\s*=|document\.write", re.DOTALL | re.IGNORECASE)
RE_WRITE_GET = re.compile(r"(cadastrar|alterar|excluir|desativar|remover|bloquear|atualizar|reativar)", re.IGNORECASE)
RE_INNER_HTML_ALVO = re.compile(r"(?:innerHTML\s*=|document\.write\s*\()\s*([A-Za-z_$][\w$.]*)", re.IGNORECASE)
RE_FONTE_CONFIRMADA = re.compile(r"response(?:Text|JSON|XML)?\b|\$_(?:GET|POST|REQUEST)\b|PaginaSEI\s*::\s*(?:GET|POST)\s*\(|<\?=|<\?php\s+echo", re.IGNORECASE)
RE_ECHO_VAR = re.compile(r"\b(?:echo|print)\b[^;\n]*?(\$\w+)", re.IGNORECASE)
RE_ELEMENTO_ATALHO = re.compile(r"<(button|label)\b((?:->|\?>|[^>])*)>(.*?)</\1\s*>", re.DOTALL | re.IGNORECASE)
RE_INPUT_BOTAO = re.compile(r"<input\b((?:->|\?>|[^>])*)>", re.IGNORECASE)
RE_TIPO_BOTAO = re.compile(r"\btype\s*=\s*\\?[\"'](?:button|submit|reset)\\?[\"']", re.IGNORECASE)
RE_VALUE = re.compile(r"\bvalue\s*=\s*\\?[\"']([^\"'\\]*)", re.IGNORECASE)
# P16: ler blocos sem interpretar chaves de strings, comentarios ou atributos HTML.
RE_FLUXO = re.compile(
    r"""(?P<literal>'(?:\\.|[^'\\])*'|"(?:\\.|[^"\\])*"|//[^\n]*|/\*.*?\*/|<!--.*?-->)"""
    r"|(?P<ramo>\bif|\belse\s*if)\s*\((?P<condicao>[^{};]*)\)\s*(?:\{|(?=\$arrComandos\s*\[))"
    r"|(?P<else>\belse\s*(?:\{|(?=\$arrComandos\s*\[)))|(?P<case>\bcase\b[^:;\n]*:|\bdefault\s*:)"
    r"|(?P<saida>\b(?:break|return|exit)\b[^;{}]*;)"
    r"|(?P<limpeza>\$arrComandos\s*=\s*(?:\[\s*\]|array\s*\(\s*\))\s*;)"
    r"|(?P<atribuicao>\$\w+)\s*=\s*(?!=)(?P<valor>(?:false|true)\s*(?=;))?"
    r"|[{};]"
)
RE_COMPARACAO = re.compile(
    r"""(\$\w+(?:\[['"]\w+['"]\])?|PaginaSEI::GET\(['"]acao['"]\))\s*"""
    r"""(===|==|!==|!=)\s*(['"])([\w-]+)\3"""
)
RE_ATRIBUTO = re.compile(
    r"""(?:^|\s)([\w:-]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|[^\s"']+))?""", re.IGNORECASE
)
RE_OCULTO = re.compile(r"(?:^|;)\s*(?:display\s*:\s*none|visibility\s*:\s*hidden)\s*(?:!important\s*)?(?:;|$)", re.I)
RE_ACCESSKEY = re.compile(r"""(?<![\w-])accesskey\s*=\s*(?:\\?["']([^"'\\]*)\\?["']|([^\s"'<>]+))""", re.IGNORECASE)
RE_TECLA_DESTACADA = re.compile(r"<span\s+class\s*=\s*\\?[\"']infraTeclaAtalho\\?[\"']\s*>([^<]*)</span>", re.IGNORECASE)
RE_BARRA_INFERIOR_SEM_FILTRO = re.compile(r"montarBarraComandosInferior\s*\(\s*\$arrComandos\s*\)")
# Listas de padrao-interacao-telas-sei.md, conferidas por test_shortcut_catalog_matches_reference.
TECLAS_EXCLUIDAS = {"c", "d", "e", "f"}
LETRA_PADRAO_COMANDO = {
    "Pesquisar": "P", "Novo": "N", "Nova": "N", "Salvar": "S", "Cancelar": "a", "Fechar": "a",
    "Excluir": "x", "Desativar": "t", "Reativar": "R", "Imprimir": "I", "Transportar": "T",
    "Voltar": "V", "Limpar": "L", "Cadastrar": "s", "Concluir": "u", "Remover": "m",
    "Gerar Planilha": "G", "Adicionar": "o", "Validar": "V",
}
PADRAO_POR_TEXTO = {nome.casefold(): letra for nome, letra in LETRA_PADRAO_COMANDO.items()}
# Texto montado em PHP (<?= ?> ou concatenacao) so existe na execucao: sem letra destacada, nao gera P13.
RE_TEXTO_DINAMICO = re.compile(r"<\?|'\s*\.")
# Botao em comentario nao chega a tela: linha iniciada por //, bloco /* */ iniciado na linha e <!-- -->.
RE_COMENTARIO = re.compile(r"^[ \t]*//[^\n]*|^[ \t]*/\*.*?\*/|<!--.*?-->", re.MULTILINE | re.DOTALL)


def build_issue(code, rule, message, content, match=None):
    line = None
    if match is not None:
        line = content[:match.start()].count("\n") + 1
    return {"codigo": code, "regra": rule, "mensagem": message, "linha": line}


def _codigo(content, mascarar_strings=False):
    """Preserva posições, inclusive em PHP embutido nos atributos HTML."""
    tokens = re.compile(
        r"""'(?:\\.|[^'\\])*'|"(?:\\.|[^"\\])*"|<!--.*?-->|/\*.*?\*/|(?<!:)//[^\n]*|#(?!\[)[^\n]*""", re.S)
    def substituir(m):
        if not mascarar_strings and m[0][0] in "'\"":
            return m[0]
        return re.sub(r"[^\n]", " ", m[0])
    return tokens.sub(substituir, content)


def _php_executavel(content):
    """Mantém as posições do PHP e exclui HTML e JavaScript entre os blocos."""
    if "<?" not in content:
        return _codigo(content, True)
    partes = []
    inicio = 0
    while (abertura := content.find("<?", inicio)) >= 0:
        partes.append(re.sub(r"[^\n]", " ", content[inicio:abertura]))
        inicio = _pular_php(content, abertura)
        partes.append(_codigo(content[abertura:inicio], True))
    partes.append(re.sub(r"[^\n]", " ", content[inicio:]))
    return "".join(partes)


def _fim_do_bloco(codigo, abertura):
    nivel = 0
    for chave in re.compile(r"[{}]").finditer(codigo, abertura):
        nivel += 1 if chave[0] == "{" else -1
        if not nivel:
            return chave.end()
    return len(codigo)


def _catch_encerra(codigo, inicio, guarda, fim):
    """A guarda do try vale depois dele quando nenhum catch deixa a pagina seguir sem ela.

    processarExcecao termina em die (InfraPagina::montarPaginaErro), salvo com
    validacao pendente ou barra de progresso.
    """
    if "BarraProgresso" in codigo or "lancarValidac" in codigo[inicio:guarda]:
        return False
    encerra = False
    while bloco := RE_CATCH.match(codigo, fim):
        fim = _fim_do_bloco(codigo, bloco.end() - 1)
        corpo = codigo[bloco.end():fim - 1]
        # So comandos do primeiro nivel executam sempre.
        while re.search(r"\{[^{}]*\}", corpo):
            corpo = re.sub(r"\{[^{}]*\}", ";", corpo)
        encerra = bool(re.search(
            r"(?:^|;)\s*(?:(?:throw|return|exit|die)\b|\w+::getInstance\(\)->processarExcecao\(\s*"
            + re.escape(bloco[1]) + r"\s*\))", corpo))
        if not encerra:
            return False
    return encerra and not re.match(r"\s*finally\b", codigo[fim:fim + 80])


def _guardas(content):
    """Achados P1 e P2. A chave "aviso" marca o que depende de confirmacao."""
    codigo = _php_executavel(content)
    eventos = re.compile(
        r"(?P<link>" + SESSAO + r"validarLink\s*\(\s*(?:null\s*)?\))"
        r"|(?P<permissao>" + SESSAO + r"validarPermissao\s*\()"
        r"|(?P<acao>(?:->|::)\s*(?:cadastrar|alterar|excluir|desativar|reativar|consultar|listar|contar|bloquear|remover|atualizar)\w*\s*\()"
        r"|(?P<caso>\bcase\b[^:;]*:)|(?P<saida>\b(?:break|return|exit|die|throw)\b)|[{}]")
    link = permissao = False
    recurso = None
    erros = []
    blocos = []
    caso = None
    viu_link = viu_permissao = externa = False
    guarda = 0
    for m in eventos.finditer(codigo):
        if m[0] == "{":
            antes = content[max(0, m.start() - 200):m.start()]
            funcao = re.search(r"\bfunction\b[^;{}]*$", codigo[:m.start()])
            tentativa = m.end() if re.search(r"\btry\s*$", antes) else None
            # Um switch por tipo ou situacao, dentro da acao, nao despacha acao.
            despacho = re.search(r"\bswitch\s*\(([^{}]*)\)\s*$", antes)
            acao = bool(despacho) and "acao" in despacho[1].lower()
            blocos.append((link, permissao, recurso, caso, tentativa, acao, bool(funcao)))
            caso = None
        elif m[0] == "}" and blocos:
            *anterior, caso, tentativa, _, _ = blocos.pop()
            if tentativa is None or not _catch_encerra(codigo, tentativa, guarda, m.end()):
                link, permissao, recurso = anterior
        elif any(bloco[-1] for bloco in blocos):
            continue
        elif m["caso"] and blocos:
            link, permissao, recurso, *_ = blocos[-1]
            rotulo = content[m.start():m.end()]
            caso = rotulo if blocos[-1][-2] or re.search(r"""['"]md_""", rotulo) else None
        elif m["link"] or m["permissao"]:
            if re.search(r"\b(?:if|elseif|while)\s*\([^;{}]*\)\s*$", codigo[:m.start()]):
                continue
            guarda = m.start()
            if m["link"]:
                link = viu_link = True
                externa = m[0].lower().startswith("sessaoseiexterna")
                continue
            if m[0].lower().startswith("sessaoseiexterna"):
                continue  # Sempre devolve true: nao autoriza.
            argumento = content[m.end():].split(")", 1)[0].strip()
            literal = re.fullmatch(r"""['"]([^'"]+)['"]""", argumento)
            if not link:
                erros.append(build_issue("P002", "P2", "validarPermissao antes de validarLink", content, m))
            elif argumento and argumento not in ("''", '""', "null"):
                # Sem literal, a permissao cobre a acao recebida, e outra permissao so soma.
                if literal and not (permissao and recurso is None):
                    recurso = (recurso or ()) + (literal[1],)
                else:
                    recurso = None
                permissao = viu_permissao = True
        elif m["acao"] and re.search(r"\bInfraArray\s*$", codigo[:m.start()]):
            continue
        elif m["acao"] or (caso and m["saida"]):
            if not link:
                erros.append(build_issue("P001", "P1", "acao sem validarLink", content, m))
            if not permissao:
                erros.append(build_issue("P002", "P2", "acao sem validarPermissao do recurso correspondente", content, m))
            elif caso and recurso and not any(re.search(rf"""['"]{re.escape(r)}(?:_\w+)?['"]""", caso) for r in recurso):
                # C4: a acao normalmente corresponde ao recurso. Escrita sob outro recurso continua bloqueando.
                erro = build_issue("P002", "P2", f"recurso {', '.join(recurso)} difere da acao; confirmar a associacao no SIP", content, m)
                erros.append(erro if RE_WRITE_GET.search(caso) else {**erro, "aviso": True})
    if not viu_link and not any(e["codigo"] == "P001" for e in erros):
        erros.append(build_issue("P001", "P1", "validarLink ausente", content))
    if externa and not viu_permissao:
        # A permissao do SIP nao vale na sessao externa. A prova e o filtro pelo usuario externo ou o dado publico.
        erros = [e for e in erros if e["codigo"] != "P002"]
        filtro = RE_FILTRO_EXTERNO.search(codigo)
        texto = "confirmar que o filtro cobre cada acao" if filtro else "sem filtro pelo usuario externo; comprovar dado publico"
        erro = build_issue("P002", "P2", "pagina externa: " + texto, content, filtro)
        erros.append({**erro, "aviso": True} if filtro else erro)
    elif not viu_permissao and not any(e["codigo"] == "P002" for e in erros):
        erros.append(build_issue("P002", "P2", "validarPermissao ausente", content))
    return erros


def validar_p1(content):
    return next((e for e in _guardas(content) if e["codigo"] == "P001"), None)


def validar_p2(content):
    return next((e for e in _guardas(content) if e["codigo"] == "P002"), None)


def validar_p3(path):
    try:
        raw = open(path, "rb").read()
    except Exception:
        return None
    if raw.startswith(b"\xef\xbb\xbf"):
        return {"codigo": "P003", "regra": "P3", "mensagem": "arquivo com BOM UTF-8", "linha": None}
    try:
        text = raw.decode("utf-8")
    except UnicodeDecodeError:
        return None
    for chunk in (text[i:i + 1024] for i in range(0, len(text), 1024)):
        try:
            chunk.encode("iso-8859-1")
        except UnicodeEncodeError:
            return {"codigo": "P003", "regra": "P3", "mensagem": "arquivo contem caracteres nao convertiveis para Latin-1", "linha": None}
    return None


def _pular_php(content, i):
    """Avanca do inicio de '<?' ate logo apos '?>', respeitando strings PHP."""
    j = i + 2
    n = len(content)
    quote = None
    while j < n:
        ch = content[j]
        if quote:
            if ch == "\\" and j + 1 < n:
                j += 2
                continue
            if ch == quote:
                quote = None
            j += 1
            continue
        if ch in ("'", '"'):
            quote = ch
            j += 1
            continue
        if ch == "?" and j + 1 < n and content[j + 1] == ">":
            return j + 2
        j += 1
    return n


def iterar_form_actions(content):
    """Extrai action de formulário e href de âncora, inclusive com PHP embutido."""
    n = len(content)
    for m in re.finditer(r"<(form|a)\b", content, re.I):
        formulario = m[1].lower() == "form"
        atributo = RE_FORM_ATTR_ACTION if formulario else re.compile(r"\bhref\s*=", re.I)
        i = m.end()
        linha = content[:m.start()].count("\n") + 1
        while i < n:
            if content[i:i + 2] == "<?":
                i = _pular_php(content, i)
                continue
            ch = content[i]
            if ch == ">":
                break
            if ch in ("'", '"'):
                q = ch
                i += 1
                while i < n:
                    if content[i:i + 2] == "<?":
                        i = _pular_php(content, i)
                        continue
                    if content[i] == q:
                        i += 1
                        break
                    i += 1
                continue
            am = atributo.match(content, i)
            if am and (i == m.end() or content[i - 1].isspace() or content[i - 1] in ("'", '"')):
                j = am.end()
                while j < n and content[j].isspace():
                    j += 1
                if j < n and content[j] in ("'", '"'):
                    q = content[j]
                    val_start = j + 1
                    j = val_start
                    while j < n:
                        if content[j:j + 2] == "<?":
                            j = _pular_php(content, j)
                            continue
                        if content[j] == q:
                            break
                        j += 1
                    action = content[val_start:j]
                    variavel = re.fullmatch(r"<\?=\s*(\$\w+)\s*\?>", action)
                    valor = _valor_atribuido(variavel[1], content[:m.start()]) if variavel else None
                    if re.search(r"(?:\?|&(?:amp;)?)acao=", action, re.I) or (
                            variavel and (formulario or valor and re.search(r"(?:\?|&(?:amp;)?)acao=", valor, re.I))):
                        yield {"action": action, "linha": linha, "posicao": m.start(), "fim": j}
                    i = j + 1
                    continue
                valor = re.match(r"[^\s>]+", content[j:])
                if formulario and valor and re.search(r"(?:\?|&(?:amp;)?)acao=", valor[0], re.I):
                    yield {"action": valor[0], "linha": linha, "posicao": m.start(), "fim": j + len(valor[0])}
                    i = j + len(valor[0])
                    continue
            i += 1


def _valor_atribuido(nome, anterior):
    atribuicoes = list(re.finditer(re.escape(nome) + r"\s*=(?![=>])", _codigo(anterior, True)))
    if not atribuicoes:
        return None
    inicio = atribuicoes[-1].end()
    fim = _codigo(anterior[inicio:], True).find(";")
    return anterior[inicio:inicio + fim if fim >= 0 else None].strip()


def _assinado(expressao, anterior):
    expressao = re.sub(r"^<\?(?:php\s+echo|=)\s*|\s*;?\s*\?>$", "", expressao.strip())
    # Um atributo PHP pode encerrar a URL e iniciar outro atributo HTML na mesma expressão.
    expressao = re.split(r"""\s*\.\s*['"]"\s+\w[\w-]*\s*=\s*["']""", expressao, maxsplit=1)[0]
    # Em HTML montado por concatenação, as aspas pertencem ao literal de abertura e fechamento.
    expressao = re.sub(r"""^['"]\s*\.\s*|\s*\.\s*['"]$""", "", expressao)
    if re.fullmatch(r"\$\w+", expressao):
        expressao = _valor_atribuido(expressao, anterior) or ""
    while (involucro := RE_INVOLUCRO_LINK.match(expressao)) and _fecha_no_fim(expressao, involucro.end() - 1):
        expressao = expressao[involucro.end():expressao.rindex(")")].strip()
    assinatura = RE_ASSINAR_LINK.match(expressao)
    return bool(assinatura) and _fecha_no_fim(expressao, assinatura.end() - 1)


def _fecha_no_fim(expressao, abertura):
    codigo = _codigo(expressao, True)
    nivel = 0
    for pos in range(abertura, len(codigo)):
        nivel += (codigo[pos] == "(") - (codigo[pos] == ")")
        if not nivel:
            return not codigo[pos + 1:].strip()
    return False


def _base_assinada(variavel, seguinte):
    """A URL-base so dispensa achado quando todo uso dela, ate a proxima atribuicao inclusive, entra em assinarLink()."""
    nome = re.escape(variavel) + r"\b"
    nova = re.search(nome + r"\s*=(?![=>])[^;]*", seguinte)
    trecho = seguinte[:nova.end()] if nova else seguinte
    usos = [trecho[:uso.start()] for uso in re.finditer(nome + r"(?!\s*\.?=(?![=>]))", trecho)]
    return bool(usos) and all(re.search(r"->\s*assinarLink\s*\(\s*$", antes) for antes in usos)


def _p4(content):
    codigo = _codigo(content)
    destinos = list(iterar_form_actions(codigo))
    for destino in destinos:
        if not _assinado(destino["action"], codigo[:destino["posicao"]]):
            yield {"codigo": "P004", "regra": "P4", "mensagem": "acao exposta sem assinarLink()", "linha": destino["linha"]}
    for match in re.finditer(r"""(?<![\w-])href\s*=\s*([^'"\s>]+)""", codigo, re.I):
        if re.search(r"(?:\?|&(?:amp;)?)acao=", match[1], re.I):
            yield build_issue("P004", "P4", "acao exposta sem assinarLink()", codigo, match)
    for match in re.finditer(r"""['"](?:[\w./-]*\.php\?|[?])(?:[^'"\n]*?&(?:amp;)?)?acao=""", codigo, re.I):
        if any(f["posicao"] <= match.start() < f["fim"] for f in destinos):
            continue
        anterior = codigo[:match.start()]
        if re.search(r"(?:[\w-]+-action|title|alt|data-[\w-]+)\s*=\s*$", anterior, re.I):
            continue
        if re.search(r"->\s*assinarLink\s*\(\s*$", anterior):
            continue
        if re.search(r"\baction\s*=\s*['\"]\s*<\?(?:php\s+echo|=)\s*$", anterior):
            continue
        atribuicao = re.search(r"(\$\w+)\s*=\s*$", anterior)
        if atribuicao and _base_assinada(atribuicao[1], codigo[match.end():]):
            continue
        if not re.search(r"(?:\b(?:href|action|location(?:\.href)?)\s*=|\$\w+\s*=|(?:echo|print)\s+)\s*$", anterior, re.I):
            continue
        yield build_issue("P004", "P4", "acao exposta sem assinarLink()", codigo, match)


def validar_p4(content):
    return next(_p4(content), None)


def validar_p5(content):
    match = RE_REQUEST.search(content)
    if match:
        return build_issue("P005", "P5", "$_REQUEST usado em pagina", content, match)
    return None


def validar_p6(content):
    match = RE_GET_POST_DIRECT.search(content)
    if match:
        return build_issue("P006", "P6", "$_GET/$_POST direto sem normalizacao explicita", content, match)
    return None


def validar_p7(content):
    has_ui = any(token in content for token in ["href=", "<button", "infraButton", "botaoSEI"])
    if has_ui and not RE_VERIFICAR_PERMISSAO.search(content):
        return build_issue("P007", "P7", "UI de acao sem verificarPermissao() condicional", content)
    return None


def validar_p8(content):
    """Devolve (issue, severidade) ou None.

    Segue a variavel ate a atribuicao que a originou. Origem ja tratada por
    tratarHTML() nao gera achado; origem em entrada HTTP e erro; origem
    desconhecida fica em aviso, para nao bloquear em cima de heuristica.
    """
    if not RE_ECHO_PRINT.search(content):
        return None
    linhas = content.split("\n")
    for index, line in enumerate(linhas, start=1):
        alvo = RE_ECHO_VAR.search(line)
        if not alvo:
            continue
        if RE_TRATAR_HTML.search(line):
            continue
        variavel = alvo.group(1)
        origem = None
        atribuicao = re.compile(r"^\s*" + re.escape(variavel) + r"\s*=\s*(.+?);", re.MULTILINE)
        for anterior in atribuicao.finditer("\n".join(linhas[:index - 1])):
            origem = anterior.group(1)
        if origem is not None and RE_TRATAR_HTML.search(origem):
            continue
        confirmada = origem is not None and RE_FONTE_CONFIRMADA.search(origem)
        if origem is None:
            confirmada = any(token in line for token in ("$_GET", "$_POST", "$str", "getStr"))
        if confirmada:
            return {"codigo": "P008", "regra": "P8", "mensagem": "saida HTML com entrada HTTP sem tratarHTML()", "linha": index}, "erro"
        return {"codigo": "P008", "regra": "P8", "mensagem": "saida HTML com variavel de origem nao confirmada", "linha": index}, "aviso"
    return None


def validar_p9(content):
    """Devolve (issue, severidade) ou None.

    Fluxo confirmado (a origem que alcanca o sink e resposta de requisicao ou
    entrada HTTP) e erro. Variavel de origem desconhecida fica em aviso, para
    o auditor nao bloquear em cima de heuristica.
    """
    match = RE_INNER_HTML.search(content)
    if not match:
        return None
    alvo = RE_INNER_HTML_ALVO.search(content, match.start())
    origem = alvo.group(1) if alvo else ""
    confirmado = bool(RE_FONTE_CONFIRMADA.search(origem))
    if not confirmado and origem:
        atribuicao = re.compile(r"\b" + re.escape(origem) + r"\s*=\s*([^;\n]+)")
        for anterior in atribuicao.finditer(content[:match.start()]):
            if RE_FONTE_CONFIRMADA.search(anterior.group(1)):
                confirmado = True
                break
    if confirmado:
        return build_issue("P009", "P9", "innerHTML/document.write recebe resposta ou entrada HTTP sem tratamento", content, match), "erro"
    return build_issue("P009", "P9", "innerHTML/document.write com variavel de origem nao confirmada", content, match), "aviso"


def validar_p10(content):
    match = RE_HREF_ACTION.search(content) or RE_JS_ACTION.search(content)
    if not match:
        return None
    snippet = content[match.start():match.end() + 120]
    if RE_WRITE_GET.search(snippet):
        return build_issue("P010", "P10", "mutacao de estado por GET/JS exige revisao", content, match)
    return None


def condicao_simples(expressao):
    """Extrai apenas restricoes que permitem demonstrar exclusao entre dois if."""
    expressao = expressao.strip()
    flag = re.fullmatch(r"(!?)\s*(\$\w+)", expressao)
    if flag:
        return flag[2], not flag[1], True
    booleano = re.fullmatch(r"(\$\w+)\s*(===|==|!==|!=)\s*(true|false)", expressao)
    if booleano:
        return booleano[1], booleano[2].startswith("=") == (booleano[3] == "true"), True
    comparacao = RE_COMPARACAO.fullmatch(expressao)
    if comparacao:
        return comparacao[1].replace('"', "'"), comparacao[2].startswith("="), comparacao[4]
    return None


def modos_por_elemento(content, elementos):
    """Registra os ramos ativos e as reinicializacoes da barra em uma passada.

    Cada bloco guarda (grupo, ramo, condicao). O grupo identifica a cadeia
    if/elseif/else ou o switch. O ramo distingue alternativas da mesma cadeia.
    Uma nova atribuicao muda a versao da variavel nas condicoes seguintes.
    """
    blocos = []
    modos = {}
    limpezas = []
    atribuicoes = {}
    sem_chaves = False
    eventos = iter(RE_FLUXO.finditer(content))
    evento = next(eventos, None)
    cadeia = None
    condicoes_iniciais = {}
    for posicao, *_ in elementos:
        while evento and evento.start() < posicao:
            tipo = evento.lastgroup
            if evento["ramo"] or evento["else"]:
                if tipo == "else" or evento["ramo"].startswith("else"):
                    grupo = cadeia
                else:
                    grupo = evento.start()
                condicao = condicao_simples(evento["condicao"]) if evento["condicao"] else None
                if condicao and condicao[0] in atribuicoes:
                    condicao = ((condicao[0], len(atribuicoes[condicao[0]])), *condicao[1:])
                if grupo == evento.start():
                    condicoes_iniciais[grupo] = condicao
                elif tipo == "else" and condicoes_iniciais.get(grupo):
                    nome, igual, valor = condicoes_iniciais[grupo]
                    condicao = (nome, not igual, valor)
                blocos.append((grupo, evento.start(), condicao))
                sem_chaves = not evento[0].endswith("{")
            elif evento[0] == ";" and sem_chaves:
                cadeia = blocos.pop()[0]
                sem_chaves = False
            elif evento[0] == "{":
                blocos.append((None, None, None))
            elif evento[0] == "}" and blocos:
                cadeia = blocos.pop()[0]
            elif tipo == "case" and blocos:
                # Sem break, o proximo case tambem pode executar.
                grupo, ramo, _ = blocos[-1]
                if ramo is None:
                    blocos[-1] = (grupo or evento.start(), evento.start(), None)
            elif tipo == "saida" and blocos:
                grupo, _, _ = blocos[-1]
                if grupo is not None:
                    blocos[-1] = (grupo, None, None)
            elif evento["atribuicao"]:
                valor = evento["valor"].strip() if evento["valor"] else None
                atribuicoes.setdefault(evento["atribuicao"], []).append((tuple(blocos), valor))
            elif tipo == "limpeza":
                limpezas.append((evento.start(), tuple(blocos)))
            evento = next(eventos, None)
        modos[posicao] = tuple(blocos)
    return modos, limpezas, atribuicoes


def no_mesmo_modo(primeiro, segundo):
    """So descarta a colisao quando os ramos ou as condicoes se excluem."""
    for grupo, ramo, condicao in primeiro:
        for outro_grupo, outro_ramo, outra in segundo:
            if grupo is not None and grupo == outro_grupo and ramo != outro_ramo:
                return False
            if condicao and outra and condicao[0] == outra[0]:
                if condicao[2] == outra[2] and condicao[1] != outra[1]:
                    return False
                if condicao[1] and outra[1] and condicao[2] != outra[2]:
                    return False
    return True


def desabilitado_no_modo(primeiro, segundo, atribuicoes):
    """Verifica se o modo do primeiro botao impede a habilitacao do segundo."""
    for _, _, condicao in segundo:
        if not condicao or not isinstance(condicao[0], tuple) or condicao[2] is not True:
            continue
        nome, versao = condicao[0]
        esperado = "true" if condicao[1] else "false"
        for ramos, valor in reversed(atribuicoes[nome][:versao]):
            if not no_mesmo_modo(ramos, primeiro) or not no_mesmo_modo(ramos, segundo):
                continue
            # Uma atribuicao posterior possivel pode reabilitar o botao.
            if valor is None or valor == esperado:
                break
            ativos = primeiro + segundo
            if all(ramo in ativos or (ramo[2] is not None and any(ramo[2] == ativo[2] for ativo in ativos))
                   for ramo in ramos):
                return True
    return False


def acionavel(atributos):
    """Considera apenas atributos literais da tag, inclusive em HTML escapado."""
    for atributo in RE_ATRIBUTO.finditer(atributos.replace(r'\"', '"')):
        nome = atributo[1].lower()
        if nome in ("disabled", "hidden"):
            return False
        if nome == "style" and RE_OCULTO.search(atributo[2] or atributo[3] or ""):
            return False
    return True


def listar_elementos_atalho(content):
    """Devolve (posicao, fim, tag, atributos, interno, texto) de button, label e input de botao, em ordem."""
    elementos = [
        (m.start(), m.end(), m.group(1).lower(), m.group(2), m.group(3), re.sub(r"<[^>]*>", "", m.group(3)))
        for m in RE_ELEMENTO_ATALHO.finditer(content)
    ]
    for m in RE_INPUT_BOTAO.finditer(content):
        if RE_TIPO_BOTAO.search(m.group(1)):
            valor = RE_VALUE.search(m.group(1))
            elementos.append((m.start(), m.end(), "input", m.group(1), "", valor.group(1) if valor else ""))
    return sorted(elementos)


def _barra_tem_tecla(content):
    """Le so os comandos postos em $arrComandos: tecla em rotulo ou botao fora da barra nao se repete no rodape."""
    codigo = _php_executavel(content)
    for comando in re.finditer(r"\$arrComandos\b[^;]*", codigo):
        origens = [comando]
        for variavel in set(re.findall(r"\$\w+", comando[0])) - {"$arrComandos"}:
            origens.extend(re.finditer(re.escape(variavel) + r"\s*\.?=(?![=>])[^;]*", codigo))
        for origem in origens:
            trecho = content[origem.start():origem.end()]
            if any(tecla[1] or tecla[2] for tecla in RE_ACCESSKEY.finditer(trecho)):
                return True
            # Comando montado por outra funcao: a tecla nao esta visivel aqui.
            if not re.search(r"['\"]", trecho) and re.search(r"=\s*(?!array\b)[\w$][^;]*\(", trecho):
                return True
    return False


def validar_atalhos(content):
    """Devolve (contextuais, avisos) das regras P11 a P16.

    P11 a P15 sao objetivas e pesam pelo contexto da acao. P16 e heuristica,
    porque o arquivo junta todos os modos da pagina, e fica sempre em aviso.
    Rotulo sem tecla, com ou sem accesskey="", segue o core e nao gera achado.
    """
    contextuais = []
    avisos = []
    elementos_por_letra = {}

    def linha(posicao):
        return content[:posicao].count("\n") + 1

    def issue(code, rule, message, posicao):
        return {"codigo": code, "regra": rule, "mensagem": message, "linha": linha(posicao)}

    comentarios = [(m.start(), m.end()) for m in RE_COMENTARIO.finditer(content)]

    elementos = listar_elementos_atalho(content)
    modos, limpezas, atribuicoes = modos_por_elemento(content, elementos) if elementos else ({}, [], {})
    for posicao, _, tag, atributos, interno, texto in elementos:
        if any(inicio <= posicao < fim for inicio, fim in comentarios):
            continue
        texto = re.sub(r"\s+", " ", texto).strip().rstrip(":")
        chave = RE_ACCESSKEY.search(atributos)
        destaque = RE_TECLA_DESTACADA.search(interno)

        letra = (chave.group(1) or chave.group(2) or "") if chave else ""
        if letra == "":
            if destaque:
                contextuais.append(issue("P013", "P13", f"letra destacada sem accesskey em '{texto}'", posicao))
            continue

        if len(letra) != 1:
            contextuais.append(issue("P012", "P12", f"accesskey '{letra}' em '{texto}' deve ter um caractere", posicao))
            continue
        if letra.lower() in TECLAS_EXCLUIDAS:
            contextuais.append(issue("P011", "P11", f"accesskey '{letra}' em '{texto}': tecla excluida por conflito com o navegador", posicao))
        elif not (letra.isascii() and letra.isalpha()):
            contextuais.append(issue("P011", "P11", f"accesskey '{letra}' em '{texto}': use uma letra de A a Z testada nos tres navegadores", posicao))
        dinamico = destaque is None and RE_TEXTO_DINAMICO.search(interno)
        if tag != "input" and not dinamico and (destaque is None or destaque.group(1) != letra):
            destacada = destaque.group(1) if destaque else "nenhuma"
            contextuais.append(issue("P013", "P13", f"accesskey '{letra}' difere da letra destacada ({destacada}) em '{texto}'", posicao))
        padrao = PADRAO_POR_TEXTO.get(texto.casefold())
        if tag != "label" and padrao is not None and letra != padrao:
            contextuais.append(issue("P014", "P14", f"'{texto}' usa a letra padrao '{padrao}', nao '{letra}'", posicao))

        if not acionavel(atributos):
            continue
        anteriores = elementos_por_letra.setdefault(letra.lower(), [])
        repetidos = set()
        for outro, inicio, na_barra in anteriores:
            primeiro, segundo = modos[inicio], modos[posicao]
            if not no_mesmo_modo(primeiro, segundo):
                continue
            if desabilitado_no_modo(primeiro, segundo, atribuicoes):
                continue
            if na_barra and any(inicio < ponto < posicao and segundo[:len(ramos)] == ramos
                                for ponto, ramos in limpezas):
                continue
            repetidos.add(outro)
        na_barra = re.search(r"""\$arrComandos\s*\[\s*\]\s*=\s*["']\s*$""", content[max(0, posicao - 128):posicao])
        anteriores.append((texto, posicao, bool(na_barra)))
        if repetidos:
            outros = ", ".join(sorted(f"outro '{t}'" if t == texto else f"'{t}'" for t in repetidos))
            avisos.append(issue("P016", "P16", f"letra '{letra}' de '{texto}' tambem usada em {outros}; confirmar se estao visiveis e habilitados no mesmo modo", posicao))

    barra = RE_BARRA_INFERIOR_SEM_FILTRO.search(content)
    if barra and _barra_tem_tecla(content):
        contextuais.append(issue("P015", "P15", "barra inferior recebe $arrComandos com accesskey; usar preg_replace('/ accesskey=\"[^\"]*\"/', '', $arrComandos)", barra.start()))

    return contextuais, avisos


def formatar_markdown(file_results, verdict):
    sep = "━" * 54
    lines = [f" {SKILL_NAME} v{VERSION}", sep]

    all_errors = []
    for result in file_results:
        for error in result.get("erros", []):
            all_errors.append({**error, "file": result["file"]})

    if all_errors:
        lines.append("\n BLOQUEIOS")
        for error in all_errors:
            suffix = f" (linha {error['linha']})" if error.get("linha") else ""
            lines.append(f"  ✗ {error['file']}: {error['codigo']} — {error['mensagem']}{suffix}")
        lines.append(sep)

    for result in file_results:
        errors = result.get("erros", [])
        warnings = result.get("avisos", [])
        if errors:
            lines.append(f"\n✗ {result['file']}")
            for error in errors:
                suffix = f" (linha {error['linha']})" if error.get("linha") else ""
                lines.append(f"   ✗ {error['codigo']} — {error['mensagem']}{suffix}")
        if warnings:
            lines.append(f"\n⚠ {result['file']}")
            for warning in warnings:
                suffix = f" (linha {warning['linha']})" if warning.get("linha") else ""
                lines.append(f"   ⚠ {warning['codigo']} — {warning['mensagem']}{suffix}")
        if not errors and not warnings:
            lines.append(f"\n✓ {result['file']} — conformidade total")
        lines.append(sep)
    total_errors = sum(len(item.get("erros", [])) for item in file_results)
    total_warnings = sum(len(item.get("avisos", [])) for item in file_results)
    lines.append(f"\nRESUMO  Erros: {total_errors}  |  Avisos: {total_warnings}")
    lines.append(f"Veredito: {verdict}")
    return "\n".join(lines)


def formatar_json(file_results, verdict):
    all_errors = []
    all_warnings = []
    for result in file_results:
        for error in result.get("erros", []):
            error["file"] = result["file"]
            all_errors.append(error)
        for warning in result.get("avisos", []):
            warning["file"] = result["file"]
            all_warnings.append(warning)
    return {
        "skill": SKILL_NAME,
        "version": VERSION,
        "timestamp": datetime.now(timezone.utc).isoformat(),
        "results": file_results,
        "stats": {"arquivos": len(file_results), "erros": len(all_errors), "avisos": len(all_warnings)},
        "verdict": verdict,
    }


def determinar_verdict(file_results):
    if not file_results:
        return "BLOCK"
    if any(result.get("erros") for result in file_results):
        return "BLOCK"
    if any(result.get("avisos") for result in file_results):
        return "WARN"
    return "PASS"


def audit_file(path, pagina_nova=False):
    try:
        content = open(path, "r", encoding="utf-8", errors="replace").read()
    except Exception as error:
        return {"file": os.path.basename(path), "erros": [{"codigo": "P000", "regra": "?", "mensagem": f"Erro ao ler arquivo: {error}"}], "avisos": [], "status": "BLOCK"}

    errors = []
    warnings = []

    for issue in _guardas(content):
        (warnings if issue.pop("aviso", False) else errors).append(issue)
    errors.extend(_p4(content))

    p3 = validar_p3(path)
    if p3:
        errors.append(p3)

    for validator in (validar_p5, validar_p10):
        result = validator(content)
        if result:
            errors.append(result)

    # P6 e P8: erro em pagina nova, aviso em pagina preexistente.
    contextual = errors if pagina_nova else warnings

    result = validar_p6(content)
    if result:
        contextual.append(result)

    result = validar_p7(content)
    if result:
        warnings.append(result)

    p8 = validar_p8(content)
    if p8:
        contextual.append(p8[0])

    p9 = validar_p9(content)
    if p9:
        issue, severidade = p9
        (errors if severidade == "erro" else warnings).append(issue)

    atalhos_contextuais, atalhos_avisos = validar_atalhos(content)
    contextual.extend(atalhos_contextuais)
    warnings.extend(atalhos_avisos)

    status = "BLOCK" if errors else ("WARN" if warnings else "PASS")
    return {"file": os.path.basename(path), "path": path, "erros": errors, "avisos": warnings, "status": status}


def is_page_file(path):
    name = os.path.basename(path)
    if name.endswith("_css.php") or name.endswith("_js.php"):
        return False
    return name.endswith(".php") and ("_lista" in name or "_cadastro" in name or name in ["controlador.php", "index.php"])


def run_audit(input_path, output_format="markdown", pagina_nova=False):
    file_results = []
    if os.path.isfile(input_path):
        file_results.append(audit_file(input_path, pagina_nova))
    elif os.path.isdir(input_path):
        for name in os.listdir(input_path):
            current = os.path.join(input_path, name)
            if os.path.isfile(current) and is_page_file(current):
                file_results.append(audit_file(current, pagina_nova))
    elif "," in input_path:
        for raw_path in input_path.split(","):
            current = raw_path.strip()
            if os.path.exists(current):
                file_results.append(audit_file(current, pagina_nova))
    elif os.path.exists(input_path):
        file_results.append(audit_file(input_path, pagina_nova))
    verdict = determinar_verdict(file_results)
    if output_format == "json":
        return formatar_json(file_results, verdict), file_results, verdict
    return formatar_markdown(file_results, verdict), file_results, verdict


def main():
    parser = argparse.ArgumentParser(description="sei-verificacao-pagina: auditor de pagina SEI")
    parser.add_argument("--input", required=True, help="Arquivo, diretorio, ou lista separada por virgula")
    parser.add_argument("--format", choices=["json", "markdown"], default="markdown", help="Formato de saida")
    parser.add_argument("--exit-code", action="store_true", help="Retorna exit code ao inves de imprimir output")
    parser.add_argument(
        "--pagina",
        choices=["nova", "existente"],
        default="existente",
        help="Contexto da acao: 'nova' quando a pagina esta sendo criada nesta mudanca (P6 e P8 bloqueiam), "
             "'existente' quando ja existia e esta sendo alterada (P6 e P8 avisam). Padrao: existente",
    )
    args = parser.parse_args()

    output, file_results, verdict = run_audit(args.input, args.format, args.pagina == "nova")

    if args.format == "json":
        print(json.dumps(output, ensure_ascii=False, indent=2))
    else:
        print(output)

    if args.exit_code:
        sys.exit({"PASS": 0, "WARN": 1, "BLOCK": 2}.get(verdict, 0))


if __name__ == "__main__":
    main()
