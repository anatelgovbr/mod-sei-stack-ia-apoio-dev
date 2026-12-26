"""Contratos locais do plano v2. Dados sintéticos, sem chamar agentes ou serviços."""
import hashlib
import json
import sys
import subprocess
import tempfile
import unittest
from pathlib import Path

from plays_aplicaveis import arquivos_do_escopo, detectar
from selecao_revisao import ALIASES, chamadas, comparar, conciliar, controles, ler_blob, planejar, scripts_modulo, selecionar
from test_validar_relatorio import APROVADO
from validar_relatorio import validar

RAIZ = Path(__file__).resolve().parents[3]


class TestSelecao(unittest.TestCase):
    def test_prompts_e_saida_nao_alteram_escopo(self):
        exemplos = (RAIZ / "docs/stack_ai/prompts-exemplo.md").read_text(encoding="utf-8")
        base = "\n".join(exemplos.splitlines()[547:671]) + "\n"
        self.assertEqual("93dea8719ec6727e713764266c4ea56c5cd1ed8ec121ff4e7e04e3f5a61212fc",
                         hashlib.sha256(base.encode()).hexdigest())
        self.assertNotIn("issues-<slug>", exemplos)
        self.assertIn("do módulo: Correios", exemplos)
        self.assertIn("PDF e HTML executivo local", exemplos)
        self.assertEqual({"chamadas": (), "lados": []}, planejar({"reemissao": True}))
        for alias in ALIASES:
            completo = chamadas(alias)
            self.assertEqual(completo, chamadas(alias, ["Segurança"]))
            self.assertEqual(("sei-revisao-tecnica",), chamadas(alias, ["Permissões", "Transação"]))
            self.assertEqual((), chamadas(alias, reemissao=True))
            self.assertEqual(("sei-revisao-tecnica", "plays_aplicaveis", "owasp-playbook"),
                             chamadas(alias, comparacao=False))
            self.assertEqual(("cloudflare-security-audit",), completo[3:])
        for direto in ("owasp-playbook", "cloudflare-security-audit"):
            self.assertEqual((direto,), chamadas(direto))

    def test_planejamento_com_e_sem_formatacao(self):
        acao = {"integracao": "AIntegracao.php", "acao": "pesquisar", "dependencias": ["AcaoRN.php"]}
        lado = {"ref": "antes", "alvo": ["AcaoRN.php"], "provas": [acao],
                "conteudos": {"AcaoRN.php": "anterior", "AIntegracao.php": "processarControladorAjax()"}}
        outro = dict(lado, ref="depois", conteudos=dict(lado["conteudos"], **{"AcaoRN.php": "atual"}))
        pedido = {"entrada": "sei-revisao-tecnica", "delta": True, "lados": [lado, outro]}
        plano = planejar(pedido)
        for extras in (dict(pdf=True), dict(html=True), dict(pdf=True, html=True)):
            self.assertEqual(plano, planejar(dict(pedido, **extras)))
        self.assertEqual(plano["lados"], planejar(dict(pedido, comparacao=False))["lados"])
        for dados in plano["lados"]:
            self.assertTrue({"code-review-security", "secrets-scan", "api-security-review"} <= dados["plays"].keys())
            self.assertIn("sei-verificacao-controladores", dados["gates"])
        with self.assertRaises(ValueError):
            planejar(dict(pedido, lados=[outro]))
        self.assertEqual([], planejar(dict(pedido, lados=None, reemissao=True))["lados"])

    def test_dependencias_dos_dois_lados(self):
        a = ("AIntegracao.php", "consultar")
        b = ("BIntegracao.php", "listar")
        for arquivo in ["antigoRN.php", "outra/ClasseINT.php", "core/ExemploRN.php",
                        "servico.wsdl", "soap.php"]:
            provas = {a: [arquivo, "core/BaseRN.php"], b: ["OutroRN.php"]}
            arquivos = {arquivo, a[0], b[0], "core/BaseRN.php"}
            dados = selecionar([arquivo], provas, arquivos)
            self.assertEqual([a], dados["acoes"])
            self.assertEqual([arquivo], dados["alvo"])
            self.assertEqual(sorted([a[0], "core/BaseRN.php"]), dados["contexto"])
            self.assertEqual("selecionado", dados["estado"])
            self.assertEqual("NOT_EXECUTED", selecionar([arquivo], provas, arquivos - {a[0]})["estado"])
            self.assertEqual("NOT_EXECUTED", selecionar([arquivo], {}, arquivos)["estado"])
        self.assertEqual("NOT_EXECUTED", selecionar([], {}, set())["estado"])

    def test_seletor_recebe_integracao_inalterada_e_apenas_o_alvo(self):
        integracao = "AIntegracao.php"
        provas = {(integracao, "consultar"): ["AlteradoRN.php", "core/ContextoRN.php"]}
        for dependencia in ("AlteradoRN.php", "ExternosINT.php", "soap.php", "a.wsdl"):
            nomes = [dependencia, "core/ContextoRN.php"]
            mapa = {(integracao, "consultar"): nomes}
            conteudos = {integracao: "function processarControladorAjax() {}",
                         dependencia: "alteração", nomes[1]: "contexto"}
            inventario, plays, gates = controles([dependencia], mapa, conteudos)
            self.assertIn("api-security-review", plays)
            self.assertEqual([integracao], gates["sei-verificacao-controladores"])
            self.assertNotIn(nomes[1], gates.get("sei-verificacao-rn", []))
            self.assertEqual("selecionado", inventario["estado"])
        self.assertEqual("NOT_EXECUTED", controles(["AlteradoRN.php"], provas, {})[0]["estado"])

    def test_mapa_de_scripts(self):
        mapa = (RAIZ / ".agents/references/mapa-modulos-scripts.md").read_text(encoding="utf-8")
        nomes = scripts_modulo("peticionamento", mapa)
        self.assertEqual(2, len(nomes))
        self.assertTrue(all((RAIZ / n).exists() for n in nomes))
        self.assertEqual([], scripts_modulo("abc", mapa))

    def test_fontes_ocorrencias_e_lacunas(self):
        local = dict(fonte="SEI", arquivo="a.php", linha=6, causa="CI4", estado="BLOCK", severidade="ALTA")
        itens = [local, dict(local, fonte="OWASP"), dict(local, fonte="Cloudflare", estado="PASS"),
                 dict(local, linha=2), dict(local, arquivo="b.php"),
                 dict(local, arquivo="c.php", estado="needs_validation", severidade=None),
                 dict(local, arquivo="d.php", estado="refutado")]
        linhas, lacunas = conciliar(itens)
        self.assertEqual([1, 2], [l["id"] for l in linhas])
        self.assertEqual((2, 1), (linhas[0]["linha"], linhas[0]["adicionais"]))
        self.assertEqual("BLOCK", linhas[0]["evidencias"][0]["estado"])
        self.assertEqual([itens[-2]], lacunas)

    def test_origem_excluida_dos_gates_comuns(self):
        origem = RAIZ / ".agents/security/cloudflare/upstream"
        todos, sem_dep = arquivos_do_escopo([str(origem)])
        self.assertTrue(todos)
        self.assertEqual([], sem_dep)
        plays, gates = detectar(todos, sem_dep)
        self.assertIn("sca-audit", plays)
        self.assertFalse(gates)
        self.assertNotIn("agent-security-audit", plays)

    def test_historico_independe_da_copia_local(self):
        with tempfile.TemporaryDirectory() as d:
            def git(*args):
                return subprocess.check_output(["git", "-c", "user.name=Teste",
                                                "-c", "user.email=teste@example.invalid",
                                                "-c", "commit.gpgsign=false", "-c", "core.autocrlf=false",
                                                "-C", d, *args], text=True).strip()
            git("init", "-q")
            antigo = Path(d) / "arquivo antigo.txt"
            novo = Path(d) / "novo.txt"
            antigo.write_bytes("ação\r\n".encode("latin-1"))
            git("add", ".")
            git("commit", "-qm", "base")
            base = git("rev-parse", "HEAD")
            antigo.rename(novo)
            git("add", "-A")
            git("commit", "-qm", "mudança")
            git("tag", "teste")
            ponta = git("rev-parse", "HEAD")
            novo.write_bytes("divergência".encode())
            estado = git("status", "--porcelain")
            refs = git("show-ref")
            for modo in ("branch", "pr", "diff", "intervalo", "base-comum", "commit", "tag"):
                lados = comparar(d, modo, "teste", None if modo in ("commit", "tag") else base)
                self.assertEqual({base: [antigo.name], ponta: [novo.name]}, lados)
                for ref, caminhos in lados.items():
                    valor, resumo = ler_blob(d, ref, caminhos[0], "latin-1")
                    self.assertEqual("ação\r\n", valor)
                    self.assertEqual(hashlib.sha256(valor.encode("latin-1")).hexdigest(), resumo)
            with self.assertRaises(ValueError):
                comparar(d, "pr", ponta)
            with self.assertRaises(subprocess.CalledProcessError):
                ler_blob(d, base, novo.name, "utf-8")
            self.assertEqual(estado, git("status", "--porcelain"))
            self.assertEqual(refs, git("show-ref"))

    def test_saida_preserva_chamadas_e_resultado_em_memoria(self):
        try:
            from formatar_pdf import formatar
            import pymupdf
        except ModuleNotFoundError as exc:
            self.skipTest(f"ambiente de PDF ausente: {exc}")
        sem = "Nao encontrei desvios tecnicos relevantes no escopo efetivamente executado."
        cabecalho = APROVADO.split("| 1 |")[0]
        vazio = cabecalho.replace("### Achados", "### Achados\n\n" + sem) + "### Passo a passo do achado\n"
        unico = (APROVADO.split("| 2 |")[0] + "### Passo a passo do achado\n" +
                 APROVADO.split("### Passo a passo do achado")[1].split("**Achado 4**")[0])

        def revisar(dimensoes, relatorio, pdf):
            registro = []
            for etapa in chamadas("sei-revisao-tecnica", dimensoes):
                registro.append((etapa, "ABC", "mesma base", dimensoes))
            self.assertEqual(([], []), validar(relatorio))
            if pdf:
                with pymupdf.open(stream=formatar(relatorio), filetype="pdf") as doc:
                    texto = "".join(p.get_text() for p in doc)
                    self.assertIn("❌ BLOCKED", texto)
                    self.assertEqual(sem in relatorio, sem in texto)
            return registro, relatorio

        for dimensoes in (None, ["Segurança"], ["Permissões", "Transação"]):
            for exemplo in (vazio, unico, APROVADO):
                self.assertEqual(revisar(dimensoes, exemplo, False), revisar(dimensoes, exemplo, True))

    def test_reemissao_pdf_sem_acesso_ao_alvo(self):
        try:
            import pymupdf
            from formatar_pdf import salvar
        except ModuleNotFoundError as exc:
            self.skipTest(f"ambiente de PDF ausente: {exc}")
        self.assertEqual(([], []), validar(APROVADO))
        self.assertEqual("4c21506ab6d2c3cad09f48731794aec302b590bfdc7a2893fe7f3dacdc2b063f",
                         hashlib.sha256(APROVADO.encode()).hexdigest())
        with tempfile.TemporaryDirectory() as d:
            for nome in ("original", "reemissao"):
                caminho = Path(d) / (nome + ".pdf")
                entrada = {"markdown": APROVADO, "destino": str(caminho)}
                with self.assertRaises(ValueError):
                    salvar(dict(entrada, achados=[]))
                processo = subprocess.run([sys.executable, "-B", str(Path(__file__).with_name("formatar_pdf.py"))],
                                          input=json.dumps(entrada).encode(), cwd=d, capture_output=True)
                self.assertEqual(0, processo.returncode, processo.stderr)
                with pymupdf.open(caminho) as pdf:
                    texto = "".join(p.get_text() for p in pdf)
                    self.assertTrue(all(p.get_pixmap().width > 0 for p in pdf))
                    compacto = "".join(texto.split())
                    for esperado in ["❌BLOCKED", "assunto_listar", "MdAbcExemploIntegracao.php:407"]:
                        self.assertIn(esperado, compacto)
                    for linha in APROVADO.splitlines():
                        if linha.startswith("| "):
                            for campo in linha.strip("|").split("|"):
                                self.assertIn("".join(campo.replace("\x60", "").replace("\ufe0f", "").split()), compacto)
                    if nome == "original":
                        original = texto
                    else:
                        self.assertEqual(original, texto)
            self.assertEqual(2, len(list(Path(d).iterdir())))
