"""Regressões estruturais. Somente exemplos locais, sem executar DDL."""
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

import audit
import rastrear as rt


def sinais(script, regra):
    return [i for e in audit.parse_php_release_script("teste.php", script)
            for grupo in audit.validar_entity(e) for i in grupo if i["regra"] == regra]


class Auditor(unittest.TestCase):
    def test_pk_exata_e_linha_da_declaracao(self):
        php = """
$m->adicionarChavePrimaria('rel_item', 'pk_rel_item', ['id']);
$m->adicionarChavePrimaria('md_ts_itens', 'pk_md_ts_item', ['id']);
$m->adicionarChaveEstrangeira('fk_md_ts_itens_pai','md_ts_itens',['id'],'pai',['id']);
"""
        self.assertEqual([3], [i["linha"] for i in sinais(php, "DB07")])

    def test_indice_implicito_desligado_dinamico_e_removido(self):
        fk = "$m->adicionarChaveEstrangeira('fk_ts','md_ts_item',['a','b'],'pai',['x','y']%s);"
        for opcao, depois, qtd in [
                ("", "", 0), (", true", "", 0), (", false", "", 1), (", $flag", "", 1),
                ("", "$m->excluirIndice('md_ts_item','fk_ts');", 1),
                (",false", "$m->processarIndicesChavesEstrangeiras(['md_ts_item']);", 0),
                (",false", "$m->processarIndicesChavesEstrangeiras(null,['fk_ts']);", 1),
                (",false", "$m->criarIndice('md_ts_item','fk_ts',['b','a']);", 1),
                (",false", "$m->criarIndice('md_ts_item','i01_md_ts_item',['d']);", 1),
                (",false", "$m->criarIndice('md_ts_item','fk_ts',['a','b','c']);", 0)]:
            with self.subTest(opcao=opcao, depois=depois):
                self.assertEqual(qtd, len(sinais(fk % opcao + depois, "DB09")))

    def test_fk_composta_sql(self):
        ddl = "CREATE TABLE md_ts_item (a INT,b INT,CONSTRAINT fk_ts FOREIGN KEY(a,b) REFERENCES pai(x,y));"
        for nome, campos, quantidade in [("fk_ts", "a,b", 0), ("fk_ts", "a", 1),
                                         ("fk_ts", "b,a", 1), ("i01_outro", "a,b", 1)]:
            with self.subTest(nome=nome, campos=campos):
                self.assertEqual(quantidade, len(sinais(ddl + f"CREATE INDEX {nome} ON md_ts_item ({campos});", "DB09")))

    def test_nome_da_classe_nao_cria_tabela(self):
        with tempfile.TemporaryDirectory() as pasta:
            raiz = Path(pasta)
            for sub in ("dto", "bd"):
                (raiz / sub).mkdir()
            nome = "MdTsNomeDaClasseMuitoMaiorQueOTamanhoDaTabela"
            (raiz / "dto" / (nome+"DTO.php")).write_text(
                "<?php class " + nome + "DTO {function getStrNomeTabela(){return 'md_ts_item';}}")
            (raiz / "bd" / (nome+"BD.php")).write_text("<?php class "+nome+"BD extends InfraBD {}")
            resultados = audit.run_audit(pasta)[0]
            self.assertEqual(["md_ts_item"], [e["entidade"] for e in resultados])
            self.assertEqual(2, len(resultados[0]["arquivos"]))

class Percurso(unittest.TestCase):
    def test_marcos_separam_criacao_nome_e_ultima_alteracao(self):
        etapas = [("1.0", rt.sql("CREATE TABLE t (a INT, b INT, c INT);")),
                  ("1.1", rt.sql("ALTER TABLE t MODIFY a INT; ALTER TABLE t RENAME COLUMN b TO x;")),
                  ("1.2", rt.sql("ALTER TABLE t ALTER COLUMN a TYPE INT; ALTER TABLE t DROP COLUMN c;")),
                  ("1.3", rt.sql("ALTER TABLE t ADD c INT; ALTER TABLE t MODIFY c INT; ALTER TABLE t MODIFY z INT;"))]
        d = rt.reconstruir(etapas, "1.1")
        colunas = {o["nome"]: o for o in d["vigente"] if o["tipo"] == "coluna"}
        self.assertEqual("1.0", colunas["a"]["criacao"]["versao"])
        self.assertEqual("1.2", colunas["a"]["ultima_alteracao"]["versao"])
        original = next(o for o in d["estado_origem"] if o["nome"] == "a")
        self.assertEqual("1.1", original["ultima_alteracao"]["versao"])
        self.assertEqual("1.0", colunas["x"]["criacao"]["versao"])
        self.assertEqual("1.3", colunas["c"]["criacao"]["versao"])
        self.assertEqual(["z"], [o["nome"] for o in d["lacunas"]])
        marcos = rt.marcos(d["vigente"], [colunas["a"], colunas["x"]])
        self.assertEqual({"a": "1.0", "x": "1.1"}, {o["nome"]: o["versao"] for o in marcos})

    def test_renomeacao_tabela_e_exclusao_nao_reutilizam_marco(self):
        d = rt.reconstruir([("1.0", rt.sql("CREATE TABLE t (a INT, b INT);")),
                            ("1.1", rt.sql("ALTER TABLE t RENAME TO u; ALTER TABLE u DROP COLUMN b;"))])
        self.assertEqual({"u": "1.1", "a": "1.1"},
                         {o["nome"]: o["versao"] for o in rt.marcos(d["vigente"], d["vigente"])})

    def test_origens_por_banco_nao_cruzam_ramos(self):
        script = """$this->setArrVersoes(['1.0'=>'inicio','1.1'=>'fim']);
        function inicio(){ $m->executarSql('CREATE TABLE t (c INT)'); }
        function fim(){
            if (BancoSEI::getInstance() instanceof InfraOracle) {
                $m->executarSql('ALTER TABLE t RENAME COLUMN c TO anterior');
                $m->adicionarColuna('t','c','INT');
                $m->excluirColuna('t','anterior');
            } else {
                $m->alterarColuna('t','c','INT');
            }
        }"""
        for banco, versao in [("mysql", "1.0"), ("oracle", "1.1")]:
            d = rt.reconstruir(rt.roteiro(script, banco))
            c, = [o for o in d["vigente"] if o["tipo"] == "coluna"]
            self.assertEqual(versao, c["criacao"]["versao"])
            self.assertEqual(banco == "mysql", "ultima_alteracao" in c)
        d = rt.reconstruir(rt.roteiro(script))
        self.assertTrue(d["lacunas"])
        self.assertEqual(["t"], [o["nome"] for o in rt.marcos(d["vigente"], d["vigente"])])

    def test_versoes_condicao_chamada_transitiva_e_origem(self):
        script = """
        $this->setArrVersoes(['1.*'=>'inicio','2.*'=>'vazia','3.*'=>'fim']);
        function fim(){ $m->executarSql("ALTER TABLE t RENAME COLUMN c TO x"); }
        function vazia(){}
        function inicio(){ if ($a) { $this->criar('t'); } }
        function criar($tab){ $m->executarSql("CREATE TABLE t (c int)"); }
        function morta(){ $m->executarSql("DROP TABLE t"); }
        """
        r = rt.reconstruir(rt.roteiro(script), "2.*")
        self.assertEqual([2, 0, 1], [v["operacoes"] for v in r["versoes"]])
        self.assertTrue(r["estado_origem"][0]["condicoes"])
        self.assertEqual("c", r["estado_origem"][1]["nome"])
        self.assertEqual(["x"], [o["nome"] for o in r["vigente"] if o["tipo"] == "coluna"])
        self.assertEqual(1, len(r["operacoes"]))
        with self.assertRaises(ValueError):
            rt.reconstruir(rt.roteiro(script), "4.*")

    def test_dialetos_dump_e_limite_intermediario(self):
        for esquema, tabela in [("", "`t`"), ("dbo", "[dbo].[t]"), ("public", '"public"."t"'), ("", '"t"')]:
            ddl = f"""CREATE TABLE {tabela} (id int, valor numeric(10,2));
            INSERT INTO t VALUES ('DROP TABLE t;');
            CREATE INDEX {'x'*31} ON {tabela} (id);
            DROP INDEX {'x'*31};
            ALTER TABLE ONLY {tabela} ADD CONSTRAINT pk_t PRIMARY KEY (id);
            CREATE TABLE outra.t (id int);"""
            r = rt.reconstruir([("dump", rt.sql(ddl, esquema))])
            self.assertEqual([31], [o["bytes"] for o in r["limites"]])
            self.assertEqual(1, len(r["lacunas"]))
            self.assertEqual(4, len(r["vigente"]))
            self.assertNotIn("DROP TABLE", str(r))

    def test_vinculo_de_entrada_e_fonte_parcial(self):
        ddl = f"""CREATE TABLE t ({'a'*27} int);
        CREATE TABLE b (fk int, CONSTRAINT fk_b FOREIGN KEY(fk) REFERENCES t({'a'*27}));
        ALTER TABLE t RENAME COLUMN {'a'*27} TO {'c'*30};"""
        v = rt.reconstruir([("1", rt.sql(ddl))])["vigente"]
        par, = rt.colunas_longas(v, {"catalogo": v, "dump": v[:1]})
        self.assertEqual(["dump"], par["ausente_em"])
        self.assertEqual([("fk","b","fk_b")], par["vinculos"]["catalogo"])

    def test_primaria_mysql_comparada_pela_ordem_e_sem_inventar_nome(self):
        v = rt.reconstruir([("1", rt.sql("CREATE TABLE t (a int,b int, CONSTRAINT pk_t PRIMARY KEY(a,b));"))])["vigente"]
        for cols, qtd in [(["a","b"], 0), (["b","a"], 1)]:
            c = rt.comparar(v, v[:-1]+[rt.evento("pk","t","PRIMARY",cols)])
            self.assertEqual(qtd, len(c["sem_correspondencia_fisica"]))
            self.assertEqual(qtd, len(c["somente_na_fonte"]))

    def test_reaproveitamento_nao_prova_ordem(self):
        script = """
        $m->criarIndice('t','i01_t',['b','a']);
        $m->adicionarChaveEstrangeira('fk_t','t',['a','b'],'p',['x','y']);
        """
        v = rt.reconstruir(rt.roteiro(script))["vigente"]
        self.assertEqual(["fk_t"], [o["nome"] for o in v if o["tipo"] == "indice"])
        self.assertFalse(rt.cobertura(v)[0]["indices"])
        self.assertEqual(1, len(sinais(script, "DB09")))

    def test_limites_todos_os_modos(self):
        with tempfile.TemporaryDirectory() as pasta:
            arq = Path(pasta)/"teste.sql"
            for n in (26, 27, 30, 31):
                tab = "md_ts_" + "x" * (n-6)
                arq.write_text(f"CREATE TABLE {tab} ({'y'*n} INT); CREATE INDEX {'i'*n} ON {tab} ({'y'*n});")
                for modo in ("pre_generate", "adhoc", "audit", "release_check"):
                    erros = [i for e in audit.run_audit(str(arq), mode=modo)[0] for i in e["erros"] if i["regra"] == "DB03"]
                    self.assertEqual(2*(n>26)+(n>30), len(erros), (modo,n))

    def test_renomeacao_e_exclusao_sql(self):
        ddl = """CREATE TABLE md_ts_item (a INT, CONSTRAINT fk_ts FOREIGN KEY(a) REFERENCES pai(x));
        CREATE INDEX fk_ts ON md_ts_item(a);
        DROP INDEX fk_ts ON md_ts_item;
        ALTER TABLE md_ts_item RENAME COLUMN a TO coluna_de_tamanho_acima_da_regra;
        ALTER TABLE md_ts_item ADD COLUMN segunda_coluna_de_tamanho_acima_da_regra int;
        ALTER TABLE md_ts_item RENAME TO md_ts_nome_de_tabela_acima_da_regra;"""
        self.assertEqual(3, len(sinais(ddl, "DB03")))
        self.assertEqual(1, len(sinais(ddl, "DB09")))

    def test_condicao_com_interrupcao_invalida_percurso_linear(self):
        codigo = """
        $historicoVersoes = ['1.0','1.1'];
        switch ($v){case '': $this->instalarv10(); break; case '1.0': $this->instalarv11();}
        function instalarv10() { $m->executarSql('CREATE TABLE t (id int)'); }
        function instalarv11() { $m->executarSql('DROP TABLE t'); }
        """
        r = rt.reconstruir(rt.roteiro(codigo))
        self.assertTrue(r["lacunas"])
        self.assertEqual("t", r["vigente"][0]["nome"])

class Relacoes(unittest.TestCase):
    def test_references_anonimas_nao_colidem_e_acompanham_renomeacao(self):
        ddl = """CREATE TABLE pai (id INT);
        CREATE TABLE filha (a INT REFERENCES pai(id), b INT REFERENCES pai(id),
          c VARCHAR(40) DEFAULT 'REFERENCES pai(id)', d INT /* REFERENCES pai(id) */);
        ALTER TABLE filha ADD e INT CONSTRAINT fk_e REFERENCES pai(id);
        ALTER TABLE filha RENAME COLUMN a TO x;
        ALTER TABLE pai RENAME TO p;
        CREATE INDEX ix ON filha(x);"""
        d = rt.reconstruir([("1", rt.sql(ddl))])
        self.assertFalse(d["lacunas"])
        fks = [o for o in d["vigente"] if o["tipo"] == "fk"]
        self.assertCountEqual([("", ["x"]), ("", ["b"]), ("fk_e", ["e"])],
                              [(o["nome"], o["colunas"]) for o in fks])
        self.assertEqual({"p"}, {o["referencia"] for o in fks})
        self.assertEqual(["ix"], next(o["indices"] for o in rt.cobertura(d["vigente"]) if o["colunas"] == ["x"]))
        final = rt.reconstruir([("1", rt.sql(ddl + "ALTER TABLE filha DROP COLUMN x;"))])
        self.assertEqual(2, len(rt.cobertura(final["vigente"])))

    def test_mesmas_referencias_em_definicoes_multiplas(self):
        ddl = """CREATE TABLE filha (id INT, /* x INT REFERENCES t(id) */ a INT REFERENCES t(id));
        ALTER TABLE filha ADD b INT REFERENCES t(id),
            ADD COLUMN c INT REFERENCES t(id);"""
        entity, = audit.parse_ddl("teste.sql", ddl)
        declaradas = [(f["colunas"], f["linha"]) for f in entity.fk_constraints]
        self.assertEqual([(["a"], 1), (["b"], 2), (["c"], 3)], declaradas)
        self.assertEqual(declaradas, [(o["colunas"], n) for n, o in rt.sql(ddl) if o["tipo"] == "fk"])

    def test_references_com_tipo_php_e_identificadores_delimitados(self):
        php = """$m->executarSql('CREATE TABLE filha (
          a ' . $m->tipoNumero() . ' REFERENCES pai(id),
          "b" INT REFERENCES "pai"("id")
        )');"""
        e, = audit.parse_php_release_script("teste.php", php)
        self.assertEqual(["a", "b"], [c["nome"] for c in e.colunas])
        self.assertEqual([["a"], ["b"]], [f["colunas"] for f in e.fk_constraints])

    def test_inversa_exige_prefixo_inteiro_da_fk(self):
        ddl = """CREATE TABLE pai (id INT, x INT);
        CREATE TABLE filha (a INT,b INT, FOREIGN KEY(a,b) REFERENCES pai(id,x));"""
        for indice, esperado in [("a", None), ("b,a", None), ("a,b", "inversa")]:
            v = rt.reconstruir([("1", rt.sql(ddl + f"CREATE INDEX ix ON filha({indice});"))])["vigente"]
            self.assertEqual(esperado, audit.classificar_relacao(v, "pai", "id", "filha", "a"))

    def test_aviso_e_classificacao_no_modulo(self):
        with tempfile.TemporaryDirectory() as pasta:
            raiz = Path(pasta)
            (raiz / "dto").mkdir()
            (raiz / "dto" / "PaiDTO.php").write_text("""<?php function getStrNomeTabela(){return 'pai';}
            $this->adicionarAtributoTabela(InfraDTO::$PREFIXO_NUM, 'Id', 'id');
            $this->configurarFK('Id', 'filha', 'pai');""")
            roteiro = raiz / "teste.php"
            for sql, tipo in [("", None), ("CREATE TABLE filha(x INT);", None),
                              ("CREATE TABLE filha(pai INT);", "logica_no_ddl"),
                              ("CREATE TABLE filha(pai INT REFERENCES pai);", None),
                              ("CREATE TABLE filha(pai INT REFERENCES pai(id));", None),
                              ("CREATE TABLE filha(pai INT REFERENCES pai(id)); CREATE INDEX idx ON filha(pai);", "inversa")]:
                roteiro.write_text(f'''<?php $m->executarSql("CREATE TABLE pai(id INT); {sql}");''')
                with self.subTest(sql=sql), patch.object(audit, "scripts_modulo", return_value={"sei": roteiro}):
                    item, = audit.run_audit(pasta)[0]
                    self.assertEqual([tipo] if tipo else [], [x["tipo"] for x in item["relacoes_db09"]])
                    self.assertEqual([] if tipo else ["W001"], [x["codigo"] for x in item["avisos"] if x["regra"] == "DB09"])

    def test_direcao_e_lacunas(self):
        fk = rt.evento("fk", "filha", "fk_f", ["pai"], referencia="pai", destino=["id"])
        objs = [rt.evento("coluna", "pai", "id"), rt.evento("coluna", "filha", "pai"),
                rt.evento("tabela", "pai", "pai"), rt.evento("tabela", "filha", "filha"), fk]
        self.assertIsNone(audit.classificar_relacao(objs, "pai", "id", "filha", "pai"))
        objs.append(rt.evento("indice", "filha", "fk_f", ["pai"]))
        self.assertEqual("inversa", audit.classificar_relacao(objs, "pai", "id", "filha", "pai"))
        self.assertIsNone(audit.classificar_relacao(objs, "filha", "pai", "pai", "id"))
        self.assertIsNone(audit.classificar_relacao(objs, "pai", "id", "filha", "outra"))
        self.assertIsNone(audit.classificar_relacao(objs[:2], "pai", "id", "filha", "pai"))
        self.assertEqual("logica_no_ddl", audit.classificar_relacao(objs[:4], "pai", "id", "filha", "pai"))
        self.assertIsNone(audit.classificar_relacao([], "pai", "id", "filha", "pai"))
