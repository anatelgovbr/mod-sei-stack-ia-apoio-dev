#!/usr/bin/env python3
"""
sei-verificacao-rn
Valida nucleo robusto de RN SEI: inicializacao de banco, isolamento de BD por RN
e avisos contextuais de sufixo CRUD/controle manual.
Com --exit-code: 0=PASS, 1=WARN, 2=BLOCK
"""

import argparse
from datetime import datetime, timezone
import json
import os
import re
import sys

VERSION = "1.2.0"
SKILL_NAME = "sei-verificacao-rn"

CRUD_WRITE = ["cadastrar", "alterar", "excluir", "desativar", "reativar", "bloquear", "incluir", "remover"]
CRUD_READ = ["consultar", "listar", "contar"]
# Recurso auditado por operacao de leitura (AGENTS.md, "Permissao/auditoria RN, leitura"):
# consultar e bloquear compartilham _consultar; listar e contar compartilham _listar.
READ_RESOURCE_SUFFIX = {"consultar": "_consultar", "bloquear": "_consultar", "listar": "_listar", "contar": "_listar"}

RE_RN_CLASS = re.compile(r"\bclass\s+(\w+RN)\b")
RE_CLASS_EXTENDS = re.compile(r"\bclass\s+\w+\s+extends\s+\\?InfraRN\b")
RE_CLASS_PARENT = re.compile(r"\bclass\s+\w+\s+extends\s+\\?(\w+)")
RE_RN_PROPRIA = re.compile(r"\b(?:class|interface)\s+\w+RN\b(?!\s+extends\b)")
RE_PERSISTENCIA = re.compile(
    r"\bBancoSEI\b|\bnew\s+\\?\w+(?:RN|BD)\b|\b\w+(?:RN|BD)\s*::\s*\w+\s*\("
    r"|(?-i:\b\w+(?:RN|BD)(?:\s*\|\s*\w+)*\s+&?\$\w+)"
    r"|(?:\bfunction\s+|->\s*)(?:\w+(?:Controlado|Conectado)|(?:"
    + "|".join(CRUD_WRITE) + r"))\s*\(", re.IGNORECASE)
RE_INIT_METHOD = re.compile(r"protected\s+function\s+inicializarObjInfraIBanco\s*\(\s*\)(\s*:\s*[\w\\]+)?\s*\{[^}]*return\s+BancoSEI\s*::\s*getInstance\s*\(\s*\)", re.DOTALL)
RE_METHOD_SUFFIX = re.compile(r"function\s+(\w+)(Controlado|Conectado)\s*\(")
RE_METHOD_DEF = re.compile(r"function\s+(\w+)\s*\(")
RE_FECHAR_CONEXAO = re.compile(r"fecharConexao\s*\(|commitTransacao\s*\(|confirmarTransacao\s*\(|cancelarTransacao\s*\(", re.DOTALL)
RE_CATCH = re.compile(r"\bcatch\s*\(([^)]*)\)\s*\{", re.I)
RE_THROW_INFRA = re.compile(r"\bthrow\s+new\s+\\?InfraException\s*\(", re.I)
RE_OTHER_BD_CALL = re.compile(r"\bnew\s+\\?(\w+BD)\s*\(")
RE_THIS_CALL = re.compile(r"\$this\s*->\s*(\w+)\s*\(")
RE_VALIDA_AUDITAR = re.compile(r"\bvalidarAuditarPermissao\s*\(")
RE_VALIDA_PERMISSAO = re.compile(r"validarPermissao\s*\(")
RE_CONSTANT = re.compile(r"""\bconst\s+(\w+)\s*=\s*['"](\w+)['"]\s*;""")
RE_DELIMITER = re.compile(r"[][(){},]")
RE_BANK = r"\\?\bBancoSEI\s*::\s*getInstance\s*\(\s*\)"
RE_PHP_NON_CODE = re.compile(
    r"""//[^\n]*|\#(?!\[)[^\n]*|/\*.*?(?:\*/|\Z)"""
    r"""|<<<[ \t]*['"]?(\w+)['"]?[ \t]*\r?\n.*?^[ \t]*\1\b"""
    r"""|'(?:\\.|[^'\\])*'|"(?:\\.|[^"\\])*"|`(?:\\.|[^`\\])*`""",
    re.S | re.M,
)
RE_IN_MEMORY_INDEX = re.compile(r"(?<![\w\\$])\\?InfraArray\s*::\s*indexarArrInfraDTO\s*\(", re.IGNORECASE)
RE_EXTERNAL_EFFECT = re.compile(
    r"(?:\bmail\s*\(|new\s+(?:SoapClient|HttpClient|WebService\w*)\s*\(|\bcurl_\w+\s*\(|(?:->|::)\s*(?:notificar|enviar\w*|indexar\w*|reindexar\w*|publicar|integrar\w*|executarRequisicao|chamarWebService|consumirServico)\s*\()",
    re.IGNORECASE,
)
RE_HTTP_CLIENT_CALL = re.compile(
    r"\$(\w*(?:http|client|cliente|guzzle|requester)\w*)\s*->\s*(?:request|post|get|send)\s*\(",
    re.IGNORECASE,
)
RE_GUZZLE_CLIENT = re.compile(r"\$(\w+)\s*=\s*new\s+(?:\\)?GuzzleHttp\\Client\s*\(", re.IGNORECASE)
RE_INTEGRATION_CALL = re.compile(r"(?:\b[A-Z][A-Za-z0-9_\\]*Integracao\s*::|\$\w*Integracao\s*->)\s*(\w+)\s*\(")
RE_PURE_INTEGRATION_METHOD = re.compile(r"^(?:get|set|is|has|obter|validar|verificar|checar)\w*$", re.IGNORECASE)


def mask_php_non_code(content):
    """Preserva as posições e apenas os literais simples necessários a A1 e A3."""
    def mask(match):
        text = match.group()
        if re.fullmatch(r"""['"]\w+['"]""", text):
            return text
        return re.sub(r"[^\r\n]", " ", text)

    return RE_PHP_NON_CODE.sub(mask, content)


def call_arguments(code, start):
    """Separa argumentos após o '(' sem contar vírgulas de chamadas e listas internas."""
    args = []
    depth = 0
    for token in RE_DELIMITER.finditer(code, start):
        char = token.group()
        if char == ")" and not depth:
            return args + [code[start:token.start()].strip()]
        if char == "," and not depth:
            args.append(code[start:token.start()].strip())
            start = token.end()
        elif char in "([{":
            depth += 1
        elif char in ")]}":
            depth -= 1
    return []


def extract_method_body(content, opening_brace_pos):
    depth = 0
    i = opening_brace_pos
    while i < len(content):
        if content[i] == '{':
            depth += 1
        elif content[i] == '}':
            depth -= 1
            if depth == 0:
                return content[opening_brace_pos:i + 1]
        i += 1
    return content[opening_brace_pos:]


def iter_methods(content):
    for match in RE_METHOD_DEF.finditer(content):
        brace_pos = content.find('{', match.end())
        if brace_pos >= 0:
            yield match.group(1), extract_method_body(content, brace_pos), match


def build_issue(code, rule, message, content, match=None):
    line = None
    if match is not None:
        line = content[:match.start()].count("\n") + 1
    return {"codigo": code, "regra": rule, "mensagem": message, "linha": line}


def crud_operation(method_name, operations):
    nome = re.sub(r"(?:Controlado|Conectado)$", "", method_name, flags=re.I).lower()
    return nome if nome in operations else None


def has_manual_control(code):
    """C3: exige um fluxo do BancoSEI no mesmo método, não só os nomes das operações."""
    if not RE_RN_CLASS.search(code) or RE_CLASS_PARENT.search(code):
        return False
    for _, body, _ in iter_methods(code):
        for attempt in re.finditer(r"\btry\s*\{", body):
            block = extract_method_body(body, attempt.end() - 1)
            end = attempt.end() - 1 + len(block)
            handler = RE_CATCH.search(body, end)
            if not handler or body[end:handler.start()].strip():
                continue
            failure = extract_method_body(body, handler.end() - 1)
            aliases = re.findall(rf"(\$\w+)\s*=\s*{RE_BANK}\s*;", body[:end])
            bank = "|".join([RE_BANK, *map(re.escape, aliases)])
            calls = re.compile(rf"(?:{bank})\s*->\s*(\w+)\s*\(\s*\)")
            operations = calls.findall(body[:end])
            expected = ["abrirConexao", "abrirTransacao", "confirmarTransacao"]
            if [op for op in operations if op in expected] != expected or "confirmarTransacao" not in calls.findall(block):
                continue
            after = body[handler.end() - 1 + len(failure):]
            success = operations[operations.index("confirmarTransacao") + 1:] + calls.findall(after)
            if "cancelarTransacao" in calls.findall(failure) and "fecharConexao" in success:
                return True
    return False


def find_external_effect(body):
    body = RE_IN_MEMORY_INDEX.sub(lambda match: " " * len(match.group()), body)
    matches = list(RE_EXTERNAL_EFFECT.finditer(body))
    matches.extend(match for match in RE_HTTP_CLIENT_CALL.finditer(body) if not re.search(r"(?:DTO|RN|BD)$", match.group(1), re.IGNORECASE))
    for construction in RE_GUZZLE_CLIENT.finditer(body):
        call = re.search(
            rf"\${re.escape(construction.group(1))}\s*->\s*(?:request|post|get|send)\s*\(",
            body[construction.end():],
            re.IGNORECASE,
        )
        if call:
            matches.append(construction)
    matches.extend(match for match in RE_INTEGRATION_CALL.finditer(body) if not RE_PURE_INTEGRATION_METHOD.match(match.group(1)))
    return min(matches, key=lambda match: match.start()) if matches else None


def validar_t1(content):
    warnings = []
    for match in RE_METHOD_SUFFIX.finditer(content):
        method_name = match.group(1)
        found_suffix = match.group(2)
        lower = method_name.lower()
        expected = None
        if lower in CRUD_WRITE:
            expected = "Controlado"
        elif lower in CRUD_READ:
            expected = "Conectado"
        if expected and found_suffix != expected:
            warnings.append(build_issue("T001", "T1", f"Metodo CRUD {method_name} usa sufixo {found_suffix}; revisar expectativa {expected}", content, match))
    return warnings or None


def validar_t2(content):
    # Heranca indireta: o metodo vem da classe-mae, auditada no proprio arquivo.
    if not RE_CLASS_EXTENDS.search(content):
        return None
    if RE_INIT_METHOD.search(content):
        return None
    return build_issue("T002", "T2", "inicializarObjInfraIBanco() ausente ou sem BancoSEI::getInstance()", content)


def validar_t3(content):
    own_class_match = RE_RN_CLASS.search(content)
    own_class_name = own_class_match.group(1)[:-2] if own_class_match else None
    errors = []
    for match in RE_OTHER_BD_CALL.finditer(content):
        bd_class = match.group(1)
        if own_class_name and bd_class[:-2] != own_class_name:
            errors.append(build_issue("T003", "T3", f"RN chama BD de outra classe ({bd_class})", content, match))
    return errors or None


def validar_t4(content):
    match = RE_FECHAR_CONEXAO.search(content)
    if match:
        return build_issue("T004", "T4", "controle manual de conexao/transacao exige revisao contextual", content, match)
    return None


def audit_resources(body, constants, class_name):
    for call in RE_VALIDA_AUDITAR.finditer(body):
        args = call_arguments(body, call.end())
        if len(args) < 3 or args[1].upper() != "__METHOD__" or not re.search(r"\$\w+", args[2]):
            continue
        literal = re.fullmatch(r"""['"](\w+)['"]""", args[0])
        if literal:
            yield literal.group(1)
            continue
        reference = re.fullmatch(r"(\w+)\s*::\s*(\w+)", args[0])
        if reference and reference.group(1) in ("self", "static", class_name) and reference.group(2) in constants:
            yield constants[reference.group(2)]


def validar_auditoria(content, rule, manual, warnings):
    """A1/A3: compara recursos da mesma RN sem inferir a entidade pelo nome da classe."""
    cls = RE_RN_CLASS.search(content)
    class_name = cls.group(1) if cls else ""
    sigla = re.match(r"Md([A-Z][a-z0-9]*)", class_name)
    prefix = f"md_{sigla.group(1).lower()}_" if sigla else None
    class_body = extract_method_body(content, content.find("{", cls.end())) if cls else ""
    constants = dict(RE_CONSTANT.findall(class_body))
    checks = []
    by_operation = {}
    confirmed_entities = set()
    for name, body, match in iter_methods(content):
        operation = crud_operation(name, CRUD_WRITE + CRUD_READ)
        if not operation:
            continue
        if name.lower().endswith("controlado") and operation in CRUD_WRITE:
            kind = "A1"
        elif name.lower().endswith("conectado") and operation in READ_RESOURCE_SUFFIX:
            kind = "A3"
        elif manual and name.lower() == operation:
            kind = "A1" if operation in CRUD_WRITE else "A3"
        else:
            continue
        suffix = READ_RESOURCE_SUFFIX.get(operation, f"_{operation}")
        resources = {
            resource for resource in audit_resources(body, constants, class_name)
            if resource.endswith(suffix) and (not prefix or re.match(r"md_[a-z0-9]+_", resource))
        }
        if prefix:
            confirmed_entities.update(r[len(prefix):-len(suffix)] for r in resources if r.startswith(prefix))
        by_operation[operation] = resources
        if kind == rule:
            checks.append((operation, name, match, suffix, resources))

    code = "A001" if rule == "A1" else "A003"
    errors = []
    for operation, name, match, suffix, resources in checks:
        partner = {"contar": "listar", "bloquear": "consultar"}.get(operation)
        if not resources:
            message = f"'{name}' exige validarAuditarPermissao com recurso terminado em '{suffix}', __METHOD__ e dados"
            errors.append(build_issue(code, rule, message, content, match))
        elif by_operation.get(partner) and resources.isdisjoint(by_operation[partner]):
            message = f"'{name}' deve compartilhar o recurso completo de '{partner}'"
            errors.append(build_issue(code, rule, message, content, match))
        elif prefix and not any(resource.startswith(prefix) for resource in resources):
            message = f"'{name}': sigla do recurso difere de '{prefix}'; conferir o modulo no SIP"
            # A sigla inicial da classe pode ser da instituição, não do módulo (C6).
            entities = {r.split("_", 2)[2][:-len(suffix)] for r in resources}
            if (entities & confirmed_entities) - {""}:
                errors.append(build_issue(code, rule, message, content, match))
            elif warnings is not None:
                warnings.append(build_issue(code, rule, message, content, match))
    return errors or None


def validar_a1(content, manual=False, warnings=None):
    return validar_auditoria(content, "A1", manual, warnings)


def validar_a2(content):
    """WARN only public write-like wrappers; internal helpers do not require a user session."""
    warnings = []
    for method_name, body, match in iter_methods(content):
        lower = method_name.lower()
        if lower.endswith(("controlado", "interno", "conectado")) or not any(lower.startswith(kw) for kw in CRUD_WRITE):
            continue
        if not RE_VALIDA_AUDITAR.search(body) and not RE_VALIDA_PERMISSAO.search(body):
            warnings.append(build_issue(
                "A002", "A2",
                f"Metodo de escrita '{method_name}' sem verificacao de permissao/auditoria; confirmar se e helper interno",
                content, match
            ))
    return warnings or None


def validar_a3(content, manual=False, warnings=None):
    return validar_auditoria(content, "A3", manual, warnings)


def local_effects(methods):
    """Propaga o primeiro efeito pelos chamadores locais. Cada método entra na fila uma vez."""
    names = {name.lower() for name, _, _ in methods}
    callers = {}
    effects = {}
    for name, body, _ in methods:
        def resolve(call):
            target = call.group(1).lower()
            if target not in names and target + "conectado" in names:
                target += "conectado"
            if target not in names:
                return call.group()
            callers.setdefault(target, []).append((name.lower(), call))
            # O nome de um auxiliar conhecido (por exemplo, enviar) não comprova efeito.
            return " " * len(call.group())

        effect = find_external_effect(RE_THIS_CALL.sub(resolve, body))
        if effect:
            effects[name.lower()] = effect

    pending = list(effects)
    while pending:
        for caller, call in callers.get(pending.pop(), []):
            if caller not in effects:
                pending.append(caller)
            if caller not in effects or call.start() < effects[caller].start():
                effects[caller] = call
    return effects


def validar_t6(content):
    errors = []
    methods = list(iter_methods(content))
    effects = local_effects(methods)
    controlled_operations = {
        method_name[:-10].lower()
        for method_name, body, match in methods
        if method_name.lower().endswith("controlado")
    }
    for method_name, body, match in methods:
        effect = effects.get(method_name.lower())
        if not effect:
            continue
        if method_name.lower().endswith("controlado"):
            errors.append(build_issue(
                "T006", "T6",
                f"Metodo '{method_name}' executa efeito externo dentro da transacao",
                content, match,
            ))
            continue
        direct_controlled_calls = list(re.finditer(r"\$this\s*->\s*\w+Controlado\s*\(", body))
        if direct_controlled_calls:
            errors.append(build_issue(
                "T006", "T6",
                f"Wrapper '{method_name}' chama metodo *Controlado protegido diretamente antes de efeito externo",
                content, match,
            ))
            continue
        persistence_calls = [
            call
            for call in RE_THIS_CALL.finditer(body)
            if call.group(1).lower() in controlled_operations
        ]
        crud_pattern = "|".join(CRUD_WRITE + CRUD_READ)
        persistence_calls.extend(re.finditer(rf"\$\w*(?:RN|BD)\s*->\s*(?:{crud_pattern})\w*\s*\(", body, re.IGNORECASE))
        if persistence_calls:
            line_start = max(content.rfind(delimiter, 0, match.start()) for delimiter in "\n}") + 1
            signature = content[line_start:match.start()]
            is_public = "protected" not in signature and "private" not in signature
            if not is_public or any(call.start() > effect.start() for call in persistence_calls):
                errors.append(build_issue(
                    "T006", "T6",
                    f"Wrapper '{method_name}' deve ser publico e concluir toda persistencia antes do primeiro efeito externo",
                    content, match,
                ))
    return errors or None


def validar_t5(content):
    warnings = []
    handled = False
    for handler in RE_CATCH.finditer(content):
        caught = re.search(r"\$\w+", handler.group(1))
        variable = caught.group() if caught else None
        block = extract_method_body(content, handler.end() - 1)
        for nested in reversed(list(RE_CATCH.finditer(block))):
            start = nested.end() - 1
            block = block[:nested.start()] + block[start + len(extract_method_body(block, start)):]
        if variable and re.search(rf"\bthrow\s+{re.escape(variable)}\s*;", block):
            handled = True
        for throw in RE_THROW_INFRA.finditer(block):
            handled = True
            args = call_arguments(block, throw.end())
            if len(args) < 2 or args[1] != variable:
                warnings.append(build_issue("T005", "T5", "InfraException sem a causa original deste catch", content, handler))
                break
    if not handled and RE_METHOD_SUFFIX.search(content):
        return build_issue("T005", "T5", "padrao try/catch com InfraException nao encontrado; revisar contexto", content)
    return warnings or None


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
        if not errors and not warnings:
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
    return "PASS"


def find_parent_file(parent, path):
    """Procura a classe-mae na pasta da classe e nas pastas rn/ acima dela, como o core em sei/web/rn."""
    directory = os.path.dirname(os.path.abspath(path))
    while True:
        for candidate in (os.path.join(directory, f"{parent}.php"), os.path.join(directory, "rn", f"{parent}.php")):
            if os.path.isfile(candidate):
                return candidate
        above = os.path.dirname(directory)
        if above == directory:
            return None
        directory = above


def inherits_infra_rn(code, path):
    """Segue a heranca ate InfraRN. Classe-mae sem arquivo e ciclo nao contam: a auditoria bloqueia."""
    visited = {os.path.abspath(path)}
    while not RE_CLASS_EXTENDS.search(code):
        parent = RE_CLASS_PARENT.search(code)
        path = find_parent_file(parent.group(1), path) if parent else None
        if path is None or path in visited:
            return False
        visited.add(path)
        code = mask_php_non_code(open(path, "r", encoding="utf-8", errors="replace").read())
    return True


def audit_file(path):
    try:
        content = open(path, "r", encoding="utf-8", errors="replace").read()
    except Exception as error:
        return {"file": os.path.basename(path), "erros": [{"codigo": "T000", "regra": "?", "mensagem": f"Erro ao ler arquivo: {error}"}], "avisos": [], "status": "BLOCK"}

    code = mask_php_non_code(content)
    manual = not inherits_infra_rn(code, path)
    if manual and not has_manual_control(code):
        if RE_RN_PROPRIA.search(code) and not RE_PERSISTENCIA.search(code):
            aviso = {"codigo": "T200", "regra": "?", "mensagem": "sem heranca de InfraRN e sem acesso a banco, RN ou BD; confirmar que nao persiste"}
            return {"file": os.path.basename(path), "path": path, "erros": [], "avisos": [aviso], "status": "WARN"}
        return {"file": os.path.basename(path), "erros": [{"codigo": "T200", "regra": "?", "mensagem": "RN sem heranca de InfraRN nem fluxo manual completo do BancoSEI"}], "avisos": [], "status": "BLOCK"}

    errors = []
    warnings = []

    t2 = validar_t2(code)
    if t2:
        errors.append(t2)

    t3 = validar_t3(code)
    if t3:
        errors.extend(t3)

    a1 = validar_a1(code, manual, warnings)
    if a1:
        errors.extend(a1)

    a3 = validar_a3(code, manual, warnings)
    if a3:
        errors.extend(a3)

    t6 = validar_t6(code)
    if t6:
        errors.extend(t6)

    for validator in (validar_t1, validar_t4, validar_t5, validar_a2):
        result = validator(code)
        if not result:
            continue
        if isinstance(result, list):
            warnings.extend(result)
        else:
            warnings.append(result)

    status = "BLOCK" if errors else ("WARN" if warnings else "PASS")
    return {"file": os.path.basename(path), "path": path, "erros": errors, "avisos": warnings, "status": status}


def is_rn_file(path):
    return os.path.basename(path).endswith("RN.php")


def run_audit(input_path, output_format="markdown"):
    file_results = []
    if os.path.isfile(input_path):
        if is_rn_file(input_path):
            file_results.append(audit_file(input_path))
    elif os.path.isdir(input_path):
        for name in os.listdir(input_path):
            current = os.path.join(input_path, name)
            if os.path.isfile(current) and is_rn_file(current):
                file_results.append(audit_file(current))
    elif "," in input_path:
        for raw_path in input_path.split(","):
            current = raw_path.strip()
            if os.path.exists(current) and is_rn_file(current):
                file_results.append(audit_file(current))
    if not file_results:
        file_results.append({
            "file": os.path.basename(input_path) or input_path,
            "erros": [{"codigo": "T000", "regra": "?", "mensagem": "nenhuma classe RN elegivel analisada", "linha": None}],
            "avisos": [],
            "status": "BLOCK",
        })
    verdict = determinar_verdict(file_results)
    if output_format == "json":
        return formatar_json(file_results, verdict), file_results, verdict
    return formatar_markdown(file_results, verdict), file_results, verdict


def main():
    parser = argparse.ArgumentParser(description="sei-verificacao-rn: auditor de RN SEI")
    parser.add_argument("--input", required=True, help="Arquivo RN, diretorio rn/ ou lista separada por virgula")
    parser.add_argument("--format", choices=["json", "markdown"], default="markdown", help="Formato de saida")
    parser.add_argument("--exit-code", action="store_true", help="Retorna exit code ao inves de imprimir output")
    args = parser.parse_args()
    output, file_results, verdict = run_audit(args.input, args.format)
    if args.format == "json":
        print(json.dumps(output, ensure_ascii=False, indent=2))
    else:
        print(output)
    if args.exit_code:
        sys.exit({"PASS": 0, "WARN": 1, "BLOCK": 2}.get(verdict, 0))


if __name__ == "__main__":
    main()
