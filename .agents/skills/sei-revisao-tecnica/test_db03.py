"""DB03 na segunda passada e na apresentação executiva."""
import tempfile
import unittest

from apresentacao import CAUSA_DB03
from consolidar import consolidar
import relatorio
from test_relatorio import exemplo


def legado():
    d = exemplo()
    d["identidade"]["com_delta"] = False
    d["escopo"]["cobertura"][0]["dimensao"] = "Banco"
    d["escopo"]["controles"][0]["gate"] = "DB03"
    d["plano"] = []
    a = d["achados"][0]
    del a["causa"]
    a.update(dimensao="Banco", controle="DB03", severidade="BAIXA", acionavel=False,
             titulo="Nomes de coluna acima de 26 caracteres.",
             evidencia="DDL anterior da versão 1.0. A segunda coluna não participa de chaves ou índices.",
             ajuste="Mantenha os nomes existentes.",
             colunas_legadas=dict(anterioridade="Versão 1.0 distribuída, DDL nas linhas 17 e 19.", campos=[
                 dict(linha=17, tabela="distribuicao", coluna="id_motivo_canc_distribuicao",
                      objetos=["fk_distrib_mot_canc_distrib"]),
                 dict(linha=19, tabela="md_cor_contato", coluna="sta_natureza_contato_associado",
                      objetos=[])]))
    d["inventario_db03"] = dict(alcance="DDL integral, PK, FK, índices e sequências.", colunas=[
        dict(tabela=c["tabela"], coluna=c["coluna"], vinculos={"ddl": [["fk", c["tabela"], n] for n in c["objetos"]]})
        for c in a["colunas_legadas"]["campos"]])
    return d


class TestDB03(unittest.TestCase):
    def test_ressalva_sem_tarefa_e_sem_perder_ocorrencias(self):
        for delta in (True, False):
            d = legado()
            d["identidade"]["com_delta"] = delta
            p = consolidar(d)["apresentacao"]
            self.assertEqual(p["parecer"]["decisao"], "Apto com ajustes")
            self.assertIn("2 colunas", p["parecer"]["resumo"])
            self.assertEqual((1, 2, 0), tuple(p["totais"][k] for k in ("achados", "ocorrencias", "issues")))
            self.assertNotIn("colunas_legadas", p["achados"][0])
            self.assertIn("fk_distrib_mot_canc_distrib", p["achados"][0]["evidencia"])

    def test_rejeita_dispensa_sem_prova_ou_fora_do_recorte(self):
        for alteracao in [dict(origem=o) for o in ("incerto", "introduzido", "ampliado")] + [
                dict(controle="DB04"), dict(acionavel=True), dict(severidade="ALTA"),
                dict(estado="BLOCK"), dict(confirmacao="hipótese"), dict(colunas_legadas=[])]:
            with self.subTest(alteracao=alteracao), self.assertRaises(ValueError):
                d = legado()
                d["achados"][0].update(alteracao)
                consolidar(d)
        d = legado()
        a = d["achados"][0]
        del a["colunas_legadas"]
        a["causa"] = CAUSA_DB03
        with self.assertRaises(ValueError):
            consolidar(d)

    def test_exige_anterioridade_e_desconta_repeticao_entre_fontes(self):
        d = legado()
        prova = d["achados"][0]["colunas_legadas"]
        prova["anterioridade"] = ""
        with self.assertRaises(ValueError):
            consolidar(d)
        prova["anterioridade"] = "Versão 1.0 distribuída."
        r = d["rastreabilidade"]
        r["execucoes"]["r"]["locais"].append("OutroDTO.php:17")
        r["vinculos"].append(dict(id=2, local="OutroDTO.php:17", detectou=["r"]))
        d["achados"].append(dict(d["achados"][0], id=2, arquivo="OutroDTO.php",
                                  rastro="`OutroDTO.php:17` campo -> `:19` campo"))
        p = consolidar(d)["apresentacao"]
        self.assertIn("2 colunas", p["parecer"]["resumo"])
        self.assertEqual(4, p["totais"]["ocorrencias"])

    def test_inventario_independente_e_prova_de_ausencia(self):
        for objeto in ["i01_omitido", "x" * 31]:
            d = legado()
            d["inventario_db03"]["colunas"][1]["vinculos"]["catalogo"] = [["indice", "md_cor_contato", objeto]]
            with self.assertRaisesRegex(ValueError, "inventário"):
                consolidar(d)
        d = legado()
        d["inventario_db03"]["colunas"][0]["ausente_em"] = ["dump"]
        with self.assertRaisesRegex(ValueError, "inventário"):
            consolidar(d)
        d = legado()
        d.pop("inventario_db03")
        with self.assertRaisesRegex(ValueError, "inventário"):
            consolidar(d)
        d = legado()
        d["inventario_db03"]["alcance"] = ""
        with self.assertRaises(ValueError):
            consolidar(d)
        d = legado()
        for c in d["inventario_db03"]["colunas"]:
            c["vinculos"]["dump"] = c["vinculos"]["ddl"]
        p = consolidar(d)["apresentacao"]
        self.assertNotIn("inventario_db03", p)
        self.assertIn("dump", p["parecer"]["ressalvas"])

    def test_lacuna_decisiva_prevalece_sobre_ressalva(self):
        d = legado()
        d["escopo"]["cobertura"][0]["estado"] = "NOT_EXECUTED"
        with self.assertRaisesRegex(ValueError, "Parecer incompatível"):
            consolidar(d)
        d["parecer"].update(resultado="❌ BLOCKED", decisao="Análise humana")
        self.assertEqual("Análise humana", consolidar(d)["apresentacao"]["parecer"]["decisao"])

    def test_limites_e_correspondencia_com_linhas(self):
        d = legado()
        d["achados"][0]["colunas_legadas"]["campos"][0]["objetos"] = ["fk_" + "a" * 27]
        d["inventario_db03"]["colunas"][0]["vinculos"]["ddl"][0][2] = "fk_" + "a" * 27
        self.assertIn("fk_" + "a" * 27, consolidar(d)["apresentacao"]["achados"][0]["evidencia"])
        for erro in [dict(coluna="a" * 26), dict(coluna="a" * 31), dict(coluna="á" * 27),
                     dict(objetos=["fk_" + "a" * 28]), dict(linha=19), dict(linha=20),
                     dict(tabela="a" * 31)]:
            with self.subTest(erro=erro), self.assertRaises(ValueError):
                d = legado()
                d["achados"][0]["colunas_legadas"]["campos"][0].update(erro)
                consolidar(d)

    def test_outra_causa_no_mesmo_arquivo_continua_bloqueando(self):
        d = legado()
        r = d["rastreabilidade"]
        r["execucoes"]["r"]["locais"].append("Exemplo.php:31")
        r["vinculos"].append(dict(id=2, local="Exemplo.php:31", detectou=["r"]))
        b = exemplo()["achados"][0]
        b.update(id=2, estado="BLOCK", severidade="BLOQUEANTE", dimensao="Banco",
                 controle="DB03", causa="Índice longo", linhas=[31], rastro="`Exemplo.php:31` índice")
        d["achados"].append(b)
        d["plano"] = exemplo()["plano"]
        d["plano"][0]["ids"] = [2]
        d["parecer"].update(resultado="❌ BLOCKED", decisao="Bloquear tecnicamente")
        p = consolidar(d)["apresentacao"]
        self.assertIn("objetos vinculados a essas colunas", p["parecer"]["resumo"])
        self.assertEqual(p["plano"][0]["ids"], [2])
        self.assertEqual(p["achados"][1]["estado"], "BLOCK")

    def test_compacta_e_reemite_sem_reclassificar(self):
        try:
            import pymupdf
            import formatar_pdf
        except ModuleNotFoundError as exc:
            self.skipTest(str(exc))
        with tempfile.TemporaryDirectory() as pasta:
            arquivos = relatorio.emitir(legado(), pasta, ("pdf", "html"))
            copia = relatorio.reemitir(arquivos["json"], formatos=("pdf", "html"))
            self.assertEqual(arquivos["html"].read_bytes(), copia["html"].read_bytes())
            for pdf in (arquivos["pdf"], copia["pdf"]):
                with pymupdf.open(pdf) as doc:
                    texto = " ".join("".join(p.get_text() for p in doc).split())
                    self.assertIn("Colunas legadas", texto)
                    self.assertIn("Exemplo.php", texto)
                    self.assertNotIn("Menor ajuste", texto)
            for ext in ("md", "html"):
                texto = arquivos[ext].read_text(encoding="utf8")
                self.assertEqual(1, texto.count("Colunas legadas"))
                self.assertNotIn("Menor ajuste", texto)
                self.assertIn("Exemplo.php", texto)
