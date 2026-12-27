"""Testes do auditor da skill sei-verificacao-rn.

Independente de proposito: nao importa helper de outra skill nem de pasta
compartilhada. A duplicacao de andaime e o preco de a skill ser portavel.

    python3 -m unittest test_audit
"""

import json
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest


ROOT = Path(__file__).resolve().parents[3]
SKILLS = ROOT / ".agents" / "skills"
AUDITORS = {
    "rn": SKILLS / "sei-verificacao-rn" / "audit.py",
}


class RnAuditTest(unittest.TestCase):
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

    @staticmethod
    def rn_base(methods=""):
        return f"""<?php
class MdTsItemRN extends InfraRN
{{
    protected function inicializarObjInfraIBanco(): InfraIBanco
    {{
        return BancoSEI::getInstance();
    }}

    protected function consultarConectado($objDTO)
    {{
        try {{
            SessaoSEI::getInstance()->validarAuditarPermissao('md_ts_item_consultar', __METHOD__, $objDTO);
            $objBD = new MdTsItemBD($this->getObjInfraIBanco());
            return $objBD->consultar($objDTO);
        }} catch (Exception $e) {{
            throw new InfraException('Erro consultando.', $e);
        }}
    }}

{methods}
}}
"""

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
                process, payload = self.run_auditor("rn", target)
                self.assertEqual(2, process.returncode)
                self.assertEqual("BLOCK", payload["verdict"])

    def test_auditor_blocks_when_eligible_parser_extracts_nothing(self):
        """Arquivo elegivel do qual nada foi extraido tambem bloqueia."""
        target = self.write('MdTsVaziaRN.php', '<?php class MdTsVazia {}')
        process, payload = self.run_auditor("rn", target)
        self.assertEqual(2, process.returncode)
        self.assertEqual("BLOCK", payload["verdict"])

    def test_t1_apenas_operacao_exata(self):
        import audit
        for nome in ("listarConectado", "listarPorNomeControlado", "bloquearControlado"):
            self.assertIsNone(audit.validar_t1("protected function " + nome + "() {}"))
        self.assertEqual("T001", audit.validar_t1("function cadastrarConectado() {}")[0]["codigo"])

    def test_metodos_proprios_nao_herdam_recurso_por_prefixo(self):
        import audit
        for metodo in ("listarPorNomeConectado", "consultarHistoricoConectado", "alterarOrdemControlado"):
            fonte = f"protected function {metodo}($dto) {{ SessaoSEI::getInstance()->validarAuditarPermissao('md_ts_item_proprio', __METHOD__, $dto); }}"
            self.assertIsNone(audit.validar_a1(fonte))
            self.assertIsNone(audit.validar_a3(fonte))

    def test_rn_follows_inheritance_to_infra_rn_in_same_folder(self):
        self.write("MdTsBaseRN.php", self.rn_base().replace("MdTsItemRN", "MdTsBaseRN"))
        child = self.write("MdTsFilhoRN.php", """<?php
class MdTsFilhoRN extends MdTsBaseRN
{
    protected function listarItens() {
        return [];
    }
}
""")

        process, payload = self.run_auditor("rn", child)

        self.assertEqual(payload["verdict"], "PASS", payload)
        self.assertEqual(process.returncode, 0)

    def test_rn_applies_rules_to_class_with_indirect_inheritance(self):
        self.write("MdTsBaseRN.php", self.rn_base().replace("MdTsItemRN", "MdTsBaseRN"))
        child = self.write("MdTsFilhoRN.php", """<?php
class MdTsFilhoRN extends MdTsBaseRN
{
    protected function cadastrarControlado($objDTO) {
        return $objDTO;
    }
}
""")

        process, payload = self.run_auditor("rn", child)

        self.assertEqual(self.codes(payload), {"A001"})
        self.assertEqual(process.returncode, 2)

    def test_rn_finds_parent_in_rn_folder_above_the_module(self):
        self.write("sei/web/rn/AtividadeRN.php", self.rn_base().replace("MdTsItemRN", "AtividadeRN"))
        child = self.write("sei/web/modulos/teste/rn/MdTsAtividadeRN.php", """<?php
class MdTsAtividadeRN extends AtividadeRN
{
}
""")

        process, payload = self.run_auditor("rn", child)

        self.assertEqual(payload["verdict"], "PASS", payload)
        self.assertEqual(process.returncode, 0)

    def test_rn_blocks_inheritance_that_does_not_reach_infra_rn(self):
        cases = {
            "classe do PHP": ("MdTsSoapRN.php", "<?php\nclass MdTsSoapRN extends Exception {}\n"),
            "classe-mae sem arquivo": ("MdTsSemMaeRN.php", "<?php\nclass MdTsSemMaeRN extends MdTsAusenteRN {}\n"),
            "ciclo": ("MdTsCicloARN.php", "<?php\nclass MdTsCicloARN extends MdTsCicloBRN {}\n"),
        }
        self.write("MdTsCicloBRN.php", "<?php\nclass MdTsCicloBRN extends MdTsCicloARN {}\n")

        for case, (name, content) in cases.items():
            with self.subTest(case):
                process, payload = self.run_auditor("rn", self.write(name, content))

                self.assertEqual(self.codes(payload), {"T200"})
                self.assertEqual(process.returncode, 2)

    def test_rn_sem_persistencia_pede_confirmacao(self):
        """Interface e classe de apoio em rn/ nao tem como herdar de InfraRN nem abrir transacao."""
        interface = "<?php\ninterface MdTsClienteRN { public function chamar(array $dados); public function consultar(string $id); }\n"
        classe = "<?php\nclass MdTsClienteRN implements MdTsPortaRN { public function chamar($d) { return MdTsOutraRN::$TIPO; } }\n"
        casos = {
            "interface": (interface, 1),
            "classe de apoio": (classe, 1),
            "usa outra RN": (classe.replace("return MdTsOutraRN::$TIPO", "return (new MdTsOutraRN())->listar($d)"), 2),
            "chama RN estatica": (classe.replace("MdTsOutraRN::$TIPO", "MdTsOutraRN::gravar($d)"), 2),
            "usa BD": (classe.replace("return MdTsOutraRN::$TIPO", "return new MdTsClienteBD($d)"), 2),
            "RN injetada": (classe.replace("chamar($d) { return MdTsOutraRN::$TIPO", "chamar(MdTsOutraRN $obj) { return $obj->enviar()"), 2),
            "RN em propriedade": (classe.replace("public function", "private ?MdTsOutraRN $obj; public function"), 2),
            "escrita em objeto sem tipo": (classe.replace("return MdTsOutraRN::$TIPO", "return $d->alterar(1)"), 2),
            "chama BD estatica": (classe.replace("MdTsOutraRN::$TIPO", "MdTsClienteBD::gravar($d)"), 2),
            "usa BancoSEI": (classe.replace("return MdTsOutraRN::$TIPO", "return BancoSEI::getInstance()"), 2),
            "metodo CRUD": (classe.replace("function chamar", "function cadastrar"), 2),
            "metodo com sufixo": (classe.replace("function chamar", "function chamarControlado"), 2),
        }
        for caso, (fonte, saida) in casos.items():
            with self.subTest(caso=caso):
                processo, resultado = self.run_auditor("rn", self.write("MdTsClienteRN.php", fonte))
                self.assertEqual(saida, processo.returncode, resultado)
                self.assertEqual({"T200"}, self.codes(resultado, "avisos" if saida == 1 else "erros"))

    def test_controle_manual_no_mesmo_metodo_exige_revisao_e_mantem_auditoria(self):
        manual = """<?php
class MdTsItemRN {
    public function cadastrar($dto) {
        try {
            BancoSEI::getInstance()->abrirConexao();
            BancoSEI::getInstance()->abrirTransacao();
            SessaoSEI::getInstance()->validarAuditarPermissao('md_ts_item_cadastrar', __METHOD__, $dto);
            BancoSEI::getInstance()->confirmarTransacao();
            BancoSEI::getInstance()->fecharConexao();
        } catch (Exception $erro) {
            try { BancoSEI::getInstance()->cancelarTransacao(); } catch (Exception $e) {}
            try { BancoSEI::getInstance()->fecharConexao(); } catch (Exception $e) {}
            throw new InfraException('Falha', $erro);
        }
    }
}
"""
        casos = {
            "manual": (manual, 1, "T004"),
            "sem auditoria": (manual.replace("validarAuditarPermissao", "validarPermissao"), 2, "A001"),
            "leitura sem auditoria": (manual.replace("cadastrar", "consultar").replace("__METHOD__, $dto", "__METHOD__"), 2, "A003"),
            "outra BD": (manual.replace("try {", "try { new OutroBD();", 1), 2, "T003"),
            "sem transação": (manual.replace("abrirTransacao()", "abrirConexao()"), 2, "T200"),
            "nomes soltos": (manual.replace("BancoSEI::getInstance()->", ""), 2, "T200"),
            "nomes entre aspas": (manual.replace("BancoSEI::getInstance()->cancelarTransacao()", "'BancoSEI::getInstance()->cancelarTransacao()'"), 2, "T200"),
            "controle dividido": (manual.replace("BancoSEI::getInstance()->abrirConexao();", "")
                                  .replace("public function cadastrar", "function abrir() { BancoSEI::getInstance()->abrirConexao(); } public function cadastrar"), 2, "T200"),
        }
        for caso, (fonte, saida, codigo) in casos.items():
            with self.subTest(caso=caso):
                processo, resultado = self.run_auditor("rn", self.write("MdTsItemRN.php", fonte))
                self.assertEqual(saida, processo.returncode, resultado)
                self.assertIn(codigo, self.codes(resultado, "avisos" if saida == 1 else "erros"))

    def test_controle_manual_com_instancia_local_e_fechamento_em_finally(self):
        fonte = """<?php
class MdTsItemRN {
    public function processar($dados) {
        $banco = BancoSEI::getInstance();
        $banco->abrirConexao();
        try {
            $banco->abrirTransacao();
            $this->processarDados($dados);
            $banco->confirmarTransacao();
        } catch (Throwable $erro) {
            $banco->cancelarTransacao();
            throw $erro;
        } finally {
            $banco->fecharConexao();
        }
    }
}
"""
        processo, resultado = self.run_auditor("rn", self.write("MdTsItemRN.php", fonte))
        self.assertEqual(1, processo.returncode, resultado)
        self.assertEqual({"T004"}, self.codes(resultado, "avisos"))

    def test_t3_e_t6_distinguem_literais_de_chamadas_reais(self):
        metodo = r"""
    protected function gravarControlado() {
        $exemplo = 'new OutraBD(); } mail();';
        $texto = "new \\OutraBD(); curl_exec();";
        /* $this->emitir(); */
        new \MdTsItemBD();
    }
"""
        for chamada, erros in (("", set()), (r"new \OutraBD();", {"T003"}), ("mail();", {"T006"})):
            with self.subTest(chamada=chamada):
                fonte = self.rn_base(metodo.replace(r"new \MdTsItemBD();", r"new \MdTsItemBD(); " + chamada))
                _, resultado = self.run_auditor("rn", self.write("MdTsItemRN.php", fonte))
                self.assertEqual(erros, self.codes(resultado))

    def test_t6_segue_auxiliares_locais_sem_confundir_ciclo_ou_pos_commit(self):
        metodos = """
    protected function gravarControlado() {
        // $this->emitir();
        $exemplo = '$this->emitir();';
        $this->passo();
    }
    private function passo() { $this->terminar(); }
    private function terminar() { if ($repetir) $this->passo(); }
    private function emitir() { $objEmail->notificar(); }
    public function concluir() { $this->gravar(); $this->emitir(); }
"""
        for chamada, erros in (("", set()), ("$this->emitir();", {"T006"}), ("$outro->emitir();", set())):
            with self.subTest(chamada=chamada):
                fonte = self.rn_base(metodos.replace("if ($repetir) $this->passo();", "if ($repetir) $this->passo(); " + chamada))
                _, resultado = self.run_auditor("rn", self.write("MdTsItemRN.php", fonte))
                self.assertEqual(erros, self.codes(resultado))

    def test_t5_confere_a_causa_de_cada_catch(self):
        metodo = """
    protected function gravarControlado() {
        try { $this->gravarDados(); }
        catch (InfraException $e) { throw $e; }
        catch (Throwable $falha) { throw new InfraException(sprintf('Falha %s', $id), $falha); }
    }
"""
        for causa in (", $falha", "", ", $e", ", $falha->getMessage()"):
            with self.subTest(causa=causa):
                trecho = metodo.replace(", $falha);", causa + ");")
                fonte = self.rn_base(trecho)
                _, resultado = self.run_auditor("rn", self.write("MdTsItemRN.php", fonte))
                linhas = [aviso["linha"] for aviso in resultado["results"][0]["avisos"] if aviso["codigo"] == "T005"]
                linha_catch = fonte[:fonte.index("catch (Throwable")].count("\n") + 1
                self.assertEqual([] if causa == ", $falha" else [linha_catch], linhas)

        fonte = self.rn_base().replace("throw new InfraException('Erro consultando.', $e);", "throw $e;")
        _, resultado = self.run_auditor("rn", self.write("MdTsItemRN.php", fonte))
        self.assertNotIn("T005", self.codes(resultado, "avisos"))

    def test_t5_nao_atribui_ao_catch_externo_o_erro_do_catch_interno(self):
        tratamento = """
            try { $this->registrar($e); }
            catch (Exception $log) { throw new InfraException('Erro de log', $log); }
            throw $e;
"""
        fonte = self.rn_base().replace("throw new InfraException('Erro consultando.', $e);", tratamento)
        _, resultado = self.run_auditor("rn", self.write("MdTsItemRN.php", fonte))
        self.assertNotIn("T005", self.codes(resultado, "avisos"))

    def test_t6_resolve_nome_publico_de_auxiliar_conectado(self):
        metodos = """
    protected function gravarControlado() { $this->preparar(); }
    protected function prepararConectado() { $http->post('/evento'); }
"""
        _, resultado = self.run_auditor("rn", self.write("MdTsItemRN.php", self.rn_base(metodos)))
        self.assertIn("T006", self.codes(resultado))

    def test_t6_distingue_indice_em_memoria_de_indexacao_externa(self):
        metodos = r"""
    protected function gravarControlado() { $this->preparar(); }
    private function preparar() {
        $porId = InfraArray::indexarArrInfraDTO($itens, 'IdItem');
        $porNome = \InfraArray :: indexarArrInfraDTO($itens, 'Nome');
        %s
    }
"""
        for chamada in ("", "FeedSEIProtocolos::getInstance()->indexarFeeds();",
                        "OutroInfraArray::indexarArrInfraDTO($itens);"):
            with self.subTest(chamada=chamada):
                fonte = self.rn_base(metodos % chamada)
                _, resultado = self.run_auditor("rn", self.write("MdTsItemRN.php", fonte))
                self.assertEqual({"T006"} if chamada else set(), self.codes(resultado))

    def test_rn_accepts_external_effect_after_controlled_return(self):
        methods = """
    public function salvarComNotificacao($objDTO)
    {
        $retorno = $this->cadastrar($objDTO);
        $client->request('POST', '/evento');
        return $retorno;
    }

    protected function cadastrarControlado($objDTO)
    {
        try {
            SessaoSEI::getInstance()->validarAuditarPermissao('md_ts_item_cadastrar', __METHOD__, $objDTO);
            $objBD = new MdTsItemBD($this->getObjInfraIBanco());
            return $objBD->cadastrar($objDTO);
        } catch (Exception $e) {
            throw new InfraException('Erro cadastrando.', $e);
        }
    }
"""
        path = self.write("MdTsItemRN.php", self.rn_base(methods))
        process, payload = self.run_auditor("rn", path)
        self.assertNotEqual(2, process.returncode)
        self.assertNotIn("T006", self.codes(payload))

        wrong_order = self.rn_base(methods.replace(
            "$retorno = $this->cadastrar($objDTO);\n        $client->request('POST', '/evento');",
            "$client->request('POST', '/evento');\n        $retorno = $this->cadastrar($objDTO);",
        ))
        path = self.write("MdTsWrongOrderRN.php", wrong_order.replace("MdTsItemRN", "MdTsWrongOrderRN").replace("MdTsItemBD", "MdTsWrongOrderBD"))
        process, payload = self.run_auditor("rn", path)
        self.assertEqual(2, process.returncode)
        self.assertIn("T006", self.codes(payload))

    def test_rn_blocks_direct_controlado_call_before_external_effect(self):
        methods = """
    public function salvarComNotificacao($objDTO)
    {
        $retorno = $this->cadastrarControlado($objDTO);
        $objEmail->notificar($retorno);
        return $retorno;
    }

    protected function cadastrarControlado($objDTO)
    {
        SessaoSEI::getInstance()->validarAuditarPermissao('md_ts_item_cadastrar', __METHOD__, $objDTO);
        $objBD = new MdTsItemBD($this->getObjInfraIBanco());
        return $objBD->cadastrar($objDTO);
    }
"""
        path = self.write("MdTsItemRN.php", self.rn_base(methods))
        process, payload = self.run_auditor("rn", path)
        self.assertEqual(2, process.returncode)
        self.assertIn("T006", self.codes(payload))

    def test_rn_blocks_external_effect_inside_controlado(self):
        methods = """
    protected function cadastrarControlado($objDTO)
    {
        try {
            SessaoSEI::getInstance()->validarAuditarPermissao('md_ts_item_cadastrar', __METHOD__, $objDTO);
            $objBD = new MdTsItemBD($this->getObjInfraIBanco());
            $retorno = $objBD->cadastrar($objDTO);
            $objEmail->notificar($retorno);
            return $retorno;
        } catch (Exception $e) {
            throw new InfraException('Erro cadastrando.', $e);
        }
    }
"""
        path = self.write("MdTsItemRN.php", self.rn_base(methods))
        process, payload = self.run_auditor("rn", path)
        self.assertEqual(2, process.returncode)
        self.assertIn("T006", self.codes(payload))

    def test_rn_does_not_treat_integracao_identifiers_as_external_effects(self):
        methods = """
    protected function cadastrarControlado($objDTO)
    {
        SessaoSEI::getInstance()->validarAuditarPermissao('md_ts_item_cadastrar', __METHOD__, $objDTO);
        $objDTO->setStrIntegracao('interna');
        $objDTO->validarDadosIntegracao();
        $objIntegracao = $objDTO->getStrIntegracao();
        return (new MdTsItemBD($this->getObjInfraIBanco()))->cadastrar($objDTO);
    }
"""
        path = self.write("MdTsItemRN.php", self.rn_base(methods))
        process, payload = self.run_auditor("rn", path)
        self.assertNotEqual(2, process.returncode, payload)
        self.assertNotIn("A001", self.codes(payload))
        self.assertNotIn("T006", self.codes(payload))

        external = methods.replace(
            "$objDTO->setStrIntegracao('interna');\n        $objDTO->validarDadosIntegracao();\n        $objIntegracao = $objDTO->getStrIntegracao();",
            "MdExternaIntegracao::sincronizar($objDTO);",
        )
        path = self.write("MdTsExternalRN.php", self.rn_base(external).replace("MdTsItemRN", "MdTsExternalRN").replace("MdTsItemBD", "MdTsExternalBD"))
        process, payload = self.run_auditor("rn", path)
        self.assertEqual(2, process.returncode)
        self.assertIn("T006", self.codes(payload))

    def test_rn_ignores_commented_audit_and_blocks_mail_and_http_in_controlado(self):
        commented = """
    protected function cadastrarControlado($objDTO)
    {
        // SessaoSEI::getInstance()->validarAuditarPermissao('md_ts_item_cadastrar', __METHOD__, $objDTO);
        return (new MdTsItemBD($this->getObjInfraIBanco()))->cadastrar($objDTO);
    }
"""
        path = self.write("MdTsItemRN.php", self.rn_base(commented))
        process, payload = self.run_auditor("rn", path)
        self.assertEqual(2, process.returncode)
        self.assertIn("A001", self.codes(payload))

        effects = {
            "mail": "mail('destino@example.test', 'Assunto', 'Mensagem');",
            "http_post": "$http->post('/evento', $objDTO);",
            "http_get": "$objHttp->get('/evento');",
            "http_request": "$httpClient->request('POST', '/evento');",
            "http_send": "$http->send($objRequest);",
            "generic_client_request": "$client->request('POST', '/evento');",
            "guzzle_client": "$transport = new GuzzleHttp\\Client();\n        $transport->post('/evento', $objDTO);",
            "curl": "curl_exec($handle);",
        }
        for name, effect in effects.items():
            with self.subTest(effect=name):
                methods = commented.replace(
                    "// SessaoSEI::getInstance()->validarAuditarPermissao('md_ts_item_cadastrar', __METHOD__, $objDTO);",
                    "SessaoSEI::getInstance()->validarAuditarPermissao('md_ts_item_cadastrar', __METHOD__, $objDTO);\n        " + effect,
                )
                path = self.write(f"MdTs{name.title().replace('_', '')}RN.php", self.rn_base(methods).replace("MdTsItemRN", f"MdTs{name.title().replace('_', '')}RN").replace("MdTsItemBD", f"MdTs{name.title().replace('_', '')}BD"))
                process, payload = self.run_auditor("rn", path)
                self.assertEqual(2, process.returncode)
                self.assertIn("T006", self.codes(payload))

    def test_rn_ignores_commented_read_audit(self):
        content = self.rn_base().replace(
            "SessaoSEI::getInstance()->validarAuditarPermissao('md_ts_item_consultar', __METHOD__, $objDTO);",
            "// SessaoSEI::getInstance()->validarAuditarPermissao('md_ts_item_consultar', __METHOD__, $objDTO);",
        )
        path = self.write("MdTsItemRN.php", content)
        process, payload = self.run_auditor("rn", path)
        self.assertEqual(2, process.returncode)
        self.assertIn("A003", self.codes(payload))

    def test_auditoria_exige_recurso_metodo_e_dados_na_mesma_chamada(self):
        for metodo, operacao, codigo in (("cadastrarControlado", "cadastrar", "A001"), ("listarConectado", "listar", "A003")):
            recurso = f"'md_ts_item_{operacao}'"
            for argumentos in (recurso, recurso + ", __METHOD__", recurso + ", null, $dto",
                               recurso + ", __METHOD__, null", recurso + ", __METHOD__, []",
                               recurso + " . '_extra', __METHOD__, $dto", "Outra::RECURSO, __METHOD__, $dto"):
                with self.subTest(metodo=metodo, argumentos=argumentos):
                    trecho = f"""
    const RECURSO = {recurso};
    protected function {metodo}($dto) {{
        $texto = "validarAuditarPermissao({recurso}, __METHOD__, $dto)";
        SessaoSEI::getInstance()->validarAuditarPermissao({argumentos});
    }}
"""
                    _, resultado = self.run_auditor("rn", self.write("MdTsItemRN.php", self.rn_base(trecho)))
                    self.assertIn(codigo, self.codes(resultado))

    def test_pares_compartilham_recurso_inteiro_inclusive_constante_local(self):
        for primario, secundario, sufixo, codigo in (
            ("listarConectado", "contarConectado", "listar", "A003"),
            ("consultarConectado", "bloquearControlado", "consultar", "A001"),
        ):
            for entidade in ("item", "outra"):
                with self.subTest(par=(primario, secundario), entidade=entidade):
                    fonte = self.rn_base(f"""
    private const RECURSO = "md_ts_item_{sufixo}";
    protected function {secundario}($dto) {{
        SessaoSEI::getInstance()->validarAuditarPermissao('md_ts_{entidade}_{sufixo}', __METHOD__, [$dto]);
    }}
""").replace("consultarConectado", primario).replace("'md_ts_item_consultar'", "self::RECURSO")
                    processo, resultado = self.run_auditor("rn", self.write("MdTsItemRN.php", fonte))
                    self.assertEqual(set() if entidade == "item" else {codigo}, self.codes(resultado))
                    self.assertEqual(0 if entidade == "item" else 2, processo.returncode, resultado)

    def test_sigla_da_instituicao_nao_comprova_sigla_do_modulo(self):
        for classe, recurso in (("MdAbcAnaCategoria", "md_ana_categoria_consultar"), ("PenItem", "pen_item_consultar")):
            with self.subTest(classe=classe):
                fonte = self.rn_base().replace("MdTsItem", classe).replace("md_ts_item_consultar", recurso)
                processo, resultado = self.run_auditor("rn", self.write(classe + "RN.php", fonte))
                self.assertEqual(1 if classe.startswith("Md") else 0, processo.returncode, resultado)
                self.assertFalse(self.codes(resultado))

    def test_constante_de_outra_classe_nao_comprova_recurso_local(self):
        fonte = self.rn_base().replace("'md_ts_item_consultar'", "self::CONSULTAR")
        fonte += "class Outra { const CONSULTAR = 'md_ts_item_consultar'; }\n"
        _, resultado = self.run_auditor("rn", self.write("MdTsItemRN.php", fonte))
        self.assertIn("A003", self.codes(resultado))

    def test_recurso_de_outra_entidade_nao_comprova_a_sigla_da_escrita(self):
        fonte = self.rn_base("""
    const CADASTRAR = 'md_ana_categoria_cadastrar';
    protected function cadastrarControlado($dto) {
        SessaoSEI::getInstance()->validarAuditarPermissao(self::CADASTRAR, __METHOD__, $dto);
    }
""").replace("MdTsItem", "MdAbcAnaCategoria").replace("md_ts_item_consultar", "md_abc_item_consultar")
        processo, resultado = self.run_auditor("rn", self.write("MdAbcAnaCategoriaRN.php", fonte))
        self.assertEqual(1, processo.returncode, resultado)
        self.assertEqual({"A001"}, self.codes(resultado, "avisos"))

    def test_rn_internal_helper_does_not_require_user_session(self):
        helper = """
    protected function sincronizarInterno($objDTO)
    {
        return $objDTO;
    }
"""
        path = self.write("MdTsItemRN.php", self.rn_base(helper))
        process, payload = self.run_auditor("rn", path)
        self.assertNotEqual(2, process.returncode)
        self.assertNotIn("A001", self.codes(payload))
        self.assertNotIn("A003", self.codes(payload))

    def test_rn_requires_all_persistence_before_first_external_effect(self):
        methods = """
    public function salvarComNotificacao($objDTO)
    {
        $this->cadastrar($objDTO);
        $objEmail->notificar($objDTO);
        $objBD = new MdTsItemBD($this->getObjInfraIBanco());
        return $objBD->alterar($objDTO);
    }

    protected function cadastrarControlado($objDTO)
    {
        SessaoSEI::getInstance()->validarAuditarPermissao('md_ts_item_cadastrar', __METHOD__, $objDTO);
        return (new MdTsItemBD($this->getObjInfraIBanco()))->cadastrar($objDTO);
    }
"""
        path = self.write("MdTsItemRN.php", self.rn_base(methods))
        process, payload = self.run_auditor("rn", path)
        self.assertEqual(2, process.returncode)
        self.assertIn("T006", self.codes(payload))

    def test_rn_requires_consultar_for_consultar_and_listar_for_listar(self):
        content = self.rn_base().replace("md_ts_item_consultar", "md_ts_item_listar")
        path = self.write("MdTsItemRN.php", content)
        process, payload = self.run_auditor("rn", path)
        self.assertEqual(2, process.returncode)
        self.assertIn("A003", self.codes(payload))

        listar_with_consultar = """
    protected function listarConectado($objDTO)
    {
        SessaoSEI::getInstance()->validarAuditarPermissao('md_ts_item_consultar', __METHOD__, $objDTO);
        $objBD = new MdTsItemBD($this->getObjInfraIBanco());
        return $objBD->listar($objDTO);
    }
"""
        path = self.write("MdTsItemRN.php", self.rn_base(listar_with_consultar))
        process, payload = self.run_auditor("rn", path)
        self.assertEqual(2, process.returncode)
        self.assertIn("A003", self.codes(payload))

    def test_rn_bloquear_shares_consultar_resource(self):
        bloquear_ok = """
    protected function bloquearControlado($objDTO)
    {
        SessaoSEI::getInstance()->validarAuditarPermissao('md_ts_item_consultar', __METHOD__, $objDTO);
        $objBD = new MdTsItemBD($this->getObjInfraIBanco());
        return $objBD->bloquear($objDTO);
    }
"""
        path = self.write("MdTsItemRN.php", self.rn_base(bloquear_ok))
        process, payload = self.run_auditor("rn", path)
        self.assertNotIn("A001", self.codes(payload))
        self.assertNotIn("A003", self.codes(payload))

        bloquear_listar = bloquear_ok.replace("md_ts_item_consultar", "md_ts_item_listar")
        path = self.write("MdTsItemRN.php", self.rn_base(bloquear_listar))
        process, payload = self.run_auditor("rn", path)
        self.assertEqual(2, process.returncode)
        self.assertIn("A001", self.codes(payload))

        bloquear_conectado = bloquear_listar.replace("bloquearControlado", "bloquearConectado")
        path = self.write("MdTsItemRN.php", self.rn_base(bloquear_conectado))
        process, payload = self.run_auditor("rn", path)
        self.assertIn("A003", self.codes(payload))
        self.assertIn("T001", self.codes(payload, "avisos"))

    def test_rn_requires_md_prefix_and_operation_suffix_without_class_equality(self):
        wrong_write = """
    protected function cadastrarControlado($objDTO)
    {
        SessaoSEI::getInstance()->validarAuditarPermissao('md_ts_item_listar', __METHOD__, $objDTO);
        $objBD = new MdTsItemBD($this->getObjInfraIBanco());
        return $objBD->cadastrar($objDTO);
    }
"""
        path = self.write("MdTsItemRN.php", self.rn_base(wrong_write))
        process, payload = self.run_auditor("rn", path)
        self.assertEqual(2, process.returncode)
        self.assertIn("A001", self.codes(payload))

        wrong_write_module = self.write(
            "MdTsWriteModuleRN.php",
            self.rn_base(wrong_write.replace("md_ts_item_listar", "md_zz_item_cadastrar")).replace("MdTsItemRN", "MdTsWriteModuleRN").replace("MdTsItemBD", "MdTsWriteModuleBD"),
        )
        process, payload = self.run_auditor("rn", wrong_write_module)
        self.assertEqual(2, process.returncode)
        self.assertIn("A001", self.codes(payload))

        wrong_read = self.write(
            "MdTsOutroRN.php",
            self.rn_base().replace("MdTsItemRN", "MdTsOutroRN").replace("MdTsItemBD", "MdTsOutroBD").replace("md_ts_item_consultar", "md_ts_outra_consultar"),
        )
        process, payload = self.run_auditor("rn", wrong_read)
        self.assertNotEqual(2, process.returncode, payload)
        self.assertNotIn("A003", self.codes(payload))

        invalid_prefix = self.write(
            "MdTsPrefixRN.php",
            self.rn_base().replace("MdTsItemRN", "MdTsPrefixRN").replace("MdTsItemBD", "MdTsPrefixBD").replace("md_ts_item_consultar", "ts_item_consultar"),
        )
        process, payload = self.run_auditor("rn", invalid_prefix)
        self.assertEqual(2, process.returncode)
        self.assertIn("A003", self.codes(payload))

        wrong_module = self.write(
            "MdTsWrongModuleRN.php",
            self.rn_base().replace("MdTsItemRN", "MdTsWrongModuleRN").replace("MdTsItemBD", "MdTsWrongModuleBD").replace("md_ts_item_consultar", "md_zz_item_consultar"),
        )
        process, payload = self.run_auditor("rn", wrong_module)
        self.assertEqual(1, process.returncode)
        self.assertIn("A003", self.codes(payload, "avisos"))

        for sigla, class_prefix in (("ia", "MdIa"), ("apt", "MdApt")):
            with self.subTest(sigla=sigla):
                write = f"""
    protected function cadastrarControlado($objDTO)
    {{
        SessaoSEI::getInstance()->validarAuditarPermissao('md_{sigla}_outra_entidade_cadastrar', __METHOD__, $objDTO);
        return (new {class_prefix}ItemBD($this->getObjInfraIBanco()))->cadastrar($objDTO);
    }}
"""
                content = self.rn_base(write).replace("MdTsItemRN", f"{class_prefix}ItemRN").replace("MdTsItemBD", f"{class_prefix}ItemBD").replace("md_ts_item_consultar", f"md_{sigla}_outra_entidade_consultar")
                path = self.write(f"{class_prefix}ItemRN.php", content)
                process, payload = self.run_auditor("rn", path)
                self.assertNotEqual(2, process.returncode, payload)
                self.assertNotIn("A001", self.codes(payload))
                self.assertNotIn("A003", self.codes(payload))


if __name__ == "__main__":
    unittest.main()
