"""Concilia release de código, roteiros de banco e evidência física sem conexão."""
import argparse
import json
from pathlib import Path
import re
import subprocess
import sys


def base(valor):
    m = re.fullmatch(r"(\d+)\.(\d+)(?:\.(?:\d+|\*))?", valor or "")
    return (int(m[1]), int(m[2])) if m else None


def comparar(integracao, etapas, parametro, lado, marcos, declarada=None):
    alvo = base(integracao)
    if not alvo or integracao.endswith("*"):
        raise ValueError("Versão de integração inválida")
    ultima = etapas[-1] if etapas else None
    desvios, lacunas, posteriores = [], [], {}
    for campo, valor, esperado in (("roteiro", ultima, alvo), ("parametro", parametro, alvo),
                                    ("declarada", declarada, base(ultima))):
        if not base(valor):
            lacunas.append(campo)
        elif (campo != "roteiro" and valor.endswith("*")) or (esperado and base(valor) != esperado):
            desvios.append(campo)
    if any(re.fullmatch(r"\d+\.\d+\.[1-9]\d*", v or "") for v in [*etapas, parametro, declarada]):
        desvios.append("patch_no_banco")
    if lado == "sei" and base(parametro):
        for fonte, objetos in marcos.items():
            posteriores[fonte] = [o for o in objetos if base(o["versao"])
                                  and base(o["versao"]) > base(parametro)]
    return dict(base_banco="%d.%d" % alvo, roteiro=ultima, declarada=declarada,
                parametro=parametro, divergencias=desvios, lacunas=lacunas, posteriores=posteriores)


def sincronismo(sei, sip):
    """Confronta a ordem demonstrada, sem completar saltos aritméticos."""
    diferencas, lacunas = [], []
    resultado = dict(divergencias=diferencas, lacunas=lacunas)
    sequencias = {}
    for lado, dados in (("sei", sei), ("sip", sip)):
        sequencia = {}
        anterior = None
        for etapa in dados.get("etapas", []):
            chave = base(etapa["versao"])
            if not chave or not etapa.get("presente", True):
                lacunas.append(f"{lado}: etapa sem versão ou método comprovado: {etapa['versao']}")
                break
            evidencia = dict(arquivo=dados["script"], linha=etapa["linha"], versao=etapa["versao"],
                             base="%d.%d" % chave, metodo=etapa.get("metodo"))
            if chave in sequencia:
                diferencas.append(dict(evidencia, lado=lado, tipo="duplicada", primeira=sequencia[chave]["linha"]))
            else:
                if anterior and chave < anterior:
                    diferencas.append(dict(evidencia, lado=lado, tipo="inversao", anterior=sequencia[anterior]["versao"]))
                sequencia[chave] = evidencia
            anterior = chave
        if not sequencia or dados.get("interrompido"):
            lacunas.append(f"{lado}: roteiro ausente ou interrompido")
        sequencias[lado] = sequencia
    if lacunas:
        return resultado
    comuns = sequencias["sei"].keys() & sequencias["sip"].keys()
    if not comuns:
        lacunas.append("Sem base comum demonstrada")
        return resultado
    inicio = min(comuns)
    resultado["inicio"] = "%d.%d" % inicio
    for lado, outro in (("sei", "sip"), ("sip", "sei")):
        atual = sequencias[lado]
        if min(atual) < inicio:
            lacunas.append(f"{outro}: histórico anterior a {resultado['inicio']} não comprovado")
        for chave, evidencia in sequencias[outro].items():
            if chave < inicio or chave in atual:
                continue
            antes = max((k for k in atual if k < chave), default=None)
            depois = min((k for k in atual if k > chave), default=None)
            diferencas.append(dict(evidencia, tipo="ausente", lado=lado, fonte=outro,
                                   anterior=atual[antes]["versao"] if antes else None,
                                   seguinte=atual[depois]["versao"] if depois else None))
    return resultado


FRASE = r"""'(?:\\.|[^'\\])*'|"(?:\\.|[^"\\])*" """.strip()


def sem_comentarios(texto):
    return re.sub(FRASE + r"|/\*.*?\*/|(?://|#)[^\n]*",
                  lambda m: m[0] if m[0][0] in "'\"" else re.sub(r"[^\n]", " ", m[0]), texto, flags=re.S)


def valor_chamada(corpo, codigo, chamada):
    if codigo.count("->atualizarNumeroVersao") != 1:
        return None
    argumento = corpo[chamada.end():].split(")", 1)[0].strip()
    if re.fullmatch(r"\$\w+", argumento):
        atribuicoes = list(re.finditer(re.escape(argumento) + r"\s*=(?!=)[^;]*;", codigo[:chamada.start()]))
        if not atribuicoes:
            return None
        ultima = atribuicoes[-1]
        antes = codigo[:ultima.start()].rstrip()
        if not antes.endswith(("{", ";", "}")) or antes.count("{") - antes.count("}") != 1:
            return None
        argumento = corpo[ultima.start():ultima.end()-1].split("=", 1)[1].strip()
    valor = re.fullmatch(r"""['"]([\d.*]+)['"]""", argumento)
    return valor[1] if valor else None


def gravacoes(texto, etapas):
    """Rastreia o valor utilizado na chamada, sem executar o atualizador."""
    texto = sem_comentarios(texto)
    mascara = re.sub(FRASE, lambda m: re.sub(r"[^\n]", " ", m[0]), texto)
    metodos = list(re.finditer(r"\bfunction\s+(\w+)\s*\(", mascara))
    parametro = re.search(r"""\$nomeParametroModulo\s*=\s*['"](\w+)['"]""", texto)
    auxiliar = re.search(r"\bfunction\s+atualizarNumeroVersao\b(.*?)(?=\bfunction\b|\Z)", mascara, re.S)
    destino = None
    if auxiliar and parametro and re.search(r"->setStrNome\(\s*\$this->nomeParametroModulo\s*\)", auxiliar[1]):
        destino = parametro[1]
    for i, m in enumerate(metodos):
        if not re.fullmatch(r"instalarv\d+", m[1]):
            continue
        fim = metodos[i+1].start() if i+1 < len(metodos) else len(texto)
        corpo = texto[m.end():fim]
        codigo = mascara[m.end():fim]
        etapa = next((v for v in etapas if "instalarv"+v.replace(".", "") == m[1]), None)
        if not etapa:
            continue
        chamada = re.search(r"\$this->atualizarNumeroVersao\s*\(", codigo)
        valor = nome = None
        if chamada:
            valor = valor_chamada(corpo, codigo, chamada)
            nome = destino
            local = chamada
        else:
            local = re.search(r"insert\s+into\s+infra_parametro\s*\(\s*valor\s*,\s*nome\s*\)\s*values\s*\("
                              r"""\s*\\?['"]([\d.*]+)\\?['"]\s*,\s*([^)]+)""", corpo, re.I)
            if local:
                valor = local[1]
                literal_nome = re.fullmatch(r"""\\?['"](\w+)\\?['"]\s*""", local[2])
                if literal_nome:
                    nome = literal_nome[1]
                elif parametro and "$this->nomeParametroModulo" in local[2]:
                    nome = parametro[1]
        posicao = m.end() + local.start() if local else m.start()
        yield dict(metodo=m[1], etapa=etapa, valor=valor, parametro=nome,
                   linha=texto.count("\n", 0, posicao)+1)
    executor = re.search(r"(\$\w+)->atualizarVersao\s*\(", mascara)
    if executor and etapas and re.search(r"\bextends\s+InfraScriptVersao\b", mascara):
        objeto = re.escape(executor[1])
        def configuracao(metodo):
            valores = re.findall(objeto + "->" + metodo + r"""\(\s*['"]([\w.*]+)['"]\s*\)""", texto[:executor.start()])
            return valores[0] if len(valores) == 1 else None
        yield dict(metodo="atualizarVersao", etapa=etapas[-1], valor=configuracao("setStrVersaoAtual"),
                   parametro=configuracao("setStrParametroVersao"), linha=texto.count("\n", 0, executor.start())+1)


def literal(arquivo, padrao):
    texto = arquivo.read_bytes().decode("latin1")
    texto = sem_comentarios(texto)
    valores = re.findall(padrao + r"""['"](\d+\.\d+(?:\.\d+)?)['"]\s*;""", texto)
    return valores[0] if len(valores) == 1 else None


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("modulo", type=Path)
    p.add_argument("--parametro-sei")
    p.add_argument("--parametro-sip")
    p.add_argument("--banco", choices=["mysql", "oracle", "postgresql", "sqlserver"])
    p.add_argument("--catalogo", action="store_true", help="Metadados SEI por stdin")
    p.add_argument("--dump", type=Path, help="Estrutura SEI")
    p.add_argument("--esquema", default="")
    args = p.parse_args()
    arquivos = list(args.modulo.glob("*Integracao.php"))
    if len(arquivos) != 1:
        p.error("Identifique manualmente a integração aplicável")
    versao = literal(arquivos[0], r"function\s+getVersao\s*\(\s*\)[^{]*\{\s*return\s+")
    if not versao:
        p.error("getVersao sem retorno literal único. Conferir manualmente.")
    saida = dict(integracao=versao, arquivo=arquivos[0].name)
    rastreador = Path(__file__).resolve().parent.parent / "sei-verificacao-banco-dados/rastrear.py"
    for lado, parametro in (("sei", args.parametro_sei), ("sip", args.parametro_sip)):
        cmd = [sys.executable, "-X", "utf8", str(rastreador), str(args.modulo), "--lado", lado]
        if args.banco:
            cmd.extend(["--banco", args.banco])
        if lado == "sei":
            if args.catalogo:
                cmd.append("--catalogo")
            if args.dump:
                cmd.extend(["--dump", str(args.dump), "--esquema", args.esquema])
        proc = subprocess.run(cmd, stdout=subprocess.PIPE, encoding="utf8")
        if proc.returncode:
            saida[lado] = dict(lacunas=["roteiro indisponível ou falha na leitura"])
            continue
        dados = json.loads(proc.stdout)
        script = rastreador.parents[3] / "fontes/sei/src/main/php" / lado / "scripts" / dados["script"]
        declarada = literal(script, r"\$versaoAtualDesteModulo\s*=\s*")
        etapas = [v["versao"] for v in dados["versoes"]]
        resultado = comparar(versao, etapas, parametro, lado, dados["marcos"], declarada)
        texto = script.read_bytes().decode("latin1")
        resultado["etapas"] = dados["versoes"]
        resultado["interrompido"] = any(x["motivo"].startswith("Percurso interrompido") for x in dados["lacunas"])
        resultado["gravacoes"] = list(gravacoes(texto, etapas))
        if not resultado["gravacoes"]:
            resultado["lacunas"].append("gravação não demonstrada")
        if len({g["parametro"] for g in resultado["gravacoes"] if g["parametro"]}) > 1:
            resultado["divergencias"].append("destino_parametro")
        for g in resultado["gravacoes"]:
            if not g["parametro"]:
                resultado["lacunas"].append("parâmetro de " + g["metodo"])
            if not base(g["valor"]) or not base(g["etapa"]):
                resultado["lacunas"].append(g["metodo"])
            elif base(g["valor"]) != base(g["etapa"]) or g["valor"].endswith("*"):
                resultado["divergencias"].append(g["metodo"])
            if re.fullmatch(r"\d+\.\d+\.[1-9]\d*", g["valor"] or "") and "patch_no_banco" not in resultado["divergencias"]:
                resultado["divergencias"].append("patch_no_banco")
        resultado["script"] = dados["script"]
        resultado["lacunas_extracao"] = dados["lacunas"] + dados.get("lacunas_dump", [])
        if lado == "sip" and dados["operacoes"]:
            resultado["divergencias"].append("ddl_no_sip")
        saida[lado] = resultado
    saida["sincronismo"] = sincronismo(saida["sei"], saida["sip"])
    print(json.dumps(saida, ensure_ascii=False))


if __name__ == "__main__":
    main()
