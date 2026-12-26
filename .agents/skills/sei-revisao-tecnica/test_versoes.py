from contextlib import redirect_stdout
import io
import json
from pathlib import Path
import sys
import tempfile
import unittest
from unittest.mock import patch

import versoes
from versoes import comparar, gravacoes


class Versoes(unittest.TestCase):
    def test_sincronismo_com_finais_iguais_e_fontes_incompletas(self):
        def lado(*etapas):
            return dict(script="versao.php", etapas=[dict(versao=v, linha=n)
                        for n, v in enumerate(etapas, 10)])

        completo = lado("2.5.0", "2.6.0", "2.7.0")
        salto = lado("2.5", "2.7.*")
        for ausente in ("sei", "sip"):
            lados = {"sei": completo, "sip": completo, ausente: salto}
            diferenca, = versoes.sincronismo(**lados)["divergencias"]
            self.assertEqual(("ausente", ausente, "2.6", "2.6.0", 11),
                             tuple(diferenca[k] for k in ("tipo", "lado", "base", "versao", "linha")))
            self.assertEqual(("2.5", "2.7.*"), (diferenca["anterior"], diferenca["seguinte"]))
        self.assertFalse(versoes.sincronismo(salto, salto)["divergencias"])
        self.assertFalse(versoes.sincronismo(lado("2.9", "2.10"), lado("2.9.*", "2.10.0"))["divergencias"])
        for parcial in [{}, lado("2.7"), dict(salto, interrompido=True)]:
            resultado = versoes.sincronismo(completo, parcial)
            self.assertTrue(resultado["lacunas"])
            self.assertFalse(resultado["divergencias"])
        repetida = lado("2.5", "2.7", "2.6", "2.6.0")
        self.assertEqual({"duplicada", "inversao"}, {d["tipo"] for d in versoes.sincronismo(completo, repetida)["divergencias"]})

    def test_valor_alcancavel_e_gravacao_condicional(self):
        for atribuicao, esperado in [("$nmVersao = '2.6.0';", "2.6.0"), ("$nmVersao = $outra;", None),
                                    ("if ($x) { $nmVersao = '2.6.0'; }", None),
                                    ("// $nmVersao = '2.6.0';\n", "2.7.0")]:
            texto = "function instalarv270(){ $nmVersao = '2.7.0'; " + atribuicao + " $this->atualizarNumeroVersao($nmVersao); }"
            g, = gravacoes(texto, ["2.7.0"])
            self.assertEqual(esperado, g["valor"])
        self.assertIn("parametro", comparar("2.7.5", ["2.7.*"], "2.7.*", "sip", {})["divergencias"])

    def test_json_dos_dois_roteiros(self):
        with tempfile.TemporaryDirectory() as pasta:
            raiz = Path(pasta)
            (raiz / "TesteIntegracao.php").write_text("function getVersao(){return '2.7.5';}")
            respostas = []
            for lado, numeros in (("sei", [5, 6, 7]), ("sip", [5, 7])):
                script = raiz / f"{lado}.php"
                script.write_text("""class V extends InfraScriptVersao {}
                $v->setStrParametroVersao('VERSAO_TESTE');
                $v->setStrVersaoAtual('2.7.5');
                $v->atualizarVersao();""")
                etapas = [dict(versao=f"2.{n}.*", metodo=f"v{n}", linha=i) for i, n in enumerate(numeros, 1)]
                saida = dict(script=str(script), versoes=etapas, marcos={}, lacunas=[], operacoes=0)
                respostas.append(versoes.subprocess.CompletedProcess([], 0, json.dumps(saida)))
            out = io.StringIO()
            with patch.object(sys, "argv", ["versoes.py", pasta]), redirect_stdout(out), \
                    patch.object(versoes.subprocess, "run", side_effect=respostas):
                versoes.main()
            dados = json.loads(out.getvalue())
            falta, = dados["sincronismo"]["divergencias"]
            self.assertEqual(("sip", "2.6.*", 2), (falta["lado"], falta["versao"], falta["linha"]))
            for lado in ("sei", "sip"):
                self.assertIn("patch_no_banco", dados[lado]["divergencias"])
                self.assertNotIn("roteiro", dados[lado]["divergencias"])
                self.assertEqual("2.7.5", dados[lado]["gravacoes"][-1]["valor"])

    def test_patch_so_na_integracao(self):
        for patch in ("2.7.0", "2.7.5", "2.7.12"):
            v = comparar(patch, ["2.6.0", "2.7.0"], "2.7", "sei", {})
            self.assertEqual([], v["divergencias"])
            self.assertEqual("2.7", v["base_banco"])

    def test_parametro_e_indicio_separados(self):
        provas = {"catalogo": [{"versao": "2.7.0", "linha": 12}], "dump": []}
        v = comparar("2.7.5", ["2.4.0","2.7.0"], "2.4.0", "sei", provas)
        self.assertEqual(["parametro"], v["divergencias"])
        self.assertEqual([12], [x["linha"] for x in v["posteriores"]["catalogo"]])
        self.assertFalse(v["posteriores"]["dump"])
        self.assertEqual({}, comparar("2.7.5", ["2.5.0"], None, "sip", provas)["posteriores"])

    def test_sem_inventar_etapa_ou_patch_de_banco(self):
        self.assertIn("roteiro", comparar("2.10.4", ["2.9.0"], None, "sip", {})["divergencias"])
        self.assertEqual([], comparar("3.0.3", ["3.0.*"], "3.0.0", "sei", {})["divergencias"])
        self.assertIn("patch_no_banco", comparar("2.7.5", ["2.7.5"], "2.7.5", "sei", {})["divergencias"])
        self.assertEqual({}, comparar("2.7.5", ["2.7.0"], None, "sei", {"catalogo":[]})["posteriores"])

    def test_gravacoes_por_metodo(self):
        texto = """function instalarv100(){ "INSERT INTO infra_parametro (valor, nome) VALUES ('1.0.0', 'v')"; }
        function instalarv110(){ $nmVersao = '1.1.0'; $this->atualizarNumeroVersao($nmVersao); }
        function instalarv120(){ $nmVersao = '1.2.0'; }"""
        itens = list(gravacoes(texto, ["1.0.0", "1.1.0", "1.2.0"]))
        self.assertEqual(["1.0.0", "1.1.0", None], [g["valor"] for g in itens])

    def test_gravacao_indireta_nao_confunde_parametro_ou_metodo_sem_chamada(self):
        texto = """class V extends InfraScriptVersao {
          function instalarv260() { $nmVersao='2.6.0'; $this->atualizarNumeroVersao($nmVersao); }
        }
        $v->setStrParametroVersao('VERSAO_TESTE');
        $v->setStrVersaoAtual('2.7.0');
        $v->setArrVersoes(['2.7.*'=>'fim']);
        $v->atualizarVersao();"""
        g, = gravacoes(texto, ["2.7.*"])
        self.assertEqual(("VERSAO_TESTE", "2.7.*", "2.7.0"), (g["parametro"], g["etapa"], g["valor"]))

    def test_destino_da_gravacao_inicial_e_atualizacao(self):
        texto = """private $nomeParametroModulo = 'VERSAO_TESTE';
        function instalarv100(){ "INSERT INTO infra_parametro (valor, nome) VALUES ('1.0.0', 'OUTRO')"; }
        function instalarv110(){ $nmVersao = '1.1.0'; $this->atualizarNumeroVersao($nmVersao); }
        function atualizarNumeroVersao($valor){ $dto->setStrNome($this->nomeParametroModulo); $dto->setStrValor($valor); }"""
        gravados = list(gravacoes(texto, ["1.0.0", "1.1.0"]))
        self.assertEqual(["OUTRO", "VERSAO_TESTE"], [g["parametro"] for g in gravados])
