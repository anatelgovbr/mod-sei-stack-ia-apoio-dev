"""Testes do auditor da skill sei-verificacao-banco-dados.

Independente de proposito: nao importa helper de outra skill nem de pasta
compartilhada. A duplicacao de andaime e o preco de a skill ser portavel.

    python3 -m unittest test_audit
"""

import json
from pathlib import Path
import re
import subprocess
import sys
import tempfile
import unittest


ROOT = Path(__file__).resolve().parents[3]
SKILLS = ROOT / ".agents" / "skills"
AUDITORS = {
    "banco": SKILLS / "sei-verificacao-banco-dados" / "audit.py",
}


class BancoDadosAuditTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.work = Path(self.temp.name)

    def tearDown(self):
        self.temp.cleanup()

    def write(self, name, content):
        path = self.work / name
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(content, encoding="utf-8")
        return path

    def run_auditor(self, name, target, *extra):
        process = subprocess.run(
            [sys.executable, str(AUDITORS[name]), "--input", str(target), "--format", "json", "--exit-code", *extra],
            cwd=ROOT,
            text=True,
            capture_output=True,
            check=False,
        )
        self.assertTrue(process.stdout, process.stderr)
        return process, json.loads(process.stdout)

    @staticmethod
    def codes(payload, field="erros"):
        return {
            issue["codigo"]
            for result in payload.get("results", [])
            for issue in result.get(field, [])
        }

    def test_auditor_fails_closed_for_missing_incompatible_and_empty_input(self):
        """Entrada que o auditor nao consegue ler tem de bloquear, nunca passar.

        Detector falha verde: se ele nao reconhece o arquivo, devolve PASS e
        parece que esta tudo bem. Este teste existe em todas as skills de
        verificacao, com a mesma forma, de proposito.
        """
        incompatible = self.write("arquivo.txt", "sem artefato")
        empty = self.work / "vazio"
        empty.mkdir()
        missing = self.work / "inexistente"
        for target in (missing, incompatible, empty):
            with self.subTest(target=target.name):
                process, payload = self.run_auditor("banco", target)
                self.assertEqual(2, process.returncode)
                self.assertEqual("BLOCK", payload["verdict"])

    def test_auditor_blocks_when_eligible_parser_extracts_nothing(self):
        """Arquivo elegivel do qual nada foi extraido tambem bloqueia."""
        target = self.write('modelo.sql', 'SELECT 1;')
        process, payload = self.run_auditor("banco", target)
        self.assertEqual(2, process.returncode)
        self.assertEqual("BLOCK", payload["verdict"])

    def test_database_associates_constraints_and_checks_all_name_limits(self):
        ddl = """
CREATE TABLE md_ts_parent (
    id_md_ts_parent INTEGER,
    CONSTRAINT pk_md_ts_parent PRIMARY KEY (id_md_ts_parent)
);
CREATE TABLE md_ts_child (
    id_md_ts_child INTEGER,
    id_md_ts_parent INTEGER,
    coluna_com_nome_muito_maior_que_limite VARCHAR(10),
    CONSTRAINT pk_md_ts_child PRIMARY KEY (id_md_ts_child),
    CONSTRAINT fk_md_ts_child_md_ts_parent_nome_longo FOREIGN KEY (id_md_ts_parent) REFERENCES md_ts_parent (id_md_ts_parent),
    CONSTRAINT ak_md_ts_child_nome_alternativo_longo UNIQUE (id_md_ts_parent)
);
CREATE INDEX indice_md_ts_child_com_nome_muito_longo ON md_ts_child (id_md_ts_parent);
CREATE SEQUENCE seq_md_ts_child_com_nome_muito_longo;
CREATE TABLE md_ts_entidade_com_nome_muito_longo (
    id_md_ts_entidade_com_nome_muito_longo INTEGER
);
CREATE TABLE md_ts_pk (
    id_md_ts_pk INTEGER,
    CONSTRAINT pk_md_ts_pk_com_nome_de_constraint_longo PRIMARY KEY (id_md_ts_pk)
);
"""
        path = self.write("limites.sql", ddl)
        process, payload = self.run_auditor("banco", path)
        self.assertEqual(2, process.returncode)
        parent = next(result for result in payload["results"] if result["entidade"] == "md_ts_parent")
        child = next(result for result in payload["results"] if result["entidade"] == "md_ts_child")
        self.assertNotIn("DB03", {error["regra"] for error in parent["erros"]})
        messages = "\n".join(error["mensagem"] for error in child["erros"] if error["regra"] == "DB03")
        for kind in ("coluna", "indice", "constraint FK", "constraint AK"):
            self.assertIn(kind, messages)
        all_messages = "\n".join(
            error["mensagem"]
            for result in payload["results"]
            for error in result["erros"]
            if error["regra"] == "DB03"
        )
        for kind in ("Tabela", "constraint PK", "sequence"):
            self.assertIn(kind, all_messages)

        # O parecer sobre legado não altera a detecção do auditor em nenhum modo.
        colunas = ["c" * n for n in (26, 27, 30, 31)]
        indices = ["i" * n for n in (30, 31)]
        campos = ",\n".join(f"    {nome} INTEGER" for nome in colunas)
        ddl = f"CREATE TABLE md_ts_item (\n{campos}\n);\n"
        ddl += "".join(f"CREATE INDEX {nome} ON md_ts_item ({colunas[0]});\n" for nome in indices)
        path = self.write("fronteiras.sql", ddl)
        for modo in ("adhoc", "pre_generate", "audit", "release_check"):
            with self.subTest(modo=modo):
                process, payload = self.run_auditor("banco", path, "--mode", modo)
                self.assertEqual(2, process.returncode)
                erros = [e for r in payload["results"] for e in r["erros"] if e["regra"] == "DB03"]
                self.assertCountEqual([nome for e in erros for nome in colunas + indices
                                       if f"'{nome}'" in e["mensagem"]], colunas[1:] + indices[1:])

    def test_db02_mesma_prova_no_dto_e_no_release(self):
        import audit
        dto = """<?php
class MdCorMapeamentoDTO extends InfraDTO {
    public function getStrNomeTabela() { return 'md_cor_map_unidade_exp'; }
    public function montar() {
        $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_NUM, 'IdExp', 'id_unidade_exp');
        $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_NUM, 'IdSol', 'id_unidade_solicitante');
        $this->configurarPK('IdExp', InfraDTO::$TIPO_PK_INFORMADO);
        $this->configurarPK('IdSol', InfraDTO::$TIPO_PK_INFORMADO);
        $this->configurarFK('IdExp', 'unidade', 'id_unidade');
        $this->configurarFK('IdSol', 'unidade sol', 'id_unidade');
        $this->configurarFK('IdSol', 'unidade outra', 'id_unidade');
    }
}"""
        script = """<?php
$objInfraMetaBD->adicionarChavePrimaria('md_cor_map_unidade_exp', 'pk_map', ['id_unidade_exp', 'id_unidade_solicitante']);
$objInfraMetaBD->adicionarChaveEstrangeira('fk_exp', 'md_cor_map_unidade_exp', ['id_unidade_exp'], 'unidade', ['id_unidade']);
$objInfraMetaBD->adicionarChaveEstrangeira('fk_sol', 'md_cor_map_unidade_exp', ['id_unidade_solicitante'], 'unidade', ['id_unidade']);
"""
        escopo = ("cor", "sei", "2.7")
        prova = dict(papeis={"id_unidade_exp": "unidade", "id_unidade_solicitante": "unidade"},
                     fonte="README do módulo, linhas 69 a 72. CorreiosIntegracao.php, linhas 897 a 909.",
                     termo="Mapeamento de unidades expedidoras e solicitantes",
                     efeito="O vínculo ativo habilita a solicitante a pedir expedição.",
                     nome="map_unidade_exp", correspondencia="map abrevia mapeamento e exp abrevia expedidora")
        for nome, conteudo in [("MdCorMapeamentoDTO.php", dto), ("sei_atualizar_versao_modulo_cor.php", script)]:
            path = self.write(nome, conteudo)
            provas = {(*escopo, "md_cor_map_unidade_exp"): prova}
            for alvo, classe in [(escopo, "conceitual"), (("cor", "sei", "3"), "pendente")]:
                res = audit.run_audit(str(path), escopo=alvo, provas=provas)[0][0]
                self.assertEqual(classe, res["db02"]["classe"], res["db02"])
                if classe == "conceitual":
                    self.assertFalse(any(x["regra"] == "DB02" for x in res["erros"] + res["avisos"]))

    def test_db02_papeis_independentes(self):
        import audit
        e = audit.Entity("md_abc_rel_a_b", ["teste.sql"])
        e.pk_colunas = ["id_a", "id_b"]
        e.fk_constraints = [dict(colunas=e.pk_colunas, tabela_ref="item")]
        self.assertEqual("fora", audit.classificar_db02(e)["classe"])
        e.pk_colunas = ["id"]
        e.fk_constraints = [dict(colunas=["id_a"], tabela_ref="a"), dict(colunas=["id_b"], tabela_ref="b")]
        self.assertEqual("fora", audit.classificar_db02(e)["classe"])
        escopo = ("abc", "sei", "1")
        prova = dict(papeis={"id_a": "a", "id_b": "b"}, fonte="Contrato §Vínculos")
        provas = {(*escopo, e.nome_tabela): prova}
        self.assertEqual("tradicional", audit.classificar_db02(e, escopo, provas)["classe"])
        prova["divergencia"] = True
        self.assertEqual("pendente", audit.classificar_db02(e, escopo, provas)["classe"])

    def test_db02_decisao_compartilhada(self):
        import audit
        escopo = ("abc", "sei", "1")
        papeis = {"id_usuario": "usuario", "id_sistema": "sistema"}
        prova = dict(papeis=papeis, termo="Administrador de sistema", efeito="Pode administrar o sistema",
                     nome="administrador_sis", correspondencia="sis abrevia sistema", fonte="Manual §Tabelas")
        for tabela, contexto, esperado in [
            ("md_abc_rel_usuario_sistema", {}, "tradicional"),
            ("md_abc_rel_sistema_usuario", {}, "tradicional"),
            ("md_abc_administrador_sis", prova, "conceitual"),
            ("md_abc_administrador_sistema", dict(prova, nome="administrador_sistema"), "conceitual"),
            ("md_abc_usuario_sistema", dict(papeis=papeis, simples="Apenas associa", fonte="Contrato §1"), "desvio"),
            ("md_abc_rel_usuario", dict(papeis=papeis, simples="Apenas associa", fonte="Contrato §1"), "desvio"),
            ("md_abc_foo_rel_bar", dict(papeis=papeis, simples="Apenas associa", fonte="Contrato §1"), "desvio"),
            ("md_abc_map_usuario", prova, "pendente"),
            *[("md_abc_administrador_sis", dict(prova, **{k: ""}), "pendente")
              for k in ("termo", "efeito", "correspondencia", "fonte")],
        ]:
            sql = f"""CREATE TABLE {tabela} (
 id_usuario INT, id_sistema INT,
 PRIMARY KEY (id_usuario, id_sistema),
 FOREIGN KEY (id_usuario) REFERENCES usuario(id_usuario),
 FOREIGN KEY (id_sistema) REFERENCES sistema(id_sistema)
);"""
            path = self.write("teste.sql", sql)
            for mode in ("adhoc", "audit", "pre_generate", "release_check"):
                with self.subTest(tabela=tabela, mode=mode, esperado=esperado):
                    res = audit.run_audit(str(path), mode=mode, escopo=escopo,
                                          provas={(*escopo, tabela): contexto})[0][0]
                    self.assertEqual(esperado, res["db02"]["classe"])
                    erros = [x["codigo"] for x in res["erros"]]
                    self.assertEqual(esperado == "desvio", "E002" in erros)
                    self.assertEqual(esperado == "pendente", any(x["codigo"] == "W009" for x in res["avisos"]))
                    if len(tabela) > 26:
                        self.assertIn("E003", erros)

    def test_database_composite_pk_exact_pk_related_column_and_evidence(self):
        invalid = """<?php
class MdTsItemDTO extends InfraDTO {
    public function getStrNomeTabela() { return 'md_ts_item'; }
    public function montar() {
        $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_NUM, 'IdA', 'id_md_ts_a');
        $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_NUM, 'IdB', 'id_md_ts_b');
        $this->configurarPK('IdA', InfraDTO::$TIPO_PK_INFORMADO);
        $this->configurarPK('IdB', InfraDTO::$TIPO_PK_INFORMADO);
        $this->configurarFK('IdA', 'md_ts_a', 'id_md_ts_a');
        $this->configurarFK('IdB', 'md_ts_b', 'id_md_ts_b');
        $this->adicionarAtributoTabelaRelacionada(InfraDTO::$PREFIXO_STR, 'NomeA', 'a.NomeInvalido', 'md_ts_a a');
    }
}
"""
        path = self.write("MdTsItemDTO.php", invalid)
        process, payload = self.run_auditor("banco", path)
        self.assertEqual(2, process.returncode)
        result = payload["results"][0]
        self.assertIn("DB08", {error["regra"] for error in result["erros"]})
        self.assertIn("W009", {issue["codigo"] for issue in result["avisos"]})
        for issue in payload["results"][0]["erros"] + payload["results"][0]["avisos"]:
            self.assertTrue(issue["arquivo"])
            self.assertIsInstance(issue["linha"], int)

        relation = self.write(
            "MdTsRelItemDTO.php",
            invalid.replace("MdTsItemDTO", "MdTsRelItemDTO")
            .replace("md_ts_item", "md_ts_rel_a_b")
            .replace("a.NomeInvalido", "a.nome"),
        )
        process, payload = self.run_auditor("banco", relation)
        rules = {error["regra"] for error in payload["results"][0]["erros"]}
        self.assertNotIn("DB02", rules)
        self.assertNotIn("DB04", rules)
        self.assertNotIn("DB08", rules)

        wrong_pk = self.write(
            "MdTsWrongPkDTO.php",
            """<?php
class MdTsWrongPkDTO extends InfraDTO {
    public function getStrNomeTabela() { return 'md_ts_item'; }
    public function montar() {
        $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_NUM, 'IdItem', 'id_md_ts_outro');
        $this->configurarPK('IdItem', InfraDTO::$TIPO_PK_NATIVA);
    }
}
""",
        )
        process, payload = self.run_auditor("banco", wrong_pk)
        self.assertEqual(2, process.returncode)
        self.assertIn("DB04", {error["regra"] for error in payload["results"][0]["erros"]})

    def test_database_db04_requires_generation_evidence_for_simple_pk(self):
        informed = """CREATE TABLE md_ts_item (
    codigo INTEGER,
    CONSTRAINT pk_md_ts_item PRIMARY KEY (codigo)
);"""
        path = self.write("informed.sql", informed)
        process, payload = self.run_auditor("banco", path)
        self.assertNotIn("DB04", {error["regra"] for error in payload["results"][0]["erros"]})

        generated = self.write("generated.sql", informed + "\nCREATE SEQUENCE seq_md_ts_item;")
        process, payload = self.run_auditor("banco", generated)
        self.assertEqual(2, process.returncode)
        self.assertIn("DB04", {error["regra"] for error in payload["results"][0]["erros"]})

        composite = self.write(
            "composite.sql",
            """CREATE TABLE md_ts_rel_a_b (
    id_md_ts_a INTEGER,
    id_md_ts_b INTEGER,
    CONSTRAINT pk_md_ts_rel_a_b PRIMARY KEY (id_md_ts_a, id_md_ts_b)
);
CREATE SEQUENCE seq_md_ts_rel_a_b;""",
        )
        process, payload = self.run_auditor("banco", composite)
        self.assertNotIn("DB04", {error["regra"] for error in payload["results"][0]["erros"]})

    def test_database_db05_checks_owner_reference_and_each_constraint_line(self):
        ddl = """CREATE TABLE md_ts_item (
    id_md_ts_item INTEGER,
    id_usuario INTEGER,
    id_grupo INTEGER,
    CONSTRAINT pk_md_ts_item PRIMARY KEY (id_md_ts_item),
    CONSTRAINT fk_md_ts_outra_coisa FOREIGN KEY (id_usuario) REFERENCES usuario (id_usuario),
    CONSTRAINT FK_MD_TS_ITEM_GRUPO FOREIGN KEY (id_grupo) REFERENCES grupo (id_grupo),
    CONSTRAINT fk_md_ts_item_usuario FOREIGN KEY (id_usuario) REFERENCES usuario (id_usuario)
);"""
        path = self.write("constraints.sql", ddl)
        process, payload = self.run_auditor("banco", path)
        self.assertEqual(2, process.returncode)
        issues = {
            next(name for name in ("fk_md_ts_outra_coisa", "FK_MD_TS_ITEM_GRUPO") if name in error["mensagem"]): error
            for error in payload["results"][0]["erros"]
            if error["regra"] == "DB05"
        }
        self.assertEqual(6, issues["fk_md_ts_outra_coisa"]["linha"])
        self.assertEqual(7, issues["FK_MD_TS_ITEM_GRUPO"]["linha"])
        self.assertNotIn("fk_md_ts_item_usuario", "\n".join(error["mensagem"] for error in issues.values()))

    def test_database_db05_validates_each_constraint_against_its_own_reference(self):
        ddl = """CREATE TABLE md_ts_item (
    id_md_ts_item INTEGER,
    id_usuario INTEGER,
    id_grupo INTEGER,
    CONSTRAINT pk_md_ts_item PRIMARY KEY (id_md_ts_item),
    CONSTRAINT fk_md_ts_item_usuario FOREIGN KEY (id_grupo) REFERENCES grupo (id_grupo),
    CONSTRAINT fk_md_ts_item_grupo FOREIGN KEY (id_usuario) REFERENCES usuario (id_usuario)
);"""
        path = self.write("swapped_constraints.sql", ddl)
        process, payload = self.run_auditor("banco", path)
        self.assertEqual(2, process.returncode)
        messages = "\n".join(error["mensagem"] for error in payload["results"][0]["erros"] if error["regra"] == "DB05")
        self.assertIn("fk_md_ts_item_usuario", messages)
        self.assertIn("fk_md_ts_item_grupo", messages)

    def test_database_db08_blocks_actual_text_type(self):
        ddl = """CREATE TABLE md_ts_item (
    id_md_ts_item INTEGER,
    str_conteudo TEXT,
    CONSTRAINT pk_md_ts_item PRIMARY KEY (id_md_ts_item)
);"""
        path = self.write("text.sql", ddl)
        process, payload = self.run_auditor("banco", path)
        self.assertEqual(2, process.returncode)
        issue = next(error for error in payload["results"][0]["erros"] if error["regra"] == "DB08")
        self.assertIn("text", issue["mensagem"])
        self.assertEqual(3, issue["linha"])

        literal = self.write(
            "text_literal.sql",
            """CREATE TABLE md_ts_item (
    id_md_ts_item INTEGER,
    str_conteudo VARCHAR(20) DEFAULT 'text',
    CONSTRAINT pk_md_ts_item PRIMARY KEY (id_md_ts_item)
);""",
        )
        process, payload = self.run_auditor("banco", literal)
        self.assertNotIn("DB08", {error["regra"] for error in payload["results"][0]["erros"]})

    def test_db09_references_na_coluna_preserva_linhas_e_ignora_texto(self):
        ddl = """CREATE TABLE md_ts_filha (
    a INT REFERENCES pai(id),
    b INT REFERENCES pai(id),
    c VARCHAR(50) DEFAULT 'REFERENCES pai(id)',
    d INT /* REFERENCES pai(id) */
);
ALTER TABLE md_ts_filha ADD COLUMN e INT CONSTRAINT fk_md_ts_filha_pai REFERENCES pai(id);
"""
        for indice, linhas in [("", [2, 3, 7]), ("CREATE INDEX fk_md_ts_filha_pai ON md_ts_filha(e);", [2, 3])]:
            path = self.write("referencias.sql", ddl + indice)
            _, payload = self.run_auditor("banco", path)
            avisos = [a for a in payload["results"][0]["avisos"] if a["regra"] == "DB09"]
            self.assertEqual(linhas, [a["linha"] for a in avisos])

    def test_database_documentation_uses_db_ids_for_modeling_rules(self):
        reference = (SKILLS / "sei-verificacao-banco-dados" / "references" / "padroes-manual-md.md").read_text(encoding="utf-8")
        self.assertNotRegex(reference, r"(?:###|\|)\s*R(?:1[0-5]|[1-9])\b")
        self.assertNotIn("R1-R15", reference)

        dto_checklist = (ROOT / ".agents" / "checklists" / "checklist-dto-infraphp-sei.md").read_text(encoding="utf-8")
        self.assertIn("DB01-DB15", dto_checklist)
        self.assertIsNone(re.search(r"`R(?:1[0-5]|[1-9])`", dto_checklist))

    def test_database_generated_identity_triggers_db04_and_db08(self):
        ddl = """CREATE TABLE md_ts_item (
    codigo INTEGER GENERATED ALWAYS AS IDENTITY,
    CONSTRAINT pk_md_ts_item PRIMARY KEY (codigo)
);"""
        path = self.write("identity.sql", ddl)
        process, payload = self.run_auditor("banco", path)
        self.assertEqual(2, process.returncode)
        rules = {error["regra"] for error in payload["results"][0]["erros"]}
        self.assertTrue({"DB04", "DB08"}.issubset(rules))
        self.assertTrue(any("identity" in error["mensagem"] for error in payload["results"][0]["erros"] if error["regra"] == "DB08"))

    def test_database_ignores_declared_temporary_table_and_accepts_isolated_bd(self):
        ddl = """
CREATE TEMPORARY TABLE md_ts_temporaria (coluna_invalida_com_nome_muito_longo INTEGER);
CREATE TABLE md_ts_item (
    id_md_ts_item INTEGER,
    CONSTRAINT pk_md_ts_item PRIMARY KEY (id_md_ts_item)
);
"""
        path = self.write("temporaria.sql", ddl)
        process, payload = self.run_auditor("banco", path)
        self.assertNotEqual(2, process.returncode, payload)
        self.assertEqual(["md_ts_item"], [result["entidade"] for result in payload["results"]])

        bd = self.write("bd/MdTsItemBD.php", "<?php class MdTsItemBD extends InfraBD {}")
        process, payload = self.run_auditor("banco", bd)
        self.assertEqual((2, []), (process.returncode, payload["results"]))
        self.write("dto/MdTsItemDTO.php", "<?php function getStrNomeTabela(){return 'md_ts_item';}")
        process, payload = self.run_auditor("banco", bd)
        self.assertNotEqual(2, process.returncode, payload)
        self.assertEqual("md_ts_item", payload["results"][0]["entidade"])

    def test_database_merges_dto_bd_and_reports_constraint_source(self):
        module = self.work / "modulo"
        dto = self.write(
            "modulo/dto/MdTsItemDTO.php",
            """<?php
class MdTsItemDTO extends InfraDTO {
    public function getStrNomeTabela() { return 'md_ts_item'; }
    public function montar() {
        $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_NUM, 'IdItem', 'id_md_ts_item');
        $this->configurarPK('IdItem', InfraDTO::$TIPO_PK_NATIVA);
    }
}
""",
        )
        bd = self.write(
            "modulo/bd/MdTsItemBD.php",
            """<?php
class MdTsItemBD extends InfraBD {
    private const FK = 'FK_MD_TS_ITEM_PARENT';
}
""",
        )
        process, payload = self.run_auditor("banco", module)
        self.assertEqual(2, process.returncode)
        self.assertEqual(1, len(payload["results"]))
        result = payload["results"][0]
        self.assertEqual({str(dto), str(bd)}, set(result["arquivos"]))
        issue = next(error for error in result["erros"] if error["regra"] == "DB05")
        self.assertEqual(str(bd), issue["arquivo"])
        self.assertEqual(3, issue["linha"])

    def test_database_parses_incremental_helpers_with_both_array_syntaxes(self):
        content = """<?php
$objInfraMetaBD->adicionarColuna('md_ts_item', 'str_nome', $objInfraMetaBD->tipoTextoVariavel(50), 'NULL');
$objInfraMetaBD->adicionarChavePrimaria('md_ts_item', 'pk_md_ts_item', array('id_md_ts_item'));
$objInfraMetaBD->criarIndice('md_ts_item', 'i01_md_ts_item', ['str_nome']);
"""
        path = self.write("sei_atualizar_versao_modulo_ts.php", content)
        process, payload = self.run_auditor("banco", path)
        self.assertNotEqual(2, process.returncode, payload)
        self.assertEqual("md_ts_item", payload["results"][0]["entidade"])

        incremental = self.write(
            "incremental.sql",
            "ALTER TABLE md_ts_item ADD str_codigo VARCHAR(20);\nCREATE INDEX i01_md_ts_item ON md_ts_item (str_codigo);",
        )
        process, payload = self.run_auditor("banco", incremental)
        self.assertNotEqual(2, process.returncode, payload)
        self.assertEqual("md_ts_item", payload["results"][0]["entidade"])

    def test_database_parses_simple_multiple_and_sequence_only_ddl(self):
        ddl = """
CREATE TABLE md_ts_item (
    id_md_ts_item INTEGER,
    str_nome VARCHAR(20),
    CONSTRAINT pk_md_ts_item PRIMARY KEY (id_md_ts_item)
);
CREATE TABLE md_ts_grupo (
    id_md_ts_grupo INTEGER,
    CONSTRAINT pk_md_ts_grupo PRIMARY KEY (id_md_ts_grupo)
);
"""
        path = self.write("modelo.sql", ddl)
        process, payload = self.run_auditor("banco", path)
        self.assertNotEqual(2, process.returncode, payload)
        self.assertEqual(2, len(payload["results"]))

        sequence = self.write("sequence.sql", "CREATE SEQUENCE seq_md_ts_item;")
        process, payload = self.run_auditor("banco", sequence)
        self.assertNotEqual(2, process.returncode, payload)
        self.assertEqual(1, len(payload["results"]))

    def test_database_db01_ignores_core_seq_tarefa_and_keeps_module_sequences(self):
        """A seq_tarefa e da tabela tarefa do core: o modulo a recria pelo K8, e o DB01 segue valendo para a sequence do modulo."""
        recriacoes = {
            "k8": "BancoSEI::getInstance()->executarSql('drop table seq_tarefa');\n"
                  "BancoSEI::getInstance()->criarSequencialNativa('seq_tarefa', $numProximo);\n",
            "sql_proprio": "BancoSEI::getInstance()->executarSql('drop sequence seq_tarefa');\n"
                           "BancoSEI::getInstance()->executarSql('CREATE SEQUENCE seq_tarefa START WITH ' . $numProximo . ' INCREMENT BY 1 NOCACHE NOCYCLE');\n",
        }
        for nome, recriacao in recriacoes.items():
            with self.subTest(nome):
                path = self.write(
                    f"{nome}/sei_atualizar_versao_modulo_ts.php",
                    "<?php\n" + recriacao + "BancoSEI::getInstance()->criarSequencialNativa('seq_md_ts_item', 1);\n",
                )
                process, payload = self.run_auditor("banco", path)
                self.assertEqual(["md_ts_item"], [result["entidade"] for result in payload["results"]], payload)

        sem_prefixo = self.write(
            "sem_prefixo/sei_atualizar_versao_modulo_ts.php",
            "<?php\nBancoSEI::getInstance()->criarSequencialNativa('seq_ts_item', 1);\n",
        )
        process, payload = self.run_auditor("banco", sem_prefixo)
        self.assertEqual(2, process.returncode)
        self.assertIn("E001", self.codes(payload))

    def test_database_db16_blocks_montar_dto_and_accepts_montar(self):
        invalido = self.write(
            "MdTsMontarErradoDTO.php",
            """<?php
/**
 * @table Item de teste
 * @column id_md_ts_item Identificador do item
 */
class MdTsMontarErradoDTO extends InfraDTO {
    public function getStrNomeTabela() { return 'md_ts_item'; }
    public function montarDTO() {
        $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_NUM, 'IdItem', 'id_md_ts_item');
        $this->configurarPK('IdItem', InfraDTO::$TIPO_PK_NATIVA);
    }
}
""",
        )
        process, payload = self.run_auditor("banco", invalido)
        self.assertEqual(2, process.returncode)
        self.assertEqual("BLOCK", payload["verdict"])
        erros = [e for e in payload["results"][0]["erros"] if e["codigo"] == "E009"]
        self.assertEqual(1, len(erros))
        self.assertEqual("DB16", erros[0]["regra"])
        self.assertEqual(8, erros[0]["linha"])

        valido = self.write(
            "MdTsMontarCertoDTO.php",
            """<?php
/**
 * @table Item de teste
 * @column id_md_ts_item Identificador do item
 */
class MdTsMontarCertoDTO extends InfraDTO {
    public function getStrNomeTabela() { return 'md_ts_item'; }
    public function montar() {
        $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_NUM, 'IdItem', 'id_md_ts_item');
        $this->configurarPK('IdItem', InfraDTO::$TIPO_PK_NATIVA);
    }
}
""",
        )
        process, payload = self.run_auditor("banco", valido)
        self.assertNotIn("E009", self.codes(payload))
        self.assertNotIn("DB16", {e["regra"] for r in payload["results"] for e in r["erros"]})

        comentado = self.write(
            "MdTsMontarComentadoDTO.php",
            """<?php
/**
 * @table Item de teste
 * @column id_md_ts_item Identificador do item
 */
class MdTsMontarComentadoDTO extends InfraDTO {
    public function getStrNomeTabela() { return 'md_ts_item'; }
    // Evitar public function montarDTO() neste DTO.
    public function montar() {
        $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_NUM, 'IdItem', 'id_md_ts_item');
        $this->configurarPK('IdItem', InfraDTO::$TIPO_PK_NATIVA);
    }
}
""",
        )
        process, payload = self.run_auditor("banco", comentado)
        self.assertNotIn("E009", self.codes(payload))

    def test_database_db10_validates_golden_rule_overrides_mysql_and_infra_sequencia(self):
        # 1) Tabela de modulo + sequence correta seq_<tabela_funcional>: sem W002.
        correto = self.write(
            "db10_ok/sei_atualizar_versao_modulo_ts.php",
            """<?php
CREATE TABLE md_ts_item (
    id_md_ts_item INTEGER,
    CONSTRAINT pk_md_ts_item PRIMARY KEY (id_md_ts_item)
);
BancoSEI::getInstance()->criarSequencialNativa('seq_md_ts_item', 1);
""",
        )
        _, payload = self.run_auditor("banco", correto)
        self.assertNotIn("W002", self.codes(payload, "avisos"), payload)

        # 2) Tabela legada sem md_ + seq_<tabela_funcional>: erro E001 (DB01), sem W002 (DB10).
        legada = self.write(
            "db10_legada/modelo.sql",
            """CREATE TABLE legada_item (
    id_legada_item INTEGER,
    CONSTRAINT pk_legada_item PRIMARY KEY (id_legada_item)
);
CREATE SEQUENCE seq_legada_item;
""",
        )
        _, payload = self.run_auditor("banco", legada)
        self.assertIn("E001", self.codes(payload))
        self.assertNotIn("W002", self.codes(payload, "avisos"), payload)

        # 3) Prefixo invertido ou incorreto (mesmo com constraint_pk valida): W002 com remedio novo.
        for nome, seq in (("invertido", "md_ts_seq_item"), ("prefixo_errado", "sequence_md_ts_item")):
            with self.subTest(nome=nome):
                path = self.write(
                    f"db10_{nome}/sei_atualizar_versao_modulo_ts.php",
                    f"""<?php
CREATE TABLE md_ts_item (
    id_md_ts_item INTEGER,
    CONSTRAINT pk_md_ts_item PRIMARY KEY (id_md_ts_item)
);
BancoSEI::getInstance()->criarSequencialNativa('{seq}', 1);
""",
                )
                _, payload = self.run_auditor("banco", path)
                avisos = [a for r in payload["results"] for a in r["avisos"] if a["codigo"] == "W002"]
                self.assertTrue(avisos, payload)
                self.assertIn("seq_<tabela_funcional>", avisos[0]["remedio"])
                self.assertNotIn("sem prefixo md_", avisos[0]["remedio"])

        # 4) Entidade fantasma / omissao do prefixo da tabela funcional (D2).
        for nome, seq in (("sem_md", "seq_pedido"), ("abreviada_sem_override", "seq_md_ts_ped")):
            with self.subTest(nome=nome):
                path = self.write(
                    f"db10_fantasma_{nome}/sei_atualizar_versao_modulo_ts.php",
                    f"""<?php
CREATE TABLE md_ts_pedido (
    id_md_ts_pedido INTEGER,
    CONSTRAINT pk_md_ts_pedido PRIMARY KEY (id_md_ts_pedido)
);
BancoSEI::getInstance()->criarSequencialNativa('{seq}', 1);
""",
                )
                _, payload = self.run_auditor("banco", path)
                avisos = [a for r in payload["results"] for a in r["avisos"] if a["codigo"] == "W002"]
                self.assertTrue(avisos, payload)

        # 5) Override valido seq_md_* no DTO + script via lista separada por virgula (D2).
        dto_ok = self.write(
            "db10_ov_ok/MdTsEntidadeNomeLongoDTO.php",
            """<?php
/**
 * @table Entidade com nome longo
 * @column id_md_ts_entidade_nome_longo Identificador
 */
class MdTsEntidadeNomeLongoDTO extends InfraDTO {
    public function getStrNomeTabela() { return 'md_ts_entidade_nome_longo'; }
    public function getStrNomeSequenciaNativa() { return 'seq_md_ts_ent_longa'; }
    public function montar() {
        $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_NUM, 'IdEnt', 'id_md_ts_entidade_nome_longo');
        $this->configurarPK('IdEnt', InfraDTO::$TIPO_PK_NATIVA);
    }
}
""",
        )
        script_ok = self.write(
            "db10_ov_ok/sei_atualizar_versao_modulo_ts.php",
            """<?php
CREATE TABLE md_ts_entidade_nome_longo (
    id_md_ts_entidade_nome_longo INTEGER,
    CONSTRAINT pk_md_ts_ent_longo PRIMARY KEY (id_md_ts_entidade_nome_longo)
);
BancoSEI::getInstance()->criarSequencialNativa('seq_md_ts_ent_longa', 1);
""",
        )
        _, payload = self.run_auditor("banco", f"{dto_ok},{script_ok}")
        self.assertNotIn("W002", self.codes(payload, "avisos"), payload)
        self.assertEqual(["md_ts_entidade_nome_longo"], [r["entidade"] for r in payload["results"]])

        # 6) Override com prefixo invertido continua gerando W002.
        dto_inv = self.write(
            "db10_ov_inv/MdTsBlocoDTO.php",
            """<?php
/**
 * @table Bloco
 * @column id_md_ts_bloco Identificador
 */
class MdTsBlocoDTO extends InfraDTO {
    public function getStrNomeTabela() { return 'md_ts_bloco'; }
    public function getStrNomeSequenciaNativa() { return 'md_ts_seq_bloco'; }
    public function montar() {
        $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_NUM, 'IdBloco', 'id_md_ts_bloco');
        $this->configurarPK('IdBloco', InfraDTO::$TIPO_PK_NATIVA);
    }
}
""",
        )
        script_inv = self.write(
            "db10_ov_inv/sei_atualizar_versao_modulo_ts.php",
            """<?php
CREATE TABLE md_ts_bloco (
    id_md_ts_bloco INTEGER,
    CONSTRAINT pk_md_ts_bloco PRIMARY KEY (id_md_ts_bloco)
);
BancoSEI::getInstance()->criarSequencialNativa('md_ts_seq_bloco', 1);
""",
        )
        _, payload = self.run_auditor("banco", f"{dto_inv},{script_inv}")
        self.assertIn("W002", self.codes(payload, "avisos"), payload)

        # 7) CREATE TABLE seq_* (MySQL/SQL Server) (D3).
        mysql_ok = self.write(
            "db10_mysql_ok/modelo.sql",
            """CREATE TABLE md_ts_item (
    id_md_ts_item INTEGER,
    CONSTRAINT pk_md_ts_item PRIMARY KEY (id_md_ts_item)
);
CREATE TABLE seq_md_ts_item (id int not null primary key AUTO_INCREMENT, campo char(1) null);
CREATE TABLE seq_tarefa (id int not null primary key AUTO_INCREMENT, campo char(1) null);
""",
        )
        _, payload = self.run_auditor("banco", mysql_ok)
        self.assertNotIn("E001", self.codes(payload), payload)
        self.assertNotIn("E004", self.codes(payload), payload)
        self.assertNotIn("W002", self.codes(payload, "avisos"), payload)
        self.assertEqual(["md_ts_item"], [r["entidade"] for r in payload["results"]])

        mysql_bad = self.write(
            "db10_mysql_bad/modelo.sql",
            """CREATE TABLE md_ts_item (
    id_md_ts_item INTEGER,
    CONSTRAINT pk_md_ts_item PRIMARY KEY (id_md_ts_item)
);
CREATE TABLE seq_item (id int not null primary key AUTO_INCREMENT, campo char(1) null);
""",
        )
        _, payload = self.run_auditor("banco", mysql_bad)
        self.assertNotIn("E001", self.codes(payload), payload)
        self.assertIn("W002", self.codes(payload, "avisos"), payload)

        # 8) InfraSequencia em *BD.php sem sequencias_encontradas nao gera W002 falso positivo.
        bd_dto = self.write(
            "db10_infraseq/dto/MdTsItemDTO.php",
            """<?php
/**
 * @table Item de teste
 * @column id_md_ts_item Identificador
 */
class MdTsItemDTO extends InfraDTO {
    public function getStrNomeTabela() { return 'md_ts_item'; }
    public function montar() {
        $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_NUM, 'IdItem', 'id_md_ts_item');
        $this->configurarPK('IdItem', InfraDTO::$TIPO_PK_SEQUENCIAL);
    }
}
""",
        )
        self.write(
            "db10_infraseq/bd/MdTsItemBD.php",
            """<?php
class MdTsItemBD extends InfraBD {
    public function __construct(InfraIBanco $objInfraIBanco) {
        parent::__construct($objInfraIBanco);
        // InfraSequencia utilizada pelo TIPO_PK_SEQUENCIAL.
    }
}
""",
        )
        _, payload = self.run_auditor("banco", bd_dto.parent.parent)
        self.assertNotIn("W002", self.codes(payload, "avisos"), payload)

    def test_database_db15_accepts_digits_and_warns_prepositions(self):
        ddl_ok = """CREATE TABLE md_ts_item_2 (
    id_md_ts_item_2 INTEGER,
    CONSTRAINT pk_md_ts_item_2 PRIMARY KEY (id_md_ts_item_2)
);"""
        path_ok = self.write("db15_digits.sql", ddl_ok)
        _, payload_ok = self.run_auditor("banco", path_ok)
        self.assertNotIn("W007", self.codes(payload_ok, "avisos"), payload_ok)

        ddl_prep = """CREATE TABLE md_ts_data_de_vencimento (
    id_md_ts_data_de_vencimento INTEGER,
    CONSTRAINT pk_md_ts_data_de_vencimento PRIMARY KEY (id_md_ts_data_de_vencimento)
);"""
        path_prep = self.write("db15_prep.sql", ddl_prep)
        _, payload_prep = self.run_auditor("banco", path_prep)
        self.assertNotIn("E001", self.codes(payload_prep), payload_prep)
        self.assertIn("W007", self.codes(payload_prep, "avisos"), payload_prep)

    def test_database_db10_phantom_variable_case_and_d2_edge_cases(self):
        # Bug 1a: sequence invalida de 27 chars gera apenas W002 (sem E001, sem E003 de 26 chars e sem esperado absurdo).
        seq_27 = self.write(
            "db10_27/sei_atualizar_versao_modulo_ts.php",
            """<?php
CREATE TABLE md_ts_item (
    id_md_ts_item INTEGER,
    CONSTRAINT pk_md_ts_item PRIMARY KEY (id_md_ts_item)
);
BancoSEI::getInstance()->criarSequencialNativa('md_assin_avc_seq_assinatura', 1);
""",
        )
        _, payload = self.run_auditor("banco", seq_27)
        self.assertNotIn("E001", self.codes(payload), payload)
        self.assertNotIn("E003", self.codes(payload), payload)
        avisos = [a for r in payload["results"] for a in r["avisos"] if a["codigo"] == "W002"]
        self.assertTrue(avisos, payload)
        self.assertNotIn("seq_md_assin_avc_seq_assinatura", avisos[0]["mensagem"])

        # Bug 1a (limite 30): sequence de 31 chars gera E003 (limite 30 de sequence).
        seq_31 = self.write(
            "db10_31/sei_atualizar_versao_modulo_ts.php",
            """<?php
CREATE TABLE md_ts_item (
    id_md_ts_item INTEGER,
    CONSTRAINT pk_md_ts_item PRIMARY KEY (id_md_ts_item)
);
BancoSEI::getInstance()->criarSequencialNativa('md_ts_seq_nome_com_31_caracter_', 1);
""",
        )
        _, payload = self.run_auditor("banco", seq_31)
        self.assertIn("E003", self.codes(payload), payload)
        self.assertNotIn("E001", self.codes(payload), payload)

        # Bug 1b: variavel PHP em criarSequencialNativa($strNomeSequence, 1) e ignorada.
        var_seq = self.write(
            "db10_var/sei_atualizar_versao_modulo_ts.php",
            """<?php
CREATE TABLE md_ts_item (
    id_md_ts_item INTEGER,
    CONSTRAINT pk_md_ts_item PRIMARY KEY (id_md_ts_item)
);
BancoSEI::getInstance()->criarSequencialNativa($strNomeSequence, 1);
""",
        )
        _, payload = self.run_auditor("banco", var_seq)
        self.assertEqual(["md_ts_item"], [r["entidade"] for r in payload["results"]], payload)
        self.assertNotIn("E001", self.codes(payload), payload)
        self.assertNotIn("W002", self.codes(payload, "avisos"), payload)

        # Bug 1c: SEQ_ em maiusculas associa a tabela existente e gera apenas W002 (sem E001).
        upper_seq = self.write(
            "db10_upper/sei_atualizar_versao_modulo_ts.php",
            """<?php
CREATE TABLE md_ts_item (
    id_md_ts_item INTEGER,
    CONSTRAINT pk_md_ts_item PRIMARY KEY (id_md_ts_item)
);
BancoSEI::getInstance()->criarSequencialNativa('SEQ_md_ts_item', 1);
""",
        )
        _, payload = self.run_auditor("banco", upper_seq)
        self.assertEqual(["md_ts_item"], [r["entidade"] for r in payload["results"]], payload)
        self.assertNotIn("E001", self.codes(payload), payload)
        self.assertIn("W002", self.codes(payload, "avisos"), payload)

        # Bug 2a: com override no DTO, criar a sequence padrao (nao o override) deve gerar W002.
        dto_ov = self.write(
            "db10_ov_mismatch/MdTsEntidadeNomeLongoDTO.php",
            """<?php
/**
 * @table Entidade longa
 * @column id_md_ts_entidade_nome_longo Identificador
 */
class MdTsEntidadeNomeLongoDTO extends InfraDTO {
    public function getStrNomeTabela() { return 'md_ts_entidade_nome_longo'; }
    public function getStrNomeSequenciaNativa() { return 'seq_md_ts_ent_longa'; }
    public function montar() {
        $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_NUM, 'IdEnt', 'id_md_ts_entidade_nome_longo');
        $this->configurarPK('IdEnt', InfraDTO::$TIPO_PK_NATIVA);
    }
}
""",
        )
        script_ov = self.write(
            "db10_ov_mismatch/sei_atualizar_versao_modulo_ts.php",
            """<?php
CREATE TABLE md_ts_entidade_nome_longo (
    id_md_ts_entidade_nome_longo INTEGER,
    CONSTRAINT pk_md_ts_ent_longo PRIMARY KEY (id_md_ts_entidade_nome_longo)
);
BancoSEI::getInstance()->criarSequencialNativa('seq_md_ts_entidade_nome_longo', 1);
""",
        )
        _, payload = self.run_auditor("banco", f"{dto_ov},{script_ov}")
        self.assertIn("W002", self.codes(payload, "avisos"), payload)

        # Bug 2b: script incremental com ALTER/adicionarColuna em md_ts_b + seq_md_ts_b nao gera W002 orfa.
        inc_script = self.write(
            "db10_inc/sei_atualizar_versao_modulo_ts.php",
            """<?php
CREATE TABLE md_ts_a (
    id_md_ts_a INTEGER,
    CONSTRAINT pk_md_ts_a PRIMARY KEY (id_md_ts_a)
);
$objInfraMetaBD->adicionarColuna('md_ts_b', 'id_md_ts_b', 'integer', 'not null');
BancoSEI::getInstance()->criarSequencialNativa('seq_md_ts_b', 1);
""",
        )
        _, payload = self.run_auditor("banco", inc_script)
        self.assertNotIn("W002", self.codes(payload, "avisos"), payload)

        # Bug 2c: multiplos DTOs na mesma tabela preservam todos os overrides.
        dto_m1 = self.write(
            "db10_multi/MdTsMapADTO.php",
            """<?php
/**
 * @table Map A
 * @column id_md_ts_map Id
 */
class MdTsMapADTO extends InfraDTO {
    public function getStrNomeTabela() { return 'md_ts_map'; }
    public function getStrNomeSequenciaNativa() { return 'md_ts_seq_override_um_abcde'; }
    public function montar() {
        $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_NUM, 'Id', 'id_md_ts_map');
        $this->configurarPK('Id', InfraDTO::$TIPO_PK_NATIVA);
    }
}
""",
        )
        dto_m2 = self.write(
            "db10_multi/MdTsMapBDTO.php",
            """<?php
/**
 * @table Map B
 * @column id_md_ts_map Id
 */
class MdTsMapBDTO extends InfraDTO {
    public function getStrNomeTabela() { return 'md_ts_map'; }
    public function getStrNomeSequenciaNativa() { return 'md_ts_seq_override_dois_abc'; }
    public function montar() {
        $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_NUM, 'Id', 'id_md_ts_map');
        $this->configurarPK('Id', InfraDTO::$TIPO_PK_NATIVA);
    }
}
""",
        )
        script_m = self.write(
            "db10_multi/sei_atualizar_versao_modulo_ts.php",
            """<?php
BancoSEI::getInstance()->criarSequencialNativa('md_ts_seq_override_um_abcde', 1);
BancoSEI::getInstance()->criarSequencialNativa('md_ts_seq_override_dois_abc', 1);
""",
        )
        _, payload = self.run_auditor("banco", f"{dto_m1},{dto_m2},{script_m}")
        self.assertEqual(["md_ts_map"], [r["entidade"] for r in payload["results"]], payload)
        self.assertNotIn("E003", self.codes(payload), payload)
        self.assertNotIn("E001", self.codes(payload), payload)
        self.assertIn("W002", self.codes(payload, "avisos"), payload)

        # Bug 2d: override com comentario inline, comentario ao final e parenteses no return.
        for nome, ret_expr in (
            ("comment_before", "return /* oracle */ 'seq_md_ts_curta';"),
            ("comment_after", "return 'seq_md_ts_curta' /* oracle */;"),
            ("parens", "return('seq_md_ts_curta');"),
        ):
            with self.subTest(override_style=nome):
                d = self.write(
                    f"db10_ret_{nome}/MdTsLongaDTO.php",
                    f"""<?php
/**
 * @table Longa
 * @column id_md_ts_longa_tabela Id
 */
class MdTsLongaDTO extends InfraDTO {{
    public function getStrNomeTabela() {{ return 'md_ts_longa_tabela'; }}
    public function getStrNomeSequenciaNativa() {{ {ret_expr} }}
    public function montar() {{
        $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_NUM, 'Id', 'id_md_ts_longa_tabela');
        $this->configurarPK('Id', InfraDTO::$TIPO_PK_NATIVA);
    }}
}}
""",
                )
                s = self.write(
                    f"db10_ret_{nome}/sei_atualizar_versao_modulo_ts.php",
                    """<?php
BancoSEI::getInstance()->criarSequencialNativa('seq_md_ts_curta', 1);
""",
                )
                _, payload = self.run_auditor("banco", f"{d},{s}")
                self.assertEqual(["md_ts_longa_tabela"], [r["entidade"] for r in payload["results"]], payload)
                self.assertNotIn("W002", self.codes(payload, "avisos"), payload)

    def test_database_db16_attribute_ref_heredoc_and_non_persisted_dto(self):
        # Atributo PHP 8 na mesma linha nao deve apagar montarDTO().
        attr_dto = self.write(
            "db16_attr/MdTsAttrDTO.php",
            """<?php
class MdTsAttrDTO extends InfraDTO {
    public function getStrNomeTabela() { return 'md_ts_attr'; }
    #[ReturnTypeWillChange] public function montarDTO() {}
}
""",
        )
        _, payload = self.run_auditor("banco", attr_dto)
        self.assertIn("E009", self.codes(payload), payload)

        # Retorno por referencia function &montarDTO().
        ref_dto = self.write(
            "db16_ref/MdTsRefDTO.php",
            """<?php
class MdTsRefDTO extends InfraDTO {
    public function getStrNomeTabela() { return 'md_ts_ref'; }
    public function &montarDTO() {}
}
""",
        )
        _, payload = self.run_auditor("banco", ref_dto)
        self.assertIn("E009", self.codes(payload), payload)

        # Heredoc com texto montarDTO() nao gera falso positivo.
        here_dto = self.write(
            "db16_heredoc/MdTsHereDTO.php",
            """<?php
class MdTsHereDTO extends InfraDTO {
    public function getStrNomeTabela() { return 'md_ts_here'; }
    public function montar() {
        $sql = <<<SQL
function montarDTO() { }
SQL;
    }
}
""",
        )
        _, payload = self.run_auditor("banco", here_dto)
        self.assertNotIn("E009", self.codes(payload), payload)

        # DTO nao persistido (return null) com montarDTO() dispara E009 sem E001; com montar() continua ignorado.
        null_bad = self.write(
            "db16_null_bad/MdTsNullBadDTO.php",
            """<?php
class MdTsNullBadDTO extends InfraDTO {
    public function getStrNomeTabela() { return null; }
    public function montarDTO() {}
}
""",
        )
        _, payload = self.run_auditor("banco", null_bad)
        self.assertIn("E009", self.codes(payload), payload)
        self.assertNotIn("E001", self.codes(payload), payload)

        null_dir = null_bad.parent.parent / "db16_null_ok"
        self.write(
            "db16_null_ok/MdTsNullOkDTO.php",
            """<?php
class MdTsNullOkDTO extends InfraDTO {
    public function getStrNomeTabela() { return null; }
    public function montar() {}
}
""",
        )
        self.write(
            "db16_null_ok/MdTsValidoDTO.php",
            """<?php
/**
 * @table Valido
 * @column id_md_ts_valido Id
 */
class MdTsValidoDTO extends InfraDTO {
    public function getStrNomeTabela() { return 'md_ts_valido'; }
    public function montar() {
        $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_NUM, 'Id', 'id_md_ts_valido');
        $this->configurarPK('Id', InfraDTO::$TIPO_PK_NATIVA);
    }
}
""",
        )
        _, payload = self.run_auditor("banco", null_dir)
        self.assertEqual(["md_ts_valido"], [r["entidade"] for r in payload["results"]], payload)
        self.assertNotIn("E009", self.codes(payload), payload)


if __name__ == "__main__":
    unittest.main()
