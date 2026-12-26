import unittest
from copy import deepcopy

from test_validar_relatorio import APROVADO
from validar_relatorio import validar_revisao
from selecao_revisao import conciliar, procedencia

LOCAL = "MdAbcExemploIntegracao.php:407"
REGISTRO = {
    "execucoes": {
        "e1": dict(fonte="G5", locais=[LOCAL], estado="concluída", regra="G5", prova="p1", evidencia="leitura da linha 407"),
        "e2": dict(fonte="LLM", locais=[LOCAL], estado="concluída", regra="CI10", prova="p2", evidencia="segunda leitura do fluxo"),
    },
    "vinculos": [dict(id=1, local=LOCAL, detectou=["e1"], confirmou=["e2"])],
    "decisoes": [],
}
for execucao in REGISTRO["execucoes"].values():
    execucao["total_alertas"] = 0
ROTULO = "[Detectou G5] [Confirmou LLM]"
BASE = APROVADO.split("| 2 |")[0] + "### Passo a passo do achado\n"
TEXTO = BASE.replace("407` | ", "407` | " + ROTULO + " ")


class Procedencia(unittest.TestCase):
    def test_decisoes_por_alerta(self):
        registro = deepcopy(REGISTRO)
        alertas = [dict(id=f"a{i}", regra="G5", local=LOCAL.replace("407", str(407+i))) for i in range(4)]
        registro["execucoes"]["e1"].update(total_alertas=4, alertas=alertas)
        decisoes = registro["decisoes"] = [
            dict(alerta="a0", decisao="confirmado", motivo="Leitura da linha 407", achado=1),
            dict(alerta="a1", decisao="agrupado", motivo="Mesma causa na linha seguinte", achado=1),
            dict(alerta="a2", decisao="refutado", motivo="Conversão anterior na linha 406"),
            dict(alerta="a3", decisao="pendente", prova_faltante="Contexto do chamador",
                 motivo="O controle depende da origem.", impede_parecer=True),
        ]
        self.assertEqual(([], []), validar_revisao(TEXTO, registro))
        self.assertEqual(([], []), validar_revisao(TEXTO, dict(registro, decisoes=decisoes[::-1])))
        for alteracao in (dict(decisoes=decisoes[:-1]), dict(decisoes=decisoes + decisoes[:1]),
                          dict(decisoes=decisoes[1:]), dict(decisoes=None)):
            self.assertTrue(validar_revisao(TEXTO, dict(registro, **alteracao))[0])
        for i, campos in [(0, dict(achado=2)), (0, dict(decisao="agrupado")),
                          (1, dict(achado=2)), (2, dict(achado=1)), (2, dict(motivo=" ")),
                          (3, dict(alerta="fora")), (3, dict(decisao="ignorado")),
                          (3, dict(impede_parecer="sim"))]:
            invalido = deepcopy(registro)
            invalido["decisoes"][i].update(campos)
            self.assertTrue(validar_revisao(TEXTO, invalido)[0], campos)
        for i, campos in [(0, dict(local="Outro.php:1")), (1, dict(local="Outro.php:2")),
                          (2, dict(id="a0")), (3, dict(regra=""))]:
            invalido = deepcopy(registro)
            invalido["execucoes"]["e1"]["alertas"][i].update(campos)
            self.assertTrue(validar_revisao(TEXTO, invalido)[0], campos)
        alertas.pop()
        decisoes.pop()
        self.assertTrue(validar_revisao(TEXTO, registro)[0])

    def test_fonte_complementar_nao_recebe_credito_por_agrupamento(self):
        registro = deepcopy(REGISTRO)
        for chave, fonte in (("e1", "G5"), ("e3", "Cloudflare/guiada")):
            registro["execucoes"][chave] = dict(
                REGISTRO["execucoes"]["e1"], fonte=fonte, prova=chave, total_alertas=1,
                alertas=[dict(id=chave, regra="G5", local=LOCAL)])
        registro["decisoes"] = [
            dict(alerta="e1", decisao="confirmado", motivo="Prova local", achado=1),
            dict(alerta="e3", decisao="agrupado", motivo="Mesma causa e arquivo", achado=1),
        ]
        self.assertEqual(([], []), validar_revisao(TEXTO, registro))
        registro["decisoes"][1]["decisao"] = "confirmado"
        self.assertIn("F15", validar_revisao(TEXTO, registro)[0][0])

    def test_sem_achados_exige_triagem(self):
        vazio = BASE.split("| 1 |")[0] + "### Passo a passo do achado\n"
        registro = deepcopy(REGISTRO)
        registro["vinculos"] = []
        e = registro["execucoes"]["e1"]
        e.update(total_alertas=1, alertas=[dict(id="a", local=LOCAL, regra="G5")])
        self.assertTrue(validar_revisao(vazio, registro)[0])
        registro["decisoes"].append(dict(alerta="a", decisao="pendente", prova_faltante="Registro local",
                                         motivo="Controle aplicável.", impede_parecer=True))
        self.assertEqual(([], []), validar_revisao(vazio, registro))
        aprovado = vazio.replace("❌ BLOCKED", "✅ PASS").replace("❌ BLOCK", "✅ PASS")
        self.assertTrue(validar_revisao(aprovado, registro)[0])
        registro["decisoes"][0]["impede_parecer"] = False
        self.assertEqual(([], []), validar_revisao(aprovado, registro))
        registro["decisoes"] = [dict(alerta="a", decisao="refutado", motivo="Proteção comprovada")]
        self.assertEqual(([], []), validar_revisao(aprovado, registro))
        self.assertTrue(validar_revisao(TEXTO, dict(registro, vinculos=REGISTRO["vinculos"]))[0])

    def test_db02_refutada_em_dois_arquivos(self):
        registros = [dict(fonte="SEI", arquivo=arquivo, linha=linha, causa="DB02",
                          estado="refutado", execucao=execucao)
                     for arquivo, linha in [("DTO.php", 32), ("release.php", 374)]
                     for execucao in ("inicial", "repeticao")]
        self.assertEqual(([], []), conciliar(registros))

    def test_conciliacao(self):
        local = dict(fonte="SEI", arquivo=LOCAL.split(":")[0], linha=407, causa="G5",
                     estado="BLOCK", severidade="ALTA", papel="detectou", execucao="e1")
        outra = dict(local, papel="confirmou", execucao="e2")
        linhas, _ = conciliar([local, outra, dict(outra, estado="refutado", execucao="e3")])
        self.assertEqual(REGISTRO, procedencia(linhas, REGISTRO["execucoes"]))

    def test_vinculo(self):
        self.assertEqual(([], []), validar_revisao(TEXTO, REGISTRO))
        for texto in (BASE, TEXTO.replace(ROTULO, "[Detectou Outra]"),
                      TEXTO.replace(ROTULO, ROTULO + " [Confirmou CI]"),
                      TEXTO.replace("407` |", "408` |"), TEXTO.replace("| 1 |", "| 9 |")):
            self.assertTrue(validar_revisao(texto, REGISTRO)[0])

    def test_prova_invalida(self):
        for campo, valor in [("estado", "parcial"), ("estado", "selecionada"),
                             ("estado", "NOT_EXECUTED"), ("prova", "p1"),
                             ("evidencia", ""), ("regra", ""), ("locais", [])]:
            registro = deepcopy(REGISTRO)
            registro["execucoes"]["e2"][campo] = valor
            self.assertTrue(validar_revisao(TEXTO, registro)[0])
        for registro in ({}, None, dict(REGISTRO, vinculos=[]), dict(REGISTRO, execucoes={}),
                         dict(REGISTRO, vinculos=REGISTRO["vinculos"] * 2)):
            self.assertTrue(validar_revisao(TEXTO, registro)[0])

    def test_reuso_e_multiplas_fontes(self):
        registro = deepcopy(REGISTRO)
        v = registro["vinculos"][0]
        v["detectou"].append(v.pop("confirmou")[0])
        texto = TEXTO.replace(ROTULO, "[Detectou G5+LLM]")
        self.assertEqual(([], []), validar_revisao(texto, registro))
        registro["execucoes"]["e2"]["prova"] = "p1"
        self.assertTrue(validar_revisao(texto, registro)[0])
        v["reutilizou"] = [v["detectou"].pop()]
        self.assertEqual(([], []), validar_revisao(TEXTO.replace("Confirmou", "Reutilizou"), registro))

    def test_pdf(self):
        try:
            import pymupdf
            from formatar_pdf import formatar
        except ModuleNotFoundError as exc:
            self.skipTest(str(exc))
        for _ in range(2):
            with pymupdf.open(stream=formatar(TEXTO), filetype="pdf") as doc:
                texto = " ".join(" ".join(p.get_text() for p in doc).split())
                self.assertIn(ROTULO, texto)
                self.assertIn("preexistente", texto)

    def test_achado_e_rotulo_na_mesma_pagina(self):
        try:
            from formatar_pdf import LARGURA, fontes, tabela
        except ModuleNotFoundError as exc:
            self.skipTest(str(exc))
        fontes()
        linhas = [l for l in TEXTO.split("### Achados")[1].splitlines() if l.startswith("|")]
        # Há espaço para o cabeçalho e parte da primeira linha. A linha deve ir inteira para a página seguinte.
        self.assertFalse(tabela(linhas).split(LARGURA, 86))
