"""Testes do auditor da skill sei-verificacao-pagina.

Independente de proposito: nao importa helper de outra skill nem de pasta
compartilhada. A duplicacao de andaime e o preco de a skill ser portavel.

    python3 -m unittest test_audit
"""

import json
import re
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest


ROOT = Path(__file__).resolve().parents[3]
SKILLS = ROOT / ".agents" / "skills"
AUDITORS = {
    "pagina": SKILLS / "sei-verificacao-pagina" / "audit.py",
}


class PaginaAuditTest(unittest.TestCase):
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
    def page_base(extra=""):
        return f"""<?php
SessaoSEI::getInstance()->validarLink();
$strAcao = PaginaSEI::GET('acao');
SessaoSEI::getInstance()->validarPermissao($strAcao);
{extra}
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
                process, payload = self.run_auditor("pagina", target)
                self.assertEqual(2, process.returncode)
                self.assertEqual("BLOCK", payload["verdict"])

    def test_auditor_blocks_when_eligible_parser_extracts_nothing(self):
        """Arquivo elegivel do qual nada foi extraido tambem bloqueia."""
        target = self.write('md_ts_vazia_lista.php', '<?php')
        process, payload = self.run_auditor("pagina", target)
        self.assertEqual(2, process.returncode)
        self.assertEqual("BLOCK", payload["verdict"])

    def test_page_checks_order_action_coverage_and_every_action_link(self):
        content = """<?php
SessaoSEI::getInstance()->validarPermissao(PaginaSEI::GET('acao'));
SessaoSEI::getInstance()->validarLink();
$ok = SessaoSEI::getInstance()->assinarLink('controlador.php?acao=md_ts_item_listar');
$bad = 'controlador.php?acao=md_ts_item_consultar';
switch ($strAcao) {
    case 'md_ts_item_listar': break;
    case 'md_ts_item_consultar': break;
}
"""
        path = self.write("md_ts_ordem_lista.php", content)
        process, payload = self.run_auditor("pagina", path)
        self.assertEqual(2, process.returncode)
        self.assertIn("P002", self.codes(payload))
        self.assertIn("P004", self.codes(payload))

    def test_page_detects_static_actions_but_ignores_validation_and_declarations(self):
        static_action = self.write(
            "md_ts_static_lista.php",
            self.page_base().replace("<?php\n", "<?php\nMdTsItemINT::cadastrar($objDTO);\n"),
        )
        process, payload = self.run_auditor("pagina", static_action)
        self.assertEqual(2, process.returncode)
        self.assertTrue({"P001", "P002"}.issubset(self.codes(payload)))

        harmless = self.write(
            "md_ts_validation_lista.php",
            self.page_base().replace(
                "<?php\n",
                "<?php\nclass Auxiliar { public static function processar($objDTO) {} }\nMdTsValidador::validar($objDTO);\n$bolVazia = InfraString::isBolVazia('');\n",
            ),
        )
        process, payload = self.run_auditor("pagina", harmless)
        self.assertNotEqual(2, process.returncode, payload)
        self.assertNotIn("P001", self.codes(payload))
        self.assertNotIn("P002", self.codes(payload))

    def test_page_guards_precede_actions_and_multiline_signed_links_are_covered(self):
        before_guards = self.write(
            "md_ts_pre_guard_lista.php",
            self.page_base().replace("<?php\n", "<?php\n$objRN->cadastrar($objDTO);\n"),
        )
        process, payload = self.run_auditor("pagina", before_guards)
        self.assertEqual(2, process.returncode)
        self.assertTrue({"P001", "P002"}.issubset(self.codes(payload)))

        signed = self.write(
            "md_ts_signed_lista.php",
            self.page_base("""
$strLink = SessaoSEI::getInstance()->assinarLink(
    'controlador.php?acao=md_ts_item_listar'
);
switch ($strAcao) {
    case 'md_ts_item_listar':
        break;
}
"""),
        )
        process, payload = self.run_auditor("pagina", signed)
        self.assertNotEqual(2, process.returncode, payload)
        self.assertNotIn("P004", self.codes(payload))
        self.assertNotIn("P010", self.codes(payload))

    def test_page_ignores_commented_guards_without_masking_strings(self):
        content = """<?php
// SessaoSEI::getInstance()->validarLink();
# SessaoSEI::getInstance()->validarPermissao($strAcao);
/* SessaoSEI::getInstance()->validarLink(); */
$texto = '// validarLink() dentro de string';
"""
        path = self.write("md_ts_comentada_lista.php", content)
        process, payload = self.run_auditor("pagina", path)
        self.assertEqual(2, process.returncode)
        self.assertTrue({"P001", "P002"}.issubset(self.codes(payload)))

    def test_page_p4_blocks_unsigned_form_action_and_allows_signed(self):
        unsigned_cases = {
            "posterior": '<form action="controlador.php?x=1&amp;acao=md_ts_salvar">',
            "sem_aspas": '<form action=controlador.php?acao=md_ts_salvar>',
            "texto": '<form action="controlador.php?acao=md_ts_salvar&texto=assinarLink">',
            "literal": '<form id="frmItem" method="post" action="controlador.php?acao=md_ts_item_cadastrar"></form>',
            "php_short_echo": """<form id="frmItem" method="post" action="<?='controlador.php?acao=md_ts_item_cadastrar'?>"></form>""",
            "php_echo_concat": """<form id="frmItem" method="post" action="<?php echo 'controlador.php?acao=' . $_GET['acao']; ?>"></form>""",
            "gt_in_prev_attr": '<form id="frmItem" onsubmit="return a > 0;" method="post" action="controlador.php?acao=md_ts_item_cadastrar"></form>',
            "php_in_prev_attr": '<form id="frmItem" onsubmit="<?=$strOnSubmit?>" method="post" action="controlador.php?acao=md_ts_item_cadastrar"></form>',
            "signed_href_before": '<a href="<?=SessaoSEI::getInstance()->assinarLink(\'controlador.php?acao=md_ts_x\')?>">X</a>\n<form id="frmItem" method="post" action="controlador.php?acao=md_ts_item_cadastrar"></form>',
        }
        for name, html in unsigned_cases.items():
            with self.subTest(case=name):
                unsigned = self.write(
                    f"md_ts_form_sem_assinatura_{name}_cadastro.php",
                    self.page_base(html),
                )
                process, payload = self.run_auditor("pagina", unsigned)
                self.assertEqual(2, process.returncode, payload)
                self.assertEqual("BLOCK", payload["verdict"])
                self.assertIn("P004", self.codes(payload))

        signed_html = """<form id="frmItem" method="post" action="<?=SessaoSEI::getInstance()->assinarLink('controlador.php?acao=md_ts_item_cadastrar')?>"></form>"""
        signed = self.write("md_ts_form_assinado_cadastro.php", self.page_base(signed_html))
        process, payload = self.run_auditor("pagina", signed)
        self.assertNotIn("P004", self.codes(payload), payload)

        # Garante que o caso signed foi realmente extraido pelo parser (nao passou por falha silenciosa).
        import importlib.util
        from pathlib import Path
        spec = importlib.util.spec_from_file_location("pagina_audit", Path(__file__).with_name("audit.py"))
        mod = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(mod)
        encontrados = list(mod.iterar_form_actions(signed_html))
        self.assertEqual(1, len(encontrados), encontrados)
        self.assertIn("assinarLink", encontrados[0]["action"])

    def test_guardas_e_destinos_por_acao(self):
        import audit
        base = self.page_base()
        for fonte in [
            base + 'switch ($strAcao) { case "a": break; case "b": break; }',
            base + '<!-- <form action="controlador.php?acao=teste"> -->',
            base + '$url = SessaoSEI::getInstance()->assinarLink("controlador.php?acao=teste"); ?> <form action="<?= $url ?>">',
        ]:
            self.assertIsNone(audit.validar_p4(fonte))
        for fonte in [
            base + '<a href="<?= SessaoSEI::getInstance()->assinarLink(\'controlador.php?acao=ok\') ?>">X</a><a href="controlador.php?acao=erro">Y</a>',
            base + '$url = SessaoSEI::getInstance()->assinarLink("controlador.php?acao=teste"); $url = "controlador.php?acao=erro"; ?> <form action="<?= $url ?>">',
        ]:
            self.assertEqual("P004", audit.validar_p4(fonte)["codigo"])
        fonte = """<?php
SessaoSEI::getInstance()->validarLink();
switch ($strAcao) {
 case 'a': SessaoSEI::getInstance()->validarPermissao($strAcao); break;
 case 'b': break;
}"""
        self.assertEqual("P002", audit.validar_p2(fonte)["codigo"])

    def test_revisao_destino_e_guarda_condicional(self):
        import audit
        for html in ('<form data-action="controlador.php?acao=teste" action="outra.php">',
                     '<span title="controlador.php?acao=teste">Texto</span>'):
            self.assertIsNone(audit.validar_p4(html))
        for html in ('<a href="pagina.php?x=1&amp;acao=teste">X</a>',
                     '<script>form.action = "pagina.php?acao=teste";</script>',
                     '<a href=controlador.php?acao=teste>X</a>',
                     '<form action="<?= SessaoSEI::getInstance()->assinarLink(\'controlador.php?acao=teste\') . \'&x=1\' ?>">'):
            self.assertEqual("P004", audit.validar_p4(html)["codigo"])
        self.assertIsNone(audit.validar_p4('<a href="<?= $url ?>">X</a>'))
        condicional = """<?php
if ($condicao) SessaoSEI::getInstance()->validarLink();
SessaoSEI::getInstance()->validarPermissao($strAcao);
$objRN->cadastrar($objDTO);"""
        self.assertEqual("P001", audit.validar_p1(condicional)["codigo"])

    def test_php_e_javascript_tem_escopos_distintos(self):
        import audit
        fonte = self.page_base().replace("<?php", "<?php try {") + """
} catch (Exception $e) { PaginaSEI::getInstance()->processarExcecao($e); }
?>
<script>
objTabela.remover = function (arr) { return true; };
<?php if ($bolAtivo) { ?> objTabela.alterar = function (arr) {}; <?php } ?>
</script>"""
        self.assertEqual([], audit._guardas(fonte))
        self.assertEqual("P001", audit.validar_p1("<?php function auxiliar() {" + self.page_base()[5:] + "}")["codigo"])
        for permissao in ("", "'md_ts_outra_listar'"):
            pagina = self.page_base("switch ($strAcao) { case 'md_ts_item_listar': break; }")
            pagina = pagina.replace("validarPermissao($strAcao)", f"validarPermissao({permissao})")
            self.assertEqual("P002", audit.validar_p2(pagina)["codigo"])

    def test_assinatura_no_destino_final(self):
        import audit
        guardar = "$url = 'controlador.php?acao=md_ts_listar';"
        assinar = "$link = SessaoSEI::getInstance()->assinarLink($url);"
        for destino in ('<a href="<?= $link ?>">OK</a>', '<form action="<?= $link ?>">'):
            self.assertIsNone(audit.validar_p4(self.page_base(guardar + assinar + "?>" + destino)))
            self.assertEqual("P004", audit.validar_p4(self.page_base(guardar + "?>" + destino.replace("$link", "$url")))["codigo"])
        html = """<a href="<?= SessaoSEI::getInstance()->assinarLink('controlador.php?acao=teste') . '&x=1' ?>">X</a>"""
        self.assertEqual("P004", audit.validar_p4(html)["codigo"])
        self.assertIsNone(audit.validar_p4("<p>Texto de exemplo 'controlador.php?acao=teste'</p>"))

    def test_link_nulo_e_ancora_com_atributos_php(self):
        import audit
        base = self.page_base().replace("validarLink()", "validarLink(null)")
        self.assertIsNone(audit.validar_p1(base))
        self.assertEqual("P001", audit.validar_p1(base.replace("validarLink(null)", "validarLink($outro)"))["codigo"])
        html = """<a href="<?= SessaoSEI::getInstance()->assinarLink('controlador.php?acao=teste') . '" tabindex="' . PaginaSEI::getInstance()->getProxTabTabela() ?>">X</a>"""
        self.assertIsNone(audit.validar_p4(html))
        self.assertIsNone(audit.validar_p4(self.page_base("$url = '#topo'; ?> <a href=\"<?= $url ?>\">X</a>")))
        self.assertIsNone(audit.validar_p4(self.page_base("$url = 'controlador.php?acao=teste'; $link = SessaoSEI::getInstance()->assinarLink($url); ?> <a href=\"<?= $link ?>\">X</a>")))
        self.assertEqual("P004", audit.validar_p4(self.page_base("$url = 'controlador.php?acao=teste'; $link = SessaoSEI::getInstance()->assinarLink($url); ?> <a href=\"<?= $url ?>\">X</a>"))["codigo"])

    CATCH = "} catch (Exception $e) { PaginaSEI::getInstance()->processarExcecao($e); }"

    def test_guarda_no_try_vale_depois_dele_quando_o_catch_encerra(self):
        """O capitulo 4 valida dentro do try. montarPaginaErro termina em die."""
        import audit
        guardas = self.page_base().removeprefix("<?php\n")
        consulta = "\n$arr = $objRN->listar($objDTO);"
        casos = {
            "processarExcecao": ("try {" + guardas + self.CATCH, []),
            "throw": ("try {" + guardas + "} catch (Exception $e) { throw $e; }", []),
            "catch vazio": ("try {" + guardas + "} catch (Exception $e) {}", ["P001", "P002"]),
            "catch condicional": ("try {" + guardas + "} catch (Exception $e) { if ($x) die; }", ["P001", "P002"]),
            "segundo catch vazio": ("try {" + guardas + self.CATCH + " catch (Error $e) {}", ["P001", "P002"]),
            "finally": ("try {" + guardas + self.CATCH + " finally { $x = 1; }", ["P001", "P002"]),
            "barra de progresso": ("PaginaSEI::getInstance()->prepararBarraProgresso('A'); try {" + guardas + self.CATCH,
                                   ["P001", "P002"]),
            "validacao antes da guarda": ("try { if ($x) { $objErro->lancarValidacao('A'); }" + guardas + self.CATCH,
                                          ["P001", "P002"]),
            "guarda condicional": ("try { if ($x) {" + guardas + "}" + self.CATCH, ["P001", "P002"]),
        }
        for caso, (inicio, esperado) in casos.items():
            with self.subTest(caso=caso):
                self.assertEqual(esperado, [e["codigo"] for e in audit._guardas("<?php " + inicio + consulta)])

    def test_recurso_diferente_da_acao_so_bloqueia_escrita(self):
        """O capitulo 4 diz que a acao normalmente corresponde ao recurso."""
        import audit
        def guardas(acao, recurso, corpo="break;"):
            fonte = self.page_base("switch ($strAcao) { case '" + acao + "': " + corpo + " }")
            return [(e["codigo"], bool(e.get("aviso"))) for e in
                    audit._guardas(fonte.replace("validarPermissao($strAcao)", "validarPermissao('" + recurso + "')"))]

        self.assertEqual([], guardas("md_ts_item_listar", "md_ts_item_listar"))
        self.assertEqual([], guardas("md_ts_item_listar", "md_ts_item_listar", "switch ($tipo) { case 'P': break; } break;"))
        self.assertEqual([("P002", True)], guardas("md_ts_ods", "md_ts_recurso"))
        self.assertEqual([("P002", False)], guardas("md_ts_item_excluir", "md_ts_item_listar"))
        self.assertEqual([("P002", True)], guardas("md_ts_item_listar", "md_ts_item_list"))
        # Uma segunda permissao soma: nao estreita a que cobre a acao recebida.
        fonte = self.page_base("SessaoSei::getInstance()->validarPermissao('md_ts_item_listar');"
                               "switch ($strAcao) { case 'md_ts_item_excluir': break; }")
        self.assertEqual([], audit._guardas(fonte))
        self.assertEqual("P002", audit.validar_p2(fonte.replace("validarPermissao($strAcao)", "validarPermissao('md_ts_x')"))["codigo"])

    def test_pagina_externa_usa_a_sessao_externa(self):
        """SessaoSEIExterna::validarPermissao sempre devolve true: a prova e o filtro pelo usuario externo."""
        import audit
        base = """<?php
SessaoSEIExterna::getInstance()->validarLink();
SessaoSEIExterna::getInstance()->validarPermissao($_GET['acao']);
{}
switch ($_GET['acao']) {{ case 'md_ts_item_listar': $objRN->listar($objDTO); break; }}
?><form action="<?= SessaoSEIExterna::getInstance()->assinarLink('controlador_externo.php?acao=md_ts_item_listar') ?>">"""
        filtro = "$objDTO->setNumIdUsuario(SessaoSEIExterna::getInstance()->getNumIdUsuarioExterno());"
        for inicio, aviso in ((filtro, True), ("", False)):
            with self.subTest(filtro=bool(inicio)):
                fonte = base.format(inicio)
                self.assertEqual([("P002", aviso)], [(e["codigo"], bool(e.get("aviso"))) for e in audit._guardas(fonte)])
                self.assertIsNone(audit.validar_p4(fonte))

    def test_p4_aceita_involucro_e_url_base_assinada(self):
        import audit
        assinado = "SessaoSEI::getInstance()->assinarLink('controlador.php?acao=md_ts_item_listar')"
        for involucro in ("PaginaSEI::getInstance()->formatarXHTML({})", "PaginaSEI::tratarHTML({})"):
            for html in ('<form action="<?= {} ?>">', "<?php $s = '<a href=\"' . {} . '\" title=\"X\">X</a>';"):
                with self.subTest(involucro=involucro, html=html):
                    self.assertIsNone(audit.validar_p4(html.format(involucro.format(assinado))))
                    cru = involucro.format("'controlador.php?acao=md_ts_item_listar'")
                    self.assertEqual("P004", audit.validar_p4(html.format(cru))["codigo"])
                    self.assertEqual("P004", audit.validar_p4(html.format(involucro.format(assinado) + " . '&x=1'"))["codigo"])
        base = "$strUrl = 'controlador.php?acao=md_ts_item_';"
        uso = "$a = SessaoSEI::getInstance()->assinarLink($strUrl . 'excluir&acao_origem=' . $strAcao);"
        self.assertIsNone(audit.validar_p4(self.page_base(base + uso)))
        acrescimo = "$strUrl .= '&id=' . $numId; $a = SessaoSei::getInstance()->assinarLink($strUrl);"
        self.assertIsNone(audit.validar_p4(self.page_base(base + acrescimo)))
        propria = "$strUrl = SessaoSEI::getInstance()->assinarLink($strUrl);"
        self.assertIsNone(audit.validar_p4(self.page_base(base + propria + '?><form action="<?= $strUrl ?>">')))
        self.assertEqual("P004", audit.validar_p4(self.page_base(base + "$strUrl = $strUrl . 'listar';"))["codigo"])
        for cru in ("$b = $strUrl . 'listar';", ""):
            with self.subTest(cru=cru):
                fonte = base + (uso + cru if cru else "")
                self.assertEqual("P004", audit.validar_p4(self.page_base(fonte))["codigo"])

    def test_p15_so_acusa_barra_com_tecla(self):
        """O esqueleto do capitulo 4 repassa $arrComandos e nao tem tecla de atalho."""
        import audit
        barra = "PaginaSEI::getInstance()->montarBarraComandosInferior($arrComandos);"
        botao = "$arrComandos[] = '<button type=\"button\" id=\"btnNovo\" onclick=\"novo();\" {} class=\"infraButton\">Novo</button>';"
        rotulo = '?><label accesskey="N"><span class="infraTeclaAtalho">N</span>ome:</label><?php '
        for trecho, esperado in (("$arrComandos = [];", False), (botao.format(""), False), (botao.format('accesskey=""'), False),
                                 (rotulo, False), (botao.format('accesskey="N"'), True),
                                 (botao.format('accesskey="N"').replace("$arrComandos[] =", "$strBotao =") + "$arrComandos[] = $strBotao;", True),
                                 (botao.format('accesskey=""').replace("[] =", " = [").replace("</button>';", "</button>', '<button accesskey=\"N\">Novo</button>'];"), True),
                                 ("$arrComandos[] = MdTsItemINT::montarBotaoNovo();", True)):
            with self.subTest(trecho=trecho):
                contextuais, _ = audit.validar_atalhos(self.page_base(trecho + barra))
                self.assertEqual(esperado, "P015" in [e["codigo"] for e in contextuais])

    def test_page_p5_and_p10_block(self):
        cases = {
            "p5": ("$valor = $_REQUEST['valor'];", "P005"),
            "p10": ('<a href="controlador.php?acao=md_ts_item_excluir">Excluir</a>', "P010"),
        }
        for name, (extra, code) in cases.items():
            with self.subTest(rule=name):
                path = self.write(f"md_ts_item_{name}_lista.php", self.page_base(extra))
                process, payload = self.run_auditor("pagina", path)
                self.assertEqual(2, process.returncode)
                self.assertIn(code, self.codes(payload))

    def test_page_p6_and_p8_severity_follows_action_context(self):
        """P6 e P8 bloqueiam pagina nova, avisam em preexistente, e sem a flag valem como preexistente."""
        cases = {
            "p6": ("$valor = $_POST['valor'];", "P006"),
            "p8": ("echo $strNome;", "P008"),
        }
        for name, (extra, code) in cases.items():
            path = self.write(f"md_ts_item_{name}_lista.php", self.page_base(extra))

            with self.subTest(rule=name, contexto="nova"):
                process, payload = self.run_auditor("pagina", path, "--pagina", "nova")
                self.assertEqual(2, process.returncode)
                self.assertIn(code, self.codes(payload))

            with self.subTest(rule=name, contexto="existente"):
                process, payload = self.run_auditor("pagina", path, "--pagina", "existente")
                self.assertEqual(1, process.returncode)
                self.assertIn(code, self.codes(payload, "avisos"))

            with self.subTest(rule=name, contexto="padrao"):
                process, payload = self.run_auditor("pagina", path)
                self.assertEqual(1, process.returncode)
                self.assertIn(code, self.codes(payload, "avisos"))

    def test_page_p8_tracks_sanitized_dynamic_and_indirect_assignments(self):
        sanitized = self.write(
            "md_ts_sanitized_lista.php",
            self.page_base("$strNome = PaginaSEI::tratarHTML(PaginaSEI::GET('nome'));\necho $strNome;"),
        )
        process, payload = self.run_auditor("pagina", sanitized)
        self.assertNotEqual(2, process.returncode, payload)
        self.assertNotIn("P008", self.codes(payload))

        dynamic = self.write(
            "md_ts_dynamic_lista.php",
            self.page_base("$strNome = PaginaSEI::GET('nome');\necho $strNome;"),
        )
        process, payload = self.run_auditor("pagina", dynamic)
        # entrada HTTP sem tratarHTML(): so avisa porque o contexto padrao e
        # pagina preexistente, conforme test_page_p6_and_p8_severity_follows_action_context
        self.assertEqual(1, process.returncode)
        self.assertIn("P008", self.codes(payload, "avisos"))

        indirect = self.write(
            "md_ts_indirect_lista.php",
            self.page_base("$strNome = montarNome();\necho $strNome;"),
        )
        process, payload = self.run_auditor("pagina", indirect)
        self.assertEqual(1, process.returncode)
        self.assertIn("P008", self.codes(payload, "avisos"))

    def test_page_p9_distinguishes_confirmed_flow_from_heuristic(self):
        blocked = self.write(
            "md_ts_fluxo_lista.php",
            self.page_base("const html = responseText;\ndocument.getElementById('x').innerHTML = html;"),
        )
        process, payload = self.run_auditor("pagina", blocked)
        self.assertEqual(2, process.returncode)
        self.assertIn("P009", self.codes(payload))

        warning = self.write(
            "md_ts_heuristica_lista.php",
            self.page_base("document.getElementById('x').innerHTML = markup;"),
        )
        process, payload = self.run_auditor("pagina", warning)
        self.assertEqual(1, process.returncode)
        self.assertIn("P009", self.codes(payload, "avisos"))

    @staticmethod
    def shortcut_codes():
        return {"P011", "P012", "P013", "P014", "P015", "P016"}

    def test_shortcut_catalog_matches_reference(self):
        import audit

        reference = (ROOT / ".agents/references/padrao-interacao-telas-sei.md").read_text(encoding="utf-8")
        excluded = reference.split("### Lista de exclusão de teclas de atalho de botões")[1].split("###")[0]
        self.assertEqual(set(re.findall(r"`([A-Z])`", excluded)), {k.upper() for k in audit.TECLAS_EXCLUIDAS})
        table = reference.split("### Botões recorrentes e teclas de atalho predefinidas")[1].split("\n\n")[1]
        commands = {}
        for names, key in re.findall(r"^\| ([^|]+) \| `([A-Za-z])`", table, re.M):
            for name in names.split(", "):
                self.assertNotIn(name, commands)
                self.assertIn(key.lower(), name.lower())
                self.assertNotIn(key.lower(), audit.TECLAS_EXCLUIDAS)
                commands[name] = key
        self.assertEqual(commands, audit.LETRA_PADRAO_COMANDO)

    def test_page_shortcut_rules_follow_action_context(self):
        """P11 a P15 bloqueiam pagina nova e avisam em preexistente, como P6 e P8."""
        cases = {
            "p11": ("$arrComandos[] = '<button type=\"button\" accesskey=\"D\" id=\"btnDetalhar\" class=\"infraButton\"><span class=\"infraTeclaAtalho\">D</span>etalhar</button>';", "P011"),
            "p12": ("$arrComandos[] = '<button type=\"button\" accesskey=\"Fechar\" id=\"btnFechar\" class=\"infraButton\">Fechar</button>';", "P012"),
            "p13": ("$arrComandos[] = '<button type=\"button\" accesskey=\"N\" id=\"btnNovo\" class=\"infraButton\">Novo <span class=\"infraTeclaAtalho\">G</span>rupo</button>';", "P013"),
            "p14": ("$arrComandos[] = '<button type=\"button\" accesskey=\"o\" id=\"btnVoltar\" class=\"infraButton\">V<span class=\"infraTeclaAtalho\">o</span>ltar</button>';", "P014"),
            "p14_onclick_php": ("$arrComandos[] = '<button type=\"button\" accesskey=\"s\" id=\"btnCancelar\" onclick=\"location.href=\\''.SessaoSEI::getInstance()->assinarLink('controlador.php?acao=x').'\\';\" class=\"infraButton\">Can<span class=\"infraTeclaAtalho\">c</span>elar</button>';", "P014"),
            "p14_cadastrar": ("$arrComandos[] = '<button type=\"button\" accesskey=\"t\" id=\"btnCadastrar\" class=\"infraButton\">Cadas<span class=\"infraTeclaAtalho\">t</span>rar</button>';", "P014"),
            "p14_concluir": ("$arrComandos[] = '<button type=\"button\" accesskey=\"o\" id=\"btnConcluir\" class=\"infraButton\">C<span class=\"infraTeclaAtalho\">o</span>ncluir</button>';", "P014"),
            "p14_remover": ("$arrComandos[] = '<button type=\"button\" accesskey=\"R\" id=\"btnRemover\" class=\"infraButton\"><span class=\"infraTeclaAtalho\">R</span>emover</button>';", "P014"),
            "p14_gerar_planilha": ("$arrComandos[] = '<button type=\"button\" accesskey=\"P\" id=\"btnGerarPlanilha\" class=\"infraButton\">Gerar <span class=\"infraTeclaAtalho\">P</span>lanilha</button>';", "P014"),
            "p14_adicionar": ("$arrComandos[] = '<button type=\"button\" accesskey=\"A\" id=\"btnAdicionar\" class=\"infraButton\"><span class=\"infraTeclaAtalho\">A</span>dicionar</button>';", "P014"),
            "p11_digit": ('?><input type="button" accesskey="7" value="Validar" /><?php', "P011"),
            "p11_accent": ('?><input type="button" accesskey="á" value="Validar" /><?php', "P011"),
            "p11_unquoted": ('?><button accesskey=c>Cancelar</button><?php', "P011"),
            "p14_validar": ('?><input type="submit" accesskey="p" value="Validar" /><?php', "P014"),
            "p14_concluir_n": ('?><button accesskey="n">Co<span class="infraTeclaAtalho">n</span>cluir</button><?php', "P014"),
            "p14_case": ('?><input type="button" accesskey="n" value="CONCLUIR" /><?php', "P014"),
            "p11_input": ("?><input type=\"button\" accesskey=\"D\" id=\"btnDetalhar\" value=\"Detalhar\" class=\"infraButton\" /><?php", "P011"),
            "p14_input": ("?><input type=\"submit\" value=\"Salvar\" accesskey=\"v\" name=\"sbmSalvar\" class=\"infraButton\" /><?php", "P014"),
            "p15": ("$arrComandos[] = '<button type=\"button\" accesskey=\"N\" id=\"btnNovo\" class=\"infraButton\"><span class=\"infraTeclaAtalho\">N</span>ovo</button>';\nPaginaSEI::getInstance()->montarBarraComandosInferior($arrComandos);", "P015"),
        }
        for name, (extra, code) in cases.items():
            path = self.write(f"md_ts_atalho_{name}_lista.php", self.page_base(extra))

            with self.subTest(rule=name, contexto="nova"):
                process, payload = self.run_auditor("pagina", path, "--pagina", "nova")
                self.assertEqual(2, process.returncode)
                self.assertIn(code, self.codes(payload))

            with self.subTest(rule=name, contexto="existente"):
                process, payload = self.run_auditor("pagina", path, "--pagina", "existente")
                self.assertNotIn(code, self.codes(payload))
                self.assertIn(code, self.codes(payload, "avisos"))

    def test_page_shortcut_repetition_only_warns(self):
        """Repeticao por arquivo e heuristica, porque o arquivo junta todos os modos: so avisa, mesmo em pagina nova."""
        cases = {
            "repetida": ("""$arrComandos[] = '<button type="button" accesskey="t" id="btnDesativar" class="infraButton">Desa<span class="infraTeclaAtalho">t</span>ivar</button>';
?><label id="lblTipo" for="selTipo" accesskey="T" class="infraLabelObrigatorio"><span class="infraTeclaAtalho">T</span>ipo:</label><?php""", "P016"),
            "mesmo_texto": ("""?><button type="button" accesskey="o" id="btnAdicionarA" class="infraButton">Adici<span class="infraTeclaAtalho">o</span>nar</button>
<button type="button" accesskey="o" id="btnAdicionarB" class="infraButton">Adici<span class="infraTeclaAtalho">o</span>nar</button><?php""", "P016"),
            "mesmo_texto_com_if": ("""$arrComandos[] = '<button type="button" accesskey="o" id="btnAdicionarA" class="infraButton">Adici<span class="infraTeclaAtalho">o</span>nar</button>';
if ($bolPermissao) {
  $arrComandos[] = '<button type="button" accesskey="o" id="btnAdicionarB" class="infraButton">Adici<span class="infraTeclaAtalho">o</span>nar</button>';
}""", "P016"),
            "voltar_e_validar": ('?><input type="button" value="Voltar" accesskey="V"><input type="submit" value="Validar" accesskey="V"><?php', "P016"),
            "fechar_e_cancelar": ("""$arrComandos[] = '<button type="button" accesskey="a" id="btnCancelar" class="infraButton">C<span class="infraTeclaAtalho">a</span>ncelar</button>';
$arrComandos[] = '<button type="button" accesskey="a" id="btnFechar" class="infraButton">Fech<span class="infraTeclaAtalho">a</span>r</button>';""", "P016"),
            "salvar_e_cadastrar": ("""$arrComandos[] = '<button type="submit" accesskey="S" name="sbmSalvar" class="infraButton"><span class="infraTeclaAtalho">S</span>alvar</button>';
$arrComandos[] = '<button type="button" accesskey="s" id="btnCadastrar" class="infraButton">Cada<span class="infraTeclaAtalho">s</span>trar</button>';""", "P016"),
            "input": ("""?><input type="submit" accesskey="V" name="btnValidar" value="Validar" class="infraButton" />
<input type="submit" accesskey="V" name="btnValidarSemWS" value="Validar" class="infraButton" /><?php""", "P016"),
        }
        for name, (extra, code) in cases.items():
            with self.subTest(caso=name):
                path = self.write(f"md_ts_atalho_{name}_lista.php", self.page_base(extra))
                process, payload = self.run_auditor("pagina", path, "--pagina", "nova")
                self.assertNotIn(code, self.codes(payload))
                self.assertIn(code, self.codes(payload, "avisos"))

    def test_p16_confronta_condicoes_e_botoes_acionaveis(self):
        fechar = """$arrComandos[] = '<button accesskey="a">Fech<span class="infraTeclaAtalho">a</span>r</button>';"""
        cancelar = """$arrComandos[] = '<button accesskey="a">C<span class="infraTeclaAtalho">a</span>ncelar</button>';"""
        abrir = """$arrComandos[] = '<button accesskey="A"><span class="infraTeclaAtalho">A</span>brir</button>';"""
        primeiro = f"if ($bolConsulta) {{\n{fechar}\n}}\n"
        casos = [
            ("independentes", primeiro + f"if ($bolModal) {{\n{cancelar}\n}}", True),
            ("mesmo texto", primeiro + f"if ($bolModal) {{\n{fechar}\n}}", True),
            ("mesma condicao", primeiro + f"if ($bolConsulta) {{\n{cancelar}\n}}", True),
            ("permissoes", primeiro + f"if (podeAbrir()) {{\n{abrir}\n}}", True),
            ("complementares", primeiro + f"if (!$bolConsulta) {{\n{abrir}\n}}", False),
            ("else", primeiro + f"else {{\n{abrir}\n}}", False),
            ("elseif", primeiro + f"elseif ($bolModal) {{\n{cancelar}\n}}", False),
            ("acoes distintas", f"if ($strAcao === 'listar') {{\n{fechar}\n}}\n"
                                f'if ($strAcao === "editar") {{\n{abrir}\n}}', False),
            ("acao negada", f"if ($_GET['acao'] == 'listar') {{\n{fechar}\n}}\n"
                             f"if ($_GET['acao'] != 'listar') {{\n{cancelar}\n}}", False),
            ("modos aninhados", f"if ($bolConsulta) {{ if ($bolModal) {{\n{fechar}\n}} }}\n"
                                 f"if (!$bolConsulta) {{\n{abrir}\n}}", False),
            ("cases", f"switch ($acao) {{ case 'a':\n{fechar}\nbreak;\ncase 'b':\n{abrir}\nbreak; }}", False),
            ("case sem break", f"switch ($acao) {{ case 'a':\n{fechar}\ncase 'b':\n{cancelar}\nbreak; }}", True),
            ("flag desabilitada no modo", primeiro +
             f"if ($bolConsulta) {{ $bolModal = false; }} else {{ $bolModal = podeAbrir(); }}\n"
             f"if ($bolModal) {{\n{cancelar}\n}}", False),
            ("flag reativada", primeiro + "$bolModal = false;\n$bolModal = true;\n" +
             f"if ($bolModal) {{\n{cancelar}\n}}", True),
            ("flag alterada entre ramos", primeiro + "$bolConsulta = false;\n" +
             f"if (!$bolConsulta) {{\n{cancelar}\n}}", True),
            ("booleanos", f"if ($bolConsulta === true) {{\n{fechar}\n}}\n"
                          f"if ($bolConsulta === false) {{\n{cancelar}\n}}", False),
            ("mesma acao", f"if ($strAcao === 'listar') {{\n{fechar}\n}}\n"
                           f"if ($strAcao === 'listar') {{\n{cancelar}\n}}", True),
            ("atribuicao composta", primeiro + "$bolModal = false || podeAbrir();\n" +
             f"if ($bolModal) {{\n{cancelar}\n}}", True),
            ("limpeza condicional", fechar + "\nif ($bolModal) { $arrComandos = []; }\n" + cancelar, True),
            ("sem chaves", f"if ($bolConsulta)\n{fechar}\nif (!$bolConsulta)\n{cancelar}", False),
            ("atributo oculto em texto", fechar + "\n" + cancelar.replace("accesskey", 'title="botão hidden" accesskey'), True),
            ("fora da barra", fechar.split("'")[1] + "\n$arrComandos = [];\n" + cancelar, True),
            ("barra refeita", f"{fechar}\n$arrComandos = [];\n{cancelar}", False),
            ("atributo de dados", fechar + "\n" + cancelar.replace("accesskey", "data-hidden accesskey"), True),
            ("atributo dinamico", fechar + "\n" + cancelar.replace("accesskey", "onclick=\"disabled()\" accesskey"), True),
        ]
        for atributo in ("hidden", "disabled", 'style="display: none"', 'style="visibility:hidden"'):
            casos.append((atributo, fechar + "\n" + cancelar.replace("accesskey", atributo + " accesskey"), False))

        for nome, trecho, conflito in casos:
            with self.subTest(caso=nome):
                pagina = self.page_base(trecho)
                path = self.write("md_ts_modos_lista.php", pagina)
                _, payload = self.run_auditor("pagina", path, "--pagina", "nova")
                avisos = [i for i in payload["results"][0]["avisos"] if i["codigo"] == "P016"]
                self.assertEqual(len(avisos), int(conflito), payload)
                if conflito:
                    self.assertEqual(avisos[0]["linha"], pagina[:pagina.rindex("<button")].count("\n") + 1)
                self.assertNotIn("P016", self.codes(payload))

    def test_page_shortcut_standard_produces_no_shortcut_finding(self):
        """Pagina no padrao nao gera achado de atalho.

        Cada caso ja deu falso positivo: Fechar e Cancelar dividem o a em modos diferentes, assim
        como Salvar e Cadastrar dividem o s, botao repetido por modo (if, else, barra refeita e case), input de texto,
        rotulo quebrado em linhas, rotulo sem tecla ou com accesskey vazio (padrao do core),
        <?= ?> dentro da tag, texto montado em PHP sem letra destacada, botão em linha
        comentada e barra inferior sem accesskey.
        """
        extra = """if ($bolConsulta) {
  $arrComandos[] = '<button type="button" accesskey="a" id="btnFechar" class="infraButton">Fech<span class="infraTeclaAtalho">a</span>r</button>';
} else {
  $arrComandos[] = '<button type="submit" accesskey="S" name="sbmSalvar" class="infraButton"><span class="infraTeclaAtalho">S</span>alvar</button>';
  $arrComandos[] = '<button type="button" accesskey="a" id="btnCancelar" class="infraButton">C<span class="infraTeclaAtalho">a</span>ncelar</button>';
}
if ($bolModal) {
  $arrComandos = [];
  $arrComandos[] = '<button type="button" accesskey="a" id="btnCancelar" onclick="fechar();" class="infraButton">C<span class="infraTeclaAtalho">a</span>ncelar</button>';
}
switch ($strAcao) {
  case 'md_ts_cadastrar':
    $arrComandos = [];
    $arrComandos[] = '<button type="button" accesskey="s" id="btnCadastrar" class="infraButton">Cada<span class="infraTeclaAtalho">s</span>trar</button>';
    $arrComandos[] = '<button type="button" accesskey="u" id="btnConcluir" class="infraButton">Concl<span class="infraTeclaAtalho">u</span>ir</button>';
    break;
  case 'md_ts_alterar':
    $arrComandos[] = '<button type="button" accesskey="u" id="btnConcluir" class="infraButton">Concl<span class="infraTeclaAtalho">u</span>ir</button>';
    $arrComandos[] = '<button type="button" accesskey="m" id="btnRemover" class="infraButton">Re<span class="infraTeclaAtalho">m</span>over</button>';
    $arrComandos[] = '<button type="button" accesskey="G" id="btnGerarPlanilha" class="infraButton"><span class="infraTeclaAtalho">G</span>erar Planilha</button>';
    $arrComandos[] = '<button type="button" accesskey="o" id="btnAdicionar" class="infraButton">Adici<span class="infraTeclaAtalho">o</span>nar</button>';
    break;
}
$strJs = '<button type=\\"button\\" accesskey=\\"V\\" class=\\"infraButton\\"><span class=\\"infraTeclaAtalho\\">V</span>oltar</button>';
?>
<label id="lblProtocolo" for="txtProtocolo" accesskey="P" class="infraLabelObrigatorio">
  <span class="infraTeclaAtalho">P</span>rotocolo do Documento:</label>
<label id="lblPlano" class="infraLabelOpcional">Plano:</label>
<label id="lblMotivo" for="txaMotivo" accesskey="" class="infraLabelObrigatorio">Motivo:</label>
<label id="lblEtapa" for="selEtapa" class="infraLabelOpcional">Etapa:</label>
<label id="lblCampo" for="txtCampo" accesskey="I" class="infraLabelOpcional"><?= $objDTO->getStrLabelCampo() ?>:</label>
<?php $arrComandos[] = '<button type="button" accesskey="b" id="btnAtribuir" class="infraButton">'
  . MdTsINT::getLabelBtn(2) .
  '</button>'; ?>
<?php
//$arrComandos[] = '<button type="button" accesskey="C" id="btnFechar" class="infraButton">
//    Fe<span class="infraTeclaAtalho">c</span>har</button>';
/* $arrComandos[] = '<button type="button" accesskey="E" class="infraButton"><span class="infraTeclaAtalho">E</span>xcluir</button>'; */
?>
<!-- <button type="button" accesskey="D" class="infraButton"><span class="infraTeclaAtalho">D</span>etalhar</button> -->
<button type="button" id="btnTransportar" accesskey="T" tabindex="<?=PaginaSEI::getInstance()->getProxTabDados()?>" class="infraButton"><span class="infraTeclaAtalho">T</span>ransportar</button>
<button type="button" id="btnTransportar2" tabindex="<?=PaginaSEI::getInstance()->getProxTabDados()?>" class="infraButton">Transportar</button>
<input type="text" id="txtQuantidade" value="1" class="infraText" />
<!-- <input type="button" accesskey="D" value="Detalhar" class="infraButton" /> -->
<?php
PaginaSEI::getInstance()->montarBarraComandosInferior(preg_replace('/ accesskey="[^"]*"/', '', $arrComandos));
"""
        path = self.write("md_ts_atalho_padrao_cadastro.php", self.page_base(extra))
        process, payload = self.run_auditor("pagina", path, "--pagina", "nova")
        achados = self.codes(payload) | self.codes(payload, "avisos")
        self.assertEqual(set(), achados & self.shortcut_codes(), payload)


if __name__ == "__main__":
    unittest.main()
