"""Prova restrita à integração mínima do capítulo 2, item b, do manual de módulos."""
import os
import re
from pathlib import Path, PurePosixPath


TEST_DIRECTORIES = {"tests", "test"}
SINAL_SOAP = re.compile(r"SoapServer\b", re.IGNORECASE)
GETTER = re.compile(
    r"public\s+function\s+(getNome|getVersao|getInstituicao)\s*\(\s*\)\s*(?::\s*string\s*)?"
    r"""\{\s*return\s+(?:'(?:[^'\\]|\\.)*'|"(?:[^"\\$]|\\.)*")\s*;\s*\}"""
)


def integracao_minima(nome, texto):
    """Aceita o arquivo inteiro, não apenas um trecho que pareça conter os três métodos."""
    if not isinstance(texto, str) or nome.lower() == "seiintegracao.php":
        return False
    if not re.fullmatch(r"[A-Za-z_]\w*Integracao\.php", nome):
        return False
    classe = re.fullmatch(
        rf"\s*<\?php\s+class\s+{re.escape(nome[:-4])}\s+extends\s+\\?SeiIntegracao\s*"
        r"\{(.*)\}\s*(?:\?>\s*)?", texto, re.DOTALL
    )
    if not classe:
        return False
    corpo = classe.group(1)
    return (sorted(GETTER.findall(corpo)) == ["getInstituicao", "getNome", "getVersao"]
            and not GETTER.sub("", corpo).strip())


def pastas_php(raiz, onerror):
    for pasta, subpastas, nomes in os.walk(raiz, onerror=onerror):
        subpastas[:] = sorted(nome for nome in subpastas if nome.lower() not in TEST_DIRECTORIES)
        yield pasta, sorted(nome for nome in nomes if nome.endswith(".php"))


def sem_porta(integracao, texto, conteudos=None):
    """A integração mínima não exclui um endpoint SOAP em outro arquivo do módulo."""
    if not integracao_minima(integracao.name, texto):
        return False
    raiz = integracao.parent
    if conteudos is not None:
        for nome, fonte in conteudos.items():
            caminho = PurePosixPath(nome)
            if caminho == integracao or raiz not in caminho.parents or caminho.suffix != ".php":
                continue
            if not isinstance(fonte, str) or SINAL_SOAP.search(fonte):
                return False
        return True

    def interromper(erro):
        raise erro

    try:
        for pasta, nomes in pastas_php(raiz, interromper):
            for nome in nomes:
                caminho = Path(pasta) / nome
                if caminho != integracao and SINAL_SOAP.search(caminho.read_text(encoding="latin-1")):
                    return False
    except OSError:
        return False
    return True
