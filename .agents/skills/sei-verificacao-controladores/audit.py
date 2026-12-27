#!/usr/bin/env python3
"""
sei-verificacao-controladores
Valida dispatch e regex de controladores de integração SEI.
Com --exit-code: 0=PASS ou NOT_APPLICABLE, 1=WARN, 2=BLOCK
"""

import argparse
from datetime import datetime, timezone
import json
import os
import re
import sys

from aplicabilidade import SINAL_SOAP, TEST_DIRECTORIES, integracao_minima, pastas_php

VERSION = "1.0.0"
SKILL_NAME = "sei-verificacao-controladores"

RE_PROCESSAR_AJAX = re.compile(r"function\s+processarControladorAjax\s*\(", re.DOTALL)
RE_PROCESSAR_AJAX_EXTERNO = re.compile(r"function\s+processarControladorAjaxExterno\s*\(", re.DOTALL)
RE_PROCESSAR_WS = re.compile(r"function\s+processarControladorWebServices\s*\(", re.DOTALL)
RE_TRATAR_LINK = re.compile(r"function\s+tratarLinkSemAssinatura\s*\(", re.DOTALL)
RE_PREG_MATCH = re.compile(r"preg_match\s*\(", re.DOTALL)
RE_SWITCH_ACAO = re.compile(r"switch\s*\(\s*\$strAcao\s*\)|switch\s*\(\s*\$strAcaoAjax\s*\)", re.DOTALL)
RE_SWITCH_SERVICO = re.compile(r"switch\s*\(\s*\$strServico\s*\)", re.DOTALL)
RE_CASE_LITERAL = re.compile(r"case\s+'[^']+'|case\s+\"[^\"]+\"", re.DOTALL)
RE_PREG_PATTERN = re.compile(r"preg_match\s*\(\s*(['\"])((?:\\.|(?!\1).)*)\1", re.DOTALL)

SENSITIVE_PATTERNS = [
    r'"senha"\s*:',
    r"['\"]senha['\"]\s*=>",
    r'"token"\s*:',
    r"['\"]token['\"]\s*=>",
    r'"password"\s*:',
    r"['\"]password['\"]\s*=>",
    r'"api_key"\s*:',
    r"['\"]api_key['\"]\s*=>",
    r'"secret"\s*:',
    r"['\"]secret['\"]\s*=>",
    r'session_id',
]


def mask_php_comments(content):
    chars = list(content)
    index = 0
    quote = None
    while index < len(chars):
        char = chars[index]
        if quote:
            if char == "\\":
                index += 2
                continue
            if char == quote:
                quote = None
            index += 1
            continue
        if char in "'\"`":
            quote = char
            index += 1
            continue
        if content.startswith("//", index) or char == "#":
            end = content.find("\n", index)
            end = len(chars) if end < 0 else end
            chars[index:end] = " " * (end - index)
            index = end
            continue
        if content.startswith("/*", index):
            end = content.find("*/", index + 2)
            end = len(chars) if end < 0 else end + 2
            for position in range(index, end):
                if chars[position] not in "\r\n":
                    chars[position] = " "
            index = end
            continue
        index += 1
    return "".join(chars)


def build_issue(code, rule, message, content, match=None, position=None):
    line = None
    if position is not None:
        line = content[:position].count("\n") + 1
    elif match is not None:
        line = content[:match.start()].count("\n") + 1
    return {"codigo": code, "regra": rule, "mensagem": message, "linha": line}


def extract_method(content, method_name):
    match = re.search(rf"function\s+{re.escape(method_name)}\s*\([^)]*\)\s*(?::\s*[^{{]+)?\{{", content)
    if not match:
        return None, None
    opening = content.find("{", match.start(), match.end())
    depth = 0
    for index in range(opening, len(content)):
        if content[index] == "{":
            depth += 1
        elif content[index] == "}":
            depth -= 1
            if depth == 0:
                return content[opening:index + 1], match
    return content[opening:], match


def dispatch_case_groups(body):
    matches = list(re.finditer(r"\bcase\s+(['\"])([^'\"]+)\1\s*:", body))
    index = 0
    while index < len(matches):
        labels = [matches[index].group(2)]
        first_match = matches[index]
        body_start = matches[index].end()
        while index + 1 < len(matches):
            between = body[body_start:matches[index + 1].start()]
            without_comments = re.sub(r"/\*.*?\*/|//[^\n]*|#[^\n]*", "", between, flags=re.DOTALL)
            if without_comments.strip():
                break
            index += 1
            labels.append(matches[index].group(2))
            body_start = matches[index].end()
        end = matches[index + 1].start() if index + 1 < len(matches) else len(body)
        default = re.search(r"\bdefault\s*:", body[body_start:end])
        if default:
            end = body_start + default.start()
        yield labels, body[body_start:end], first_match
        index += 1


def extract_dispatch_switch(body, variables):
    for match in re.finditer(r"\bswitch\s*\(\s*(\$\w+)\s*\)\s*\{", body):
        if match.group(1) not in variables:
            continue
        opening = body.find("{", match.start(), match.end())
        depth = 0
        for index in range(opening, len(body)):
            if body[index] == "{":
                depth += 1
            elif body[index] == "}":
                depth -= 1
                if depth == 0:
                    return body[opening + 1:index], match.group(1), opening + 1
    return None, None, None


def has_restrictive_preg_match(body):
    for match in RE_PREG_PATTERN.finditer(body):
        literal = match.group(2)
        if len(literal) < 3:
            continue
        delimiter = literal[0]
        closing = literal.rfind(delimiter)
        if delimiter.isalnum() or delimiter == "\\" or closing <= 0:
            continue
        pattern = literal[1:closing]
        if pattern.startswith("^") and pattern.endswith("$") and not has_top_level_alternation(pattern[1:-1]) and not re.search(r"(?<!\\)\.\*|(?<!\\)\.\+", pattern):
            return True
    return False


def has_top_level_alternation(pattern):
    depth = 0
    in_character_class = False
    escaped = False
    for character in pattern:
        if escaped:
            escaped = False
        elif character == "\\":
            escaped = True
        elif character == "[":
            in_character_class = True
        elif character == "]" and in_character_class:
            in_character_class = False
        elif not in_character_class:
            if character == "(":
                depth += 1
            elif character == ")":
                depth = max(0, depth - 1)
            elif character == "|" and depth == 0:
                return True
    return False


def first_executable_position(case_body):
    candidates = []
    for match in re.finditer(r"(?:->|::)\s*(\w+)\s*\(|\b([A-Za-z_]\w*)\s*\(", case_body):
        name = match.group(1) or match.group(2)
        statement_end = case_body.find(";", match.start())
        statement = case_body[match.start():statement_end if statement_end >= 0 else len(case_body)]
        if "validarPermissao" in statement or "validarAuditarPermissao" in statement:
            continue
        if name.lower() not in {"if", "elseif", "switch", "while", "for", "foreach", "isset", "empty"}:
            candidates.append(match.start())
    candidates.extend(match.start() for match in re.finditer(r"\b(?:return|echo|print|throw)\b", case_body))
    return min(candidates) if candidates else len(case_body)


OPERATION_GROUPS = (
    {"consultar", "listar", "contar", "pesquisar"},
    {"cadastrar", "incluir"},
    {"alterar", "atualizar", "desativar", "reativar", "bloquear"},
    {"excluir", "remover"},
)


def resource_parts(value):
    tokens = value.split("_")
    for index, token in enumerate(tokens):
        for group in OPERATION_GROUPS:
            if token in group:
                return "_".join(tokens[:index]), group
    return None, None


def resource_authorizes_action(resource, action):
    if resource == action or action.startswith(f"{resource}_"):
        return True
    resource_entity, resource_group = resource_parts(resource)
    action_entity, action_group = resource_parts(action)
    return bool(resource_entity and resource_entity == action_entity and resource_group == action_group)


def validar_ci1(content):
    body, method_match = extract_method(content, "tratarLinkSemAssinatura")
    if body is None:
        return None
    if has_restrictive_preg_match(body):
        return None
    return build_issue("CI001", "CI1", "tratarLinkSemAssinatura sem preg_match restritivo", content, method_match)


def validar_ci2(content):
    body, method_match = extract_method(content, "processarControladorWebServices")
    if body is None:
        return None
    switch_body, _, _ = extract_dispatch_switch(body, {"$strServico"})
    if switch_body is not None and RE_CASE_LITERAL.search(switch_body):
        return None
    return build_issue("CI002", "CI2", "processarControladorWebServices sem dispatch explícito por serviço", content, method_match)


def validar_ci3(content):
    errors = []
    for method_name in ("processarControladorAjax", "processarControladorAjaxExterno"):
        body, method_match = extract_method(content, method_name)
        if body is None:
            continue
        switch_body, _, _ = extract_dispatch_switch(body, {"$strAcao", "$strAcaoAjax"})
        if switch_body is None or not RE_CASE_LITERAL.search(switch_body):
            errors.append(build_issue("CI003", "CI3", f"{method_name} sem dispatch explícito por ação", content, method_match))
    return errors


MAX_CALL_DEPTH = 6
MAX_RESOLUTION_DEPTH = 8
UTILITY_CLASSES = {
    "SessaoSEI", "SessaoSEIExterna", "PaginaSEI", "PaginaSEIExterna", "ConfiguracaoSEI", "LogSEI", "BancoSEI", "CacheSEI",
    "Exception", "Throwable", "Error", "DateTime", "DateTimeImmutable", "DateInterval", "DOMDocument", "DOMXPath", "SimpleXMLElement", "stdClass",
}
BUILTIN_TYPES = {"int", "float", "string", "bool", "array", "mixed", "object", "iterable", "callable", "void", "null", "false", "true", "never", "static", "readonly"}
IGNORED_METHODS = {"getInstance", "__construct"}
CONTROLLER_PORTS = (
    ("processarControladorWebServices", "ws"),
    ("processarControladorAjax", "interno"),
    ("processarControladorAjaxExterno", "externo"),
)
RESULT_SEVERITY = {"rn_valida": 0, "nao_comprovado": 1, "rn_sem_validacao": 2, "sem_rn": 3}
BAD_RESULTS = {"nao_comprovado", "rn_sem_validacao", "sem_rn"}
RE_CLASS_DECLARATION = re.compile(r"(?<!::)\bclass\s+(\w+)")
RE_CALL = re.compile(r"(->|::)\s*(\w+)\s*\(")
RE_FUNCTION = re.compile(r"\bfunction\s+&?\s*(\w+)\s*\(")
RE_DTO_METHOD = re.compile(r"(?:get|set|ret|is|unSet)(?:[A-Z]\w*)?|unRetTodos|unOrdTodos|adicionarCriterio(?:SqlNativo)?|agruparCriterios|remover(?:Criterios?|GrupoCriterio|CriteriosSqlNativos|CriterioSqlNativo)")
RE_VALIDA_PERMISSAO = re.compile(r"(?<!SessaoSEIExterna::getInstance\(\)->)\bvalidar(?:Auditar)?Permissao\s*\(")
RE_IDENTIDADE_EXTERNA = re.compile(r"->\s*(?:getNumIdUsuarioExterno|getNumIdAcessoExterno|getStrSiglaUsuarioExterno)\s*\(")
RE_SOAP_SERVER = re.compile(r"new\s+[\w\\]*SoapServer\s*\(\s*([^,)]*)")
RE_SET_CLASS = re.compile(r"->\s*setClass\s*\(\s*(['\"])\\?(\w+)\1")
RE_WSDL_OPERATION = re.compile(r"<(?:\w+:)?operation\s+name\s*=\s*['\"](\w+)['\"]")
RE_REQUEST = re.compile(r"\$_REQUEST\b")
RE_GET_POST_DIRECT = re.compile(r"\$_(?:GET|POST)\s*\[\s*['\"](?!acao['\"])\w+['\"]\s*\]")
RE_ECHO_VAR = re.compile(r"\b(?:echo|print)\b[^;\n]*?\$\w+")
RE_XML_CONCAT = re.compile(r"'[^'\n]*<[A-Za-z][^'\n]*'\s*\.\s*\$\w+|\"[^\"\n]*<[A-Za-z][^\"\n]*\"\s*\.\s*\$\w+")
RE_FUNCTION_CALL = re.compile(r"\b([A-Za-z_]\w*)\s*\(")
PHP_CONSTRUCTS = {
    "if", "elseif", "while", "for", "foreach", "switch", "match", "catch", "function", "fn", "use", "class", "array", "list",
    "isset", "empty", "unset", "declare", "return", "echo", "print", "exit", "die", "new", "clone", "throw", "yield",
    "include", "include_once", "require", "require_once", "and", "or", "xor", "instanceof", "static", "self", "parent",
}
# Funções sem efeito fora da requisição: texto, lista, número, tipo, data, codificação e montagem da resposta.
# Qualquer outra função conta como execução sem RN: arquivo, rede, processo, banco, e-mail ou código que o drill não segue.
RE_PURE_FUNCTION = re.compile(
    r"(?:str(?!eam_)|mb_|array_|preg_|ctype_|json_|libxml_|ob_|bc|html|url|rawurl|base64_|utf8_|iconv|date|gm"
    r"|is_(?!dir|file|link|readable|writ|executable|uploaded_file))\w*"
    r"|trim|ltrim|rtrim|explode|implode|join|count|sizeof|in_array|key_exists|min|max|abs|round|floor|ceil|intdiv|fmod|pow|sqrt|range"
    r"|sort|rsort|asort|arsort|ksort|krsort|usort|uasort|uksort|natsort|natcasesort|end|current|key|reset|next|prev|compact"
    r"|intval|floatval|boolval|settype|gettype|get_class|get_parent_class|get_object_vars|method_exists|property_exists|class_exists"
    r"|function_exists|defined|define|constant|substr|substr_count|substr_replace|ucfirst|ucwords|lcfirst|nl2br|wordwrap|sprintf|vsprintf"
    r"|printf|number_format|addslashes|stripslashes|chr|ord|dechex|hexdec|bin2hex|hex2bin|crc32|md5|sha1|hash|hash_hmac|hash_equals"
    r"|password_hash|password_verify|uniqid|random_bytes|random_int|rand|mt_rand|time|microtime|mktime|checkdate|header|headers_sent"
    r"|header_remove|http_response_code|flush|set_time_limit|ignore_user_abort|ini_set|ini_get|error_reporting|error_log|error_get_last"
    r"|error_clear_last|trigger_error|session_status|session_write_close|parse_url|parse_str|http_build_query|basename|dirname|pathinfo"
    r"|iterator_to_array|simplexml_load_string|filter_var|filter_input|print_r|var_export|var_dump|serialize|func_get_args|func_num_args"
    r"|usleep|sleep|stream_context_create",
    re.IGNORECASE,
)
# Leitura de arquivo fixo, sem variável no caminho, como a documentação do próprio módulo ou o corpo da requisição (php://input).
READ_ONLY_FILE_FUNCTIONS = {
    "readfile", "file_get_contents", "file", "file_exists", "is_file", "is_dir", "is_readable", "filesize", "filemtime",
    "md5_file", "sha1_file", "hash_file", "mime_content_type", "simplexml_load_file", "parse_ini_file",
}
SQL_METHODS = {"executarSql", "consultarSql", "paginarSql"}


def class_kind(name):
    """Classifica a classe chamada: `rn`, `bd`, `dinamica` (InfraRN ou InfraBD sem a classe concreta), `utilitaria` ou `outra`."""
    if name in ("InfraRN", "InfraBD"):
        return "dinamica"
    if name.endswith("RN"):
        return "rn"
    if name.endswith("BD"):
        return "bd"
    if name.lower() in {utility.lower() for utility in UTILITY_CLASSES} or name.lower().startswith("infra") or name.endswith(("DTO", "API")):
        return "utilitaria"
    return "outra"


def extract_block(content, opening):
    depth = 0
    for index in range(opening, len(content)):
        if content[index] == "{":
            depth += 1
        elif content[index] == "}":
            depth -= 1
            if depth == 0:
                return content[opening:index + 1]
    return content[opening:]


def extract_class_body(content, class_name):
    match = re.search(rf"(?<!::)\bclass\s+{re.escape(class_name)}\b[^{{]*\{{", content)
    if not match:
        return None
    return extract_block(content, match.end() - 1)


def mask_strings(code):
    """Troca o conteúdo dos literais de texto por espaços, sem mudar posições, para casar parênteses e chamadas."""
    chars = list(code)
    index = 0
    while index < len(chars):
        quote = chars[index]
        if quote not in "'\"":
            index += 1
            continue
        end = index + 1
        while end < len(chars) and chars[end] != quote:
            end += 2 if chars[end] == "\\" else 1
        for position in range(index + 1, min(end, len(chars))):
            if chars[position] not in "\r\n":
                chars[position] = " "
        index = end + 1
    return "".join(chars)


def matching_paren(text, opening):
    depth = 0
    for index in range(opening, len(text)):
        if text[index] == "(":
            depth += 1
        elif text[index] == ")":
            depth -= 1
            if depth == 0:
                return index
    return len(text) - 1


def matching_paren_backward(text, closing):
    depth = 0
    for index in range(closing, -1, -1):
        if text[index] == ")":
            depth += 1
        elif text[index] == "(":
            depth -= 1
            if depth == 0:
                return index
    return 0


def statement_after(text, start):
    """Expressão que começa em `start` e termina no `;` ou no fechamento do bloco em que está."""
    depth = 0
    for index in range(start, len(text)):
        char = text[index]
        if char in "([{":
            depth += 1
        elif char in ")]}":
            if depth == 0:
                return text[start:index]
            depth -= 1
        elif char == ";" and depth == 0:
            return text[start:index]
    return text[start:]


def read_php(path, onerror=None):
    try:
        with open(path, encoding="latin-1") as handle:
            return mask_php_comments(handle.read())
    except OSError as error:
        if onerror:
            onerror(error)
        return ""


def core_web_dir(path):
    """Pasta `web` do core: a que contém a pasta `modulos/` do `*Integracao.php`."""
    parts = os.path.abspath(path).split(os.sep)
    if "modulos" not in parts:
        return None
    return os.sep.join(parts[:parts.index("modulos")])


def build_index(path, own_content):
    """Índice do drill: a própria classe e os arquivos `.php` da pasta do módulo e da pasta `web`, lidos sob demanda.

    Vale só o arquivo com o nome da classe (`<Classe>.php`), e as pastas de teste ficam de fora: um dublê de teste
    nunca toma o lugar da classe real. A pasta do módulo vem antes, para a classe do módulo valer sobre a de outro.
    """
    classes = {match.group(1): own_content for match in RE_CLASS_DECLARATION.finditer(own_content)}
    files = {}
    web_dir = core_web_dir(path)
    for root in [os.path.dirname(os.path.abspath(path))] + ([web_dir] if web_dir else []):
        for directory, subdirs, names in os.walk(root):
            subdirs[:] = sorted(name for name in subdirs if name.lower() not in TEST_DIRECTORIES)
            for name in sorted(names):
                if name.endswith(".php"):
                    files.setdefault(name[:-4], os.path.join(directory, name))
    return {"classes": classes, "arquivos": files, "metodos": {}, "retornos": {}, "atributos": {}}


def class_source(index, class_name):
    """Código que declara a classe; None quando o drill não encontra a classe."""
    classes = index["classes"]
    if class_name not in classes:
        file_path = index["arquivos"].get(class_name)
        content = read_php(file_path) if file_path else ""
        classes[class_name] = content if extract_class_body(content, class_name) is not None else None
    return classes[class_name]


def class_parent(index, class_name):
    source = class_source(index, class_name) if class_name else None
    match = re.search(rf"(?<!::)\bclass\s+{re.escape(class_name)}\s+extends\s+\\?(\w+)", source) if source else None
    return match.group(1) if match else None


def class_methods(index, class_name):
    """Métodos declarados na classe: nome -> (parâmetros, tipo de retorno declarado, corpo ou None quando abstrato)."""
    if class_name not in index["metodos"]:
        methods = {}
        source = class_source(index, class_name)
        class_body = extract_class_body(source, class_name) if source else None
        if class_body:
            masked = mask_strings(class_body)
            for match in RE_FUNCTION.finditer(masked):
                closing = matching_paren(masked, match.end() - 1)
                declared = re.match(r"\s*:\s*\??\s*\\?(\w+)", masked[closing + 1:])
                opening = masked.find("{", closing)
                statement_end = masked.find(";", closing)
                body = None
                if opening >= 0 and not 0 <= statement_end < opening:
                    body = class_body[opening:opening + len(extract_block(masked, opening))]
                methods.setdefault(match.group(1), (masked[match.end():closing], declared.group(1) if declared else None, body))
        index["metodos"][class_name] = methods
    return index["metodos"][class_name]


def find_method(index, class_name, method, depth=0):
    """Método na classe ou nas classes-mãe: (classe que declara, parâmetros, retorno declarado, corpo) ou None."""
    if not class_name or depth > 5 or class_source(index, class_name) is None:
        return None
    methods = class_methods(index, class_name)
    if method in methods:
        return (class_name, *methods[method])
    return find_method(index, class_parent(index, class_name), method, depth + 1)


def new_context(index, class_name, scopes, params, depth=0):
    """Contexto de resolução de tipo: classe atual, trechos onde procurar atribuições e parâmetros do método."""
    return {"index": index, "classe": class_name, "escopos": scopes, "parametros": params or "", "profundidade": depth}


def deeper(context):
    return {**context, "profundidade": context["profundidade"] + 1}


def scan_calls(code):
    """Chamadas `->metodo(` e `::metodo(` do trecho, com o receptor de cada uma.

    Receptor: ("classe", Nome), ("variavel", "$x"), ("atributo", "nome"), ("new", Classe),
    ("retorno", abertura da chamada anterior) ou ("desconhecido", texto).
    """
    masked = mask_strings(code)
    calls = []
    for match in RE_CALL.finditer(masked):
        operator, method = match.group(1), match.group(2)
        end = match.start() - 1
        while end >= 0 and masked[end].isspace():
            end -= 1
        receiver = ("desconhecido", "")
        if end < 0:
            pass
        elif operator == "::":
            start = end
            while start >= 0 and (masked[start].isalnum() or masked[start] in "_\\"):
                start -= 1
            name = masked[start + 1:end + 1].lstrip("\\")
            receiver = ("desconhecido", masked[start:end + 1]) if start >= 0 and masked[start] == "$" else ("classe", name)
        elif masked[end] == ")":
            opening = matching_paren_backward(masked, end)
            created = re.fullmatch(r"new\s+\\?(\w+)\s*(?:\(.*\))?", masked[opening + 1:end].strip(), re.DOTALL)
            if created:
                receiver = ("new", created.group(1))
            elif any(call["abertura"] == opening for call in calls):
                receiver = ("retorno", opening)
        else:
            start = end
            while start >= 0 and (masked[start].isalnum() or masked[start] == "_"):
                start -= 1
            name = masked[start + 1:end + 1]
            before = start
            while before >= 0 and masked[before].isspace():
                before -= 1
            if start >= 0 and masked[start] == "$":
                static_property = masked[:start].rstrip().endswith("::")
                receiver = ("desconhecido", f"${name}") if static_property else ("variavel", f"${name}")
            elif before >= 1 and masked[before - 1:before + 1] == "->" and re.search(r"\$this\s*$", masked[:before - 1]):
                receiver = ("atributo", name)
            else:
                receiver = ("desconhecido", name)
        calls.append({"operador": operator, "metodo": method, "receptor": receiver, "abertura": match.end() - 1})
    return calls


def scan_functions(code):
    """Funções do PHP chamadas no trecho fora da lista de funções sem efeito, na ordem em que aparecem.

    Ficam de fora a chamada de método, a criação de objeto, a declaração de função, a chamada por variável, as construções da
    linguagem e a leitura de arquivo fixo, sem variável nos argumentos.
    """
    masked = mask_strings(code)
    names = []
    for match in RE_FUNCTION_CALL.finditer(masked):
        name = match.group(1)
        if name.lower() in PHP_CONSTRUCTS or RE_PURE_FUNCTION.fullmatch(name):
            continue
        opening = match.end() - 1
        if name.lower() in READ_ONLY_FILE_FUNCTIONS and "$" not in code[opening:matching_paren(masked, opening) + 1]:
            continue
        start = match.start()
        while start > 0 and (masked[start - 1].isalnum() or masked[start - 1] in "_\\"):
            start -= 1
        before = masked[max(0, start - 40):start].rstrip().rstrip("&").rstrip()
        if before.endswith(("->", "::", "$")) or re.search(r"\b(?:new|function|fn)$", before):
            continue
        names.append(name)
    return list(dict.fromkeys(names))


def resolved_calls(context, code):
    """Chamadas do trecho com as classes possíveis do receptor; `None` quando a evidência não comprova a classe."""
    calls = scan_calls(code)
    for call in calls:
        call["classes"] = receiver_classes(context, call["receptor"], calls)
    return calls


def receiver_classes(context, receiver, calls):
    kind, value = receiver
    if kind == "new":
        return {value}
    if kind == "classe":
        if value in ("self", "static"):
            return {context["classe"]}
        if value == "parent":
            return {class_parent(context["index"], context["classe"])}
        return {value}
    if kind == "variavel":
        return variable_classes(context, value)
    if kind == "atributo":
        return attribute_classes(deeper(context), context["classe"], value)
    if kind == "retorno":
        previous = next(call for call in calls if call["abertura"] == value)
        classes = set()
        for class_name in previous["classes"]:
            classes |= return_classes(deeper(context), class_name, previous["metodo"]) if class_name else {None}
        return classes
    return {None}


def expression_classes(context, expression):
    """Classes possíveis do valor de uma expressão: `new`, variável, atributo ou retorno de chamada."""
    if context["profundidade"] > MAX_RESOLUTION_DEPTH:
        return {None}
    expression = mask_strings(expression).strip()
    while expression.startswith("(") and matching_paren(expression, 0) == len(expression) - 1:
        expression = expression[1:-1].strip()
    created = re.fullmatch(r"new\s+\\?(\w+)\s*(?:\(.*\))?", expression, re.DOTALL)
    if created:
        return {created.group(1)}
    if re.fullmatch(r"\$\w+", expression):
        return variable_classes(context, expression)
    attribute = re.fullmatch(r"\$this\s*->\s*(\w+)", expression)
    if attribute:
        return attribute_classes(deeper(context), context["classe"], attribute.group(1))
    if expression.endswith(")"):
        calls = resolved_calls(deeper(context), expression)
        outer = next((call for call in calls if matching_paren(expression, call["abertura"]) == len(expression) - 1), None)
        if outer:
            classes = set()
            for class_name in outer["classes"]:
                classes |= return_classes(deeper(context), class_name, outer["metodo"]) if class_name else {None}
            return classes
    return {None}


def variable_classes(context, variable):
    """Classe da variável por evidência: atribuição no trecho, `catch` ou tipo declarado no parâmetro."""
    if variable == "$this":
        return {context["classe"]}
    if context["profundidade"] > MAX_RESOLUTION_DEPTH:
        return {None}
    name = re.escape(variable)
    for scope in context["escopos"]:
        masked = mask_strings(scope)
        classes = set()
        for match in re.finditer(rf"{name}\s*=(?![=>])", masked):
            classes |= expression_classes(deeper(context), statement_after(masked, match.end()))
        for match in re.finditer(rf"\bcatch\s*\(\s*\\?(\w+)[^)]*?{name}\s*\)", masked):
            classes.add(match.group(1))
        if re.search(rf"\bas\s+(?:\$\w+\s*=>\s*)?&?\s*{name}\b|\blist\s*\([^)]*{name}\b", masked):
            classes.add(None)
        if classes:
            return classes
    declared = re.search(rf"(?:^|[(,])\s*\??\s*\\?(\w+)\s+&?\s*(?:\.\.\.)?{name}\b", context["parametros"])
    if declared and declared.group(1).lower() not in BUILTIN_TYPES:
        return {declared.group(1)}
    return {None}


def attribute_classes(context, class_name, attribute):
    """Classe do atributo por evidência: tipo declarado na propriedade ou no construtor, ou atribuição em algum método."""
    key = (class_name, attribute)
    if key in context["index"]["atributos"]:
        return context["index"]["atributos"][key]
    if not class_name or context["profundidade"] > MAX_RESOLUTION_DEPTH or class_source(context["index"], class_name) is None:
        return {None}
    class_body = extract_class_body(class_source(context["index"], class_name), class_name)
    name = re.escape(attribute)
    declared = re.search(rf"\b(?:public|protected|private|var)(?:\s+(?:static|readonly))*\s+\??\s*\\?(\w+)\s+\${name}\b", mask_strings(class_body))
    if declared and declared.group(1).lower() not in BUILTIN_TYPES:
        classes = {declared.group(1)}
    else:
        classes = set()
        for params, _, body in class_methods(context["index"], class_name).values():
            if body is None:
                continue
            masked = mask_strings(body)
            for match in re.finditer(rf"\$this\s*->\s*{name}\s*=(?![=>])", masked):
                inner = new_context(context["index"], class_name, [body], params, context["profundidade"] + 1)
                classes |= expression_classes(inner, statement_after(masked, match.end()))
        if not classes:
            parent = class_parent(context["index"], class_name)
            classes = attribute_classes(deeper(context), parent, attribute) if parent else {None}
    context["index"]["atributos"][key] = classes
    return classes


def return_classes(context, class_name, method):
    """Classe devolvida pelo método: `getInstance`, tipo de retorno declarado ou expressão de cada `return`."""
    if method == "getInstance":
        return {class_name}
    key = (class_name, method)
    if key in context["index"]["retornos"]:
        return context["index"]["retornos"][key]
    found = find_method(context["index"], class_name, method)
    if context["profundidade"] > MAX_RESOLUTION_DEPTH or found is None or found[3] is None:
        return {None}
    _, params, declared, body = found
    if declared:
        if declared.lower() in ("self", "static"):
            return {class_name}
        return {None} if declared.lower() in BUILTIN_TYPES else {declared}
    inner = new_context(context["index"], class_name, [body], params, context["profundidade"] + 1)
    masked = mask_strings(body)
    classes = set()
    for match in re.finditer(r"\breturn\b", masked):
        classes |= expression_classes(inner, statement_after(masked, match.end()))
    classes = classes or {None}
    context["index"]["retornos"][key] = classes
    return classes


def rn_validates(index, class_name, method, seen, depth=0):
    """Confere se o método da RN, ou um método que ele chama, valida a permissão.

    O InfraRN despacha `metodo()` para `metodo`, `metodoConectado`, `metodoControlado` ou `metodoInterno`.
    Devolve "valida", "nao_valida", "classe" (RN não encontrada) ou "metodo" (método não encontrado), mais os corpos lidos.
    """
    if class_source(index, class_name) is None:
        return "classe", []
    for suffix in ("", "Conectado", "Controlado", "Interno"):
        found = find_method(index, class_name, method + suffix)
        if found is None or found[3] is None:
            continue
        _, params, _, body = found
        bodies = [body]
        if RE_VALIDA_PERMISSAO.search(body):
            return "valida", bodies
        if depth < 3 and (class_name, method) not in seen:
            seen.add((class_name, method))
            for call in resolved_calls(new_context(index, class_name, [body], params), body):
                for inner in call["classes"]:
                    if inner and class_kind(inner) in ("rn", "outra") and call["metodo"] not in IGNORED_METHODS:
                        status, inner_bodies = rn_validates(index, inner, call["metodo"], seen, depth + 1)
                        bodies.extend(inner_bodies)
                        if status == "valida":
                            return "valida", bodies
        return "nao_valida", bodies
    return "metodo", []


def evaluate_call(index, class_name, method, memo, visited, depth=0):
    """Drill da chamada; devolve a lista de resultados `(resultado, caminho)`, vazia quando não executa regra de negócio.

    `rn_valida`: chega a uma RN cujo método, ou um método que ele chama, valida a permissão; o drill para nela.
    `rn_sem_validacao`: chega a uma RN que não valida a permissão.
    `sem_rn`: executa sem RN: BD, SQL direto pelo BancoSEI, classe ou método que o drill não encontra ou mais de MAX_CALL_DEPTH níveis.
    `nao_comprovado`: chamada por objeto cuja classe a evidência não comprova, ou RN que o drill não encontra.
    Cada método percorrido entra em `visited`, com o passo, o tipo da classe e o corpo.
    """
    step = f"{class_name}::{method}"
    kind = class_kind(class_name)
    if class_name == "BancoSEI" and method in SQL_METHODS:
        return [("sem_rn", (f"{step} (SQL direto fora de RN)",))]
    if kind == "utilitaria" or method in IGNORED_METHODS:
        return []
    if kind == "rn":
        status, bodies = rn_validates(index, class_name, method, set())
        visited.extend((step, "rn", body) for body in bodies)
        return [{
            "valida": ("rn_valida", (step,)),
            "nao_valida": ("rn_sem_validacao", (f"{step} (RN sem validação de permissão)",)),
            "classe": ("nao_comprovado", (f"{step} (RN não encontrada)",)),
            "metodo": ("sem_rn", (f"{step} (método não encontrado)",)),
        }[status]]
    if kind == "bd":
        return [("sem_rn", (f"{step} (BD)",))]
    if kind == "dinamica":
        return [("nao_comprovado", (f"{step} (classe concreta não comprovada)",))]
    if class_source(index, class_name) is None:
        return [("sem_rn", (f"{step} (classe não encontrada)",))]
    key = (class_name, method)
    if key in memo:
        return memo[key]
    if depth >= MAX_CALL_DEPTH:
        return [("sem_rn", (f"{step} (mais de {MAX_CALL_DEPTH} níveis)",))]
    memo[key] = []
    found = find_method(index, class_name, method)
    if found is None or found[3] is None:
        memo[key] = [("sem_rn", (f"{step} (método não encontrado)",))]
        return memo[key]
    _, params, _, body = found
    visited.append((step, kind, body))
    inner = drill_code(new_context(index, class_name, [body], params), body, memo, visited, depth + 1)
    memo[key] = [(status, (step,) + steps) for status, steps in inner]
    return memo[key]


def receiver_text(call):
    kind, value = call["receptor"]
    if kind == "atributo":
        return f"$this->{value}"
    if kind == "retorno":
        return "(...)"
    return value or "(...)"


def drill_code(context, code, memo, visited, depth):
    """Drill de todas as chamadas do trecho, de método e de função: mediação completa, nenhuma chamada fica de fora."""
    outcomes = []
    for call in resolved_calls(context, code):
        if call["metodo"] in IGNORED_METHODS:
            continue
        for class_name in sorted(call["classes"], key=lambda name: name or ""):
            if class_name is not None:
                outcomes.extend(evaluate_call(context["index"], class_name, call["metodo"], memo, visited, depth))
            elif not RE_DTO_METHOD.fullmatch(call["metodo"]):
                outcomes.append(("nao_comprovado", (f"{receiver_text(call)}{call['operador']}{call['metodo']}() (classe não comprovada)",)))
    outcomes.extend(("sem_rn", (f"{name}() (função do PHP fora de RN)",)) for name in scan_functions(code))
    return list(dict.fromkeys(outcomes))


def overall(outcomes):
    """Resultado do `case`: o pior entre as chamadas; `nada` quando nenhuma executa regra de negócio."""
    if not outcomes:
        return "nada"
    return max((status for status, _ in outcomes), key=RESULT_SEVERITY.get)


def format_trails(outcomes, statuses=None):
    trails = [" -> ".join(steps) for status, steps in outcomes if statuses is None or status in statuses]
    return "; ".join(f"drill: {trail}" for trail in dict.fromkeys(trails))


def method_params(signature):
    opening = signature.find("(")
    return signature[opening + 1:matching_paren(signature, opening)] if opening >= 0 else ""


def case_authorized(case_body, actions, dispatch_variable, first_executable):
    """O `case` valida, antes de executar, a variável do dispatch ou um recurso literal plausível para cada ação."""
    authorized_actions = set()
    for auth in re.finditer(r"validar(?:Auditar)?Permissao\s*\(\s*([^,)]+)", case_body):
        if auth.start() > first_executable:
            continue
        argument = auth.group(1).strip()
        if argument == dispatch_variable:
            return True
        if re.fullmatch(r"['\"][^'\"]+['\"]", argument) and re.fullmatch(r"md_[a-z0-9]+(?:_[a-z0-9]+)+", argument[1:-1]):
            authorized_actions.update(action for action in actions if resource_authorizes_action(argument[1:-1], action))
    return set(actions).issubset(authorized_actions)


def actions_without_login(content):
    body, _ = extract_method(content, "obterAcoesAjaxExternasSemLogin")
    return set(re.findall(r"['\"]([a-z0-9_]+)['\"]", body)) if body else set()


def validar_ci4(content, index, without_login):
    """Drill de cada `case`, com a prova de autorização que vale em cada porta de entrada.

    Ajax interno: o `case` valida o recurso, ou toda chamada chega a uma RN que valida a permissão ou não executa nada.
    Web service: sem sessão, só a credencial do sistema autoriza; o `case` que executa algo valida a credencial antes.
    Ajax externo: a permissão do SIP não vale na sessão externa; sem filtro pelo usuário da sessão no caminho, avisa.
    Devolve erros, avisos e os corpos percorridos, que a CI10 confere.
    """
    errors, warnings, bodies = [], [], []
    class_match = RE_CLASS_DECLARATION.search(content)
    current_class = class_match.group(1) if class_match else None
    for method_name, port in CONTROLLER_PORTS:
        body, method_match = extract_method(content, method_name)
        if body is None:
            continue
        bodies.append((method_name, "controlador", body))
        variables = {"$strServico"} if port == "ws" else {"$strAcao", "$strAcaoAjax"}
        switch_body, dispatch_variable, switch_offset = extract_dispatch_switch(body, variables)
        if switch_body is None:
            continue
        params = method_params(method_match.group(0))
        method_opening = content.find("{", method_match.start(), method_match.end())
        for actions, case_body, case_match in dispatch_case_groups(switch_body):
            label = ", ".join(actions)
            first_executable = first_executable_position(case_body)
            visited = []
            outcomes = drill_code(new_context(index, current_class, [case_body, body], params), case_body, {}, visited, 0)
            bodies.extend(visited)
            result = overall(outcomes)
            position = method_opening + switch_offset + case_match.start()
            if port == "interno":
                if result in BAD_RESULTS and not case_authorized(case_body, actions, dispatch_variable, first_executable):
                    errors.append(build_issue(
                        "CI004", "CI4",
                        f"ação '{label}' não comprova a autorização em {method_name}: o case não valida o recurso e o drill "
                        f"não chega a uma RN que valida a permissão; {format_trails(outcomes, BAD_RESULTS)}",
                        content, position=position,
                    ))
            elif port == "ws":
                credential = re.search(r"(?:->|::)\s*validarPermissao\s*\(\s*\)", case_body)
                if result != "nada" and not (credential and credential.start() < first_executable):
                    errors.append(build_issue(
                        "CI004", "CI4",
                        f"serviço '{label}' executa em {method_name} sem validar a credencial do sistema, e sem sessão "
                        f"nem a RN nem validarPermissao autorizam; {format_trails(outcomes)}",
                        content, position=position,
                    ))
            elif result != "nada" and not set(actions) & without_login:
                identified = RE_IDENTIDADE_EXTERNA.search(case_body) or any(RE_IDENTIDADE_EXTERNA.search(text) for _, _, text in visited)
                if not identified:
                    warnings.append(build_issue(
                        "CI004", "CI4",
                        f"ação '{label}' do usuário externo executa em {method_name} sem filtro pelo usuário da sessão no caminho, "
                        f"e na sessão externa a permissão do SIP não autoriza: confirmar que o dado é público ou filtrar pelo "
                        f"usuário de SessaoSEIExterna; {format_trails(outcomes)}",
                        content, position=position,
                    ))
    return errors, warnings, bodies


def public_methods(index, class_name, depth=0):
    """Métodos públicos da classe e das classes-mãe: nome -> classe que declara."""
    if not class_name or depth > 5 or class_source(index, class_name) is None:
        return {}
    found = public_methods(index, class_parent(index, class_name), depth + 1)
    masked = mask_strings(extract_class_body(class_source(index, class_name), class_name))
    for match in RE_FUNCTION.finditer(masked):
        modifiers = re.search(r"((?:\b(?:public|protected|private|static|final|abstract)\s+)*)$", masked[:match.start()]).group(1)
        if "private" not in modifiers and "protected" not in modifiers:
            found[match.group(1)] = class_name
    return found


def validar_ci8(path, index, *, minima=False):
    """Endpoint SOAP do módulo: toda operação passa pelo gateway `__call`, e os métodos `...Monitorado` ficam protegidos."""
    errors, warnings = [], []
    endpoint = False
    module_dir = os.path.dirname(os.path.abspath(path))

    def incompleta(error):
        if minima:
            errors.append(build_issue("CI000", "CI8", f"Verificação SOAP incompleta: {error}", ""))

    for directory, names in pastas_php(module_dir, incompleta):
        for name in names:
            if minima and directory == module_dir and name == os.path.basename(path):
                continue
            source = read_php(os.path.join(directory, name), onerror=incompleta)
            servers = [server.group(1).strip() for server in RE_SOAP_SERVER.finditer(source)]
            if minima and SINAL_SOAP.search(source) and (not servers or not RE_SET_CLASS.search(source)):
                incompleta(name)
            if not servers:
                continue
            endpoint = True
            relative = os.path.relpath(os.path.join(directory, name), module_dir)
            operations, without_wsdl = set(), False
            for argument in servers:
                literal = re.fullmatch(r"(['\"])([^'\"]+)\1", argument)
                if argument.lower() == "null":
                    without_wsdl = True
                elif not literal:
                    warnings.append(build_issue("CI008", "CI8", f"{relative}: o drill não identifica o WSDL do SoapServer ({argument}); conferir as operações publicadas", source))
                else:
                    try:
                        wsdl = open(os.path.join(directory, literal.group(2)), encoding="utf-8", errors="replace").read()
                    except OSError:
                        warnings.append(build_issue("CI008", "CI8", f"{relative}: WSDL '{literal.group(2)}' não encontrado; conferir as operações publicadas", source))
                        continue
                    operations.update(RE_WSDL_OPERATION.findall(re.sub(r"<!--.*?-->", "", wsdl, flags=re.DOTALL)))
            for _, class_name in RE_SET_CLASS.findall(source):
                if find_method(index, class_name, "__call") is None:
                    errors.append(build_issue("CI008", "CI8", f"{relative}: o endpoint SOAP da classe {class_name} não tem gateway __call que valide sistema, serviço e endereço antes de cada operação", source))
                for method, owner in sorted(public_methods(index, class_name).items()):
                    if method.startswith("__"):
                        continue
                    if without_wsdl:
                        errors.append(build_issue("CI008", "CI8", f"{relative}: sem WSDL o SoapServer publica todo método público, e {owner}::{method} fica exposto sem passar pelo __call", source))
                    elif method in operations:
                        errors.append(build_issue("CI008", "CI8", f"{relative}: a operação '{method}' do WSDL é método público de {owner}, e a chamada SOAP pula a validação do __call", source))
                    elif method.endswith("Monitorado"):
                        warnings.append(build_issue("CI008", "CI8", f"{relative}: {owner}::{method} é público; declarar protected para o método só ser alcançado pelo __call", source))
    return errors, warnings, endpoint


def validar_ci9(content):
    """Ação que roda sem login é superfície pública: cada uma aparece para o agente justificar."""
    warnings = []
    for method_name in ("obterAcoesAjaxExternasSemLogin", "obterAcoesExternasSemLogin"):
        body, method_match = extract_method(content, method_name)
        if body is None:
            continue
        for action in dict.fromkeys(re.findall(r"['\"]([a-z0-9_]+)['\"]", body)):
            warnings.append(build_issue("CI009", "CI9", f"ação '{action}' roda sem login ({method_name}); confirmar que ela só devolve dado público", content, method_match))
    return warnings


def validar_ci10(content, bodies):
    """Entrada e saída no controlador e nos métodos que o drill percorre fora de RN e BD."""
    errors, warnings, seen = [], [], set()
    for where, kind, body in bodies:
        if kind in ("rn", "bd") or where in seen:
            continue
        seen.add(where)
        if RE_REQUEST.search(body):
            errors.append(build_issue("CI010", "CI10", f"{where} lê $_REQUEST; usar PaginaSEI::POST ou PaginaSEI::GET e normalizar o tipo", content))
        elif RE_GET_POST_DIRECT.search(body):
            errors.append(build_issue("CI010", "CI10", f"{where} lê $_GET ou $_POST direto; usar PaginaSEI::POST ou PaginaSEI::GET e normalizar o tipo", content))
        if RE_XML_CONCAT.search(body):
            warnings.append(build_issue("CI010", "CI10", f"{where} concatena variável em XML ou HTML sem codificar o valor", content))
        if RE_ECHO_VAR.search(body):
            warnings.append(build_issue("CI010", "CI10", f"{where} escreve a resposta com echo ou print, fora do retorno do controlador", content))
    return errors, warnings


def validar_ci5(content):
    for method_name in ("processarControladorWebServices", "processarControladorAjax", "processarControladorAjaxExterno"):
        body, method_match = extract_method(content, method_name)
        if body is None:
            continue
        for pattern in SENSITIVE_PATTERNS:
            match = re.search(pattern, body, re.DOTALL)
            if match:
                return build_issue("CI005", "CI5", f"payload sensível potencial em {method_name}: {match.group(0)}", content, method_match)
    return None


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
            lines.append(f"  ✗ {error['file']}: {error['codigo']} - {error['mensagem']}{suffix}")
        lines.append(sep)

    for result in file_results:
        errors = result.get("erros", [])
        warnings = result.get("avisos", [])
        if errors:
            lines.append(f"\n✗ {result['file']}")
            for error in errors:
                suffix = f" (linha {error['linha']})" if error.get("linha") else ""
                lines.append(f"   ✗ {error['codigo']} - {error['mensagem']}{suffix}")
        if warnings:
            lines.append(f"\n⚠ {result['file']}")
            for warning in warnings:
                suffix = f" (linha {warning['linha']})" if warning.get("linha") else ""
                lines.append(f"   ⚠ {warning['codigo']} - {warning['mensagem']}{suffix}")
        if result["status"] == "NOT_APPLICABLE":
            lines.append(f"\n{result['file']} - NOT_APPLICABLE por ausência de controladores no escopo.")
        elif not errors and not warnings:
            lines.append(f"\n✓ {result['file']} - conformidade total")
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
    if all(result["status"] == "NOT_APPLICABLE" for result in file_results):
        return "NOT_APPLICABLE"
    return "PASS"


def audit_file(path):
    try:
        content = open(path, "r", encoding="utf-8", errors="replace").read()
    except Exception as error:
        return {"file": os.path.basename(path), "erros": [{"codigo": "CI000", "regra": "?", "mensagem": f"Erro ao ler arquivo: {error}"}], "avisos": [], "status": "BLOCK"}

    code = mask_php_comments(content)
    minima = integracao_minima(os.path.basename(path), content)
    index = build_index(path, code)
    errors, warnings, endpoint = validar_ci8(path, index, minima=minima)
    if not minima:
        method_names = ["tratarLinkSemAssinatura", *(name for name, _ in CONTROLLER_PORTS)]
        if not any(extract_method(code, name)[0] is not None for name in method_names):
            errors.append(build_issue("CI000", "?", "parser não extraiu método controlador", code))
        for validator in (validar_ci1, validar_ci2):
            result = validator(code)
            if result:
                errors.append(result)
        errors.extend(validar_ci3(code))
        ci4_errors, ci4_warnings, bodies = validar_ci4(code, index, actions_without_login(code))
        errors.extend(ci4_errors)
        warnings.extend(ci4_warnings)
        ci5 = validar_ci5(code)
        if ci5:
            warnings.append(ci5)
        warnings.extend(validar_ci9(code))
        ci10_errors, ci10_warnings = validar_ci10(code, bodies)
        errors.extend(ci10_errors)
        warnings.extend(ci10_warnings)
    status = "NOT_APPLICABLE" if minima and not endpoint else "PASS"
    if errors or warnings:
        status = "BLOCK" if errors else "WARN"
    return {"file": os.path.basename(path), "path": path, "erros": errors, "avisos": warnings, "status": status}


def is_code_file(path):
    return os.path.basename(path).endswith("Integracao.php")


def run_audit(input_path, output_format="markdown", output_dir=None):
    file_results = []

    def invalid_target(path):
        return {
            "file": os.path.basename(path) or path,
            "erros": [{"codigo": "CI000", "regra": "?", "mensagem": "nenhum controlador de integração elegível analisado", "linha": None}],
            "avisos": [],
            "status": "BLOCK",
        }

    if os.path.isfile(input_path):
        if is_code_file(input_path):
            file_results.append(audit_file(input_path))
    elif os.path.isdir(input_path):
        for name in os.listdir(input_path):
            current = os.path.join(input_path, name)
            if os.path.isfile(current) and is_code_file(current):
                file_results.append(audit_file(current))
    elif "," in input_path:
        for raw_path in input_path.split(","):
            current = raw_path.strip()
            if os.path.isfile(current) and is_code_file(current):
                file_results.append(audit_file(current))
            else:
                file_results.append(invalid_target(current))
    if not file_results:
        file_results.append(invalid_target(input_path))
    verdict = determinar_verdict(file_results)
    json_output = formatar_json(file_results, verdict)
    if output_dir and output_format == "json":
        os.makedirs(output_dir, exist_ok=True)
        timestamp = datetime.now().strftime("%Y%m%d_%H%M%S")
        module_name = os.path.basename(input_path).replace("/", "_")
        out_file = os.path.join(output_dir, f"controladores-integracao-check_{timestamp}_{module_name}.json")
        with open(out_file, "w", encoding="utf-8") as handle:
            json.dump(json_output, handle, ensure_ascii=False, indent=2)
        print(f"Evidência salva em: {out_file}")
    if output_format == "json":
        return json_output, file_results, verdict
    return formatar_markdown(file_results, verdict), file_results, verdict


def main():
    parser = argparse.ArgumentParser(description="sei-verificacao-controladores: auditor de controladores de integração")
    parser.add_argument("--input", required=True, help="Arquivo, diretório, ou lista separada por vírgula")
    parser.add_argument("--format", choices=["json", "markdown"], default="markdown", help="Formato de saída")
    parser.add_argument("--output", help="Diretório para salvar evidência JSON")
    parser.add_argument("--exit-code", action="store_true", help="Retorna exit code em vez de imprimir output")
    args = parser.parse_args()

    output, file_results, verdict = run_audit(args.input, args.format, args.output)
    if args.format == "json" and not args.output:
        print(json.dumps(output, ensure_ascii=False, indent=2))
    elif not args.output:
        print(output)
    if args.exit_code:
        sys.exit({"PASS": 0, "NOT_APPLICABLE": 0, "WARN": 1, "BLOCK": 2}[verdict])


if __name__ == "__main__":
    main()
