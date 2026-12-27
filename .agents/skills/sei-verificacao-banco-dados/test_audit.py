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

    def test_revisao_nomes_e_contratos(self):
        import audit
        for sql, codigo in (
            ("CREATE INDEX i00_md_abc_item ON md_abc_item (codigo)", "W001"),
            ("CREATE INDEX i100_md_abc_item ON md_abc_item (codigo)", "W001"),
            ("CREATE TABLE md_abc_item (codigo int, CONSTRAINT ak_md_abc_item UNIQUE(codigo))", "W003"),
            ("CREATE TABLE md_abc_item (NOME varchar(40), data_de_emissao date)", "W007"),
            ("CREATE TABLE md_abc_item (id_md_abc_pedido int, CONSTRAINT fk_md_abc_item_md_abc_pedido FOREIGN KEY(id_md_abc_pedido) REFERENCES md_abc_pedido(id_md_abc_pedido))", "E005"),
            ("CREATE TABLE md_abc_item (id_pedido int, CONSTRAINT pk_md_abc_item PRIMARY KEY(id_pedido), CONSTRAINT fk_md_abc_item_pedido FOREIGN KEY(id_pedido) REFERENCES md_abc_pedido(id_md_abc_pedido))", "E004"),
        ):
            with self.subTest(sql=sql):
                erros, avisos = audit.validar_entity(audit.parse_ddl("item.sql", sql)[0])
                self.assertIn(codigo, {x["codigo"] for x in erros + avisos})
        for sql in ("CREATE TABLE md_abc_pais (codigo int)", "CREATE INDEX i99_md_abc_item ON md_abc_item(codigo)"):
            erros, avisos = audit.validar_entity(audit.parse_ddl("item.sql", sql)[0])
            self.assertFalse(erros + avisos)

    def test_revisao_dto_e_ddl_por_fonte(self):
        import audit
        fonte = """<?php
/** @table Pedidos */
class MdAbcPedidoDTO extends InfraDTO {
  public function getStrNomeTabela(){return 'md_abc_pedido';}
  public function montar(){
    $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_NUM,'Id','id_md_abc_pedido');
    $this->configurarPK('Id',InfraDTO::$TIPO_PK_SEQUENCIAL);
  }
}"""
        dto = self.write("MdAbcPedidoDTO.php", fonte)
        ddl = self.write("ddl.sql", "CREATE TABLE md_abc_pedido (id_md_abc_pedido int, valor bigint, CONSTRAINT pk_md_abc_pedido PRIMARY KEY(id_md_abc_pedido)); CREATE SEQUENCE seq_md_abc_pedido;")
        for pair in ((dto, ddl), (ddl, dto)):
            saida = audit.run_audit(",".join(map(str, pair)))[0][0]
            self.assertIn("W004", [a["codigo"] for a in saida["avisos"]])
            self.assertIn("E004", [e["codigo"] for e in saida["erros"]])
            self.assertNotIn("E008b", [e["codigo"] for e in saida["erros"]])
        for caso, codigo in ((fonte.split("public function montar")[0] + "}", "E009"),
                              (fonte.replace("configurarPK('Id'", "configurarPK('Outro'"), "E004")):
            erros, _ = audit.validar_entity(audit.parse_php_dto("DTO.php", caso))
            self.assertIn(codigo, [e["codigo"] for e in erros])
    def test_revisao_contrato_por_classe(self):
        import audit
        classe = """class MdAbcItemDTO extends InfraDTO {
            public function getStrNomeTabela(){return 'md_abc_item';}
            // public function montar() {}
        }"""
        for prefixo in ("class Auxiliar {public function montar(){}}", "abstract class Base extends InfraDTO {}"):
            entidade = audit.parse_php_dto("ItemDTO.php", "<?php " + prefixo + classe)
            self.assertIn("E009", [e["codigo"] for e in audit.validar_entity(entidade)[0]])
        arquivo = self.write("DuasDTO.php", "<?php " + classe.replace(" // public", " public") +
                             classe.replace("MdAbcItemDTO", "MdAbcOutroDTO").replace("md_abc_item", "md_abc_outro"))
        resultados = audit.run_audit(str(arquivo))[0]
        self.assertEqual(["md_abc_outro"], [r["entidade"] for r in resultados if any(e["codigo"] == "E009" for e in r["erros"])])
        herdado = """abstract class Base extends InfraDTO {public function montar(){}}
        class MdAbcItemDTO extends Base {
            public function getStrNomeTabela(){return 'md_abc_item';}
        }"""
        entidade = audit.parse_php_dto("ItemDTO.php", "<?php " + herdado)
        self.assertNotIn("E009", [e["codigo"] for e in audit.validar_entity(entidade)[0]])
        for assinatura in ("function montar() {}", "public function montar /* comentario */ () : void {}"):
            entidade = audit.parse_php_dto("ItemDTO.php", "<?php " + classe.replace("// public function montar() {}", assinatura))
            self.assertNotIn("E009", [e["codigo"] for e in audit.validar_entity(entidade)[0]])

    def test_dto_sem_metodo_de_tabela(self):
        import audit
        arquivo = self.write("DuasDTO.php", """<?php
        class MdAbcIncompletoDTO extends InfraDTO {
            public function montar() {}
        }
        class MdAbcTransitorioDTO extends InfraDTO {
            public function getStrNomeTabela() { return null; }
            public function montar() {}
        }
        class MdAbcItemDTO extends InfraDTO {
            public function getStrNomeTabela() { return 'md_abc_item'; }
            public function montar() {}
        }
        """)
        resultados = audit.run_audit(str(arquivo))[0]
        erros = [(r["entidade"], e["mensagem"]) for r in resultados
                 for e in r["erros"] if e["codigo"] == "E009"]
        self.assertEqual(1, len(erros))
        self.assertEqual("MdAbcIncompletoDTO", erros[0][0])
        self.assertIn("getStrNomeTabela", erros[0][1])

    def test_dto_metodos_publicos_e_heranca(self):
        import audit
        fonte = """<?php
        abstract class Base extends InfraDTO {
            public function getStrNomeTabela() { return null; }
            public function montar() {}
        }
        class MdAbcHerdadoDTO extends Base {}
        class MdAbcPrivadoDTO extends InfraDTO {
            private function getStrNomeTabela() { return 'md_abc_item'; }
            public function montar() {}
        }
        class MdAbcProtegidoDTO extends InfraDTO {
            protected function getStrNomeTabela() { return null; }
            public function montar() {}
        }
        """
        entidades = audit.parse_php_dtos("DTO.php", fonte)
        erros = [e for entidade in entidades for e in audit.validar_entity(entidade)[0] if e["codigo"] == "E009"]
        self.assertEqual([8, 12], [e["linha"] for e in erros])
        self.assertTrue(all("getStrNomeTabela" in e["mensagem"] for e in erros))

    def test_evidencia_de_trait_e_restricoes_sem_nome(self):
        import audit
        fonte = """<?php
        trait Auxiliar { public function ajudar() {} }
        class MdAbcItemDTO extends InfraDTO {
            use Auxiliar;
            public function getStrNomeTabela() { return 'md_abc_item'; }
        }"""
        entidade = audit.parse_php_dto("ItemDTO.php", fonte)
        erros, avisos = audit.validar_entity(entidade)
        self.assertFalse(erros)
        self.assertEqual([("W010", 3)], [(a["codigo"], a["linha"]) for a in avisos if a["regra"] == "DB16"])

        for sql, regra in (
            ("CREATE TABLE md_abc_item (codigo integer UNIQUE)", "DB11"),
            ("CREATE TABLE md_abc_item (codigo integer, UNIQUE (codigo))", "DB11"),
            ("CREATE TABLE md_abc_item (codigo integer, FOREIGN KEY (codigo) REFERENCES md_abc_pedido (id))", "DB05"),
        ):
            with self.subTest(sql=sql):
                entidade = audit.parse_ddl("item.sql", sql)[0]
                erros, avisos = audit.validar_entity(entidade)
                self.assertTrue(any(e["regra"] == regra for e in erros + avisos))

    def test_sigla_legada_nao_bloqueia_formato(self):
        import audit
        entidade = audit.parse_ddl("item.sql", "CREATE TABLE md_pesq_parametro (nome varchar(10))")[0]
        erros, avisos = audit.validar_entity(entidade)
        self.assertFalse(erros)
        self.assertEqual(["DB01"], [a["regra"] for a in avisos])
        self.assertIn("legad", avisos[0]["mensagem"].lower())
        self.assertEqual("WARN", audit.run_audit("CREATE TABLE md_pesq_item (nome int)", "sql")[2])

    def test_db16_contrato_de_classe_e_parametros(self):
        import audit
        modelo = """<?php
class MdAbcItemDTO extends \\InfraDTO implements A, \\B {
    public function getStrNomeTabela() { return 'md_abc_item'; }
    public function montar() {}
}"""
        for trecho, troca, linhas in (
            ("montar()", "montar($a, $b = null)", [4]),
            ("montar()", "montar($a, ...$outros)", [4]),
            ("getStrNomeTabela()", "getStrNomeTabela($a, $b = 1)", [3]),
            ("public function montar", "static public function montar", [4]),
            ("public function montar() {}", "", [2]),
            ("extends \\InfraDTO ", "", [2]),
            ("montar()", "montar($a = [1, 2], ...$outros)", []),
        ):
            with self.subTest(troca=troca, trecho=trecho):
                dto = audit.parse_php_dto("ItemDTO.php", modelo.replace(trecho, troca))
                self.assertIsNotNone(dto)
                erros, _ = audit.validar_entity(dto)
                self.assertEqual(linhas, [e["linha"] for e in erros if e["codigo"] == "E009"])

        fragmento = "function getStrNomeTabela() {return 'md_abc_item';}"
        self.assertFalse(audit.validar_entity(audit.parse_php_dto("ItemDTO.php", fragmento))[0])
        self.assertIsNone(audit.parse_php_dto("ItemDTO.php", modelo.replace("'md_abc_item'", "null")))

    def test_db06_sin_ativo_antes_de_configurar_exclusao(self):
        import audit
        inicio = """<?php class MdAbcItemDTO extends InfraDTO {
    public function getStrNomeTabela() {return 'md_abc_item';}
    public function montar() {
"""
        atributo = "$this->adicionarAtributoTabela(InfraDTO::$PREFIXO_STR, 'SinAtivo', 'sin_ativo');\n"
        for chamada in ("$this->configurarExclusaoLogica();\n", "$this->configurarExclusaoLogica('SinAtivo', 'N');\n"):
            for ordem, linhas in ((atributo + chamada, []), (chamada + atributo, [4])):
                with self.subTest(ordem=ordem):
                    dto = audit.parse_php_dto("ItemDTO.php", inicio + ordem + "}}")
                    self.assertEqual(linhas, [e["linha"] for e in audit.validar_entity(dto)[0] if e["regra"] == "DB06"])

    def test_db12_tipo_php_preserva_caminho_e_rejeita_tags_vazias(self):
        fonte = """<?php
/**
 * @table
 * @column nome
 * Outra anotação
 */
class MdAbcItemDTO extends InfraDTO {
    public function getStrNomeTabela() {return 'md_abc_item';}
    public function montar() {
        $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_STR, 'Nome', 'nome');
    }
}"""
        arquivo = self.write("ItemDTO.php", fonte)
        processo, saida = self.run_auditor("banco", arquivo, "--type", "php")
        self.assertEqual(1, processo.returncode)
        aviso, = saida["results"][0]["avisos"]
        self.assertEqual(("W004", str(arquivo), 8), (aviso["codigo"], aviso["arquivo"], aviso["linha"]))
        for texto in ("@table", "nome", "DTO"):
            self.assertIn(texto, aviso["mensagem"])

    def test_db12_comment_fisico_explicito_independe_do_docblock(self):
        import audit
        dto = self.write("ItemDTO.php", """<?php
/** @table Itens
 * @column codigo Identificador
 */
class MdAbcItemDTO extends InfraDTO {
    public function getStrNomeTabela() {return 'md_abc_item';}
    public function montar() {
        $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_NUM, 'Codigo', 'codigo');
    }
}""")
        for sql, linhas in (
            ("CREATE TABLE md_abc_item (codigo INT);", []),
            ("ALTER TABLE md_abc_item ADD COLUMN outro INT;", []),
            ("CREATE TABLE md_abc_item (\ncodigo INT COMMENT ' ')\nCOMMENT='';", [2, 3]),
            ("ALTER TABLE md_abc_item COMMENT = '';", [1]),
            ("COMMENT ON TABLE md_abc_item IS NULL;\nCOMMENT ON COLUMN md_abc_item.codigo IS '';", [1, 2]),
            ("COMMENT ON TABLE md_abc_item IS 'Itens';\nCOMMENT ON COLUMN md_abc_item.codigo IS 'Código';", []),
        ):
            with self.subTest(sql=sql):
                ddl = self.write("item.sql", sql)
                resultado, = audit.run_audit(f"{dto},{ddl}")[0]
                avisos = [a for a in resultado["avisos"] if a["regra"] == "DB12"]
                self.assertEqual(linhas, [a["linha"] for a in avisos])
                for aviso in avisos:
                    self.assertEqual(str(ddl), aviso["arquivo"])
                    self.assertIn("comment", aviso["mensagem"].lower())

    def test_release_comentado_nao_comprova_estrutura(self):
        import audit
        fonte = """<?php
// $b->criarSequencialNativa('seq_md_abc_item', 1);
# $m->adicionarColuna('md_abc_item', 'ignorada', 'integer', 'null');
/* $m->adicionarChavePrimaria('md_abc_item', 'pk_md_abc_item', ['codigo']);
   $b->executarSql('CREATE TABLE md_abc_falsa (id INT)'); */
// $m->criarIndice('md_abc_item', 'fk_md_abc_item_pai', ['id_pai']);
// $b->executarSql('CREATE INDEX fk_md_abc_item_pai ON md_abc_item (id_pai)');
$b->executarSql("CREATE TABLE md_abc_item (url varchar(90) DEFAULT 'https://exemplo/#abc',
    id_pai INT CONSTRAINT fk_md_abc_item_pai REFERENCES pai(id))");
"""
        entidade, = audit.parse_php_release_script("release.php", fonte)
        self.assertEqual(["url", "id_pai"], [c["nome"] for c in entidade.colunas])
        self.assertFalse(entidade.tem_sequence or entidade.ddl_pks or entidade.indices)
        self.assertEqual([9], [a["linha"] for a in audit.validar_entity(entidade)[1] if a["regra"] == "DB09"])

    def test_db08_tipo_numero_grande_concatenado_e_identity_da_sequencia(self):
        import audit
        ddl = """<?php
$b->executarSql('CREATE TABLE md_abc_item (id_md_abc_item ' . $m->tipoNumeroGrande() . ' NOT NULL,
    CONSTRAINT pk_md_abc_item PRIMARY KEY(id_md_abc_item))');
$b->criarSequencialNativa('seq_md_abc_item', 42);
"""
        partes = ddl.replace("(id_md_abc_item '", "(' .\n    'id_md_abc_item '").replace(",\n    CONSTRAINT", ", ' .\n    'CONSTRAINT")
        for script in (ddl, partes):
            for arg, esperado in (("42", ["E008b"]), ("42, true", [])):
                with self.subTest(arg=arg, script=script):
                    resultado = audit.run_audit(script.replace("42", arg), "php")[0][0]
                    self.assertEqual(esperado, [e["codigo"] for e in resultado["erros"]])
        sql = "CREATE TABLE seq_md_abc_item (id bigint identity(42,1), campo char(1) null)"
        self.assertEqual("PASS", audit.run_audit(sql, "sql")[2])
        self.assertEqual("BLOCK", audit.run_audit(sql.replace("seq_md_", "md_"), "sql")[2])

    def test_db08_numeric_exige_precisao_e_escala(self):
        import audit
        for tipo, erros in (("numeric", [2]), ("NUMERIC(12)", [2]), ("numeric (12, 0)", []), ("numeric(9,2)", [])):
            for formato in ("CREATE TABLE md_abc_item (\nvalor {} NOT NULL)", "ALTER TABLE md_abc_item ADD COLUMN\nvalor {}"):
                with self.subTest(tipo=tipo, formato=formato):
                    resultado = audit.run_audit(formato.format(tipo), "sql")[0][0]
                    self.assertEqual(erros, [e["linha"] for e in resultado["erros"] if e["regra"] == "DB08"])
            script = f"<?php\n$m->adicionarColuna('md_abc_item', 'valor', '{tipo}', 'NULL');"
            resultado = audit.run_audit(script, "php")[0][0]
            self.assertEqual(erros, [e["linha"] for e in resultado["erros"] if e["regra"] == "DB08"])

    def test_restricoes_inline_e_de_tabela_em_create_e_alter(self):
        import audit
        for tipo, nome, regra, codigo in (
            ("PRIMARY KEY", "pk_md_abc_item", "DB07", "E007"),
            ("UNIQUE", "ak_md_abc_item_codigo", "DB11", "W003"),
            ("REFERENCES pai(codigo)", "fk_md_abc_item_pai", "DB05", "E005"),
        ):
            tabela = "FOREIGN KEY (codigo) " + tipo if regra == "DB05" else tipo + " (codigo)"
            for formato, corpo in (
                ("CREATE TABLE md_abc_item (\ncodigo INT {})", tipo),
                ("CREATE TABLE md_abc_item (codigo INT,\n{})", tabela),
                ("ALTER TABLE md_abc_item ADD\n{}", tabela),
                ("ALTER TABLE md_abc_item ADD COLUMN\ncodigo INT {}", tipo),
                ("ALTER TABLE md_abc_item ADD\ncodigo INT {}", tipo),
            ):
                for restricao in ("", "invalida", nome):
                    sql = formato.format((f"CONSTRAINT {restricao} " if restricao else "") + corpo)
                    with self.subTest(sql=sql):
                        resultado = audit.run_audit(sql, "sql")[0][0]
                        achados = [e for e in resultado["erros"] + resultado["avisos"] if e["regra"] == regra]
                        self.assertEqual([] if restricao == nome else [(codigo, 2)],
                                         [(e["codigo"], e["linha"]) for e in achados])
                        if restricao == "invalida":
                            self.assertIn(restricao, achados[0]["mensagem"])

        sql = """CREATE TABLE md_abc_item (codigo INT
            CONSTRAINT pk_md_abc_item PRIMARY KEY
            CONSTRAINT ak_md_abc_item_codigo UNIQUE
            REFERENCES pai(codigo))"""
        resultado = audit.run_audit(sql, "sql")[0][0]
        self.assertEqual([("E005", 4)], [(e["codigo"], e["linha"]) for e in resultado["erros"]])

    def test_fk_encadeada_por_atributo_relacionado(self):
        import audit
        fonte = """<?php
class MdAbcItemDTO extends InfraDTO {
    public function getStrNomeTabela(){return 'md_abc_item';}
    public function montar(){
        $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_NUM, 'IdCargo', 'id_cargo');
        $this->adicionarAtributoTabelaRelacionada(InfraDTO::$PREFIXO_NUM, 'IdTituloCargo', 'id_titulo', 'cargo');
        $this->adicionarAtributoTabelaRelacionada(InfraDTO::$PREFIXO_STR, 'NomeTitulo', 't.nome', 'titulo t');
        $this->configurarFK('IdCargo', 'cargo', 'id_cargo');
        $this->configurarFK('IdTituloCargo', 'titulo t', 't.id_titulo');
    }
}"""
        for trecho, esperado in (("IdTituloCargo', 'titulo t'", 0), ("IdInexistente', 'titulo t'", 1),
                                  ("IdTituloCargo', 'titulo outro'", 1)):
            dto = audit.parse_php_dto("ItemDTO.php", fonte.replace("IdTituloCargo', 'titulo t'", trecho))
            avisos = audit.validar_entity(dto)[1]
            self.assertEqual(esperado, len([a for a in avisos if a["mensagem"].startswith("B5")]))
        dto = audit.parse_php_dto("ItemDTO.php", fonte.replace("t.nome", "outro.nome"))
        self.assertIn("E008", [e["codigo"] for e in audit.validar_entity(dto)[0]])

    def test_pk_sem_atributo_nao_se_resolve_pelo_nome_fisico(self):
        import audit
        fonte = """<?php
class MdAbcItemDTO extends InfraDTO {
    public function getStrNomeTabela(){return 'md_abc_item';}
    public function montar(){
        $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_NUM, 'IdItem', 'id_md_abc_item');
        $this->configurarPK('id_md_abc_item', InfraDTO::$TIPO_PK_NATIVA);
    }
}"""
        dto = audit.parse_php_dto("ItemDTO.php", fonte)
        self.assertEqual([6], [e["linha"] for e in audit.validar_entity(dto)[0] if e["codigo"] == "E004"])

    def test_pk_fk_duplicada_exige_papeis_comprovados(self):
        import audit
        sql = """CREATE TABLE md_abc_rel_usuario_usuario (
        id_origem INT, id_destino INT,
        CONSTRAINT pk_md_abc_rel_usuario_usuario PRIMARY KEY(id_origem,id_destino),
        CONSTRAINT fk_md_abc_rel_usuario_usuario_usuario FOREIGN KEY(id_origem) REFERENCES usuario(id_usuario),
        CONSTRAINT fk_md_abc_rel_usuario_usuario_usr FOREIGN KEY(id_destino) REFERENCES usuario(id_usuario));"""
        path = self.write("papeis.sql", sql)
        escopo = ("abc", "sei", "1")
        provas = {(*escopo, "md_abc_rel_usuario_usuario"): {
            "papeis": {"id_origem": "usuario", "id_destino": "usuario"},
            "fonte": "Contrato, origem e destino da transferência"
        }}
        for contexto, esperado in (({}, 2), (provas, 0)):
            resultado = audit.run_audit(str(path), escopo=escopo, provas=contexto)[0][0]
            self.assertEqual([], [e for e in resultado["erros"] if e["codigo"] == "E004"])
            self.assertEqual(esperado, len([a for a in resultado["avisos"] if a["codigo"] == "W012"]))
        # Destinos diferentes nao justificam trocar o nome da PK de origem.
        outro = sql.replace("(id_destino) REFERENCES usuario(id_usuario)", "(id_destino) REFERENCES unidade(id_unidade)")
        resultado = audit.run_audit(outro, "sql")[0][0]
        self.assertEqual(2, len([e for e in resultado["erros"] if e["codigo"] == "E004"]))

    def test_db05_abreviacao_da_proprietaria_e_papel(self):
        """O limite de 30 caracteres obriga a abreviar tambem a proprietaria: pede confirmacao, nao bloqueia."""
        import audit

        def db05(tabela, *fks):
            colunas = ", ".join(f"{coluna} INT" for _, coluna, _ in fks)
            restricoes = ", ".join(f"CONSTRAINT {nome} FOREIGN KEY({coluna}) REFERENCES {destino}(id_{destino})"
                                   for nome, coluna, destino in fks)
            resultado = audit.run_audit(f"CREATE TABLE {tabela} ({colunas}, {restricoes});", "sql")[0][0]
            return [x["codigo"] for campo in ("erros", "avisos") for x in resultado[campo] if x["regra"] == "DB05"]

        for tabela, nome, destino, esperado in (
            ("md_ri_rel_filme_ator", "fk_md_ri_rel_fa_filme", "md_ri_filme", ["W001"]),
            ("md_ri_rel_cardapio_prato", "fk_md_ri_rel_cardapio_prato_p", "md_ri_prato", ["W001"]),
            ("md_xx_entidade_ext", "fk_md_xx_ent_ext_entidade", "md_xx_entidade", ["W001"]),
            ("md_abc_tipo_controle", "fk_md_abc_tp_ctrl_unidade", "unidade", ["W001"]),
            ("md_abc_item", "fk_md_abc_item_unidade", "unidade", []),
            ("md_abc_item", "fk_md_abc_item_unidade_2", "unidade", ["E005"]),
            ("md_abc_item", "fk_md_abc_outro_unidade", "unidade", ["E005"]),
            ("md_abc_item", "fk_md_abc_unidade", "unidade", ["E005"]),
            ("md_abc_item", "fk_md_abd_item_unidade", "unidade", ["E005"]),
            ("md_abc_item", "fk_md_abc_item_unidade_orig", "unidade", ["E005"]),
        ):
            with self.subTest(nome=nome):
                self.assertEqual(esperado, db05(tabela, (nome, "id_" + destino, destino)))
        # Duas FKs para o mesmo destino precisam do papel para nao repetir o nome.
        papeis = db05("md_abc_item", ("fk_md_abc_item_unidade_orig", "id_unidade_origem", "unidade"),
                      ("fk_md_abc_item_unidade_dest", "id_unidade_destino", "unidade"))
        self.assertEqual(["W001", "W001"], papeis)
        self.assertEqual(["E005", "W001"], db05(
            "md_abc_item", ("fk_md_abc_item_unidade_xyz", "id_unidade_origem", "unidade"),
            ("fk_md_abc_item_unidade_dest", "id_unidade_destino", "unidade")))

    def test_db05_colunas_em_variavel_nao_interrompem_o_auditor(self):
        import audit
        script = """<?php
$arrColunas = ['id_unidade_origem'];
$objInfraMetaBD->adicionarChaveEstrangeira('fk_md_abc_item_unidade_orig', 'md_abc_item', $arrColunas, 'unidade', ['id_unidade']);
$objInfraMetaBD->adicionarChaveEstrangeira('fk_md_abc_item_unidade_dest', 'md_abc_item', ['id_unidade_destino'], 'unidade', ['id_unidade']);
"""
        resultado = audit.run_audit(script, "php")[0][0]
        achados = {x["codigo"] for campo in ("erros", "avisos") for x in resultado[campo] if x["regra"] == "DB05"}
        self.assertEqual({"E005", "W001"}, achados)

    def test_db01_dto_do_modulo_sobre_tabela_do_core(self):
        import audit
        self.write("web/dto/AssociarDTO.php", "<?php class AssociarDTO { function getStrNomeTabela(){return null;} }")
        self.write("web/dto/UnidadeDTO.php", "<?php class UnidadeDTO { function getStrNomeTabela(){return 'unidade';} }")
        for tabela, esperado in (("unidade", (set(), {"W011"})), ("pedido", ({"E001"}, set())), ("associar", ({"E001"}, set()))):
            dto = self.write(f"web/modulos/abc/dto/MdAbc{tabela}DTO.php", f"""<?php
class MdAbc{tabela}DTO extends InfraDTO {{
    public function getStrNomeTabela(){{return '{tabela}';}}
    public function montar(){{}}
}}""")
            resultado = audit.run_audit(str(dto))[0][0]
            achados = tuple({x["codigo"] for x in resultado[campo] if x["regra"] == "DB01"} for campo in ("erros", "avisos"))
            self.assertEqual(esperado, achados)
        ddl = self.write("web/modulos/abc/ddl.sql", "CREATE TABLE unidade (codigo INT);")
        self.assertIn("E001", [e["codigo"] for e in audit.run_audit(str(ddl))[0][0]["erros"]])

    def test_dto_transitorio_isolado_passa(self):
        import audit
        fonte = """<?php
class MdAbcFiltroDTO extends InfraDTO {
    public function getStrNomeTabela(){return null;}
    public function montar(){$this->adicionarAtributo(InfraDTO::$PREFIXO_STR, 'Filtro');}
}"""
        dto = self.write("transitorio/MdAbcFiltroDTO.php", fonte)
        for entrada in (dto, dto.parent, f"{dto},{dto}"):
            resultados, _, veredito, _ = audit.run_audit(str(entrada))
            self.assertEqual(("PASS", ["MdAbcFiltroDTO"]), (veredito, [r["entidade"] for r in resultados]))
        self.assertEqual("PASS", audit.run_audit(fonte, "php")[2])
        for tipo in ("sql", "ddl"):
            self.assertEqual("BLOCK", audit.run_audit(str(dto), tipo)[2])
        # O nome calculado continua sem prova.
        self.write("transitorio/MdAbcOutroDTO.php", fonte.replace("return null", "return $this->tabela").replace("Filtro", "Outro"))
        for entrada in (dto.parent, dto.parent / "MdAbcOutroDTO.php"):
            self.assertEqual("BLOCK", audit.run_audit(str(entrada))[2])

    def test_sigla_na_coluna_derivada_e_status(self):
        import audit
        ddl = """CREATE TABLE md_de_item (id_md_de_item INT, data_de_emissao DATE,
        CONSTRAINT pk_md_de_item PRIMARY KEY(id_md_de_item));"""
        entidade = audit.parse_ddl("item.sql", ddl)[0]
        avisos = [a["mensagem"] for a in audit.validar_entity(entidade)[1] if a["codigo"] == "W007"]
        self.assertEqual(1, len(avisos))
        self.assertIn("data_de_emissao", avisos[0])
        fonte = """<?php
/** @table Itens
 * @column sta_tipo P=Processo
 */
class MdAbcItemDTO extends InfraDTO {
    public function getStrNomeTabela(){return 'md_abc_item';}
    public function montar(){
        $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_STR, 'StaTipo', 'sta_tipo');
    }
}"""
        for descricao, esperado in (("P=Processo", True), ("P=Processo, G=Gerado", False)):
            dto = audit.parse_php_dto("ItemDTO.php", fonte.replace("P=Processo", descricao))
            self.assertEqual(esperado, any(a["codigo"] == "W004" for a in audit.validar_entity(dto)[1]))

    def test_revisao_evidencia_por_declaracao(self):
        import audit
        dto = """<?php
/** @table Itens */
class MdAbcItemDTO extends InfraDTO {
    public function getStrNomeTabela(){return 'md_abc_item';}
    public function montar(){
        $this->adicionarAtributoTabela('Num', 'Id', 'id_md_abc_item');
        $this->configurarPK('Id', InfraDTO::$TIPO_PK_NATIVA);
        // $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_STR, 'Ignorado', 'ignorado');
    }
}"""
        entidade = audit.parse_php_dto("ItemDTO.php", dto)
        self.assertEqual(["id_md_abc_item"], [col["nome"] for col in entidade.colunas])
        self.assertIn("E008", [e["codigo"] for e in audit.validar_entity(entidade)[0]])
        ddl = self.write("ddl.sql", "CREATE TABLE md_abc_item (id_md_abc_item INT, CONSTRAINT pk_md_abc_item PRIMARY KEY(id_md_abc_item));")
        outro = self.write("outro.sql", "CREATE TABLE md_abc_item (codigo INT, CONSTRAINT pk_md_abc_item PRIMARY KEY(codigo));")
        for files in ((ddl, outro), (outro, ddl)):
            r = audit.run_audit(",".join(map(str, files)))[0][0]
            self.assertIn("E004", [e["codigo"] for e in r["erros"]])
        for sufixo, esperado in (("pedido", "PASS"), ("pedra", "BLOCK"), ("ped", "WARN")):
            sql = f"""CREATE TABLE md_abc_item (id_md_abc_pedido INT,
                CONSTRAINT fk_md_abc_item_{sufixo} FOREIGN KEY(id_md_abc_pedido) REFERENCES md_abc_pedido(id_md_abc_pedido));
                CREATE INDEX fk_md_abc_item_{sufixo} ON md_abc_item(id_md_abc_pedido);"""
            r = audit.run_audit(sql, "sql")
            self.assertEqual(esperado, r[2], r[0])

    def test_revisao_limites_e_estrategia_nativa(self):
        import audit
        for tamanho, esperado in ((23, "PASS"), (24, "BLOCK"), (26, "BLOCK")):
            tabela = "md_abc_" + "x" * (tamanho - 7)
            sql = f"CREATE TABLE {tabela} (id_{tabela} INT, CONSTRAINT pk_{tabela} PRIMARY KEY(id_{tabela}));"
            self.assertEqual(esperado, audit.run_audit(sql + f" CREATE SEQUENCE seq_{tabela};", "sql")[2])
            self.assertEqual("PASS", audit.run_audit(sql.replace(f"id_{tabela}", "codigo"), "sql")[2])
        ddl = "CREATE TABLE md_abc_item (id_md_abc_item BIGINT, CONSTRAINT pk_md_abc_item PRIMARY KEY(id_md_abc_item));"
        for argumento, esperado in (("", "BLOCK"), (",true", "PASS"), (",false", "BLOCK"), (",$flag", "WARN")):
            script = f"<?php {ddl} $b->criarSequencialNativa('seq_md_abc_item', 1{argumento});"
            self.assertEqual(esperado, audit.run_audit(script, "php")[2])
        for corpo in ("id int not null primary key AUTO_INCREMENT, campo char(1) null",
                      "id int identity(1,1), campo char(1) null"):
            sql = f"CREATE TABLE seq_md_abc_item ({corpo});"
            self.assertEqual("PASS", audit.run_audit(sql, "sql")[2])
        sql = "CREATE TABLE seq_md_abc_item (id int AUTO_INCREMENT, campo char(1), nome varchar(60));"
        self.assertEqual("WARN", audit.run_audit(sql, "sql")[2])

    def test_revisao_entradas_e_sequencias(self):
        import audit
        sql = self.write("seq.sql", "CREATE SEQUENCE seq_md_abc_ped;")
        dto = """<?php
class MdAbcDTO extends InfraDTO {
    public function getStrNomeTabela(){return 'md_abc_item';}
    public function getStrNomeSequenciaNativa(){return 'seq_md_abc_ped';}
    public function montar(){
        $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_STR, 'Situacao', 'sta_situacao');
        $this->configurarExclusaoLogica();
    }
}"""
        a = self.write("aDTO.php", dto)
        b = self.write("bDTO.php", dto.replace("md_abc_item", "md_abc_pedido"))
        for files in ((a, b, sql), (sql, b, a)):
            resultados, _, verdict, _ = audit.run_audit(",".join(map(str, files)))
            self.assertEqual("BLOCK", verdict)
            for r in resultados:
                self.assertIn("E006", [e["codigo"] for e in r["erros"]])
                self.assertIn("W002", [e["codigo"] for e in r["avisos"]])
        self.assertEqual("BLOCK", audit.run_audit(f"{sql},ausente.sql")[2])
        self.assertEqual("BLOCK", audit.run_audit(f"{sql},{self.write('vazioDTO.php', '<?php')}")[2])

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
        self.assertIn("DB01-DB16", dto_checklist)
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
