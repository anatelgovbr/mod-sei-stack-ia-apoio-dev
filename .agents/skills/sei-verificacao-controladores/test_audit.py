"""Testes do auditor da skill sei-verificacao-controladores.

Independente de propósito: não importa helper de outra skill nem de pasta
compartilhada. A duplicação de andaime é o preço de a skill ser portável.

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
    "controladores": SKILLS / "sei-verificacao-controladores" / "audit.py",
}


class ControladoresAuditTest(unittest.TestCase):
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
        """Entrada que o auditor não consegue ler tem de bloquear, nunca passar.

        Detector falha verde: se ele não reconhece o arquivo, devolve PASS e
        parece que está tudo bem. Este teste existe em todas as skills de
        verificação, com a mesma forma, de propósito.
        """
        incompatible = self.write("arquivo.txt", "sem artefato")
        empty = self.work / "vazio"
        empty.mkdir()
        missing = self.work / "inexistente"
        for target in (missing, incompatible, empty):
            with self.subTest(target=target.name):
                process, payload = self.run_auditor("controladores", target)
                self.assertEqual(2, process.returncode)
                self.assertEqual("BLOCK", payload["verdict"])

    def test_auditor_blocks_when_eligible_parser_extracts_nothing(self):
        """Arquivo elegível do qual nada foi extraído também bloqueia."""
        target = self.write('MdTsIntegracao.php', '<?php class MdTsIntegracao extends SeiIntegracao {}')
        process, payload = self.run_auditor("controladores", target)
        self.assertEqual(2, process.returncode)
        self.assertEqual("BLOCK", payload["verdict"])

    @staticmethod
    def integracao_manual():
        manual = ROOT / "docs/manuais/sei/manual_md/sei_modulos_manual_dev_2_criacao_e_ativacao.md"
        return "<?php\n" + manual.read_text(encoding="utf-8").split("```php\n", 1)[1].split("```", 1)[0]

    def test_integracao_minima_do_manual_nao_e_controlador_aprovado_nem_ausente(self):
        target = self.write("AbcExemploIntegracao.php", self.integracao_manual())
        process, payload = self.run_auditor("controladores", target)
        self.assertEqual(0, process.returncode, payload)
        self.assertEqual("NOT_APPLICABLE", payload["verdict"])
        self.assertEqual("NOT_APPLICABLE", payload["results"][0]["status"])
        self.assertEqual({"arquivos": 1, "erros": 0, "avisos": 0}, payload["stats"])

        self.write(target.name, self.integracao_manual().replace("1.0.0", "function processarControladorAjax() {}"))
        _, payload = self.run_auditor("controladores", target)
        self.assertEqual("NOT_APPLICABLE", payload["verdict"])

        process, payload = self.run_auditor("controladores", f"{target},{self.work / 'InexistenteIntegracao.php'}")
        self.assertEqual(2, process.returncode, payload)
        self.assertIn("CI000", self.codes(payload))

        for body, expected in (("return [];", "PASS"), ("return ['token' => $strToken];", "WARN"),
                               ("return $this->listar();", "BLOCK")):
            with self.subTest(expected=expected):
                self.write("MdTsIntegracao.php", self.AJAX_TEMPLATE % (body, ""))
                _, payload = self.run_auditor("controladores", self.work)
                self.assertEqual(expected, payload["verdict"], payload)

    def test_integracao_inconclusiva_continua_bloqueada(self):
        simple = self.integracao_manual().rstrip()
        target = self.write("SeiIntegracao.php", simple.replace("AbcExemploIntegracao", "SeiIntegracao"))
        _, payload = self.run_auditor("controladores", target)
        self.assertIn("CI000", self.codes(payload))

        for name, source in {
            "vazia": "",
            "classe truncada": simple[:-1],
            "retorno quebrado": simple.replace("'1.0.0';", "'1.0.0'"),
            "nome diferente": simple.replace("AbcExemplo", "Outra"),
            "herança indireta": simple.replace("extends SeiIntegracao", "extends BaseIntegracao"),
            "trait": simple[:-1] + "use Portas; }",
            "getter duplicado": simple.replace("getVersao", "getNome"),
            "controlador não extraído": simple[:-1] + "public function &processarControladorAjax() {} }",
            "ação sem login": simple[:-1] + "public function obterAcoesExternasSemLogin() {return ['abc'];} }",
        }.items():
            with self.subTest(case=name):
                target = self.write("AbcExemploIntegracao.php", source)
                process, payload = self.run_auditor("controladores", target)
                self.assertEqual(2, process.returncode, payload)
                self.assertIn("CI000", self.codes(payload))

    def test_integracao_minima_nao_dispensa_endpoint_soap_separado(self):
        target = self.write("AbcExemploIntegracao.php", self.integracao_manual())
        endpoint = """<?php
class ExemploWS { %s }
$servidor = new SoapServer(null);
$servidor->setClass('ExemploWS');
"""
        self.write("ws/ExemploWS.php", endpoint % "public function listar() {}")
        process, payload = self.run_auditor("controladores", target)
        self.assertEqual(2, process.returncode, payload)
        self.assertEqual({"CI008"}, self.codes(payload))

        self.write("ws/ExemploWS.php", endpoint % "public function __call($nome, $params) {}")
        _, payload = self.run_auditor("controladores", target)
        self.assertEqual("PASS", payload["verdict"], payload)

        self.write("ws/ExemploWS.php", "<?php $servidor = new SoapServer(null);")
        _, payload = self.run_auditor("controladores", target)
        self.assertIn("CI000", self.codes(payload))

    def test_controller_ci1_requires_restrictive_pattern_in_method_body(self):
        template = """<?php
class MdTsIntegracao extends SeiIntegracao {
    public function tratarLinkSemAssinatura($strLink) {
        %s
    }
}
"""
        for name, statement in (
            ("permissive", "return preg_match('/.*/', $strLink) === 1;"),
            ("ungrouped_alternation", "return preg_match('/^md_ts_|qualquer$/', $strLink) === 1;"),
            ("commented", "// preg_match('/^md_ts_[a-z_]+$/', $strLink);\n        return true;"),
        ):
            with self.subTest(case=name):
                path = self.write(f"MdTs{name.title()}Integracao.php", template % statement)
                process, payload = self.run_auditor("controladores", path)
                self.assertEqual(2, process.returncode)
                self.assertIn("CI001", self.codes(payload))

        path = self.write("MdTsRestritivaIntegracao.php", template % "return preg_match('/^md_ts_[a-z_]+$/', $strLink) === 1;")
        process, payload = self.run_auditor("controladores", path)
        self.assertNotEqual(2, process.returncode, payload)
        self.assertNotIn("CI001", self.codes(payload))

        path = self.write("MdTsGroupedIntegracao.php", template % "return preg_match('/^(md_ts_a|md_ts_b)$/', $strLink) === 1;")
        process, payload = self.run_auditor("controladores", path)
        self.assertNotEqual(2, process.returncode, payload)
        self.assertNotIn("CI001", self.codes(payload))

    def test_controller_ci4_accepts_specific_relationships_and_rejects_unrelated_resource(self):
        template = """<?php
class MdRiIntegracao extends SeiIntegracao {
    public function processarControladorAjax() {
        switch ($strAcao) {
            case '%s':
                SessaoSEI::getInstance()->validarPermissao('%s');
                return $this->executar();
        }
    }
}
"""
        valid_cases = (
            ("md_ri_consultar_cpf", "md_ri_consultar"),
            ("md_ri_item_listar", "md_ri_item_consultar"),
            ("md_ri_item_excluir", "md_ri_item_remover"),
        )
        for index, (action, resource) in enumerate(valid_cases):
            with self.subTest(action=action, resource=resource):
                path = self.write(f"MdRiSpecific{index}Integracao.php", template % (action, resource))
                process, payload = self.run_auditor("controladores", path)
                self.assertNotEqual(2, process.returncode, payload)
                self.assertNotIn("CI004", self.codes(payload))

        path = self.write(
            "MdTsUnrelatedIntegracao.php",
            template.replace("MdRiIntegracao", "MdTsUnrelatedIntegracao") % ("md_ts_item_excluir", "md_ts_relatorio_listar"),
        )
        process, payload = self.run_auditor("controladores", path)
        self.assertEqual(2, process.returncode)
        self.assertIn("CI004", self.codes(payload))

    def test_controller_ci4_blocks_missing_case_authorization(self):
        content = """<?php
class MdTsIntegracao extends SeiIntegracao {
    public function processarControladorAjax() {
        switch ($strAcao) {
            case 'md_ts_item_listar':
                return $this->listar();
        }
    }
}
"""
        path = self.write("MdTsIntegracao.php", content)
        process, payload = self.run_auditor("controladores", path)
        self.assertEqual(2, process.returncode)
        self.assertIn("CI004", self.codes(payload))

        different_resource = content.replace(
            "return $this->listar();",
            "SessaoSEI::getInstance()->validarPermissao('md_ts_outra_acao');\n                return $this->listar();",
        )
        path = self.write("MdTsOutraIntegracao.php", different_resource.replace("MdTsIntegracao", "MdTsOutraIntegracao"))
        process, payload = self.run_auditor("controladores", path)
        self.assertEqual(2, process.returncode)
        self.assertIn("CI004", self.codes(payload))

        implausible_resource = content.replace(
            "return $this->listar();",
            "SessaoSEI::getInstance()->validarPermissao('md_zz_outra_acao');\n                return $this->listar();",
        )
        path = self.write("MdTsImplausivelIntegracao.php", implausible_resource.replace("MdTsIntegracao", "MdTsImplausivelIntegracao"))
        process, payload = self.run_auditor("controladores", path)
        self.assertEqual(2, process.returncode)
        self.assertIn("CI004", self.codes(payload))

    def test_controller_ci4_ignores_prior_switch_and_reports_case_line(self):
        valid = """<?php
class MdTsIntegracao extends SeiIntegracao {
    public function processarControladorAjax() {
        switch ($strFormato) { case 'json': break; }
        switch ($strAcao) {
            case 'md_ts_item_listar':
                SessaoSEI::getInstance()->validarPermissao('md_ts_item_consultar');
                return $this->listar();
        }
    }
}
"""
        path = self.write("MdTsSwitchIntegracao.php", valid)
        process, payload = self.run_auditor("controladores", path)
        self.assertNotEqual(2, process.returncode, payload)
        self.assertNotIn("CI004", self.codes(payload))

        missing = valid.replace(
            "SessaoSEI::getInstance()->validarPermissao('md_ts_item_consultar');",
            "// sem autorização",
        )
        path = self.write("MdTsCaseLineIntegracao.php", missing.replace("MdTsIntegracao", "MdTsCaseLineIntegracao"))
        process, payload = self.run_auditor("controladores", path)
        issue = next(error for error in payload["results"][0]["erros"] if error["codigo"] == "CI004")
        self.assertEqual(6, issue["linha"])

    def test_controller_ci4_requires_authorization_before_first_sink(self):
        template = """<?php
class MdTsIntegracao extends SeiIntegracao {
    public function processarControladorAjax() {
        switch ($strAcao) {
            case 'md_ts_item_listar':
                %s
                return $this->listar();
        }
    }
}
"""
        cases = {
            "commented": "// SessaoSEI::getInstance()->validarPermissao('md_ts_item_listar');",
            "later": "$this->registrar();\n                SessaoSEI::getInstance()->validarPermissao('md_ts_item_listar');",
        }
        for name, authorization in cases.items():
            with self.subTest(case=name):
                path = self.write(f"MdTs{name.title()}Integracao.php", template % authorization)
                process, payload = self.run_auditor("controladores", path)
                self.assertEqual(2, process.returncode)
                self.assertIn("CI004", self.codes(payload))

    def test_controller_ci4_uses_actual_dispatch_variable_and_grouped_cases(self):
        wrong_variable = """<?php
class MdTsIntegracao extends SeiIntegracao {
    public function processarControladorAjax() {
        switch ($strAcao) {
            case 'md_ts_item_listar':
                SessaoSEI::getInstance()->validarPermissao($strServico);
                return $this->listar();
        }
    }
}
"""
        path = self.write("MdTsWrongIntegracao.php", wrong_variable)
        process, payload = self.run_auditor("controladores", path)
        self.assertEqual(2, process.returncode)
        self.assertIn("CI004", self.codes(payload))

        grouped = wrong_variable.replace(
            "case 'md_ts_item_listar':",
            "case 'md_ts_item_listar':\n            case 'md_ts_item_consultar':",
        ).replace("$strServico", "$strAcao")
        path = self.write("MdTsGroupedIntegracao.php", grouped.replace("MdTsIntegracao", "MdTsGroupedIntegracao"))
        process, payload = self.run_auditor("controladores", path)
        self.assertNotEqual(2, process.returncode, payload)
        self.assertNotIn("CI004", self.codes(payload))

    AJAX_TEMPLATE = """<?php
class MdTsIntegracao extends SeiIntegracao {
    public function processarControladorAjax($strAcao) {
        switch ($strAcao) {
            case 'md_ts_item_listar':
                %s
        }
    }
%s}
"""
    RN_QUE_VALIDA = """<?php
class MdTsItemRN extends InfraRN {
    public static function getInstance() {
        return new self();
    }
    protected function listarConectado($str) {
        SessaoSEI::getInstance()->validarAuditarPermissao('md_ts_item_listar', __METHOD__, $str);
        return [];
    }
    public static function pesquisar($str) {
        SessaoSEI::getInstance()->validarPermissao('md_ts_item_listar');
        return [];
    }
    protected function consultarConectado($str) {
        return $this->listar($str);
    }
    protected function contarConectado($str) {
        return 0;
    }
    protected function listarDoUsuarioConectado($str) {
        return [SessaoSEIExterna::getInstance()->getNumIdUsuarioExterno()];
    }
}
"""
    RN_FILES = {"rn/MdTsItemRN.php": RN_QUE_VALIDA}
    INT_COM_RN = """<?php
class MdTsItemINT {
    public static function montar($str) {
        $objMdTsItemRN = new MdTsItemRN();
        return $objMdTsItemRN->listar($str);
    }
}
"""
    INT_DIRETO_NA_BD = """<?php
class MdTsItemINT {
    public static function montar($str) {
        $objMdTsItemBD = new MdTsItemBD(BancoSEI::getInstance());
        return $objMdTsItemBD->listar($str);
    }
}
"""

    UNIDADE_INT_COM_RN = """<?php
class UnidadeINT {
    public static function autoCompletarUnidades($str) {
        $objUnidadeRN = new UnidadeRN();
        return $objUnidadeRN->listarRN0127($str);
    }
}
"""
    UNIDADE_RN_QUE_VALIDA = """<?php
class UnidadeRN extends InfraRN {
    protected function listarRN0127Conectado($str) {
        SessaoSEI::getInstance()->validarAuditarPermissao('unidade_listar', __METHOD__, $str);
        return [];
    }
}
"""
    CONTATO_INT_DIRETO_NA_BD = """<?php
class ContatoINT {
    public static function montar($str) {
        $objContatoBD = new ContatoBD(BancoSEI::getInstance());
        return $objContatoBD->listar($str);
    }
}
"""

    def write_module(self, folder, controller, extra_files, core_files=None):
        """Grava o módulo em `<folder>/web/modulos/mdts` e os arquivos do core em `<folder>/web`."""
        for name, content in (core_files or {}).items():
            self.write(f"{folder}/web/{name}", content)
        for name, content in extra_files.items():
            self.write(f"{folder}/web/modulos/mdts/{name}", content)
        return self.write(f"{folder}/web/modulos/mdts/MdTsIntegracao.php", controller)

    @staticmethod
    def ci4_messages(payload, field="erros"):
        return [issue["mensagem"] for result in payload["results"] for issue in result[field] if issue["codigo"] == "CI004"]

    @staticmethod
    def drill(trails):
        return "; ".join(f"drill: {trail}" for trail in trails)

    def test_controller_ci4_accepts_action_that_reaches_rn_that_validates(self):
        """O drill para na RN que valida a permissão: o case que só chega à RN que valida dispensa validação própria."""
        int_em_duas_camadas = """<?php
class MdTsItemINT {
    public static function montar($str) {
        return self::filtrar($str);
    }
    private static function filtrar($str) {
        return MdTsItemRN::pesquisar($str);
    }
}
"""
        int_sem_execucao = """<?php
class MdTsItemINT {
    public static function montar($str) {
        SessaoSEI::getInstance()->setAtributo('md_ts_estado', $str);
        return '';
    }
}
"""
        int_com_construtor_promovido = """<?php
class MdTsItemINT {
    public function __construct(private MdTsItemRN $objMdTsItemRN) {
    }
    public function montar($str) {
        return $this->objMdTsItemRN->listar($str);
    }
}
"""
        rn_filha = """<?php
class MdTsItemFilhaRN extends MdTsItemRN {
}
"""
        metodo_com_rn = """    private function listarItens($str) {
        return (new MdTsItemRN())->listar($str);
    }
"""
        membros_com_rn = """    private MdTsItemRN $objMdTsItemRN;
    private $objRNAtribuido;

    public function __construct() {
        $this->objRNAtribuido = MdTsItemRN::getInstance();
    }

    private function obterRN(): MdTsItemRN {
        return new MdTsItemRN();
    }

    private function listarCom(MdTsItemRN $objMdTsItemRN, $str) {
        return $objMdTsItemRN->listar($str);
    }
"""
        core_int = {"int/UnidadeINT.php": self.UNIDADE_INT_COM_RN, "rn/UnidadeRN.php": self.UNIDADE_RN_QUE_VALIDA}
        cases = (
            ("rn_direta", "$objMdTsItemRN = new MdTsItemRN();\n                return $objMdTsItemRN->listar($str);", "", {}, {}),
            ("rn_sem_parenteses", "return (new MdTsItemRN)->listar($str);", "", {}, {}),
            ("rn_estatica", "return MdTsItemRN::pesquisar($str);", "", {}, {}),
            ("rn_que_delega_a_metodo_que_valida", "return (new MdTsItemRN())->consultar($str);", "", {}, {}),
            ("rn_herdada", "return (new MdTsItemFilhaRN())->listar($str);", "", {"rn/MdTsItemFilhaRN.php": rn_filha}, {}),
            ("get_instance", "return MdTsItemRN::getInstance()->listar($str);", "", {}, {}),
            ("atributo_tipado", "return $this->objMdTsItemRN->listar($str);", membros_com_rn, {}, {}),
            ("atributo_atribuido_no_construtor", "return $this->objRNAtribuido->listar($str);", membros_com_rn, {}, {}),
            ("retorno_tipado", "return $this->obterRN()->listar($str);", membros_com_rn, {}, {}),
            ("parametro_tipado", "return $this->listarCom(new MdTsItemRN(), $str);", membros_com_rn, {}, {}),
            ("construtor_promovido", "return (new MdTsItemINT(new MdTsItemRN()))->montar($str);", "", {"int/MdTsItemINT.php": int_com_construtor_promovido}, {}),
            ("int_do_modulo", "return MdTsItemINT::montar($str);", "", {"int/MdTsItemINT.php": self.INT_COM_RN}, {}),
            ("int_em_duas_camadas", "return MdTsItemINT::montar($str);", "", {"int/MdTsItemINT.php": int_em_duas_camadas}, {}),
            ("metodo_da_propria_classe", "return $this->listarItens($str);", metodo_com_rn, {}, {}),
            ("int_do_core", "return UnidadeINT::autoCompletarUnidades($str);", "", {}, core_int),
            ("sem_execucao", "$xml = InfraAjax::gerarXMLComplementosArray([]);\n                break;", "", {}, {}),
            ("int_sem_execucao", "return MdTsItemINT::montar($str);", "", {"int/MdTsItemINT.php": int_sem_execucao}, {}),
            ("funcao_sem_efeito", "$arrItens = array_map('trim', explode(',', $str));\n                $xml = json_encode([count($arrItens), sprintf('%d', 1), htmlspecialchars($str)]);\n                break;", "", {}, {}),
            ("corpo_da_requisicao", "$arrItem = json_decode(file_get_contents('php://input'), true);\n                return (new MdTsItemRN())->listar($arrItem);", "", {}, {}),
            ("funcao_com_efeito_depois_de_validar_no_case","SessaoSEI::getInstance()->validarPermissao('md_ts_item_listar');\n                readfile(DIR_SEI_TEMP . '/' . basename($str));\n                break;", "", {}, {}),
        )
        for name, case_body, methods, extra_files, core_files in cases:
            with self.subTest(case=name):
                path = self.write_module(name, self.AJAX_TEMPLATE % (case_body, methods), {**self.RN_FILES, **extra_files}, core_files)
                process, payload = self.run_auditor("controladores", path)
                self.assertNotEqual(2, process.returncode, payload)
                self.assertNotIn("CI004", self.codes(payload))

    def test_controller_ci4_blocks_action_without_proven_authorization(self):
        """Toda chamada do case precisa chegar a uma RN que valida; o CI004 mostra cada caminho que não chega."""
        int_em_ciclo = """<?php
class MdTsItemINT {
    public static function montar($str) {
        self::filtrar($str);
        $objMdTsItemBD = new MdTsItemBD(BancoSEI::getInstance());
        return $objMdTsItemBD->listar($str);
    }
    public static function filtrar($str) {
        return self::montar($str);
    }
}
"""
        bd_do_modulo = """<?php
class MdTsItemBD extends InfraBD {
    public function listar($str) {
        return [];
    }
}
"""
        contato_int_com_rn = """<?php
class ContatoINT {
    public static function montar($str) {
        return MdTsItemRN::pesquisar($str);
    }
}
"""
        int_que_grava_arquivo = """<?php
class MdTsItemINT {
    public static function montar($str) {
        file_put_contents(DIR_SEI_TEMP . '/' . basename($str), 'x');
        return MdTsItemRN::pesquisar($str);
    }
}
"""
        int_do_modulo_na_bd = {"int/MdTsItemINT.php": self.INT_DIRETO_NA_BD}
        cases = (
            ("funcao_do_php_no_case", "unlink(DIR_SEI_TEMP . '/' . basename(PaginaSEI::getInstance()->recuperarCampo('hdnArquivo')));\n                break;", {}, {},
             ["unlink() (função do PHP fora de RN)"]),
            ("funcao_com_barra_de_namespace", "\\unlink(DIR_SEI_TEMP . '/' . basename($str));\n                break;", {}, {},
             ["unlink() (função do PHP fora de RN)"]),
            ("funcao_do_php_na_int", "return MdTsItemINT::montar($str);", {"int/MdTsItemINT.php": int_que_grava_arquivo}, {},
             ["MdTsItemINT::montar -> file_put_contents() (função do PHP fora de RN)"]),
            ("funcao_desconhecida", "md_ts_apagar_item($str);\n                break;", {}, {},
             ["md_ts_apagar_item() (função do PHP fora de RN)"]),
            ("sql_direto_pelo_banco", "BancoSEI::getInstance()->executarSql('delete from md_ts_item');\n                break;", {}, {},
             ["BancoSEI::executarSql (SQL direto fora de RN)"]),
            ("bd_no_case", "$objMdTsItemBD = new MdTsItemBD(BancoSEI::getInstance());\n                return $objMdTsItemBD->listar($str);", {"bd/MdTsItemBD.php": bd_do_modulo}, {},
             ["MdTsItemBD::listar (BD)"]),
            ("int_direto_na_bd", "return MdTsItemINT::montar($str);", int_do_modulo_na_bd, {},
             ["MdTsItemINT::montar -> MdTsItemBD::listar (BD)"]),
            ("ciclo_sem_rn", "return MdTsItemINT::montar($str);", {"int/MdTsItemINT.php": int_em_ciclo}, {},
             ["MdTsItemINT::montar -> MdTsItemBD::listar (BD)"]),
            ("metodo_inexistente", "return MdTsItemINT::outro($str);", {"int/MdTsItemINT.php": self.INT_COM_RN}, {},
             ["MdTsItemINT::outro (método não encontrado)"]),
            ("classe_externa_sem_rn", "return (new SoapClient($strUrl))->consultar($str);", {}, {},
             ["SoapClient::consultar (classe não encontrada)"]),
            ("credencial_fora_do_web_service", "$objMdTsWS->validarPermissao();\n                return MdTsItemINT::montar($str);", int_do_modulo_na_bd, {},
             ["$objMdTsWS->validarPermissao() (classe não comprovada)", "MdTsItemINT::montar -> MdTsItemBD::listar (BD)"]),
            ("int_do_core_direto_na_bd", "return ContatoINT::montar($str);", {}, {"int/ContatoINT.php": self.CONTATO_INT_DIRETO_NA_BD},
             ["ContatoINT::montar -> ContatoBD::listar (BD)"]),
            ("int_nao_encontrada", "return UnidadeINT::autoCompletarUnidades($str);", {}, {},
             ["UnidadeINT::autoCompletarUnidades (classe não encontrada)"]),
            ("rn_sem_validacao", "return (new MdTsItemRN())->contar($str);", {}, {},
             ["MdTsItemRN::contar (RN sem validação de permissão)"]),
            ("get_instance_sem_validacao", "return MdTsItemRN::getInstance()->contar($str);", {}, {},
             ["MdTsItemRN::contar (RN sem validação de permissão)"]),
            ("rn_nao_encontrada", "return (new MdTsOutroRN())->listar($str);", {}, {},
             ["MdTsOutroRN::listar (RN não encontrada)"]),
            ("mediacao_parcial", "MdTsItemRN::pesquisar($str);\n                $objMdTsItemBD = new MdTsItemBD(BancoSEI::getInstance());\n                return $objMdTsItemBD->listar($str);",
             {"bd/MdTsItemBD.php": bd_do_modulo}, {}, ["MdTsItemBD::listar (BD)"]),
            ("duble_em_arquivo_com_outro_nome", "return MdTsItemINT::montar($str);", {"MdTsDubles.php": self.INT_COM_RN, **int_do_modulo_na_bd}, {},
             ["MdTsItemINT::montar -> MdTsItemBD::listar (BD)"]),
            ("duble_na_pasta_de_testes", "return ContatoINT::montar($str);", {"tests/ContatoINT.php": contato_int_com_rn}, {"int/ContatoINT.php": self.CONTATO_INT_DIRETO_NA_BD},
             ["ContatoINT::montar -> ContatoBD::listar (BD)"]),
        )
        for name, case_body, extra_files, core_files, trails in cases:
            with self.subTest(case=name):
                path = self.write_module(name, self.AJAX_TEMPLATE % (case_body, ""), {**self.RN_FILES, **extra_files}, core_files)
                process, payload = self.run_auditor("controladores", path)
                self.assertEqual(2, process.returncode, payload)
                self.assertEqual([self.drill(trails)], [message.partition("; ")[2] for message in self.ci4_messages(payload)])

    def test_controller_ci4_resolves_object_class_by_evidence(self):
        """O objeto injetado tem a classe comprovada pelo tipo declarado ou por onde foi instanciado; sem evidência, bloqueia."""
        template = """<?php
class MdTsIntegracao extends SeiIntegracao {
    private $objMdTsItemBD;

    public function __construct() {
        $this->objMdTsItemBD = new MdTsItemBD(BancoSEI::getInstance());
    }

    public function processarControladorAjax($strAcao) {
        switch ($strAcao) {
            case 'md_ts_item_listar':
                %s
        }
    }

    private function obterBD() {
        return new MdTsItemBD(BancoSEI::getInstance());
    }

    private function listarCom(MdTsItemBD $objMdTsItemBD) {
        return $objMdTsItemBD->listar(null);
    }

    private function listarSemTipo($objMdTsItem) {
        return $objMdTsItem->listar(null);
    }
}
"""
        cases = (
            ("atributo_atribuido_no_construtor", "return $this->objMdTsItemBD->listar($str);", ["MdTsItemBD::listar (BD)"]),
            ("objeto_devolvido_por_metodo", "$objMdTsItemBD = $this->obterBD();\n                return $objMdTsItemBD->listar($str);", ["MdTsItemBD::listar (BD)"]),
            ("cadeia_de_retorno", "return $this->obterBD()->listar($str);", ["MdTsItemBD::listar (BD)"]),
            ("parametro_tipado", "return $this->listarCom(null);", ["MdTsIntegracao::listarCom -> MdTsItemBD::listar (BD)"]),
            ("parametro_sem_tipo", "return $this->listarSemTipo(null);", ["MdTsIntegracao::listarSemTipo -> $objMdTsItem->listar() (classe não comprovada)"]),
            ("objeto_de_laco", "foreach ($arrObjMdTsItem as $objMdTsItem) {\n                    $objMdTsItem->excluir($str);\n                }\n                break;",
             ["$objMdTsItem->excluir() (classe não comprovada)"]),
        )
        for name, case_body, trails in cases:
            with self.subTest(case=name):
                path = self.write_module(name, template % case_body, {})
                process, payload = self.run_auditor("controladores", path)
                self.assertEqual(2, process.returncode, payload)
                self.assertEqual([self.drill(trails)], [message.partition("; ")[2] for message in self.ci4_messages(payload)])

    def test_controller_ci4_web_service_accepts_wsdl_or_system_credential(self):
        """No web service não há sessão: só devolver o WSDL ou validar a credencial do sistema autoriza; a RN não autoriza."""
        template = """<?php
class MdTsIntegracao extends SeiIntegracao {
    public function processarControladorWebServices($strServico) {
        $objMdTsWS = new MdTsWS();
        $strArq = null;
        switch ($strServico) {
            case 'md_ts_servico':
                %s
        }
        return $strArq;
    }
}
"""
        controlador_ws = """<?php
class MdTsControladorWS {
    public static function consultar() {
        $objMdTsItemBD = new MdTsItemBD(BancoSEI::getInstance());
        echo json_encode($objMdTsItemBD->listar(null));
    }
}
"""
        cases = (
            ("so_wsdl", "$strArq = 'servico.wsdl';\n                break;", None),
            ("credencial_do_sistema", "$objMdTsWS->validarPermissao();\n                MdTsControladorWS::consultar();\n                die;", None),
            ("sem_validacao", "MdTsControladorWS::consultar();\n                die;", ["MdTsControladorWS::consultar -> MdTsItemBD::listar (BD)"]),
            ("rn_sem_credencial", "MdTsItemRN::pesquisar(null);\n                die;", ["MdTsItemRN::pesquisar"]),
            ("recurso_no_web_service", "SessaoSEI::getInstance()->validarPermissao('md_ts_servico');\n                MdTsControladorWS::consultar();\n                die;",
             ["MdTsControladorWS::consultar -> MdTsItemBD::listar (BD)"]),
            ("funcao_do_php_sem_credencial", "readfile(DIR_SEI_TEMP . '/' . basename($strArquivo));\n                die;", ["readfile() (função do PHP fora de RN)"]),
            ("documentacao_em_arquivo_fixo", "readfile(dirname(__FILE__) . '/ws/mdts.html');\n                die;", None),
        )
        for name, case_body, trails in cases:
            with self.subTest(case=name):
                path = self.write_module(f"ws_{name}", template % case_body, {"ws/MdTsControladorWS.php": controlador_ws, **self.RN_FILES})
                process, payload = self.run_auditor("controladores", path)
                if trails:
                    self.assertEqual(2, process.returncode, payload)
                    self.assertEqual([self.drill(trails)], [message.partition("; ")[2] for message in self.ci4_messages(payload)])
                else:
                    self.assertNotIn("CI004", self.codes(payload))

    def test_controller_ci4_external_action_requires_session_user_filter(self):
        """Na sessão externa a permissão do SIP não vale: sem filtro pelo usuário da sessão no caminho, o auditor avisa."""
        template = """<?php
class MdTsIntegracao extends SeiIntegracao {
    public function obterAcoesAjaxExternasSemLogin() {
        return ['md_ts_publico_listar'];
    }

    public function processarControladorAjaxExterno($strAcaoAjax) {
        switch ($strAcaoAjax) {
            case '%s':
                %s
        }
    }
}
"""
        cases = (
            ("so_validar_permissao", "md_ts_item_listar", "SessaoSEIExterna::getInstance()->validarPermissao('md_ts_item_listar');\n                return MdTsItemRN::pesquisar($str);", True),
            ("rn_que_valida", "md_ts_item_listar", "return (new MdTsItemRN())->listar($str);", True),
            ("filtro_no_case", "md_ts_item_listar", "return MdTsItemRN::pesquisar(SessaoSEIExterna::getInstance()->getNumIdUsuarioExterno());", False),
            ("filtro_na_rn", "md_ts_item_listar", "return (new MdTsItemRN())->listarDoUsuario($str);", False),
            ("sem_execucao", "md_ts_item_listar", "$xml = InfraAjax::gerarXMLComplementosArray([]);\n                break;", False),
            ("acao_sem_login", "md_ts_publico_listar", "return (new MdTsItemRN())->listar($str);", False),
            ("funcao_do_php_sem_filtro", "md_ts_item_listar", "SessaoSEIExterna::getInstance()->validarPermissao('md_ts_item_listar');\n                unlink(DIR_SEI_TEMP . '/' . basename(PaginaSEIExterna::getInstance()->recuperarCampo('hdnArquivo')));\n                break;", True),
        )
        for name, action, case_body, warns in cases:
            with self.subTest(case=name):
                path = self.write_module(f"externo_{name}", template % (action, case_body), self.RN_FILES)
                process, payload = self.run_auditor("controladores", path)
                self.assertNotEqual(2, process.returncode, payload)
                self.assertEqual(warns, bool(self.ci4_messages(payload, "avisos")), payload)
                sem_login = [issue["mensagem"] for result in payload["results"] for issue in result["avisos"] if issue["codigo"] == "CI009"]
                self.assertEqual(1, len(sem_login), payload)
                self.assertIn("'md_ts_publico_listar' roda sem login", sem_login[0])

    def test_controller_ci8_soap_endpoint_goes_through_gateway(self):
        """Toda operação do WSDL passa pelo __call, que valida o sistema; método público com o nome da operação pula o gateway."""
        controller = """<?php
class MdTsIntegracao extends SeiIntegracao {
    public function processarControladorWebServices($strServico) {
        $strArq = null;
        switch ($strServico) {
            case 'md_ts_servico':
                $strArq = 'mdts.wsdl';
                break;
        }
        return $strArq;
    }
}
"""
        wsdl = """<?xml version="1.0"?>
<definitions xmlns="http://schemas.xmlsoap.org/wsdl/">
  <portType name="MdTsPort">
    <operation name="listar"/>
    <!-- <operation name="listarMonitorado"/> -->
  </portType>
</definitions>
"""
        util = """<?php
abstract class MdTsUtilWS extends InfraWS {
    public function __call($func, $params) {
        return $this->{$func . 'Monitorado'}(...$params);
    }
}
"""
        endpoint = """<?php
class MdTsWS extends %s {
%s
}

$servidorSoap = new SoapServer(%s, ['encoding' => 'ISO-8859-1']);
$servidorSoap->setClass("MdTsWS");
$servidorSoap->handle();
"""
        cases = (
            ("gateway_e_metodo_protegido", "MdTsUtilWS", "    protected function listarMonitorado($sigla) { return []; }", '"mdts.wsdl"', False, False),
            ("monitorado_publico", "MdTsUtilWS", "    public function listarMonitorado($sigla) { return []; }", '"mdts.wsdl"', False, True),
            ("operacao_publica", "MdTsUtilWS", "    public function listar($sigla) { return []; }", '"mdts.wsdl"', True, False),
            ("sem_gateway", "InfraWS", "    protected function listarMonitorado($sigla) { return []; }", '"mdts.wsdl"', True, False),
            ("sem_wsdl", "MdTsUtilWS", "    public function listarMonitorado($sigla) { return []; }", "null", True, False),
        )
        for name, parent, methods, wsdl_argument, blocks, warns in cases:
            with self.subTest(case=name):
                path = self.write_module(f"soap_{name}", controller, {
                    "ws/MdTsUtilWS.php": util, "ws/MdTsWS.php": endpoint % (parent, methods, wsdl_argument), "ws/mdts.wsdl": wsdl,
                })
                process, payload = self.run_auditor("controladores", path)
                self.assertEqual(blocks, "CI008" in self.codes(payload), payload)
                self.assertEqual(warns, "CI008" in self.codes(payload, "avisos"), payload)

    def test_controller_ci10_checks_input_and_output_along_the_drill(self):
        """Entrada crua e saída montada à mão no controlador e nos métodos que o drill percorre."""
        int_com_post = """<?php
class MdTsItemINT {
    public static function montar($str) {
        $numIdItem = $_POST['id_item'];
        return '<item id="' . $numIdItem . '">' . MdTsItemRN::pesquisar($numIdItem) . '</item>';
    }
}
"""
        cases = (
            ("request_no_case", "$numIdItem = $_REQUEST['id_item'];\n                return MdTsItemRN::pesquisar($numIdItem);", {},
             ["processarControladorAjax lê $_REQUEST"], []),
            ("post_na_int", "return MdTsItemINT::montar($str);", {"int/MdTsItemINT.php": int_com_post},
             ["MdTsItemINT::montar lê $_GET ou $_POST direto"], ["MdTsItemINT::montar concatena variável"]),
            ("echo_no_case", "echo MdTsItemRN::pesquisar($str);\n                break;", {},
             [], ["processarControladorAjax escreve a resposta com echo"]),
            ("entrada_normalizada", "return MdTsItemRN::pesquisar(PaginaSEI::POST('id_item'));", {}, [], []),
        )
        for name, case_body, extra_files, expected_errors, expected_warnings in cases:
            with self.subTest(case=name):
                path = self.write_module(f"es_{name}", self.AJAX_TEMPLATE % (case_body, ""), {**self.RN_FILES, **extra_files})
                process, payload = self.run_auditor("controladores", path)
                for field, expected in (("erros", expected_errors), ("avisos", expected_warnings)):
                    found = [issue["mensagem"] for result in payload["results"] for issue in result[field] if issue["codigo"] == "CI010"]
                    self.assertEqual(len(expected), len(found), payload)
                    for prefix, message in zip(expected, found):
                        self.assertTrue(message.startswith(prefix), message)

    def test_controller_ci5_warns_about_sensitive_payload(self):
        content = """<?php
class MdTsIntegracao extends SeiIntegracao {
    public function processarControladorAjax() {
        switch ($strAcao) {
            case 'md_ts_item_listar':
                SessaoSEI::getInstance()->validarPermissao('md_ts_item_listar');
                return ['token' => $strToken];
        }
    }
}
"""
        path = self.write("MdTsIntegracao.php", content)
        process, payload = self.run_auditor("controladores", path)
        self.assertEqual(1, process.returncode)
        self.assertIn("CI005", self.codes(payload, "avisos"))

    def test_controller_dispatch_cases_belong_to_expected_switch(self):
        content = """<?php
class MdTsIntegracao extends SeiIntegracao {
    public function processarControladorAjax() {
        switch ($strAcao) {}
        switch ($strFormato) { case 'md_ts_item_listar': return $this->listar(); }
    }
    public function processarControladorWebServices() {
        switch ($strServico) {}
        switch ($strFormato) { case 'md_ts_item_ws': return $this->executar(); }
    }
}
"""
        path = self.write("MdTsIntegracao.php", content)
        process, payload = self.run_auditor("controladores", path)
        self.assertEqual(2, process.returncode)
        self.assertTrue({"CI002", "CI003"}.issubset(self.codes(payload)))

    def test_controller_rules_do_not_accept_tokens_from_other_methods(self):
        content = """<?php
class MdTsIntegracao extends SeiIntegracao {
    public function auxiliar() {
        preg_match('/x/', 'x');
        switch ($strAcao) { case 'x': break; }
        switch ($strServico) { case 'x': break; }
    }
    public function tratarLinkSemAssinatura() {}
    public function processarControladorWebServices() {}
    public function processarControladorAjax() {}
}
"""
        path = self.write("MdTsIntegracao.php", content)
        process, payload = self.run_auditor("controladores", path)
        self.assertEqual(2, process.returncode)
        self.assertTrue({"CI001", "CI002", "CI003"}.issubset(self.codes(payload)))


if __name__ == "__main__":
    unittest.main()
