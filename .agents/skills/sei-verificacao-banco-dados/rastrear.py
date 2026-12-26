"""Reconstrução estática por versão. Lê texto e metadados, nunca executa SQL ou PHP."""
import argparse
from collections import Counter
import hashlib
import json
from pathlib import Path
import re
import sys

from audit import extract_php_calls, lista_literal, php_literal, referencia_coluna, scripts_modulo, split_php_args

NOME = r"[\w$#]+"
FRASE = re.compile(r"""'(?:\\.|''|[^'\\])*'|"(?:\\.|""|[^"\\])*" """.strip(), re.S)
FUNCAO = re.compile(r"\bfunction\s+(\w+)\s*\(([^)]*)\)[^{;]*\{", re.I)
HELPERS = {
    "adicionarColuna": "coluna", "alterarColuna": "coluna", "excluirColuna": "coluna",
    "adicionarChavePrimaria": "pk", "excluirChavePrimaria": "pk",
    "adicionarChaveEstrangeira": "fk", "excluirChaveEstrangeira": "fk",
    "criarIndice": "indice", "excluirIndice": "indice", "renomearIndice": "indice",
    "criarSequencialNativa": "sequencia", "processarIndicesChavesEstrangeiras": "processar",
}


def ler(arquivo):
    dados = arquivo.read_bytes()
    try:
        return dados.decode("utf-8-sig")
    except UnicodeDecodeError:
        return dados.decode("latin1")


def espacos(m):
    return re.sub(r"[^\n]", " ", m.group())


def sem_comentarios(texto, php=False):
    padrao = FRASE.pattern + r"|/\*.*?\*/|" + (r"(?://|#)[^\n]*" if php else r"--[^\n]*")
    return re.sub(padrao, lambda m: m.group() if m[0][0] in "'\"" else espacos(m), texto, flags=re.S)


def evento(tipo, tabela, nome, colunas=(), acao="criar", **dados):
    return dict(tipo=tipo, tabela=tabela, nome=nome, colunas=list(colunas), acao=acao, **dados)


def lacuna(motivo):
    return dict(tipo="lacuna", motivo=motivo)


def campos(lista):
    return [c.strip().split()[0] for c in lista.split(",") if c.strip()]


def definicao(tabela, parte):
    m = re.match(rf"constraint\s+({NOME})\s+", parte, re.I)
    nome = m[1] if m else ""
    corpo = parte[m.end():] if m else parte
    fk = re.match(rf"foreign\s+key\s*\(([^)]+)\)\s*references\s+({NOME})\s*\(([^)]+)\)", corpo, re.I)
    if fk:
        return evento("fk", tabela, nome, campos(fk[1]), referencia=fk[2], destino=campos(fk[3]))
    chave = re.match(rf"(primary\s+key|unique(?:\s+(?:index|key))?|index|key)\s*({NOME})?\s*\(([^)]+)\)", corpo, re.I)
    if chave:
        tipo = {"primary": "pk", "unique": "ak"}.get(chave[1].lower().split()[0], "indice")
        return evento(tipo, tabela, nome or chave[2] or "", campos(chave[3]))
    if re.match(r"check\b", corpo, re.I) and nome:
        return evento("check", tabela, nome)
    if not nome and re.match(rf"{NOME}\s+", corpo) and not re.match(r"(foreign|primary|check|unique)\b", corpo, re.I):
        return evento("coluna", tabela, corpo.split()[0])
    return lacuna("Definição não resolvida")


def itens_definicao(tabela, parte, linha):
    item = definicao(tabela, parte)
    yield linha, item
    if item["tipo"] == "coluna":
        ref = referencia_coluna(parte)
        if ref:
            linha += ref.pop("deslocamento")
            if not ref["destino"]:
                yield linha, dict(lacuna("Destino de REFERENCES não resolvido"), tabela=tabela, nome=item["nome"])
            else:
                yield linha, evento("fk", tabela, colunas=[item["nome"]], **ref)


def sql(texto, esquema=""):
    """Somente DDL. Nunca devolver texto bruto, valores ou comentários do dump."""
    texto = FRASE.sub(lambda m: espacos(m) if m[0].startswith("'") else m[0], sem_comentarios(texto))
    texto = re.sub(r'["`\[]([\w$#]+)["`\]]', r"\1", texto)
    for cmd in re.finditer(r"[^;]+", texto):
        trecho = cmd[0].strip()
        if not re.match(r"(create|alter|drop|rename)\s", trecho, re.I):
            continue
        inicio = cmd.start() + len(cmd[0]) - len(cmd[0].lstrip())
        linha = texto.count("\n", 0, inicio) + 1
        if esquema:
            trecho = re.sub(rf"(?<!\w){re.escape(esquema)}\.", "", trecho)
        if re.search(r"\b(?:table(?:\s+only)?|references|on|sequence|index)\s+\w+\.", trecho, re.I):
            yield linha, lacuna("Esquema diferente ou não identificado")
            continue
        m = re.match(rf"create\s+((?:global\s+)?temp(?:orary)?\s+)?table\s+(?:if\s+not\s+exists\s+)?({NOME})\s*\((.*)\)", trecho, re.I | re.S)
        if m:
            tabela = m[2]
            if tabela.startswith("seq_"):
                yield linha, evento("sequencia", tabela[4:], tabela)
                continue
            yield linha, evento("tabela", tabela, tabela, temporaria=bool(m[1]))
            pos = m.start(3)
            for parte in split_php_args(m[3]):
                pos = trecho.index(parte, pos)
                n = linha + trecho.count("\n", 0, pos)
                yield from itens_definicao(tabela, parte, n)
                pos += len(parte)
            continue
        m = re.match(rf"alter\s+table\s+(?:only\s+)?({NOME})\s+(.+)", trecho, re.I | re.S)
        if m:
            tab = m[1]
            pos = m.start(2)
            for parte in split_php_args(m[2]):
                pos = trecho.index(parte, pos)
                add = re.match(r"add\s+(?:column\s+)?(.+)", parte, re.I | re.S)
                drop = re.match(rf"drop\s+(column|constraint|index|foreign key)\s+(?:if exists\s+)?({NOME})", parte, re.I)
                ren = re.match(rf"rename\s+(?:(column|index|constraint)\s+({NOME})\s+)?to\s+({NOME})", parte, re.I)
                if add:
                    yield from itens_definicao(tab, add[1], linha + trecho.count("\n", 0, pos + add.start(1)))
                elif drop or ren:
                    achado = drop or ren
                    tipo = {"column": "coluna", "index": "indice", "constraint": "constraint",
                            "foreign key": "fk", "": "tabela"}[(achado[1] or "").lower()]
                    yield linha, evento(tipo, tab, achado[2] or tab, acao="remover" if drop else "renomear",
                                        novo=ren[3] if ren else "")
                elif re.match(r"(?:alter|modify)\s+", parte, re.I):
                    yield linha, evento("coluna", tab, re.sub(r"^(alter|modify)\s+(column\s+)?", "", parte, flags=re.I).split()[0], acao="alterar")
                else:
                    yield linha, lacuna("ALTER TABLE não resolvido")
                pos += len(parte)
            continue
        idx = re.match(rf"create\s+(?:unique\s+)?index\s+({NOME})\s+on\s+({NOME})\s*(?:using\s+\w+\s*)?\(([^)]+)\)", trecho, re.I)
        obj = re.match(rf"(create|drop)\s+(sequence|table|index)\s+(?:if exists\s+)?({NOME})(?:\s+on\s+({NOME}))?", trecho, re.I)
        ren = re.match(rf"rename\s+table\s+({NOME})\s+to\s+({NOME})", trecho, re.I)
        if idx:
            yield linha, evento("indice", idx[2], idx[1], campos(idx[3]))
        elif ren:
            yield linha, evento("tabela", ren[1], ren[1], acao="renomear", novo=ren[2])
        elif obj and not (obj[1].lower() == "create" and obj[2].lower() != "sequence"):
            tipo = {"sequence": "sequencia", "table": "tabela", "index": "indice"}[obj[2].lower()]
            if tipo == "tabela" and obj[3].startswith("seq_"):
                tipo = "sequencia"
            tabela = obj[4] or ("" if tipo == "indice" else obj[3].removeprefix("seq_"))
            yield linha, evento(tipo, tabela, obj[3], acao="remover" if obj[1].lower() == "drop" else "criar")
        else:
            yield linha, lacuna("DDL não resolvido")


def helper(nome, args):
    tipo = HELPERS[nome]
    acao = "remover" if nome.startswith("excluir") else "criar"
    if tipo == "processar":
        filtros = [lista_literal(a) for a in args]
        if None in filtros:
            return lacuna("Filtro de índices não resolvido")
        return dict(tipo=tipo, tabelas=None if args[0].lower() in ("", "null") else filtros[0],
                    ignoradas=filtros[1] if len(args) > 1 else [])
    valores = [php_literal(a) for a in args]
    if not all(re.fullmatch(r"\w+", v) for v in valores[:1 if tipo == "sequencia" else 2]):
        return lacuna("Identificador dinâmico")
    if tipo == "sequencia":
        return evento(tipo, valores[0].removeprefix("seq_"), valores[0])
    if len(args) < 2:
        return lacuna("Argumentos insuficientes")
    tab, obj = valores[:2]
    if acao == "remover" or tipo == "coluna":
        return evento(tipo, tab, obj, acao="alterar" if nome.startswith("alterar") else acao)
    if nome == "renomearIndice" and len(args) >= 3:
        return evento(tipo, tab, obj, acao="renomear", novo=valores[2])
    cols = lista_literal(args[2]) if len(args) > 2 else None
    if not cols:
        return lacuna("Colunas dinâmicas")
    if tipo == "fk":
        flag = args[5].lower() if len(args) >= 6 else "true"
        if len(args) < 5 or not lista_literal(args[4]) or not re.fullmatch(NOME, valores[3]):
            return lacuna("Destino da FK não resolvido")
        return evento(tipo, obj, tab, cols, referencia=valores[3], destino=lista_literal(args[4]),
                      indice={"true": True, "false": False}.get(flag))
    return evento(tipo, tab, obj, cols, via=nome)

def roteiro(texto, banco=None, entradas=None):
    """Expande apenas métodos chamados, preservando os locais das condições para conferência."""
    texto = sem_comentarios(texto, php=True)
    mascara = FRASE.sub(espacos, texto)
    metodos = {}
    for m in FUNCAO.finditer(mascara):
        nivel = 1
        for fim in re.finditer(r"[{}]", mascara[m.end():]):
            nivel += 1 if fim[0] == "{" else -1
            if not nivel:
                metodos[m[1]] = (m.end(), m.end()+fim.start(), re.findall(r"\$\w+", m[2]))
                break
    ordem, interrupcao = [], None
    for args, pos in extract_php_calls(texto, "setArrVersoes"):
        if not mascara.startswith("setArrVersoes", pos):
            continue
        inicio = texto.index(args[0], pos)
        for m in re.finditer(r"""['"]([\d.*]+)['"]\s*=>\s*['"](\w+)['"]""", args[0]):
            ordem.append((m[1], m[2], texto.count("\n", 0, inicio + m.start()) + 1))
    if not ordem:
        chamadas = list(re.finditer(r"""case\s*['"]([\d.]*)['"]\s*:\s*\$this->(instalarv\d+)\s*\(""", texto, re.I))
        historico = re.search(r"historicoVersoes\s*=\s*(.+?);", texto, re.S)
        versoes = lista_literal(historico[1]) if historico else []
        for i, chamada in enumerate(chamadas):
            if i:
                pos = chamadas[i-1].end()
                parada = re.search(r"\b(?:break|return|exit|die|throw)\b", mascara[pos:chamada.start()])
                if parada:
                    interrupcao = texto.count("\n", 0, pos+parada.start())+1
                    break
            metodo = chamada[2]
            versao = next((v for v in versoes or [] if "instalarv"+v.replace(".", "") == metodo), metodo)
            ordem.append((versao, metodo, texto.count("\n", 0, chamada.start(2)) + 1))
    if not ordem:
        if metodos:
            yield "indeterminada", [(0, lacuna("Sem ponto de entrada de versão reconhecido"))]
            return
        metodos["direto"] = (0, len(texto), [])
        ordem = [("direto", "direto", 1)]

    def visitar(metodo, valores, pilha):
        if metodo in pilha or metodo not in metodos:
            yield 0, lacuna("Método ausente ou recursivo")
            return
        ini, fim, parametros = metodos[metodo]
        corpo = texto[ini:fim]
        codigo = mascara[ini:fim]
        ramos = []
        for m in re.finditer(r"\bif\s*\(\s*Banco(?:SEI|Sip)::getInstance\(\)\s+instanceof\s+Infra"
                             r"(Oracle|MySql|PostgreSql|SqlServer)\s*\)\s*\{([^{}]*)\}\s*else\s*\{([^{}]*)\}",
                             codigo, re.I):
            for grupo in (2, 3):
                ramos.append((m.start(grupo), m.end(grupo), m[1].lower(), grupo == 2))
        variaveis = dict(zip(parametros, valores))
        acoes = []
        for m in re.finditer(r"""(\$\w+)\s*=\s*('(?:\\.|[^'\\])*'|"(?:\\.|[^"\\])*")\s*;""", corpo, re.S):
            if codigo[m.start()] == "$":
                acoes.append((m.start(), "atribuir", [m[1], m[2]]))
        for m in re.finditer(r"(\$\w+)\s*=\s*((?:array\s*\(.*?\)|\[.*?\]))\s*;", corpo, re.S | re.I):
            acoes.append((m.start(), "atribuir", [m[1], m[2]]))
        funcoes = set(re.findall(r"->\s*(\w+)\s*\(", codigo))
        for nome in funcoes.intersection(set(HELPERS) | set(metodos) | {"executarSql"}):
            for args, pos in extract_php_calls(corpo, nome):
                if codigo[pos:pos+len(nome)] == nome and codigo[:pos].rstrip().endswith("->"):
                    acoes.append((pos, nome, args))
        blocos = iter(re.finditer(r"\b(?:if|elseif|switch|foreach|while)\s*\([^{};]*\)\s*\{|else\s*\{|[{}]", codigo))
        bloco = next(blocos, None)
        condicoes = []
        for pos, nome, args in sorted(acoes):
            while bloco and bloco.start() < pos:
                if bloco[0] == "}":
                    if condicoes:
                        condicoes.pop()
                else:
                    condicoes.append(texto.count("\n", 0, ini+bloco.start())+1 if bloco[0] != "{" else 0)
                bloco = next(blocos, None)
            guardas = [n for n in condicoes if n]
            linha = texto.count("\n", 0, ini+pos)+1
            ramo = next(((sgbd, positivo) for a, b, sgbd, positivo in ramos if a <= pos < b), None)
            if banco and ramo and (banco == ramo[0]) != ramo[1]:
                continue
            if nome == "atribuir":
                variaveis[args[0]] = args[1]
                continue
            args = [variaveis.get(x, x) for x in args]
            if nome in metodos:
                for n, op in visitar(nome, args, pilha+[metodo]):
                    yield n, dict(op, chamada=linha, condicoes=guardas+op.get("condicoes", []))
                continue
            if nome == "executarSql":
                partes = list(FRASE.finditer(args[0]))
                if not partes or not args[0].startswith(("'", '"')):
                    if re.fullmatch(r"\$\w+", args[0]):
                        atribuicoes = list(re.finditer(re.escape(args[0]) + r"\s*=\s*", corpo[:pos]))
                        if len(atribuicoes) == 1 and re.match(
                                r"""["']\s*(?:insert\s+into|update|delete\s+from)\s""",
                                corpo[atribuicoes[0].end():pos], re.I):
                            continue
                    yield linha, lacuna("SQL indireto. Verificar atribuição")
                    continue
                comando = partes[0][0][1:-1]
                for antes, depois in zip(partes, partes[1:]):
                    trecho = args[0][antes.end():depois.start()]
                    if "->tipo" in trecho:
                        comando += " TIPO "
                    elif "$" in trecho and not re.match(r"\s*create\s+sequence\s+\w+\s", comando, re.I):
                        comando += "$"
                    comando += depois[0][1:-1]
                if not re.match(r"\s*(?:alter|create|drop|rename)\s", comando, re.I):
                    continue
                if "$" in comando or re.match(r"\s*(?:create|drop|alter)\s+table\s*$", partes[0][0][1:-1], re.I):
                    yield linha, lacuna("DDL com identificador dinâmico")
                    continue
                operacoes = sql(comando)
            else:
                operacoes = [(1, helper(nome, args))]
            for deslocamento, op in operacoes:
                if ramo and not banco and op["tipo"] == "coluna":
                    op["ramo"] = ("" if ramo[1] else "!") + ramo[0]
                yield linha+deslocamento-1, dict(op, condicoes=guardas)

    for versao, metodo, linha in ordem:
        if entradas is not None:
            entradas.append(dict(metodo=metodo, linha=linha, presente=metodo in metodos))
        ops = list(visitar(metodo, [], []))
        if interrupcao and metodo == ordem[-1][1]:
            ops.append((interrupcao, lacuna("Percurso interrompido. Verificar as demais entradas do switch")))
        yield versao, ops


def chave(o):
    return o["tipo"], o["tabela"], o["nome"]


def evidencia(o):
    return {k: o[k] for k in ("versao", "linha", "arquivo", "condicoes", "ramo") if k in o}


def aplicar(estado, o):
    tipo, tab, nome = chave(o)
    if tipo == "constraint" or not tab:
        alvos = [k for k in estado if k[2] == nome and (k[1] == tab or not tab)
                 and (k[0] in ("pk", "ak", "fk", "check") if tipo == "constraint" else k[0] == tipo)]
        if len(alvos) != 1:
            return "Alvo ausente ou ambíguo"
        tipo, tab, nome = alvos[0]
    k = tipo, tab, nome
    if o["acao"] in ("criar", "alterar"):
        if tipo == "fk" and not nome:
            # A chave interna distingue ocorrências sem atribuir nome físico à FK.
            k = tipo, tab, (tuple(o["colunas"]), o["referencia"], tuple(o["destino"]), o["ocorrencia"])
        if o["acao"] == "alterar" and k not in estado:
            return "Alteração sem base"
        repetida = k in estado and o["acao"] == "criar"
        if tipo in ("coluna", "tabela"):
            if o["acao"] == "criar":
                estado[k] = dict(o, criacao=evidencia(o))
            else:
                estado[k] = dict(estado[k], **o, ultima_alteracao=evidencia(o))
        else:
            estado[k] = o
        if repetida:
            return "Criação repetida. Verificar condições, nome e colisão"
        return
    if k not in estado:
        return "Operação sem criação anterior"
    novo = o.get("novo")
    for key, item in list(estado.items()):
        local = item["tabela"] == tab
        remoto = item.get("referencia") == tab
        if tipo == "tabela" and (local and item["tipo"] != "sequencia" or remoto):
            if not novo:
                del estado[key]
                continue
            item = dict(item)
            if local and item["tipo"] != "sequencia":
                item["tabela"] = novo
                if item["tipo"] == "coluna":
                    item["nome_desde"] = evidencia(o)
            if remoto:
                item["referencia"] = novo
        elif tipo == "coluna" and ((local and nome in item["colunas"]) or
                                   (remoto and nome in item.get("destino", []))):
            if not novo:
                del estado[key]
                continue
            item = dict(item)
            for lado, campo in ((local, "colunas"), (remoto, "destino")):
                if lado:
                    item[campo] = [novo if x == nome else x for x in item[campo]]
        elif key != k:
            continue
        del estado[key]
        if key == k:
            if not novo:
                continue
            item = dict(item, nome=novo, linha=o["linha"], versao=o["versao"])
            if tipo in ("tabela", "coluna"):
                item["nome_desde"] = evidencia(o)
        destino = (item["tipo"], item["tabela"], key[2]) if key[0] == "fk" and not item["nome"] else chave(item)
        estado[destino] = item


def reconstruir(etapas, origem=None, arquivo=None):
    estado, trilha, lacunas, versoes, excessos = {}, [], [], [], []
    ramos, afetadas = {}, set()
    temporarias, estado_origem = set(), []
    numero_fk = 0

    def vigente():
        return [o for o in estado.values() if o["tabela"] not in temporarias]

    def registrar(o):
        nonlocal numero_fk
        if o["tipo"] == "fk" and not o["nome"]:
            numero_fk += 1
            o["ocorrencia"] = numero_fk
        if o["tipo"] == "indice" and o.get("via") and o["acao"] == "criar":
            # InfraMetaBD::criarIndice compara conjuntos. Preservar a ordem original.
            iguais = [v for k, v in estado.items() if k[:2] == ("indice", o["tabela"])
                      and sorted(v["colunas"]) == sorted(o["colunas"])]
            if iguais:
                antigo = next((v for v in iguais if v["nome"] == o["nome"]), iguais[0])
                o.update(colunas=antigo["colunas"], reutilizado=antigo["nome"])
                for v in iguais:
                    del estado[chave(v)]
                o["redundantes"] = [v["nome"] for v in iguais if v != antigo]
        trilha.append(o)
        nome = o.get("novo") or o["nome"]
        tamanho = len(nome.encode("utf8"))
        o["bytes"] = tamanho
        if o["acao"] in ("criar", "renomear") and (tamanho > 30 or (
                o["tipo"] in ("coluna", "tabela") and len(nome) > 26)):
            excessos.append(dict(o, limite=30 if tamanho > 30 else 26))
        alvo = estado
        if "ramo" in o:
            if o["ramo"] not in ramos:
                ramos[o["ramo"]] = estado.copy()
            alvo = ramos[o["ramo"]]
            afetadas.add(chave(o))
            if o.get("novo"):
                afetadas.add(("coluna", o["tabela"], o["novo"]))
        motivo = aplicar(alvo, o)
        if motivo:
            lacunas.append(dict(o, motivo=motivo))

    for versao, operacoes in etapas:
        inicio = len(trilha)
        for linha, op in operacoes:
            local = dict(versao=versao, linha=linha, condicoes=op.get("condicoes", []))
            if arquivo:
                local["arquivo"] = arquivo
            if op["tipo"] == "lacuna":
                lacunas.append(dict(op, **local))
                continue
            if op["tipo"] == "processar":
                for (tipo, tab, nome), fk in list(estado.items()):
                    if tipo != "fk" or not fk["nome"] or nome in op["ignoradas"] or (op["tabelas"] is not None and tab not in op["tabelas"]):
                        continue
                    if not any(k[0] == "pk" and k[1] == tab and sorted(v["colunas"]) == sorted(fk["colunas"])
                               for k, v in estado.items()):
                        registrar(evento("indice", tab, nome, fk["colunas"], via="processar", **local))
                continue
            if op["tipo"] == "tabela" and op["acao"] == "criar":
                (temporarias.add if op.get("temporaria") else temporarias.discard)(op["tabela"])
            if op.get("indice"):
                registrar(evento("indice", op["tabela"], op["nome"], op["colunas"], via="FK", **local))
            if "indice" in op and op["indice"] is None:
                lacunas.append(dict(local, motivo="Sexto argumento indeterminado"))
            registrar(dict(op, **local))
        # Sem dialeto, preservar as origens concorrentes em vez de executar o else sobre o if.
        if ramos:
            for k in sorted(afetadas):
                if all(v.get(k) == estado.get(k) for v in ramos.values()):
                    continue
                alternativas = {ramo: v[k]["criacao"] if k in v else None for ramo, v in ramos.items()}
                lacunas.append(dict(motivo="Origem depende do banco", tabela=k[1], nome=k[2],
                                    versao=versao, alternativas=alternativas))
                if k in estado:
                    estado[k] = dict(estado[k], alternativas=alternativas)
            ramos.clear()
            afetadas.clear()
        versoes.append(dict(versao=versao, operacoes=len(trilha)-inicio, objetos=len(estado)))
        if origem == versao:
            estado_origem = vigente()
            trilha.clear()
            excessos.clear()
    if origem and not any(v["versao"] == origem for v in versoes):
        raise ValueError("Versão de origem fora do roteiro")
    return dict(versoes=versoes, operacoes=trilha, lacunas=lacunas, limites=excessos,
                origem=origem, estado_origem=estado_origem, vigente=vigente())


def relacionados(objetos, tab, col):
    return [o for o in objetos if (o["tabela"] == tab and
            (col in o["colunas"] or o["tipo"] == "sequencia")) or
            (o.get("referencia") == tab and col in o.get("destino", []))]


def comparar(esperado, observado):
    """Isola tabelas do módulo e FKs de entrada, sem confundir falta de prova com ausência."""
    tabelas = {o["tabela"] for o in esperado if o["tipo"] == "tabela"}
    def interno(o):
        return o["tabela"] in tabelas or o.get("referencia") in tabelas

    primarias = {o["tabela"] for o in observado if o["tipo"] == "pk" and o["nome"] in ("PRIMARY", "")}

    def assinatura(o):
        tipo, tabela, nome = chave(o)
        if tipo == "pk" and tabela in primarias:
            nome = "PRIMARY"
        return (tipo, tabela, nome, tuple(o["colunas"]), o.get("referencia", ""), tuple(o.get("destino", [])))
    e = {assinatura(o) for o in esperado if interno(o)}
    f = {assinatura(o) for o in observado if interno(o)}
    return dict(sem_correspondencia_fisica=sorted(e-f), somente_na_fonte=sorted(f-e),
                acima_de_30=[o for o in observado if interno(o) and len(o["nome"].encode("utf8")) > 30])


def cobertura(objetos, tabelas=None):
    indices = {}
    for o in objetos:
        if o["tipo"] in ("indice", "pk"):
            indices.setdefault(o["tabela"], []).append(o)
    return [dict(tabela=f["tabela"], fk=f["nome"], colunas=f["colunas"],
                 indices=[i["nome"] for i in indices.get(f["tabela"], [])
                          if f["colunas"] and i["colunas"][:len(f["colunas"])] == f["colunas"]])
            for f in objetos if f["tipo"] == "fk" and (tabelas is None or f["tabela"] in tabelas
                                                        or f.get("referencia") in tabelas)]


def colunas_longas(vigente, fontes):
    presentes = {k: {chave(o) for o in v} for k, v in fontes.items()}
    return [
        dict(tabela=o["tabela"], coluna=o["nome"], **o.get("nome_desde", o["criacao"]),
             criacao=o["criacao"], ultima_alteracao=o.get("ultima_alteracao"),
             alternativas=o.get("alternativas"),
             ausente_em=[k for k, v in presentes.items() if chave(o) not in v],
             vinculos={nome: [chave(x) for x in relacionados(objs, o["tabela"], o["nome"])]
                       for nome, objs in {"ddl": vigente, **fontes}.items()})
        for o in vigente if o["tipo"] == "coluna" and len(o["nome"]) > 26]


def marcos(vigente, objetos):
    vistos = {chave(o) for o in objetos}
    tabelas = {o["tabela"] for o in vigente if o["tipo"] == "tabela"}
    return [dict(tipo=o["tipo"], tabela=o["tabela"], nome=o["nome"], criacao=o["criacao"],
                 **o.get("nome_desde", o["criacao"]))
            for o in vigente if o["tipo"] in ("tabela", "coluna") and "alternativas" not in o
            and o["tabela"] in tabelas and chave(o) in vistos]


def catalogo(dados):
    objetos = []
    for linha in dados:
        tipo, tabela, nome, cols, ref, destino = linha
        if tipo not in ("tabela", "coluna", "indice", "indice_invisivel", "pk", "fk", "ak", "check", "sequencia"):
            raise ValueError("Tipo de metadado desconhecido")
        if isinstance(cols, str) and isinstance(destino, str):
            cols, destino = (cols.split(",") if cols else []), (destino.split(",") if destino else [])
        if not isinstance(cols, list) or not isinstance(destino, list) or (
                tipo == "fk" and (not ref or not cols or len(cols) != len(destino))):
            raise ValueError("Colunas incompletas no catálogo")
        if not all(re.fullmatch(NOME, n) for n in [tabela, nome, *cols, *destino] + ([ref] if ref else [])):
            raise ValueError("Identificador de catálogo inválido ou não suportado")
        objetos.append(evento(tipo, tabela, nome, cols, referencia=ref, destino=destino))
    if not objetos:
        raise ValueError("Catálogo vazio")
    return objetos


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("modulo", type=Path, help="Diretório do módulo ou script PHP")
    p.add_argument("--lado", choices=["sei", "sip"], default="sei")
    p.add_argument("--banco", choices=["mysql", "oracle", "postgresql", "sqlserver"])
    p.add_argument("--origem", help="Versão inicial já instalada, conforme o mapa do script")
    p.add_argument("--dump", type=Path)
    p.add_argument("--esquema", default="")
    p.add_argument("--catalogo", action="store_true", help="Receber metadados saneados por stdin")
    p.add_argument("--detalhar", action="store_true")
    args = p.parse_args()
    script = scripts_modulo(args.modulo).get(args.lado) if args.modulo.is_dir() else args.modulo
    if not script or not script.is_file():
        p.error("Script ausente. Informe o caminho explicitamente.")
    entradas = []
    resultado = reconstruir(roteiro(ler(script), args.banco, entradas), args.origem, script.name)
    for etapa, entrada in zip(resultado["versoes"], entradas):
        etapa.update(entrada)
    resultado["banco"] = args.banco
    resultado["script"] = script.name
    resultado["lado"] = args.lado
    vigente = resultado["vigente"]
    fontes = {}
    if args.dump:
        dump = reconstruir([("dump", sql(ler(args.dump), args.esquema))])
        if not dump["vigente"]:
            p.error("Dump sem estrutura legível")
        resultado["dump_sha256"] = hashlib.sha256(args.dump.read_bytes()).hexdigest()
        resultado["lacunas_dump"] = dump["lacunas"]
        fontes["dump"] = dump["vigente"]
    if args.catalogo:
        fontes["catalogo"] = catalogo(json.load(sys.stdin))
    # Só criações com identidade física comprovada. DML e alterações de tipo
    # não deixam essa evidência. Não inferir que uma versão inteira foi aplicada.
    tabelas = {o["tabela"] for o in vigente if o["tipo"] == "tabela"}
    resultado["marcos"] = {k: marcos(vigente, v) for k, v in fontes.items()}
    resultado["comparacao"] = {k: comparar(vigente, v) for k, v in fontes.items()}
    if args.origem:
        resultado["comparacao_origem"] = {k: comparar(resultado["estado_origem"], v) for k, v in fontes.items()}
    resultado["colunas_longas"] = colunas_longas(vigente, fontes)
    resultado["cobertura_fk"] = {nome: cobertura(objs, tabelas) for nome, objs in {"ddl": vigente, **fontes}.items()}
    if not args.detalhar:
        resultado["estado_origem"] = dict(Counter(o["tipo"] for o in resultado["estado_origem"]))
        resultado["operacoes"] = len(resultado["operacoes"])
        resultado["vigente"] = dict(Counter(o["tipo"] for o in vigente))
    print(json.dumps(resultado, ensure_ascii=False))


if __name__ == "__main__":
    main()
