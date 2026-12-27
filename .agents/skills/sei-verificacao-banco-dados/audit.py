#!/usr/bin/env python3
"""
sei-verificacao-banco-dados
Skill autonoma de code review para validacao de modelagem de dados SEI/SIP
contra os padroes dos manuais TRF4.

Aceita: arquivo PHP (dto/bd), multiplos arquivos, diretorio de modulo, DDL raw
Output: JSON ou Markdown com erros/avisos e veredito (BLOCK/WARN/PASS)
Com --exit-code: 0=PASS, 1=WARN, 2=BLOCK
"""

import sys
import os
import re
import json
import argparse
from datetime import datetime, timezone
from pathlib import Path
from typing import Optional


VERSION = "1.0.0"
SKILL_NAME = "sei-verificacao-banco-dados"


# ═══════════════════════════════════════════════════════════════
# REGEX PATTERNS: PHP (InfraPHP DTO/BD)
# ═══════════════════════════════════════════════════════════════

RE_SEM_TABELA = re.compile(
    r"getStrNomeTabela\s*\([^)]*\)\s*(?::\s*\??string)?\s*\{\s*return\s+null\s*;", re.IGNORECASE)
RE_TABELA = re.compile(
    r"getStrNomeTabela\s*\([^)]*\)\s*(?::\s*\??string)?\s*\{[^}]*?return\s+['\"]([^'\"]+)['\"]",
    re.DOTALL
)
RE_COLUNA_DTO = re.compile(
    r"adicionarAtributoTabela\s*\(\s*([^,]+)\s*,\s*['\"]?([^,'\"]+)['\"]?\s*,\s*['\"]?([^),]+)['\"]?",
    re.DOTALL
)
RE_PK = re.compile(
    r"configurarPK\s*\(\s*['\"]([^'\"]+)['\"]\s*,\s*([^)]+)\)",
    re.DOTALL
)
RE_FK = re.compile(
    r"configurarFK\s*\(\s*['\"]([^'\"]+)['\"]\s*,\s*['\"]([^'\"]+)['\"]\s*,\s*['\"]([^'\"]+)['\"]",
    re.DOTALL
)
RE_EXC_LOGICA = re.compile(
    r"""configurarExclusaoLogica\s*\(\s*(?:['"]([^'"]+)['"]\s*(?:,\s*['"][^'"]+['"]\s*)?)?\)"""
)
RE_COLUNA_RELACIONADA = re.compile(
    r"adicionarAtributoTabelaRelacionada\s*\(\s*([^,]+)\s*,\s*([^,]+)\s*,\s*([^,]+)\s*,\s*([^)]+)\)",
    re.DOTALL
)
RE_DOCBLOCK_TABLE = re.compile(r"@table[^\S\r\n]+([^\s*@].*)")
RE_DOCBLOCK_COLUMN = re.compile(r"@column[^\S\r\n]+(\w+)[^\S\r\n]+([^\s*@].*)")
RE_META_PK_CALL = re.compile(
    r"adicionarChavePrimaria\s*\(\s*['\"]([^'\"]+)['\"]\s*,\s*['\"]([^'\"]+)['\"]\s*,\s*\[([^\]]*)\]",
    re.IGNORECASE,
)
RE_META_FK_CALL = re.compile(
    r"adicionarChaveEstrangeira\s*\(\s*['\"]([^'\"]+)['\"]\s*,\s*['\"]([^'\"]+)['\"]\s*,\s*\[([^\]]*)\]\s*,\s*['\"]([^'\"]+)['\"]\s*,\s*\[([^\]]*)\]",
    re.IGNORECASE,
)
RE_META_INDEX_CALL = re.compile(
    r"criarIndice\s*\(\s*['\"]([^'\"]+)['\"]\s*,\s*['\"]([^'\"]+)['\"]\s*,\s*\[([^\]]*)\]",
    re.IGNORECASE,
)
RE_SIN_ATIVO_COLUNA = re.compile(r"['\"]sin_ativo['\"]", re.IGNORECASE)
RE_FK_CONSTRAINT = re.compile(r"fk_md_\w+_\w+_\w+")
RE_PK_CONSTRAINT = re.compile(r"pk_md_\w+_\w+")
RE_AK_CONSTRAINT = re.compile(r"ak_md_\w+_\w+(?:_\w+)*")
RE_SEQ_NOME = re.compile(r"seq_\w+")
RE_INDEX_CREATE = re.compile(r"CREATE\s+INDEX", re.IGNORECASE)

RE_TIPO_PK_SEQUENCIAL = re.compile(r"TIPO_PK_SEQUENCIAL|TIPO_PK_NATIVA", re.IGNORECASE)

RE_VARCHAR = re.compile(r"varchar\s*\(\s*\d+\s*\)", re.IGNORECASE)
RE_NUMERIC = re.compile(r"numeric\s*\(\s*\d+\s*(?:,\s*\d+)?\s*\)", re.IGNORECASE)
RE_CHAR = re.compile(r"char\s*\(\s*\d+\s*\)", re.IGNORECASE)
RE_INTEGER = re.compile(r"\b(integer|int)\b", re.IGNORECASE)
RE_SMALLINT = re.compile(r"\bsmallint\b", re.IGNORECASE)
RE_BOOLEAN = re.compile(r"\bboolean\b", re.IGNORECASE)
RE_DATE = re.compile(r"\bdate\b", re.IGNORECASE)
RE_TIMESTAMP = re.compile(r"\btimestamp\b", re.IGNORECASE)
RE_BLOB = re.compile(r"\bblob\b", re.IGNORECASE)
RE_SERIAL = re.compile(r"\bserial\b", re.IGNORECASE)
RE_MONEY = re.compile(r"\bmoney\b", re.IGNORECASE)
RE_TEXT = re.compile(r"\btext\b", re.IGNORECASE)
RE_SEQ_TABLE = re.compile(r"^seq_")
# Sequence de tabela do core que o modulo recria depois de gravar com id calculado (K8 de sei-verificacao-tarefa).
SEQUENCIAS_DO_CORE = {"seq_tarefa"}


# ═══════════════════════════════════════════════════════════════
# REGEX PATTERNS: SQL/DDL
# ═══════════════════════════════════════════════════════════════

RE_CREATE_TABLE = re.compile(
    r'CREATE\s+TABLE\s+(\w+)\s*\((.+)\)\s*;?',
    re.DOTALL | re.IGNORECASE
)
NOME_RESTRICAO = r"(?:\bCONSTRAINT\s+([\w$#]+)\s+)?"
RE_CHAVE_SQL = re.compile(
    NOME_RESTRICAO + r"\b(PRIMARY\s+KEY|UNIQUE)\b(?:\s+(?:KEY|INDEX)\s+([\w$#]+))?(?:\s*\(([^)]+)\))?",
    re.IGNORECASE,
)
RE_FOREIGN_KEY_SQL = re.compile(
    NOME_RESTRICAO + r'\bFOREIGN\s+KEY\s*\(([^)]+)\)\s*REFERENCES\s+(\w+)\s*\(([^)]+)\)',
    re.IGNORECASE
)
COMMENT_VAZIO = r"""(?:'\s*'|"\s*"|NULL\b)"""
RE_COMMENT_VAZIO = re.compile(r"\bCOMMENT\s*=?\s*" + COMMENT_VAZIO, re.I)
RE_CREATE_INDEX_SQL = re.compile(
    r'CREATE\s+(?:UNIQUE\s+)?INDEX\s+(?:(\w+)\s+)?ON\s+(\w+)\s*\(([^)]+)\)',
    re.DOTALL | re.IGNORECASE
)
RE_SEQ_NATIVE = re.compile(r'criarSequencialNativa\s*\(\s*[\'"]seq_(\w+)', re.IGNORECASE)
RE_SEQ_MYSQL = re.compile(
    r'create\s+table\s+seq_(\w+)\s*\(',
    re.IGNORECASE
)
RE_SEQ_SQLSERVER = re.compile(
    r'\bidentity\s*\(\s*[+-]?\d+\s*,\s*1\s*\)',
    re.IGNORECASE
)
RE_GENERATED_IDENTITY = re.compile(r'\bGENERATED\s+(?:ALWAYS|BY\s+DEFAULT)\s+AS\s+IDENTITY\b', re.IGNORECASE)
RE_TEXT_TYPE = re.compile(r'^TEXT\b', re.IGNORECASE)
RE_AUTOINCREMENT = re.compile(r'AUTO_INCREMENT\s*=\s*(\d+)', re.IGNORECASE)
RE_BIGINT = re.compile(r'\bbigint\b', re.IGNORECASE)
RE_BLOB2 = re.compile(r'\bblob\b', re.IGNORECASE)
RE_TEXT2 = re.compile(r'\btext\b', re.IGNORECASE)
RE_SERIAL2 = re.compile(r'\bserial\b', re.IGNORECASE)
RE_MONEY2 = re.compile(r'\bmoney\b', re.IGNORECASE)
RE_NUMERIC_COL = re.compile(
    r'numeric\s*\(\s*(\d+)\s*,\s*(\d+)\s*\)',
    re.IGNORECASE
)
RE_INTEGER_COL = re.compile(
    r'(?:(?:big|small|tiny)\s*int|integer|int)\s*(\(\s*\d+\s*\))?',
    re.IGNORECASE
)
RE_VARCHAR_COL = re.compile(
    r'(?:var)?char\s*\(\s*(\d+)\s*\)',
    re.IGNORECASE
)


# ═══════════════════════════════════════════════════════════════
# REGRAS: definicao e validadores
# ═══════════════════════════════════════════════════════════════

REGRAS = [
    {
        "id": "DB01",
        "nome": "Nome tabela md_<sigla>_<entidade>",
        "severidade": "erro",
        "base": "Manual SEI MD §Tabela",
    },
    {
        "id": "DB02",
        "nome": "Relacionamento N:N",
        "severidade": "erro",
        "base": "Manual SEI MD §Tabelas",
    },
    {
        "id": "DB03",
        "nome": "Limite de 26 caracteres",
        "severidade": "erro",
        "base": "Manual SEI MD §Regras Gerais",
    },
    {
        "id": "DB04",
        "nome": "PK sequencial",
        "severidade": "erro",
        "base": "Manual SEI MD §Colunas",
    },
    {
        "id": "DB05",
        "nome": "FK constraint naming",
        "severidade": "erro",
        "base": "Manual SEI MD §Chave Estrangeira",
    },
    {
        "id": "DB06",
        "nome": "sin_ativo em exclusao logica",
        "severidade": "erro",
        "base": "Manual SEI MD §Colunas",
    },
    {
        "id": "DB07",
        "nome": "PK constraint naming",
        "severidade": "erro",
        "base": "Manual SEI MD §Chave Primária",
    },
    {
        "id": "DB08",
        "nome": "Tipos SQL-99",
        "severidade": "erro",
        "base": "Manual SEI MD §Tipos de Dados",
    },
    {
        "id": "DB09",
        "nome": "Índice de FK e nome de índice comum",
        "severidade": "aviso",
        "base": "Manual SEI MD §Índices",
    },
    {
        "id": "DB10",
        "nome": "Sequence naming",
        "severidade": "aviso",
        "base": "Manual SEI MD §Sequências",
    },
    {
        "id": "DB11",
        "nome": "AK constraint naming",
        "severidade": "aviso",
        "base": "Manual SEI MD §Chave Alternativa",
    },
    {
        "id": "DB12",
        "nome": "Descrição no DocBlock do DTO e metadado físico comment",
        "severidade": "aviso",
        "base": "Manual SEI MD §Regras Gerais",
    },
    {
        "id": "DB13",
        "nome": "Sem verbos no nome",
        "severidade": "aviso",
        "base": "Manual SEI MD §Tabela",
    },
    {
        "id": "DB14",
        "nome": "Singular",
        "severidade": "aviso",
        "base": "Manual SEI MD §Regras Gerais",
    },
    {
        "id": "DB15",
        "nome": "Formato do nome",
        "severidade": "aviso",
        "base": "Manual SEI MD §Regras Gerais",
    },
    {
        "id": "DB16",
        "nome": "Contrato InfraDTO::getStrNomeTabela() e montar()",
        "severidade": "erro",
        "base": "Core InfraDTO.php vs. Manual SEI Cap. 4",
    },
]


# ═══════════════════════════════════════════════════════════════
# ENTITIES: estruturas extraidas de PHP/DDL
# ═══════════════════════════════════════════════════════════════

class Entity:
    def __init__(self, nome_tabela: str, arquivos: list[str]):
        self.nome_tabela = nome_tabela
        self.arquivos = arquivos
        self.colunas = []
        self.pk_coluna = None
        self.pk_tipo = None
        self.pk_colunas = []
        self.pk_tipos = {}
        self.fks = []
        self.fk_constraints = []
        self.colunas_relacionadas = []
        self.tem_exclusao_logica = False
        self.campo_exclusao_logica = None
        self.tem_docblock = False
        self.dto_pks = {}
        self.ddl_pks = {}
        self.declaracoes_pk = []
        self.docs_incompletos = {}
        self.contratos_invalidos = []
        self.aks = {}
        self.constraint_pk = None
        self.constraints_fk = []
        self.constraints_ak = []
        self.constraints_index = []
        self.indices = []
        self.supplemental_constraints_fk = []
        self.tem_sequence = False
        self.tipos_invalidos = []
        self.sequencias_encontradas = []
        self.sequencias_helper = []
        self.tem_bigint = False
        self.tem_blob = False
        self.tem_text = False
        self.tem_geracao_automatica = False
        self.eh_dto_sem_tabela = False
        self.tem_definicao_tabela = False
        self.tem_alteracao_tabela = False
        self.sequencia_nativa_override = None
        self.sequencia_nativa_overrides = []
        self.evidencias = {}

    def registrar_evidencia(self, tipo: str, arquivo: str, linha: int, objeto: str = None):
        evidencia = {"arquivo": arquivo, "linha": linha}
        chaves = [tipo]
        if objeto:
            chaves.insert(0, f"{tipo}:{objeto.lower()}")
        for chave in chaves:
            if evidencia not in self.evidencias.setdefault(chave, []):
                self.evidencias[chave].append(evidencia)

    def obter_evidencia(self, tipo: str = "tabela", objeto: str = None) -> dict:
        chave = f"{tipo}:{objeto.lower()}" if objeto else tipo
        candidatas = self.evidencias.get(chave) or self.evidencias.get(tipo) or self.evidencias.get("tabela")
        if candidatas:
            return candidatas[0].copy()
        return {"arquivo": self.arquivos[0] if self.arquivos else "", "linha": 1}

    def adicionar_coluna(self, nome: str, tipo: str = None, arquivo: str = None, linha: int = None):
        self.colunas.append({"nome": nome, "tipo": tipo})
        if arquivo and linha:
            self.registrar_evidencia("coluna", arquivo, linha, nome)

    def adicionar_fk(self, coluna: str, tabela_ref: str, coluna_ref: str, arquivo: str = None, linha: int = None):
        self.fks.append({
            "coluna": coluna,
            "coluna_sql": coluna,
            "tabela_ref": tabela_ref,
            "tabela_ref_base": normalize_table_ref(tabela_ref),
            "coluna_ref": coluna_ref,
            "coluna_ref_base": normalize_column_ref(coluna_ref),
        })
        if arquivo and linha:
            self.registrar_evidencia("fk", arquivo, linha, coluna)


def parse_php_array_items(raw: str) -> list[str]:
    return [match.group(1).strip() for match in re.finditer(r"['\"]([^'\"]+)['\"]", raw)]


def split_php_args(raw: str) -> list[str]:
    args = []
    start = 0
    depth = 0
    quote = None
    for index, char in enumerate(raw):
        if quote:
            if char == quote and (index == 0 or raw[index - 1] != "\\"):
                quote = None
        elif char in "'\"":
            quote = char
        elif char in "([":
            depth += 1
        elif char in ")]":
            depth -= 1
        elif char == "," and depth == 0:
            args.append(raw[start:index].strip())
            start = index + 1
    args.append(raw[start:].strip())
    return args


def extract_php_calls(content: str, function_name: str):
    pattern = re.compile(rf"\b{re.escape(function_name)}\s*\(", re.IGNORECASE)
    for match in pattern.finditer(content):
        opening = content.find("(", match.start(), match.end())
        depth = 0
        quote = None
        for index in range(opening, len(content)):
            char = content[index]
            if quote:
                if char == quote and content[index - 1] != "\\":
                    quote = None
            elif char in "'\"":
                quote = char
            elif char == "(":
                depth += 1
            elif char == ")":
                depth -= 1
                if depth == 0:
                    yield split_php_args(content[opening + 1:index]), match.start()
                    break


def php_literal(raw: str) -> str:
    value = raw.strip()
    if len(value) >= 2 and value[0] == value[-1] and value[0] in "'\"":
        return value[1:-1]
    return value


def get_entity(entities: dict[str, Entity], table_name: str, path: str) -> Entity:
    entity = entities.get(table_name)
    if entity is None:
        entity = Entity(table_name, [path])
        entity.tem_docblock = True
        entities[table_name] = entity
    elif path not in entity.arquivos:
        entity.arquivos.append(path)
    return entity


def lista_literal(valor):
    if valor.strip().lower() in ("", "null"):
        return []
    if not re.fullmatch(r"(?:array\s*\(.*\)|\[.*\])", valor, re.I | re.S) or "$" in valor:
        return None
    return parse_php_array_items(valor)


def registrar_indice(entity, nome, colunas, arquivo, linha):
    # O helper pode renomear um índice existente. Preserve a ordem física anterior.
    iguais = [i for i in entity.indices if colunas and set(i["colunas"]) == set(colunas)]
    if iguais:
        colunas = iguais[0]["colunas"]
    entity.indices = [i for i in entity.indices if i["nome"] != nome and i not in iguais]
    entity.indices.append({"nome": nome, "colunas": colunas})
    entity.constraints_index.append(nome)
    entity.registrar_evidencia("indice", arquivo, linha, nome)


def eh_apenas_sequence(entity: Entity) -> bool:
    """Verdadeiro quando a entidade existe apenas para guardar uma sequence sem definicao ou alteracao de tabela."""
    return bool(entity.sequencias_encontradas) and not (
        entity.tem_definicao_tabela
        or entity.tem_alteracao_tabela
        or entity.colunas
        or entity.pk_colunas
        or entity.fks
        or entity.constraints_fk
        or entity.constraints_ak
        or entity.constraint_pk
        or entity.indices
        or entity.constraints_index
        or entity.colunas_relacionadas
    )


RE_PHP_TEXTO = re.compile(
    r"""<<<['"]?([A-Za-z_]\w*)['"]?\r?\n.*?\r?\n[ \t]*\1\b|'(?:\\.|[^'\\])*'|"(?:\\.|[^"\\])*"|"""
    r"(?P<comentario>/\*.*?\*/|//[^\n]*|#(?!\[)[^\n]*)", re.S)


def mascarar_php_codigo(conteudo: str, *, preservar_literais=False) -> str:
    """Preserva posições, linhas e atributos #[...]. O DDL de release pode estar em um literal."""
    def ocultar(m):
        if preservar_literais and not m["comentario"]:
            return m[0]
        return re.sub(r"[^\n]", " ", m[0])

    return RE_PHP_TEXTO.sub(ocultar, conteudo)


def apply_php_metadata(path: str, content: str, entities: dict[str, Entity]):
    codigo = mascarar_php_codigo(content)

    def chamadas_ativas(nome):
        return ((args, pos) for args, pos in extract_php_calls(content, nome) if codigo[pos] != " ")

    for args, position in chamadas_ativas("adicionarColuna"):
        if len(args) >= 2:
            entity = get_entity(entities, php_literal(args[0]), path)
            entity.tem_alteracao_tabela = True
            tipo = php_literal(args[2]) if len(args) > 2 else ""
            coluna = php_literal(args[1])
            linha = content.count("\n", 0, position) + 1
            entity.adicionar_coluna(coluna, tipo, path, linha)
            validar_numeric(entity, coluna, tipo, path, linha)

    for args, position in chamadas_ativas("adicionarChavePrimaria"):
        if len(args) >= 3:
            entity = get_entity(entities, php_literal(args[0]), path)
            entity.tem_alteracao_tabela = True
            entity.constraint_pk = php_literal(args[1])
            entity.registrar_evidencia("constraint", path, content[:position].count("\n") + 1, entity.constraint_pk)
            columns = parse_php_array_items(args[2])
            if columns:
                entity.pk_coluna = columns[0]
                entity.pk_colunas = columns
                entity.pk_tipo = "informado"
                entity.pk_tipos = {column: entity.pk_tipo for column in columns}
                entity.ddl_pks[path] = columns
                entity.declaracoes_pk.append((entity.constraint_pk, path, content.count("\n", 0, position) + 1))
                for column in columns:
                    entity.registrar_evidencia("pk", path, content[:position].count("\n") + 1, column)

    # A ordem importa: um índice implícito pode ser removido ou recriado depois.
    nomes = ("adicionarChaveEstrangeira", "criarIndice", "excluirIndice", "renomearIndice",
             "processarIndicesChavesEstrangeiras", "excluirChaveEstrangeira")
    chamadas = [(pos, nome, args) for nome in nomes for args, pos in chamadas_ativas(nome)]
    for position, nome, args in sorted(chamadas):
        linha = content[:position].count("\n") + 1
        if nome == "processarIndicesChavesEstrangeiras":
            filtros = [lista_literal(x) for x in args]
            if None in filtros:
                continue
            tabelas, ignoradas = (filtros + [[], []])[:2]
            for tabela, entity in entities.items():
                if args[0].strip().lower() not in ("", "null") and tabela not in tabelas:
                    continue
                for fk in entity.fk_constraints:
                    if fk["nome"] and fk["nome"] not in ignoradas and fk["colunas"] != entity.pk_colunas:
                        registrar_indice(entity, fk["nome"], fk["colunas"], path, linha)
            continue
        if len(args) < 2:
            continue
        if nome == "adicionarChaveEstrangeira" and len(args) >= 5:
            constraint = php_literal(args[0])
            entity = get_entity(entities, php_literal(args[1]), path)
            entity.tem_alteracao_tabela = True
            columns = parse_php_array_items(args[2])
            ref_columns = parse_php_array_items(args[4])
            entity.constraints_fk.append(constraint)
            entity.fk_constraints.append({"nome": constraint, "colunas": columns, "tabela_ref": php_literal(args[3]),
                                          "referenciadas": ref_columns})
            entity.supplemental_constraints_fk.append(constraint)
            entity.registrar_evidencia("constraint", path, linha, constraint)
            if columns:
                entity.adicionar_fk(columns[0], php_literal(args[3]), ref_columns[0] if ref_columns else "", path, linha)
            if (len(args) == 5 or args[5].lower() == "true") and lista_literal(args[2]):
                registrar_indice(entity, constraint, columns, path, linha)
        elif nome == "criarIndice" and len(args) >= 3:
            entity = get_entity(entities, php_literal(args[0]), path)
            entity.tem_alteracao_tabela = True
            nome_indice = php_literal(args[1])
            campos = lista_literal(args[2]) or []
            registrar_indice(entity, nome_indice, campos, path, linha)
            if len(args) > 3 and args[3].lower() == "true":
                entity.constraints_ak.append(nome_indice)
                entity.aks[nome_indice] = campos
        elif nome in ("excluirIndice", "renomearIndice", "excluirChaveEstrangeira"):
            entity = entities.get(php_literal(args[0]))
            if not entity:
                continue
            entity.tem_alteracao_tabela = True
            antigo = php_literal(args[1])
            if nome == "excluirChaveEstrangeira":
                entity.fk_constraints = [f for f in entity.fk_constraints if f["nome"] != antigo]
                continue
            for indice in list(entity.indices):
                if indice["nome"] == antigo:
                    entity.indices.remove(indice)
                    if nome == "renomearIndice" and len(args) >= 3:
                        registrar_indice(entity, php_literal(args[2]), indice["colunas"], path, linha)

    for args, position in chamadas_ativas("criarSequencialNativa"):
        if args:
            raw_arg = args[0].strip()
            if not re.fullmatch(r"""['"][^'"]+['"]""", raw_arg):
                continue
            sequence = php_literal(raw_arg)
            if sequence.lower() in SEQUENCIAS_DO_CORE:
                continue
            table_name = sequence[4:] if sequence.lower().startswith("seq_") else sequence
            entity = get_entity(entities, table_name, path)
            entity.tem_sequence = True
            if sequence not in entity.sequencias_encontradas:
                entity.sequencias_encontradas.append(sequence)
            linha = content.count("\n", 0, position) + 1
            entity.registrar_evidencia("sequence", path, linha, sequence)
            grande = args[2].strip().lower() if len(args) > 2 else "false"
            entity.sequencias_helper.append((sequence, grande, path, linha))


def normalize_table_ref(tabela_ref: str) -> str:
    return tabela_ref.strip().split()[0]


def normalize_column_ref(coluna_ref: str) -> str:
    return coluna_ref.strip().split('.')[-1]


def abrevia(partes, termos):
    """Cada parte começa no início de um termo, na ordem, e suas letras seguem a ordem do texto dali em diante."""
    texto = "".join(termos)
    inicios = [sum(map(len, termos[:i])) for i in range(len(termos))]
    pos = 0
    for parte in partes:
        for inicio in inicios:
            fim = inicio
            for letra in parte:
                fim = texto.find(letra, fim) + 1
                if not fim:
                    break
            if inicio >= pos and fim and texto[inicio] == parte[0]:
                pos = fim
                break
        else:
            return False
    return True


def abreviacao_fk(partes, proprietaria, destino, coluna=None):
    """Uma abreviação possível exige prova de correspondência no contrato.

    A coluna só vem quando duas FKs da tabela têm o mesmo destino: o papel local entra no fim do nome.
    """
    for i in range(1, len(partes)):
        if not abrevia(partes[:i], proprietaria):
            continue
        if abrevia(partes[i:], destino):
            return True
        if coluna and any(abrevia(partes[i:j], destino) and abrevia(partes[j:], coluna.split("_"))
                          for j in range(i + 1, len(partes))):
            return True
    return False


def tabela_do_core(entity):
    """Um DTO do módulo pode projetar tabela do core. A prova é o DTO do core que devolve o mesmo nome, sem DDL no escopo."""
    if not all(arquivo.endswith(("DTO.php", "BD.php")) for arquivo in entity.arquivos):
        return False
    nome = "".join(termo.capitalize() for termo in entity.nome_tabela.split("_")) + "DTO.php"
    for arquivo in entity.arquivos:
        partes = Path(arquivo).resolve().parts
        dto = Path(*partes[:partes.index("modulos")]) / "dto" / nome if "modulos" in partes else None
        tabela = dto and dto.is_file() and RE_TABELA.search(dto.read_text(encoding="utf-8", errors="replace"))
        if tabela and tabela[1] == entity.nome_tabela:
            return True
    return False


def merge_entity(base: Entity, extra: Entity):
    for arquivo in extra.arquivos:
        if arquivo not in base.arquivos:
            base.arquivos.append(arquivo)

    base.sequencias_helper.extend(extra.sequencias_helper)
    base.dto_pks.update(extra.dto_pks)
    base.ddl_pks.update(extra.ddl_pks)
    base.declaracoes_pk.extend(extra.declaracoes_pk)
    base.docs_incompletos.update(extra.docs_incompletos)
    base.contratos_invalidos.extend(extra.contratos_invalidos)
    base.aks.update(extra.aks)
    if extra.pk_coluna and not base.pk_coluna:
        base.pk_coluna = extra.pk_coluna

    if extra.pk_tipo and (not base.pk_tipo or extra.dto_pks):
        base.pk_tipo = extra.pk_tipo

    for coluna in extra.pk_colunas:
        if coluna not in base.pk_colunas:
            base.pk_colunas.append(coluna)
    base.pk_tipos.update(extra.pk_tipos)
    for tipos in base.dto_pks.values():
        base.pk_tipos.update(tipos)

    if extra.constraint_pk and not base.constraint_pk:
        base.constraint_pk = extra.constraint_pk

    if extra.tem_sequence:
        base.tem_sequence = True

    for seq in extra.sequencias_encontradas:
        if seq not in base.sequencias_encontradas:
            base.sequencias_encontradas.append(seq)

    existing_columns = {(column["nome"], column.get("tipo")) for column in base.colunas}
    for column in extra.colunas:
        key = (column["nome"], column.get("tipo"))
        if key not in existing_columns:
            base.colunas.append(column)
            existing_columns.add(key)

    for related in extra.colunas_relacionadas:
        if related not in base.colunas_relacionadas:
            base.colunas_relacionadas.append(related)

    existing_fk_keys = {
        (
            fk.get("coluna_sql") or fk["coluna"],
            fk.get("tabela_ref_base") or normalize_table_ref(fk["tabela_ref"]),
            fk.get("coluna_ref_base") or normalize_column_ref(fk["coluna_ref"]),
        )
        for fk in base.fks
    }
    for fk in extra.fks:
        key = (
            fk.get("coluna_sql") or fk["coluna"],
            fk.get("tabela_ref_base") or normalize_table_ref(fk["tabela_ref"]),
            fk.get("coluna_ref_base") or normalize_column_ref(fk["coluna_ref"]),
        )
        if key not in existing_fk_keys:
            base.fks.append(fk)
            existing_fk_keys.add(key)

    for valor in extra.constraints_fk:
        if valor not in base.constraints_fk:
            base.constraints_fk.append(valor)
        if valor not in base.supplemental_constraints_fk:
            base.supplemental_constraints_fk.append(valor)

    for relation in extra.fk_constraints:
        if relation not in base.fk_constraints:
            base.fk_constraints.append(relation)

    for nome_lista in ("constraints_ak", "constraints_index"):
        base_lista = getattr(base, nome_lista)
        for valor in getattr(extra, nome_lista):
            if valor not in base_lista:
                base_lista.append(valor)

    existing_indices = {
        (indice.get("nome", ""), tuple(indice.get("colunas", [])))
        for indice in base.indices
    }
    for indice in extra.indices:
        key = (indice.get("nome", ""), tuple(indice.get("colunas", [])))
        if key not in existing_indices:
            base.indices.append(indice)
            existing_indices.add(key)

    base.tem_exclusao_logica = base.tem_exclusao_logica or extra.tem_exclusao_logica
    base.campo_exclusao_logica = base.campo_exclusao_logica or extra.campo_exclusao_logica
    base.tem_docblock = base.tem_docblock or extra.tem_docblock
    base.tem_bigint = base.tem_bigint or extra.tem_bigint
    base.tem_blob = base.tem_blob or extra.tem_blob
    base.tem_text = base.tem_text or extra.tem_text
    base.tem_geracao_automatica = base.tem_geracao_automatica or extra.tem_geracao_automatica
    base.eh_dto_sem_tabela = base.eh_dto_sem_tabela and extra.eh_dto_sem_tabela
    base.tem_definicao_tabela = base.tem_definicao_tabela or extra.tem_definicao_tabela
    base.tem_alteracao_tabela = base.tem_alteracao_tabela or extra.tem_alteracao_tabela
    for ov in extra.sequencia_nativa_overrides:
        if ov not in base.sequencia_nativa_overrides:
            base.sequencia_nativa_overrides.append(ov)
    if extra.sequencia_nativa_override and extra.sequencia_nativa_override not in base.sequencia_nativa_overrides:
        base.sequencia_nativa_overrides.append(extra.sequencia_nativa_override)
    if base.sequencia_nativa_overrides and not base.sequencia_nativa_override:
        base.sequencia_nativa_override = base.sequencia_nativa_overrides[0]
    for invalid_type in extra.tipos_invalidos:
        if invalid_type not in base.tipos_invalidos:
            base.tipos_invalidos.append(invalid_type)
    for tipo, evidencias in extra.evidencias.items():
        for evidencia in evidencias:
            base.registrar_evidencia(tipo, evidencia["arquivo"], evidencia["linha"])


# ═══════════════════════════════════════════════════════════════
# PARSERS
# ═══════════════════════════════════════════════════════════════

def classes_dto(conteudo):
    sem_comentarios = mascarar_php_codigo(conteudo)
    classes = list(re.finditer(
        r"\b(?:(abstract|final)\s+)?class\s+(\w+)(?:\s+extends\s+\\?([\w\\]+))?"
        r"(?:\s+implements\s+[\w\\,\s]+)?\s*\{", sem_comentarios, re.I))
    contratos = {"infradto": (set(), False)}
    for declaracao in classes:
        pai = (declaracao[3] or "").lower()
        if pai not in contratos and (pai or not declaracao[2].lower().endswith("dto")):
            continue
        inicio = declaracao.end()
        fim = len(conteudo)
        nivel = 1
        for chave in re.finditer(r"[{}]", sem_comentarios[inicio:]):
            nivel += 1 if chave[0] == "{" else -1
            if not nivel:
                break
        if not nivel:
            fim = inicio + chave.end()
        corpo = sem_comentarios[inicio:fim]
        herdados, trait_herdada = contratos.get(pai, (set(), False))
        presentes = herdados.copy()
        ausentes = {}
        tem_trait = trait_herdada or bool(re.search(r"\buse\s+[\w\\]", corpo, re.I))
        if not pai:
            ausentes["extends"] = ("E009", sem_comentarios.count("\n", 0, declaracao.start()) + 1)
        for metodo in ("getStrNomeTabela", "montar"):
            declaracao_metodo = re.search(
                rf"\b((?:(?:public|private|protected|static|abstract|final)\s+)*)function\s+&?\s*{metodo}\s*\(([^)]*)\)",
                corpo, re.I)
            if declaracao_metodo:
                parametros = split_php_args(declaracao_metodo[2])
                if re.search(r"\b(?:private|protected|static|abstract)\b", declaracao_metodo[1], re.I) or any(
                        p and "=" not in p and "..." not in p for p in parametros):
                    presentes.discard(metodo)
                else:
                    presentes.add(metodo)
            if pai and metodo not in presentes:
                posicao = inicio + declaracao_metodo.start() if declaracao_metodo else declaracao.start()
                linha = sem_comentarios.count("\n", 0, posicao) + 1
                ausentes[metodo] = ("W010" if tem_trait and not declaracao_metodo else "E009", linha)
        if pai:
            contratos[declaracao[2].lower()] = (presentes, tem_trait)
        if (declaracao[1] or "").lower() == "abstract":
            continue
        classe = declaracao
        if "montar" in ausentes and ausentes["montar"][0] == "E009":
            alternativa = re.compile(r"\bfunction\s+&?\s*montarDTO\s*\(", re.I).search(sem_comentarios, inicio, fim)
            if alternativa:
                ausentes["montar"] = ("E009", sem_comentarios.count("\n", 0, alternativa.start()) + 1)
        # Preserve a posição original e limite a extração à classe auditada.
        doc = re.search(r"/\*\*(?:(?!\*/).)*\*/\s*(?:#\[[^\]]+\]\s*)*$", conteudo[:declaracao.start()], re.S)
        inicio_classe = doc.start() if doc else declaracao.start()
        trecho = re.sub(r"[^\n]", " ", conteudo[:inicio_classe]) + conteudo[inicio_classe:fim]
        yield trecho, classe, ausentes
    # Fragmentos de DTO usados pelo rastreador podem trazer apenas a declaração da tabela.
    if not classes and re.search(r"\bfunction\s+getStrNomeTabela\s*\(", sem_comentarios, re.I):
        yield conteudo, None, {}


def parse_php_dtos(caminho: str, conteudo: str) -> list[Entity]:
    entidades = []
    for trecho, classe, ausentes in classes_dto(conteudo):
        entidade = parse_classe_dto(caminho, trecho, classe, ausentes)
        if entidade:
            entidades.append(entidade)
    return entidades


def parse_php_dto(caminho: str, conteudo: str) -> Optional[Entity]:
    """Compatibilidade com consumidores que leem um DTO por arquivo."""
    return next(iter(parse_php_dtos(caminho, conteudo)), None)


def parse_classe_dto(caminho, conteudo, classe, ausentes):
    sem_comentarios = mascarar_php_codigo(conteudo)
    nome_tabela = None
    colunas = []
    pk_coluna = None
    pk_coluna_sql = None
    pk_tipo = None
    pk_colunas = []
    pk_tipos = {}
    fks = []
    tem_exclusao_logica = False
    campo_exclusao_logica = None
    tem_docblock = False

    match = RE_TABELA.search(conteudo)
    if match and re.search(r"getStrNomeTabela\s*\(", sem_comentarios[match.start():match.end()], re.I):
        nome_tabela = match.group(1).strip()

    if not nome_tabela and not ausentes:
        return None
    entity = Entity(nome_tabela or classe[2], [caminho])
    for metodo, (codigo, linha) in ausentes.items():
        if metodo == "extends":
            mensagem = f"{classe[2]} sem extends: o DTO deve herdar de InfraDTO"
        elif codigo == "W010":
            mensagem = f"Verificar {metodo}() público e invocável sem argumentos na trait de {classe[2]}"
        else:
            mensagem = f"{classe[2]} exige o método público de instância {metodo}() invocável sem argumentos"
        entity.contratos_invalidos.append((codigo, "DB16", mensagem, caminho, linha))
    if not nome_tabela:
        entity.eh_dto_sem_tabela = True
        return entity

    # Preserve literais dos argumentos, mas descarte chamadas em comentários e strings.
    chamadas = re.compile(r"\b(?:getStrNomeTabela|adicionarAtributo\w*|configurar\w+)\s*\(")
    for chamada in chamadas.finditer(conteudo):
        if not sem_comentarios[chamada.start():chamada.end()].strip():
            conteudo = conteudo[:chamada.start()] + " " * len(chamada[0]) + conteudo[chamada.end():]

    posicao_sin_ativo = None
    for match_col in RE_COLUNA_DTO.finditer(conteudo):
        pref = match_col.group(1).strip()
        nome_attr = match_col.group(2).strip().strip("'\"").rstrip("'\"")
        campo_sql = match_col.group(3).strip().strip("'\"").rstrip("'\"")
        colunas.append({"nome": campo_sql, "tipo": pref, "nome_attr": nome_attr})
        if nome_attr == "SinAtivo" and campo_sql == "sin_ativo" and posicao_sin_ativo is None:
            posicao_sin_ativo = match_col.start()

    atributos_locais = {c["nome_attr"]: c["nome"] for c in colunas}
    relacionados = list(RE_COLUNA_RELACIONADA.finditer(conteudo))
    origens = {php_literal(rel[2]): php_literal(rel[4]).strip() for rel in relacionados}
    pks_ausentes = []
    for match_pk in RE_PK.finditer(conteudo):
        pk_coluna_dto = match_pk.group(1).strip()
        pk_tipo_raw = match_pk.group(2).strip()
        pk_tipo = "nativa" if "TIPO_PK_NATIVA" in pk_tipo_raw else "sequencial" if "TIPO_PK_SEQUENCIAL" in pk_tipo_raw else "informado"
        pk_coluna_sql = atributos_locais.get(pk_coluna_dto)
        if pk_coluna_sql is None:
            pks_ausentes.append((pk_coluna_dto, conteudo.count("\n", 0, match_pk.start()) + 1))
            continue
        pk_colunas.append(pk_coluna_sql)
        pk_tipos[pk_coluna_sql] = pk_tipo

    for match_fk in RE_FK.finditer(conteudo):
        attr = match_fk.group(1).strip()
        tabela_ref = match_fk.group(2).strip()
        campo_ref = match_fk.group(3).strip()
        coluna_sql = atributos_locais.get(attr)
        # A FK de uma segunda junção pode partir de um atributo da primeira.
        fks.append({
            "coluna": attr, "dto": True, "arquivo": caminho,
            "coluna_sql": coluna_sql,
            "origem_relacionada": origens.get(attr),
            "tabela_ref": tabela_ref,
            "tabela_ref_base": normalize_table_ref(tabela_ref),
            "coluna_ref": campo_ref,
            "coluna_ref_base": normalize_column_ref(campo_ref),
            "linha": conteudo[:match_fk.start()].count("\n") + 1,
        })

    match_exc = RE_EXC_LOGICA.search(conteudo)
    if match_exc:
        tem_exclusao_logica = True
        campo_exclusao_logica = (match_exc.group(1) or "SinAtivo").strip()
        if campo_exclusao_logica != "SinAtivo" or posicao_sin_ativo is None or posicao_sin_ativo > match_exc.start():
            entity.contratos_invalidos.append(("E006", "DB06", "Declare SinAtivo em sin_ativo antes de configurarExclusaoLogica()",
                                              caminho, conteudo.count("\n", 0, match_exc.start()) + 1))

    if RE_DOCBLOCK_TABLE.search(conteudo):
        tem_docblock = True

    entity.colunas = colunas
    entity.pk_coluna = pk_colunas[0] if pk_colunas else None
    entity.pk_tipo = pk_tipo if pk_colunas else None
    entity.pk_colunas = pk_colunas
    entity.pk_tipos = pk_tipos
    entity.dto_pks[caminho] = pk_tipos.copy()
    doc = re.search(r"/\*\*(?:(?!\*/).)*\*/\s*(?:#\[[^\]]+\]\s*)*(?:final\s+)?class\s+", conteudo, re.S)
    texto = doc[0] if doc else ""
    descricoes = dict(RE_DOCBLOCK_COLUMN.findall(texto))
    faltantes = [c["nome"] for c in colunas if not descricoes.get(c["nome"], "").strip()]
    if not RE_DOCBLOCK_TABLE.search(texto):
        faltantes.insert(0, "@table")
    for coluna in colunas:
        nome = coluna["nome"]
        if nome.startswith("sta_") and nome in descricoes and len(re.findall(r"\w+\s*=\s*\w+", descricoes[nome])) < 2:
            faltantes.append(nome + " (opções e finalidades)")
    if faltantes:
        entity.docs_incompletos[caminho] = (conteudo[:match.start()].count("\n") + 1, faltantes)
    for atributo, linha in pks_ausentes:
        entity.contratos_invalidos.append(("E004", "DB04", "Atributo de PK não declarado: " + atributo, caminho, linha))
    entity.fks = fks
    entity.tem_exclusao_logica = tem_exclusao_logica
    entity.campo_exclusao_logica = campo_exclusao_logica
    entity.tem_docblock = tem_docblock
    entity.tem_definicao_tabela = True
    entity.registrar_evidencia("tabela", caminho, conteudo[:match.start()].count("\n") + 1, nome_tabela)
    for match_col in RE_COLUNA_DTO.finditer(conteudo):
        if match_col[1].strip().startswith(("'", '"')):
            entity.contratos_invalidos.append(("E008", "DB08", "Usar constante InfraDTO::$PREFIXO_* no atributo", caminho, conteudo.count("\n", 0, match_col.start()) + 1))
        column = match_col.group(3).strip().strip("'\"").rstrip("'\"")
        entity.registrar_evidencia("coluna", caminho, conteudo[:match_col.start()].count("\n") + 1, column)
    for match_pk in RE_PK.finditer(conteudo):
        attribute = match_pk.group(1).strip()
        column = next((item["nome"] for item in colunas if item.get("nome_attr") == attribute), attribute)
        entity.registrar_evidencia("pk", caminho, conteudo[:match_pk.start()].count("\n") + 1, column)
    for fk in fks:
        entity.registrar_evidencia("fk", caminho, fk["linha"], fk.get("coluna_sql") or fk["coluna"])
    for match_col_rel in relacionados:
        column = php_literal(match_col_rel.group(3))
        destino = php_literal(match_col_rel[4]).strip()
        if "." in column and (not destino or column.split(".")[0] != destino.split()[-1]):
            entity.contratos_invalidos.append(("E008", "DB08", "Alias da coluna diverge da tabela relacionada: " + column,
                                              caminho, conteudo.count("\n", 0, match_col_rel.start())))
        entity.colunas_relacionadas.append(column)
        entity.registrar_evidencia("related", caminho, conteudo[:match_col_rel.start()].count("\n") + 1, column)

    # Resolva o caminho a partir da tabela principal. Um ciclo isolado não comprova a junção.
    alcancaveis = set()
    for _ in fks:
        anteriores = len(alcancaveis)
        for fk in fks:
            if fk["coluna_sql"] or fk["origem_relacionada"] in alcancaveis:
                alcancaveis.add(fk["tabela_ref"])
        if len(alcancaveis) == anteriores:
            break
    pendentes = set()
    for rel in relacionados:
        destino = php_literal(rel[4]).strip()
        if destino not in alcancaveis and destino not in pendentes:
            pendentes.add(destino)
            entity.contratos_invalidos.append(("W001", "DB09", "B5: conferir configurarFK para " + destino, caminho, conteudo.count("\n", 0, rel.start()) + 1))
    match_seq_override = re.search(
        r"\bfunction\s+getStrNomeSequenciaNativa\s*\([^)]*\)\s*(?::\s*\??\w+\s*)?\{[^}]*\breturn(?=\s|\()([^;]+);",
        sem_comentarios,
        re.IGNORECASE | re.DOTALL,
    )
    if match_seq_override:
        raw_ret = conteudo[match_seq_override.start(1):match_seq_override.end(1)]
        raw_ret = re.sub(
            r"""('(?:\\.|[^'\\])*'|"(?:\\.|[^"\\])*")|/\*.*?\*/|//[^\n]*|#[^\n]*""",
            lambda m: m.group(1) or "",
            raw_ret,
            flags=re.S,
        ).strip()
        while raw_ret.startswith("(") and raw_ret.endswith(")"):
            raw_ret = raw_ret[1:-1].strip()
        m_lit = re.match(r"""^['"]([^'"]+)['"]$""", raw_ret)
        if m_lit:
            ov = m_lit.group(1).strip()
            entity.sequencia_nativa_override = ov
            if ov not in entity.sequencia_nativa_overrides:
                entity.sequencia_nativa_overrides.append(ov)

    if match_seq_override and not entity.sequencia_nativa_overrides:
        entity.contratos_invalidos.append(("W002", "DB10", "Nome dinâmico da sequência, conferir retorno efetivo", caminho, conteudo.count("\n", 0, match_seq_override.start()) + 1))
    if "nativa" in pk_tipos.values() and not match_seq_override:
        entity.sequencia_nativa_overrides.append("seq_" + nome_tabela)
    return entity


def parse_php_bd(caminho: str, conteudo: str, entities: dict):
    conteudo = mascarar_php_codigo(conteudo, preservar_literais=True)
    class_match = re.search(r"class\s+(\w+)BD\s+extends\s+InfraBD", conteudo)
    dto = class_match.group(1) + "DTO.php" if class_match else None
    inferred_table = next((t for t, e in entities.items()
                           if any(Path(f).name == dto for f in e.arquivos)), None)
    if inferred_table and caminho not in entities[inferred_table].arquivos:
        entities[inferred_table].arquivos.append(caminho)

    apply_php_metadata(caminho, conteudo, entities)
    patterns = {
        "fk": re.compile(r"\bfk\d*_md_[a-z0-9_]+", re.IGNORECASE),
        "pk": re.compile(r"\bpk\d*_md_[a-z0-9_]+", re.IGNORECASE),
        "ak": re.compile(r"\bak\d*_md_[a-z0-9_]+", re.IGNORECASE),
        "index": re.compile(r"\bi\d+_[a-z0-9_]+", re.IGNORECASE),
    }
    for table_name, entity in entities.items():
        for kind, pattern in patterns.items():
            for match in pattern.finditer(conteudo):
                name = match.group(0)
                owners = [candidate for candidate in entities if candidate in name.lower()]
                owner = max(owners, key=len) if owners else None
                if (owner or inferred_table) != table_name:
                    continue
                if kind == "fk" and name not in entity.constraints_fk:
                    entity.constraints_fk.append(name)
                    entity.registrar_evidencia("constraint", caminho, conteudo[:match.start()].count("\n") + 1, name)
                elif kind == "pk" and not entity.constraint_pk:
                    entity.constraint_pk = name
                    entity.registrar_evidencia("constraint", caminho, conteudo[:match.start()].count("\n") + 1, name)
                elif kind == "ak" and name not in entity.constraints_ak:
                    entity.constraints_ak.append(name)
                    entity.registrar_evidencia("constraint", caminho, conteudo[:match.start()].count("\n") + 1, name)
                elif kind == "index" and name not in entity.constraints_index:
                    entity.constraints_index.append(name)
                    entity.registrar_evidencia("indice", caminho, conteudo[:match.start()].count("\n") + 1, name)


def parse_php_release_script(caminho: str, conteudo: str) -> list[Entity]:
    conteudo = mascarar_php_codigo(conteudo, preservar_literais=True)
    entities_by_name = {entity.nome_tabela: entity for entity in parse_ddl(caminho, conteudo)}
    apply_php_metadata(caminho, conteudo, entities_by_name)
    return list(entities_by_name.values())


def mascarar_sql(texto):
    def ocultar(m):
        if re.fullmatch(r'"[\w$#]+"', m[0]) or re.fullmatch(COMMENT_VAZIO, m[0]):
            return m[0]
        espacos = re.sub(r"[^\n]", " ", m[0])
        if m[0][0] not in "'\"" or m[0][1:-1].strip() == ".":
            return espacos
        # Entre literais PHP, preserve o tipo conhecido e marque os demais como dinâmicos.
        if re.fullmatch(r"\s*\.\s*\$\w+(?:\s*->\s*\w+)*\s*->\s*tipoNumeroGrande\s*\(\s*\)\s*\.\s*",
                        m[0][1:-1], re.I):
            return m[0]
        return "?" + espacos[1:]

    return re.sub(r"""'(?:\\.|''|[^'\\])*'|"(?:\\.|""|[^"\\])*"|/\*.*?\*/|--[^\n]*""",
                  ocultar, texto, flags=re.S)


def referencia_coluna(definicao):
    """Uma referência sem alvo explícito não demonstra a coluna referenciada."""
    texto = re.sub(r'["`\[]([\w$#]+)["`\]]', r"\1", mascarar_sql(definicao))
    ref = re.search(r"\b(?:constraint\s+([\w$#]+)\s+)?references\b", texto, re.I)
    if not ref:
        return None
    alvo = re.match(r"\s+([\w$#]+)\s*\(\s*([\w$#]+)\s*\)", texto[ref.end():])
    return dict(nome=ref[1] or "", referencia=alvo[1] if alvo else "",
                destino=[alvo[2]] if alvo else [], deslocamento=texto.count("\n", 0, ref.start()))


def registrar_fk_sql(entity, arquivo, linha, nome, colunas, tabela, destino):
    if tabela:
        entity.adicionar_fk(",".join(colunas), tabela, ",".join(destino), arquivo, linha)
    if nome:
        entity.constraints_fk.append(nome)
    else:
        entity.contratos_invalidos.append(("E005", "DB05", "FK sem nome explícito", arquivo, linha))
    entity.fk_constraints.append(dict(nome=nome, colunas=colunas, tabela_ref=tabela,
                                      referenciadas=destino, arquivo=arquivo, linha=linha))
    entity.registrar_evidencia("constraint", arquivo, linha, nome)


def validar_numeric(entity, coluna, tipo, arquivo, linha):
    declaracao = re.match(r"numeric\b(?:\s*\([^)]*\))?", tipo, re.I)
    if declaracao and not RE_NUMERIC_COL.match(tipo) and not re.search(r"[$?]", declaracao[0]):
        entity.contratos_invalidos.append(("E008", "DB08", f"Coluna '{coluna}': numeric exige precisão e escala explícitas, inclusive zero",
                                          arquivo, linha))


def registrar_comment_vazio(entity, coluna, arquivo, linha):
    alvo = f"da coluna {coluna}" if coluna else f"da tabela {entity.nome_tabela}"
    entity.contratos_invalidos.append(("W004", "DB12", f"Metadado físico comment {alvo} vazio ou removido", arquivo, linha))


def registrar_definicao_sql(entity, definicao, arquivo, linha):
    """CREATE e ALTER ADD compartilham as mesmas restrições de coluna e de tabela."""
    definicao = re.sub(r'["`\[]([\w$#]+)["`\]]', r"\1", definicao)
    campo = re.match(r"([A-Za-z_][\w$#]*)\s+(.+)", definicao, re.S)
    coluna = None
    if campo and campo[1].upper() not in {"PRIMARY", "FOREIGN", "UNIQUE", "CONSTRAINT", "CHECK"}:
        coluna, tipo = campo.groups()
        entity.adicionar_coluna(coluna, tipo, arquivo, linha)
        validar_numeric(entity, coluna, tipo, arquivo, linha)
        comentario = RE_COMMENT_VAZIO.search(definicao)
        if comentario:
            registrar_comment_vazio(entity, coluna, arquivo, linha + definicao.count("\n", 0, comentario.start()))
        ref = referencia_coluna(definicao)
        if ref:
            registrar_fk_sql(entity, arquivo, linha + ref["deslocamento"], ref["nome"],
                             [coluna], ref["referencia"], ref["destino"])
        if RE_TEXT_TYPE.match(tipo):
            entity.tem_text = True
            entity.registrar_evidencia("type", arquivo, linha, "text")
        if re.search(r"\bidentity\s*\(", tipo, re.I) or RE_GENERATED_IDENTITY.search(tipo):
            entity.tem_geracao_automatica = True
            if "identity" not in entity.tipos_invalidos:
                entity.tipos_invalidos.append("identity")
            entity.registrar_evidencia("type", arquivo, linha, "identity")
        elif re.search(r"\bAUTO_INCREMENT\b", tipo, re.I):
            entity.tem_geracao_automatica = True
    else:
        fk = RE_FOREIGN_KEY_SQL.match(definicao)
        if fk:
            registrar_fk_sql(entity, arquivo, linha, fk[1] or "", [c.strip() for c in fk[2].split(",")],
                             fk[3], [c.strip() for c in fk[4].split(",")])
            return

    for chave in RE_CHAVE_SQL.finditer(definicao):
        nome = chave[1] or chave[3]
        colunas = [coluna] if coluna else [c.strip() for c in (chave[4] or "").split(",") if c.strip()]
        if not colunas:
            continue
        origem = linha + definicao.count("\n", 0, chave.start())
        if nome:
            entity.registrar_evidencia("constraint", arquivo, origem, nome)
        if chave[2].upper() == "UNIQUE":
            if nome:
                entity.constraints_ak.append(nome)
                entity.aks[nome] = colunas
            else:
                entity.contratos_invalidos.append(("W003", "DB11", "Chave alternativa UNIQUE sem nome explícito", arquivo, origem))
            continue
        entity.pk_coluna = colunas[0]
        entity.pk_colunas = colunas
        entity.pk_tipo = "informado"
        entity.pk_tipos = {c: entity.pk_tipo for c in colunas}
        entity.ddl_pks[arquivo] = colunas
        entity.declaracoes_pk.append((nome, arquivo, origem))
        entity.constraint_pk = nome
        for c in colunas:
            entity.registrar_evidencia("pk", arquivo, origem, c)


def adicoes_sql(conteudo):
    padrao = re.compile(r"ALTER\s+TABLE\s+([A-Za-z_][\w$#]*)\s+(ADD\s+.+?)(?=;|['\"]\s*\)|$)", re.I | re.S)
    for m in padrao.finditer(conteudo):
        corpo = mascarar_sql(m[2])
        pos = 0
        for parte in split_php_args(corpo):
            pos = corpo.index(parte, pos)
            add = re.match(r"ADD\s+(?:COLUMN\s+)?(.+)", parte, re.I | re.S)
            if add:
                yield m[1], add[1], conteudo.count("\n", 0, m.start(2) + pos + add.start(1)) + 1
            pos += len(parte)


def parse_ddl(caminho: str, conteudo: str) -> list[Entity]:
    if not caminho.lower().endswith(".php") and "<?" not in conteudo:
        conteudo = mascarar_sql(conteudo)
    entities_by_name = {}
    temporary_tables = set()
    create_pattern = re.compile(
        r"CREATE\s+((?:GLOBAL\s+)?TEMPORARY\s+|TEMP\s+)?TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?([A-Za-z_][\w$#]*)\s*\(",
        re.IGNORECASE,
    )
    for match_tbl in create_pattern.finditer(conteudo):
        nome_tabela = match_tbl.group(2).strip()
        if match_tbl.group(1) or nome_tabela.lower() in {"sei_teste", "sip_teste"}:
            temporary_tables.add(nome_tabela)
            continue
        opening = conteudo.find("(", match_tbl.start(), match_tbl.end())
        depth = 0
        quote = None
        closing = None
        for index in range(opening, len(conteudo)):
            char = conteudo[index]
            if quote:
                if char == quote and conteudo[index - 1] != "\\":
                    quote = None
            elif char in "'\"":
                quote = char
            elif char == "(":
                depth += 1
            elif char == ")":
                depth -= 1
                if depth == 0:
                    closing = index
                    break
        if closing is None:
            continue

        corpo = mascarar_sql(conteudo[opening + 1:closing])
        partes = split_php_args(corpo)
        if (nome_tabela.lower().startswith("seq_") and len(partes) == 2
                and re.match(r"id\s+(?:bigint|int|integer)\s+", partes[0], re.I)
                and (re.search(r"\bAUTO_INCREMENT\b", partes[0], re.I) or RE_SEQ_SQLSERVER.search(partes[0]))
                and re.fullmatch(r"\s*campo\s+char\s*\(\s*1\s*\)\s*(?:null)?\s*", partes[1], re.I)):
            if nome_tabela.lower() in SEQUENCIAS_DO_CORE:
                continue
            alvo_seq = nome_tabela[4:]
            seq_entity = get_entity(entities_by_name, alvo_seq, caminho)
            seq_entity.tem_sequence = True
            if nome_tabela not in seq_entity.sequencias_encontradas:
                seq_entity.sequencias_encontradas.append(nome_tabela)
            seq_entity.registrar_evidencia("sequence", caminho, conteudo[:match_tbl.start()].count("\n") + 1, nome_tabela)
            continue
        entity = get_entity(entities_by_name, nome_tabela, caminho)
        if nome_tabela.lower().startswith("seq_"):
            entity.contratos_invalidos.append(("W002", "DB10", "Confirmar finalidade de tabela seq_ sem formato de emulação comprovado", caminho, conteudo.count("\n", 0, match_tbl.start()) + 1))
        entity.tem_definicao_tabela = True
        entity.registrar_evidencia("tabela", caminho, conteudo[:match_tbl.start()].count("\n") + 1, nome_tabela)
        pos = 0
        for definition in partes:
            definition = definition.strip()
            pos = corpo.index(definition, pos)
            definition_line = conteudo.count("\n", 0, opening) + corpo.count("\n", 0, pos) + 1
            pos += len(definition)
            registrar_definicao_sql(entity, definition, caminho, definition_line)

        comentario = re.match(r"\s*(COMMENT\s*=?\s*" + COMMENT_VAZIO + ")", conteudo[closing + 1:], re.I)
        if comentario:
            registrar_comment_vazio(entity, None, caminho, conteudo.count("\n", 0, closing + 1 + comentario.start(1)) + 1)
        if RE_BIGINT.search(corpo):
            entity.tem_bigint = True
        if RE_BLOB2.search(corpo):
            entity.tem_blob = True
        if RE_SERIAL2.search(corpo):
            entity.tipos_invalidos.append("serial")
            entity.registrar_evidencia("type", caminho, conteudo[:opening].count("\n") + corpo[:RE_SERIAL2.search(corpo).start()].count("\n") + 1, "serial")
        if RE_MONEY2.search(corpo):
            entity.tipos_invalidos.append("money")
            entity.registrar_evidencia("type", caminho, conteudo[:opening].count("\n") + corpo[:RE_MONEY2.search(corpo).start()].count("\n") + 1, "money")

    for table_name, definition, line in adicoes_sql(conteudo):
        if table_name in temporary_tables:
            continue
        entity = get_entity(entities_by_name, table_name, caminho)
        entity.tem_alteracao_tabela = True
        entity.registrar_evidencia("tabela", caminho, line, table_name)
        registrar_definicao_sql(entity, definition, caminho, line)

    for comentario in re.finditer(
            r"\bCOMMENT\s+ON\s+(?:TABLE\s+(\w+)|COLUMN\s+(\w+)\.(\w+))\s+IS\s+|"
            r"\bALTER\s+TABLE\s+(\w+)\s+COMMENT\b\s*=?\s*", conteudo, re.I):
        tabela = comentario[1] or comentario[2] or comentario[4]
        if tabela in temporary_tables:
            continue
        entity = get_entity(entities_by_name, tabela, caminho)
        entity.tem_alteracao_tabela = True
        linha = conteudo.count("\n", 0, comentario.start()) + 1
        entity.registrar_evidencia("tabela", caminho, linha, tabela)
        if re.match(COMMENT_VAZIO, conteudo[comentario.end():], re.I):
            registrar_comment_vazio(entity, comentario[3], caminho, linha)

    renomear = re.compile(
        r"\b(?:ALTER\s+TABLE\s+(\w+)\s+RENAME(?:\s+(COLUMN|INDEX|CONSTRAINT)\s+(\w+))?|RENAME\s+TABLE\s+(\w+))\s+TO\s+(\w+)",
        re.IGNORECASE)
    for m in renomear.finditer(conteudo):
        linha = conteudo.count("\n", 0, m.start()) + 1
        novo = m[5]
        tipo = (m[2] or "table").lower()
        if tipo == "table":
            entity = get_entity(entities_by_name, novo, caminho)
            entity.tem_alteracao_tabela = True
            entity.registrar_evidencia("tabela", caminho, linha, novo)
        elif tipo == "column":
            entity = get_entity(entities_by_name, m[1], caminho)
            entity.tem_alteracao_tabela = True
            entity.adicionar_coluna(novo, "", caminho, linha)
        elif tipo == "constraint":
            entity = get_entity(entities_by_name, m[1], caminho)
            entity.tem_alteracao_tabela = True
            entity.registrar_evidencia("constraint", caminho, linha, novo)
            if entity.constraint_pk == m[3]:
                entity.constraint_pk = novo
                entity.declaracoes_pk.append((novo, caminho, linha))
            elif m[3] in entity.constraints_fk:
                entity.constraints_fk.append(novo)
            else:
                entity.constraints_ak.append(novo)

    remover = re.compile(r"\b(?:DROP\s+INDEX\s+(?:IF\s+EXISTS\s+)?(\w+)(?:\s+ON\s+(\w+))?|"
                         r"ALTER\s+TABLE\s+(\w+)\s+(DROP|RENAME)\s+INDEX\s+(\w+)(?:\s+TO\s+(\w+))?)", re.I)
    eventos = [*RE_CREATE_INDEX_SQL.finditer(conteudo), *remover.finditer(conteudo)]
    for idx_match in sorted(eventos, key=lambda m: m.start()):
        if idx_match.re is remover:
            nome, tab = idx_match[1] or idx_match[5], idx_match[2] or idx_match[3]
            for entity in entities_by_name.values():
                if tab and tab != entity.nome_tabela:
                    continue
                for indice in list(entity.indices):
                    if indice["nome"] == nome:
                        entity.indices.remove(indice)
                        if idx_match[6]:
                            registrar_indice(entity, idx_match[6], indice["colunas"], caminho,
                                             conteudo[:idx_match.start()].count("\n") + 1)
            continue
        idx_nome = idx_match.group(1) or ""
        table_name = idx_match.group(2).strip()
        if table_name in temporary_tables:
            continue
        entity = get_entity(entities_by_name, table_name, caminho)
        entity.tem_alteracao_tabela = True
        columns = [column.strip().strip('"').strip("'") for column in idx_match.group(3).split(',')]
        if idx_nome:
            entity.constraints_index.append(idx_nome)
        entity.indices.append({"nome": idx_nome, "colunas": columns})
        if re.match(r"CREATE\s+UNIQUE", idx_match[0], re.I):
            entity.constraints_ak.append(idx_nome)
            entity.aks[idx_nome] = columns
        entity.registrar_evidencia("indice", caminho, conteudo[:idx_match.start()].count("\n") + 1, idx_nome)

    for match in re.finditer(r"CREATE\s+SEQUENCE\s+([A-Za-z_][\w$#]*)", conteudo, re.IGNORECASE):
        sequence = match.group(1)
        if sequence.lower() in SEQUENCIAS_DO_CORE:
            continue
        table_name = sequence[4:] if sequence.lower().startswith("seq_") else sequence
        entity = get_entity(entities_by_name, table_name, caminho)
        entity.tem_sequence = True
        if sequence not in entity.sequencias_encontradas:
            entity.sequencias_encontradas.append(sequence)
        entity.registrar_evidencia("sequence", caminho, conteudo[:match.start()].count("\n") + 1, sequence)

    return list(entities_by_name.values())


def scripts_modulo(pasta):
    raiz = Path(__file__).resolve().parents[3]
    mapa = raiz / ".agents/references/mapa-modulos-scripts.md"
    caminho = Path(pasta).resolve()
    if caminho.name in ("dto", "bd"):
        caminho = caminho.parent
    if not mapa.is_file():
        return {}
    php = raiz / "fontes/sei/src/main/php"
    for linha in mapa.read_text(encoding="utf8").splitlines():
        campos = re.findall(r"`([^`]+)`", linha)
        if len(campos) < 3 or not linha.startswith("|"):
            continue
        if any(caminho == php / lado / "web/modulos" / campos[0] for lado in ("sei", "sip")):
            return {lado: php / lado / "scripts" / arquivo for lado, arquivo in zip(("sei", "sip"), campos[1:3])
                    if arquivo.endswith(".php") and Path(arquivo).name == arquivo}
    return {}


def classificar_relacao(objetos, tabela, coluna, destino, campo):
    exigidos = {("tabela", tabela, tabela), ("tabela", destino, destino),
                ("coluna", tabela, coluna), ("coluna", destino, campo)}
    if exigidos.difference((o["tipo"], o["tabela"], o["nome"]) for o in objetos):
        return None
    inversa = False
    for fk in objetos:
        if fk["tipo"] != "fk":
            continue
        if fk["tabela"] == tabela and coluna in fk["colunas"] and fk["referencia"] == destino:
            return None
        if fk.get("referencia") != tabela or coluna not in fk.get("destino", []):
            continue
        if fk["tabela"] != destino:
            continue
        if len(fk["destino"]) != len(fk["colunas"]) or fk["colunas"][fk["destino"].index(coluna)] != campo:
            return None
        if not any(i["tabela"] == destino and i["tipo"] in ("pk", "indice")
                   and i["colunas"][:len(fk["colunas"])] == fk["colunas"] for i in objetos):
            return None
        inversa = True
    return "inversa" if inversa else "logica_no_ddl"


def enrich_entities_with_release_scripts(entities, pasta):
    # O módulo e o release são auditados separadamente. Só cruzar vínculos da mesma base.
    lado = "sip" if "/sip/web/modulos/" in Path(pasta).resolve().as_posix() else "sei"
    script = scripts_modulo(pasta).get(lado)
    if script and script.is_file():
        from rastrear import ler, reconstruir, roteiro
        trilha = reconstruir(roteiro(ler(script)))
        lacunas = [x for x in trilha["lacunas"] if x["motivo"] != "Operação sem criação anterior"]
        for extra in audit_file(str(script)):
            entity = entities.get(extra.nome_tabela)
            if entity:
                entity.fk_constraints.extend(extra.fk_constraints)
                entity.indices.extend(extra.indices)
                for rel in entity.fks:
                    if not rel.get("dto") or not rel.get("coluna_sql"):
                        continue
                    destino = rel["tabela_ref_base"]
                    pares = {(entity.nome_tabela, rel["coluna_sql"]), (destino, rel["coluna_ref_base"])}
                    if any(not x.get("tabela") or (x["tabela"], x.get("nome")) in pares or
                           ("alternativas" not in x and x["tabela"] in (entity.nome_tabela, destino)) for x in lacunas):
                        rel["motivo"] = "extracao incompleta no roteiro"
                    elif re.fullmatch(r"(?:\w+\.)?\w+", rel["coluna_ref"]):
                        rel["relacao"] = classificar_relacao(
                            trilha["vigente"], entity.nome_tabela, rel["coluna_sql"],
                            destino, rel["coluna_ref_base"])
                for fk in extra.fk_constraints:
                    nome = fk["nome"]
                    ev = extra.obter_evidencia("constraint", nome)
                    entity.registrar_evidencia("constraint", ev["arquivo"], ev["linha"], nome)


# ═══════════════════════════════════════════════════════════════
# VALIDATORS: aplicam as 16 regras
# ═══════════════════════════════════════════════════════════════

def classificar_db02(entity, escopo=None, provas=None):
    """Decide pelo vínculo físico ou pelo contrato confirmado pelo agente."""
    tabela = entity.nome_tabela
    pk = set(entity.pk_colunas)
    vinculos = {tuple(sorted(f["colunas"])): f["tabela_ref"] for f in entity.fk_constraints}
    # Na ausência de DDL, aliases da mesma coluna do DTO contam uma vez.
    if not vinculos:
        for fk in entity.fks:
            coluna = fk.get("coluna_sql")
            if coluna:
                vinculos[(normalize_column_ref(coluna),)] = fk["tabela_ref_base"]

    def resultado(classe, motivo):
        return dict(classe=classe, motivo=motivo, arquivos=entity.arquivos)

    prova = {}
    if escopo and len(escopo) == 3 and all(escopo):
        prova = (provas or {}).get((*escopo, tabela), {})
    if not isinstance(prova, dict) or prova.get("divergencia"):
        return resultado("pendente", "Conferir a fonte da prova e resolver divergências")
    declarado = prova.get("papeis", {})
    if not isinstance(declarado, dict):
        return resultado("pendente", "Identificar as colunas locais e seus destinos")
    grupos = [cols for cols in vinculos if set(cols) <= pk]
    if len(pk) < 2 and not declarado:
        return resultado("fora", "Sem relação N:N declarada ou chave composta")
    if declarado and len(pk) < 2:
        grupos = [cols for cols in vinculos if set(cols) <= set(declarado)]
    if len(grupos) == 1 and set(grupos[0]) == pk and not declarado:
        return resultado("fora", "Uma única FK composta")
    if not grupos and not declarado and not vinculos:
        return resultado("fora", "Sem vínculos identificados")
    if len(grupos) != 2 or set(grupos[0]) & set(grupos[1]):
        return resultado("pendente", "Confirmar os dois papéis independentes do vínculo")
    papeis = {col: vinculos[cols] for cols in grupos for col in cols}
    if (len(pk) >= 2 and set(papeis) != pk) or (declarado and declarado != papeis):
        return resultado("pendente", "Conferir a chave e os papéis com a fonte")
    nome = re.sub(r"^md_[a-z]+_", "", tabela)
    a, b = [re.sub(r"^md_[a-z]+_", "", vinculos[cols]) for cols in grupos]
    if nome in (f"rel_{a}_{b}", f"rel_{b}_{a}"):
        return resultado("tradicional", "Segmento rel seguido das duas entidades")

    def texto(campo):
        valor = prova.get(campo)
        return valor.strip() if isinstance(valor, str) else ""

    if declarado and texto("fonte"):
        if texto("nome") == nome and texto("correspondencia"):
            partes = prova.get("componentes")
            if (isinstance(partes, list) and len(partes) == 2 and all(partes)
                    and nome == f"rel_{partes[0]}_{partes[1]}"):
                return resultado("tradicional", f"{prova['correspondencia']} ({prova['fonte']})")
            if texto("termo") and texto("efeito") and not prova.get("simples"):
                return resultado("conceitual", " | ".join(texto(k) for k in
                                 ("termo", "efeito", "correspondencia", "fonte")))
        if texto("simples") and not texto("termo") and not texto("efeito"):
            return resultado("desvio", f"Associação simples fora do padrão rel_{a}_{b}. "
                             f"{prova['simples']} ({prova['fonte']})")
    faltam = [k for k in ("termo", "efeito", "correspondencia", "fonte") if not texto(k)]
    if texto("nome") != nome:
        faltam.append("nome físico")
    if not declarado:
        faltam.append("papéis documentados")
    return resultado("pendente", "Confirmar " + (", ".join(faltam) or "coerência das fontes"))


def db02_contrato(contrato, escopo, provas):
    """Adapta o contrato CRUD sem materializar DDL ou importar o gerador."""
    entidade = Entity(contrato["entidade"]["tabela"], ["contrato CRUD"])
    entidade.pk_colunas = [c["nome"] for c in contrato["colunas"] if c.get("chavePrimaria")]
    entidade.fk_constraints = [dict(colunas=[r["coluna"]], tabela_ref=r["tabelaReferencia"])
                               for r in contrato.get("relacionamentos", [])]
    return classificar_db02(entidade, escopo, provas)


def validar_entity(entity: Entity, db02=None, has_functional_tables: bool = False, papeis=None) -> tuple[list, list]:
    erros = []
    avisos = []

    bases = {r["id"]: r["base"] for r in REGRAS}
    bases.update(DB16="InfraDTO.php, 140–146", DB06="InfraDTO.php, 1108–1131")
    for codigo, regra, mensagem, arquivo, linha in entity.contratos_invalidos:
        (erros if codigo.startswith("E") else avisos).append(dict(
            codigo=codigo, regra=regra, mensagem=mensagem, arquivo=arquivo, linha=linha,
            remedio=("Conferir o metadado no catálogo e o suporte do SGBD" if regra == "DB12"
                     else "Conferir a declaração e o percurso aplicável"),
            base=bases[regra]))
    if entity.eh_dto_sem_tabela:
        return erros, avisos

    tbl = entity.nome_tabela
    is_sequence_only = eh_apenas_sequence(entity)
    is_malformed_seq_only = is_sequence_only and not any(s.lower().startswith("seq_") for s in entity.sequencias_encontradas)
    is_orphan_seq_only = is_sequence_only and has_functional_tables
    skip_table_rules = is_malformed_seq_only or is_orphan_seq_only
    is_sequence_table = tbl.startswith("seq_") or skip_table_rules

    if not is_sequence_table and not tbl.startswith("md_") and tabela_do_core(entity):
        avisos.append(dict(codigo="W011", regra="DB01", mensagem=f"DTO do módulo sobre a tabela '{tbl}' do core",
                           remedio="Conferir em sei-direcionador-integracao se há contrato oficial para o dado",
                           base="Manual SEI, capítulo 5, Tabelas"))
    elif not is_sequence_table and not re.fullmatch(r"md_[a-z]+_[a-z][a-z0-9_]*", tbl):
        erros.append({
            "codigo": "E001", "regra": "DB01",
            "mensagem": f"Nome de tabela '{tbl}' nao segue padrao md_<sigla>_<entidade>",
            "remedio": "Usar formato: md_<sigla>_<entidade> (ex: md_ri_restaurante)",
            "base": "Manual SEI MD §Tabela"
        })
    elif not is_sequence_table and re.match(r"md_[a-z]{4,}_", tbl):
        avisos.append(dict(codigo="W011", regra="DB01",
                           mensagem=f"Sigla com mais de três letras em '{tbl}': confirmar origem no legado",
                           remedio="Confirmar a sigla existente. Para novos artefatos, preferir até três letras",
                           base="Manual SEI, capítulo 1, Introdução"))

    pk_columns = entity.pk_colunas or ([entity.pk_coluna] if entity.pk_coluna else [])
    decisao = db02 if db02 is not None else classificar_db02(entity)
    if decisao["classe"] in ("desvio", "pendente"):
        erro = decisao["classe"] == "desvio"
        (erros if erro else avisos).append({
            "codigo": "E002" if erro else "W009", "regra": "DB02",
            "mensagem": f"Tabela '{tbl}': {decisao['motivo']}",
            "remedio": ("Usar md_<sigla>_rel_<a>_<b>" if erro else
                        "Conferir os papéis, o termo, o efeito e a correspondência na fonte"),
            "base": "Manual SEI MD §Tabelas"
        })

    # DB03: limite 26 chars para tabela e coluna
    # seq_* table > 26: apenas aviso (W008), pois a restricao Oracle (30) e para a seq em si
    if not is_sequence_only and len(tbl.encode("utf8")) > 30 and not tbl.isascii():
        erros.append(dict(codigo="E003", regra="DB03", mensagem=f"Nome '{tbl}' excede 30 bytes em UTF-8",
                           remedio="Conferir codificacao do alvo e reduzir o nome", base="Manual SEI MD §Regras Gerais"))
    elif len(tbl) > 26 and not is_sequence_only:
        if is_sequence_table:
            target = erros if len(tbl) > 30 else avisos
            target.append({
                "codigo": "E003" if len(tbl) > 30 else "W008", "regra": "DB03",
                "mensagem": f"Sequence table '{tbl}' tem {len(tbl)} chars (max 30 Oracle).",
                "remedio": "Encurtar a tabela funcional para que seq_<nome> tenha no maximo 30 caracteres",
                "base": "Manual SEI MD §Regras Gerais",
            })
        else:
            erros.append({
                "codigo": "E003", "regra": "DB03",
                "mensagem": f"Tabela '{tbl}' excede 26 caracteres ({len(tbl)}). "
                            f"Regra: tabela funcional deve ter <= 26 para acomodar prefixo seq_ (max 30 no Oracle).",
                "remedio": "Encurtar nome (ex: md_ri_tp_ctrl_demanda)",
                "base": "Manual SEI MD §Regras Gerais"
            })

    names_with_limits = []
    names_with_limits.extend(("coluna", column["nome"], 26) for column in entity.colunas)
    names_with_limits.extend(("indice", index.get("nome", ""), 30) for index in entity.indices)
    names_with_limits.extend(("indice", name, 30) for name in entity.constraints_index)
    names_with_limits.extend(("constraint FK", name, 30) for name in entity.constraints_fk)
    names_with_limits.extend(("constraint AK", name, 30) for name in entity.constraints_ak)
    names_with_limits.extend(("constraint PK", nome, 30) for nome, _, _ in entity.declaracoes_pk)
    if entity.constraint_pk:
        names_with_limits.append(("constraint PK", entity.constraint_pk, 30))
    names_with_limits.extend(("sequence", name, 30) for name in entity.sequencias_encontradas)
    seen_limited_names = set()
    for kind, name, limit in names_with_limits:
        key = (kind, name)
        if not name or key in seen_limited_names:
            continue
        seen_limited_names.add(key)
        if len(name) > limit or len(name.encode("utf8")) > 30:
            issue = {
                "codigo": "E003", "regra": "DB03",
                "mensagem": f"Nome de {kind} '{name}' excede {limit} caracteres ({len(name)})",
                "remedio": f"Encurtar o nome de {kind} para no maximo {limit} caracteres",
                "base": "Manual SEI MD §Regras Gerais",
            }
            if not name.isascii() and len(name.encode("utf8")) > 30:
                issue["mensagem"] = f"Nome de {kind} '{name}' excede 30 bytes em UTF-8. Confira o alvo."
            evidence_type = "constraint" if kind.startswith("constraint") else kind
            issue.update(entity.obter_evidencia(evidence_type, name))
            erros.append(issue)

    # DB04: somente PK simples com evidencia de geracao automatica exige nome exato.
    if len(pk_columns) == 1 and (entity.pk_tipo in ("nativa", "sequencial") or entity.tem_sequence or entity.tem_geracao_automatica) and entity.pk_coluna != f"id_{tbl}":
        issue = {
            "codigo": "E004", "regra": "DB04",
            "mensagem": f"PK '{entity.pk_coluna}' nao corresponde exatamente a 'id_{tbl}'",
            "remedio": f"Renomear para id_{tbl}",
            "base": "Manual SEI MD §Colunas"
        }
        issue.update(entity.obter_evidencia("pk", entity.pk_coluna))
        erros.append(issue)
    chaves_ddl = {tuple(colunas) for colunas in entity.ddl_pks.values()}
    if len(chaves_ddl) > 1:
        for origem, colunas in sorted(entity.ddl_pks.items()):
            ev = next(e for e in entity.evidencias["pk"] if e["arquivo"] == origem)
            erros.append(dict(codigo="E004", regra="DB04", mensagem=f"PK {colunas} diverge entre declarações do escopo",
                              remedio="Conferir lado, versão e percurso", base="Manual SEI MD §Colunas", **ev))
    for arquivo, tipos in entity.dto_pks.items():
        if entity.tem_sequence and "sequencial" in tipos.values():
            erros.append(dict(codigo="E004", regra="DB04", mensagem="TIPO_PK_SEQUENCIAL usa InfraSequencia, conferir a estratégia nativa do DDL",
                              remedio="Conciliar PK e sequência", base="InfraBD.php", arquivo=arquivo, linha=entity.obter_evidencia("pk")["linha"]))
        for origem, colunas in entity.ddl_pks.items():
            if tipos and list(tipos) != colunas:
                erros.append(dict(codigo="E004", regra="DB04", mensagem=f"PK do DTO {arquivo} diverge da PK declarada em {origem}",
                                  remedio="Conferir a chave completa", base="Manual SEI MD §Colunas", **entity.obter_evidencia("pk", colunas[0])))
    # O mesmo destino em duas FKs não prova, por si só, papéis diferentes: sem a prova, pede confirmação.
    papeis = papeis or {}
    for fk in entity.fk_constraints:
        destino = fk["tabela_ref"]
        for local, origem in zip(fk["colunas"], fk["referenciadas"]):
            if local not in pk_columns or local == origem or not destino:
                continue
            irmas = [col for outra in entity.fk_constraints if outra is not fk and outra["tabela_ref"] == destino
                     for col, ref in zip(outra["colunas"], outra["referenciadas"])
                     if col != local and col in pk_columns and ref == origem]
            if irmas:
                if papeis.get(local) != destino or all(papeis.get(col) != destino for col in irmas):
                    avisos.append(dict(codigo="W012", regra="DB04",
                                       mensagem=f"PK/FK '{local}' repete o destino de {', '.join(irmas)}: confirmar o papel de cada coluna",
                                       remedio="Registrar a fonte que comprova os papéis distintos",
                                       base="Manual SEI MD §Colunas", **entity.obter_evidencia("constraint", fk["nome"])))
                continue
            erros.append(dict(codigo="E004", regra="DB04", mensagem=f"PK/FK '{local}' diverge da origem '{origem}'",
                              remedio="Repetir a PK de origem ou comprovar os papéis distintos",
                              base="Manual SEI MD §Colunas", **entity.obter_evidencia("constraint", fk["nome"])))

    # DB05: a constraint identifica a tabela proprietaria e a referencia.
    for constraint in dict.fromkeys(entity.constraints_fk):
        if not re.fullmatch(r'fk_md_[a-z0-9]+(?:_[a-z0-9]+)*', constraint):
            issue = {
                "codigo": "E005", "regra": "DB05",
                "mensagem": f"FK constraint '{constraint}' nao usa snake_case com prefixo fk_md_",
                "remedio": "Renomear a constraint para fk_md_<sigla>_<entidade>_<referencia>",
                "base": "Manual SEI MD §Chave Estrangeira"
            }
            issue.update(entity.obter_evidencia("constraint", constraint))
            erros.append(issue)
        else:
            relations = [relation for relation in entity.fk_constraints if relation["nome"] == constraint]
            referenced_tables = [relation["tabela_ref"] for relation in relations]
            if not referenced_tables:
                referenced_tables = [fk["tabela_ref_base"] for fk in entity.fks]
            sigla, proprietaria = re.fullmatch(r"(md_[a-z0-9]+_)?(.*)", tbl).groups()
            prefixo = "fk_" + (sigla or "md_")
            resto = constraint[len(prefixo):] if constraint.startswith(prefixo) else ""
            destinos = [re.sub(r"^md_[a-z0-9]+_", "", ref) for ref in referenced_tables]
            if not destinos or resto in [f"{proprietaria}_{ref}" for ref in destinos]:
                continue
            todos = [relation["tabela_ref"] for relation in entity.fk_constraints]
            colunas = relations[0]["colunas"] if relations and todos.count(referenced_tables[0]) > 1 else []
            coluna = colunas[0] if colunas else None
            if resto and any(abreviacao_fk(resto.split("_"), proprietaria.split("_"), ref.split("_"), coluna) for ref in destinos):
                avisos.append(dict(codigo="W001", regra="DB05", mensagem=f"Confirmar abreviação de {constraint} para {destinos}",
                                   remedio="Conferir correspondência documentada", base="Manual SEI MD §Chave Estrangeira",
                                   **entity.obter_evidencia("constraint", constraint)))
                continue
            issue = {
                "codigo": "E005", "regra": "DB05",
                "mensagem": f"FK constraint '{constraint}' nao identifica a entidade proprietaria e a referencia",
                "remedio": "Incluir abreviacoes reconheciveis da tabela proprietaria e da tabela referenciada",
                "base": "Manual SEI MD §Chave Estrangeira"
            }
            issue.update(entity.obter_evidencia("constraint", constraint))
            erros.append(issue)

    # DB06: sin_ativo em exclusao logica
    if entity.tem_exclusao_logica:
        tem_sin_ativo = any(
            col['nome'].lower() == 'sin_ativo'
            for col in entity.colunas
        )
        if not tem_sin_ativo and not any(e["codigo"] == "E006" for e in erros):
            erros.append({
                "codigo": "E006", "regra": "DB06",
                "mensagem": f"Entidade tem configurarExclusaoLogica() mas sem coluna 'sin_ativo'",
                "remedio": "Adicionar coluna sin_ativo char(1) default 'S'",
                "base": "Manual SEI MD §Colunas"
            })

    # DB07: constraint PK pk_<nome>
    declaracoes = entity.declaracoes_pk
    if not declaracoes and entity.constraint_pk:
        ev = entity.obter_evidencia("constraint", entity.constraint_pk)
        declaracoes = [(entity.constraint_pk, ev["arquivo"], ev["linha"])]
    for nome, arquivo, linha in declaracoes:
        if nome != f"pk_{tbl}":
            mensagem = f"PK constraint '{nome}' nao segue padrao pk_<nome>" if nome else "PK declarada sem nome de constraint"
            erros.append(dict(codigo="E007", regra="DB07", mensagem=mensagem, remedio=f"Usar pk_{tbl}",
                              base="Manual SEI MD §Chave Primária", arquivo=arquivo, linha=linha))

    # DB08: tipos SQL-99 e bigint em contextos nao apropriados
    invalid_types = list(entity.tipos_invalidos)
    if entity.tem_text and "text" not in invalid_types:
        invalid_types.append("text")
    for tipo in invalid_types:
        issue = {
            "codigo": "E008", "regra": "DB08",
            "mensagem": f"Tipo ou estrategia '{tipo}' nao e permitido em modulo SEI (serial, identity, money, text)",
            "remedio": "Usar tipo portavel: integer, numeric, varchar, char",
            "base": "Manual SEI MD §Tipos de Dados"
        }
        issue.update(entity.obter_evidencia("type", tipo))
        erros.append(issue)

    for related_column in entity.colunas_relacionadas:
        if not re.fullmatch(r'[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)?', related_column):
            issue = {
                "codigo": "E008", "regra": "DB08",
                "mensagem": f"Coluna SQL relacionada '{related_column}' nao usa snake_case literal",
                "remedio": "Usar coluna literal em snake_case, opcionalmente qualificada por alias",
                "base": "Manual SEI MD §Tipos de Dados"
            }
            issue.update(entity.obter_evidencia("related", related_column))
            erros.append(issue)

    if entity.pk_tipo == "sequencial" and any(c["nome"] == entity.pk_coluna and RE_BIGINT.search(c.get("tipo") or "") for c in entity.colunas):
        pk_name = entity.pk_coluna or ""
        if pk_name:
            issue = {
                "codigo": "E008b", "regra": "DB08",
                "mensagem": f"Coluna PK '{pk_name}' usa bigint com tipo sequencial, verificar se e intencional",
                "remedio": "Para PK sequencial usar tipoNumero() (integer), nao tipoNumeroGrande() (bigint)",
                "base": "InfraMetaBD.php tipoNumero() / tipoNumeroGrande()"
            }
            issue.update(entity.obter_evidencia("pk", pk_name))
            erros.append(issue)

    if len(pk_columns) == 1 and any(
            c["nome"] == pk_columns[0] and re.search(r"\bbigint\b|tipoNumeroGrande\s*\(", c.get("tipo") or "", re.I)
            for c in entity.colunas):
        for seq, grande, arquivo, linha in entity.sequencias_helper:
            if grande != "true":
                codigo = "E008b" if grande == "false" else "W002"
                (erros if codigo == "E008b" else avisos).append(dict(
                    codigo=codigo, regra="DB08" if codigo == "E008b" else "DB10",
                    mensagem=f"PK grande em {tbl}: confirmar terceiro argumento de {seq}",
                    remedio="Passar true a criarSequencialNativa", base="padrao-scripts-release.md", arquivo=arquivo, linha=linha))

    # DB09: compare a chave inteira, em ordem, sem inferir cobertura pelo prefixo do nome.
    for fk in entity.fk_constraints:
        cols, nome = fk["colunas"], fk["nome"]
        cobertura = [i for i in entity.indices if cols and i["colunas"][:len(cols)] == cols]
        if not fk["tabela_ref"]:
            motivo = "destino de REFERENCES nao resolvido"
        elif cols and (cols == entity.pk_colunas or nome and any(i["nome"] == nome for i in cobertura)):
            continue
        else:
            motivo = "indice com nome diferente" if cobertura else "cobertura de indice nao demonstrada"
        local = (dict(arquivo=fk["arquivo"], linha=fk["linha"]) if "linha" in fk
                 else entity.obter_evidencia("constraint", nome))
        rotulo = f"'{nome}'" if nome else f"sem nome ({', '.join(cols)})"
        avisos.append(dict(codigo="W001", regra="DB09", mensagem=f"FK {rotulo}: {motivo}",
                           remedio="Conferir indice homonimo, colunas e ordem no DDL e no catalogo",
                           base="Manual SEI MD §Índices", **local))
    for fk in entity.fks:
        coluna = fk.get("coluna_sql")
        if not coluna or any((coluna, fk["coluna_ref_base"]) in zip(f["colunas"], f["referenciadas"])
                             and fk["tabela_ref_base"] == f["tabela_ref"] for f in entity.fk_constraints):
            continue
        if not fk.get("dto") or fk.get("relacao"):
            continue
        alvo = f'{fk["tabela_ref_base"]}.{fk["coluna_ref_base"]}'
        motivo = fk.get("motivo", "extremidades, FK ou cobertura nao comprovadas")
        avisos.append(dict(codigo="W001", regra="DB09", mensagem=f"Relacao '{coluna}' com '{alvo}': {motivo}",
                           remedio="Distinguir associacao logica de FK no DDL ou catalogo",
                           base="Manual SEI MD §Índices", arquivo=fk["arquivo"], linha=fk["linha"]))

    for indice in entity.indices:
        nome = indice["nome"]
        if nome in entity.constraints_fk or nome in entity.constraints_ak or any(
                fk["colunas"] and indice["colunas"][:len(fk["colunas"])] == fk["colunas"] for fk in entity.fk_constraints):
            continue
        if not re.fullmatch(r"i(?:0[1-9]|[1-9]\d)_" + re.escape(tbl), nome):
            avisos.append(dict(codigo="W001", regra="DB09", mensagem=f"Índice comum '{nome}' fora de i01 a i99 para {tbl}",
                               remedio="Conferir tipo e nome do índice", base="Manual SEI MD §Índices", **entity.obter_evidencia("indice", nome)))

    # DB10: nome de sequence (regra de ouro: seq_<nome_integral_da_tabela_funcional>)
    if entity.sequencias_encontradas:
        remedio_db10 = (
            "Usar prefixo seq_ seguido do nome integral da tabela funcional: "
            "seq_<tabela_funcional> (em modulos, seq_md_<sigla>_<entidade>)"
        )
        expected_seq = f"seq_{tbl}"
        overrides = [o.strip() for o in entity.sequencia_nativa_overrides if o and o.strip()]
        if not overrides and entity.sequencia_nativa_override:
            overrides = [entity.sequencia_nativa_override.strip()]
        for seq in entity.sequencias_encontradas:
            formato_ok = bool(re.fullmatch(r"seq_[a-z0-9_]+", seq))
            if overrides:
                corresponde = seq in overrides
                esperado_msg = ", ".join(f"'{o}'" for o in overrides)
            else:
                corresponde = seq == expected_seq
                esperado_msg = f"'{expected_seq}'"
            if not formato_ok or not corresponde:
                if is_sequence_only and not formato_ok:
                    mensagem_db10 = f"Sequence '{seq}' nao segue o padrao seq_<tabela_funcional>"
                else:
                    mensagem_db10 = (
                        f"Sequence '{seq}' nao segue o padrao seq_<tabela_funcional> (esperado {esperado_msg})"
                    )
                issue = {
                    "codigo": "W002", "regra": "DB10",
                    "mensagem": mensagem_db10,
                    "remedio": remedio_db10,
                    "base": "Manual SEI MD §Sequências",
                }
                issue.update(entity.obter_evidencia("sequence", seq))
                avisos.append(issue)
            elif has_functional_tables and not (entity.tem_definicao_tabela or entity.tem_alteracao_tabela):
                issue = {
                    "codigo": "W002", "regra": "DB10",
                    "mensagem": (
                        f"Sequence '{seq}' nao corresponde a nenhuma tabela funcional declarada no escopo "
                        "(nem a override getStrNomeSequenciaNativa())"
                    ),
                    "remedio": remedio_db10,
                    "base": "Manual SEI MD §Sequências",
                }
                issue.update(entity.obter_evidencia("sequence", seq))
                avisos.append(issue)

    if entity.tem_sequence and len(pk_columns) > 1:
        avisos.append(dict(codigo="W002", regra="DB10", mensagem="Sequência com PK composta, conferir finalidade",
                           remedio="Confirmar estratégia e versão antes de remover", base="Manual SEI MD §Sequências",
                           **entity.obter_evidencia("sequence")))
    if entity.ddl_pks and any("nativa" in tipos.values() for tipos in entity.dto_pks.values()) and not entity.tem_sequence:
        avisos.append(dict(codigo="W002", regra="DB10", mensagem="Criação de sequência nativa sem prova no escopo",
                           remedio="Verificar versão e percurso de instalação", base="Manual SEI MD §Sequências",
                           **entity.obter_evidencia("pk")))

    # DB11: constraint AK
    for ak in entity.constraints_ak:
        campos = entity.aks.get(ak)
        prefixo = "ak_" + tbl + "_"
        if not ak.startswith(prefixo) or not ak[len(prefixo):] or (campos and ak != prefixo + "_".join(campos)):
            issue = {
                "codigo": "W003", "regra": "DB11",
                "mensagem": f"AK/Unique constraint '{ak}' pode nao seguir padrao ak_<nome>_<campos>",
                "remedio": "Usar formato: ak_md_<sigla>_<entidade>_<campos>",
                "base": "Manual SEI MD §Chave Alternativa"
            }
            issue.update(entity.obter_evidencia("constraint" if "constraint:" + ak.lower() in entity.evidencias else "indice", ak))
            avisos.append(issue)

    # DB12: docblock @table/@column no DTO
    for arquivo, (linha, faltantes) in entity.docs_incompletos.items():
        avisos.append(dict(codigo="W004", regra="DB12", mensagem="Descrição ausente no DocBlock do DTO: " + ", ".join(faltantes),
                           remedio="Documentar tabela e colunas no DTO", base="Manual SEI MD §Regras Gerais", arquivo=arquivo, linha=linha))
    if not entity.docs_incompletos and not entity.tem_docblock and entity.dto_pks:
        avisos.append({
            "codigo": "W004", "regra": "DB12",
            "mensagem": f"DTO sem docblock com @table/@column descritivos",
            "remedio": "Adicionar docblock com @table e @column no DTO",
            "base": "Manual SEI MD §Regras Gerais"
        })

    # DB13: sem verbos
    verbos = ['criar', 'gerar', 'adicionar', 'inserir', 'remover', 'excluir', 'atualizar', 'alterar', 'processar', 'executar', 'realizar', 'efetuar']
    for v in verbos:
        if tbl.startswith("md_") and v in tbl.split("_")[2:]:
            avisos.append({
                "codigo": "W005", "regra": "DB13",
                "mensagem": f"Nome de tabela '{tbl}' contem verbo '{v}'",
                "remedio": "Usar substantivo no nome da tabela",
                "base": "Manual SEI MD §Tabela"
            })

    # DB14: singular
    partes = tbl.split('_')
    if not is_sequence_only and len(partes) > 2 and partes[-1] not in {"pais", "mes", "status", "onus", "lapis", "virus"} and partes[-1].endswith("s"):
        avisos.append({
            "codigo": "W006", "regra": "DB14",
            "mensagem": f"Conferir singular de '{tbl}'",
            "remedio": "Conferir se o termo está no singular",
            "base": "Manual SEI MD §Regras Gerais"
        })

    # DB15: formato min + numeros + sublinhado + sem preposicoes
    preposicoes = {"de", "da", "do", "das", "dos", "em", "na", "no", "nas", "nos", "para", "por", "com", "sem"}
    if not is_sequence_table and not any(e['codigo'] == 'E001' for e in erros):
        formato_invalido = not re.match(r'^md_[a-z]+_[a-z0-9_]+$', tbl)
        tokens_entidade = partes[2:] if len(partes) > 2 else []
        preps_encontradas = [t for t in tokens_entidade if t in preposicoes]
        if formato_invalido or preps_encontradas:
            detalhe = f" (preposicoes: {', '.join(preps_encontradas)})" if preps_encontradas else ""
            avisos.append({
                "codigo": "W007", "regra": "DB15",
                "mensagem": f"Nome '{tbl}' pode nao seguir formato: minusculas + numeros + sublinhado + sem preposicoes{detalhe}",
                "remedio": "Usar apenas minusculas, numeros e _ para separar, sem preposicoes",
                "base": "Manual SEI MD §Regras Gerais"
            })

    for coluna in entity.colunas:
        nome = coluna["nome"]
        termos = re.sub(r"^(?:id_)?md_[a-z]{1,3}_", "", nome).split("_")
        if not re.fullmatch(r"[a-z0-9]+(?:_[a-z0-9]+)*", nome) or set(termos) & preposicoes:
            avisos.append(dict(codigo="W007", regra="DB15", mensagem=f"Conferir formato e preposições de '{nome}'",
                               remedio="Usar minúsculas, dígitos e separadores", base="Manual SEI MD §Regras Gerais", **entity.obter_evidencia("coluna", nome)))
        termo = nome.split("_")[-1]
        if termo.endswith("s") and termo not in {"pais", "mes", "status", "onus", "lapis", "virus", "bytes"}:
            avisos.append(dict(codigo="W006", regra="DB14", mensagem=f"Conferir singular de '{nome}'",
                               remedio="Conferir significado", base="Manual SEI MD §Regras Gerais", **entity.obter_evidencia("coluna", nome)))
        tipo = coluna.get("tipo") or ""
        if entity.tem_exclusao_logica and nome == "sin_ativo" and re.search(r"\b(?:var)?char\s*\(|tipoTextoFixo\s*\(", tipo, re.I) and not re.search(r"\bchar\s*\(\s*1\s*\)|tipoTextoFixo\s*\(\s*1\s*\)", tipo, re.I):
            erros.append(dict(codigo="E006", regra="DB06", mensagem="sin_ativo exige char(1)", remedio="Conferir tipo", base="DB06", **entity.obter_evidencia("coluna", nome)))

    evidence_by_rule = {
        "DB02": "pk",
        "DB03": "coluna",
        "DB04": "pk",
        "DB05": "constraint",
        "DB06": "coluna",
        "DB07": "constraint",
        "DB08": "related" if entity.colunas_relacionadas else "type",
        "DB09": "fk",
        "DB10": "sequence",
        "DB11": "constraint",
    }
    for issue in erros + avisos:
        if "arquivo" not in issue:
            issue.update(entity.obter_evidencia(evidence_by_rule.get(issue["regra"], "tabela")))

    return erros, avisos


# ═══════════════════════════════════════════════════════════════
# FORMATTERS: output
# ═══════════════════════════════════════════════════════════════

def formatar_markdown(results: list, stats: dict, verdict: str) -> str:
    sep = "━" * 50
    sep2 = "━" * 58

    linhas = [
        f" {SKILL_NAME} v{VERSION}",
        sep,
    ]

    all_errors = []
    for r in results:
        for e in r.get("erros", []):
            all_errors.append({**e, "entidade": r["entidade"]})

    if all_errors:
        linhas.append("\n BLOQUEIOS")
        for e in all_errors:
            linhas.append(f"  ✗ {e['entidade']}: {e['codigo']} - {e['mensagem']}")
        linhas.append(sep)

    for r in results:
        entidade = r["entidade"]
        status_icon = "✓" if r["status"] == "PASS" else ("✗" if r["status"] == "BLOCK" else "⚠")

        linhas.append(f"\n📋 {entidade}")
        if r["arquivos"]:
            linhas.append(f"   Arquivos: {', '.join(r['arquivos'])}")

        for e in r["erros"]:
            linhas.append(f"\n   ✗ {e['codigo']} - {e['regra']}")
            linhas.append(f"     {e['mensagem']} [{e.get('arquivo', '?')}:{e.get('linha', '?')}]")
            linhas.append(f"     Remedio: {e['remedio']}")
            linhas.append(f"     Base: {e['base']}")

        for a in r["avisos"]:
            linhas.append(f"\n   ⚠ {a['codigo']} - {a['regra']}")
            linhas.append(f"     {a['mensagem']} [{a.get('arquivo', '?')}:{a.get('linha', '?')}]")
            linhas.append(f"     Remedio: {a['remedio']}")

        if not r["erros"] and not r["avisos"]:
            linhas.append("\n   ✓ conformidade total para todas as regras.")

        linhas.append(sep)

    labels = {"BLOCK": "BLOCK, corrija erros antes de prosseguir",
              "WARN": "WARN, avisos presentes, erros zero",
              "PASS": "PASS, conformidade total"}

    if not results:
        linhas.append("Nenhum objeto auditável identificado no escopo.")
    linhas.append(f"\nRESUMO")
    linhas.append(f"  Entidades auditadas: {stats['entidades']}")
    linhas.append(f"  Erros (bloqueantes):  {stats['erros']}")
    linhas.append(f"  Avisos (nao bloqueantes): {stats['avisos']}")
    linhas.append(f"  Nota de conformidade: {stats['nota']}/100")
    linhas.append(f"\n  Veredito: {labels.get(verdict, verdict)}")

    return "\n".join(linhas)


def formatar_json(results: list, stats: dict, verdict: str, input_info: dict) -> dict:
    return {
        "skill": SKILL_NAME,
        "version": VERSION,
        "timestamp": datetime.now(timezone.utc).isoformat(),
        "input": input_info,
        "results": results,
        "stats": stats,
        "verdict": verdict
    }


def calcular_stats(results: list) -> dict:
    total_erros = sum(len(r["erros"]) for r in results)
    total_avisos = sum(len(r["avisos"]) for r in results)
    max_score = len(results) * 100
    earned = sum(
        100 - (len(r["erros"]) * 20) - (len(r["avisos"]) * 5)
        for r in results
    )
    nota = max(0, int(earned / max(1, len(results))))

    return {
        "entidades": len(results),
        "erros": total_erros,
        "avisos": total_avisos,
        "nota": nota
    }


def determinar_verdict(results: list) -> str:
    if not results:
        return "BLOCK"
    tem_erro = any(r["erros"] for r in results)
    tem_aviso = any(r["avisos"] for r in results)

    if tem_erro:
        return "BLOCK"
    elif tem_aviso:
        return "WARN"
    else:
        return "PASS"


def audit_file(caminho: str) -> list[Entity]:
    ext = Path(caminho).suffix.lower()
    with open(caminho, "r", encoding="utf-8", errors="replace") as f:
        conteudo = f.read()

    if ext == ".php":
        dtos = parse_php_dtos(caminho, conteudo)
        if dtos:
            return dtos
        if os.path.basename(caminho).endswith("BD.php"):
            entities = {}
            dto = Path(caminho).parent.parent / "dto" / (Path(caminho).name[:-6] + "DTO.php")
            if dto.is_file():
                for e in audit_file(str(dto)):
                    entities[e.nome_tabela] = e
            parse_php_bd(caminho, conteudo, entities)
            if entities:
                return list(entities.values())
        ddl_entities = parse_php_release_script(caminho, conteudo)
        if ddl_entities:
            return ddl_entities
    elif ext in (".sql", ".ddl"):
        return parse_ddl(caminho, conteudo)

    return []


def audit_content(content: str, source_type: str = "raw", caminho: str = "input") -> list[Entity]:
    if source_type == "php":
        dtos = parse_php_dtos(caminho, content)
        if dtos:
            return dtos
        return parse_php_release_script(caminho, content)
    elif source_type in ("sql", "ddl"):
        return parse_ddl(caminho, content)
    return []


def dtos_transitorios(input_path: str, input_type: str = None) -> list:
    """DTO não persistido retorna null e não tem modelagem a conferir. Outro DTO sem tabela legível impede o PASS."""
    if input_type not in (None, "php"):
        return []
    if os.path.isdir(input_path):
        pasta = Path(input_path)
        arquivos = sorted((pasta / "dto" if (pasta / "dto").is_dir() else pasta).glob("*.php"))
    else:
        arquivos = [Path(p.strip()) for p in input_path.split(",") if os.path.isfile(p.strip())]
    fontes = [(arquivo, arquivo.read_text(encoding="utf-8", errors="replace")) for arquivo in arquivos]
    if not fontes and input_type == "php":
        fontes = [("input", input_path)]
    resultados = {}
    for arquivo, fonte in fontes:
        for trecho, classe, _ in classes_dto(fonte):
            if not classe or not RE_SEM_TABELA.search(mascarar_php_codigo(trecho)):
                return []
            resultados[classe[2]] = dict(entidade=classe[2], arquivos=[str(arquivo)], erros=[], avisos=[], status="PASS")
    return list(resultados.values())


def run_audit(input_path: str, input_type: str = None, mode: str = "adhoc", *,
              escopo=None, provas=None) -> tuple[list, dict, str, dict]:
    input_info = {"type": input_type or "unknown", "path": input_path, "mode": mode}
    entities = {}

    def store(entity):
        if not entity.nome_tabela:
            return
        if entity.nome_tabela in entities:
            merge_entity(entities[entity.nome_tabela], entity)
        else:
            entities[entity.nome_tabela] = entity

    if os.path.isfile(input_path):
        if input_type:
            with open(input_path, "r", encoding="utf-8", errors="replace") as handle:
                found = audit_content(handle.read(), input_type, input_path)
        else:
            found = audit_file(input_path)
        for e in found:
            store(e)

    elif os.path.isdir(input_path):
        dto_dir = os.path.join(input_path, "dto")
        bd_dir = os.path.join(input_path, "bd")

        # If the input itself is a DTO/BD directory, audit it directly.
        # For module roots, prefer dto/ and bd/ subdirectories even when the root
        # also contains PHP pages or integration classes.
        if not os.path.isdir(dto_dir) and os.path.isdir(input_path) and any(f.endswith(".php") for f in os.listdir(input_path) if os.path.isfile(os.path.join(input_path, f))):
            dto_dir = input_path
            bd_dir = None

        if os.path.isdir(dto_dir):
            for f in os.listdir(dto_dir):
                fpath = os.path.join(dto_dir, f)
                if f.endswith(".php") and os.path.isfile(fpath):
                    found = audit_file(fpath)
                    for e in found:
                        store(e)

        if bd_dir and os.path.isdir(bd_dir):
            for f in os.listdir(bd_dir):
                if f.endswith(".php"):
                    caminho = os.path.join(bd_dir, f)
                    with open(caminho, "r", encoding="utf-8", errors="replace") as fh:
                        conteudo = fh.read()
                    parse_php_bd(caminho, conteudo, entities)

        enrich_entities_with_release_scripts(entities, input_path)

    elif input_type in ("php", "sql", "ddl") and (
        "," not in input_path or re.search(r"\b(?:CREATE|ALTER|DROP|class|function)\s+|<\?php", input_path, re.I)
    ):
        for e in audit_content(input_path, input_type):
            store(e)
    elif "," in input_path:
        for path in input_path.split(","):
            p = path.strip()
            found = audit_file(p) if os.path.isfile(p) else []
            if not found and os.path.isfile(p) and p.lower().endswith(".php"):
                fonte = Path(p).read_text(encoding="utf-8", errors="replace")
                if RE_SEM_TABELA.search(mascarar_php_codigo(fonte)):
                    continue
            if not found:
                motivo = "Entrada ausente" if not os.path.isfile(p) else "Nenhum objeto auditável identificado"
                input_info.setdefault("pendencias", []).append((p, motivo))
            for e in found:
                store(e)

    override_owner = {}
    for nome, e in entities.items():
        for ov in e.sequencia_nativa_overrides:
            override_owner.setdefault(ov.lower(), set()).add(nome)
    for seq, donos in override_owner.items():
        sufixo = seq.removeprefix("seq_")
        if sufixo in entities and entities[sufixo].tem_definicao_tabela:
            donos.add(sufixo)
        if len(donos) > 1:
            if sufixo in entities and eh_apenas_sequence(entities[sufixo]):
                del entities[sufixo]
            for nome in sorted(donos):
                ent = entities[nome]
                ev = ent.obter_evidencia("tabela")
                ent.contratos_invalidos.append(("W002", "DB10", f"Proprietários ambíguos de {seq}: {', '.join(sorted(donos))}", ev["arquivo"], ev["linha"]))
    if override_owner:
        for nome in list(entities.keys()):
            ent = entities[nome]
            if not eh_apenas_sequence(ent):
                continue
            restantes = []
            for seq in ent.sequencias_encontradas:
                donos = override_owner.get(seq.lower(), set())
                dono_nome = next(iter(donos)) if len(donos) == 1 else None
                if dono_nome and dono_nome != nome:
                    dono = entities[dono_nome]
                    dono.tem_sequence = True
                    dono.sequencias_helper.extend(h for h in ent.sequencias_helper if h[0] == seq)
                    if seq not in dono.sequencias_encontradas:
                        dono.sequencias_encontradas.append(seq)
                    ev = ent.obter_evidencia("sequence", seq)
                    dono.registrar_evidencia("sequence", ev["arquivo"], ev["linha"], seq)
                else:
                    restantes.append(seq)
            ent.sequencias_encontradas = restantes
            if not ent.sequencias_encontradas:
                del entities[nome]

    has_functional_tables = any(e.tem_definicao_tabela for e in entities.values())

    results = []
    for arquivo, motivo in input_info.get("pendencias", []):
        erro = dict(codigo="INPUT", regra="Entrada", mensagem=motivo, remedio="Conferir caminho e conteúdo",
                    base="Escopo de auditoria", arquivo=arquivo, linha=1)
        results.append(dict(entidade=arquivo, arquivos=[arquivo], erros=[erro], avisos=[], status="BLOCK"))
    for nome, entity in entities.items():
        db02 = classificar_db02(entity, escopo, provas)
        prova = (provas or {}).get((*escopo, nome), {}) if escopo and len(escopo) == 3 and all(escopo) else {}
        papeis = prova.get("papeis") if isinstance(prova, dict) and prova.get("fonte") and not prova.get("divergencia") else None
        erros, avisos = validar_entity(entity, db02, has_functional_tables=has_functional_tables,
                                       papeis=papeis if isinstance(papeis, dict) else None)
        status = "BLOCK" if erros else ("WARN" if avisos else "PASS")
        results.append({
            "entidade": nome,
            "db02": db02,
            "relacoes_db09": [{"tipo": x["relacao"], "coluna": x["coluna_sql"],
                               "destino": x["tabela_ref_base"], "campo": x["coluna_ref_base"],
                               "arquivo": x["arquivo"], "linha": x["linha"]}
                              for x in entity.fks if x.get("relacao")],
            "arquivos": entity.arquivos,
            "erros": erros,
            "avisos": avisos,
            "status": status
        })

    if not results:
        results = dtos_transitorios(input_path, input_type)
    if not results:
        input_info["motivo"] = "Nenhum objeto auditável identificado no escopo"
    stats = calcular_stats(results)
    verdict = determinar_verdict(results)
    input_info["type"] = input_type or ("directory" if os.path.isdir(input_path) else "file")

    return results, stats, verdict, input_info


def main():
    parser = argparse.ArgumentParser(
        description="sei-verificacao-banco-dados: auditor de modelagem de dados SEI/SIP"
    )
    parser.add_argument("--input", required=True, help="Arquivo, diretorio, ou string")
    parser.add_argument("--format", choices=["json", "markdown"], default="markdown",
                        help="Formato de saida")
    parser.add_argument("--mode", choices=["adhoc", "pre_generate", "audit", "release_check"],
                        default="adhoc", help="Modo de auditoria")
    parser.add_argument("--type", choices=["php", "sql", "ddl"],
                        help="Forca tipo de input (php ou sql)")
    parser.add_argument("--exit-code", action="store_true",
                        help="Retorna exit code ao inves de imprimir output")

    args = parser.parse_args()

    results, stats, verdict, input_info = run_audit(args.input, args.type, args.mode)

    if args.format == "json":
        output = formatar_json(results, stats, verdict, input_info)
        print(json.dumps(output, ensure_ascii=False, indent=2))
    else:
        output = formatar_markdown(results, stats, verdict)
        print(output)

    if args.exit_code:
        exit_map = {"PASS": 0, "WARN": 1, "BLOCK": 2}
        sys.exit(exit_map.get(verdict, 0))


if __name__ == "__main__":
    main()
