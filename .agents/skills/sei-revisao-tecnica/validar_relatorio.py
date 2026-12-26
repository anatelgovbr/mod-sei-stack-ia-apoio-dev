"""Valida a forma de um relatório de sei-revisao-tecnica contra o template.

Uso:
    python3 validar_relatorio.py <revisão.json ou revisão.md>  # integridade do par executivo
    python3 validar_relatorio.py <relatório.md> <registro.json ou ->  # núcleo técnico

Exit codes: 0 PASS, 1 WARN, 2 BLOCK.
Falha fechado: arquivo inexistente, vazio ou sem as seções do template retorna 2.
Aceita o relatório com ou sem o bloco de código ```markdown externo.
"""
import json
import os
import re
import sys

SECOES = ['## Revisao tecnica', '### Resultado', '### Gates acionados',
          '### Achados', '### Passo a passo do achado']
CAB_GATES = ['Gate', 'Artefatos', 'Estado', 'Evidencia']
CAB_ACHADOS = ['#', 'Estado', 'Severidade', 'Origem', 'Local', 'Achado', 'Menor ajuste']
ESTADOS = {'✅ PASS', '⚠️ WARN', '❌ BLOCK'}
SEVERIDADES = {'BLOQUEANTE', 'ALTA', 'MEDIA', 'BAIXA'}
ORIGENS = {'introduzido', 'ampliado', 'preexistente', 'incerto'}
LIMITES = {'Gate': 6, 'Artefatos': 6, 'Evidencia': 30, 'Achado': 30, 'Menor ajuste': 15}
RE_LOCAL = re.compile(r'(?:[\w.\-]+/)?[\w.\-]+:\d+')
RE_ANCORA = re.compile(r'`[\w.\-]+:\d+`')
RE_ATALHO = re.compile(r'`:\d+`')
RE_RESULTADO = re.compile(r'✅ PASS|❌ BLOCKED')


def palavras(celula):
    """Conta palavras tratando cada trecho em crase como uma palavra."""
    return len(re.sub(r'`[^`]*`', 'X', celula).split())


def celulas(linha):
    return [c.strip() for c in linha.strip().strip('|').split('|')]


def _tabelas(linhas):
    achadas, atual = [], None
    for i, linha in enumerate(linhas, 1):
        if linha.strip().startswith('|'):
            if atual is None:
                atual = []
                achadas.append(atual)
            atual.append((i, linha))
        else:
            atual = None
    return achadas


def _validar_tabela(nome, linhas_tabela, cabecalho, erros):
    if celulas(linhas_tabela[0][1]) != cabecalho:
        erros.append(f'F4 cabeçalho da tabela {nome} diverge do template')
        return
    for num, linha in linhas_tabela[2:]:
        cols = celulas(linha)
        if len(cols) != len(cabecalho):
            erros.append(f'F5 linha {num} tem {len(cols)} colunas, esperado {len(cabecalho)}')
            continue
        campo = dict(zip(cabecalho, cols))
        if campo['Estado'] not in ESTADOS:
            erros.append(f'F6 linha {num}: estado inválido "{campo["Estado"]}"')
        if nome == 'achados':
            if campo['Severidade'] not in SEVERIDADES:
                erros.append(f'F7 linha {num}: severidade inválida "{campo["Severidade"]}"')
            if campo['Origem'] not in ORIGENS:
                erros.append(f'F8 linha {num}: origem inválida "{campo["Origem"]}"')
            local = campo['Local'].strip('`')
            if not RE_LOCAL.fullmatch(local):
                erros.append(f'F9 linha {num}: Local fora de arquivo:linha -> "{local}"')
        for coluna, limite in LIMITES.items():
            if coluna in campo and palavras(campo[coluna]) > limite:
                erros.append(f'F10 linha {num}: coluna {coluna} com '
                             f'{palavras(campo[coluna])} palavras, limite {limite}')


def _sem_cerca(texto):
    """Remove o bloco de código ```markdown que envolve o relatório, se houver."""
    linhas = texto.strip().splitlines()
    if len(linhas) >= 2 and linhas[0].strip() in ('```markdown', '```md', '```') \
            and linhas[-1].strip() == '```':
        return '\n'.join(linhas[1:-1])
    return texto


def validar(texto):
    """Devolve (erros, avisos) sobre a forma do relatório."""
    erros, avisos = [], []
    if not texto.strip():
        return ['F0 relatório vazio'], []
    linhas = _sem_cerca(texto).splitlines()

    if [l for l in linhas if l.startswith('#')] != SECOES:
        erros.append('F1 seções ausentes, extras ou fora da ordem do template')
    if not any(l.startswith('**Escopo**:') for l in linhas):
        erros.append('F2 falta o campo Escopo')
    if not any(l.startswith('**Revisao gerada por**:') for l in linhas):
        erros.append('F2 falta o campo Revisao gerada por')

    tabelas = _tabelas(linhas)
    if len(tabelas) != 2:
        erros.append(f'F3 esperadas 2 tabelas, encontradas {len(tabelas)}')
    else:
        _validar_tabela('gates', tabelas[0], CAB_GATES, erros)
        _validar_tabela('achados', tabelas[1], CAB_ACHADOS, erros)

    for num, linha in enumerate(linhas, 1):
        if not re.match(r'^\*\*Achado \d+\*\*:', linha):
            continue
        nomeado = False
        for salto in linha.split(':', 1)[1].split('->'):
            salto = salto.strip()
            if RE_ANCORA.search(salto):
                nomeado = True
            elif not (nomeado and RE_ATALHO.search(salto)):
                erros.append(f'F11 linha {num}: salto sem arquivo:linha -> "{salto[:45]}"')

    if '### Resultado' in linhas:
        ini = linhas.index('### Resultado') + 1
        fim = next((i for i in range(ini, len(linhas))
                    if linhas[i].startswith('#') or linhas[i].startswith('**')), len(linhas))
        corpo = [l for l in linhas[ini:fim] if l.strip()]
        if len(corpo) != 1:
            erros.append(f'F12 Resultado tem {len(corpo)} linhas, esperado 1')
        elif not RE_RESULTADO.fullmatch(corpo[0]):
            erros.append(f'F12 Resultado fora do padrão: "{corpo[0]}"')

    if '### Gates acionados' in linhas:
        permitidas = set()
        if len(tabelas) == 2 and not erros:
            for secao, tabela in zip(SECOES[2:4], tabelas):
                inicio = linhas.index(secao) + 1
                fim = tabela[0][0] - 1
                frases = [i for i in range(inicio, fim) if linhas[i].strip()]
                if len(frases) != 1:
                    continue
                i = frases[0]
                if secao == SECOES[2] and re.fullmatch(
                        r'(?:G\d+|`?sei-verificacao-[a-z-]+`?) NOT_APPLICABLE por ausência de [\w -]+ no escopo\.',
                        linhas[i]):
                    permitidas.add(i)
                if secao == SECOES[3] and len(tabela) == 2 and linhas[i] == (
                        'Nao encontrei desvios tecnicos relevantes no escopo efetivamente executado.'):
                    permitidas.add(i)
        for i in range(linhas.index('### Gates acionados') + 1, len(linhas)):
            linha = linhas[i]
            if (not linha.strip() or linha.startswith('#') or linha.strip().startswith('|')
                    or i in permitidas or (SECOES[4] in linhas and i > linhas.index(SECOES[4])
                    and re.match(r'^\*\*Achado \d+\*\*:', linha))):
                continue
            avisos.append(f'F13 linha {i + 1}: prosa fora de célula -> "{linha[:60]}"')
    return erros, avisos


def conferir_execucoes(execucoes):
    for chave, e in execucoes.items():
        estado = e.get("estado")
        if estado not in ("concluída", "parcial", "selecionada", "não executada"):
            raise ValueError(f"estado inválido na execução {chave}")
        if estado in ("selecionada", "não executada") and (e["total_alertas"] or e.get("alertas")):
            raise ValueError(f"alerta sem verificação na execução {chave}")


def rotulos(registro):
    """Produz os prefixos a partir do registro do revisor, separado do relatório."""
    execucoes = registro["execucoes"]
    vinculos = registro["vinculos"]
    if not isinstance(execucoes, dict) or not isinstance(vinculos, list):
        raise ValueError("registro inválido")
    conferir_execucoes(execucoes)
    resultado = {}
    for v in vinculos:
        numero = v["id"]
        if (type(numero) is not int or numero < 1 or str(numero) in resultado
                or not v["detectou"] or set(v) - {"id", "local", "detectou", "confirmou", "reutilizou"}):
            raise ValueError("ID duplicado ou vínculo inválido")
        provas, partes, usados = set(), [], set()
        for papel in ("detectou", "confirmou", "reutilizou"):
            ids = v.get(papel, [])
            if not isinstance(ids, list):
                raise ValueError("esperada lista de execuções")
            fontes = []
            for chave in ids:
                e = execucoes[chave]
                if chave in usados:
                    raise ValueError("execução repetida no mesmo achado")
                usados.add(chave)
                if (e["estado"] != "concluída" or not re.fullmatch(r"[\w./:-]+", e["fonte"])
                        or not all(isinstance(e[k], str) and e[k].strip() for k in ("regra", "prova", "evidencia"))
                        or not isinstance(e["locais"], list) or v["local"] not in e["locais"]):
                    raise ValueError(f"prova insuficiente em {chave}")
                if (e["prova"].strip() in provas) != (papel == "reutilizou"):
                    raise ValueError(f"reuso inconsistente em {chave}")
                provas.add(e["prova"].strip())
                if e["fonte"] not in fontes:
                    fontes.append(e["fonte"])
            if fontes:
                partes.append(f"[{papel.capitalize()} {'+'.join(fontes)}]")
        resultado[str(numero)] = (v["local"], " ".join(partes))
    return resultado


def validar_alertas(registro):
    """Confere o inventário anterior à triagem e devolve se há pendência decisiva."""
    inventario = {}
    automaticos = set()
    conferir_execucoes(registro["execucoes"])
    for chave, e in registro["execucoes"].items():
        alertas = e.get("alertas", [])
        if (type(e["total_alertas"]) is not int or not isinstance(alertas, list)
                or len(alertas) != e["total_alertas"]):
            raise ValueError(f"total de alertas divergente em {chave}")
        for a in alertas:
            if (not all(isinstance(s, str) and s.strip() for s in
                        (chave, e["fonte"], e["prova"], a["id"], a["regra"], a["local"]))
                    or a["id"] in inventario):
                raise ValueError(f"alerta duplicado ou incompleto em {chave}")
            inventario[a["id"]] = (chave, a["local"])
            automaticos.add(chave)

    locais = {v["id"]: v["local"] for v in registro["vinculos"]}
    atribuicoes = {(v["id"], chave) for v in registro["vinculos"]
                   for papel in ("detectou", "confirmou", "reutilizou")
                   for chave in v.get(papel, []) if chave in automaticos}
    confirmados, agrupados, vinculados = set(), set(), set()
    impede = False
    if not isinstance(registro["decisoes"], list):
        raise ValueError("esperada lista de decisões")
    for d in registro["decisoes"]:
        alerta = d["alerta"]
        if alerta not in inventario:
            raise ValueError(f"decisão duplicada ou alerta desconhecido: {alerta}")
        chave, local = inventario.pop(alerta)
        tipo = d["decisao"]
        if tipo != "pendente" and ("impede_parecer" in d or "prova_faltante" in d):
            raise ValueError(f"campos de pendência indevidos em {alerta}")
        if not isinstance(d["motivo"], str) or not d["motivo"].strip():
            raise ValueError(f"decisão sem justificativa: {alerta}")
        if tipo in ("confirmado", "agrupado"):
            numero = d["achado"]
            if (type(numero) is not int or numero not in locais or not RE_LOCAL.fullmatch(local)
                    or local.rsplit(":", 1)[0] != locais[numero].rsplit(":", 1)[0]):
                raise ValueError(f"achado incompatível com {alerta}")
            if tipo == "confirmado":
                if local != locais[numero] or (numero, chave) not in atribuicoes:
                    raise ValueError(f"confirmação sem vínculo em {alerta}")
                confirmados.add(numero)
            else:
                agrupados.add(numero)
            vinculados.add((numero, chave))
        elif tipo == "pendente":
            if ("achado" in d or type(d["impede_parecer"]) is not bool
                    or not isinstance(d.get("prova_faltante"), str) or not d["prova_faltante"].strip()):
                raise ValueError(f"pendência inválida: {alerta}")
            impede |= d["impede_parecer"]
        elif tipo != "refutado" or "achado" in d:
            raise ValueError(f"decisão inválida: {alerta}")
    if inventario:
        raise ValueError(f"{len(inventario)} alerta(s) sem decisão, primeiro: {next(iter(inventario))}")
    if agrupados - confirmados or atribuicoes - vinculados:
        raise ValueError("agrupamento sem confirmação ou atribuição sem alerta correspondente")
    return impede


def validar_revisao(texto, registro):
    erros, avisos = validar(texto)
    if erros:
        return erros, avisos
    try:
        esperados = rotulos(registro)
        for num, linha in _tabelas(_sem_cerca(texto).splitlines())[1][2:]:
            numero, _, _, _, local, achado, _ = celulas(linha)
            alvo, prefixo = esperados.pop(numero)
            descricao = achado.removeprefix(prefixo + " ")
            if (local.strip("`") != alvo or descricao == achado or not descricao.strip()
                    or re.search(r"\[(Detectou|Confirmou|Reutilizou)\b", descricao, re.I)):
                erros.append(f"F14 linha {num}: procedência divergente")
        if esperados:
            erros.append("F14 vínculo sem achado")
    except (ValueError, TypeError, KeyError) as exc:
        erros.append(f"F14 registro de procedência inválido: {exc}")
    if not erros:
        try:
            linhas = _sem_cerca(texto).splitlines()
            resultado = next(l.strip() for l in linhas[linhas.index("### Resultado") + 1:] if l.strip())
            if validar_alertas(registro) and resultado != "❌ BLOCKED":
                erros.append("F15 pendência decisiva impede aprovação")
        except (ValueError, TypeError, KeyError, AttributeError) as exc:
            erros.append(f"F15 triagem de alertas inválida: {exc}")
    return erros, avisos


def main(argv):
    if len(argv) == 2:
        from relatorio import carregar
        try:
            p = carregar(argv[1], exigir_par=True)
            print("Par executivo íntegro", p["identidade"]["id"], p["parecer"]["resultado"])
            return 0
        except (OSError, ValueError, KeyError, TypeError, AttributeError) as exc:
            print("ERRO par executivo:", exc)
            return 2
    if len(argv) != 3:
        print('uso: python3 validar_relatorio.py <relatório.md> <registro.json ou ->')
        return 2
    if not os.path.isfile(argv[1]):
        print(f'ERRO   F0 arquivo inexistente: {argv[1]}')
        return 2
    try:
        with open(argv[1], encoding='utf-8') as arquivo:
            texto = arquivo.read()
        if argv[2] == "-":
            registro = json.load(sys.stdin.buffer)
        else:
            with open(argv[2], encoding="utf-8-sig") as arquivo:
                registro = json.load(arquivo)
        erros, avisos = validar_revisao(texto, registro)
    except (OSError, ValueError) as exc:
        print(f"ERRO F14 leitura do relatório ou registro: {exc}")
        return 2
    for item in erros:
        print('ERRO  ', item)
    for item in avisos:
        print('AVISO ', item)
    print(f'\nRESUMO  erros: {len(erros)}  avisos: {len(avisos)}')
    return 2 if erros else (1 if avisos else 0)


if __name__ == '__main__':
    sys.exit(main(sys.argv))
